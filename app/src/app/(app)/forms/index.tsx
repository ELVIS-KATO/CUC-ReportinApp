import { router } from 'expo-router';
import { useMemo, useState } from 'react';
import { Pressable, StyleSheet, Text, useWindowDimensions, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { Colors, FontSize, Fonts, Radius } from '../../../constants/theme';
import { useDraft, useMyForms, useMyFormsMeta } from '../../../features/forms/api';
import type { MyFormItem } from '../../../features/forms/types';
import { startFailText } from '../../../features/structure/model';
import { CYCLES } from '../../../features/reports/periods';
import { ApiError } from '../../../lib/api';
import { useAuth } from '../../../lib/auth';
import { useTheme } from '../../../lib/theme';
import { GlassCard } from '../../../ui/GlassCard';
import { MiniRing } from '../../../ui/MiniRing';
import { NeuButton } from '../../../ui/NeuButton';
import { ProgressBar } from '../../../ui/ProgressBar';
import { Screen } from '../../../ui/Screen';
import { SegmentedControl } from '../../../ui/SegmentedControl';
import { StatusBadge } from '../../../ui/StatusBadge';
import { EmptyState, ErrorState, OfflineBanner, SkeletonBlock } from '../../../ui/states';

const WIDE = 900;
const DAY = 86_400_000;

function daysLeft(dueOn: string): number {
  return Math.max(0, Math.ceil((new Date(`${dueOn}T00:00:00`).getTime() - Date.now()) / DAY));
}

function shortDate(dueOn: string): string {
  return new Date(`${dueOn}T00:00:00`).toLocaleDateString(undefined, { day: 'numeric', month: 'short' });
}

function ordinal(n: number): string {
  return ['First', 'Second', 'Third', 'Fourth', 'Fifth'][n] ?? `${n + 1}th`;
}

/** My Forms — hero "next to finish", cycle-grouped cards and a reminders panel. */
export default function MyFormsScreen() {
  const [showPast, setShowPast] = useState(false);
  const { data, isLoading, error, refetch } = useMyForms(true, showPast);
  const { data: meta } = useMyFormsMeta();
  const { user } = useAuth();
  const draft = useDraft();
  const { t } = useTranslation();
  const { theme } = useTheme();
  const { width } = useWindowDimensions();
  const wide = width >= WIDE;
  const [cycleTab, setCycleTab] = useState('monthly');

  const items = useMemo(() => data ?? [], [data]);
  const posting = user?.postings?.[0];
  const scopeLine = posting ? `${posting.district.name} · ${posting.zone.name}` : (user?.conference?.name ?? '');

  const open = (item: MyFormItem) => {
    if (item.submission_id) {
      router.push(`/(app)/forms/${item.submission_id}` as never);
      return;
    }
    draft.mutate(
      { formKey: item.form.key, periodId: item.period.id },
      { onSuccess: (d) => router.push(`/(app)/forms/${d.submission.id}` as never) },
    );
  };

  // Hero = first attention-sorted item still owed; everything submitted hides it.
  const hero = items.find((i) => !['submitted', 'late'].includes(i.display_status));

  const groups = useMemo(() => {
    const out: { cycle: string; periodLabel: string; items: MyFormItem[] }[] = [];
    for (const cycle of CYCLES) {
      const list = items.filter((i) => i.form.cycle === cycle);
      if (list.length > 0) out.push({ cycle, periodLabel: list[0].period.label, items: list });
    }
    const rest = items.filter((i) => !CYCLES.includes(i.form.cycle as typeof CYCLES[number]));
    if (rest.length > 0) out.push({ cycle: 'other', periodLabel: '', items: rest });
    return out;
  }, [items]);

  const cardAction = (item: MyFormItem) =>
    item.display_status === 'submitted' || item.display_status === 'late' ? 'view'
      : item.display_status === 'not_started' ? 'start' : 'continue';

  const remindersPanel = hero ? (
    <RemindersPanel item={hero} before={meta?.reminder_days_before ?? [7]} after={meta?.reminder_days_after ?? [5]} />
  ) : null;

  const activeCycle = groups.some((g) => g.cycle === cycleTab) ? cycleTab : groups[0]?.cycle;
  const visibleGroups = wide ? groups : groups.filter((g) => g.cycle === activeCycle);

  const list = (
    <>
      {visibleGroups.map((g) => (
        <View key={g.cycle} style={styles.group}>
          <Text style={[styles.groupTitle, { color: theme.text }]}>
            {t(`forms.cycle_${g.cycle}`, g.cycle)} · {t('forms.n_forms', { count: g.items.length })}
            {g.periodLabel ? ` · ${g.periodLabel}` : ''}
          </Text>
          <View style={[styles.cardGrid, wide && styles.cardGridWide]}>
            {g.items.map((item) => (
              <FormCard key={`${item.form.key}-${item.period.id}`} item={item} action={cardAction(item)} onOpen={open} pending={draft.isPending} wide={wide} />
            ))}
          </View>
        </View>
      ))}
    </>
  );

  return (
    <Screen>
      <Text style={[styles.title, { color: theme.text }]}>{t('forms.title')}</Text>
      {scopeLine ? (
        <Text style={[styles.scope, { color: theme.textSoft }]}>{scopeLine} · {t('forms.shared_note')}</Text>
      ) : null}

      <View style={styles.pastRow}>
        <Pressable
          accessibilityRole="button"
          accessibilityState={{ selected: showPast }}
          onPress={() => setShowPast((v) => !v)}
          style={[styles.pastToggle, { borderColor: showPast ? theme.accent : theme.glassBorder, backgroundColor: theme.inputBg }]}
        >
          <Text style={[styles.pastToggleText, { color: showPast ? theme.accent : theme.textSoft }]}>
            {showPast ? t('forms.hide_past') : t('forms.show_past')}
          </Text>
        </Pressable>
      </View>

      {error instanceof ApiError && error.status === 0 ? <OfflineBanner /> : null}
      {isLoading ? <SkeletonBlock lines={4} /> : null}
      {error && !(error instanceof ApiError && error.status === 0) ? (
        <ErrorState message={error.message} onRetry={() => void refetch()} />
      ) : null}
      {draft.error ? <Text accessibilityRole="alert" style={[styles.startError, { color: theme.danger }]}>{startFailText(draft.error, (k) => t(k), t('fill.start_failed'))}</Text> : null}
      {!isLoading && !error && items.length === 0 ? (
        <EmptyState title={t('forms.empty_title')} hint={t('forms.empty_hint')} />
      ) : null}

      {hero ? (
        <GlassCard style={styles.hero}>
          <View style={styles.heroRow}>
            <MiniRing pct={hero.completeness_pct} size={72} color={Colors.teal} track={theme.inputBg} />
            <View style={styles.heroMid}>
              <Text style={styles.heroLabel}>{t('forms.next_to_finish')}</Text>
              <Text style={[styles.heroTitle, { color: theme.text }]} numberOfLines={2}>
                {hero.form.title} · {hero.period.label}
              </Text>
              <Text style={[styles.heroGoes, { color: theme.textSoft }]}>
                {t('forms.goes_to', { who: hero.form.goes_to ?? t('forms.goes_officers') })}
              </Text>
            </View>
            <View style={styles.heroRight}>
              <Text style={[styles.heroDays, { color: theme.text }]}>
                {t('forms.days_left', { count: daysLeft(hero.period.due_on) })}
              </Text>
              <Text style={[styles.heroDue, { color: theme.textSoft }]}>{t('common.due', { date: `${hero.period.due_on} 23:59` })}</Text>
              {wide ? (
                <View style={styles.heroBtn}>
                  <NeuButton title={t('common.continue')} onPress={() => open(hero)} disabled={draft.isPending} />
                </View>
              ) : null}
            </View>
          </View>
          {!wide ? (
            <NeuButton title={t('common.continue')} onPress={() => open(hero)} disabled={draft.isPending} />
          ) : null}
        </GlassCard>
      ) : null}

      {!wide ? (
        <View style={{ marginBottom: 12 }}>
          <SegmentedControl
            options={groups.map((g) => ({ value: g.cycle, label: `${t(`forms.cycle_${g.cycle}`, g.cycle)} · ${g.items.length}` }))}
            value={cycleTab}
            onChange={setCycleTab}
          />
        </View>
      ) : null}

      {wide ? (
        <View style={styles.columns}>
          <View style={{ flex: 1 }}>{list}</View>
          <View style={styles.sideCol}>{remindersPanel}</View>
        </View>
      ) : (
        <>
          {list}
          {remindersPanel}
        </>
      )}
    </Screen>
  );
}

function FormCard({ item, action, onOpen, pending, wide }: {
  item: MyFormItem; action: 'continue' | 'start' | 'view'; onOpen: (i: MyFormItem) => void; pending: boolean; wide: boolean;
}) {
  const { t } = useTranslation();
  const { theme } = useTheme();
  const left = daysLeft(item.period.due_on);
  const sent = item.display_status === 'submitted' || item.display_status === 'late';

  return (
    <GlassCard style={[styles.card, wide && styles.cardWide]}>
      <View style={styles.cardHead}>
        <Text style={[styles.cardTitle, { color: theme.text }]} numberOfLines={2}>
          {item.form.title} · {item.period.label}
        </Text>
        <View style={styles.badgeWrap}>
          <StatusBadge status={item.display_status} />
          {!sent && item.completeness_pct > 0 ? (
            <Text style={[styles.badgePct, { color: theme.textSoft }]}>{Math.round(item.completeness_pct)}%</Text>
          ) : null}
        </View>
      </View>
      <Text style={[styles.goes, { color: theme.textSoft }]}>
        {t('forms.goes_to', { who: item.form.goes_to ?? t('forms.goes_officers') })}
      </Text>
      <ProgressBar pct={item.completeness_pct} />
      <View style={styles.cardFoot}>
        <View style={styles.leftPill}>
          <Text style={[styles.leftPillText, { color: theme.accent }]}>
            {sent
              ? t('forms.sent_on', { date: item.submitted_at ? shortDate(item.submitted_at.slice(0, 10)) : '—' })
              : t('forms.days_left', { count: left })}
          </Text>
        </View>
        <Text style={[styles.dueText, { color: theme.textSoft }]}>{t('common.due', { date: shortDate(item.period.due_on) })}</Text>
        <Pressable
          accessibilityRole="button"
          onPress={() => onOpen(item)}
          disabled={pending}
          style={[styles.actionBtn, action === 'view' && styles.actionBtnGhost]}
        >
          <Text style={[styles.actionText, action === 'view' && styles.actionTextGhost]}>
            {action === 'continue' ? t('common.continue') : action === 'start' ? t('forms.start_report') : t('common.view')}
          </Text>
        </Pressable>
      </View>
    </GlassCard>
  );
}

function RemindersPanel({ item, before, after }: { item: MyFormItem; before: number[]; after: number[] }) {
  const { t } = useTranslation();
  const { theme } = useTheme();
  const due = new Date(`${item.period.due_on}T00:00:00`);
  const rows: { date: string; text: string }[] = [];

  [...before].sort((a, b) => b - a).forEach((d, i) => {
    rows.push({
      date: shortDate(new Date(due.getTime() - d * DAY).toISOString().slice(0, 10)),
      text: t('forms.reminder_before', { ordinal: ordinal(i), days: d }),
    });
  });
  rows.push({ date: shortDate(item.period.due_on), text: t('forms.due_line') });
  rows.push({
    date: shortDate(new Date(due.getTime() + DAY).toISOString().slice(0, 10)),
    text: t('forms.late_line'),
  });
  [...after].sort((a, b) => a - b).forEach((d) => {
    rows.push({
      date: shortDate(new Date(due.getTime() + d * DAY).toISOString().slice(0, 10)),
      text: t('forms.reminder_after', { days: d }),
    });
  });

  return (
    <GlassCard style={styles.reminders}>
      <Text style={[styles.remindersTitle, { color: theme.text }]}>{t('forms.reminders_title')}</Text>
      <Text style={[styles.remindersHint, { color: theme.textSoft }]}>{t('forms.reminders_hint')}</Text>
      {rows.map((r, i) => (
        <View key={i} style={[styles.reminderRow, { borderBottomColor: theme.glassBorder }]}>
          <Text style={[styles.reminderDate, { color: theme.text }]}>{r.date}</Text>
          <Text style={[styles.reminderText, { color: theme.textSoft }]}>{r.text}</Text>
        </View>
      ))}
    </GlassCard>
  );
}

const styles = StyleSheet.create({
  startError: { fontFamily: Fonts.bodyMedium, fontSize: FontSize.sm, marginBottom: 10 },
  pastRow: { flexDirection: 'row', marginBottom: 12 },
  pastToggle: { minHeight: 44, justifyContent: 'center', borderWidth: 1, borderRadius: Radius.pill, paddingHorizontal: 14, paddingVertical: 6 },
  pastToggleText: { fontSize: FontSize.xs, fontFamily: Fonts.bodySemi },
  title: { fontSize: FontSize.xl, fontFamily: Fonts.headingExtra, marginBottom: 4 },
  scope: { fontSize: FontSize.xs, fontFamily: Fonts.body, marginBottom: 14 },
  hero: { padding: 16, marginBottom: 16 },
  heroRow: { flexDirection: 'row', alignItems: 'center', gap: 14 },
  heroMid: { flex: 1 },
  heroLabel: { fontSize: FontSize.xs, fontFamily: Fonts.bodySemi, color: Colors.teal, letterSpacing: 1, textTransform: 'uppercase' },
  heroTitle: { fontSize: FontSize.base, fontFamily: Fonts.headingSemi, marginTop: 4 },
  heroGoes: { fontSize: FontSize.xs, fontFamily: Fonts.body, marginTop: 4 },
  heroRight: { alignItems: 'flex-end', gap: 4 },
  heroDays: { fontSize: FontSize.xl, fontFamily: Fonts.headingExtra },
  heroDue: { fontSize: FontSize.xs, fontFamily: Fonts.body },
  heroBtn: { marginTop: 4 },
  columns: { flexDirection: 'row', gap: 16, alignItems: 'flex-start' },
  sideCol: { width: 300 },
  group: { marginBottom: 18 },
  groupTitle: { fontSize: FontSize.base, fontFamily: Fonts.headingSemi, marginBottom: 10 },
  cardGrid: { gap: 10 },
  cardGridWide: { flexDirection: 'row', flexWrap: 'wrap' },
  card: { padding: 14 },
  cardWide: { flexBasis: '48%', flexGrow: 1 },
  cardHead: { flexDirection: 'row', alignItems: 'flex-start', gap: 8, marginBottom: 4 },
  cardTitle: { flex: 1, fontSize: FontSize.base, fontFamily: Fonts.bodySemi },
  badgeWrap: { flexDirection: 'row', alignItems: 'center', gap: 6 },
  badgePct: { fontSize: FontSize.xs, fontFamily: Fonts.bodySemi },
  goes: { fontSize: FontSize.xs, fontFamily: Fonts.body, marginBottom: 8 },
  cardFoot: { flexDirection: 'row', alignItems: 'center', gap: 10, marginTop: 10 },
  leftPill: { borderWidth: 1, borderColor: Colors.teal, borderRadius: Radius.pill, paddingHorizontal: 10, paddingVertical: 4 },
  leftPillText: { fontSize: FontSize.xs, fontFamily: Fonts.bodySemi },
  dueText: { flex: 1, fontSize: FontSize.xs, fontFamily: Fonts.body, textAlign: 'right' },
  actionBtn: { minHeight: 44, justifyContent: 'center', backgroundColor: Colors.navy, borderRadius: Radius.control, paddingHorizontal: 16, paddingVertical: 8, minWidth: 88, alignItems: 'center' },
  actionBtnGhost: { backgroundColor: 'transparent', borderWidth: 1, borderColor: Colors.mist },
  actionText: { color: Colors.white, fontSize: FontSize.sm, fontFamily: Fonts.bodySemi },
  actionTextGhost: { color: Colors.navy },
  reminders: { padding: 16 },
  remindersTitle: { fontSize: FontSize.base, fontFamily: Fonts.headingSemi },
  remindersHint: { fontSize: FontSize.xs, fontFamily: Fonts.body, marginTop: 4, marginBottom: 8 },
  reminderRow: { flexDirection: 'row', gap: 12, paddingVertical: 8, borderBottomWidth: 1 },
  reminderDate: { width: 52, fontSize: FontSize.sm, fontFamily: Fonts.bodyBold },
  reminderText: { flex: 1, fontSize: FontSize.sm, fontFamily: Fonts.body },
});
