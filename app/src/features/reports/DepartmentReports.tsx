import { router } from 'expo-router';
import { useMemo, useState } from 'react';
import { StyleSheet, Text, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { FontSize, Fonts } from '../../constants/theme';
import { useTerms } from '../../i18n/useTerms';
import { notStored } from '../../lib/loadState';
import { useAuth } from '../../lib/auth';
import { isReader } from '../../lib/reading';
import { useConfDate } from '../../lib/useConfDate';
import { useTheme } from '../../lib/theme';
import { GlassCard } from '../../ui/GlassCard';
import { NeuButton } from '../../ui/NeuButton';
import { NeuSelect } from '../../ui/NeuSelect';
import { PageHeader } from '../../ui/PageHeader';
import { useBreakpoint } from '../../ui/Screen';
import { EmptyState, ErrorState, LoadNotice, SkeletonBlock } from '../../ui/states';
import { useOrgDirectory } from '../admin/api';
import { usePublishedForms, useRoster, useRouted, useSubmissions } from './api';
import {
  ALL_DEPARTMENTS, defaultDeptFilters, departmentChoices, requestHref, rosterExportPath, rosterPath, zoneSummaries, type DeptFilters, type ReportStatusFilter,
} from './departmentModel';
import { downloadExport } from './download';
import { AccessRequestsCard } from '../interventions/AccessRequestsCard';
import { RoutedCards } from './RoutedCards';
import { LatestReports } from './LatestReports';
import { yearChoices } from './monthStrip';
import { ReportPanel } from './ReportPanel';
import { RosterTree } from './RosterTree';
import { formName } from '../../lib/formName';

/**
 * My Reports of a department (L199): the five latest of the own unit, the filters, the roster across the
 * department's forms, the zone summaries of a chosen zone, and a report beside the tree on a wide screen.
 * For an officer (L224, L225): the routed cards in place of the latest five, "My office" or all departments,
 * and the roster as Excel.
 */
export function DepartmentReports({ officer = false }: { officer?: boolean }) {
  const { can, user } = useAuth();
  // D101: a system owner holds no office, so has no routed cards and no "My office".
  const reader = isReader(user);
  const own = officer ? 'received' : 'mine';
  const [exportError, setExportError] = useState<string | null>(null);
  const { t } = useTranslation();
  const terms = useTerms();
  const { theme } = useTheme();
  const cd = useConfDate();
  const { desktop } = useBreakpoint();
  const now = useMemo(() => cd.currentMonth(), [cd.tz]); // eslint-disable-line react-hooks/exhaustive-deps
  const [filters, setFilters] = useState<DeptFilters>(() => ({ ...defaultDeptFilters(now), ...(reader ? { department: ALL_DEPARTMENTS } : {}) }));
  const [open, setOpen] = useState<number | null>(null);
  const set = (patch: Partial<DeptFilters>) => setFilters((f) => ({ ...f, ...patch }));

  const forms = usePublishedForms({ includeRetired: true });
  const zones = useOrgDirectory({ includeRetired: true });
  const latest = useSubmissions({ unit: 'mine', status: 'submitted', sort: 'recent' }, 1, !officer);
  const roster = useRoster(rosterPath(filters, own));
  // L231.8: `form=` narrows the `forms` list too, so the choices stay those of the same query without it.
  const unnarrowed = useRoster(rosterPath({ ...filters, form: '' }, own), !!filters.form);
  const formChoices = (filters.form ? unnarrowed.data?.forms : undefined) ?? roster.data?.forms ?? [];
  const exportPath = rosterExportPath(filters, own);
  const routed = useRouted(officer && !reader);
  const exportExcel = (path: string) => {
    setExportError(null);
    void downloadExport(path, `roster-${roster.data?.window.label ?? filters.year}.xlsx`)
      .catch((e: unknown) => setExportError(e instanceof Error ? e.message : String(e)));
  };
  const shownZones = roster.data?.zones ?? [];
  const summaries = zoneSummaries(shownZones, filters.zone);

  const openReport = (id: number) => (desktop ? setOpen(id) : router.push(`/(app)/reports/${id}` as never));

  const spanOptions = [
    { value: '', label: t('reports.span_year') },
    ...[1, 2, 3, 4].map((n) => ({ value: `q${n}`, label: t('reports.span_quarter', { n }) })),
    ...Array.from({ length: 12 }, (_, i) => ({ value: `m${i + 1}`, label: cd.month(filters.year, i + 1, true) })),
  ];
  const statusOptions = [
    { value: '', label: t('reports.status_all') },
    { value: 'submitted', label: t('reports.status_submitted') },
    { value: 'not_submitted', label: t('reports.entry_not_submitted') },
    ...(officer ? [{ value: 'late', label: t('reports.status_late') }] : []),
  ];

  return (
    <View>
      <PageHeader
        title={t('nav.my_reports')}
        description={t(reader ? 'reports.reader_description' : officer ? 'reports.officer_description' : 'reports.department_description')}
        actions={(
          <>
            {can('reports.export') ? <NeuButton title={t('nav.union_reports')} variant="secondary" onPress={() => router.push('/(app)/union-reports' as never)} /> : null}
            {officer && can('reports.export') && exportPath ? <NeuButton title={t('reports.export_excel')} variant="secondary" onPress={() => exportExcel(exportPath)} /> : null}
            {can('forms.request') ? <NeuButton title={t('reports.request_form')} onPress={() => router.push(requestHref(filters.form) as never)} /> : null}
          </>
        )}
      />

      {/* L213.4: one notice for the screen's reads; a failed part hides itself. */}
      <LoadNotice of={officer && !reader ? [roster, routed] : roster} />
      <AccessRequestsCard />

      {officer && !reader ? <RoutedCards routed={routed} selected={open} onOpen={openReport} /> : null}

      {/* A failed read with nothing to show hides the card: it never says there are no reports. */}
      {officer || (latest.error && !latest.data) || notStored(latest) ? null : <LatestReports
        selected={open}
        onOpen={openReport}
        rows={latest.data?.data.slice(0, 5).map((s) => ({
          id: s.id,
          title: formName(s.form),
          subject: s.district ?? s.zone ?? null,
          period: s.period?.label ?? null,
          submittedAt: s.submitted_at ?? null,
          status: s.display_status,
        }))}
      />}

      <GlassCard style={styles.filters}>
        <NeuSelect
          style={styles.select}
          label={t('common.department')}
          value={filters.department}
          options={[
            ...(reader ? [] : [{ value: '', label: t(officer ? 'reports.my_office' : 'dashboard.scope_my_department') }]),
            ...(officer ? [{ value: ALL_DEPARTMENTS, label: t('dashboard.all_departments') }] : []),
            ...departmentChoices(forms.data ?? []),
          ]}
          onChange={(v) => set({ department: v, form: '' })}
        />
        <NeuSelect
          style={styles.select}
          label={t('reports.filter_form')}
          value={filters.form}
          options={[{ value: '', label: t('common.all') }, ...formChoices.map((f) => ({ value: f.key, label: formName(f) }))]}
          onChange={(v) => set({ form: v })}
        />
        <NeuSelect
          style={styles.select}
          label={t('reports.filter_year')}
          value={String(filters.year)}
          options={yearChoices(now.year).map((y) => ({ value: String(y), label: String(y) }))}
          onChange={(v) => set({ year: Number(v) })}
        />
        <NeuSelect style={styles.select} label={t('reports.filter_span')} value={filters.span} options={spanOptions} onChange={(v) => set({ span: v })} />
        <NeuSelect
          style={styles.select}
          label={t('reports.filter_status')}
          value={filters.status}
          options={statusOptions}
          onChange={(v) => set({ status: v as ReportStatusFilter })}
        />
        <NeuSelect
          style={styles.select}
          label={terms.level('zone')}
          value={filters.zone ? String(filters.zone) : ''}
          options={[
            { value: '', label: t('reports.all_zones', { zones: terms.level('zone', 2).toLowerCase() }) },
            ...(zones.data ?? []).map((z) => ({ value: String(z.id), label: z.name })),
          ]}
          onChange={(v) => set({ zone: v ? Number(v) : undefined })}
        />
      </GlassCard>

      {officer && can('reports.export') && !exportPath ? <Text style={[styles.note, { color: theme.textSoft }]}>{t('reports.export_late_hidden')}</Text> : null}
      {exportError ? <ErrorState message={exportError} /> : null}

      {can('reports.export') && filters.zone && summaries.length > 0 ? (
        <GlassCard style={styles.summaries}>
          <Text style={[styles.title, { color: theme.text }]} accessibilityRole="header">{t('reports.zone_summary')}</Text>
          <View style={styles.buttons}>
            {summaries.map((s) => (
              <NeuButton
                key={`${s.formKey}-${s.periodId}`}
                title={`${s.title} · ${s.periodLabel}`}
                variant="secondary"
                size="sm"
                maxLines={2}
                onPress={() => router.push(`/(app)/union-reports?form=${s.formKey}&period=${s.periodId}&zone=${filters.zone}` as never)}
              />
            ))}
          </View>
        </GlassCard>
      ) : null}

      {!roster.data && !roster.error && !notStored(roster) ? <SkeletonBlock lines={5} /> : null}
      {roster.data && shownZones.length === 0 ? <EmptyState title={t('reports.empty')} hint={t('reports.empty_hint')} /> : null}

      <View style={styles.split}>
        <View style={styles.tree}>
          <RosterTree zones={shownZones} onOpen={openReport} selected={open} />
        </View>
        {desktop && open ? (
          <View style={styles.panel}>
            <ReportPanel id={open} onClose={() => setOpen(null)} />
          </View>
        ) : null}
      </View>
    </View>
  );
}

const styles = StyleSheet.create({
  filters: { flexDirection: 'row', flexWrap: 'wrap', gap: 12, alignItems: 'flex-end', marginBottom: 16, paddingVertical: 16, paddingHorizontal: 20 },
  select: { flex: 1, minWidth: 150, marginBottom: 0 },
  summaries: { marginBottom: 16 },
  note: { fontSize: FontSize.sm, fontFamily: Fonts.body, marginBottom: 12 },
  title: { fontSize: FontSize.base, fontFamily: Fonts.heading, marginBottom: 8 },
  buttons: { flexDirection: 'row', flexWrap: 'wrap', gap: 8 },
  split: { flexDirection: 'row', gap: 16, alignItems: 'stretch' },
  tree: { flex: 1, minWidth: 0 },
  panel: { flex: 1.3, minWidth: 0 },
});
