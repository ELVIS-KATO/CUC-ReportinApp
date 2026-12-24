import { router } from 'expo-router';
import { useEffect, useMemo, useState } from 'react';
import { ActivityIndicator, Pressable, ScrollView, StyleSheet, Text, View } from 'react-native';
import { useTranslation } from 'react-i18next';
import type { TFunction } from 'i18next';

import { Colors, Fonts, FontSize, Radius } from '../../constants/theme';
import type { Submission } from '../forms/types';
import { GlassCard } from '../../ui/GlassCard';
import { StatusBadge } from '../../ui/StatusBadge';
import { useTerms } from '../../i18n/useTerms';
import { currencyKey } from '../../lib/config';
import { useConfig } from '../../lib/ConfigProvider';
import { useChurchFigures, type ChurchFigureRow, type ReportGroup, type RosterStatus } from './api';
import { downloadExport } from './download';
import { useReportsPalette, type ReportsPalette } from './palette';
import { ReportChip } from './ReportChip';

type Props = {
  groups: ReportGroup[];
  /** Period of the roster (church figures are fetched for it); undefined outside roster mode. */
  periodId?: number;
  /** Labels of the most recently expanded zone (and district), for the breadcrumb. */
  onPathChange?: (labels: string[]) => void;
};

type Path = { zone?: string; district?: string };

const isDept = (node: ReportGroup) => node.key.startsWith('dept:');
const zonesOf = (groups: ReportGroup[]) => groups.flatMap((g) => (isDept(g) ? g.children : [g]));

export function formatDay(iso: string | null | undefined): string {
  if (!iso) return '';
  const d = new Date(iso.length === 10 ? `${iso}T00:00:00` : iso);
  return Number.isNaN(d.getTime()) ? '' : d.toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric' });
}

const formatNumber = (n: number) => n.toLocaleString();

/** Monogram badge letters: the zone code when there is one, else word initials. */
function monogram(zone: ReportGroup): string {
  if (zone.code) return zone.code.slice(0, 3).toUpperCase();
  const words = (zone.label ?? '').split(/\s+/).filter(Boolean);
  return words.slice(0, 3).map((w) => w[0]).join('').toUpperCase() || '—';
}

type ZoneStatus = 'complete' | 'in_progress' | 'not_started';

function zoneStatus(zone: ReportGroup): ZoneStatus | null {
  if (zone.expected === undefined) return null;
  const submitted = zone.submitted ?? 0;
  if (zone.expected > 0 && submitted >= zone.expected) return 'complete';
  return submitted > 0 ? 'in_progress' : 'not_started';
}

/** Zone-card accents (Zone Cards Redesign mock): soft tinted pills per zone state. */
const ZONE_PILL: Record<ZoneStatus, { bg: string; fg: string }> = {
  complete: { bg: 'rgba(20,124,113,0.14)', fg: '#0e6f64' },
  in_progress: { bg: 'rgba(224,151,14,0.16)', fg: '#9a5b00' },
  not_started: { bg: 'rgba(193,51,63,0.12)', fg: '#c1333f' },
};

const DISTRICT_PILL: Record<string, { bg: string; fg: string }> = {
  on_time: { bg: 'rgba(20,124,113,0.14)', fg: '#0e6f64' },
  late: { bg: 'rgba(224,151,14,0.16)', fg: '#9a5b00' },
  missing: { bg: 'rgba(193,51,63,0.12)', fg: '#c1333f' },
  returned: { bg: 'rgba(224,151,14,0.16)', fg: '#9a5b00' },
  draft: { bg: 'rgba(75,86,168,0.12)', fg: '#4b56a8' },
};

function segmentColor(status: RosterStatus | undefined, p: ReportsPalette): string {
  switch (status) {
    case 'on_time': return p.submitted;
    case 'late': return '#e0970e';
    case 'returned': return '#e0970e';
    case 'draft': return p.missing;
    default: return p.track;
  }
}

/**
 * Reports inbox as zone cards (Zone Cards Redesign mock): one elevated card per
 * zone — monogram badge, state pill, a segmented bar with one segment per
 * district coloured by that district's state — expanding to district rows and,
 * for a filed district, its reference, Open/Print and the per-church figures.
 *
 * Every summary row is its own Pressable and expanded content is a sibling
 * below it, never a child: Pressable-in-Pressable is invalid <button> nesting
 * on web. The first zone starts open.
 */
export function GroupedReports({ groups, periodId, onPathChange }: Props) {
  const { t } = useTranslation();
  const p = useReportsPalette();
  const firstZone = zonesOf(groups)[0]?.key;
  const [open, setOpen] = useState<Set<string>>(() => new Set(firstZone ? [firstZone] : []));
  // Department sections start (and stay) open until collapsed.
  const [closedDepts, setClosedDepts] = useState<Set<string>>(() => new Set());
  const [path, setPath] = useState<Path>(() => ({ zone: firstZone }));

  const labels = useMemo(() => {
    const visibleZones = groups.flatMap((g) => (isDept(g) ? (closedDepts.has(g.key) ? [] : g.children) : [g]));
    const zone = visibleZones.find((z) => z.key === path.zone);
    if (!zone || !open.has(zone.key)) return [];
    const district = zone.children.find((d) => d.key === path.district);
    return [zone.label ?? '—', ...(district && open.has(district.key) ? [district.label ?? '—'] : [])];
  }, [groups, path, open, closedDepts]);
  const labelsKey = labels.join('\u0000');
  useEffect(() => {
    onPathChange?.(labelsKey ? labelsKey.split('\u0000') : []);
  }, [labelsKey, onPathChange]);

  const toggle = (key: string, crumb?: Path) => {
    const opening = !open.has(key);
    setOpen((prev) => {
      const next = new Set(prev);
      if (next.has(key)) next.delete(key); else next.add(key);
      return next;
    });
    if (crumb && opening) setPath(crumb);
    else if (crumb && path.district === key) setPath({ zone: path.zone });
    else if (crumb && path.zone === key) setPath({});
  };

  const allKeys = useMemo(() => {
    const keys: string[] = [];
    for (const zone of zonesOf(groups)) {
      keys.push(zone.key);
      for (const district of zone.children) {
        if (district.status !== 'missing') keys.push(district.key);
      }
    }
    return keys;
  }, [groups]);

  const renderZone = (zone: ReportGroup) => (
    <ZoneCard
      key={zone.key}
      zone={zone}
      isOpen={open.has(zone.key)}
      open={open}
      periodId={periodId}
      p={p}
      onToggleZone={() => toggle(zone.key, { zone: zone.key })}
      onToggleDistrict={(key) => toggle(key, { zone: zone.key, district: key })}
    />
  );

  return (
    <View>
      <View style={styles.controlsRow}>
        <View style={styles.expandBtns}>
          <ReportChip label={t('reports.expand_all')} onPress={() => setOpen(new Set(allKeys))} />
          <ReportChip label={t('reports.collapse_all')} onPress={() => setOpen(new Set())} />
        </View>
        <View style={styles.legend}>
          <LegendSwatch color={p.submitted} label={t('reports.status_submitted')} />
          <LegendSwatch color="#e0970e" label={t('reports.legend_late')} />
          <LegendSwatch color={p.track} label={t('reports.status_missing')} />
        </View>
      </View>
      <Text style={[styles.legendNote, { color: p.theme.textSoft }]}>{t('reports.legend_note')}</Text>

      {groups.map((node) => {
        if (!isDept(node)) return renderZone(node);
        const isOpen = !closedDepts.has(node.key);
        return (
          <View key={node.key}>
            <Pressable
              accessibilityRole="button"
              accessibilityState={{ expanded: isOpen }}
              onPress={() =>
                setClosedDepts((prev) => {
                  const next = new Set(prev);
                  if (next.has(node.key)) next.delete(node.key); else next.add(node.key);
                  return next;
                })
              }
              style={[styles.deptRow, { backgroundColor: p.raised }]}
            >
              <Chevron open={isOpen} color={p.submitted} />
              <Text style={[styles.name, { color: p.theme.text }]} numberOfLines={1}>
                {node.label ?? t('reports.conference_office')}
              </Text>
              <Text style={[styles.small, { color: p.theme.textSoft }]}>{t('reports.report_count', { count: node.count })}</Text>
            </Pressable>
            {isOpen ? node.children.map((zone) => renderZone(zone)) : null}
          </View>
        );
      })}
    </View>
  );
}

function LegendSwatch({ color, label }: { color: string; label: string }) {
  return (
    <View style={styles.legendItem}>
      <View style={[styles.swatch, { backgroundColor: color }]} />
      <Text style={styles.legendText}>{label}</Text>
    </View>
  );
}

function Chevron({ open, color, hidden }: { open: boolean; color: string; hidden?: boolean }) {
  return (
    <Text style={[styles.chevron, { color }, open && styles.chevronOpen, hidden && styles.hidden]} aria-hidden>
      ▸
    </Text>
  );
}

/** One zone card: badge, name, state pill, "x / y submitted", segmented district bar. */
function ZoneCard({ zone, isOpen, open, periodId, p, onToggleZone, onToggleDistrict }: {
  zone: ReportGroup;
  isOpen: boolean;
  open: Set<string>;
  periodId?: number;
  p: ReportsPalette;
  onToggleZone: () => void;
  onToggleDistrict: (key: string) => void;
}) {
  const { t } = useTranslation();
  const roster = zone.expected !== undefined;
  const districtCount = roster ? zone.expected ?? 0 : zone.children.length;
  const submitted = zone.submitted ?? 0;
  const pct = districtCount ? Math.round((submitted / districtCount) * 100) : 0;
  const status = zoneStatus(zone);
  const label = zone.label ?? '—';

  return (
    <GlassCard style={styles.zoneCard}>
      <Pressable
        accessibilityRole="button"
        accessibilityState={{ expanded: isOpen }}
        accessibilityLabel={t(isOpen ? 'reports.collapse' : 'reports.expand', { name: label })}
        onPress={onToggleZone}
        style={styles.zoneHead}
      >
        <View style={[styles.badge, { backgroundColor: Colors.navy }]}>
          <Text style={styles.badgeText}>{monogram(zone)}</Text>
        </View>
        <View style={styles.zoneTitleWrap}>
          <View style={styles.zoneTitleRow}>
            <Text style={[styles.zoneName, { color: p.theme.text }]} numberOfLines={1}>{label}</Text>
            {status ? (
              <View style={[styles.statePill, { backgroundColor: ZONE_PILL[status].bg }]}>
                <Text style={[styles.statePillText, { color: ZONE_PILL[status].fg }]}>
                  {t(`reports.zone_${status}`)}
                </Text>
              </View>
            ) : null}
          </View>
          <Text style={[styles.small, { color: p.theme.textSoft }]}>
            {t('reports.district_count', { count: districtCount })}
          </Text>
        </View>
        <View style={[styles.chevronCircle, { borderColor: p.chipBorder, backgroundColor: p.chipBg }]}>
          <Text style={[styles.chevronCircleText, { color: p.theme.textSoft }]}>{isOpen ? '⌃' : '⌄'}</Text>
        </View>
      </Pressable>

      {roster ? (
        <View style={styles.progressBlock}>
          <View style={styles.progressLine}>
            <Text style={[styles.progressCount, { color: p.theme.text }]}>
              {t('reports.zone_progress', { submitted, expected: districtCount })}
            </Text>
            <Text style={[styles.progressPct, { color: p.theme.textSoft }]}>{pct}%</Text>
          </View>
          <View style={styles.segments}>
            {zone.children.map((d) => (
              <View key={d.key} style={[styles.segment, { backgroundColor: segmentColor(d.status, p) }]} />
            ))}
          </View>
        </View>
      ) : (
        <Text style={[styles.small, styles.countOnly, { color: p.theme.textSoft }]}>{t('reports.report_count', { count: zone.count })}</Text>
      )}

      {isOpen ? (
        <View style={styles.districtList}>
          {zone.children.map((district) => (
            <View key={district.key}>
              <DistrictRow
                district={district}
                isOpen={open.has(district.key)}
                p={p}
                onPress={() => onToggleDistrict(district.key)}
              />
              {open.has(district.key) ? <DistrictDetail district={district} periodId={periodId} p={p} /> : null}
            </View>
          ))}
          {zone.submissions.map((s) => <SubmissionRow key={`zs-${s.id}`} submission={s} p={p} />)}
        </View>
      ) : null}
    </GlassCard>
  );
}

function statusPill(status: RosterStatus, dueOn: string | undefined, p: ReportsPalette, t: TFunction) {
  switch (status) {
    case 'on_time':
      return { label: t('reports.pill_on_time'), color: p.submitted };
    case 'late':
      return { label: t('reports.pill_late'), color: '#9a5b00' };
    case 'missing':
      return { label: t('reports.pill_missing', { date: formatDay(dueOn) }), color: '#c1333f' };
    case 'returned':
      return { label: t('reports.pill_returned'), color: '#9a5b00' };
    default:
      return { label: t('reports.pill_draft'), color: p.missing };
  }
}

function pastorLine(district: ReportGroup, t: TFunction): string | null {
  const pastors = district.pastors ?? district.submissions[0]?.pastors ?? [];
  if (!pastors.length) return null;
  return pastors
    .map((pastor) => [t('reports.district_pastor', { name: pastor.name }), pastor.phone].filter(Boolean).join(' · '))
    .join('  |  ');
}

function DistrictRow({ district, isOpen, p, onPress }: { district: ReportGroup; isOpen: boolean; p: ReportsPalette; onPress: () => void }) {
  const { t } = useTranslation();
  const missing = district.status === 'missing';
  const pill = district.status ? statusPill(district.status, district.due_on, p, t) : null;
  const pillColors = district.status ? DISTRICT_PILL[district.status] : null;
  const contact = pastorLine(district, t);
  const label = district.label ?? '—';
  const churches = district.church_count;
  const content = (
    <>
      <Chevron open={isOpen} color={p.submitted} hidden={missing} />
      <View style={styles.districtNameWrap}>
        <Text style={[styles.districtName, { color: p.theme.text }]} numberOfLines={1}>{label}</Text>
        <Text style={[styles.small, { color: p.theme.textSoft }]} numberOfLines={1}>
          {[
            churches !== undefined ? t('reports.church_count', { count: churches }) : null,
            contact,
          ].filter(Boolean).join(' · ')}
        </Text>
      </View>
      {pill && pillColors ? (
        <View style={[styles.districtPill, { backgroundColor: pillColors.bg }]}>
          <Text style={[styles.districtPillText, { color: pillColors.fg }]} numberOfLines={1}>{pill.label}</Text>
        </View>
      ) : null}
      {!district.status ? (
        <Text style={[styles.small, { color: p.theme.textSoft }]}>{t('reports.report_count', { count: district.count })}</Text>
      ) : null}
    </>
  );
  const rowStyle = [styles.districtRow, { backgroundColor: p.raised, borderColor: p.line }];
  // A missing district has nothing to expand.
  if (missing) return <View style={rowStyle}>{content}</View>;
  return (
    <Pressable
      accessibilityRole="button"
      accessibilityState={{ expanded: isOpen }}
      accessibilityLabel={t(isOpen ? 'reports.collapse' : 'reports.expand', { name: label })}
      onPress={onPress}
      style={rowStyle}
    >
      {content}
    </Pressable>
  );
}

function DistrictDetail({ district, periodId, p }: { district: ReportGroup; periodId?: number; p: ReportsPalette }) {
  const { t } = useTranslation();
  const [printError, setPrintError] = useState<string | null>(null);
  // Outside roster mode a district simply lists its reports.
  if (!district.status) {
    return <View>{district.submissions.map((s) => <SubmissionRow key={`ds-${s.id}`} submission={s} p={p} indent />)}</View>;
  }
  const submissionId = district.submission_id;
  const districtId = Number(district.key.replace('district:', ''));
  const reference = submissionId
    ? t('reports.reference_line', { ref: district.reference ?? '—', date: formatDay(district.submitted_at) || '—' })
    : null;
  return (
    <View style={styles.detail}>
      {submissionId ? (
        <View style={styles.detailActions}>
          <Text style={[styles.small, styles.reference, { color: p.theme.textSoft }]}>{reference}</Text>
          <ReportChip label={t('reports.open_full_report')} onPress={() => router.push(`/(app)/reports/${submissionId}` as never)} />
          <ReportChip
            label={t('reports.print')}
            onPress={() => {
              setPrintError(null);
              void downloadExport(`submissions/${submissionId}/pdf`, `${district.reference ?? `report-${submissionId}`}.pdf`)
                .catch((e: unknown) => setPrintError(e instanceof Error ? e.message : String(e)));
            }}
          />
        </View>
      ) : null}
      {printError ? <Text style={[styles.small, { color: '#c1333f' }]}>{printError}</Text> : null}
      <ChurchTable districtId={districtId} periodId={periodId} p={p} />
    </View>
  );
}

const COLUMNS: { key: keyof ChurchFigureRow; label: string; flex: number; numeric: boolean }[] = [
  { key: 'name', label: 'reports.col_church', flex: 26, numeric: false },
  { key: 'type', label: 'reports.col_type', flex: 12, numeric: false },
  { key: 'members', label: 'reports.col_members', flex: 12, numeric: true },
  { key: 'baptisms', label: 'reports.col_baptisms', flex: 12, numeric: true },
  { key: 'tithe_received', label: 'reports.col_tithe_received', flex: 14, numeric: true },
  { key: 'tithe_remitted', label: 'reports.col_tithe_remitted', flex: 14, numeric: true },
  { key: 'seventh_sabbath', label: 'reports.col_seventh_sabbath', flex: 10, numeric: true },
];

function ChurchTable({ districtId, periodId, p }: { districtId: number; periodId?: number; p: ReportsPalette }) {
  const { t } = useTranslation();
  const { currency } = useConfig();
  const terms = useTerms();
  const figures = useChurchFigures(districtId, periodId);
  if (figures.isLoading) return <ActivityIndicator color={p.submitted} style={styles.loading} />;
  if (figures.error) return <Text style={[styles.small, { color: '#c1333f' }]}>{t('reports.figures_failed')}</Text>;
  const rows = figures.data?.data ?? [];
  if (!rows.length) return <Text style={[styles.small, { color: p.theme.textSoft }]}>{t('reports.no_churches')}</Text>;
  const totals = figures.data?.totals;

  const cellText = (row: ChurchFigureRow, key: keyof ChurchFigureRow) => {
    const value = row[key];
    if (key === 'type') return t(`churches_page.${String(value)}`, { defaultValue: String(value) });
    return typeof value === 'number' ? formatNumber(value) : String(value);
  };
  const hasData = (row: ChurchFigureRow) =>
    Boolean(row.members || row.baptisms || row.tithe_received || row.tithe_remitted || row.seventh_sabbath);

  return (
    <ScrollView horizontal contentContainerStyle={styles.tableScroll} showsHorizontalScrollIndicator={false}>
      <View style={[styles.table, { borderColor: p.tableBorder }]} role="table">
        <View style={[styles.tr, { backgroundColor: p.raised, borderBottomColor: p.tableBorder, borderBottomWidth: 1 }]} role="row">
          {COLUMNS.map((c) => (
            <Text
              key={c.key}
              role="columnheader"
              style={[styles.th, { flex: c.flex, color: p.theme.textSoft }, c.numeric && styles.num]}
            >
              {c.key === 'name' ? terms.level('church') : t(currencyKey(c.label, currency.code), { currency: currency.code })}
            </Text>
          ))}
        </View>
        {rows.map((row, ri) => (
          <View key={`${row.church_id}-${ri}`} style={[styles.tr, { borderBottomColor: p.tableRow, borderBottomWidth: 1 }]} role="row">
            {COLUMNS.map((c) => (
              <Text
                key={c.key}
                role={c.key === 'name' ? 'rowheader' : 'cell'}
                style={[styles.td, { flex: c.flex, color: p.theme.text }, c.key === 'name' && styles.semi, c.numeric && styles.num]}
                numberOfLines={2}
              >
                {c.key === 'name' ? (
                  <>
                    <Text style={{ color: hasData(row) ? p.submitted : '#c3ccd4' }}>● </Text>
                    {cellText(row, c.key)}
                  </>
                ) : cellText(row, c.key)}
              </Text>
            ))}
          </View>
        ))}
        {totals ? (
          <View style={[styles.tr, { backgroundColor: p.raised }]} role="row">
            {COLUMNS.map((c) => (
              <Text key={c.key} role="cell" style={[styles.td, styles.bold, { flex: c.flex, color: p.theme.text }, c.numeric && styles.num]}>
                {c.key === 'name' ? t('reports.district_total') : c.numeric ? formatNumber(totals[c.key as keyof typeof totals]) : ''}
              </Text>
            ))}
          </View>
        ) : null}
      </View>
    </ScrollView>
  );
}

function SubmissionRow({ submission, p, indent }: { submission: Submission; p: ReportsPalette; indent?: boolean }) {
  return (
    <Pressable
      accessibilityRole="button"
      onPress={() => router.push(`/(app)/reports/${submission.id}` as never)}
      style={[styles.submissionRow, { borderTopColor: p.line }, indent && styles.indent]}
    >
      <View style={styles.submissionMain}>
        <Text style={[styles.submissionTitle, { color: p.theme.text }]} numberOfLines={1}>{submission.form.title}</Text>
        <Text style={[styles.small, { color: p.theme.textSoft }]} numberOfLines={1}>
          {[submission.period?.label, submission.reference_no].filter(Boolean).join(' · ')}
        </Text>
      </View>
      <StatusBadge status={submission.display_status} />
    </Pressable>
  );
}

const styles = StyleSheet.create({
  controlsRow: { flexDirection: 'row', flexWrap: 'wrap', alignItems: 'center', gap: 12, marginBottom: 4 },
  expandBtns: { flexDirection: 'row', gap: 10 },
  legend: { flexDirection: 'row', flexWrap: 'wrap', gap: 14, marginLeft: 'auto' },
  legendItem: { flexDirection: 'row', alignItems: 'center', gap: 6 },
  swatch: { width: 12, height: 12, borderRadius: 3 },
  legendText: { fontSize: 13, fontFamily: Fonts.body },
  legendNote: { fontSize: 12, fontFamily: Fonts.body, textAlign: 'right', marginBottom: 14 },
  deptRow: { flexDirection: 'row', alignItems: 'center', gap: 14, minHeight: 44, paddingVertical: 12, paddingHorizontal: 20, borderRadius: Radius.card, marginBottom: 10 },
  zoneCard: { padding: 16, marginBottom: 14 },
  zoneHead: { flexDirection: 'row', alignItems: 'center', gap: 14 },
  badge: { width: 52, height: 52, borderRadius: 14, alignItems: 'center', justifyContent: 'center' },
  badgeText: { color: '#fff', fontSize: FontSize.base, fontFamily: Fonts.headingExtra, letterSpacing: 0.5 },
  zoneTitleWrap: { flex: 1, gap: 2 },
  zoneTitleRow: { flexDirection: 'row', alignItems: 'center', flexWrap: 'wrap', gap: 10 },
  zoneName: { fontSize: FontSize.lg, fontFamily: Fonts.headingSemi, flexShrink: 1 },
  statePill: { borderRadius: Radius.pill, paddingHorizontal: 10, paddingVertical: 3 },
  statePillText: { fontSize: FontSize.xs, fontFamily: Fonts.bodySemi },
  chevronCircle: { width: 36, height: 36, borderRadius: 18, borderWidth: 1, alignItems: 'center', justifyContent: 'center' },
  chevronCircleText: { fontSize: 16, lineHeight: 20 },
  progressBlock: { marginTop: 14, gap: 6 },
  progressLine: { flexDirection: 'row', alignItems: 'baseline', justifyContent: 'space-between' },
  progressCount: { fontSize: FontSize.sm, fontFamily: Fonts.bodyBold },
  progressPct: { fontSize: FontSize.sm, fontFamily: Fonts.body },
  segments: { flexDirection: 'row', gap: 4 },
  segment: { flex: 1, height: 8, borderRadius: 4 },
  countOnly: { marginTop: 10 },
  districtList: { marginTop: 14, gap: 8 },
  districtRow: {
    flexDirection: 'row', alignItems: 'center', gap: 12,
    minHeight: 44, paddingVertical: 10, paddingHorizontal: 14,
    borderRadius: Radius.control, borderWidth: 1,
  },
  districtNameWrap: { flex: 1, gap: 1 },
  districtName: { fontSize: FontSize.base, fontFamily: Fonts.bodyBold },
  districtPill: { borderRadius: Radius.pill, paddingVertical: 4, paddingHorizontal: 12 },
  districtPillText: { fontSize: FontSize.xs, fontFamily: Fonts.bodySemi },
  chevron: { width: 16, fontSize: FontSize.base, textAlign: 'center' },
  chevronOpen: { transform: [{ rotate: '90deg' }] },
  hidden: { opacity: 0 },
  name: { flex: 1, minWidth: 200, fontSize: FontSize.base, fontFamily: Fonts.bodyBold },
  small: { fontSize: 13, fontFamily: Fonts.body },
  detail: { paddingTop: 8, paddingRight: 8, paddingBottom: 12, paddingLeft: 30, gap: 12 },
  detailActions: { flexDirection: 'row', alignItems: 'center', flexWrap: 'wrap', gap: 10 },
  reference: { marginRight: 'auto', flexShrink: 1 },
  tableScroll: { flexGrow: 1 },
  table: { flex: 1, minWidth: 720, borderWidth: 1, borderRadius: 16, overflow: 'hidden' },
  tr: { flexDirection: 'row', alignItems: 'center' },
  th: { paddingVertical: 10, paddingHorizontal: 12, fontSize: FontSize.xs, fontFamily: Fonts.bodySemi },
  td: { paddingVertical: 10, paddingHorizontal: 12, fontSize: FontSize.sm, fontFamily: Fonts.body },
  semi: { fontFamily: Fonts.bodySemi },
  bold: { fontFamily: Fonts.bodyBold },
  num: { textAlign: 'right', fontVariant: ['tabular-nums'] },
  loading: { alignSelf: 'flex-start', marginVertical: 8 },
  submissionRow: { flexDirection: 'row', alignItems: 'center', gap: 10, minHeight: 48, paddingVertical: 8, paddingHorizontal: 20, borderTopWidth: 1 },
  indent: { paddingLeft: 46 },
  submissionMain: { flex: 1, gap: 2 },
  submissionTitle: { fontSize: FontSize.sm, fontFamily: Fonts.bodySemi },
});
