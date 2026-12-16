import { router } from 'expo-router';
import { useCallback, useMemo, useState } from 'react';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { Colors, Fonts, FontSize, Spacing } from '../../../constants/theme';
import { useOrgDirectory } from '../../../features/admin/api';
import {
  filterParams,
  useFormPeriods,
  useGroupedSubmissions,
  usePublishedForms,
  useSubmissions,
  type FormPeriod,
  type PublishedForm,
  type ReportFilters,
} from '../../../features/reports/api';
import { downloadExport } from '../../../features/reports/download';
import { GroupedReports } from '../../../features/reports/GroupedReports';
import { PastorReports } from '../../../features/reports/PastorReports';
import { ReportChip } from '../../../features/reports/ReportChip';
import type { Submission } from '../../../features/forms/types';
import { ApiError } from '../../../lib/api';
import { useAuth } from '../../../lib/auth';
import { useTheme } from '../../../lib/theme';
import { DataTable, type DataColumn } from '../../../ui/DataTable';
import { GlassCard } from '../../../ui/GlassCard';
import { NeuSelect } from '../../../ui/NeuSelect';
import { Screen } from '../../../ui/Screen';
import { StatusBadge } from '../../../ui/StatusBadge';
import { EmptyState, ErrorState, OfflineBanner, SkeletonBlock } from '../../../ui/states';

type ReportView = 'zone' | 'department' | 'list';

/** The officers' default report: the statistics every district files. */
const OFFICER_DEFAULT_FORM = 'secretary_stats_q';

/**
 * Statuses that only exist against a roster. Outside roster mode on_time/late
 * become submitted + is_late, and "missing" cannot be asked of the list.
 */
function toListFilters(filters: ReportFilters): ReportFilters {
  switch (filters.status) {
    case 'on_time':
      return { ...filters, status: 'submitted', late: false };
    case 'late':
      return { ...filters, status: 'submitted', late: true };
    case 'missing':
      return { ...filters, status: undefined };
    default:
      return filters;
  }
}

/** Short period name for the period dropdown: Q4, H1, Mar… (year has its own dropdown). */
function periodShort(cycle: string | undefined, period: FormPeriod): string {
  if (cycle === 'quarterly') return `Q${period.number}`;
  if (cycle === 'biannual') return `H${period.number}`;
  if (cycle === 'monthly') return new Date(period.year, period.number - 1, 1).toLocaleDateString('en-GB', { month: 'short' });
  return period.label;
}

function periodLabelKey(cycle: string | undefined): string {
  if (cycle === 'quarterly') return 'reports.filter_quarter';
  if (cycle === 'monthly') return 'reports.filter_month';
  if (cycle === 'biannual') return 'reports.filter_half';
  return 'reports.filter_period';
}

/**
 * Reports inbox (spec 7.8, mockup Reports.dc.html). Officers and departmentals
 * get the zone › district accordion — a full roster with missing districts once
 * a district-level form and a period are chosen — plus the flat list; everyone
 * else keeps the flat list.
 */
export default function ReportsScreen() {
  const { can, user } = useAuth();
  // Pastors get the district-first home: monthly church grid by default,
  // quarterly forms behind a tap, past reports under History. Officers and
  // departmentals keep the roster inbox. (A zone leader is also a district
  // pastor — they fill their district's reports here too.)
  const officerLike = can('reports.view.all') || can('reports.view.owned_forms');
  if (!officerLike && user?.postings?.length) {
    return (
      <Screen>
        <PastorReports />
      </Screen>
    );
  }

  return <GroupedReportsInbox />;
}

function GroupedReportsInbox() {
  const { can } = useAuth();
  const { t } = useTranslation();
  const { theme } = useTheme();
  const isOfficer = can('reports.view.all');
  const isDeptUser = can('reports.view.owned_forms');
  const canGroup = isOfficer || isDeptUser
    || can('reports.view.district') || can('reports.view.zone');
  const [view, setView] = useState<ReportView>(canGroup ? 'zone' : 'list');
  const [exportError, setExportError] = useState<string | null>(null);
  const [page, setPage] = useState(1);
  const [crumbs, setCrumbs] = useState<string[]>([]);

  const forms = usePublishedForms();
  const zones = useOrgDirectory();

  // Null until the user first touches a filter: until then the defaults apply
  // (officers: statistics report; departmentals: their first form — both at
  // the latest period that has begun). Derived, so they apply exactly once.
  const [chosen, setChosen] = useState<ReportFilters | null>(null);
  const defaultForm = useMemo(() => {
    if (!canGroup || !forms.data) return undefined;
    const preferred = isDeptUser && !isOfficer
      ? forms.data.find((f) => f.owned)
      : forms.data.find((f) => f.key === OFFICER_DEFAULT_FORM)
        ?? forms.data.find((f) => f.subject_level === 'district');
    return preferred?.key;
  }, [canGroup, isDeptUser, isOfficer, forms.data]);
  const formKey = chosen ? chosen.form : defaultForm;
  const periods = useFormPeriods(formKey);
  const latest = periods.data?.[0];
  const filters: ReportFilters = chosen ?? (defaultForm ? { form: defaultForm, year: latest?.year, period: latest?.id } : {});
  const ready = chosen !== null || (!forms.isPending && (!defaultForm || !periods.isPending));

  const selectedForm: PublishedForm | undefined = forms.data?.find((f) => f.key === filters.form);
  const rosterMode = view !== 'list' && !!filters.form && !!filters.period && selectedForm?.subject_level === 'district';
  const queryFilters = rosterMode ? filters : toListFilters(filters);

  const grouped = useGroupedSubmissions(queryFilters, ready && canGroup && view !== 'list', view === 'department' ? 'department' : 'zone');
  const list = useSubmissions(queryFilters, page, ready && (!canGroup || view === 'list'));
  const isGrouped = view !== 'list';
  const active = isGrouped ? grouped : list;
  const isLoading = !ready || active.isLoading;
  const error = active.error;

  const set = (patch: ReportFilters) => {
    setChosen({ ...filters, ...patch });
    setPage(1);
  };
  const onPathChange = useCallback((labels: string[]) => setCrumbs(labels), []);

  const items = list.data?.data ?? [];
  const groups = isGrouped ? grouped.data?.groups ?? [] : [];
  const roster = isGrouped ? grouped.data?.roster ?? null : null;
  const isEmpty = isGrouped ? groups.length === 0 : items.length === 0;

  const years = useMemo(() => {
    const fromPeriods = [...new Set((periods.data ?? []).map((p) => p.year))];
    if (fromPeriods.length) return fromPeriods;
    const now = new Date().getFullYear();
    return [now, now - 1, now - 2, now - 3];
  }, [periods.data]);
  const periodOptions = (periods.data ?? []).filter((p) => !filters.year || p.year === filters.year);

  const statusOptions = [
    { value: '', label: t('reports.status_all') },
    { value: 'submitted', label: t('reports.status_submitted') },
    { value: 'on_time', label: t('reports.status_on_time') },
    { value: 'late', label: t('reports.status_late') },
    ...(isGrouped ? [{ value: 'missing', label: t('reports.status_missing') }] : []),
    { value: 'returned', label: t('reports.status_returned') },
    { value: 'draft', label: t('reports.status_draft') },
  ];

  const exportExcel = () => {
    setExportError(null);
    const qs = filterParams(toListFilters(filters)).toString();
    void downloadExport(`submissions/export.xlsx${qs ? `?${qs}` : ''}`, 'reports.xlsx')
      .catch((e: unknown) => setExportError(e instanceof Error ? e.message : String(e)));
  };

  const zoneFilterName = filters.zone ? zones.data?.find((z) => z.id === filters.zone)?.name : null;
  const chosenPeriod = periods.data?.find((pp) => pp.id === filters.period);
  const contextLine = [
    selectedForm?.name,
    filters.year ?? chosenPeriod?.year,
    chosenPeriod ? periodShort(selectedForm?.cycle, chosenPeriod) : null,
    zoneFilterName ?? t('reports.all_zones'),
  ].filter(Boolean).join(' · ');
  const drillCrumbs = isGrouped && crumbs.length ? ` › ${crumbs.join(' › ')}` : '';
  const subtitle = `${contextLine}${drillCrumbs}`;
  const summary = roster
    ? t('reports.summary_roster', { submitted: roster.submitted, expected: roster.expected, late: roster.late, missing: roster.missing })
    : isGrouped
      ? grouped.data ? t('reports.summary_total', { count: grouped.data.total }) : ''
      : list.data ? t('reports.summary_total', { count: list.data.meta.total }) : '';

  return (
    <Screen>
      <View style={styles.page}>
        <Text style={[styles.title, { color: theme.text }]} accessibilityRole="header">{t('reports.title')}</Text>
        <Text style={[styles.subtitle, { color: theme.textSoft }]}>{subtitle}</Text>

        <RecentSubmissions />

        <GlassCard style={styles.filterBar}>
          <NeuSelect
            style={styles.select}
            label={t('reports.filter_form')}
            value={filters.form ?? ''}
            options={[{ value: '', label: t('common.all') }, ...(forms.data ?? []).map((f) => ({ value: f.key, label: f.name }))]}
            onChange={(v) => set({ form: v || undefined, period: undefined })}
          />
          <NeuSelect
            style={styles.select}
            label={t('reports.filter_year')}
            value={filters.year ? String(filters.year) : ''}
            options={[{ value: '', label: t('common.all') }, ...years.map((y) => ({ value: String(y), label: String(y) }))]}
            onChange={(v) => {
              const year = v ? Number(v) : undefined;
              const period = periods.data?.find((p) => p.id === filters.period);
              set({ year, period: year && period && period.year !== year ? undefined : filters.period });
            }}
          />
          <NeuSelect
            style={styles.select}
            label={t(periodLabelKey(selectedForm?.cycle))}
            value={filters.period ? String(filters.period) : ''}
            disabled={!filters.form}
            options={[
              { value: '', label: t('common.all') },
              ...periodOptions.map((p) => ({ value: String(p.id), label: filters.year ? periodShort(selectedForm?.cycle, p) : p.label })),
            ]}
            onChange={(v) => {
              const period = periods.data?.find((p) => String(p.id) === v);
              set({ period: period?.id, year: period?.year ?? filters.year });
            }}
          />
          <NeuSelect
            style={styles.select}
            label={t('reports.filter_status')}
            value={filters.status ?? ''}
            options={statusOptions}
            onChange={(v) => set({ status: v || undefined })}
          />
          <NeuSelect
            style={styles.select}
            label={t('reports.filter_zone')}
            value={filters.zone ? String(filters.zone) : ''}
            options={[{ value: '', label: t('reports.all_zones') }, ...(zones.data ?? []).map((z) => ({ value: String(z.id), label: z.name }))]}
            onChange={(v) => set({ zone: v ? Number(v) : undefined })}
          />
          <View style={styles.chips}>
            <ReportChip label={t('reports.late_only')} selected={!!filters.late} onPress={() => set({ late: filters.late ? undefined : true })} />
            {can('reports.export') ? <ReportChip label={t('reports.export_excel')} primary onPress={exportExcel} /> : null}
          </View>
        </GlassCard>
        {exportError ? <ErrorState message={exportError} /> : null}

        <View style={styles.groupRow}>
          {canGroup ? (
            <>
              <Text style={[styles.small, { color: theme.textSoft }]}>{t('reports.group_by')}</Text>
              <ReportChip label={t('reports.group_zone')} selected={view === 'zone'} onPress={() => setView('zone')} />
              {isOfficer ? (
                <ReportChip label={t('reports.group_department')} selected={view === 'department'} onPress={() => setView('department')} />
              ) : null}
              <ReportChip label={t('reports.view_list')} selected={view === 'list'} onPress={() => setView('list')} />
            </>
          ) : null}
          {summary && !roster ? <Text style={[styles.small, styles.summary, { color: theme.textSoft }]}>{summary}</Text> : null}
        </View>
        {filters.status === 'missing' && !rosterMode ? (
          <Text style={[styles.small, styles.hint, { color: theme.textSoft }]}>{t('reports.missing_needs_grouped')}</Text>
        ) : null}

        {roster ? <RosterStatCards roster={roster} /> : null}

        {error instanceof ApiError && error.status === 0 ? <OfflineBanner /> : null}
        {isLoading ? <SkeletonBlock lines={5} /> : null}
        {error && !(error instanceof ApiError && error.status === 0) ? (
          <ErrorState message={error.message} onRetry={() => void active.refetch()} />
        ) : null}
        {!isLoading && !error && isEmpty ? <EmptyState title={t('reports.empty')} hint={t('reports.empty_hint')} /> : null}

        {!isLoading && !error && isGrouped && groups.length > 0 ? (
          <GroupedReports key={view} groups={groups} periodId={rosterMode ? filters.period : undefined} onPathChange={onPathChange} />
        ) : null}

        {!isLoading && !error && !isGrouped && items.length > 0 ? (
          <DataTable
            columns={reportColumns(t)}
            rows={items}
            rowKey={(s) => s.id}
            onRowPress={(s) => router.push(`/(app)/reports/${s.id}` as never)}
            defaultSortKey="period"
            defaultSortDesc
            defaultHidden={['pastors']}
            exportName={can('reports.export') ? 'reports' : undefined}
          />
        ) : null}

        {!isGrouped && list.data && list.data.meta.last_page > 1 ? (
          <View style={styles.pager}>
            <Pressable disabled={page <= 1} onPress={() => setPage((p) => p - 1)} accessibilityRole="button">
              <Text style={[styles.pagerText, { color: theme.accent }, page <= 1 && styles.pagerOff]}>{t('reports.prev')}</Text>
            </Pressable>
            <Text style={[styles.pagerText, { color: theme.accent }]}>{list.data.meta.current_page} / {list.data.meta.last_page}</Text>
            <Pressable disabled={page >= list.data.meta.last_page} onPress={() => setPage((p) => p + 1)} accessibilityRole="button">
              <Text style={[styles.pagerText, { color: theme.accent }, page >= list.data.meta.last_page && styles.pagerOff]}>{t('reports.next')}</Text>
            </Pressable>
          </View>
        ) : null}
      </View>
    </Screen>
  );
}

/**
 * Latest submissions across every form — the form-filtered roster below can
 * only show one form at a time, so without this strip a freshly filed report
 * in any other form leaves no trace on the officer's screen.
 */
function RecentSubmissions() {
  const { t } = useTranslation();
  const [now] = useState(() => Date.now()); // fixed at mount so render stays pure
  /** Compact "x minutes/hours/days ago" for the recent strip. */
  const timeAgo = (iso: string): string => {
    const mins = Math.max(0, Math.floor((now - new Date(iso).getTime()) / 60000));
    if (mins < 1) return t('reports.ago_now');
    if (mins < 60) return t('reports.ago_minutes', { count: mins });
    const hours = Math.floor(mins / 60);
    if (hours < 24) return t('reports.ago_hours', { count: hours });
    return t('reports.ago_days', { count: Math.floor(hours / 24) });
  };
  const { theme } = useTheme();
  const recent = useSubmissions({ status: 'submitted', sort: 'recent' }, 1);
  const items = (recent.data?.data ?? []).slice(0, 5);
  if (items.length === 0) return null;
  return (
    <GlassCard style={styles.recentCard}>
      <Text style={[styles.recentTitle, { color: theme.text }]}>{t('reports.recent_title')}</Text>
      {items.map((s) => (
        <Pressable
          key={s.id}
          accessibilityRole="button"
          onPress={() => router.push(`/(app)/reports/${s.id}` as never)}
          style={({ pressed }) => [styles.recentRow, pressed && styles.recentRowPressed]}
        >
          <View style={styles.recentRowMain}>
            <Text style={[styles.recentForm, { color: theme.text }]} numberOfLines={1}>
              {s.form.display_name ?? s.form.title}
            </Text>
            <Text style={[styles.recentMeta, { color: theme.textSoft }]} numberOfLines={1}>
              {[s.district ?? s.zone, s.period?.label].filter(Boolean).join(' · ')}
            </Text>
          </View>
          <Text style={[styles.recentTime, { color: theme.accent }]}>{s.submitted_at ? timeAgo(s.submitted_at) : ''}</Text>
        </Pressable>
      ))}
    </GlassCard>
  );
}

/** The mock's summary strip: submitted/late/missing counts plus the navy percent card. */
function RosterStatCards({ roster }: { roster: { expected: number; submitted: number; late: number; missing: number } }) {
  const { t } = useTranslation();
  const { theme } = useTheme();
  const pct = roster.expected ? Math.round((roster.submitted / roster.expected) * 100) : 0;
  const card = (value: string, caption: string, valueColor: string, dark = false) => (
    <GlassCard key={caption} style={[styles.statCard, dark && styles.statCardDark]}>
      <Text style={[styles.statValue, { color: dark ? '#fff' : valueColor }]}>{value}</Text>
      <Text style={[styles.statCaption, { color: dark ? 'rgba(255,255,255,0.75)' : theme.textSoft }]}>{caption}</Text>
    </GlassCard>
  );
  return (
    <View style={styles.statRow}>
      {card(String(roster.submitted), t('reports.status_submitted'), Colors.teal)}
      {card(String(roster.late), t('reports.legend_late'), '#e0970e')}
      {card(String(roster.missing), t('reports.status_missing'), '#c1333f')}
      {card(`${pct}%`, t('reports.of_districts', { count: roster.expected }), '#fff', true)}
    </View>
  );
}

function pastorsLine(item: Submission): string | null {
  if (!item.pastors?.length) return null;
  return item.pastors.map((p) => [p.name, p.phone ?? p.email].filter(Boolean).join(' · ')).join('  |  ');
}

/** Column set for the reports DataTable — used on both the wide table and the stacked cards. */
function reportColumns(t: (key: string) => string): DataColumn<Submission>[] {
  return [
    {
      key: 'form',
      label: t('common.form'),
      value: (s) => s.form.title,
      flex: 2,
      hideable: false,
    },
    {
      key: 'period',
      label: t('reports.filter_period'),
      value: (s) => s.period?.label,
      sortValue: (s) => s.period?.id,
    },
    {
      key: 'district',
      label: t('reports.district_zone'),
      value: (s) => s.district ?? s.zone,
    },
    {
      key: 'ref',
      label: t('reports.ref'),
      value: (s) => s.reference_no,
    },
    {
      key: 'status',
      label: t('reports.filter_status'),
      value: (s) => s.display_status,
      render: (s) => <StatusBadge status={s.display_status} />,
    },
    {
      key: 'pastors',
      label: t('reports.pastors'),
      value: (s) => pastorsLine(s) ?? '',
    },
  ];
}

const styles = StyleSheet.create({
  statRow: { flexDirection: 'row', flexWrap: 'wrap', gap: 12, marginBottom: 16 },
  statCard: { paddingVertical: 14, paddingHorizontal: 22, minWidth: 120, flexGrow: 1, flexBasis: 120 },
  statCardDark: { backgroundColor: Colors.navy },
  statValue: { fontSize: FontSize.xl, fontFamily: Fonts.headingExtra },
  statCaption: { fontSize: FontSize.xs, fontFamily: Fonts.body, marginTop: 2 },
  page: { width: '100%', maxWidth: 1360, alignSelf: 'center' },
  title: { fontSize: FontSize.xxl, fontFamily: Fonts.headingExtra },
  subtitle: { fontSize: 13, fontFamily: Fonts.body, marginTop: 6, marginBottom: 18 },
  filterBar: { paddingVertical: 16, paddingHorizontal: 20, flexDirection: 'row', flexWrap: 'wrap', gap: 12, alignItems: 'flex-end' },
  select: { flex: 1, minWidth: 150, marginBottom: 0 },
  chips: { flexDirection: 'row', flexWrap: 'wrap', gap: 12 },
  groupRow: { flexDirection: 'row', flexWrap: 'wrap', alignItems: 'center', gap: 10, marginVertical: 16 },
  small: { fontSize: 13, fontFamily: Fonts.body },
  summary: { marginLeft: 'auto' },
  hint: { marginBottom: Spacing(3) },
  pager: { flexDirection: 'row', justifyContent: 'center', gap: 24, marginVertical: 14 },
  pagerText: { fontWeight: '700' },
  pagerOff: { opacity: 0.35 },
  recentCard: { paddingVertical: 12, paddingHorizontal: 16, marginBottom: 14 },
  recentTitle: { fontSize: FontSize.base, fontFamily: Fonts.headingExtra, marginBottom: 6 },
  recentRow: { flexDirection: 'row', alignItems: 'center', gap: 12, paddingVertical: 8, borderTopWidth: 1, borderTopColor: 'rgba(0,51,101,0.08)' },
  recentRowPressed: { opacity: 0.6 },
  recentRowMain: { flex: 1, minWidth: 0 },
  recentForm: { fontSize: FontSize.sm, fontFamily: Fonts.bodySemi },
  recentMeta: { fontSize: FontSize.xs, fontFamily: Fonts.body, marginTop: 1 },
  recentTime: { fontSize: FontSize.xs, fontFamily: Fonts.bodySemi },
});
