import { router } from 'expo-router';
import { useMemo, useState } from 'react';
import { Pressable, ScrollView, StyleSheet, Text, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { Colors, Fonts, FontSize, Radius, Spacing } from '../../constants/theme';
import { useAuth } from '../../lib/auth';
import { useTerms } from '../../i18n/useTerms';
import { currencyKey } from '../../lib/config';
import { useConfig } from '../../lib/ConfigProvider';
import { useTheme } from '../../lib/theme';
import { GlassCard } from '../../ui/GlassCard';
import { NeuButton } from '../../ui/NeuButton';
import { NeuCheckbox } from '../../ui/NeuCheckbox';
import { ProgressBar } from '../../ui/ProgressBar';
import { StatusBadge } from '../../ui/StatusBadge';
import { EmptyState, ErrorState, SkeletonBlock } from '../../ui/states';
import { useDraft } from '../forms/api';
import { useSubmissions } from './api';
import {
  useChurchGrid,
  useDistrictOverview,
  useQuarterForms,
  useSubmitChurchGrid,
  type DistrictOverview,
  type GridChurch,
} from './districtApi';

function pad(n: number) {
  return String(n).padStart(2, '0');
}

function currentMonthParam(): string {
  const now = new Date();
  return `${now.getFullYear()}-${pad(now.getMonth() + 1)}`;
}

type Tab = 'churches' | 'quarterly' | 'history';

/**
 * The pastor's district-first reports home: the month's church grid by default,
 * quarterly forms behind a tap, and past reports under History. Officers and
 * departmentals keep the roster screen — this component is pastors only.
 */
export function PastorReports() {
  const { user } = useAuth();
  const { t } = useTranslation();
  const { theme } = useTheme();
  const posting = user?.postings?.[0];
  const districtId = posting?.district.id;

  const [month, setMonth] = useState(currentMonthParam());
  const [tab, setTab] = useState<Tab>('churches');
  const year = Number(month.slice(0, 4));

  const overview = useDistrictOverview(districtId, month);

  if (!posting) {
    return <EmptyState title={t('reports.pastor.no_district')} hint={t('reports.pastor.no_district_hint')} />;
  }

  const tabs: { key: Tab; label: string }[] = [
    { key: 'churches', label: t('reports.pastor.tab_churches') },
    { key: 'quarterly', label: t('reports.pastor.tab_quarterly') },
    { key: 'history', label: t('reports.pastor.tab_history') },
  ];

  return (
    <View style={styles.page}>
      <Text style={[styles.title, { color: theme.text }]} accessibilityRole="header">
        {overview.data ? `${overview.data.zone.name} · ${overview.data.district.name}` : posting.district.name}
      </Text>
      {overview.data ? (
        <Text style={[styles.subtitle, { color: theme.textSoft }]}>
          {t('reports.pastor.due_line', {
            month: overview.data.month.label,
            due: overview.data.due_on,
            days: overview.data.days_left,
          })}
        </Text>
      ) : null}

      <MonthStrip overview={overview.data} year={year} month={month} onPick={setMonth} />

      <View style={styles.tabRow}>
        {tabs.map((item) => (
          <Pressable
            key={item.key}
            onPress={() => setTab(item.key)}
            accessibilityRole="button"
            style={[
              styles.tab,
              { borderColor: theme.glassBorder, backgroundColor: theme.inputBg },
              tab === item.key && { backgroundColor: theme.accent, borderColor: theme.accent },
            ]}
          >
            <Text style={[styles.tabText, { color: tab === item.key ? Colors.white : theme.text }]}>{item.label}</Text>
          </Pressable>
        ))}
      </View>

      {tab === 'churches' ? <ChurchesTab districtId={districtId} month={month} /> : null}
      {tab === 'quarterly' ? <QuarterlyTab districtId={districtId} year={year} month={Number(month.slice(5))} /> : null}
      {tab === 'history' ? <HistoryTab /> : null}
    </View>
  );
}

/** Horizontal strip of the year's months with per-month status dots. */
function MonthStrip({
  overview,
  year,
  month,
  onPick,
}: {
  overview: DistrictOverview | undefined;
  year: number;
  month: string;
  onPick: (m: string) => void;
}) {
  const { theme } = useTheme();
  const dotColor = (status: string): string => {
    switch (status) {
      case 'submitted':
      case 'on_time':
        return Colors.success;
      case 'late':
        return Colors.warning;
      case 'draft':
      case 'in_progress':
        return theme.accent;
      case 'returned':
        return Colors.danger;
      default:
        return theme.glassBorder;
    }
  };

  return (
    <View style={styles.stripWrap}>
      <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={styles.strip}>
        {Array.from({ length: 12 }, (_, i) => i + 1).map((m) => {
          const param = `${year}-${pad(m)}`;
          const summary = overview?.months?.find((x) => x.month === m);
          const active = param === month;
          return (
            <Pressable
              key={param}
              onPress={() => onPick(param)}
              accessibilityRole="button"
              style={[
                styles.stripItem,
                { borderColor: theme.glassBorder, backgroundColor: theme.inputBg },
                active && { backgroundColor: theme.accent, borderColor: theme.accent },
              ]}
            >
              <Text style={[styles.stripLabel, { color: active ? Colors.white : theme.text }]}>
                {new Date(year, m - 1, 1).toLocaleDateString('en-GB', { month: 'short' })}
              </Text>
              {summary && summary.status !== 'not_started' ? (
                <View style={[styles.dot, { backgroundColor: dotColor(summary.status) }]} />
              ) : null}
            </Pressable>
          );
        })}
      </ScrollView>
    </View>
  );
}

/** Churches tab: the monthly grid with per-church actions and the submit card. */
function ChurchesTab({ districtId, month }: { districtId: number | undefined; month: string }) {
  const { t } = useTranslation();
  const terms = useTerms();
  const { money, currency } = useConfig();
  const { theme } = useTheme();
  const grid = useChurchGrid(districtId, month);
  const submit = useSubmitChurchGrid(districtId, month);
  const [declared, setDeclared] = useState(false);
  const [submitError, setSubmitError] = useState<string | null>(null);

  if (grid.isPending) return <SkeletonBlock lines={5} />;
  if (grid.error) return <ErrorState message={grid.error.message} onRetry={() => void grid.refetch()} />;
  if (!grid.data || grid.data.churches.length === 0) {
    return <EmptyState title={t('reports.pastor.no_churches')} hint={t('reports.pastor.no_churches_hint')} />;
  }

  const { churches, totals, submission, can_fill: canFill } = grid.data;
  const allFilled = totals.church_count > 0 && totals.filled_count === totals.church_count;
  const submitted = submission?.status === 'submitted';
  const editable = canFill && !submitted;

  const openChurch = (church: GridChurch) => {
    router.push(`/(app)/reports/church/${church.church_id}?month=${month}&district=${districtId}` as never);
  };

  const actionLabel = (c: GridChurch) => {
    if (submitted) return t('reports.pastor.view');
    if (c.status === 'filled') return t('reports.pastor.edit');
    if (c.status === 'in_progress') return t('common.continue');
    return t('reports.pastor.fill');
  };

  const doSubmit = () => {
    setSubmitError(null);
    submit.mutate(undefined, {
      onError: (e) => setSubmitError(e instanceof Error ? e.message : String(e)),
    });
  };

  return (
    <View style={styles.tabBody}>
      <GlassCard style={styles.tableCard}>
        <View style={[styles.row, styles.headRow, { borderColor: theme.glassBorder }]}>
          <Text style={[styles.headCell, styles.colName, { color: theme.textSoft }]}>{terms.level('church')}</Text>
          <Text style={[styles.headCell, styles.colNum, { color: theme.textSoft }]}>{t('reports.col_members')}</Text>
          <Text style={[styles.headCell, styles.colNum, { color: theme.textSoft }]}>{t(currencyKey('reports.col_tithe_received', currency.code), { currency: currency.code })}</Text>
          <Text style={[styles.headCell, styles.colNum, { color: theme.textSoft }]}>{t('reports.col_baptisms')}</Text>
          <Text style={[styles.headCell, styles.colStatus, { color: theme.textSoft }]}>{t('reports.filter_status')}</Text>
          <Text style={[styles.headCell, styles.colAction, { color: theme.textSoft }]}> </Text>
        </View>
        {churches.map((c) => (
          <Pressable key={c.church_id} onPress={() => openChurch(c)} accessibilityRole="button" style={[styles.row, { borderColor: theme.glassBorder }]}>
            <View style={styles.colName}>
              <Text style={[styles.cellStrong, { color: theme.text }]} numberOfLines={1}>{c.name}</Text>
              <View style={styles.miniProgress}>
                <ProgressBar pct={c.completeness_pct} height={4} />
              </View>
            </View>
            <Text style={[styles.cell, styles.colNum, { color: theme.text }]}>{c.members ?? '—'}</Text>
            <Text style={[styles.cell, styles.colNum, { color: theme.text }]} numberOfLines={1}>{money(c.tithe_ytd)}</Text>
            <Text style={[styles.cell, styles.colNum, { color: theme.text }]}>{c.baptisms_ytd ?? '—'}</Text>
            <View style={styles.colStatus}>
              <Text style={[styles.cellSmall, { color: rowColor(c.status) }]}>{t(`reports.pastor.row_${c.status}`)}</Text>
            </View>
            <View style={styles.colAction}>
              <View style={[styles.actionBtn, { borderColor: theme.accent }]}>
                <Text style={[styles.actionText, { color: theme.accent }]}>{actionLabel(c)}</Text>
              </View>
            </View>
          </Pressable>
        ))}
        <View style={[styles.row, styles.totalRow, { borderColor: theme.glassBorder, backgroundColor: theme.inputBg }]}>
          <Text style={[styles.cellStrong, styles.colName, { color: theme.text }]}>{t('reports.district_total')}</Text>
          <Text style={[styles.cell, styles.colNum, { color: theme.text }]}>{totals.members}</Text>
          <Text style={[styles.cell, styles.colNum, { color: theme.text }]} numberOfLines={1}>{money(totals.tithe_ytd)}</Text>
          <Text style={[styles.cell, styles.colNum, { color: theme.text }]}>{totals.baptisms_ytd}</Text>
          <Text style={[styles.cellSmall, styles.colStatus, { color: theme.textSoft }]}>{totals.filled_count}/{totals.church_count}</Text>
          <Text style={styles.colAction}> </Text>
        </View>
      </GlassCard>

      {submission ? (
        <GlassCard style={styles.submitCard}>
          <View style={styles.submitHead}>
            <Text style={[styles.submitTitle, { color: theme.text }]}>{t('reports.pastor.submit_title')}</Text>
            {submission.display_status ? <StatusBadge status={submission.display_status as never} /> : null}
          </View>
          {submitted ? (
            <Text style={[styles.small, { color: theme.textSoft }]}>
              {t('reports.pastor.submitted_line', { date: (submission.submitted_at ?? '').slice(0, 10) })}
              {submission.is_late ? ` · ${t('status.late')}` : ''}
            </Text>
          ) : editable ? (
            <>
              <Text style={[styles.small, { color: theme.textSoft, marginBottom: 10 }]}>
                {t('reports.pastor.submit_progress', { filled: totals.filled_count, total: totals.church_count })}
              </Text>
              <NeuCheckbox
                value={declared}
                onChange={setDeclared}
                label={t('reports.pastor.declaration')}
              />
              {submitError ? <Text style={[styles.errorText, { color: Colors.danger }]}>{submitError}</Text> : null}
              <NeuButton
                title={t('reports.pastor.submit_month')}
                onPress={doSubmit}
                disabled={!allFilled || !declared || submit.isPending}
                loading={submit.isPending}
              />
              {!allFilled ? (
                <Text style={[styles.hint, { color: theme.textSoft }]}>{t('reports.pastor.submit_disabled_hint')}</Text>
              ) : null}
            </>
          ) : (
            <Text style={[styles.small, { color: theme.textSoft }]}>{t('reports.pastor.read_only')}</Text>
          )}
        </GlassCard>
      ) : null}
    </View>
  );
}

function rowColor(status: string): string {
  switch (status) {
    case 'filled':
      return Colors.success;
    case 'in_progress':
      return Colors.navy;
    default:
      return Colors.inkSoft;
  }
}

/** Quarterly tab — only rendered when the pastor taps it. */
function QuarterlyTab({ districtId, year, month }: { districtId: number | undefined; year: number; month: number }) {
  const { t } = useTranslation();
  const { theme } = useTheme();
  const draft = useDraft();
  const [quarter, setQuarter] = useState(Math.ceil(month / 3));
  const data = useQuarterForms(districtId, year, quarter);

  return (
    <View style={styles.tabBody}>
      <View style={styles.quarterRow}>
        {[1, 2, 3, 4].map((q) => (
          <Pressable
            key={q}
            onPress={() => setQuarter(q)}
            accessibilityRole="button"
            style={[
              styles.quarterChip,
              { borderColor: theme.glassBorder, backgroundColor: theme.inputBg },
              quarter === q && { backgroundColor: theme.accent, borderColor: theme.accent },
            ]}
          >
            <Text style={[styles.tabText, { color: quarter === q ? Colors.white : theme.text }]}>Q{q}</Text>
          </Pressable>
        ))}
        <Text style={[styles.small, { color: theme.textSoft, marginLeft: 8 }]}>{year}</Text>
      </View>

      {data.isPending ? <SkeletonBlock lines={4} /> : null}
      {data.error ? <ErrorState message={data.error.message} onRetry={() => void data.refetch()} /> : null}
      {data.data ? (
        <>
          {data.data.missing_months.length > 0 ? (
            <GlassCard style={styles.warnCard}>
              <Text style={[styles.warnTitle, { color: Colors.warning }]}>{t('reports.pastor.missing_months_title')}</Text>
              <Text style={[styles.small, { color: theme.textSoft }]}>
                {t('reports.pastor.missing_months_body', {
                  months: data.data.missing_months.map((m) => m.label).join(', '),
                })}
              </Text>
            </GlassCard>
          ) : null}
          <Text style={[styles.small, styles.quarterSummary, { color: theme.textSoft }]}>
            {t('reports.pastor.quarter_progress', { label: data.data.label, submitted: data.data.submitted, total: data.data.total })}
          </Text>
          {data.data.forms.map((f) => (
            <GlassCard key={f.form.key} style={styles.quarterFormCard}>
              <View style={styles.quarterFormHead}>
                <Text style={[styles.cellStrong, styles.quarterFormName, { color: theme.text }]}>{f.form.title}</Text>
                <StatusBadge status={f.display_status as never} />
              </View>
              <View style={styles.miniProgressWide}>
                <ProgressBar pct={f.completeness_pct} height={5} />
              </View>
              <View style={styles.quarterFormFoot}>
                <Text style={[styles.small, { color: theme.textSoft }]}>{t('reports.pastor.due_on', { date: f.due_on })}</Text>
                {f.blocked ? (
                  <Text style={[styles.small, { color: Colors.warning }]}>{t('reports.pastor.blocked')}</Text>
                  ) : (
                  <Pressable
                    accessibilityRole="button"
                    onPress={() => {
                      if (f.submission_id) {
                        router.push(`/(app)/forms/${f.submission_id}` as never);
                      } else {
                        draft.mutate(
                          { formKey: f.form.key, periodId: data.data!.period_id },
                          { onSuccess: (d) => router.push(`/(app)/forms/${d.submission.id}` as never) },
                        );
                      }
                    }}
                  >
                    <Text style={[styles.actionText, { color: theme.accent }]}>
                      {f.submission_id ? t('common.continue') : t('reports.pastor.fill')}
                    </Text>
                  </Pressable>
                )}
              </View>
            </GlassCard>
          ))}
          {data.data.forms.length === 0 ? <EmptyState title={t('reports.pastor.no_quarter_forms')} /> : null}
        </>
      ) : null}
    </View>
  );
}

/** History tab: past submissions with year → quarter/month filtering. */
function HistoryTab() {
  const { t } = useTranslation();
  const { theme } = useTheme();
  const nowYear = new Date().getFullYear();
  const [year, setYear] = useState<number>(nowYear);
  const [quarter, setQuarter] = useState<number | null>(null);
  const [month, setMonth] = useState<number | null>(null);

  const filters = useMemo(() => ({ year }), [year]);
  const list = useSubmissions(filters, 1, true);
  const items = useMemo(() => {
    let rows = list.data?.data ?? [];
    if (quarter != null) {
      rows = rows.filter((s) => {
        if (s.period?.label?.startsWith(`Q${quarter}`)) return true;
        // monthly reports belong to the quarter their month falls in
        const m = monthOfSubmission(s.period?.label ?? '');
        return m != null && Math.ceil(m / 3) === quarter;
      });
    }
    if (month != null) {
      rows = rows.filter((s) => monthOfSubmission(s.period?.label ?? '') === month);
    }
    return rows;
  }, [list.data, quarter, month]);

  const years = [nowYear, nowYear - 1, nowYear - 2];

  return (
    <View style={styles.tabBody}>
      <View style={styles.historyFilters}>
        <View style={styles.quarterRow}>
          {years.map((y) => (
            <Pressable
              key={y}
              onPress={() => setYear(y)}
              accessibilityRole="button"
              style={[
                styles.quarterChip,
                { borderColor: theme.glassBorder, backgroundColor: theme.inputBg },
                year === y && { backgroundColor: theme.accent, borderColor: theme.accent },
              ]}
            >
              <Text style={[styles.tabText, { color: year === y ? Colors.white : theme.text }]}>{y}</Text>
            </Pressable>
          ))}
        </View>
        <View style={styles.quarterRow}>
          {[null, 1, 2, 3, 4].map((q) => (
            <Pressable
              key={q ?? 'all'}
              onPress={() => { setQuarter(q); setMonth(null); }}
              accessibilityRole="button"
              style={[
                styles.quarterChip,
                { borderColor: theme.glassBorder, backgroundColor: theme.inputBg },
                quarter === q && { backgroundColor: theme.accent, borderColor: theme.accent },
              ]}
            >
              <Text style={[styles.tabText, { color: quarter === q ? Colors.white : theme.text }]}>
                {q == null ? t('common.all') : `Q${q}`}
              </Text>
            </Pressable>
          ))}
        </View>
        {quarter != null ? (
          <View style={styles.quarterRow}>
            <Pressable
              onPress={() => setMonth(null)}
              accessibilityRole="button"
              style={[
                styles.quarterChip,
                { borderColor: theme.glassBorder, backgroundColor: theme.inputBg },
                month == null && { backgroundColor: theme.accent, borderColor: theme.accent },
              ]}
            >
              <Text style={[styles.tabText, { color: month == null ? Colors.white : theme.text }]}>{t('common.all')}</Text>
            </Pressable>
            {[(quarter - 1) * 3 + 1, (quarter - 1) * 3 + 2, (quarter - 1) * 3 + 3].map((m) => (
              <Pressable
                key={m}
                onPress={() => setMonth(m)}
                accessibilityRole="button"
                style={[
                  styles.quarterChip,
                  { borderColor: theme.glassBorder, backgroundColor: theme.inputBg },
                  month === m && { backgroundColor: theme.accent, borderColor: theme.accent },
                ]}
              >
                <Text style={[styles.tabText, { color: month === m ? Colors.white : theme.text }]}>
                  {new Date(2000, m - 1, 1).toLocaleDateString('en-GB', { month: 'short' })}
                </Text>
              </Pressable>
            ))}
          </View>
        ) : null}
      </View>

      {list.isPending ? <SkeletonBlock lines={4} /> : null}
      {list.error ? <ErrorState message={list.error.message} onRetry={() => void list.refetch()} /> : null}
      {!list.isPending && !list.error && items.length === 0 ? (
        <EmptyState title={t('reports.pastor.history_empty')} hint={t('reports.pastor.history_empty_hint')} />
      ) : null}
      {items.map((s) => (
        <Pressable key={s.id} onPress={() => router.push(`/(app)/reports/${s.id}` as never)} accessibilityRole="button">
          <GlassCard style={styles.historyCard}>
            <View style={styles.quarterFormHead}>
              <Text style={[styles.cellStrong, styles.quarterFormName, { color: theme.text }]}>{s.form.title}</Text>
              <StatusBadge status={s.display_status} />
            </View>
            <Text style={[styles.small, { color: theme.textSoft }]}>
              {s.period?.label}
              {s.reference_no ? ` · ${s.reference_no}` : ''}
            </Text>
          </GlassCard>
        </Pressable>
      ))}
    </View>
  );
}

function monthOfSubmission(label: string): number | null {
  const idx = ['january', 'february', 'march', 'april', 'may', 'june', 'july', 'august', 'september', 'october', 'november', 'december']
    .findIndex((name) => label.toLowerCase().startsWith(name));
  return idx === -1 ? null : idx + 1;
}

const styles = StyleSheet.create({
  page: { width: '100%', maxWidth: 1100, alignSelf: 'center' },
  title: { fontSize: FontSize.xxl, fontFamily: Fonts.headingExtra },
  subtitle: { fontSize: 13, fontFamily: Fonts.body, marginTop: 6, marginBottom: 8 },
  stripWrap: { marginVertical: Spacing(2) },
  strip: { gap: 8, paddingVertical: 4 },
  stripItem: { minHeight: 44, justifyContent: 'center',
    borderWidth: 1, borderRadius: Radius.control, paddingHorizontal: 14, paddingVertical: 8,
    alignItems: 'center', flexDirection: 'row', gap: 6,
  },
  stripLabel: { fontSize: 13, fontFamily: Fonts.bodyBold },
  dot: { width: 8, height: 8, borderRadius: 4 },
  tabRow: { flexDirection: 'row', gap: 10, marginVertical: Spacing(2) },
  tab: { minHeight: 44, justifyContent: 'center', borderWidth: 1, borderRadius: Radius.pill, paddingHorizontal: 18, paddingVertical: 8 },
  tabText: { fontSize: 13, fontFamily: Fonts.bodyBold },
  tabBody: { marginTop: Spacing(2), gap: 14 },
  tableCard: { padding: 0, overflow: 'hidden' },
  row: { flexDirection: 'row', alignItems: 'center', paddingVertical: 12, paddingHorizontal: 14, borderBottomWidth: StyleSheet.hairlineWidth, gap: 8 },
  headRow: { paddingVertical: 10 },
  headCell: { fontSize: 11, fontFamily: Fonts.bodyBold, textTransform: 'uppercase', letterSpacing: 0.4 },
  cell: { fontSize: 13, fontFamily: Fonts.body },
  cellStrong: { fontSize: 13, fontFamily: Fonts.bodyBold },
  cellSmall: { fontSize: 12, fontFamily: Fonts.bodyBold },
  colName: { flex: 2.2 },
  colNum: { flex: 1.2, textAlign: 'right' },
  colStatus: { flex: 1, alignItems: 'flex-end' },
  colAction: { width: 84, alignItems: 'flex-end' },
  miniProgress: { marginTop: 5, maxWidth: 130 },
  miniProgressWide: { marginVertical: 8 },
  totalRow: { borderBottomWidth: 0, borderTopWidth: 1 },
  actionBtn: { borderWidth: 1, borderRadius: Radius.pill, paddingHorizontal: 12, paddingVertical: 5 },
  actionText: { fontSize: 12, fontFamily: Fonts.bodyBold },
  submitCard: { padding: 18, gap: 8 },
  submitHead: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' },
  submitTitle: { fontSize: FontSize.lg, fontFamily: Fonts.heading },
  small: { fontSize: 13, fontFamily: Fonts.body },
  hint: { fontSize: 12, fontFamily: Fonts.body, marginTop: 6 },
  errorText: { fontSize: 13, fontFamily: Fonts.body, marginVertical: 4 },
  quarterRow: { flexDirection: 'row', alignItems: 'center', gap: 8, flexWrap: 'wrap' },
  quarterChip: { borderWidth: 1, borderRadius: Radius.pill, paddingHorizontal: 16, paddingVertical: 7 },
  warnCard: { padding: 14, gap: 4 },
  warnTitle: { fontSize: 14, fontFamily: Fonts.bodyBold },
  quarterSummary: { marginTop: 2 },
  quarterFormCard: { padding: 16, gap: 4 },
  quarterFormHead: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', gap: 10 },
  quarterFormName: { flex: 1 },
  quarterFormFoot: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', marginTop: 6 },
  historyFilters: { gap: 10 },
  historyCard: { padding: 14, gap: 4 },
});
