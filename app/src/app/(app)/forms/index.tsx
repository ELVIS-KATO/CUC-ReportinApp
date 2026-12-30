import { router } from 'expo-router';
import { useMemo, useState } from 'react';
import { Pressable, StyleSheet, Text, useWindowDimensions, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { FontSize, Fonts, Radius } from '../../../constants/theme';
import { queueRow, type QueueRow } from '../../../features/forms/queueRow';
import { useQueueStates } from '../../../features/forms/useQueueStates';
import { NotSentCard } from '../../../features/forms/NotSentCard';
import { useNotSent } from '../../../features/forms/useNotSent';
import type { QueueStates } from '../../../offline/queue';
import { useDraft, useMyForms, useMyFormsMeta } from '../../../features/forms/api';
import { dueText } from '../../../features/forms/dueText';
import { attentionOrder, isOwed, itemKey, defaultFilter, refusedFilter, departmentGroups, filtersFor, inFilter, itemsForView, ordinalKey, quarterEndPending, type DepartmentGroup } from '../../../features/forms/myFormsModel';
import type { MyFormItem } from '../../../features/forms/types';
import { startFailText } from '../../../features/structure/model';
import { useCurrentChurch } from '../../../lib/CurrentChurchProvider';
import { cardChurch, draftChurchId, subjectChurchId } from '../../../features/treasury/live/church';
import { NoAccess } from '../../../features/treasury/live/parts';
import { useAuth } from '../../../lib/auth';
import { isReader } from '../../../lib/reading';
import { isSent, reportTone } from '../../../lib/reportTone';
import { useTheme } from '../../../lib/theme';
import { useViewScope } from '../../../lib/ViewScopeProvider';
import { addDaysYmd } from '../../../lib/confDate';
import { useConfDate } from '../../../lib/useConfDate';
import { GlassCard } from '../../../ui/GlassCard';
import { Icon } from '../../../ui/Icon';
import { MiniRing } from '../../../ui/MiniRing';
import { NeuButton } from '../../../ui/NeuButton';
import { Screen } from '../../../ui/Screen';
import { ToneBadge } from '../../../ui/ToneBadge';
import { EmptyState, LoadNotice, SkeletonBlock } from '../../../ui/states';
import { formName } from '../../../lib/formName';

const WIDE = 900;
const NONE: MyFormItem[] = [];

/** My Forms: the next report to finish, a filter by cycle, one card per department and a reminders panel (L173). */
export default function MyFormsScreen() {
  const [showPast, setShowPast] = useState(false);
  const { user } = useAuth();
  // L348: a system owner reads reports and fills none (D101).
  const reader = isReader(user);
  const myForms = useMyForms(!reader, showPast);
  const { data, isLoading, error } = myForms;
  const { data: meta } = useMyFormsMeta(!reader);
  const draft = useDraft();
  const { churches } = useCurrentChurch();
  const { t } = useTranslation();
  const { theme } = useTheme();
  const { width } = useWindowDimensions();
  const wide = width >= WIDE;
  const [picked, setPicked] = useState<string | null>(null);
  const [openCards, setOpenCards] = useState<Record<string, boolean>>({});

  // L185: My Forms follows the view (district and church reports, or zone reports only).
  const { station, scope } = useViewScope();
  const cd = useConfDate();
  const items = useMemo(() => itemsForView(data ?? [], { station, scope }), [data, station, scope]);
  // L208.2: queued reports the server's list does not have, against the whole list, not only this view's.
  const notSent = useNotSent(data ?? (error ? NONE : undefined));
  const posting = user?.postings?.[0];
  const scopeLine = posting ? `${posting.district.name} · ${posting.zone.name}` : (user?.conference?.name ?? '');

  const open = (item: MyFormItem) => {
    if (item.submission_id) {
      // L319.2: a closed draft opens on the report page, which only reads.
      router.push(`/(app)/${item.closed ? 'reports' : 'forms'}/${item.submission_id}` as never);
      return;
    }
    draft.mutate(
      { formKey: item.form.key, periodId: item.period.id, churchId: draftChurchId(churches, subjectChurchId(item.subject)) },
      { onSuccess: (d) => router.push(`/(app)/forms/${d.submission.id}` as never) },
    );
  };

  // Hero = first attention-sorted item still owed; everything submitted hides it.
  const hero = attentionOrder(items)[0];

  const filters = useMemo(() => filtersFor(items), [items]);
  const queue = useQueueStates();
  const filter = picked && filters.includes(picked) ? picked : refusedFilter(items, filters, queue) ?? defaultFilter(items);
  const dot = quarterEndPending(items);
  const shown = useMemo(() => items.filter((i) => inFilter(i, filter)), [items, filter]);
  const groups = useMemo(() => departmentGroups(shown), [shown]);
  // The first department that still has something to send opens by itself; a tap toggles any card.
  const firstOpen = groups.find((g) => g.toSend > 0)?.key;
  // L207.3: a card with unsent or refused changes opens too, so they are not hidden in a closed one.
  const isOpen = (g: DepartmentGroup) => openCards[g.key] ?? (g.key === firstOpen || g.items.some((i) => queueRow(i, queue) !== null));

  const remindersPanel = hero ? (
    <RemindersPanel item={hero} before={meta?.reminder_days_before ?? [7]} after={meta?.reminder_days_after ?? [5]} />
  ) : null;

  const list = groups.map((g) => (
    <DepartmentCard
      key={g.key}
      group={g}
      open={isOpen(g)}
      onToggle={() => setOpenCards((s) => ({ ...s, [g.key]: !isOpen(g) }))}
      onOpenForm={open}
      queue={queue}
      pending={draft.isPending}
    />
  ));

  if (reader) return <NoAccess />;
  return (
    <Screen>
      <Text style={[styles.title, { color: theme.text }]}>{t('forms.title')}</Text>
      {scopeLine ? (
        <Text style={[styles.scope, { color: theme.textSoft }]}>{scopeLine} · {t('forms.shared_note')}</Text>
      ) : null}

      <LoadNotice of={myForms} />
      {isLoading ? <SkeletonBlock lines={4} /> : null}
      {draft.error ? <Text accessibilityRole="alert" style={[styles.startError, { color: theme.danger }]}>{startFailText(draft.error, (k, v) => t(k, v ?? {}), t('fill.start_failed'))}</Text> : null}
      {!isLoading && !error && items.length === 0 && notSent.length === 0 ? (
        <EmptyState title={t('forms.empty_title')} hint={t('forms.empty_hint')} />
      ) : null}

      <NotSentCard reports={notSent} onOpen={(id) => router.push(`/(app)/forms/${id}` as never)} />

      {hero ? (
        <GlassCard style={styles.hero}>
          <View style={styles.heroRow}>
            <MiniRing pct={hero.completeness_pct} size={72} color={theme.accent} track={theme.inputBg} />
            <View style={styles.heroMid}>
              <Text style={[styles.heroLabel, { color: theme.accent }]}>{t('forms.next_to_finish')}</Text>
              <Text style={[styles.heroTitle, { color: theme.text }]} numberOfLines={2}>
                {formName(hero.form)} · {hero.period.label}
              </Text>
              {cardChurch(churches, hero.subject) ? <Text style={[styles.heroGoes, { color: theme.textSoft }]}>{cardChurch(churches, hero.subject)}</Text> : null}
              <Text style={[styles.heroGoes, { color: theme.textSoft }]}>
                {t('forms.goes_to', { who: hero.form.goes_to ?? t('forms.goes_officers') })}
              </Text>
            </View>
            <View style={styles.heroRight}>
              <ToneBadge tone={reportTone({ sent: false, daysLeft: hero.days_left })} label={dueText(t, hero.days_left)} />
              <Text style={[styles.heroDue, { color: theme.textSoft }]}>{t('common.due', { date: cd.day(hero.period.due_on, true) })}</Text>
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

      <View style={styles.filterRow} accessibilityRole="tablist">
        {filters.map((f) => {
          const active = f === filter;
          const count = items.filter((i) => inFilter(i, f) && isOwed(i)).length;
          return (
            <Pressable
              key={f}
              accessibilityRole="tab"
              accessibilityState={{ selected: active }}
              accessibilityLabel={`${t(`forms.cycle_${f}`, f)}${f === 'quarterly' && dot ? `, ${t('forms.quarter_end_pending')}` : ''}`}
              onPress={() => setPicked(f)}
              style={[styles.filter, { borderColor: active ? theme.accent : theme.borderStrong, backgroundColor: active ? theme.accent : theme.card }]}
            >
              <Text style={[styles.filterText, { color: active ? theme.onAccent : theme.text }]}>
                {t(`forms.cycle_${f}`, f)}{count > 0 ? ` · ${count}` : ''}
              </Text>
              {f === 'quarterly' && dot ? <View style={[styles.dot, { backgroundColor: active ? theme.onAccent : theme.bad }]} /> : null}
            </Pressable>
          );
        })}
        <Pressable
          accessibilityRole="button"
          accessibilityState={{ selected: showPast }}
          onPress={() => setShowPast((v) => !v)}
          style={[styles.pastToggle, { borderColor: showPast ? theme.accent : theme.borderStrong, backgroundColor: theme.card }]}
        >
          <Text style={[styles.pastToggleText, { color: showPast ? theme.accent : theme.textSoft }]}>
            {showPast ? t('forms.hide_past') : t('forms.show_past')}
          </Text>
        </Pressable>
      </View>

      {!isLoading && !error && items.length > 0 && groups.length === 0 ? (
        <Text style={[styles.emptyFilter, { color: theme.textSoft }]}>{t('forms.empty_filter')}</Text>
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

/** One department: its name, how many forms are still to send, and the forms below when it is open. */
function DepartmentCard({ group, open, onToggle, onOpenForm, pending, queue }: {
  group: DepartmentGroup; open: boolean; onToggle: () => void; onOpenForm: (i: MyFormItem) => void; pending: boolean; queue: QueueStates;
}) {
  const { t } = useTranslation();
  const { theme } = useTheme();
  const name = group.name ?? t('forms.officers_card');
  return (
    <GlassCard style={styles.deptCard}>
      <Pressable
        accessibilityRole="button"
        accessibilityState={{ expanded: open }}
        accessibilityLabel={`${name}: ${t('forms.to_send', { count: group.toSend })}`}
        onPress={onToggle}
        style={styles.deptHead}
      >
        <View style={{ flex: 1 }}>
          <Text style={[styles.deptName, { color: theme.text }]} numberOfLines={2}>{name}</Text>
          <Text style={[styles.deptMeta, { color: theme.textSoft }]}>{t('forms.n_forms', { count: group.items.length })}</Text>
        </View>
        {group.toSend > 0
          ? <ToneBadge tone={group.tone} label={t('forms.to_send', { count: group.toSend })} />
          : group.items.some((i) => i.closed)
            ? <ToneBadge tone="closed" label={t('forms.period_audited')} />
            : <ToneBadge tone="sent" label={t('forms.all_sent')} />}
        <Icon name={open ? 'chevron-up' : 'chevron-down'} size={20} color={theme.textSoft} />
      </Pressable>
      {open ? (
        <View style={styles.deptBody}>
          {group.items.map((item) => (
            <FormRow key={itemKey(item)} item={item} onOpen={onOpenForm} pending={pending} queued={queueRow(item, queue)} />
          ))}
        </View>
      ) : null}
    </GlassCard>
  );
}

function FormRow({ item, onOpen, pending, queued }: { item: MyFormItem; onOpen: (i: MyFormItem) => void; pending: boolean; queued: QueueRow | null }) {
  const { t } = useTranslation();
  const { theme } = useTheme();
  const cd = useConfDate();
  const sent = isSent(item.display_status);
  const tone = reportTone({ sent, daysLeft: item.days_left });
  const closed = !!item.closed;
  const church = cardChurch(useCurrentChurch().churches, item.subject);
  const action = sent || closed ? 'view' : item.display_status === 'not_started' ? 'start' : 'continue';
  return (
    <View style={[styles.formRow, { borderTopColor: theme.border }]}>
      <View style={styles.formText}>
        <Text style={[styles.cardTitle, { color: theme.text }]} numberOfLines={2}>{formName(item.form)} · {item.period.label}</Text>
        {church ? <Text style={[styles.goes, { color: theme.textSoft }]}>{church}</Text> : null}
        <Text style={[styles.goes, { color: theme.textSoft }]}>
          {t('forms.goes_to', { who: item.form.goes_to ?? t('forms.goes_officers') })}
          {!sent && !closed && item.completeness_pct > 0 ? ` · ${Math.round(item.completeness_pct)}%` : ''}
        </Text>
        <View style={styles.formBadges}>
          {queued ? <ToneBadge tone={queued.tone} label={t(queued.labelKey)} /> : null}
          <ToneBadge
            tone={closed ? 'closed' : tone}
            label={closed
              ? t('forms.period_audited')
              : sent
                ? t('forms.sent_on', { date: item.submitted_at ? cd.day(item.submitted_at) : '—' })
                : dueText(t, item.days_left)}
          />
          {item.quarter_end ? <Text style={[styles.qe, { color: theme.textSoft }]}>{t('forms.quarter_end')}</Text> : null}
          {closed ? null : <Text style={[styles.dueText, { color: theme.textSoft }]}>{t('common.due', { date: cd.day(item.period.due_on) })}</Text>}
        </View>
        {!sent && !closed && item.send_open === false && item.send_opens_on ? (
          <Text style={[styles.dueText, { color: theme.textSoft }]}>{t('forms.send_opens_on', { date: cd.day(item.send_opens_on, true) })}</Text>
        ) : null}
      </View>
      <Pressable
        accessibilityRole="button"
        onPress={() => onOpen(item)}
        disabled={pending}
        style={[styles.actionBtn, action === 'view' ? { backgroundColor: 'transparent', borderWidth: 1, borderColor: theme.borderStrong } : { backgroundColor: theme.accent }]}
      >
        <Text style={[styles.actionText, { color: action === 'view' ? theme.accent : theme.onAccent }]}>
          {action === 'continue' ? t('common.continue') : action === 'start' ? t('forms.start_report') : t('common.view')}
        </Text>
      </Pressable>
    </View>
  );
}

function RemindersPanel({ item, before, after }: { item: MyFormItem; before: number[]; after: number[] }) {
  const { t } = useTranslation();
  const { theme } = useTheme();
  const cd = useConfDate();
  // The date maths runs on Y-m-d strings, so the device's time zone never shifts a day (L187).
  const due = item.period.due_on.slice(0, 10);
  const rows: { date: string; text: string }[] = [];

  [...before].sort((a, b) => b - a).forEach((d, i) => {
    rows.push({
      date: cd.day(addDaysYmd(due, -d)),
      text: t('forms.reminder_before', { nth: t(ordinalKey(i)), count: d }),
    });
  });
  rows.push({ date: cd.day(due), text: t('forms.due_line') });
  rows.push({ date: cd.day(addDaysYmd(due, 1)), text: t('forms.late_line') });
  [...after].sort((a, b) => a - b).forEach((d) => {
    rows.push({ date: cd.day(addDaysYmd(due, d)), text: t('forms.reminder_after', { count: d }) });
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
  filterRow: { flexDirection: 'row', flexWrap: 'wrap', gap: 8, marginBottom: 14, alignItems: 'center' },
  filter: { minHeight: 44, flexDirection: 'row', alignItems: 'center', gap: 8, borderWidth: 1, borderRadius: Radius.pill, paddingHorizontal: 16 },
  filterText: { fontSize: FontSize.sm, fontFamily: Fonts.bodySemi },
  dot: { width: 9, height: 9, borderRadius: 5 },
  pastToggle: { minHeight: 44, justifyContent: 'center', borderWidth: 1, borderRadius: Radius.pill, paddingHorizontal: 14 },
  pastToggleText: { fontSize: FontSize.xs, fontFamily: Fonts.bodySemi },
  emptyFilter: { fontSize: FontSize.sm, fontFamily: Fonts.body, marginBottom: 12 },
  title: { fontSize: FontSize.xl, fontFamily: Fonts.headingExtra, marginBottom: 4 },
  scope: { fontSize: FontSize.xs, fontFamily: Fonts.body, marginBottom: 14 },
  hero: { padding: 16, marginBottom: 16 },
  heroRow: { flexDirection: 'row', alignItems: 'center', gap: 14 },
  heroMid: { flex: 1, minWidth: 0 },
  heroLabel: { fontSize: FontSize.xs, fontFamily: Fonts.bodySemi, letterSpacing: 1, textTransform: 'uppercase' },
  heroTitle: { fontSize: FontSize.base, fontFamily: Fonts.headingSemi, marginTop: 4 },
  heroGoes: { fontSize: FontSize.xs, fontFamily: Fonts.body, marginTop: 4 },
  heroRight: { alignItems: 'flex-end', gap: 4, flexShrink: 0 },
  heroDue: { fontSize: FontSize.xs, fontFamily: Fonts.body },
  heroBtn: { marginTop: 4 },
  columns: { flexDirection: 'row', gap: 16, alignItems: 'flex-start' },
  sideCol: { width: 300 },
  deptCard: { padding: 0, marginBottom: 12, overflow: 'hidden' },
  deptHead: { minHeight: 64, flexDirection: 'row', alignItems: 'center', gap: 10, paddingHorizontal: 16, paddingVertical: 10 },
  deptName: { fontSize: FontSize.base, fontFamily: Fonts.headingSemi },
  deptMeta: { fontSize: FontSize.xs, fontFamily: Fonts.body, marginTop: 2 },
  deptBody: { paddingHorizontal: 16, paddingBottom: 6 },
  formRow: { flexDirection: 'row', alignItems: 'center', gap: 12, paddingVertical: 12, borderTopWidth: StyleSheet.hairlineWidth },
  formText: { flex: 1, minWidth: 0, gap: 4 },
  formBadges: { flexDirection: 'row', flexWrap: 'wrap', alignItems: 'center', gap: 8 },
  qe: { fontSize: FontSize.xs, fontFamily: Fonts.bodySemi },
  cardTitle: { fontSize: FontSize.base, fontFamily: Fonts.bodySemi },
  goes: { fontSize: FontSize.xs, fontFamily: Fonts.body },
  dueText: { fontSize: FontSize.xs, fontFamily: Fonts.body },
  actionBtn: { minHeight: 44, justifyContent: 'center', borderRadius: Radius.control, paddingHorizontal: 16, paddingVertical: 8, minWidth: 88, alignItems: 'center' },
  actionText: { fontSize: FontSize.sm, fontFamily: Fonts.bodySemi },
  reminders: { padding: 16 },
  remindersTitle: { fontSize: FontSize.base, fontFamily: Fonts.headingSemi },
  remindersHint: { fontSize: FontSize.xs, fontFamily: Fonts.body, marginTop: 4, marginBottom: 8 },
  reminderRow: { flexDirection: 'row', gap: 12, paddingVertical: 8, borderBottomWidth: 1 },
  reminderDate: { width: 52, fontSize: FontSize.sm, fontFamily: Fonts.bodyBold },
  reminderText: { flex: 1, fontSize: FontSize.sm, fontFamily: Fonts.body },
});
