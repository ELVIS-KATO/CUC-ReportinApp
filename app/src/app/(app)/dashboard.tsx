import { router } from 'expo-router';
import { useState } from 'react';
import { useQuery } from '@tanstack/react-query';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { FontSize, Fonts, Radius } from '../../constants/theme';
import { useDashboard } from '../../features/dashboards/api';
import { useChurches } from '../../features/churches/api';
import { useDraft, useMyForms } from '../../features/forms/api';
import { startFailText } from '../../features/structure/model';
import type { MyFormItem } from '../../features/forms/types';
import { api, ApiError } from '../../lib/api';
import { useTerms } from '../../i18n/useTerms';
import { useAuth } from '../../lib/auth';
import { currencyKey } from '../../lib/config';
import { useConfig } from '../../lib/ConfigProvider';
import { MILLION, toMillions } from '../../lib/money';
import { useTheme } from '../../lib/theme';
import { ChartCard } from '../../ui/ChartCard';
import { GlassCard } from '../../ui/GlassCard';
import { HomeStatCard } from '../../ui/HomeStatCard';
import { RequestsLink } from '../../features/requests/RequestsLink';
import { KpiCard } from '../../ui/KpiCard';
import { MiniRing } from '../../ui/MiniRing';
import { Modal } from '../../ui/Modal';
import { NeuButton } from '../../ui/NeuButton';
import { ProgressBar } from '../../ui/ProgressBar';
import { Screen } from '../../ui/Screen';
import { SegmentedControl } from '../../ui/SegmentedControl';
import { DashboardSkeleton, EmptyState, ErrorState, OfflineBanner } from '../../ui/states';
import { FilterChip } from '../../ui/FilterChip';
import { PageHeader } from '../../ui/PageHeader';

/** "Q3 2026" → "Q3 '26"; anything else is passed through. */
function shortQuarter(label: string): string {
  const m = /^Q(\d)\s*(\d{4})$/i.exec(label.trim());
  return m ? `Q${m[1]} '${m[2].slice(2)}` : label;
}

/** Small completeness/submission ring — shared with My Forms (ui/MiniRing). */

/** Home dashboard — role-shaped from GET dashboard (spec 7.8). */
export default function Dashboard() {
  const { user, can } = useAuth();
  const { t } = useTranslation();
  const terms = useTerms();
  const { currency } = useConfig();
  const { theme } = useTheme();
  const [periodId, setPeriodId] = useState<number | undefined>();
  const [zoneId, setZoneId] = useState<number | undefined>();
  const [picker, setPicker] = useState<'period' | 'zone' | null>(null);
  // A zone leader is always a district pastor: with both hats they choose which
  // scope the home stats cover — defaulting to their district, the daily work.
  const isDual = (user?.zone_leaderships?.length ?? 0) > 0
    && (user?.postings ?? []).some((p) => p.position === 'district_pastor' || p.position === 'associate_pastor');
  const [scope, setScope] = useState<'district' | 'zone'>('district');
  const { data, isLoading, error, refetch } = useDashboard({ period: periodId, zone: zoneId, scope: isDual ? scope : undefined });
  const canBackup = can('backups.manage');
  const { data: backup } = useQuery({
    queryKey: ['backups'],
    enabled: canBackup,
    queryFn: () => api<{ data: { id: number; created_at: string | null }[] }>('backups'),
    select: (d) => ({
      stale: d.data.length === 0 || Date.now() - new Date(d.data[0].created_at ?? 0).getTime() > 7 * 86_400_000,
      empty: d.data.length === 0,
    }),
    retry: false,
  });
  const isPastor = user?.postings?.some((p) => p.position === 'district_pastor' || p.position === 'associate_pastor');
  const { data: churches } = useChurches();
  // Only when the query has answered — undefined means still loading, not "no churches".
  const noChurches = isPastor && churches !== undefined && churches.length === 0;

  const posting = user?.postings?.[0];
  const view = data?.role_view;
  const wide = view === 'conference' || view === 'zone' || view === 'department';

  // District view only — the same list My Forms shows, already attention-sorted.
  const { data: myForms } = useMyForms(view === 'district');
  const draft = useDraft();
  const dueNow: MyFormItem | undefined = (myForms ?? []).find((i) => i.display_status !== 'submitted');
  const openDueNow = (item: MyFormItem) => {
    if (item.submission_id) {
      router.push(`/(app)/forms/${item.submission_id}` as never);
      return;
    }
    draft.mutate(
      { formKey: item.form.key, periodId: item.period.id },
      { onSuccess: (d) => router.push(`/(app)/forms/${d.submission.id}` as never) },
    );
  };

  const ctx = data?.context;
  const kpi = (key: string) => (data?.kpis ?? []).find((k) => k.key === key);
  const membershipKpi = kpi('membership');
  const baptismsKpi = kpi('baptisms_ytd');
  const titheKpi = kpi('tithe_received_quarter');
  const status = data?.submission_status;
  const submitted = status ? status.on_time + status.late : 0;

  // Previous-quarter label for the "on Qx" delta lines (next item in the picker list).
  const prevLabel = ctx?.periods?.[ctx.periods.findIndex((p) => p.id === ctx.period?.id) + 1];

  const pctDelta = (k?: { value: number | null; previous: number | null }) => {
    if (!k || k.value == null || k.previous == null || Number(k.previous) === 0) return null;
    const pct = ((Number(k.value) - Number(k.previous)) / Number(k.previous)) * 100;
    return `${pct >= 0 ? '▲' : '▼'} ${Math.abs(pct).toFixed(1)}%${prevLabel ? ` ${t('dashboard.delta_on', { period: shortQuarter(prevLabel.label) })}` : ''}`;
  };
  const absDelta = (k?: { value: number | null; previous: number | null }) => {
    if (!k || k.value == null || k.previous == null) return null;
    const d = Number(k.value) - Number(k.previous);
    return `${d >= 0 ? '▲' : '▼'} ${Math.abs(d).toLocaleString()} ${t('dashboard.delta_last_year')}`;
  };

  const trend6 = data?.trend ?? [];
  const hasContent = (data?.kpis ?? []).length > 0 || !!status || trend6.length > 1;
  const trendLabels = trend6.map((p) => shortQuarter(p.label));

  // Tithe units adapt to the data: millions with 1 decimal once anything reaches a million of the organisation's currency.
  const titheZones = data?.tithe_by_zone ?? [];
  const titheChurches = data?.tithe_by_church ?? [];
  const titheMax = Math.max(0, ...titheZones.flatMap((z) => [z.received, z.remitted]), ...titheChurches.flatMap((c) => [c.received, c.remitted]));
  const titheMillions = titheMax >= MILLION;
  const titheVal = (v: number) => (titheMillions ? toMillions(v) : v);

  /** Compact label for the by-church charts (names can be long). */
  const trunc = (s: string, n = 12) => (s.length > n ? `${s.slice(0, n - 1)}…` : s);

  const banners = (
    <>
      {backup?.stale ? (
        <GlassCard style={styles.setup}>
          <Text style={[styles.setupTitle, { color: theme.link }]}>{t('dashboard.backup_overdue_title')}</Text>
          <Text style={[styles.setupBody, { color: theme.textSoft }]}>
            {backup.empty ? t('dashboard.backup_overdue_empty') : t('dashboard.backup_overdue_stale')}
          </Text>
          <NeuButton title={t('dashboard.open_backups')} onPress={() => router.push('/(app)/backups' as never)} />
        </GlassCard>
      ) : null}

      {noChurches ? (
        <GlassCard style={styles.setup}>
          <Text style={[styles.setupTitle, { color: theme.link }]}>{t('dashboard.setup_district_title')}</Text>
          <Text style={[styles.setupBody, { color: theme.textSoft }]}>{t('dashboard.setup_district_body')}</Text>
          <NeuButton title={t('dashboard.add_churches')} onPress={() => router.push('/(app)/churches' as never)} />
        </GlassCard>
      ) : null}
    </>
  );

  const thisPeriod = (data?.period_summaries ?? []).length > 0 ? (
    <GlassCard style={{ marginTop: 4 }}>
      <Text style={[styles.cardHeading, { color: theme.text }]}>{t('dashboard.period_summary_title')}</Text>
      {data!.period_summaries.map((p, i) => (
        <View key={`${p.form_key}-${p.period_label}-${i}`} style={styles.summary}>
          <View style={styles.summaryHead}>
            <Text style={[styles.summaryTitle, { color: theme.text }]} numberOfLines={1}>{p.form_title} — {p.period_label}</Text>
            <Text style={[styles.summaryCount, { color: theme.text }]}>{p.submitted}/{p.expected}</Text>
          </View>
          <ProgressBar pct={p.expected > 0 ? (p.submitted / p.expected) * 100 : 0} />
          <Text style={[styles.summaryMeta, { color: theme.textSoft }]}>
            {t('dashboard.due_on', { date: p.due_on })} · {p.late} {t('dashboard.late').toLowerCase()} · {p.overdue} {t('dashboard.overdue').toLowerCase()}
          </Text>
        </View>
      ))}
    </GlassCard>
  ) : null;

  // ---- shared pieces (officer/zone/department/district all draw from these) ----

  const kpiRow = (
    <View style={styles.kpiRow}>
      {membershipKpi ? (
        <KpiCard label={membershipKpi.label} value={membershipKpi.value} previous={membershipKpi.previous}
          spark={membershipKpi.spark} delta={pctDelta(membershipKpi)} tone="blue" />
      ) : null}
      {baptismsKpi ? (
        <KpiCard label={baptismsKpi.label} value={baptismsKpi.value} previous={baptismsKpi.previous}
          spark={baptismsKpi.spark} delta={absDelta(baptismsKpi)} tone="green" />
      ) : null}
      {titheKpi ? (
        <KpiCard label={titheKpi.label} value={titheKpi.value} unit={titheKpi.unit}
          previous={titheKpi.previous} spark={titheKpi.spark} delta={pctDelta(titheKpi)} tone="violet" />
      ) : null}
      {status ? (
        <KpiCard
          label={t('dashboard.reports_submitted')}
          value={`${submitted} / ${status.expected}`}
          previous={submitted}
          spark={status.spark}
          tone={status.missing > 0 ? 'red' : 'green'}
          onOpen={() => router.push('/(app)/reports' as never)}
          footer={(
            <View>
              <Text style={[styles.statusMeta, { color: theme.textSoft }]}>
                {status.late} {t('dashboard.late').toLowerCase()} · {status.missing} {t('dashboard.missing').toLowerCase()}
              </Text>
              <ProgressBar pct={status.expected > 0 ? (submitted / status.expected) * 100 : 0} />
            </View>
          )}
        />
      ) : null}
    </View>
  );

  const trendChart = trend6.length > 1 ? (
    <ChartCard
      title={t('dashboard.trend_mb_title')}
      kind="line"
      labels={trendLabels}
      series={[
        { name: t('dashboard.legend_membership'), data: trend6.map((p) => p.membership) },
        { name: t('dashboard.legend_baptisms'), color: theme.warn, data: trend6.map((p) => p.baptisms) },
      ]}
    />
  ) : null;

  const zoneRings = status ? (
    <View>
      <Text style={[styles.zoneRingTitle, { color: theme.textSoft }]}>{t('dashboard.by_zone_title')}</Text>
      <View style={styles.zoneRingRow}>
        {status.by_zone.map((z) => {
          const zSub = z.on_time + z.late;
          return (
            <View key={`zring-${z.zone_id}`} style={styles.zoneRingItem}>
              <MiniRing
                pct={z.expected > 0 ? (zSub / z.expected) * 100 : 0}
                color={theme.link}
                track={theme.skeleton}
              />
              <Text style={[styles.zoneRingCode, { color: theme.text }]}>{z.code}</Text>
              <Text style={[styles.zoneRingMeta, { color: theme.textSoft }]}>{zSub}/{z.expected}</Text>
            </View>
          );
        })}
      </View>
    </View>
  ) : null;

  /** Per-form submitted/expected rows — the donut footer for views without zones. */
  const formRows = status?.by_form?.length ? (
    <View>
      {status.by_form.map((f, i) => {
        const fSub = f.on_time + f.late;
        return (
          <View key={`${f.form_key}-${i}`} style={styles.summary}>
            <View style={styles.summaryHead}>
              <Text style={[styles.summaryTitle, { color: theme.text }]} numberOfLines={1}>{f.form_title}</Text>
              <Text style={[styles.summaryCount, { color: theme.text }]}>{fSub}/{f.expected}</Text>
            </View>
            <ProgressBar pct={f.expected > 0 ? (fSub / f.expected) * 100 : 0} />
            <Text style={[styles.summaryMeta, { color: theme.textSoft }]}>
              {f.late} {t('dashboard.late').toLowerCase()} · {f.missing} {t('dashboard.missing').toLowerCase()}
            </Text>
          </View>
        );
      })}
    </View>
  ) : null;

  const statusCard = (footer: React.ReactNode) => (status ? (
    <ChartCard
      title={t('dashboard.submission_status_title')}
      subtitle={`${status.form_title} · ${status.period_label}`}
      kind="donut"
      centerLabel={`${submitted}/${status.expected}`}
      centerSub={t('dashboard.submitted').toLowerCase()}
      data={[
        { label: t('dashboard.on_time'), value: status.on_time, color: theme.good },
        { label: t('dashboard.late'), value: status.late, color: theme.warn },
        { label: t('dashboard.missing'), value: status.missing, color: theme.bad },
      ]}
      footer={footer}
    />
  ) : null);

  const byFormChart = status?.by_form?.length ? (
    <ChartCard
      title={t('dashboard.by_form_title')}
      kind="stacked"
      labels={status.by_form.map((f) => trunc(f.form_title, 16))}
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
      </View>

      {thisPeriod}

      {view === 'zone' && (data?.districts ?? []).length > 0 ? (
        <ChartCard
          title={t('dashboard.compliance_title')}
          kind="bar"
          data={data!.districts!.map((d) => ({ label: d.name, value: d.submitted }))}
        />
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
      {dueNow ? (
        <GlassCard style={styles.dueCard}>
          <View style={styles.dueRow}>
            <MiniRing pct={dueNow.completeness_pct} size={64} color={theme.link} track={theme.skeleton} />
            <View style={{ flex: 1, marginLeft: 12 }}>
              <Text style={[styles.dueWhen, { color: theme.warnText }]}>
                {t('dashboard.due_now', { date: dueNow.period.due_on })}
              </Text>
              <Text style={[styles.dueTitle, { color: theme.text }]} numberOfLines={2}>
                {dueNow.form.title} · {dueNow.period.label}
              </Text>
            </View>
          </View>
          <NeuButton
            title={draft.isPending ? t('forms.opening') : t('common.continue')}
            onPress={() => openDueNow(dueNow)}
          />
          {draft.error ? <Text accessibilityRole="alert" style={[styles.dueError, { color: theme.danger }]}>{startFailText(draft.error, (k) => t(k), t('fill.start_failed'))}</Text> : null}
        </GlassCard>
      ) : null}

      {kpiRow}

      <View style={styles.grid}>
      {trendChart}

      {statusCard(formRows)}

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
      </View>

      {thisPeriod}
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
          data={trend6.map((p) => ({ label: p.label, value: p.membership }))}
        />
      ) : (data?.membership_trend ?? []).length > 1 ? (
        <ChartCard
          title={t('dashboard.trend_title')}
          kind="line"
          data={data!.membership_trend!.map((p) => ({ label: p.label, value: p.value }))}
        />
      ) : null}

      {thisPeriod}

      {(data?.districts ?? []).length > 0 ? (
        <ChartCard
          title={t('dashboard.compliance_title')}
          kind="bar"
          data={data!.districts!.map((d) => ({ label: d.name, value: d.submitted }))}
        />
      ) : null}
    </>
  );

  return (
    <Screen>
      {isDual ? (
        <View style={styles.scopeSwitch}>
          <SegmentedControl
            options={[
              { value: 'district', label: t('dashboard.scope_my_district') },
              { value: 'zone', label: t('dashboard.scope_my_zone') },
            ]}
            value={scope}
            onChange={(v) => setScope(v as 'district' | 'zone')}
          />
        </View>
      ) : null}
      {view === 'district' && posting ? (
        <Text style={[styles.scopeLine, { color: theme.textSoft }]}>
          {posting.district.name} · {posting.zone.name}
        </Text>
      ) : null}
      <PageHeader
        title={t('dashboard.welcome', { name: user?.name })}
        description={wide
          ? `${ctx?.zone ? ctx.zone.name : user?.conference?.name ?? ''} · ${ctx?.period?.label ?? ''}`
          : user?.conference?.name}
      />
      {wide || view === 'district' ? (
        <View style={styles.filters}>
          <FilterChip
            label={ctx?.period?.label ?? t('common.period')}
            accessibilityLabel={t('dashboard.pick_period')}
            onPress={() => setPicker('period')}
          />
          {view === 'conference' || view === 'department' ? (
            <FilterChip
              label={ctx?.zone?.code ?? t('dashboard.all_zones', { zones: terms.level('zone', 2).toLowerCase() })}
              accessibilityLabel={t('dashboard.pick_zone', { zone: terms.level('zone').toLowerCase() })}
              onPress={() => setPicker('zone')}
            />
          ) : null}
        </View>
      ) : null}

      {error instanceof ApiError && error.status === 0 ? <OfflineBanner /> : null}
      {isLoading ? <DashboardSkeleton /> : null}
      {error && !(error instanceof ApiError && error.status === 0) ? (
        <ErrorState message={error.message} onRetry={() => void refetch()} />
      ) : null}

      {banners}
      {!isLoading && !error && data && !hasContent ? (
        <EmptyState title={t('dashboard.empty_title')} hint={t('dashboard.empty_hint')} />
      ) : null}
      {view === 'department' || view === 'conference' ? <RequestsLink /> : null}
      {wide ? wideBody : view === 'district' ? districtBody : legacyBody}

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
  dueError: { fontFamily: Fonts.bodyMedium, fontSize: FontSize.sm, marginTop: 8 },
  scopeLine: { fontSize: FontSize.sm, fontFamily: Fonts.bodySemi, marginBottom: 4 },
  scopeSwitch: { marginBottom: 10 },
  filters: { flexDirection: 'row', flexWrap: 'wrap', gap: 8, marginBottom: 16 },
  grid: { flexDirection: 'row', flexWrap: 'wrap', gap: 16, marginBottom: 16, alignItems: 'stretch' },
  pickRow: { minHeight: 48, justifyContent: 'center', paddingHorizontal: 8, borderRadius: Radius.control },
  pickText: { fontSize: FontSize.base, fontFamily: Fonts.body },
  setup: { marginBottom: 16 },
  setupTitle: { fontFamily: Fonts.heading, marginBottom: 4 },
  setupBody: { fontSize: FontSize.sm, fontFamily: Fonts.body, marginBottom: 10, lineHeight: 20 },
  kpiRow: { flexDirection: 'row', gap: 12, flexWrap: 'wrap', marginBottom: 16 },
  cardHeading: { fontSize: FontSize.base, fontFamily: Fonts.heading, marginBottom: 10 },
  statusMeta: { fontSize: FontSize.xs, fontFamily: Fonts.body, marginBottom: 4 },
  zoneRingTitle: { fontSize: FontSize.xs, fontFamily: Fonts.bodySemi, marginTop: 8, marginBottom: 6, textTransform: 'uppercase' },
  zoneRingRow: { flexDirection: 'row', flexWrap: 'wrap', gap: 14 },
  zoneRingItem: { alignItems: 'center', width: 64 },
  zoneRingCode: { fontSize: FontSize.xs, fontFamily: Fonts.bodySemi, marginTop: 4 },
  zoneRingMeta: { fontSize: FontSize.xs, fontFamily: Fonts.body },
  dueCard: { marginBottom: 14 },
  dueRow: { flexDirection: 'row', alignItems: 'center', marginBottom: 12 },
  dueWhen: { fontSize: FontSize.xs, fontFamily: Fonts.bodySemi, textTransform: 'uppercase', marginBottom: 2 },
  dueTitle: { fontSize: FontSize.base, fontFamily: Fonts.heading },
  summary: { marginBottom: 14 },
  summaryHead: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', marginBottom: 6 },
  summaryTitle: { flex: 1, fontSize: FontSize.sm, fontFamily: Fonts.bodySemi },
  summaryCount: { fontSize: FontSize.sm, fontFamily: Fonts.heading },
  summaryMeta: { fontSize: FontSize.xs, fontFamily: Fonts.body, marginTop: 4 },
  districtRow: { flexDirection: 'row', justifyContent: 'space-between', paddingVertical: 8, borderBottomWidth: 1 },
  districtName: { flex: 1, fontSize: FontSize.sm, fontFamily: Fonts.bodySemi },
  districtMeta: { fontSize: FontSize.sm, fontFamily: Fonts.body },
});
