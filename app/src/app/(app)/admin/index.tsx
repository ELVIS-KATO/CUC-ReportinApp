import { Link, router } from 'expo-router';
import Constants from 'expo-constants';
import { Pressable, StyleSheet, Text, useWindowDimensions, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { Colors, FontSize, Fonts, Radius, Spacing } from '../../../constants/theme';
import { useAdminOverview } from '../../../features/admin/overview';
import en from '../../../i18n/en.json';
import lg from '../../../i18n/lg.json';
import { useAuth } from '../../../lib/auth';
import { useTerms } from '../../../i18n/useTerms';
import { useTheme } from '../../../lib/theme';
import { GlassCard } from '../../../ui/GlassCard';
import { Screen } from '../../../ui/Screen';

const WIDE = 900;

type Chip = { label: string; href: string; danger?: boolean };

function ChipLink({ chip, accent }: { chip: Chip; accent: string }) {
  const { theme } = useTheme();
  return (
    <Link href={chip.href as never} asChild>
      <Pressable
        accessibilityRole="button"
        style={StyleSheet.flatten([
          styles.chip,
          chip.danger
            ? { borderColor: Colors.danger, borderWidth: 1 }
            : { backgroundColor: theme.inputBg, borderColor: theme.glassBorder, borderWidth: 1 },
        ])}
      >
        <Text style={[styles.chipText, { color: chip.danger ? Colors.danger : accent }]}>{chip.label}</Text>
      </Pressable>
    </Link>
  );
}

/** Count lg.json leaves still identical to en.json — strings awaiting translation review. */
function lgPendingCount(node: unknown, other: unknown): number {
  if (typeof node === 'string') return node === other ? 1 : 0;
  if (node && typeof node === 'object' && other && typeof other === 'object') {
    return Object.entries(node as Record<string, unknown>).reduce(
      (n, [k, v]) => n + lgPendingCount(v, (other as Record<string, unknown>)[k]), 0);
  }
  return 0;
}

/** Admin landing — attention items, then a grid of section cards with deep-link chips. */
export default function AdminIndex() {
  const { can, user } = useAuth();
  const { t } = useTranslation();
  const terms = useTerms();
  const { theme } = useTheme();
  const { width } = useWindowDimensions();
  const wide = width >= WIDE;
  const { data: ov } = useAdminOverview();

  const role = user?.roles[0];
  const roleLabel = role ? terms.role(role) : '';

  const attention: { text: string; action: string; href: string; warn?: boolean }[] = [];
  const a = ov?.attention;
  if (a?.pending_approvals) {
    attention.push({ text: t('admin.att_pending', { count: a.pending_approvals }), action: t('admin.att_review'), href: '/(app)/approvals' });
  }
  if (a && (a.backup_never_downloaded || (a.backup_days_since_download ?? 0) > 7)) {
    attention.push({
      text: a.backup_never_downloaded ? t('admin.att_backup_never') : t('admin.att_backup_days', { count: a.backup_days_since_download }),
      action: t('admin.att_backup_now'), href: '/(app)/backups', warn: true,
    });
  }
  if (a?.returned_open) {
    attention.push({ text: t('admin.att_returned', { count: a.returned_open }), action: t('admin.att_view_reports'), href: '/(app)/reports' });
  }
  const dupes = a?.duplicate_pastor_districts ?? [];
  if (dupes.length === 1) {
    attention.push({ text: t('admin.att_dupes_one', { district: dupes[0].name }), action: t('admin.att_resolve'), href: '/(app)/admin/users' });
  } else if (dupes.length > 1) {
    attention.push({ text: t('admin.att_dupes_many', { count: dupes.length }), action: t('admin.att_resolve'), href: '/(app)/admin/users' });
  }

  const lastBackup = ov?.system?.last_backup_days;
  const backupLine = lastBackup == null ? t('admin.stat_backup_none') : t('admin.stat_backup_days', { count: lastBackup });
  const storagePct = ov?.system?.storage_used_pct;
  const lgPending = lgPendingCount(lg, en);
  const version = Constants.expoConfig?.version ?? '1.0.0';

  const sections: { key: string; glyph: string; title: string; hint: string; stat: string | null; chips: Chip[]; show: boolean }[] = [
    {
      key: 'users', glyph: '👤', title: t('admin.users_title'), hint: t('admin.users_hint'),
      stat: ov?.users ? t('admin.stat_users', ov.users) : null,
      show: can('users.manage'),
      chips: [
        ...(can('users.approve') ? [{ label: t('admin.chip_pending_approvals'), href: '/(app)/approvals' }] : []),
        ...(can('users.manage') ? [{ label: t('admin.chip_reset_password'), href: '/(app)/admin/users' }] : []),
        ...(can('users.manage') ? [{ label: t('admin.chip_postings'), href: '/(app)/admin/users' }] : []),
      ],
    },
    {
      key: 'teams', glyph: '👥', title: t('admin.teams_title'), hint: t('admin.teams_hint'),
      stat: ov?.teams ? t('admin.stat_teams', { departments: ov.teams.departments, delegations: ov.teams.active_delegations }) : null,
      show: can('departments.manage') || can('users.manage') || can('delegations.manage'),
      chips: [
        ...(can('departments.manage') ? [{ label: t('admin.chip_departments'), href: '/(app)/admin/teams?tab=departments' }] : []),
        ...(can('users.manage') ? [{ label: t('admin.chip_zone_leaders'), href: '/(app)/admin/teams?tab=zones' }] : []),
        ...(can('delegations.manage') ? [{ label: t('admin.chip_delegations'), href: '/(app)/admin/teams?tab=delegations' }] : []),
      ],
    },
    {
      key: 'structure', glyph: '🌳', title: t('structure.card_title'), hint: t('structure.card_hint'),
      stat: null,
      show: can('structure.manage'),
      chips: [
        { label: t('structure.chip_tree'), href: '/(app)/admin/structure' },
        { label: t('structure.chip_types'), href: '/(app)/admin/structure?tab=types' },
      ],
    },
    {
      key: 'settings', glyph: '⚙', title: t('settings.card_title'), hint: t('settings.card_hint'),
      stat: null,
      show: can('settings.manage'),
      chips: [
        { label: t('settings.chip_organisation'), href: '/(app)/admin/settings?section=organisation' },
        { label: t('settings.chip_calendar'), href: '/(app)/admin/settings?section=calendar' },
        { label: t('settings.nav_translations'), href: '/(app)/admin/translations' },
        { label: t('settings.nav_terminology'), href: '/(app)/admin/terminology' },
      ],
    },
    {
      key: 'reference', glyph: '⇄', title: t('admin.reference_title'), hint: t('admin.reference_hint'),
      stat: ov?.reference ? t(ov.reference.targets_set ? 'admin.stat_reference' : 'admin.stat_reference_unset', { code: ov.reference.default_currency ?? '—', year: ov.reference.targets_year }) : null,
      show: can('currencies.manage') || can('targets.manage'),
      chips: [
        ...(can('currencies.manage') ? [{ label: t('admin.chip_currencies'), href: '/(app)/admin/reference?tab=currencies' }] : []),
        ...(can('targets.manage') ? [{ label: t('admin.chip_targets'), href: '/(app)/admin/reference?tab=targets' }] : []),
        ...(can('users.manage') ? [{ label: t('admin.chip_churches'), href: '/(app)/churches' }] : []),
      ],
    },
    {
      key: 'forms', glyph: '📋', title: t('admin.builder_title'), hint: t('admin.builder_hint'),
      stat: ov?.forms ? t('admin.stat_forms', { count: ov.forms.published, drafts: ov.forms.draft_versions }) : null,
      show: can('forms.design'),
      chips: [
        { label: t('admin.chip_open_builder'), href: '/(app)/admin/forms' },
        { label: t('admin.chip_drafts'), href: '/(app)/admin/forms' },
        { label: t('admin.chip_templates'), href: '/(app)/admin/forms' },
      ],
    },
    {
      key: 'system', glyph: '✓', title: t('admin.system_title'), hint: t('admin.system_hint'),
      stat: backupLine,
      show: can('audit.view') || can('settings.manage') || can('data.purge') || can('backups.manage'),
      chips: [
        ...(can('backups.manage') ? [{ label: t('admin.chip_backups'), href: '/(app)/backups' }] : []),
        ...(can('audit.view') ? [{ label: t('admin.chip_audit'), href: '/(app)/admin/system?tab=audit' }] : []),
        ...(can('settings.manage') ? [{ label: t('admin.chip_import'), href: '/(app)/admin/system?tab=import' }] : []),
        ...(can('data.purge') ? [{ label: t('admin.chip_purge'), href: '/(app)/admin/system?tab=support', danger: true }] : []),
      ],
    },
  ].filter((s) => s.show);

  return (
    <Screen>
      <View style={[styles.page, !wide && styles.pageNarrow]}>
        <View style={[styles.headerRow, !wide && styles.headerCol]}>
          <View style={{ flex: 1 }}>
            <Text style={[styles.title, { color: theme.text }]}>{t('admin.title')}</Text>
            <Text style={[styles.subtitle, { color: theme.textSoft }]}>
              {user?.conference?.name}{roleLabel ? ` · ${roleLabel}` : ''}
            </Text>
          </View>
          <View style={styles.chipRow}>
            {can('users.manage') ? <ChipLink chip={{ label: t('admin.quick_add_user'), href: '/(app)/admin/users?new=1' }} accent={theme.accent} /> : null}
            {can('announcements.send') ? <ChipLink chip={{ label: t('admin.quick_new_announcement'), href: '/(app)/announcements?tab=new' }} accent={theme.accent} /> : null}
            {can('forms.design') ? <ChipLink chip={{ label: t('admin.quick_create_form'), href: '/(app)/admin/forms' }} accent={theme.accent} /> : null}
          </View>
        </View>

        {attention.length > 0 ? (
          <>
            <Text style={[styles.sectionLabel, { color: theme.text }]}>{t('admin.attention_title')}</Text>
            <View style={styles.attRow}>
              {attention.map((item, i) => (
                <GlassCard key={`att-${i}`} style={[styles.attCard, { minWidth: wide ? 0 : '100%', flexBasis: wide ? 220 : '100%' }]}>
                  <Text style={[styles.attText, { color: theme.text }]}>{item.text}</Text>
                  <Pressable
                    accessibilityRole="button"
                    onPress={() => router.push(item.href as never)}
                    style={[styles.attBtn, { backgroundColor: item.warn ? Colors.warning : Colors.navy }]}
                  >
                    <Text style={styles.attBtnText}>{item.action}</Text>
                  </Pressable>
                </GlassCard>
              ))}
            </View>
          </>
        ) : null}

        <View style={styles.grid}>
          {sections.map((s) => (
            <GlassCard key={s.key} style={[styles.sectionCard, { flexBasis: wide ? '48%' : '100%' }]}>
              <View style={styles.cardHead}>
                <View style={[styles.iconTile, { backgroundColor: theme.inputBg }]}>
                  <Text style={styles.iconGlyph}>{s.glyph}</Text>
                </View>
                <Text style={[styles.cardTitle, { color: theme.text }]}>{s.title}</Text>
              </View>
              <Text style={[styles.cardHint, { color: theme.textSoft }]}>{s.hint}</Text>
              {s.stat ? <Text style={[styles.cardStat, { color: theme.accent }]}>{s.stat}</Text> : null}
              <View style={styles.chipRow}>
                {s.chips.map((c, i) => <ChipLink key={`${s.key}-${i}`} chip={c} accent={theme.accent} />)}
              </View>
            </GlassCard>
          ))}
        </View>

        <GlassCard style={styles.footerStrip}>
          <View style={styles.footerRow}>
            {storagePct != null ? (
              <View style={styles.footerItem}>
                <Text style={[styles.footerText, { color: theme.text }]}>{t('admin.footer_storage', { pct: storagePct })}</Text>
                <View style={[styles.storageTrack, { backgroundColor: theme.inputBg }]}>
                  <View style={[styles.storageFill, { width: `${Math.min(100, storagePct)}%`, backgroundColor: theme.accent }]} />
                </View>
              </View>
            ) : null}
            <Text style={[styles.footerText, { color: theme.textSoft }]}>{backupLine}</Text>
            <Text style={[styles.footerText, { color: theme.textSoft }]}>
              {lgPending > 0 ? t('admin.footer_language_review', { count: lgPending }) : t('admin.footer_language')}
            </Text>
            <Text style={[styles.footerText, { color: theme.textSoft }]}>{t('admin.footer_version', { version })}</Text>
          </View>
        </GlassCard>
      </View>
    </Screen>
  );
}

const styles = StyleSheet.create({
  page: { width: '100%', maxWidth: 1100, alignSelf: 'center' },
  pageNarrow: { maxWidth: 720 },
  headerRow: { flexDirection: 'row', alignItems: 'flex-start', gap: 12, marginBottom: 16 },
  headerCol: { flexDirection: 'column' },
  title: { fontSize: FontSize.xl, fontFamily: Fonts.heading },
  subtitle: { fontSize: FontSize.sm, fontFamily: Fonts.body, marginTop: 2 },
  sectionLabel: { fontSize: FontSize.base, fontFamily: Fonts.headingSemi, marginBottom: 8 },
  attRow: { flexDirection: 'row', flexWrap: 'wrap', gap: 10, marginBottom: 14 },
  attCard: { flexGrow: 1, padding: 14, gap: 10 },
  attText: { fontSize: FontSize.sm, fontFamily: Fonts.bodyMedium, lineHeight: 20 },
  attBtn: { minHeight: 44, justifyContent: 'center', alignSelf: 'flex-start', borderRadius: Radius.control, paddingHorizontal: 14, paddingVertical: 8 },
  attBtnText: { color: Colors.white, fontFamily: Fonts.bodySemi, fontSize: FontSize.sm },
  grid: { flexDirection: 'row', flexWrap: 'wrap', gap: 12 },
  sectionCard: { flexGrow: 1, padding: Spacing(4) },
  cardHead: { flexDirection: 'row', alignItems: 'center', gap: 10 },
  iconTile: { width: 40, height: 40, borderRadius: 12, alignItems: 'center', justifyContent: 'center' },
  iconGlyph: { fontSize: 18 },
  cardTitle: { fontSize: FontSize.base, fontFamily: Fonts.headingSemi },
  cardHint: { fontSize: FontSize.sm, fontFamily: Fonts.body, marginTop: 6 },
  cardStat: { fontSize: FontSize.sm, fontFamily: Fonts.bodyBold, marginTop: 6 },
  chipRow: { flexDirection: 'row', flexWrap: 'wrap', gap: 8, marginTop: 10 },
  chip: { minHeight: 44, justifyContent: 'center', borderRadius: Radius.pill, paddingHorizontal: 12, paddingVertical: 6 },
  chipText: { fontSize: FontSize.xs, fontFamily: Fonts.bodySemi },
  footerStrip: { marginTop: 16, paddingVertical: 12 },
  footerRow: { flexDirection: 'row', flexWrap: 'wrap', alignItems: 'center', gap: 18 },
  footerItem: { flexDirection: 'row', alignItems: 'center', gap: 8 },
  footerText: { fontSize: FontSize.xs, fontFamily: Fonts.body },
  storageTrack: { width: 70, height: 6, borderRadius: 3, overflow: 'hidden' },
  storageFill: { height: 6, borderRadius: 3 },
});
