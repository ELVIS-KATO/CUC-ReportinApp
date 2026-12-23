import { Link, Redirect, router, Slot, usePathname } from 'expo-router';
import { Pressable, StyleSheet, Text, useWindowDimensions, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { Colors, FontSize, Fonts, Radius } from '../../constants/theme';
import { useAuth } from '../../lib/auth';
import { homeFor } from '../../lib/session';
import { useTheme } from '../../lib/theme';
import { listenForPushTaps } from '../../lib/push';
import { useEffect } from 'react';
import { NotificationBell } from '../../features/notifications/NotificationBell';
import { SearchBox } from '../../features/search/SearchBox';
import { useMyForms } from '../../features/forms/api';
import { useOnline } from '../../offline/net';
import { Avatar } from '../../ui/Avatar';
import { OfflineBanner } from '../../ui/states';
import { BrandLogo } from '../../ui/BrandLogo';
import { LanguageToggle } from '../../ui/LanguageToggle';
import { ThemeToggle } from '../../ui/ThemeToggle';

const WIDE = 900;

type NavItem = { href: string; labelKey: string; show: boolean };

/** Signed-in shell: glass sidebar on wide screens, bottom tab bar + FAB on phones (spec 7.8). */
export default function AppLayout() {
  const { user, loading, can } = useAuth();
  const { t } = useTranslation();
  const { theme, resolved } = useTheme();
  const pathname = usePathname();
  const online = useOnline();
  const { width } = useWindowDimensions();
  const wide = width >= WIDE;
  const { data: myForms } = useMyForms();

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
  const adminPerms = ['users.manage', 'departments.manage', 'delegations.manage', 'currencies.manage', 'settings.manage', 'targets.manage', 'audit.view', 'data.purge'];
  const items: NavItem[] = [
    { href: '/(app)/dashboard', labelKey: 'nav.home', show: true },
    { href: '/(app)/forms', labelKey: 'nav.my_forms', show: canFill },
    { href: '/(app)/reports', labelKey: 'nav.reports', show: true },
    { href: '/(app)/churches', labelKey: 'nav.churches', show: can('reports.fill.district') || can('structure.rename') },
    { href: '/(app)/approvals', labelKey: 'nav.approvals', show: can('users.approve') },
    { href: '/(app)/announcements', labelKey: 'nav.announcements', show: can('announcements.send') || can('reminders.send') },
    { href: '/(app)/admin', labelKey: 'nav.admin', show: adminPerms.some((p) => can(p)) },
    { href: '/(app)/backups', labelKey: 'nav.backups', show: can('backups.manage') },
    { href: '/(app)/notifications', labelKey: 'nav.notifications', show: true },
    { href: '/(app)/profile', labelKey: 'nav.profile', show: true },
  ];

  // Phone tabs: Home, My Forms or Reports, Notifications, Profile.
  const tabs = canFill
    ? items.filter((i) => ['/(app)/dashboard', '/(app)/forms', '/(app)/notifications', '/(app)/profile'].includes(i.href))
    : items.filter((i) => ['/(app)/dashboard', '/(app)/reports', '/(app)/notifications', '/(app)/profile'].includes(i.href));

  const urgent = (myForms ?? []).find((i) => ['returned', 'overdue', 'due_soon', 'draft'].includes(i.display_status));

  const isActive = (href: string) => {
    const clean = href.replace('/(app)', '');
    return pathname === clean || pathname.startsWith(`${clean}/`);
  };

  return (
    <View style={[styles.root, { backgroundColor: theme.background }]}>
      {wide ? (
        <View style={[styles.sidebar, { backgroundColor: theme.glassFill, borderRightColor: theme.glassBorder }]}>
          <View style={styles.brandRow}>
            <BrandLogo size={36} uri={user?.conference?.logo_url} />
            <Text style={[styles.brand, { color: theme.text }]}>{t('common.app_name')}</Text>
          </View>
          <View style={styles.sideNav}>
            {items.filter((i) => i.show).map((i) => (
              <Link key={i.href} href={i.href as never} asChild>
                <Pressable
                  style={StyleSheet.flatten([styles.sideItem, isActive(i.href) && styles.sideItemActive])}
                  accessibilityRole="button"
                  accessibilityState={{ selected: isActive(i.href) }}
                >
                  <Text style={[styles.sideText, { color: theme.textSoft }, isActive(i.href) && styles.sideTextActive]}>{t(i.labelKey)}</Text>
                </Pressable>
              </Link>
            ))}
          </View>
        </View>
      ) : null}

      <View style={styles.main}>
        <View style={[styles.topBar, { backgroundColor: theme.glassFill, borderBottomColor: theme.glassBorder }]}>
          {!wide ? (
            <View style={styles.brandRow}>
              <BrandLogo size={28} uri={user?.conference?.logo_url} />
              <Text style={[styles.brandSmall, { color: theme.text }]}>{t('common.app_name')}</Text>
            </View>
          ) : null}
          {wide ? <SearchBox /> : null}
          <View style={{ flex: 1 }} />
          <LanguageToggle />
          <ThemeToggle />
          <NotificationBell />
          <Link href={'/(app)/profile' as never} asChild>
            <Pressable accessibilityRole="button" accessibilityLabel={t('nav.profile')} style={styles.avatarWrap}>
              <Avatar name={user.name} size={34} />
            </Pressable>
          </Link>
        </View>
        <View style={styles.body}>
          {!online ? <View style={styles.offlineWrap}><OfflineBanner /></View> : null}
          <Slot />
        </View>
        {!wide ? (
          <View style={[styles.tabBar, { borderTopColor: resolved === 'dark' ? theme.glassBorder : 'rgba(0,51,101,0.1)', backgroundColor: theme.glassFill }]}>
            {tabs.map((i) => (
              <Link key={i.href} href={i.href as never} asChild>
                <Pressable style={styles.tabItem} accessibilityRole="button" accessibilityState={{ selected: isActive(i.href) }}>
                  <Text
                    style={[
                      styles.tabText,
                      { color: theme.textSoft },
                      isActive(i.href) && { color: theme.accent, fontFamily: Fonts.bodyBold },
                    ]}
                  >
                    {t(i.labelKey)}
                  </Text>
                </Pressable>
              </Link>
            ))}
          </View>
        ) : null}
      </View>

      {!wide && urgent ? (
        <Pressable
          accessibilityRole="button"
          accessibilityLabel={t('common.continue')}
          style={styles.fab}
          onPress={() => router.push(
            (urgent.submission_id
              ? `/(app)/forms/${urgent.submission_id}`
              : `/(app)/forms/new?form=${urgent.form.key}&period=${urgent.period.id}`) as never,
          )}
        >
          <Text style={styles.fabText}>▶</Text>
        </Pressable>
      ) : null}
    </View>
  );
}

const styles = StyleSheet.create({
  root: { flex: 1, flexDirection: 'row' },
  sidebar: {
    width: 240,
    paddingTop: 20,
    paddingHorizontal: 12,
    borderRightWidth: 1,
  },
  brandRow: { flexDirection: 'row', alignItems: 'center', gap: 10, marginBottom: 24, paddingHorizontal: 8 },
  brand: { fontFamily: Fonts.headingExtra, color: Colors.navy, fontSize: FontSize.base },
  sideNav: { gap: 4 },
  sideItem: { minHeight: 44, justifyContent: 'center', paddingHorizontal: 14, borderRadius: Radius.control },
  sideItemActive: { backgroundColor: Colors.navy },
  sideText: { fontFamily: Fonts.bodySemi, fontSize: FontSize.sm },
  sideTextActive: { color: Colors.white },
  main: { flex: 1 },
  topBar: {
    flexDirection: 'row',
    alignItems: 'center',
    paddingHorizontal: 16,
    paddingVertical: 10,
    borderBottomWidth: 1,
  },
  brandSmall: { fontFamily: Fonts.heading, color: Colors.navy, fontSize: FontSize.base },
  avatarWrap: { width: 44, height: 44, alignItems: 'center', justifyContent: 'center' },
  body: { flex: 1 },
  tabBar: {
    flexDirection: 'row',
    borderTopWidth: 1,
  },
  tabItem: { flex: 1, minHeight: 52, alignItems: 'center', justifyContent: 'center' },
  tabText: { fontSize: FontSize.xs, fontFamily: Fonts.bodySemi },
  offlineWrap: { paddingHorizontal: 16, paddingTop: 8 },
  fab: {
    position: 'absolute',
    right: 20,
    bottom: 68,
    width: 56,
    height: 56,
    borderRadius: 28,
    backgroundColor: Colors.teal,
    alignItems: 'center',
    justifyContent: 'center',
    shadowColor: Colors.navy,
    shadowOpacity: 0.3,
    shadowRadius: 12,
    shadowOffset: { width: 0, height: 4 },
    elevation: 6,
  },
  fabText: { color: Colors.white, fontSize: 20, fontFamily: Fonts.bodyBold },
});
