import { Pressable, StyleSheet, Text, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { FontSize, Fonts } from '../../constants/theme';
import { isSent, reportTone } from '../../lib/reportTone';
import { useTheme } from '../../lib/theme';
import { useCurrentChurch } from '../../lib/CurrentChurchProvider';
import { cardChurch } from '../treasury/live/church';
import { GlassCard } from '../../ui/GlassCard';
import { NeuButton } from '../../ui/NeuButton';
import { ToneBadge } from '../../ui/ToneBadge';
import { dueText } from '../forms/dueText';
import { useConfDate } from '../../lib/useConfDate';
import type { MyFormItem } from '../forms/types';
import { HOME_REMINDERS, itemKey, topReminders } from '../forms/myFormsModel';
import { queueRow } from '../forms/queueRow';
import { useQueueStates } from '../forms/useQueueStates';
import { NotSentRow } from '../forms/NotSentRow';
import { useNotSent } from '../forms/useNotSent';
import { formName } from '../../lib/formName';

/**
 * L172: every report of the current and open periods that is not yet sent, soonest due first, coloured by the
 * L173 rule. Tapping a reminder opens the report. Nothing to send: "Everything is sent."
 */
export function RemindersCard({ items, listed, onOpen, onOpenReport, onSeeAll, busy }: {
  items: MyFormItem[];
  /** The whole server list, undefined while it loads: a queued report not in it shows first (L208.2). */
  listed: MyFormItem[] | undefined;
  onOpen: (item: MyFormItem) => void;
  onOpenReport: (submissionId: number) => void;
  onSeeAll: () => void;
  busy?: boolean;
}) {
  const { t } = useTranslation();
  const cd = useConfDate();
  const { theme } = useTheme();
  const states = useQueueStates();
  const { churches } = useCurrentChurch();
  const notSent = useNotSent(listed);
  const due = topReminders(items, Math.max(0, HOME_REMINDERS - notSent.length), states);
  const { shown } = due;
  const total = due.total + notSent.length;
  const more = due.more;
  return (
    <GlassCard style={styles.card}>
      <View style={styles.head}>
        <Text style={[styles.title, { color: theme.text }]} accessibilityRole="header">{t('dashboard.reminders_title')}</Text>
        {total > 0 ? <Text style={[styles.count, { color: theme.textSoft }]}>{t('dashboard.reminders_count', { count: total })}</Text> : null}
      </View>
      {total === 0 ? (
        <View style={styles.doneRow}>
          <ToneBadge tone="sent" label={t('dashboard.reminders_done')} />
        </View>
      ) : null}
      {notSent.map((report) => <NotSentRow key={report.id} report={report} onOpen={onOpenReport} />)}
      {shown.map((item) => {
        const tone = reportTone({ sent: isSent(item.display_status), daysLeft: item.days_left });
        const queued = queueRow(item, states);
        const church = cardChurch(churches, item.subject);
        return (
          <Pressable
            key={itemKey(item)}
            accessibilityRole="button"
            accessibilityLabel={`${formName(item.form)} ${church ? `${church} ` : ''}${item.period.label}: ${queued ? t(queued.labelKey) : dueText(t, item.days_left)}`}
            disabled={busy}
            onPress={() => onOpen(item)}
            style={({ pressed }) => [styles.row, { borderBottomColor: theme.border }, pressed && { backgroundColor: theme.hover }]}
          >
            <View style={styles.rowText}>
              <Text style={[styles.rowTitle, { color: theme.text }]} numberOfLines={2}>{formName(item.form)}</Text>
              <Text style={[styles.rowMeta, { color: theme.textSoft }]} numberOfLines={1}>
                {church ? `${church} · ` : ''}{item.period.label} · {t('common.due', { date: cd.day(item.period.due_on) })}
              </Text>
            </View>
            <View style={styles.badges}>
              {queued ? <ToneBadge tone={queued.tone} label={t(queued.labelKey)} /> : null}
              {isSent(item.display_status) ? null : <ToneBadge tone={tone} label={dueText(t, item.days_left)} />}
            </View>
          </Pressable>
        );
      })}
      {more ? <View style={styles.all}><NeuButton title={t('dashboard.reminders_see_all', { count: total })} variant="secondary" onPress={onSeeAll} /></View> : null}
    </GlassCard>
  );
}

const styles = StyleSheet.create({
  card: { marginBottom: 16 },
  head: { flexDirection: 'row', alignItems: 'baseline', justifyContent: 'space-between', marginBottom: 6 },
  title: { fontSize: FontSize.lg, fontFamily: Fonts.heading },
  count: { fontSize: FontSize.sm, fontFamily: Fonts.body },
  doneRow: { paddingVertical: 8 },
  row: { minHeight: 56, flexDirection: 'row', alignItems: 'center', gap: 12, paddingVertical: 8, borderBottomWidth: StyleSheet.hairlineWidth },
  rowText: { flex: 1, minWidth: 0 },
  rowTitle: { fontSize: FontSize.base, fontFamily: Fonts.bodySemi },
  rowMeta: { fontSize: FontSize.xs, fontFamily: Fonts.body, marginTop: 2 },
  badges: { alignItems: 'flex-end', gap: 4 },
  all: { marginTop: 10, alignSelf: 'flex-start' },
});
