import { useLocalSearchParams } from 'expo-router';
import { useMemo, useState } from 'react';
import { StyleSheet, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { mayOpenAnalysis } from '../../../lib/adminAccess';
import { useAuth } from '../../../lib/auth';
import { isReader } from '../../../lib/reading';
import { useConfig } from '../../../lib/ConfigProvider';
import { todayIn } from '../../../lib/calendar';
import { Combobox } from '../../../ui/Combobox';
import { NeuButton } from '../../../ui/NeuButton';
import { PageHeader } from '../../../ui/PageHeader';
import { Screen } from '../../../ui/Screen';
import { EmptyState, ErrorState, LoadNotice, SkeletonTable } from '../../../ui/states';
import { useOrgDirectory } from '../../admin/api';
import { downloadExport } from '../../reports/download';
import { useDerived } from './api';
import { DocView } from './DocView';
import { useCurrentChurch } from '../../../lib/CurrentChurchProvider';
import { useChurchDescription } from './ChurchPicker';
import { mayOpenRegister } from './model';
import { Line, useErrorText, NoAccess } from './parts';
import { PeriodSelect, PlacePicker, type Place } from './pickers';

/** The tithe and offering register (#19): members' giving by name, so only D2 and assigned auditors (the API decides which church). */
export function RegisterScreen() {
  const { user, can } = useAuth();
  const { t } = useTranslation();
  const params = useLocalSearchParams<{ church?: string; period?: string }>();
  const own = useCurrentChurch().church?.id;
  const describe = useChurchDescription();
  const [place, setPlace] = useState<Place>({ district: null, church: null });
  const [period, setPeriod] = useState<string | null>(params.period ?? null);
  if (!user || !mayOpenRegister(user.roles, can, isReader(user))) return <NoAccess />;
  const fixed = Number(params.church) || own;
  const church = fixed ?? (place.church ? Number(place.church) : undefined);

  return (
    <Screen>
      <PageHeader title={t('p11.register.title')} description={!params.church || Number(params.church) === own ? describe(t('p11.register.subtitle')) : t('p11.register.subtitle')} />
      {fixed ? null : <PlacePicker value={place} onChange={setPlace} />}
      <PeriodSelect value={period} onChange={setPeriod} />
      {!church || !period ? <EmptyState title={t('p11.register.pick')} /> : <Derived path="register" params={{ church, period: Number(period) }} name={`register-${church}-${period}`} />}
    </Screen>
  );
}

/** The Sabbath collections analysis (#20): one district for a fiscal year, no names. */
export function AnalysisScreen() {
  const { user } = useAuth();
  const { t } = useTranslation();
  const { calendar } = useConfig();
  const zones = useOrgDirectory().data;
  const districts = useMemo(() => (zones ?? []).flatMap((z) => z.districts).map((d) => ({ value: String(d.id), label: d.name })), [zones]);
  const today = todayIn(calendar.timezone);
  // `year` is the calendar year the fiscal year starts in.
  const thisYear = Number(today.slice(0, 4)) - (Number(today.slice(5, 7)) < calendar.fiscal_year_start_month ? 1 : 0);
  const years = [0, 1, 2, 3, 4].map((i) => ({ value: String(thisYear - i), label: String(thisYear - i) }));
  const [district, setDistrict] = useState<string | null>(null);
  const [year, setYear] = useState<string>(String(thisYear));
  if (!user || !mayOpenAnalysis(user)) return <NoAccess />;
  const own = user.postings[0]?.district.id;
  const chosen = district ?? (districts.length === 1 ? districts[0].value : own ? String(own) : null);

  return (
    <Screen>
      <PageHeader title={t('p11.analysis.title')} description={t('p11.analysis.subtitle')} />
      <View style={styles.filters}>
        <View style={styles.cell}><Combobox label={t('p11.columns.district')} options={districts} value={chosen} onChange={setDistrict} /></View>
        <View style={styles.cell}><Combobox label={t('p11.analysis.year')} options={years} value={year} onChange={(v) => setYear(v ?? String(thisYear))} /></View>
      </View>
      {!chosen ? <EmptyState title={t('p11.common.pick_district')} /> : <Derived path="analysis" params={{ district: Number(chosen), year: Number(year) }} name={`analysis-${chosen}-${year}`} />}
    </Screen>
  );
}

/** The document with its PDF and Excel. */
function Derived({ path, params, name }: { path: 'register' | 'analysis'; params: Record<string, number>; name: string }) {
  const { t } = useTranslation();
  const { can } = useAuth();
  const errorText = useErrorText();
  const list = useDerived(path, params);
  const [error, setError] = useState<string | null>(null);
  const file = async (format: 'pdf' | 'xlsx') => {
    setError(null);
    try {
      const query = Object.entries(params).map(([k, v]) => `${k}=${v}`).join('&');
      await downloadExport(`treasury/${path}.${format}?${query}`, `${name}.${format}`);
    } catch (e) {
      setError(errorText(e));
    }
  };
  const meta = list.data?.meta as { weeks_final?: number; weeks_expected?: number } | undefined;
  return (
    <View>
      {can('reports.export') ? (
        <View style={styles.actions}>
          <NeuButton title={t('reports.download_pdf')} size="sm" variant="secondary" onPress={() => void file('pdf')} />
          <NeuButton title={t('reports.download_xlsx')} size="sm" variant="secondary" onPress={() => void file('xlsx')} />
        </View>
      ) : null}
      {error ? <ErrorState message={error} /> : null}
      <LoadNotice of={list} />
      {list.error && !list.data ? <ErrorState message={errorText(list.error)} onRetry={() => void list.refetch()} /> : null}
      {meta?.weeks_expected !== undefined ? <Line soft>{t('p11.register.weeks', { final: meta.weeks_final ?? 0, expected: meta.weeks_expected })}</Line> : null}
      {list.isLoading ? <SkeletonTable /> : list.data ? <DocView doc={list.data.document} /> : null}
    </View>
  );
}

const styles = StyleSheet.create({ filters: { flexDirection: 'row', flexWrap: 'wrap', gap: 12 }, cell: { flexGrow: 1, flexBasis: 220, minWidth: 0 }, actions: { flexDirection: 'row', flexWrap: 'wrap', gap: 8, marginBottom: 10 } });
