import { Link, Redirect, router, Slot, useGlobalSearchParams, usePathname } from 'expo-router';
import { Platform, Pressable, StyleSheet, Text, useWindowDimensions, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { FontSize, Fonts, Radius, elevation } from '../../constants/theme';
import { useAuth } from '../../lib/auth';
import { conferenceName, isReader } from '../../lib/reading';
import { mayOpenAnalysis } from '../../lib/adminAccess';
import { useLockCleared } from '../../features/applock/useAppLock';
import { useConfirmedSignOut } from '../../lib/useConfirmedSignOut';
import { useConfig } from '../../lib/ConfigProvider';
import { navFor, showsContinueButton, splitTabs, type NavItem } from '../../lib/nav';
import { shellLayout } from '../../lib/responsive';
import { tabLabelBreaks, tabLabelFit } from '../../lib/tab-label';
import { rememberReturnTo } from '../../lib/return-to';
import { homeFor } from '../../lib/session';
import { useTheme } from '../../lib/theme';
import { listenForPushTaps } from '../../lib/push';
import { useEffect, useRef, useState } from 'react';
import type { HostInstance } from 'react-native';
import { NotificationBell } from '../../features/notifications/NotificationBell';
import { SearchBox } from '../../features/search/SearchBox';
import { useMyForms } from '../../features/forms/api';
import { CurrentChurchProvider } from '../../lib/CurrentChurchProvider';
import { useReadyOffline } from '../../features/forms/useReadyOffline';
import { attentionOrder, itemsForView } from '../../features/forms/myFormsModel';
import { usePendingSignOffs } from '../../features/signoff/api';
import { ViewScopeProvider, useViewScope } from '../../lib/ViewScopeProvider';
import { SegmentedControl } from '../../ui/SegmentedControl';
import { useOnline } from '../../offline/net';
import type { ViewScope } from '../../lib/viewScope';
import { Avatar } from '../../ui/Avatar';
import { GlassSurface } from '../../ui/GlassSurface';
import { Icon } from '../../ui/Icon';
import { Overlay } from '../../ui/Overlay';
import { Popover } from '../../ui/Popover';
import { ScreenTransition } from '../../ui/ScreenTransition';
import { OfflineBanner, ShellBannerShown } from '../../ui/states';
import { BrandLogo } from '../../ui/BrandLogo';
import { screenPrefetcher } from '../../lib/prefetchScreens';
import { prefetchScreen } from '../../lib/screenScripts';
import { fillsReports, screensToPreload } from '../../lib/screenSelection';
import { LanguageToggle } from '../../ui/LanguageToggle';
import { RouteErrorBoundary } from '../../ui/RouteError';
import { ThemeToggle } from '../../ui/ThemeToggle';

const SIDEBAR_OPEN = 248;
const SIDEBAR_SLIM = 68;

/**
 * Signed-in shell. Tablet/PC: slim icon sidebar (collapsible) plus a
 * compact top bar with breadcrumb, context, notification bell and avatar menu (the same for every role, L23). Phone: compact top bar and a bottom
 * tab bar with a "More" sheet when the menu has more than five entries. The menu itself comes from lib/nav.ts;
 * the size rules from lib/responsive.ts.
 */
const prefetchOnce = screenPrefetcher(prefetchScreen);

/** L235.1: covers every signed-in screen, the admin and builder screens included. */
export { RouteErrorBoundary as ErrorBoundary };
// A screen's own failure is caught around that screen, so the menu, the navigator and its address stay. The route
// export above only covers the shell itself; a screen whose script failed never loaded to export a boundary of its own.
export const unstable_settings = { screenErrorBoundary: RouteErrorBoundary };

export default function AppLayout() {
  const { user } = useAuth();
  // L283.9: until the app lock has asked the device, no signed-in screen renders or fetches.
  const cleared = useLockCleared(user?.id ?? null);
  if (user && !cleared) return null;
  return (
    <ViewScopeProvider>
      <CurrentChurchProvider>
        <Shell />
      </CurrentChurchProvider>
    </ViewScopeProvider>
  );
}

function Shell() {
  const { user, loading, can, offline, serverDown } = useAuth();
  const { t } = useTranslation();
  const { appName } = useConfig();
  const { theme } = useTheme();
  const pathname = usePathname();
  const { part } = useGlobalSearchParams<{ part?: string }>();
  // "This Sabbath" and "Declaration" open the one weekly form in two parts (L311): the menu follows the part.
  const activePath = pathname.startsWith('/forms/') && (part === '1' || part === '2') ? `/treasury/${part === '1' ? 'sabbath' : 'declaration'}` : pathname;
  const online = useOnline();
  const { width } = useWindowDimensions();
  const layout = shellLayout(width);
  const wide = layout.sidebar;
  const [expandedPref, setExpandedPref] = useState<boolean | null>(null);
  const expanded = expandedPref ?? layout.sidebarExpanded;
  const [moreOpen, setMoreOpen] = useState(false);
  // D101 (B25): a system owner who reads reports fills none, so My Forms is not asked for.
  const reader = isReader(user);
  const { data: myForms, dataUpdatedAt: myFormsAt } = useMyForms(!reader);
  const { dual, views, station, scope, setScope } = useViewScope();
  const isPastor = user?.roles.some((r) => r === 'district_pastor' || r === 'associate_pastor') ?? false;
  // L175: the menu entry shows for pastors and associates only while something waits for them.
  const { data: pendingSignOffs } = usePendingSignOffs(isPastor);
  
  // L217.2: web only, once per page, after /me answered; a little later, so it does not slow the first screen.
  const signedIn = !!user && !offline && !serverDown && homeFor(user) === '/(app)/dashboard';
  // L219.2: the reports due next are stored for offline.
  useReadyOffline(myForms, myFormsAt, signedIn && online);
  // L185: My Forms and the phone button follow the view; a zone view with no zone-level report has no My Forms.
  const viewForms = itemsForView(myForms ?? [], { station, scope });
  const visible = user ? navFor({ roles: user.roles, can, view: scope, station, signOffPending: (pendingSignOffs ?? []).length > 0, zoneForms: viewForms.length > 0, reading: reader, analysis: mayOpenAnalysis(user) }) : [];
  // L235.1: only the screens of this person's menu (and a filler's fill and report screens).
  const toFetch = user ? screensToPreload(visible, fillsReports(user.roles, can)).join(' ') : '';
  useEffect(() => {
    const timer = setTimeout(() => prefetchOnce({ platform: Platform.OS, online, signedIn, screens: toFetch.split(' ') }), 1500);
    return () => clearTimeout(timer);
  }, [online, signedIn, toFetch]);

  // Tapping a native push notification deep-links to the report or the announcement (spec 3 push behaviour, L203.4).
  useEffect(() => {
    let unsub: (() => void) | undefined;
    void listenForPushTaps((href) => router.push(href as never)).then((u) => { unsub = u; });
    return () => unsub?.();
  }, []);

  if (loading) return null;
  if (!user) {
    // The verify page (/v/<token>) asks for sign-in and brings the user back afterwards (D13).
    rememberReturnTo(pathname);
    return <Redirect href="/login" />;
  }
  // A temporary password (D76), a pending or a closed account never reaches the shell.
  const home = homeFor(user);
  if (home !== '/(app)/dashboard') return <Redirect href={home as never} />;

  // Phone tab bar: the entries when five fit, else the first four plus "More" (Notifications and Profile are in the top bar).
  const { tabs, more } = splitTabs(visible);
  const slot = width / Math.max(1, tabs.length + (more.length > 0 ? 1 : 0));

  const urgent = attentionOrder(viewForms).find((i) => ['returned', 'overdue', 'due_soon', 'draft'].includes(i.display_status));

  const isActive = (href: string) => {
    const clean = href.replace('/(app)', '');
    return activePath === clean || activePath.startsWith(`${clean}/`);
  };

  const posting = user.postings?.[0];
  const context = posting ? `${posting.district.name} · ${posting.zone.name}` : conferenceName(user) ?? '';
  const topBarPages = [{ href: '/(app)/notifications', labelKey: 'nav.notifications' }, { href: '/(app)/profile', labelKey: 'nav.profile' }];
  const current = [...visible, ...topBarPages].find((i) => isActive(i.href));
  // The context chip is dropped when the top bar is too narrow to keep the breadcrumb readable (main width under 760).
  const mainWidth = width - (wide ? (expanded ? SIDEBAR_OPEN : SIDEBAR_SLIM) : 0);
  const showContextChip = wide && !!context && mainWidth >= 760;

  return (
    <View style={[styles.root, { backgroundColor: theme.page }]} {...({ dataSet: { printFlow: '1' } } as object)}>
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

      <View style={styles.main} {...({ dataSet: { printFlow: '1' } } as object)}>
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
          {layout.searchInTopBar ? <SearchBox /> : null}
          {showContextChip ? (
            <View style={[styles.contextChip, { borderColor: theme.border, backgroundColor: theme.hover }]}>
              <Text style={[styles.contextText, { color: theme.text }]} numberOfLines={1}>{context}</Text>
            </View>
          ) : null}
          <LanguageToggle />
          <ThemeToggle />
          <NotificationBell />
          <AvatarMenu name={user.name} />
        </GlassSurface>
        {dual && /^\/(dashboard|reports)?$/.test(pathname.replace(/\/$/, '')) ? (
          <View style={styles.scopeBar}>
            <SegmentedControl
              options={views.map((v) => ({ value: v, label: t(`dashboard.scope_my_${v}`) }))}
              value={scope}
              onChange={(v) => setScope(v as ViewScope)}
            />
          </View>
        ) : null}
        <View style={styles.body} {...({ dataSet: { printFlow: '1' } } as object)}>
          {!online || offline ? <View style={styles.offlineWrap}><OfflineBanner server={online && serverDown} /></View> : null}
          <ShellBannerShown.Provider value={!online || offline}>
            <ScreenTransition routeKey={pathname}>
              <Slot />
            </ScreenTransition>
          </ShellBannerShown.Provider>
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
                    </View>
                    <TabLabel label={t(i.labelKey)} slot={slot} color={active ? theme.accent : theme.textSoft} bold={active} />
                  </Pressable>
                </Link>
              );
            })}
            {more.length > 0 ? (
              <Pressable style={styles.tabItem} accessibilityRole="button" onPress={() => setMoreOpen(true)}>
                <View style={styles.tabPill}><Icon name="more" size={22} color={theme.textSoft} /></View>
                <TabLabel label={t('nav.more')} slot={slot} color={theme.textSoft} />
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

      {!wide && urgent && showsContinueButton(pathname) ? (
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

/** One sidebar entry: icon and label (when expanded). Hover tint on web. */
function SideLink({ item, label, active, expanded }: { item: NavItem; label: string; active: boolean; expanded: boolean }) {
  const { theme } = useTheme();
  const [hover, setHover] = useState(false);
  return (
    <Link href={item.href as never} asChild>
      <Pressable
        onHoverIn={() => setHover(true)}
        onHoverOut={() => setHover(false)}
        style={StyleSheet.flatten([styles.sideItem, !expanded && styles.sideItemSlim, (active || hover) && { backgroundColor: theme.rail.hover }])}
        accessibilityRole="link"
        accessibilityLabel={label}
        accessibilityState={{ selected: active }}
      >
        {active ? <View style={[styles.activeBar, { backgroundColor: theme.rail.indicator }]} /> : null}
        <Icon name={item.icon} size={22} color={active ? theme.rail.fgActive : theme.rail.fg} />
        {expanded ? <Text style={[styles.sideText, { color: active ? theme.rail.fgActive : theme.rail.fg }]} numberOfLines={1}>{label}</Text> : null}
      </Pressable>
    </Link>
  );
}

/** Top-bar profile menu: the avatar opens Profile and Sign out (a popover on PC and tablet, a sheet on phones). */
function AvatarMenu({ name }: { name: string }) {
  const { t } = useTranslation();
  const { theme } = useTheme();
  const { ask, dialog } = useConfirmedSignOut(() => router.replace('/login'));
  const anchor = useRef<HostInstance>(null);
  const [open, setOpen] = useState(false);
  const go = (fn: () => void) => () => { setOpen(false); fn(); };
  return (
    <>
      <Pressable ref={anchor} accessibilityRole="button" accessibilityLabel={t('nav.profile_menu')} accessibilityState={{ expanded: open }} onPress={() => setOpen(true)} style={styles.avatarWrap}>
        <Avatar name={name} size={36} />
      </Pressable>
      <Popover visible={open} onClose={() => setOpen(false)} anchorRef={anchor} title={name} minWidth={200}>
        <Pressable accessibilityRole="link" onPress={go(() => router.push('/(app)/profile' as never))} style={styles.sheetItem}>
          <Icon name="user" size={22} color={theme.accent} />
          <Text style={[styles.sheetText, { color: theme.text }]}>{t('nav.profile')}</Text>
        </Pressable>
        <Pressable accessibilityRole="button" onPress={go(ask)} style={styles.sheetItem}>
          <Icon name="close" size={22} color={theme.danger} />
          <Text style={[styles.sheetText, { color: theme.danger }]}>{t('common.sign_out')}</Text>
        </Pressable>
      </Popover>
      {dialog}
    </>
  );
}

/** Phone tab label: shrinks to fit (10 px floor), then wraps to two lines; never truncated. */
function TabLabel({ label, slot, color, bold }: { label: string; slot: number; color: string; bold?: boolean }) {
  const fit = tabLabelFit(label, slot);
  return (
    <Text
      style={[styles.tabText, { color, fontSize: fit.fontSize, lineHeight: Math.round(fit.fontSize * 1.2) }, bold && { fontFamily: Fonts.bodyBold }]}
      numberOfLines={fit.lines}
    >
      {fit.lines === 2 ? tabLabelBreaks(label, slot, fit.fontSize) : label}
    </Text>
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
  tabItem: { flex: 1, minHeight: 56, paddingHorizontal: 2, alignItems: 'center', justifyContent: 'center', gap: 2 },
  tabPill: { width: 56, height: 30, borderRadius: 15, alignItems: 'center', justifyContent: 'center' },
  tabText: { fontSize: 11, fontFamily: Fonts.bodySemi, textAlign: 'center' },
  scopeBar: { paddingHorizontal: 16, paddingTop: 10, maxWidth: 420 },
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
