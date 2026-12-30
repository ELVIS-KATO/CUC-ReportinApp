import { router } from 'expo-router';
import { StyleSheet, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { useCurrentChurch } from '../../../lib/CurrentChurchProvider';
import { useConfDate } from '../../../lib/useConfDate';
import { useTerms } from '../../../i18n/useTerms';
import { KpiCard } from '../../../ui/KpiCard';
import { NeuButton } from '../../../ui/NeuButton';
import { PageHeader } from '../../../ui/PageHeader';
import { Screen } from '../../../ui/Screen';
import { EmptyState, LoadNotice, SkeletonBlock } from '../../../ui/states';
import { label, type Submission } from '../../forms/types';
import { useFindings, useLocalFunds } from './api';
import { ChurchPicker } from './ChurchPicker';
import { FindingsList } from './FindingsList';
import { localColumnLabel, summariseWeek } from './model';
import { Line, Notice, Pair, Panel, Pill, useAmount } from './parts';
import { useWeekReport } from './useWeek';

/** The church treasurer's Home (L311): this week's status, totals by fund, reminders and the sign-off. */
export function TreasurerHome() {
  const { t } = useTranslation();
  const terms = useTerms();
  const cd = useConfDate();
  const { currency, money } = useAmount();
  const { church, multi } = useCurrentChurch();
  const { list, week, submission } = useWeekReport();
  const funds = useLocalFunds(church?.id);
  const findings = useFindings(multi ? { status: 'open', church: church?.id } : { status: 'open' });
  const report = submission.data;
  const summary = report ? summariseWeek(report.definition, report.answers) : null;
  const status = weekState(report, week?.submission_id ?? null);
  const reminders: string[] = [];
  if (status === 'not_started' || status === 'draft' || status === 'returned') reminders.push('p11.home.reminder_send');
  if (report?.sign_off?.deposit_slip_missing) reminders.push('p11.home.reminder_slip');
  if (status === 'awaiting_pastor') reminders.push('p11.home.reminder_pastor');

  return (
    <Screen>
      <PageHeader title={t('p11.home.title')} description={church ? `${terms.level('church')}: ${church.name}` : undefined} />
      <ChurchPicker />
      <LoadNotice of={[list]} />
      {list.isLoading ? <SkeletonBlock lines={5} /> : null}
      {!list.isLoading && !week ? <EmptyState title={t('p11.home.no_week_title')} hint={t('p11.home.no_week_hint')} /> : null}
      {week ? (
        <>
          <Panel testID="week-status" title={`${week.period.label}`}>
            <Pill tone={TONE[status]} label={t(`p11.status.${status}`)} />
            <Line soft>{t('p11.home.due', { date: cd.day(week.period.due_on, true) })}</Line>
            {report?.sign_off?.treasurer ? <Line soft>{t('p11.home.confirmed_treasurer', { name: report.sign_off.treasurer.by ?? '', date: cd.dateTime(report.sign_off.treasurer.at) })}</Line> : null}
            {report?.sign_off?.pastor ? <Line soft>{t('p11.home.confirmed_pastor', { name: report.sign_off.pastor.by ?? '', date: cd.dateTime(report.sign_off.pastor.at) })}</Line> : null}
            <View style={styles.actions}>
              <NeuButton title={t('p11.home.open_sabbath')} size="sm" onPress={() => router.push('/(app)/treasury/sabbath' as never)} />
              <NeuButton title={t('p11.home.open_declaration')} variant="secondary" size="sm" onPress={() => router.push('/(app)/treasury/declaration' as never)} />
              {report && report.status === 'submitted' ? <NeuButton title={t('p11.home.open_report')} variant="secondary" size="sm" onPress={() => router.push(`/(app)/reports/${report.id}` as never)} /> : null}
            </View>
          </Panel>

          {report?.sign_off?.deposit_slip_missing ? <Notice testID="slip-missing">{t('p11.slip.missing')}</Notice> : null}

          {summary ? (
            <View style={styles.kpis}>
              <View style={styles.kpi}><KpiCard label={t('p11.home.total_received')} value={Number(summary.total)} unit={currency.code} tone="blue" /></View>
              <View style={styles.kpi}><KpiCard label={t('p11.home.to_remit')} value={Number(summary.totalRemitted ?? 0)} unit={currency.code} tone="green" /></View>
              <View style={styles.kpi}><KpiCard label={t('p11.home.local')} value={Number(summary.localReceived ?? 0)} unit={currency.code} tone="violet" /></View>
              <View style={styles.kpi}><KpiCard label={t('p11.home.givers')} value={summary.givers} tone="neutral" /></View>
            </View>
          ) : null}

          {summary && summary.funds.length > 0 ? (
            <Panel title={t('p11.home.totals_by_fund')}>
              {summary.funds.map((f) => <Pair key={f.key} label={label(localColumnLabel(f.column, funds.data?.data).label)} value={money(f.amount)} />)}
              <Pair strong label={t('p11.home.total_received')} value={money(summary.total)} />
              {summary.totalRemitted !== null ? <Pair strong label={t('p11.home.to_remit')} value={money(summary.totalRemitted)} /> : null}
            </Panel>
          ) : null}
        </>
      ) : null}

      {reminders.length > 0 ? (
        <Panel title={t('p11.home.reminders')}>
          {reminders.map((key) => <Line key={key}>{t(key)}</Line>)}
        </Panel>
      ) : null}

      {(findings.data ?? []).length > 0 ? (
        <View>
          <Line strong>{t('p11.findings.for_you')}</Line>
          <FindingsList findings={findings.data ?? []} openReport />
        </View>
      ) : null}
    </Screen>
  );
}

type WeekState = 'not_started' | 'draft' | 'returned' | 'awaiting_pastor' | 'confirmed';
const TONE = { not_started: 'not_started', draft: 'draft', returned: 'returned', awaiting_pastor: 'due_soon', confirmed: 'received' } as const;

export function weekState(report: Submission | undefined, submissionId: number | null): WeekState {
  if (!report) return submissionId === null ? 'not_started' : 'draft';
  if (report.status === 'returned') return 'returned';
  if (report.status === 'draft') return 'draft';
  return report.sign_off?.finalised_at ? 'confirmed' : 'awaiting_pastor';
}

const styles = StyleSheet.create({
  actions: { flexDirection: 'row', flexWrap: 'wrap', gap: 8, marginTop: 10 },
  kpis: { flexDirection: 'row', flexWrap: 'wrap', gap: 12, marginBottom: 12 },
  kpi: { flexGrow: 1, flexBasis: 200, minWidth: 160 },
});
