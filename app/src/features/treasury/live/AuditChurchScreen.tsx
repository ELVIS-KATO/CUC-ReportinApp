import { Redirect, router, useLocalSearchParams } from 'expo-router';
import { useState } from 'react';
import { StyleSheet, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { mayOpen, mayOpenAnalysis } from '../../../lib/adminAccess';
import { useAuth } from '../../../lib/auth';
import { NeuButton } from '../../../ui/NeuButton';
import { NeuInput } from '../../../ui/NeuInput';
import { PageHeader } from '../../../ui/PageHeader';
import { Screen } from '../../../ui/Screen';
import { SegmentedControl } from '../../../ui/SegmentedControl';
import { EmptyState, ErrorState, LoadNotice, SkeletonBlock } from '../../../ui/states';
import { downloadExport } from '../../reports/download';
import { waitingReports } from '../refusals';
import { useAuditedPeriods, useFindings, useMarkPeriod, useVisitList } from './api';
import { MarkPanel } from './AuditMarks';
import { FindingsList } from './FindingsList';
import { marksRedirect } from './markState';
import { maySeeGiverNames } from './model';
import { Line, Panel, useErrorText, NoAccess } from './parts';
import { DateRange, dateParam, PeriodSelect, type Dates } from './pickers';
import { ExceptionsList, WeeklyList } from './WeeklyLists';

const TABS = ['weekly', 'exceptions', 'findings', 'audited'] as const;
type Tab = (typeof TABS)[number];

/** One assigned church for the auditor: its weeks and exceptions (read only), findings and audited periods (L310). */
export function AuditChurchScreen() {
  const { can, user } = useAuth();
  const { t } = useTranslation();
  const params = useLocalSearchParams<{ church: string; tab?: string }>();
  const church = Number(params.church);
  const tab: Tab = TABS.includes(params.tab as Tab) ? (params.tab as Tab) : 'weekly';
  const visit = useVisitList(mayOpen('/audit', can)).data?.find((v) => v.church.id === church);
  const [dates, setDates] = useState<Dates>({ from: '', to: '' });
  // A notice of an approval or a return opens here; anyone but the church's auditor reads it on the marks page.
  const elsewhere = user && Number.isInteger(church) ? marksRedirect(user, church, mayOpen('/audit', can), maySeeGiverNames(user.roles, can)) : null;
  if (elsewhere) return <Redirect href={elsewhere as never} />;
  if (!mayOpen('/audit', can) || !Number.isInteger(church)) return <NoAccess />;
  const range = { from: dateParam(dates.from), to: dateParam(dates.to) };

  return (
    <Screen>
      <PageHeader
        title={visit?.church.name ?? t('p11.audit.church_title')}
        description={visit?.district?.name}
        actions={mayOpenAnalysis(user) ? <NeuButton title={t('p11.analysis.title')} size="sm" variant="secondary" onPress={() => router.push('/(app)/treasury/analysis' as never)} /> : undefined}
      />
      <View style={styles.tabs}>
        <SegmentedControl semantics="tabs" accessibilityLabel={t('p11.audit.church_title')} value={tab} onChange={(v) => router.setParams({ tab: v })} options={TABS.map((v) => ({ value: v, label: t(`p11.audit.tab_${v}`) }))} />
      </View>
      {tab === 'weekly' ? (<View><DateRange value={dates} onChange={setDates} /><WeeklyList range={range} audit={church} /></View>) : null}
      {tab === 'exceptions' ? (<View><DateRange value={dates} onChange={setDates} /><ExceptionsList range={range} audit={church} /></View>) : null}
      {tab === 'findings' ? <ChurchFindings church={church} /> : null}
      {tab === 'audited' ? <AuditedPeriods church={church} /> : null}
    </Screen>
  );
}

function ChurchFindings({ church }: { church: number }) {
  const { t } = useTranslation();
  const list = useFindings({ church });
  return (
    <View>
      <Line soft>{t('p11.audit.raise_hint')}</Line>
      <LoadNotice of={list} />
      {list.isLoading ? <SkeletonBlock lines={3} /> : null}
      {list.data && list.data.length === 0 ? <EmptyState title={t('p11.findings.empty')} /> : null}
      <FindingsList findings={list.data ?? []} openReport />
    </View>
  );
}

/** Marking a month or quarter "Audited" locks it (L310.5); the register and the audit report open by period. */
function AuditedPeriods({ church }: { church: number }) {
  const { t } = useTranslation();
  const { can } = useAuth();
  const errorText = useErrorText();
  const marks = useAuditedPeriods(church);
  const mark = useMarkPeriod();
  const [period, setPeriod] = useState<string | null>(null);
  const [note, setNote] = useState('');
  const [confirming, setConfirming] = useState(false);
  const [error, setError] = useState<string | null>(null);

  const report = async () => {
    setError(null);
    try {
      await downloadExport(`audit/churches/${church}/report.pdf?period=${period}`, `audit-${church}-${period}.pdf`);
    } catch (e) {
      setError(errorText(e));
    }
  };

  return (
    <View>
      <Panel title={t('p11.audit.period_title')}>
        <PeriodSelect value={period} onChange={(v) => { setPeriod(v); setConfirming(false); mark.reset(); }} />
        <NeuInput label={t('p11.common.note_optional')} value={note} onChangeText={setNote} multiline />
        {mark.error ? <Line>{errorText(mark.error)}</Line> : null}
        {waitingReports(mark.error).length > 0 ? (
          <View style={styles.actions}>
            {waitingReports(mark.error).map((id, i) => (
              <NeuButton key={id} title={t('p11.refused.open_waiting', { n: i + 1 })} size="sm" variant="ghost" onPress={() => router.push(`/(app)/reports/${id}` as never)} />
            ))}
          </View>
        ) : null}
        {error ? <ErrorState message={error} /> : null}
        {confirming ? <Line strong>{t('p11.audit.mark_warning')}</Line> : null}
        <View style={styles.actions}>
          {can('audit.periods.mark') ? (
            confirming
              ? <NeuButton title={t('p11.audit.mark_confirm')} size="sm" loading={mark.isPending} onPress={() => mark.mutate({ church_id: church, period_id: Number(period), note: note.trim() || undefined }, { onSuccess: () => { setConfirming(false); setNote(''); } })} />
              : <NeuButton title={t('p11.audit.mark')} size="sm" disabled={!period} onPress={() => setConfirming(true)} />
          ) : null}
          <NeuButton title={t('p11.audit.report_pdf')} size="sm" variant="secondary" disabled={!period} onPress={() => void report()} />
          <NeuButton title={t('p11.register.title')} size="sm" variant="secondary" disabled={!period} onPress={() => router.push(`/(app)/treasury/register?church=${church}&period=${period}` as never)} />
        </View>
      </Panel>
      <LoadNotice of={marks} />
      {marks.data && marks.data.length === 0 ? <EmptyState title={t('p11.audit.no_marks')} /> : null}
      {(marks.data ?? []).map((m) => <MarkPanel key={m.id} mark={m} />)}
    </View>
  );
}

const styles = StyleSheet.create({ tabs: { marginBottom: 12 }, actions: { flexDirection: 'row', flexWrap: 'wrap', gap: 8, marginTop: 8 } });
