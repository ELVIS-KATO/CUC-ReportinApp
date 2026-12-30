import { Redirect, router } from 'expo-router';
import { useState } from 'react';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { FontSize, Fonts, Radius } from '../../constants/theme';
import { pickKpi, useDashboard, type Kpi, statusFormName } from '../../features/dashboards/api';
import { DEFAULT_KPI_RANGE, defaultRanges, setRange, trendOptions, DEFAULT_TREND, type KpiKey, type KpiRange, type TrendRange } from '../../features/dashboards/kpiRange';
import { RangeMenu } from '../../features/dashboards/RangeMenu';
import { itemsForView } from '../../features/forms/myFormsModel';
import { latestRows, trendFigures } from '../../features/dashboards/departmentHome';
import { RemindersCard } from '../../features/dashboards/Reminders';
import { OfficerHome } from '../../features/dashboards/OfficerHome';
import { HomeNotSent } from '../../features/forms/HomeNotSent';
import { homeNeedsNotSentCard } from '../../features/forms/notSent';
import { LatestReports } from '../../features/reports/LatestReports';
import { requestHref } from '../../features/reports/departmentModel';
import { StatusDonut } from '../../features/dashboards/StatusDonut';
import { shortQuarter, trunc } from '../../features/dashboards/labels';
import { ZoneRings } from '../../features/dashboards/ZoneRings';
import { ExtraCards } from '../../features/dashboards/ExtraCards';
import { ZoneStatusCard } from '../../features/dashboards/ZoneStatus';
import { monthParam } from '../../features/reports/monthStrip';
import { useConfDate } from '../../lib/useConfDate';
import { useViewScope } from '../../lib/ViewScopeProvider';
import { useChurches } from '../../features/churches/api';
import { useDraft, useMyForms } from '../../features/forms/api';
import { startFailText } from '../../features/structure/model';
import type { MyFormItem } from '../../features/forms/types';
import { useTerms } from '../../i18n/useTerms';
import { useCurrentChurch } from '../../lib/CurrentChurchProvider';
import { draftChurchId, subjectChurchId } from '../../features/treasury/live/church';
import { useAuth } from '../../lib/auth';
import { currencyKey } from '../../lib/config';
import { useConfig } from '../../lib/ConfigProvider';
import { notStored } from '../../lib/loadState';
import { isConsoleUser } from '../../lib/nav';
import { ApprovalsCard } from '../../features/treasury/live/ApprovalsCard';
import { AuditorHome } from '../../features/treasury/live/AuditorHome';
import { isAuditorHome, isTreasurerHome } from '../../features/treasury/live/model';
import { TreasurerHome } from '../../features/treasury/live/TreasurerHome';
import { MILLION, toMillions } from '../../lib/money';
import { useTheme } from '../../lib/theme';
import { ChartCard } from '../../ui/ChartCard';
import { GlassCard } from '../../ui/GlassCard';
import { HomeStatCard } from '../../ui/HomeStatCard';
import { RequestsLink } from '../../features/requests/RequestsLink';
import { KpiCard } from '../../ui/KpiCard';
import { Modal } from '../../ui/Modal';
import { NeuButton } from '../../ui/NeuButton';
import { Screen } from '../../ui/Screen';
import { DashboardSkeleton, EmptyState, LoadNotice } from '../../ui/states';
import { FilterChip } from '../../ui/FilterChip';
import { PageHeader } from '../../ui/PageHeader';

/** From ten million, a money figure shows in millions so it fits its card. */
const COMPACT_FROM = 10_000_000;
function compactValue(v: number | null): number | null {
  return v != null && Math.abs(Number(v)) >= COMPACT_FROM ? Math.round(Number(v) / 1_000_000) : v;
}

/** Home dashboard — role-shaped from GET dashboard (spec 7.8). */
const NO_FORMS: MyFormItem[] = [];

/** L250: the IT admin's Home is the console. */
export default function DashboardRoute() {
  const { user, can } = useAuth();
  if (user && isConsoleUser(user.roles, can)) return <Redirect href="/(app)/admin" />;
  return <Dashboard />;
}

function Dashboard() {
  const { can } = useAuth();
  const { user } = useAuth();
  // L222: the officers have their own Home, with one filter bar.
  if (can('reports.view.all')) return <OfficerHome />;
  // L311, L310: the church treasurer's and the auditor's own Home.
  if (user && isTreasurerHome(user.roles)) return <TreasurerHome />;
  if (user && isAuditorHome(user.roles)) return <AuditorHome />;
  return <UnitHome />;
}

/** The Home of a district, a zone, a department or a delegate. */
function UnitHome() {
  const { user, can } = useAuth();
  const { t } = useTranslation();
  const terms = useTerms();
  const { currency } = useConfig();
  const { theme } = useTheme();
  const [periodId, setPeriodId] = useState<number | undefined>();
  const [zoneId, setZoneId] = useState<number | undefined>();
  const [picker, setPicker] = useState<'period' | 'zone' | null>(null);
  // L177: a zone leader who is also a pastor switches between the district and the zone in the shell.
  const { dual, station, scope } = useViewScope();
  const [ranges, setRanges] = useState(defaultRanges);
  const [statusRange, setStatusRange] = useState<KpiRange>(DEFAULT_KPI_RANGE);
  const [trendRange, setTrendRange] = useState<TrendRange>(DEFAULT_TREND);
  const cd = useConfDate();
  const { year: nowYear, month: nowMonth } = cd.currentMonth();
  // L188: the anchor month is sent only when no period is chosen.
  const month = periodId ? undefined : monthParam(nowYear, nowMonth);
  const base = { period: periodId, zone: zoneId, scope: dual ? scope : undefined };
  const dashboard = useDashboard({ ...base, trendRange, ranges, month, range: statusRange });
  const { data, isLoading, error } = dashboard;
  const isPastor = user?.postings?.some((p) => p.position === 'district_pastor' || p.position === 'associate_pastor');
  // Only a pastor's banner reads the churches (G9).
  const { data: churches } = useChurches(undefined, { enabled: !!isPastor });
  // Only when the query has answered — undefined means still loading, not "no churches".
  const noChurches = isPastor && churches !== undefined && churches.length === 0;

  const posting = user?.postings?.[0];
  const view = data?.role_view;
  const wide = view === 'zone' || view === 'department';

  // District view only: the same list My Forms shows, with the days left the server counted (D82).
  const { data: myForms, isError: myFormsFailed } = useMyForms(view === 'district');
  const draft = useDraft();
  const { churches: postedTo } = useCurrentChurch();
  const openDueNow = (item: MyFormItem) => {
    if (item.submission_id) {
      router.push(`/(app)/forms/${item.submission_id}` as never);
      return;
    }
    draft.mutate(
      { formKey: item.form.key, periodId: item.period.id, churchId: draftChurchId(postedTo, subjectChurchId(item.subject)) },
      { onSuccess: (d) => router.push(`/(app)/forms/${d.submission.id}` as never) },
    );
  };

  const ctx = data?.context;
  const status = data?.submission_status;

  const pctDelta = (k?: Kpi) => {
    if (!k || k.value == null || k.previous == null || Number(k.previous) === 0) return null;
    const pct = ((Number(k.value) - Number(k.previous)) / Number(k.previous)) * 100;
    return `${pct >= 0 ? '▲' : '▼'} ${Math.abs(pct).toFixed(1)}% ${t('dashboard.delta_previous')}`;
  };
  const absDelta = (k?: Kpi, range?: KpiRange) => {
    if (!k || k.value == null || k.previous == null) return null;
    const d = Number(k.value) - Number(k.previous);
    return `${d >= 0 ? '▲' : '▼'} ${Math.abs(d).toLocaleString()} ${range === 'ytd' ? t('dashboard.delta_last_year') : t('dashboard.delta_previous')}`;
  };

  const trend6 = data?.trend ?? [];
  const figures = trendFigures(trend6);
  const hasContent = (data?.kpis ?? []).length > 0 || !!status || (trend6.length > 1 && figures.length > 0) || view === 'department';
  // L198: a department with no published form sees only the empty state and the request button.
  const noForms = view === 'department' && data?.empty === true;
  const trendLabels = trend6.map((p) => shortQuarter(p.label));
  const trendYears = ctx?.trend_years ?? [nowYear, nowYear - 1];
  const trendChoices = trendOptions(trendYears).map((v) => ({
    value: v,
    label: v === '4q' ? t('dashboard.trend_4q') : v === '8q' ? t('dashboard.trend_8q') : v.slice(5),
  }));

  // Tithe units adapt to the data: millions with 1 decimal once anything reaches a million of the organisation's currency.
  const titheZones = data?.tithe_by_zone ?? [];
  const titheChurches = data?.tithe_by_church ?? [];
  const titheDistricts = data?.tithe_by_district ?? [];
  const titheMax = Math.max(0, ...titheZones.flatMap((z) => [z.received, z.remitted]), ...titheChurches.flatMap((c) => [c.received, c.remitted]), ...titheDistricts.flatMap((d) => [d.received, d.remitted]));
  const titheMillions = titheMax >= MILLION;
  const titheVal = (v: number) => (titheMillions ? toMillions(v) : v);

  const banners = (
    <>
      {noChurches ? (
        <GlassCard style={styles.setup}>
          <Text style={[styles.setupTitle, { color: theme.link }]}>{t('dashboard.setup_district_title')}</Text>
          <Text style={[styles.setupBody, { color: theme.textSoft }]}>{t('dashboard.setup_district_body')}</Text>
          <NeuButton title={t('dashboard.add_churches')} onPress={() => router.push('/(app)/churches' as never)} />
        </GlassCard>
      ) : null}
    </>
  );

  // ---- shared pieces (zone/department/district draw from these) ----

  /** "1 Jan to 30 Nov 2026": the window a card counts, from the server's `from` and `to` (L188). */
  const windowText = (from?: string | null, to?: string | null) =>
    from && to ? t('dashboard.window', { from: cd.day(from), to: cd.day(to, true) }) : '';
  const rangeOptions = (['month', 'quarter', 'ytd'] as const).map((r) => ({ value: r, label: t(`dashboard.range_${r}`) }));
  /** One KPI card with its own range menu (L169). A figure collected quarterly says so when a month is chosen. */
  const kpiCard = (word: KpiKey, label: string, tone: 'blue' | 'green' | 'violet', delta: (k?: Kpi, r?: KpiRange) => string | null) => {
    const range = ranges[word];
    const k = pickKpi(data?.kpis, word);
    if (!k) return null;
    const millions = k.unit != null && k.value != null && Math.abs(Number(k.value)) >= COMPACT_FROM;
    return (
      <KpiCard
        key={word}
        label={k.label ?? label}
        value={k.unit ? compactValue(k.value) : k.value}
        unit={millions ? t('dashboard.unit_millions', { unit: k.unit }) : k.unit}
        previous={k.previous}
        spark={k.spark}
        delta={delta(k, range)}
        tone={word === 'reports_submitted' && k.value != null && status && status.missing > 0 ? 'red' : tone}
        onOpen={word === 'reports_submitted' ? () => router.push('/(app)/reports' as never) : undefined}
        footer={(
          <View style={styles.kpiFoot}>
            <RangeMenu options={rangeOptions} value={range} onChange={(r) => setRanges((s0) => setRange(s0, word, r))} title={`${label}: ${t('dashboard.range_title')}`} />
            {windowText(k.from, k.to) ? <Text style={[styles.statusMeta, { color: theme.textSoft }]}>{windowText(k.from, k.to)}</Text> : null}
            {k.source_cycle === 'quarterly' && range === 'month' ? (
              <Text style={[styles.statusMeta, { color: theme.textSoft }]}>{t('dashboard.quarterly_figure')}</Text>
            ) : null}
          </View>
        )}
      />
    );
  };

  const kpiRow = (
    <View style={styles.kpiRow}>
      {kpiCard('membership', t('dashboard.kpi_membership'), 'blue', pctDelta)}
      {kpiCard('baptisms', t('dashboard.kpi_baptisms'), 'green', absDelta)}
      {kpiCard('tithe', t('dashboard.kpi_tithe'), 'violet', pctDelta)}
      {kpiCard('reports_submitted', t('dashboard.reports_submitted'), 'blue', absDelta)}
    </View>
  );

  const trendChart = trend6.length > 1 && figures.length > 0 ? (
    <ChartCard
      title={t('dashboard.trend_mb_title_q')}
      kind="line"
      height={230}
      labels={trendLabels}
      controls={(
        <View style={styles.trendMenu}>
          <RangeMenu options={trendChoices} value={trendRange} onChange={setTrendRange} title={t('dashboard.trend_range_title')} />
        </View>
      )}
      series={figures.map((f) => (f === 'membership'
        ? { name: t('dashboard.legend_membership'), data: trend6.map((p) => p.membership ?? 0) }
        : { name: t('dashboard.legend_baptisms'), color: theme.warn, data: trend6.map((p) => p.baptisms ?? 0) }))}
    />
  ) : null;

  const zoneRings = status ? <ZoneRings zones={status.by_zone} /> : null;

  const statusCard = (footer: React.ReactNode) => (status ? (
    <StatusDonut
      status={status}
      footer={footer}
      range={statusRange}
      onRange={setStatusRange}
      rangeOptions={rangeOptions}
      windowLabel={windowText(status.from, status.to)}
    />
  ) : null);

  const byFormChart = status?.by_form?.length ? (
    <ChartCard
      title={t('dashboard.by_form_title')}
      kind="stacked"
      horizontal
      labels={status.by_form.map(statusFormName)}
      series={[
        { name: t('dashboard.submitted'), data: status.by_form.map((f) => f.on_time + f.late) },
        { name: t('dashboard.missing'), data: status.by_form.map((f) => f.missing) },
      ]}
    />
  ) : null;

  const wideBody = (
    <>
      {kpiRow}

      <View style={styles.grid}>
      {trendChart}

      {statusCard(zoneRings)}

      {view === 'department' ? byFormChart : null}

      {view === 'department' ? (data?.home_stats ?? []).map((c, i) => <HomeStatCard key={`home-${c.id ?? i}`} card={c} />) : null}

      {titheZones.length > 0 ? (
        <ChartCard
          title={titheMillions ? t(currencyKey('dashboard.tithe_zone_title', currency.code), { currency: currency.code }) : t(currencyKey('dashboard.tithe_zone_title_plain', currency.code), { currency: currency.code })}
          kind="grouped"
          labels={titheZones.map((z) => z.code)}
          series={[
            { name: t('dashboard.tithe_received'), data: titheZones.map((z) => titheVal(z.received)) },
            { name: t('dashboard.tithe_remitted'), data: titheZones.map((z) => titheVal(z.remitted)) },
          ]}
        />
      ) : null}

      {(data?.membership_by_zone ?? []).some((z) => z.membership > 0) ? (
        <ChartCard
          title={t('dashboard.membership_zone_title')}
          kind="pie"
          data={data!.membership_by_zone!.filter((z) => z.membership > 0).map((z) => ({ label: z.code, value: z.membership }))}
        />
      ) : null}

      {titheDistricts.length > 0 ? (
        <ChartCard
          title={titheMillions ? t(currencyKey('dashboard.tithe_district_title', currency.code), { currency: currency.code }) : t(currencyKey('dashboard.tithe_district_title_plain', currency.code), { currency: currency.code })}
          kind="grouped"
          labels={titheDistricts.map((d) => trunc(d.name))}
          series={[
            { name: t('dashboard.tithe_received'), data: titheDistricts.map((d) => titheVal(d.received)) },
            { name: t('dashboard.tithe_remitted'), data: titheDistricts.map((d) => titheVal(d.remitted)) },
          ]}
        />
      ) : null}

      {(data?.membership_by_district ?? []).some((d) => d.membership > 0) ? (
        <ChartCard
          title={t('dashboard.membership_district_title')}
          kind="pie"
          data={data!.membership_by_district!.filter((d) => d.membership > 0).map((d) => ({ label: trunc(d.name), value: d.membership }))}
        />
      ) : null}
      </View>

      {view === 'department' ? (
        <LatestReports rows={latestRows(data?.latest)} onOpen={(id) => router.push(`/(app)/reports/${id}` as never)} />
      ) : null}

      {view === 'zone' ? <ZoneStatusCard rows={data?.district_status ?? []} /> : null}

      {view === 'zone' && (data?.districts ?? []).length > 0 ? (
        <View style={styles.grid}>
          <ChartCard
            title={t('dashboard.compliance_title')}
            kind="bar"
            data={data!.districts!.map((d) => ({ label: d.name, value: d.submitted }))}
          />
        </View>
      ) : null}
      {view === 'zone' && (data?.districts ?? []).length > 0 ? (
        <GlassCard style={{ marginTop: 4 }}>
          {data!.districts!.map((d) => (
            <View key={d.id} style={[styles.districtRow, { borderBottomColor: theme.glassBorder }]}>
              <Text style={[styles.districtName, { color: theme.text }]} numberOfLines={1}>{d.name}</Text>
              <Text style={[styles.districtMeta, { color: theme.textSoft }]}>
                {d.submitted}/{d.expected} · {d.overdue} {t('dashboard.overdue').toLowerCase()}
              </Text>
            </View>
          ))}
        </GlassCard>
      ) : null}
    </>
  );

  const districtBody = (
    <>
      <RemindersCard items={itemsForView(myForms ?? [], { station, scope })} listed={myForms ? itemsForView(myForms, { station, scope }) : myFormsFailed ? NO_FORMS : undefined} onOpen={openDueNow} onOpenReport={(id) => router.push(`/(app)/forms/${id}` as never)} busy={draft.isPending} onSeeAll={() => router.push('/(app)/forms' as never)} />
      {draft.error ? <Text accessibilityRole="alert" style={[styles.dueError, { color: theme.danger }]}>{startFailText(draft.error, (k, v) => t(k, v ?? {}), t('fill.start_failed'))}</Text> : null}
      <ApprovalsCard />

      {kpiRow}

      <View style={styles.grid}>
      {trendChart}

      {statusCard(null)}

      {titheChurches.length > 0 ? (
        <ChartCard
          title={titheMillions ? t(currencyKey('dashboard.tithe_church_title', currency.code), { currency: currency.code }) : t(currencyKey('dashboard.tithe_church_title_plain', currency.code), { currency: currency.code })}
          kind="grouped"
          labels={titheChurches.map((c) => trunc(c.name))}
          series={[
            { name: t('dashboard.tithe_received'), data: titheChurches.map((c) => titheVal(c.received)) },
            { name: t('dashboard.tithe_remitted'), data: titheChurches.map((c) => titheVal(c.remitted)) },
          ]}
        />
      ) : null}

      {(data?.membership_by_church ?? []).some((c) => c.membership > 0) ? (
        <ChartCard
          title={t('dashboard.membership_church_title')}
          kind="pie"
          data={data!.membership_by_church!.filter((c) => c.membership > 0).map((c) => ({ label: trunc(c.name), value: c.membership }))}
        />
      ) : null}
      <ExtraCards extra={data?.extra} />
      </View>

    </>
  );

  const legacyBody = (
    <>
      {(data?.kpis ?? []).length > 0 ? (
        <View style={styles.kpiRow}>
          {data!.kpis.map((k) => (
            <KpiCard key={k.key} label={k.label} value={k.value} unit={k.unit} previous={k.previous} spark={k.spark} />
          ))}
        </View>
      ) : null}

      {trend6.length > 1 ? (
        <ChartCard
          title={t('dashboard.trend_title')}
          kind="line"
          data={trend6.map((p) => ({ label: p.label, value: p.membership ?? 0 }))}
        />
      ) : (data?.membership_trend ?? []).length > 1 ? (
        <ChartCard
          title={t('dashboard.trend_title')}
          kind="line"
          data={data!.membership_trend!.map((p) => ({ label: p.label, value: p.value }))}
        />
      ) : null}

      {(data?.districts ?? []).length > 0 ? (
        <ChartCard
          title={t('dashboard.compliance_title')}
          kind="bar"
          data={data!.districts!.map((d) => ({ label: d.name, value: d.submitted }))}
        />
      ) : null}
    </>
  );

  // L220.1: a district's stored forms are still something to show.
  const read = view === 'district' && myForms ? { ...dashboard, data: data ?? myForms } : dashboard;

  return (
    <Screen>
      {view === 'district' && posting ? (
        <Text style={[styles.scopeLine, { color: theme.textSoft }]}>
          {posting.district.name} · {posting.zone.name}
        </Text>
      ) : null}
      <PageHeader
        title={t('dashboard.welcome', { name: user?.name })}
        description={wide
          ? `${ctx?.zone?.type === 'station' || station ? `${t('dashboard.station')} · ` : ''}${ctx?.zone ? ctx.zone.name : user?.conference?.name ?? ''} · ${ctx?.period?.label ?? ''}`
          : user?.conference?.name}
      />
      {(wide && !noForms) || view === 'district' ? (
        <View style={styles.filters}>
          <FilterChip
            label={ctx?.period?.label ?? t('common.period')}
            accessibilityLabel={t('dashboard.pick_period')}
            onPress={() => setPicker('period')}
          />
          {view === 'department' ? (
            <FilterChip
              label={ctx?.zone?.code ?? t('dashboard.all_zones', { zones: terms.level('zone', 2).toLowerCase() })}
              accessibilityLabel={t('dashboard.pick_zone', { zone: terms.level('zone').toLowerCase() })}
              onPress={() => setPicker('zone')}
            />
          ) : null}
        </View>
      ) : null}

      <LoadNotice of={read} />
      {isLoading ? <DashboardSkeleton /> : null}

      {banners}
      {homeNeedsNotSentCard(view, isLoading) ? <HomeNotSent /> : null}
      {!isLoading && !error && data && !hasContent ? (
        <EmptyState title={t('dashboard.empty_title')} hint={t('dashboard.empty_hint')} />
      ) : null}
      {view === 'department' && !noForms ? <RequestsLink /> : null}
      {noForms ? (
        <EmptyState
          title={t('dashboard.no_forms_department')}
          action={can('forms.request') ? { label: t('reports.request_form'), onPress: () => router.push(requestHref(null) as never) } : undefined}
        />
      ) : notStored(read) ? null : wide ? wideBody : view === 'district' ? districtBody : legacyBody}

      <Modal visible={picker === 'period'} title={t('dashboard.pick_period')} onClose={() => setPicker(null)}>
        {(ctx?.periods ?? []).map((p, i) => (
          <Pressable
            key={`${p.id}-${i}`}
            accessibilityRole="button"
            onPress={() => { setPeriodId(p.id === ctx?.period?.id ? undefined : p.id); setPicker(null); }}
            style={styles.pickRow}
          >
            <Text style={[styles.pickText, { color: p.id === ctx?.period?.id ? theme.link : theme.text }]}>{p.label}</Text>
          </Pressable>
        ))}
      </Modal>
      <Modal visible={picker === 'zone'} title={t('dashboard.pick_zone', { zone: terms.level('zone').toLowerCase() })} onClose={() => setPicker(null)}>
        <Pressable
          accessibilityRole="button"
          onPress={() => { setZoneId(undefined); setPicker(null); }}
          style={styles.pickRow}
        >
          <Text style={[styles.pickText, { color: !ctx?.zone ? theme.link : theme.text }]}>{t('dashboard.all_zones', { zones: terms.level('zone', 2).toLowerCase() })}</Text>
        </Pressable>
        {(ctx?.zones ?? []).map((z, i) => (
          <Pressable
            key={`${z.id}-${i}`}
            accessibilityRole="button"
            onPress={() => { setZoneId(z.id === ctx?.zone?.id ? undefined : z.id); setPicker(null); }}
            style={styles.pickRow}
          >
            <Text style={[styles.pickText, { color: z.id === ctx?.zone?.id ? theme.link : theme.text }]}>
              {z.code} — {z.name}
            </Text>
          </Pressable>
        ))}
      </Modal>
    </Screen>
  );
}

const styles = StyleSheet.create({
  kpiFoot: { gap: 6, marginTop: 'auto', paddingTop: 10 },
  trendMenu: { marginBottom: 10 },
  dueError: { fontFamily: Fonts.bodyMedium, fontSize: FontSize.sm, marginTop: 8 },
  scopeLine: { fontSize: FontSize.sm, fontFamily: Fonts.bodySemi, marginBottom: 4 },
  filters: { flexDirection: 'row', flexWrap: 'wrap', gap: 8, marginBottom: 16 },
  grid: { flexDirection: 'row', flexWrap: 'wrap', gap: 16, marginBottom: 16, alignItems: 'stretch' },
  pickRow: { minHeight: 48, justifyContent: 'center', paddingHorizontal: 8, borderRadius: Radius.control },
  pickText: { fontSize: FontSize.base, fontFamily: Fonts.body },
  setup: { marginBottom: 16 },
  setupTitle: { fontFamily: Fonts.heading, marginBottom: 4 },
  setupBody: { fontSize: FontSize.sm, fontFamily: Fonts.body, marginBottom: 10, lineHeight: 20 },
  kpiRow: { flexDirection: 'row', gap: 12, flexWrap: 'wrap', marginBottom: 16 },
  statusMeta: { fontSize: FontSize.xs, fontFamily: Fonts.body, marginBottom: 4 },
  districtRow: { flexDirection: 'row', justifyContent: 'space-between', paddingVertical: 8, borderBottomWidth: 1 },
  districtName: { flex: 1, fontSize: FontSize.sm, fontFamily: Fonts.bodySemi },
  districtMeta: { fontSize: FontSize.sm, fontFamily: Fonts.body },
});
