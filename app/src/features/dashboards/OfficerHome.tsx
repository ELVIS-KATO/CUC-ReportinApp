import { router } from 'expo-router';
import { useMemo, useState } from 'react';
import { StyleSheet, Text, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { FontSize, Fonts } from '../../constants/theme';
import { useLocaleParam } from '../../hooks/use-locale';
import { useAuth } from '../../lib/auth';
import { conferenceName } from '../../lib/reading';
import { currencyKey } from '../../lib/config';
import { useConfig } from '../../lib/ConfigProvider';
import { notStored } from '../../lib/loadState';
import { MILLION, toMillions } from '../../lib/money';
import { useConfDate } from '../../lib/useConfDate';
import { useTheme } from '../../lib/theme';
import { ChartCard } from '../../ui/ChartCard';
import { KpiCard } from '../../ui/KpiCard';
import { PageHeader } from '../../ui/PageHeader';
import { ProgressBar } from '../../ui/ProgressBar';
import { Screen } from '../../ui/Screen';
import { DashboardSkeleton, EmptyState, LoadNotice } from '../../ui/states';
import { AccessRequestsCard } from '../interventions/AccessRequestsCard';
import { AuditMarksCard } from '../treasury/live/AuditMarksCard';
import { RequestsLink } from '../requests/RequestsLink';
import { pickKpi, useOfficerDashboard, type Dashboard, type Kpi } from './api';
import { trendFigures } from './departmentHome';
import { DEFAULT_TREND, trendOptions, type TrendRange } from './kpiRange';
import { OfficerFilterBar } from './OfficerFilterBar';
import { defaultOfficerFilters, officerQuery, type OfficerFilters } from './officerFilters';
import { OFFICER_CARDS, placeBars, placeLine, targetKey, unavailable, type OfficerCardKey } from './officerCards';
import { RangeMenu } from './RangeMenu';
import { StatusDonut } from './StatusDonut';
import { shortQuarter, trunc } from './labels';
import { ZoneRings } from './ZoneRings';
import { ConfirmationsCard } from '../confirmations/ConfirmationsCard';

/** From ten million, a money figure shows in millions so it fits its card. */
const COMPACT_FROM = 10_000_000;

const LABEL_KEYS: Record<OfficerCardKey, string> = {
  membership: 'dashboard.kpi_membership', tithe: 'dashboard.kpi_tithe',
  reports_submitted: 'dashboard.reports_submitted', baptisms: 'dashboard.kpi_baptisms',
};

/** L222, L223: the officers' Home. One filter bar; every card and chart follows it. No list of submissions. */
export function OfficerHome() {
  const { user } = useAuth();
  const { t } = useTranslation();
  const { theme } = useTheme();
  const { config } = useConfig();
  const locale = useLocaleParam();
  const cd = useConfDate();
  const calendar = config.signed_in?.calendar;
  const fiscal = useMemo(() => ({ fiscalYearStartMonth: calendar?.fiscal_year_start_month ?? 1 }), [calendar?.fiscal_year_start_month]);
  const [filters, setFilters] = useState<OfficerFilters>(defaultOfficerFilters);
  const [trendRange, setTrendRange] = useState<TrendRange>(DEFAULT_TREND);
  const dashboard = useOfficerDashboard(officerQuery(filters, fiscal, locale), trendRange);
  const { data, isLoading } = dashboard;

  // The year and quarter choices of the last answer stay while the next one loads (render-phase adjustment).
  const [context, setContext] = useState<Dashboard['context']>(undefined);
  if (data?.context && data.context !== context) setContext(data.context);

  return (
    <Screen>
      <PageHeader title={t('dashboard.welcome', { name: user?.name })} description={conferenceName(user)} />
      <OfficerFilterBar filters={filters} onChange={setFilters} years={context?.years ?? []} quarters={context?.quarters ?? []} quartersYear={context?.year} />
      <LoadNotice of={dashboard} />
      {isLoading ? <DashboardSkeleton /> : null}
      <RequestsLink />
      <AccessRequestsCard />
      <AuditMarksCard />
      <ConfirmationsCard />
      {data && !notStored(dashboard) ? <Body data={data} range={filters.span.kind} trendRange={trendRange} onTrendRange={setTrendRange} day={cd.day} textColor={theme.textSoft} /> : null}
    </Screen>
  );
}

function Body({ data, range, trendRange, onTrendRange, day, textColor }: {
  data: Dashboard;
  range: OfficerFilters['span']['kind'];
  trendRange: TrendRange;
  onTrendRange: (r: TrendRange) => void;
  day: ReturnType<typeof useConfDate>['day'];
  textColor: string;
}) {
  const { t } = useTranslation();
  const { theme } = useTheme();
  const { currency } = useConfig();
  const status = data.submission_status;
  const bars = placeBars(data);

  const money = (v: number) => (Math.abs(v) >= COMPACT_FROM ? t('dashboard.unit_millions_value', { value: toMillions(v).toLocaleString() }) : v.toLocaleString());

  const delta = (word: OfficerCardKey, k: Kpi) => {
    if (k.value == null || k.previous == null) return null;
    const diff = Number(k.value) - Number(k.previous);
    const arrow = diff >= 0 ? '▲' : '▼';
    const since = range === 'year' ? t('dashboard.delta_last_year') : t('dashboard.delta_previous');
    if (word === 'membership' || word === 'tithe') {
      return Number(k.previous) === 0 ? null : `${arrow} ${Math.abs((diff / Number(k.previous)) * 100).toFixed(1)}% ${since}`;
    }
    return `${arrow} ${Math.abs(diff).toLocaleString()} ${since}`;
  };

  const card = (word: OfficerCardKey) => {
    const k = pickKpi(data.kpis, word);
    if (!k) return null;
    const none = unavailable(k);
    const line = placeLine(k);
    const millions = k.unit != null && k.value != null && Math.abs(Number(k.value)) >= COMPACT_FROM;
    const tones = { membership: 'blue', tithe: 'violet', reports_submitted: 'blue', baptisms: 'green' } as const;
    return (
      <KpiCard
        key={word}
        label={k.label || t(LABEL_KEYS[word])}
        value={none ? null : millions ? Math.round(Number(k.value) / MILLION) : k.value}
        unit={none ? null : millions ? t('dashboard.unit_millions', { unit: k.unit }) : k.unit}
        previous={none ? null : k.previous}
        spark={none ? undefined : k.spark}
        delta={none ? null : delta(word, k)}
        tone={tones[word]}
        onOpen={word === 'reports_submitted' ? () => router.push('/(app)/reports' as never) : undefined}
        footer={(
          <View style={styles.foot}>
            {line ? <Text style={[styles.place, { color: theme.text }]}>{t(line.key, line.vars ?? {})}</Text> : null}
            {none ? <Text style={[styles.meta, { color: theme.text }]}>{t('dashboard.not_for_one_church')}</Text> : null}
            {!none && k.from && k.to ? <Text style={[styles.meta, { color: textColor }]}>{t('dashboard.window', { from: day(k.from), to: day(k.to, true) })}</Text> : null}
            {!none && k.source_cycle === 'quarterly' && range === 'month' ? <Text style={[styles.meta, { color: textColor }]}>{t('dashboard.quarterly_figure')}</Text> : null}
            {k.target ? (
              <View style={styles.target}>
                <ProgressBar pct={k.target.pct} />
                <Text style={[styles.meta, { color: theme.text }]}>
                  {t(targetKey(range), { received: money(k.target.received), amount: money(k.target.amount), pct: k.target.pct })}
                </Text>
              </View>
            ) : null}
          </View>
        )}
      />
    );
  };

  const trend = data.trend ?? [];
  const figures = trendFigures(trend);
  const titheMillions = !!bars && Math.max(0, ...bars.tithe.flatMap((r) => [r.received ?? 0, r.remitted ?? 0])) >= MILLION;
  const tithe = (v: number | undefined) => (titheMillions ? toMillions(v ?? 0) : v ?? 0);
  const titheTitle = bars ? t(currencyKey(titheMillions ? `dashboard.tithe_${bars.by}_title` : `dashboard.tithe_${bars.by}_title_plain`, currency.code), { currency: currency.code }) : '';

  return (
    <>
      <View style={styles.kpis}>{OFFICER_CARDS.map(card)}</View>
      {(data.kpis ?? []).length === 0 && !status ? <EmptyState title={t('dashboard.empty_title')} hint={t('dashboard.empty_hint')} /> : null}
      <View style={styles.grid}>
        {trend.length > 1 && figures.length > 0 ? (
          <ChartCard
            title={t('dashboard.trend_mb_title_q')}
            kind="line"
            height={230}
            labels={trend.map((p) => shortQuarter(p.label))}
            controls={(
              <View style={styles.trendMenu}>
                <RangeMenu
                  options={trendOptions(data.context?.trend_years ?? []).map((v) => ({ value: v, label: v === '4q' ? t('dashboard.trend_4q') : v === '8q' ? t('dashboard.trend_8q') : v.slice(5) }))}
                  value={trendRange}
                  onChange={onTrendRange}
                  title={t('dashboard.trend_range_title')}
                />
              </View>
            )}
            series={figures.map((f) => (f === 'membership'
              ? { name: t('dashboard.legend_membership'), data: trend.map((p) => p.membership ?? 0) }
              : { name: t('dashboard.legend_baptisms'), color: theme.warn, data: trend.map((p) => p.baptisms ?? 0) }))}
          />
        ) : null}

        {status ? (
          <StatusDonut
            status={status}
            footer={<ZoneRings zones={status.by_zone} />}
          />
        ) : null}

        {bars && bars.tithe.length > 0 ? (
          <ChartCard
            title={titheTitle}
            kind="grouped"
            labels={bars.tithe.map((r) => trunc(r.label))}
            series={[
              { name: t('dashboard.tithe_received'), data: bars.tithe.map((r) => tithe(r.received)) },
              { name: t('dashboard.tithe_remitted'), data: bars.tithe.map((r) => tithe(r.remitted)) },
            ]}
          />
        ) : null}
        {bars && bars.membership.length > 0 ? (
          <ChartCard
            title={t(`dashboard.membership_${bars.by}_title`)}
            kind="pie"
            data={bars.membership.map((r) => ({ label: trunc(r.label), value: r.membership ?? 0 }))}
          />
        ) : null}
      </View>
    </>
  );
}

const styles = StyleSheet.create({
  kpis: { flexDirection: 'row', gap: 12, flexWrap: 'wrap', marginBottom: 16 },
  foot: { gap: 4, marginTop: 'auto', paddingTop: 10 },
  place: { fontSize: FontSize.sm, fontFamily: Fonts.bodySemi },
  meta: { fontSize: FontSize.xs, fontFamily: Fonts.body },
  target: { gap: 4, marginTop: 4 },
  grid: { flexDirection: 'row', flexWrap: 'wrap', gap: 16, marginBottom: 16, alignItems: 'stretch' },
  trendMenu: { marginBottom: 10 },
});
