import { Link, Redirect, router, Slot, usePathname } from 'expo-router';
import { Pressable, StyleSheet, Text, useWindowDimensions, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { Breakpoint, FontSize, Fonts, Radius, elevation } from '../../constants/theme';
import { useAuth } from '../../lib/auth';
import { useConfig } from '../../lib/ConfigProvider';
import { homeFor } from '../../lib/session';
import { useTheme } from '../../lib/theme';
import { listenForPushTaps } from '../../lib/push';
import { useEffect, useState } from 'react';
import { NotificationBell } from '../../features/notifications/NotificationBell';
import { useUnreadCount } from '../../features/notifications/api';
import { SearchBox } from '../../features/search/SearchBox';
import { useMyForms } from '../../features/forms/api';
import { useOnline } from '../../offline/net';
import { Avatar } from '../../ui/Avatar';
import { GlassSurface } from '../../ui/GlassSurface';
import { Icon, type IconName } from '../../ui/Icon';
import { Overlay } from '../../ui/Overlay';
import { ScreenTransition } from '../../ui/ScreenTransition';
import { OfflineBanner } from '../../ui/states';
import { BrandLogo } from '../../ui/BrandLogo';
import { LanguageToggle } from '../../ui/LanguageToggle';
import { ThemeToggle } from '../../ui/ThemeToggle';

const SIDEBAR_OPEN = 248;
const SIDEBAR_SLIM = 68;

type NavItem = { href: string; labelKey: string; icon: IconName; show: boolean };

/**
 * Signed-in shell. Tablet/PC: slim icon sidebar (collapsible, notification badge) plus a
 * compact top bar with breadcrumb, context and avatar. Phone: compact top bar and a bottom
 * tab bar with a "More" sheet for the rest of the menu (spec 7.8).
 */
export default function AppLayout() {
  const { user, loading, can } = useAuth();
  const { t } = useTranslation();
  const { appName } = useConfig();
  const { theme } = useTheme();
  const pathname = usePathname();
  const online = useOnline();
  const { width } = useWindowDimensions();
  const wide = width >= Breakpoint.tablet;
  const [expandedPref, setExpandedPref] = useState<boolean | null>(null);
  const expanded = expandedPref ?? width >= Breakpoint.desktop;
  const [moreOpen, setMoreOpen] = useState(false);
  const { data: myForms } = useMyForms();
  const { data: unread } = useUnreadCount();
  const unreadCount = unread ?? 0;

  // Tapping a native push notification deep-links to the report (spec 3 push behaviour).
  useEffect(() => {
    let unsub: (() => void) | undefined;
    void listenForPushTaps((id) => router.push(`/(app)/reports/${id}` as never)).then((u) => { unsub = u; });
    return () => unsub?.();
  }, []);

  if (loading) return null;
  if (!user) return <Redirect href="/login" />;
  // A temporary password (D76), a pending or a closed account never reaches the shell.
  const home = homeFor(user);
  if (home !== '/(app)/dashboard') return <Redirect href={home as never} />;

  const canFill = can('reports.fill.district') || can('reports.fill.zone') || user.roles.includes('delegated_user');
  const adminPerms = ['users.manage', 'departments.manage', 'delegations.manage', 'currencies.manage', 'settings.manage', 'targets.manage', 'audit.view', 'data.purge', 'structure.manage'];
  const items: NavItem[] = [
    { href: '/(app)/dashboard', labelKey: 'nav.home', icon: 'home', show: true },
    { href: '/(app)/forms', labelKey: 'nav.my_forms', icon: 'forms', show: canFill },
    { href: '/(app)/reports', labelKey: 'nav.reports', icon: 'reports', show: true },
    { href: '/(app)/churches', labelKey: 'nav.churches', icon: 'churches', show: can('reports.fill.district') || can('structure.rename') },
    { href: '/(app)/approvals', labelKey: 'nav.approvals', icon: 'approvals', show: can('users.approve') },
    { href: '/(app)/announcements', labelKey: 'nav.announcements', icon: 'announcements', show: can('announcements.send') || can('reminders.send') },
    { href: '/(app)/admin', labelKey: 'nav.admin', icon: 'admin', show: adminPerms.some((p) => can(p)) },
    { href: '/(app)/backups', labelKey: 'nav.backups', icon: 'backups', show: can('backups.manage') },
    { href: '/(app)/notifications', labelKey: 'nav.notifications', icon: 'bell', show: true },
    { href: '/(app)/profile', labelKey: 'nav.profile', icon: 'user', show: true },
  ];
  const visible = items.filter((i) => i.show);

  // Phone tabs: Home, My Forms or Reports, Notifications, Profile — everything else lives under "More".
  const tabHrefs = canFill
    ? ['/(app)/dashboard', '/(app)/forms', '/(app)/notifications', '/(app)/profile']
    : ['/(app)/dashboard', '/(app)/reports', '/(app)/notifications', '/(app)/profile'];
  const tabs = visible.filter((i) => tabHrefs.includes(i.href));
  const more = visible.filter((i) => !tabHrefs.includes(i.href));

  const urgent = (myForms ?? []).find((i) => ['returned', 'overdue', 'due_soon', 'draft'].includes(i.display_status));

  const isActive = (href: string) => {
    const clean = href.replace('/(app)', '');
    return pathname === clean || pathname.startsWith(`${clean}/`);
  };

  const posting = user.postings?.[0];
  const context = posting ? `${posting.district.name} · ${posting.zone.name}` : user.conference?.name ?? '';
  const current = visible.find((i) => isActive(i.href));

  const badge = (n: number) => (n > 0 ? (
    <View style={[styles.badge, { backgroundColor: theme.badge.bg }]}><Text style={[styles.badgeText, { color: theme.badge.fg }]}>{n > 99 ? '99+' : n}</Text></View>
  ) : null);

  return (
    <View style={[styles.root, { backgroundColor: theme.page }]}>
      {wide ? (
        <GlassSurface tone="rail" chrome style={[styles.sidebar, { width: expanded ? SIDEBAR_OPEN : SIDEBAR_SLIM }]}>
          <View style={[styles.brandRow, !expanded && styles.brandRowSlim]}>
            <BrandLogo size={36} />
            {expanded ? <Text style={[styles.brand, { color: theme.rail.fgActive }]} numberOfLines={1}>{appName}</Text> : null}
          </View>
          <View style={styles.sideNav}>
            {visible.map((i) => (
              <SideLink
                key={i.href}
                item={i}
                label={t(i.labelKey)}
                active={isActive(i.href)}
                expanded={expanded}
                badgeCount={i.href === '/(app)/notifications' ? unreadCount : 0}
              />
            ))}
          </View>
          <View style={{ flex: 1 }} />
          <Pressable
            accessibilityRole="button"
            accessibilityLabel={expanded ? t('nav.collapse') : t('nav.expand')}
            onPress={() => setExpandedPref(!expanded)}
            style={[styles.sideItem, styles.collapse, !expanded && styles.sideItemSlim]}
          >
            <Icon name={expanded ? 'chevron-left' : 'chevron-right'} size={22} color={theme.rail.fg} />
            {expanded ? <Text style={[styles.sideText, { color: theme.rail.fg }]}>{t('nav.collapse')}</Text> : null}
          </Pressable>
        </GlassSurface>
      ) : null}

      <View style={styles.main}>
        <GlassSurface level="bar" chrome style={[styles.topBar, elevation(theme, 1)]}>
          {wide ? (
            <View style={styles.crumbs} accessibilityRole="header">
              <Text style={[styles.crumb, { color: theme.textSoft }]} numberOfLines={1}>{appName}</Text>
              {current ? (
                <>
                  <Icon name="chevron-right" size={16} color={theme.textSoft} />
                  <Text style={[styles.crumb, styles.crumbNow, { color: theme.text }]} numberOfLines={1}>{t(current.labelKey)}</Text>
                </>
              ) : null}
            </View>
          ) : (
            <View style={styles.brandRowPhone}>
              <BrandLogo size={32} />
              <View style={{ flexShrink: 1 }}>
                <Text style={[styles.brandSmall, { color: theme.text }]} numberOfLines={1}>{appName}</Text>
                {context ? <Text style={[styles.contextSmall, { color: theme.textSoft }]} numberOfLines={1}>{context}</Text> : null}
              </View>
            </View>
          )}
          <View style={{ flex: 1 }} />
          {width >= Breakpoint.desktop ? <SearchBox /> : null}
          {wide && context ? (
            <View style={[styles.contextChip, { borderColor: theme.border, backgroundColor: theme.hover }]}>
              <Text style={[styles.contextText, { color: theme.text }]} numberOfLines={1}>{context}</Text>
            </View>
          ) : null}
          <LanguageToggle />
          <ThemeToggle />
          {!wide ? <NotificationBell /> : null}
          <Link href={'/(app)/profile' as never} asChild>
            <Pressable accessibilityRole="button" accessibilityLabel={t('nav.profile')} style={styles.avatarWrap}>
              <Avatar name={user.name} size={36} />
            </Pressable>
          </Link>
        </GlassSurface>
        <View style={styles.body}>
          {!online ? <View style={styles.offlineWrap}><OfflineBanner /></View> : null}
          <ScreenTransition routeKey={pathname}>
            <Slot />
          </ScreenTransition>
        </View>
        {!wide ? (
          <GlassSurface level="bar" chrome style={styles.tabBar}>
            {tabs.map((i) => {
              const active = isActive(i.href);
              return (
                <Link key={i.href} href={i.href as never} asChild>
                  <Pressable style={styles.tabItem} accessibilityRole="link" accessibilityState={{ selected: active }}>
                    <View style={[styles.tabPill, active && { backgroundColor: theme.hover }]}>
                      <Icon name={i.icon} size={22} color={active ? theme.accent : theme.textSoft} />
                      {i.href === '/(app)/notifications' ? badge(unreadCount) : null}
                    </View>
                    <Text style={[styles.tabText, { color: theme.textSoft }, active && { color: theme.accent, fontFamily: Fonts.bodyBold }]} numberOfLines={1}>
                      {t(i.labelKey)}
                    </Text>
                  </Pressable>
                </Link>
              );
            })}
            {more.length > 0 ? (
              <Pressable style={styles.tabItem} accessibilityRole="button" onPress={() => setMoreOpen(true)}>
                <View style={styles.tabPill}><Icon name="more" size={22} color={theme.textSoft} /></View>
                <Text style={[styles.tabText, { color: theme.textSoft }]}>{t('nav.more')}</Text>
              </Pressable>
            ) : null}
          </GlassSurface>
        ) : null}
      </View>

      <Overlay visible={moreOpen} onClose={() => setMoreOpen(false)} variant="sheet" title={t('nav.more')}>
        {more.map((i) => (
          <Pressable
            key={i.href}
            accessibilityRole="link"
            onPress={() => { setMoreOpen(false); router.push(i.href as never); }}
            style={[styles.sheetItem, isActive(i.href) && { backgroundColor: theme.hover }]}
          >
            <Icon name={i.icon} size={22} color={theme.accent} />
            <Text style={[styles.sheetText, { color: theme.text }]}>{t(i.labelKey)}</Text>
          </Pressable>
        ))}
      </Overlay>

      {!wide && urgent ? (
        <Pressable
          accessibilityRole="button"
          accessibilityLabel={t('common.continue')}
          style={[styles.fab, { backgroundColor: theme.fab.bg, shadowColor: theme.shadow }]}
          onPress={() => router.push(
            (urgent.submission_id
              ? `/(app)/forms/${urgent.submission_id}`
              : `/(app)/forms/new?form=${urgent.form.key}&period=${urgent.period.id}`) as never,
          )}
        >
          <Text style={[styles.fabText, { color: theme.fab.fg }]}>▶</Text>
        </Pressable>
      ) : null}
    </View>
  );
}

/** One sidebar entry: icon, label (when expanded) and an optional unread badge. Hover tint on web. */
function SideLink({ item, label, active, expanded, badgeCount }: { item: NavItem; label: string; active: boolean; expanded: boolean; badgeCount: number }) {
  const { t } = useTranslation();
  const { theme } = useTheme();
  const [hover, setHover] = useState(false);
  const badge = badgeCount > 0 ? (
    <View style={[styles.badge, { backgroundColor: theme.badge.bg }]}><Text style={[styles.badgeText, { color: theme.badge.fg }]}>{badgeCount > 99 ? '99+' : badgeCount}</Text></View>
  ) : null;
  return (
    <Link href={item.href as never} asChild>
      <Pressable
        onHoverIn={() => setHover(true)}
        onHoverOut={() => setHover(false)}
        style={StyleSheet.flatten([styles.sideItem, !expanded && styles.sideItemSlim, (active || hover) && { backgroundColor: theme.rail.hover }])}
        accessibilityRole="link"
        accessibilityLabel={badgeCount > 0 ? `${label} (${badgeCount}) ${t('common.unread', 'unread')}`.trim() : label}
        accessibilityState={{ selected: active }}
      >
        {active ? <View style={[styles.activeBar, { backgroundColor: theme.rail.indicator }]} /> : null}
        <View>
          <Icon name={item.icon} size={22} color={active ? theme.rail.fgActive : theme.rail.fg} />
          {!expanded ? badge : null}
        </View>
        {expanded ? <Text style={[styles.sideText, { color: active ? theme.rail.fgActive : theme.rail.fg }]} numberOfLines={1}>{label}</Text> : null}
        {expanded ? <View style={{ marginLeft: 'auto' }}>{badge ? <View style={[styles.badge, styles.badgeInline, { backgroundColor: theme.badge.bg }]}><Text style={[styles.badgeText, { color: theme.badge.fg }]}>{badgeCount > 99 ? '99+' : badgeCount}</Text></View> : null}</View> : null}
      </Pressable>
    </Link>
  );
}

const styles = StyleSheet.create({
  root: { flex: 1, flexDirection: 'row' },
  sidebar: { paddingTop: 12, paddingHorizontal: 10, paddingBottom: 12, borderWidth: 0, borderRightWidth: StyleSheet.hairlineWidth },
  brandRow: { flexDirection: 'row', alignItems: 'center', gap: 10, marginBottom: 20, paddingHorizontal: 6, minHeight: 44 },
  brandRowSlim: { justifyContent: 'center', paddingHorizontal: 0 },
  brand: { flex: 1, fontFamily: Fonts.headingExtra, fontSize: FontSize.base },
  sideNav: { gap: 4 },
  sideItem: { minHeight: 44, flexDirection: 'row', alignItems: 'center', gap: 14, paddingHorizontal: 14, borderRadius: Radius.control, overflow: 'hidden' },
  sideItemSlim: { justifyContent: 'center', paddingHorizontal: 0 },
  activeBar: { position: 'absolute', left: 0, top: 8, bottom: 8, width: 3, borderRadius: 2 },
  sideText: { flexShrink: 1, fontFamily: Fonts.bodySemi, fontSize: FontSize.sm },
  collapse: { marginTop: 8 },
  main: { flex: 1, minWidth: 0 },
  topBar: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 4,
    paddingHorizontal: 16,
    minHeight: 60,
    borderWidth: 0,
    borderBottomWidth: 1,
    zIndex: 10,
  },
  crumbs: { flexDirection: 'row', alignItems: 'center', gap: 6, flexShrink: 1 },
  crumb: { fontSize: FontSize.sm, fontFamily: Fonts.body },
  crumbNow: { fontFamily: Fonts.bodySemi },
  brandRowPhone: { flexDirection: 'row', alignItems: 'center', gap: 10, flexShrink: 1 },
  brandSmall: { fontFamily: Fonts.heading, fontSize: FontSize.sm },
  contextSmall: { fontFamily: Fonts.body, fontSize: FontSize.xs },
  contextChip: { maxWidth: 240, minHeight: 44, justifyContent: 'center', paddingHorizontal: 12, borderRadius: Radius.control, borderWidth: 1, marginRight: 4 },
  contextText: { fontSize: FontSize.sm, fontFamily: Fonts.bodySemi },
  avatarWrap: { width: 44, height: 44, alignItems: 'center', justifyContent: 'center', marginLeft: 4 },
  body: { flex: 1 },
  tabBar: { flexDirection: 'row', borderWidth: 0, borderTopWidth: 1, paddingTop: 6, paddingBottom: 6 },
  tabItem: { flex: 1, minHeight: 56, alignItems: 'center', justifyContent: 'center', gap: 2 },
  tabPill: { width: 56, height: 30, borderRadius: 15, alignItems: 'center', justifyContent: 'center' },
  tabText: { fontSize: 11, fontFamily: Fonts.bodySemi },
  badge: {
    position: 'absolute',
    top: -6,
    right: -8,
    minWidth: 18,
    height: 18,
    borderRadius: 9,
    paddingHorizontal: 4,
    alignItems: 'center',
    justifyContent: 'center',
  },
  badgeInline: { position: 'relative', top: 0, right: 0 },
  badgeText: { fontSize: 10, fontFamily: Fonts.bodyBold },
  offlineWrap: { paddingHorizontal: 16, paddingTop: 8 },
  sheetItem: { minHeight: 52, flexDirection: 'row', alignItems: 'center', gap: 14, paddingHorizontal: 12, borderRadius: Radius.control },
  sheetText: { fontFamily: Fonts.bodySemi, fontSize: FontSize.base },
  fab: {
    position: 'absolute',
    right: 20,
    bottom: 84,
    width: 56,
    height: 56,
    borderRadius: 28,
    alignItems: 'center',
    justifyContent: 'center',
    shadowOpacity: 0.3,
    shadowRadius: 12,
    shadowOffset: { width: 0, height: 4 },
    elevation: 6,
  },
  fabText: { fontSize: 20, fontFamily: Fonts.bodyBold },
});
