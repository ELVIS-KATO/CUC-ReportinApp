import { LinearGradient } from 'expo-linear-gradient';
import { Link, router, useLocalSearchParams } from 'expo-router';
import Constants from 'expo-constants';
import { useState } from 'react';
import { Platform, Pressable, ScrollView, StyleSheet, Text, useWindowDimensions, View } from 'react-native';
import { useTranslation } from 'react-i18next';
import { useTerms } from '../../i18n/useTerms';

import { Colors, FontSize, Fonts, OnBrand, Radius, Spacing } from '../../constants/theme';
import { useDashboard } from '../../features/dashboards/api';
import { useUnreadCount } from '../../features/notifications/api';
import { useMySummary } from '../../features/profile/api';
import { LockSwitch } from '../../features/applock/LockSwitch';
import { DevicesPane } from '../../features/security/DevicesPane';
import { DeleteAccount } from '../../features/privacy/DeleteAccount';
import { HelpContactLines } from '../../features/privacy/HelpContactLines';
import { helpLines } from '../../features/privacy/model';
import { useConfig } from '../../lib/ConfigProvider';
import { SecondStepPane } from '../../features/security/SecondStepPane';
import i18n from '../../i18n';
import { api } from '../../lib/api';
import { useAuth } from '../../lib/auth';
import { conferenceName } from '../../lib/reading';
import { useConfirmedSignOut } from '../../lib/useConfirmedSignOut';
import { useOnline } from '../../offline/net';
import { pushPreferences, setLocalPreferences, type ThemeMode } from '../../lib/preferences';
import { registerForPush } from '../../lib/push';
import { isValidPassword, passwordErrorText, passwordRuleText } from '../../lib/passwordRule';
import { useTheme } from '../../lib/theme';
import { Avatar } from '../../ui/Avatar';
import { GlassCard } from '../../ui/GlassCard';
import { NeuButton } from '../../ui/NeuButton';
import { NeuInput } from '../../ui/NeuInput';
import { NeuToggle } from '../../ui/NeuToggle';
import { Screen } from '../../ui/Screen';

const WIDE = 900;
const TABS = ['overview', 'appearance', 'notifications', 'security', 'device'] as const;
type Tab = (typeof TABS)[number];

/** Profile hub — hero, then tabbed settings panes inside one card. */
export default function Profile() {
  const { user } = useAuth();
  const { ask, dialog } = useConfirmedSignOut(() => router.replace('/login'));
  const { t } = useTranslation();
  const terms = useTerms();
  const { theme, mode, setMode, liteLook, setLiteLook } = useTheme();
  const { width } = useWindowDimensions();
  const wide = width >= WIDE;
  // A notification opens the profile on its tab (`?tab=security`).
  const { tab: asked } = useLocalSearchParams<{ tab?: string }>();
  const askedTab = TABS.find((key) => key === asked);
  const [tab, setTab] = useState<Tab>(askedTab ?? 'appearance');
  const [seenAsked, setSeenAsked] = useState(askedTab);
  if (askedTab !== seenAsked) {
    setSeenAsked(askedTab);
    if (askedTab) setTab(askedTab);
  }
  const { data: tiles } = useMySummary();
  const online = useOnline();
  const help = helpLines(useConfig().config.organisation.help);
  const { data: unread } = useUnreadCount();
  const { data: dash } = useDashboard();
  const language = i18n.language === 'lg' ? 'lg' : 'en';
  const version = Constants.expoConfig?.version ?? '1.0.0';

  const setLanguage = (next: 'en' | 'lg') => {
    void i18n.changeLanguage(next);
    void setLocalPreferences({ language: next });
    void pushPreferences({ language: next }).catch(() => undefined);
  };

  const tileValue = (v: number | string): string | number =>
    v === 'today' ? t('profile.tile_today') : v === 'yesterday' ? t('profile.tile_yesterday') : v;
  const shownTiles = (tiles ?? []).slice(0, wide ? 3 : 2);
  const membership = dash?.kpis.find((k) => k.key === 'membership');

  const swatches: { value: ThemeMode; label: string }[] = [
    { value: 'light', label: t('profile.theme_light') },
    { value: 'dark', label: t('profile.theme_dark') },
    { value: 'system', label: t('profile.theme_system') },
  ];

  return (
    <Screen>
      <View style={[styles.page, { maxWidth: wide ? 1000 : 640 }]}>
        <Text style={[styles.heading, { color: theme.text }]}>{t('profile.title')}</Text>

        <GlassCard style={{ padding: 0, overflow: 'hidden' }}>
          {/* ---- hero ---- */}
          <LinearGradient colors={[Colors.navy, Colors.teal]} start={{ x: 0, y: 0 }} end={{ x: 1, y: 1 }} style={styles.hero}>
            <View style={[styles.heroIdentity, !wide && styles.heroIdentityPhone]}>
              <View style={styles.avatarRing}>
                <Avatar name={user?.name ?? '?'} size={wide ? 76 : 64} />
              </View>
              <View style={[!wide && { alignItems: 'center' }]}>
                <Text style={styles.heroName}>{user?.name}</Text>
                <View style={[styles.rolePill, !wide && { alignSelf: 'center' }]}>
                  <Text style={styles.rolePillText}>{(user?.roles[0] ? terms.role(user.roles[0]) : '')}</Text>
                </View>
                <Text style={[styles.heroMeta, !wide && { textAlign: 'center' }]}>
                  {[user?.email, user?.phone, conferenceName(user)].filter(Boolean).join(' · ')}
                </Text>
              </View>
            </View>
            {shownTiles.length > 0 ? (
              <View style={[styles.tileRow, !wide && { justifyContent: 'center' }]}>
                {shownTiles.map((tile, i) => (
                  <View key={`${tile.key}-${i}`} style={[styles.tile, !wide && styles.tilePhone]}>
                    <Text style={styles.tileValue}>{tileValue(tile.value)}</Text>
                    <Text style={[styles.tileLabel, !wide && { textAlign: 'center' }]}>{t(tile.label_key, tile.key)}</Text>
                  </View>
                ))}
              </View>
            ) : null}
          </LinearGradient>

          {/* ---- tabs ---- */}
          <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={styles.tabRow}>
            {TABS.map((key) => (
              <Pressable
                key={key}
                accessibilityRole="button"
                onPress={() => setTab(key)}
                style={[styles.tabPill, tab === key && { backgroundColor: Colors.navy }]}
              >
                <Text style={[styles.tabText, { color: tab === key ? Colors.white : theme.textSoft }]}>
                  {t(`profile.tab_${key}`)}
                </Text>
              </Pressable>
            ))}
          </ScrollView>

          {/* ---- panes ---- */}
          <View style={styles.pane}>
            {tab === 'overview' ? (
              <View style={{ gap: 4 }}>
                <Detail label={t('common.name')} value={user?.name} />
                <Detail label={t('common.email')} value={user?.email} />
                <Detail label={t('common.phone')} value={user?.phone} />
                <Detail label={t('profile.roles_label')} value={user?.roles.map((r) => terms.role(r)).join(', ')} />
                <Detail
                  label={t('profile.postings_label')}
                  value={user?.postings.map((p) => `${terms.role(p.position)} — ${p.district.name}, ${p.zone.name}`).join('\n') || '—'}
                />
                <Detail label={t('profile.conference_label')} value={conferenceName(user)} />
                <Detail label={t('profile.language')} value={language === 'lg' ? 'Luganda' : 'English'} />
              </View>
            ) : null}

            {tab === 'appearance' ? (
              <View style={[styles.appearanceRow, !wide && { flexDirection: 'column' }]}>
                <View style={{ flex: 1 }}>
                  <View style={styles.rowBetween}>
                    <View style={{ flex: 1 }}>
                      <Text style={[styles.rowLabel, { color: theme.text }]}>{t('profile.language')}</Text>
                      <Text style={[styles.rowHint, { color: theme.textSoft }]}>{t('profile.language_hint')}</Text>
                    </View>
                    <View style={[styles.langToggle, !wide && { marginTop: 8 }]}>
                      {(['en', 'lg'] as const).map((lng) => (
                        <Pressable
                          key={lng}
                          accessibilityRole="button"
                          onPress={() => setLanguage(lng)}
                          style={[styles.langPill, language === lng && { backgroundColor: Colors.navy }]}
                        >
                          <Text style={[styles.langText, { color: language === lng ? Colors.white : theme.textSoft }]}>
                            {lng === 'en' ? 'English' : 'Luganda'}
                          </Text>
                        </Pressable>
                      ))}
                    </View>
                  </View>
                  <View style={[styles.divider, { backgroundColor: theme.glassBorder }]} />
                  <Text style={[styles.rowLabel, { color: theme.text }]}>{t('profile.theme')}</Text>
                  <Text style={[styles.rowHint, { color: theme.textSoft }]}>{t('profile.theme_hint')}</Text>
                  <View style={styles.swatchRow}>
                    {swatches.map((s) => (
                      <Pressable
                        key={s.value}
                        accessibilityRole="button"
                        onPress={() => setMode(s.value)}
                        style={styles.swatchItem}
                      >
                        <View
                          style={[styles.swatch, mode === s.value && { borderColor: theme.accent, borderWidth: 2 }]}
                        >
                          {s.value === 'light' ? (
                            <LinearGradient colors={[OnBrand.swatchFrom, OnBrand.swatchTo]} style={StyleSheet.absoluteFill} />
                          ) : s.value === 'dark' ? (
                            <View style={[StyleSheet.absoluteFill, { backgroundColor: Colors.navy }]} />
                          ) : (
                            <View style={styles.swatchSplit}>
                              <View style={{ flex: 1, backgroundColor: OnBrand.swatchAlt }} />
                              <View style={{ flex: 1, backgroundColor: Colors.navy }} />
                            </View>
                          )}
                        </View>
                        <Text style={[styles.swatchLabel, { color: theme.textSoft }]}>{s.label}</Text>
                      </Pressable>
                    ))}
                  </View>
                  <View style={[styles.divider, { backgroundColor: theme.glassBorder }]} />
                  <NeuToggle label={t('profile.lite_look')} hint={t('profile.lite_look_hint')} value={liteLook} onChange={setLiteLook} />
                </View>
                <View style={[styles.previewCol, !wide && { marginTop: 16, marginLeft: 0 }]}>
                  <Text style={[styles.previewTitle, { color: theme.text }]}>{t('profile.live_preview')}</Text>
                  <View style={[styles.previewCard, { backgroundColor: theme.inputBg, borderColor: theme.glassBorder }]}>
                    <Text style={[styles.previewSmall, { color: theme.textSoft }]}>{t('profile.preview_label')}</Text>
                    <Text style={[styles.previewBig, { color: theme.accent }]}>
                      {membership?.value != null ? membership.value.toLocaleString() : '24,860'}
                    </Text>
                    <Text style={[styles.previewSmall, { color: theme.textSoft }]}>{t('profile.preview_caption_kpi')}</Text>
                  </View>
                  <Text style={[styles.previewNote, { color: theme.textSoft }]}>{t('profile.preview_caption')}</Text>
                </View>
              </View>
            ) : null}

            {tab === 'notifications' ? (
              <View style={{ gap: 12 }}>
                <View style={styles.rowBetween}>
                  <View style={{ flex: 1 }}>
                    <Text style={[styles.rowLabel, { color: theme.text }]}>{t('profile.notif_inbox')}</Text>
                    <Text style={[styles.rowHint, { color: theme.textSoft }]}>{t('profile.notif_unread', { count: unread ?? 0 })}</Text>
                  </View>
                  <Link href="/(app)/notifications" asChild>
                    <Pressable accessibilityRole="button" style={StyleSheet.flatten([styles.outlineBtn, { borderColor: theme.accent }])}>
                      <Text style={[styles.outlineBtnText, { color: theme.accent }]}>{t('profile.notif_open')}</Text>
                    </Pressable>
                  </Link>
                </View>
                <View style={[styles.divider, { backgroundColor: theme.glassBorder }]} />
                <Text style={[styles.rowLabel, { color: theme.text }]}>{t('profile.push_title')}</Text>
                <Text style={[styles.rowHint, { color: theme.textSoft }]}>{t('profile.push_hint')}</Text>
                <NeuButton
                  title={t('profile.push_enable')}
                  variant="secondary"
                  onPress={() => void registerForPush().catch(() => undefined)}
                />
              </View>
            ) : null}

            {tab === 'security' ? (
              <View style={{ gap: 4 }}>
                <SecurityPane />
                <View style={[styles.divider, { backgroundColor: theme.glassBorder }]} />
                <SecondStepPane />
                <LockSwitch />
                <View style={[styles.divider, { backgroundColor: theme.glassBorder }]} />
                <DevicesPane />
                <View style={[styles.divider, { backgroundColor: theme.glassBorder }]} />
                <DeleteAccount />
                <View style={[styles.divider, { backgroundColor: theme.glassBorder }]} />
                <Detail label={t('profile.tile_last_signin')} value={String(tileValue(tiles?.find((x) => x.key === 'last_sign_in')?.value ?? '—'))} />
                <View style={{ marginTop: 12 }}>
                  <NeuButton title={t('common.sign_out')} variant="danger" onPress={ask} />
                </View>
              </View>
            ) : null}

            {tab === 'device' ? (
              <View style={{ gap: 4 }}>
                <Detail label={t('profile.device_connection')} value={online ? t('profile.device_online') : t('profile.device_offline')} />
                <Detail label={t('profile.device_version')} value={version} />
                <Detail label={t('profile.device_platform')} value={Platform.OS} />
                <Detail
                  label={t('profile.device_preferences')}
                  value={`${language === 'lg' ? 'Luganda' : 'English'} · ${t(`profile.theme_${mode}`)}${liteLook ? ` · ${t('profile.lite_look')}` : ''}`}
                />
              </View>
            ) : null}
          </View>

          {/* ---- footer ---- */}
          {wide ? (
            <View style={[styles.footer, { borderTopColor: theme.glassBorder }]}>
              <Text style={[styles.footerText, { color: theme.textSoft }]}>
                {t('profile.footer_line', { version })}
              </Text>
              <Pressable accessibilityRole="button" onPress={ask} style={styles.signOutBtn}>
                <Text style={styles.signOutText}>{t('common.sign_out')}</Text>
              </Pressable>
            </View>
          ) : null}
        </GlassCard>

        {/* L254.1, L255: the privacy notice and whom to ask for help. */}
        <GlassCard style={{ marginTop: 14 }}>
          {help.length > 0 ? (
            <>
              <Text style={[styles.helpTitle, { color: theme.text }]}>{t('privacy.help')}</Text>
              <HelpContactLines lines={help} />
            </>
          ) : null}
          <Link href={'/privacy' as never} style={[styles.privacyLink, { color: theme.link }]} accessibilityRole="link">
            {t('privacy.title')}
          </Link>
        </GlassCard>

        {!wide ? (
          <>
            <Pressable accessibilityRole="button" onPress={ask} style={[styles.signOutBtn, styles.signOutFull]}>
              <Text style={styles.signOutText}>{t('common.sign_out')}</Text>
            </Pressable>
            <Text style={[styles.footerText, styles.footerCenter, { color: theme.textSoft }]}>
              {t('profile.footer_line', { version })}
            </Text>
          </>
        ) : null}
      </View>
      {dialog}
    </Screen>
  );
}

function Detail({ label, value }: { label: string; value?: string | null }) {
  const { theme } = useTheme();
  return (
    <View style={styles.detailRow}>
      <Text style={[styles.detailLabel, { color: theme.textSoft }]}>{label}</Text>
      <Text style={[styles.detailValue, { color: theme.text }]}>{value || '—'}</Text>
    </View>
  );
}

/** Change-password form — same payload as the forced change-password screen. */
function SecurityPane() {
  const { t } = useTranslation();
  const { refresh } = useAuth();
  const { theme } = useTheme();
  const [current, setCurrent] = useState('');
  const [next, setNext] = useState('');
  const [confirm, setConfirm] = useState('');
  const [error, setError] = useState<string | null>(null);
  const [done, setDone] = useState(false);
  const [busy, setBusy] = useState(false);

  const submit = async () => {
    setBusy(true);
    setError(null);
    setDone(false);
    try {
      await api('auth/password', { method: 'POST', body: { current_password: current, password: next, password_confirmation: confirm } });
      await refresh();
      setDone(true);
      setCurrent(''); setNext(''); setConfirm('');
    } catch (e) {
      setError(e instanceof Error ? e.message : t('common.error_generic'));
    } finally {
      setBusy(false);
    }
  };

  return (
    <View>
      <Text style={[styles.rowLabel, { color: theme.text }]}>{t('auth.change_password_title')}</Text>
      <NeuInput label={t('common.current_password')} secureTextEntry value={current} onChangeText={setCurrent} />
      <NeuInput label={t('common.new_password')} secureTextEntry value={next} onChangeText={setNext} error={passwordErrorText(next, t)} hint={passwordRuleText(t)} />
      <NeuInput label={t('common.confirm_password')} secureTextEntry value={confirm} onChangeText={setConfirm} />
      {error ? <Text style={{ color: Colors.danger, marginBottom: 8 }}>{error}</Text> : null}
      {done ? <Text style={{ color: Colors.success, marginBottom: 8 }}>{t('profile.password_changed')}</Text> : null}
      <NeuButton
        title={busy ? t('common.loading') : t('auth.change_password_submit')}
        disabled={busy || !current || !isValidPassword(next) || next !== confirm}
        onPress={() => void submit()}
      />
    </View>
  );
}

const styles = StyleSheet.create({
  page: { width: '100%', alignSelf: 'center' },
  heading: { fontSize: FontSize.xl, fontFamily: Fonts.heading, marginBottom: 14 },
  hero: { padding: Spacing(6), borderTopLeftRadius: Radius.card, borderTopRightRadius: Radius.card },
  heroIdentity: { flexDirection: 'row', alignItems: 'center', gap: 18 },
  heroIdentityPhone: { flexDirection: 'column', alignItems: 'center', gap: 12 },
  avatarRing: { borderWidth: 3, borderColor: OnBrand.ring, borderRadius: 999, padding: 2 },
  heroName: { color: Colors.white, fontSize: FontSize.lg, fontFamily: Fonts.heading },
  rolePill: {
    alignSelf: 'flex-start', marginTop: 6, backgroundColor: OnBrand.tintStrong,
    borderRadius: Radius.pill, paddingHorizontal: 10, paddingVertical: 4,
  },
  rolePillText: { color: Colors.white, fontSize: FontSize.xs, fontFamily: Fonts.bodySemi },
  heroMeta: { color: OnBrand.textSoft, fontSize: FontSize.xs, fontFamily: Fonts.body, marginTop: 8 },
  tileRow: { flexDirection: 'row', flexWrap: 'wrap', gap: 10, marginTop: 18 },
  tile: {
    backgroundColor: OnBrand.tint, borderRadius: Radius.control,
    borderWidth: 1, borderColor: OnBrand.border,
    paddingHorizontal: 16, paddingVertical: 10, minWidth: 120,
  },
  tilePhone: { flex: 1, minWidth: 0, alignItems: 'center' },
  tileValue: { color: Colors.white, fontSize: FontSize.lg, fontFamily: Fonts.heading },
  tileLabel: { color: OnBrand.textSoft, fontSize: FontSize.xs, fontFamily: Fonts.body, marginTop: 2 },
  tabRow: { gap: 6, paddingHorizontal: Spacing(6), paddingVertical: 12 },
  tabPill: { minHeight: 44, justifyContent: 'center', borderRadius: Radius.pill, paddingHorizontal: 14, paddingVertical: 7 },
  tabText: { fontSize: FontSize.sm, fontFamily: Fonts.bodySemi },
  pane: { paddingHorizontal: Spacing(6), paddingBottom: Spacing(5) },
  rowBetween: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', gap: 12, flexWrap: 'wrap' },
  rowLabel: { fontSize: FontSize.base, fontFamily: Fonts.bodySemi },
  rowHint: { fontSize: FontSize.xs, fontFamily: Fonts.body, marginTop: 2 },
  divider: { height: 1, marginVertical: 14 },
  langToggle: { flexDirection: 'row', gap: 6 },
  langPill: { minHeight: 44, justifyContent: 'center', borderRadius: Radius.pill, paddingHorizontal: 14, paddingVertical: 7 },
  langText: { fontSize: FontSize.sm, fontFamily: Fonts.bodySemi },
  swatchRow: { flexDirection: 'row', gap: 16, marginTop: 12 },
  swatchItem: { alignItems: 'center', gap: 6 },
  swatch: { width: 64, height: 56, borderRadius: 14, borderWidth: 1, borderColor: OnBrand.swatchBorder, overflow: 'hidden' },
  swatchSplit: { flex: 1, flexDirection: 'row' },
  swatchLabel: { fontSize: FontSize.xs, fontFamily: Fonts.body },
  appearanceRow: { flexDirection: 'row', gap: 32 },
  previewCol: { width: 300, marginLeft: 'auto' },
  previewTitle: { fontSize: FontSize.sm, fontFamily: Fonts.bodySemi, marginBottom: 8 },
  previewCard: { borderRadius: Radius.control, borderWidth: 1, padding: 14 },
  previewSmall: { fontSize: FontSize.xs, fontFamily: Fonts.body },
  previewBig: { fontSize: FontSize.xl, fontFamily: Fonts.heading, marginVertical: 2 },
  previewNote: { fontSize: FontSize.xs, fontFamily: Fonts.body, marginTop: 8 },
  detailRow: { flexDirection: 'row', justifyContent: 'space-between', gap: 16, paddingVertical: 8 },
  detailLabel: { fontSize: FontSize.sm, fontFamily: Fonts.bodyMedium },
  detailValue: { fontSize: FontSize.sm, fontFamily: Fonts.bodySemi, textAlign: 'right', flexShrink: 1 },
  outlineBtn: { minHeight: 44, justifyContent: 'center', borderWidth: 1, borderRadius: Radius.control, paddingHorizontal: 14, paddingVertical: 8 },
  outlineBtnText: { fontSize: FontSize.sm, fontFamily: Fonts.bodySemi },
  footer: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', borderTopWidth: 1, paddingHorizontal: Spacing(6), paddingVertical: 14 },
  footerText: { fontSize: FontSize.xs, fontFamily: Fonts.body },
  footerCenter: { textAlign: 'center', marginTop: 10 },
  helpTitle: { fontFamily: Fonts.headingSemi, fontSize: FontSize.base, marginBottom: 4 },
  privacyLink: { fontFamily: Fonts.bodySemi, fontSize: FontSize.sm, paddingVertical: 12 },
  signOutBtn: { minHeight: 44, justifyContent: 'center', borderWidth: 1, borderColor: Colors.danger, borderRadius: Radius.control, paddingHorizontal: 20, paddingVertical: 9 },
  signOutFull: { marginTop: 14, alignItems: 'center' },
  signOutText: { color: Colors.danger, fontSize: FontSize.sm, fontFamily: Fonts.bodySemi },
});
