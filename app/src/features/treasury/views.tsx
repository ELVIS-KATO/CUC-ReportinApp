import { useMemo, useState } from 'react';
import { StyleSheet, Text, TextInput, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { FontSize, Fonts, Radius } from '../../constants/theme';
import { shortDate } from '../../lib/calendar';
import { useTheme } from '../../lib/theme';
import { ChartCard } from '../../ui/ChartCard';
import { DataTable, type DataColumn } from '../../ui/DataTable';
import { GlassCard } from '../../ui/GlassCard';
import { Icon } from '../../ui/Icon';
import { KpiCard } from '../../ui/KpiCard';
import { NeuButton } from '../../ui/NeuButton';
import { ProgressBar } from '../../ui/ProgressBar';
import { StatusPill } from '../../ui/StatusBadge';
import { exceptionsOf, findGivers, fundTotals, normaliseName, percentOf, trustRemittance, type CashRow, type Giver, type WeekStatus } from './logic';
import { ReadOnlyWeek } from './PaperWeek';
import { PaperBlock, statusLabelKey, statusTone2, useMoney, type BlockLine } from './parts';
import {
  SAMPLE_CHURCH,
  SAMPLE_CHURCH_WEEKS,
  SAMPLE_FUND_TOTALS,
  SAMPLE_FUNDS,
  SAMPLE_HISTORY,
  SAMPLE_ROWS,
  scaleRows,
  SAMPLE_SABBATH,
} from './sample';
import type { SampleWeek } from './state';

export type ViewKey = 'home' | 'sabbath' | 'declaration' | 'givers' | 'history' | 'executive';

// ------------------------------------------------------------------ Home

/** Home: this week's status, totals by fund, reminders and sign-off state. */
export function HomeView({ week, go }: { week: SampleWeek; go: (v: ViewKey) => void }) {
  const { t, i18n } = useTranslation();
  const { theme } = useTheme();
  const { money, currency } = useMoney();
  const d = week.derived;

  const reminders: string[] = [];
  if (week.rows.length === 0) reminders.push('treasury.home.reminder_entries');
  if (week.declaration.difference !== 0) reminders.push('treasury.home.reminder_declaration');
  if (!week.slipUri) reminders.push('treasury.home.reminder_slip');
  if (!week.signOff.treasurer) reminders.push('treasury.home.reminder_treasurer');
  else if (!week.signOff.pastor) reminders.push('treasury.home.reminder_pastor');

  const fundLines: BlockLine[] = [
    ...d.trust.lines.map((l) => ({
      key: l.key,
      label: l.key === 'combined' ? t('treasury.book.combined_remitted') : l.label,
      value: money(l.amount),
    })),
    { key: 'trust', label: t('treasury.home.trust_funds'), value: money(d.trust.total), strong: true },
    { key: 'local', label: t('treasury.home.local_funds'), value: money(d.localFunds), strong: true },
  ];

  return (
    <View style={styles.wrap}>
      <GlassCard style={styles.statusCard}>
        <View style={{ flex: 1, minWidth: 200 }}>
          <Text style={[styles.small, { color: theme.textSoft }]}>{t('treasury.home.week_status')}</Text>
          <Text accessibilityRole="header" style={[styles.heading, { color: theme.text }]}>{t('treasury.sabbath_of', { date: shortDate(SAMPLE_SABBATH, i18n.language) })}</Text>
        </View>
        <StatusPill tone={statusTone2(week.status)} label={t(statusLabelKey(week.status))} />
      </GlassCard>

      <View style={styles.kpis}>
        <View style={styles.kpi}><KpiCard label={t('treasury.home.total_received')} value={d.grand} unit={currency.code} tone="blue" /></View>
        <View style={styles.kpi}><KpiCard label={t('treasury.home.trust_funds')} value={d.trust.total} unit={currency.code} tone="green" /></View>
        <View style={styles.kpi}><KpiCard label={t('treasury.home.local_funds')} value={d.localFunds} unit={currency.code} tone="violet" /></View>
        <View style={styles.kpi}>
          <KpiCard label={t('treasury.home.participants')} value={week.rows.filter((r) => week.givers.some((g) => g.name === r.name)).length} tone="neutral" />
        </View>
      </View>

      <View style={styles.cols}>
        <PaperBlock title={t('treasury.home.totals_by_fund')} lines={fundLines} />
        <GlassCard style={styles.reminders}>
          <Text accessibilityRole="header" style={[styles.heading, { color: theme.text }]}>{t('treasury.home.reminders')}</Text>
          {reminders.length === 0 ? <Text style={[styles.small, { color: theme.textSoft }]}>{t('treasury.home.reminders_none')}</Text> : null}
          {reminders.map((key) => (
            <View key={key} style={[styles.reminder, { borderTopColor: theme.border }]}>
              <Icon name="bell" size={18} color={theme.textSoft} />
              <Text style={[styles.body, { color: theme.text, flex: 1 }]}>{t(key)}</Text>
            </View>
          ))}
          <View style={styles.actions}>
            <NeuButton title={t('treasury.home.open_sabbath')} variant="secondary" size="sm" onPress={() => go('sabbath')} />
            <NeuButton title={t('treasury.home.open_declaration')} variant="secondary" size="sm" onPress={() => go('declaration')} />
          </View>
        </GlassCard>
      </View>
    </View>
  );
}

// ------------------------------------------------------------------ Givers

/** Givers: the church's list. Sensitive (D2): sample names only, with the "every view is recorded" notice. */
export function GiversView({ week }: { week: SampleWeek }) {
  const { t } = useTranslation();
  const { theme } = useTheme();
  const [query, setQuery] = useState('');
  const list = useMemo<Giver[]>(() => (normaliseName(query) === '' ? week.givers : findGivers(query, week.givers, 100)), [query, week.givers]);
  const columns: DataColumn<Giver>[] = [
    { key: 'name', label: t('common.name'), value: (g) => g.name, flex: 1.6 },
    { key: 'gender', label: t('treasury.givers.gender'), value: (g) => g.gender },
    { key: 'age', label: t('treasury.givers.age'), value: (g) => g.ageGroup },
    { key: 'phone', label: t('common.phone'), value: (g) => g.phone ?? '—' },
  ];
  return (
    <View style={styles.wrap}>
      <View style={[styles.note, { backgroundColor: theme.infoBg, borderColor: theme.border }]}>
        <Icon name="alert" size={18} color={theme.text} />
        <Text style={[styles.body, { color: theme.text, flex: 1 }]}>{t('treasury.givers.private_note')}</Text>
      </View>
      <Text style={[styles.small, { color: theme.textSoft }]}>{t('treasury.givers.text')}</Text>
      <View style={[styles.search, { backgroundColor: theme.field, borderBottomColor: theme.border }]}>
        <TextInput
          value={query}
          onChangeText={setQuery}
          accessibilityLabel={t('treasury.givers.search_label')}
          placeholder={t('treasury.givers.search_placeholder')}
          placeholderTextColor={theme.textSoft}
          autoCapitalize="none"
          autoCorrect={false}
          style={[styles.searchInput, { color: theme.text }]}
        />
      </View>
      <Text style={[styles.small, { color: theme.textSoft }]}>{t('treasury.givers.count', { count: list.length })}</Text>
      <DataTable
        columns={columns}
        rows={list}
        rowKey={(g) => g.id}
        defaultSortKey="name"
        emptyTitle={t(query ? 'treasury.givers.empty_search' : 'treasury.givers.empty')}
      />
    </View>
  );
}

// ------------------------------------------------------------------ History

/** History: past weeks; each row opens that week's cash book in paper view, read-only. */
export function HistoryView({ week }: { week: SampleWeek }) {
  const { t, i18n } = useTranslation();
  const { theme } = useTheme();
  const { cell, currency } = useMoney();
  const [open, setOpen] = useState<string | null>(null);
  type Row = { sabbath: string; trust: number; local: number; status: WeekStatus; current?: boolean; rows: CashRow[]; totals: Record<string, number>; grand: number };
  const rows: Row[] = useMemo(() => {
    const figures = (cashRows: CashRow[]) => {
      const totals = fundTotals(cashRows, SAMPLE_FUNDS);
      const grand = Object.values(totals).reduce((a, b) => a + b, 0);
      const trust = trustRemittance(totals, SAMPLE_FUNDS, '').total;
      return { totals, grand, trust, local: grand - trust };
    };
    return [
      { sabbath: SAMPLE_SABBATH, status: week.status, current: true, rows: week.rows, ...figures(week.rows) },
      ...SAMPLE_HISTORY.map((h) => {
        const cashRows = scaleRows(SAMPLE_ROWS, h.factor);
        return { sabbath: h.sabbath, status: h.status, rows: cashRows, ...figures(cashRows) };
      }),
    ];
  }, [week.rows, week.status]);
  const unit = currency.code ? ` (${currency.code})` : '';
  const columns: DataColumn<Row>[] = [
    { key: 'sabbath', label: t('treasury.history.sabbath'), value: (r) => shortDate(r.sabbath, i18n.language), sortValue: (r) => r.sabbath, flex: 1.2 },
    { key: 'trust', label: `${t('treasury.history.trust')}${unit}`, value: (r) => cell(r.trust), sortValue: (r) => r.trust, numeric: true },
    { key: 'local', label: `${t('treasury.history.local')}${unit}`, value: (r) => cell(r.local), sortValue: (r) => r.local, numeric: true },
    { key: 'total', label: `${t('treasury.history.total')}${unit}`, value: (r) => cell(r.trust + r.local), sortValue: (r) => r.trust + r.local, numeric: true },
    {
      key: 'status',
      label: t('treasury.history.status'),
      value: (r) => t(statusLabelKey(r.status)),
      render: (r) => <StatusPill tone={statusTone2(r.status)} label={t(statusLabelKey(r.status))} />,
    },
  ];
  const shown = rows.find((r) => r.sabbath === open);
  if (shown) {
    return (
      <View style={styles.wrap}>
        <View style={styles.backRow}>
          <NeuButton title={t('treasury.history.back')} variant="ghost" size="sm" onPress={() => setOpen(null)} />
        </View>
        <Text accessibilityRole="header" style={[styles.heading, { color: theme.text }]}>{t('treasury.sabbath_of', { date: shortDate(shown.sabbath, i18n.language) })}</Text>
        <Text style={[styles.small, { color: theme.textSoft }]}>{t('treasury.history.read_only')}</Text>
        <ReadOnlyWeek
          rows={shown.rows}
          grand={shown.grand}
          totals={shown.totals}
          cell={cell}
          church={SAMPLE_CHURCH}
          month={new Intl.DateTimeFormat(i18n.language === 'lg' ? 'en' : i18n.language, { month: 'long', year: 'numeric', timeZone: 'UTC' }).format(new Date(`${shown.sabbath}T00:00:00Z`))}
          date={shortDate(shown.sabbath, i18n.language)}
        />
      </View>
    );
  }
  return (
    <View style={styles.wrap}>
      <Text style={[styles.small, { color: theme.textSoft }]}>{t('treasury.history.text')}</Text>
      <DataTable
        columns={columns}
        rows={rows}
        rowKey={(r) => r.sabbath}
        defaultSortKey="sabbath"
        defaultSortDesc
        onRowPress={(r) => setOpen(r.sabbath)}
      />
    </View>
  );
}

// ------------------------------------------------------------------ Executive Treasurer

/** Executive Treasurer's read-only view: totals by fund and by church, trust versus local, exceptions. */
export function ExecutiveView() {
  const { t } = useTranslation();
  const { theme } = useTheme();
  const { money, cell, currency } = useMoney();
  const unit = currency.code ? ` (${currency.code})` : '';
  const trust = SAMPLE_CHURCH_WEEKS.reduce((s, c) => s + c.trust, 0);
  const local = SAMPLE_CHURCH_WEEKS.reduce((s, c) => s + c.local, 0);
  const exceptions = exceptionsOf(SAMPLE_CHURCH_WEEKS);

  const fundLabel = (key: string) => (key === 'combined' ? t('treasury.book.combined_remitted') : SAMPLE_FUNDS.find((f) => f.key === key)?.label ?? key);
  type FundRow = (typeof SAMPLE_FUND_TOTALS)[number];
  const fundCols: DataColumn<FundRow>[] = [
    { key: 'fund', label: t('treasury.executive.by_fund'), value: (f) => fundLabel(f.key), flex: 1.6 },
    { key: 'kind', label: t('treasury.executive.trust_vs_local'), value: (f) => t(f.kind === 'trust' ? 'treasury.home.trust_funds' : 'treasury.home.local_funds') },
    { key: 'amount', label: `${t('treasury.executive.total')}${unit}`, value: (f) => cell(f.amount), sortValue: (f) => f.amount, numeric: true },
  ];
  type Church = (typeof SAMPLE_CHURCH_WEEKS)[number];
  const churchCols: DataColumn<Church>[] = [
    { key: 'church', label: t('treasury.executive.church'), value: (c) => c.church, flex: 1.4 },
    { key: 'trust', label: `${t('treasury.executive.trust')}${unit}`, value: (c) => cell(c.trust), sortValue: (c) => c.trust, numeric: true },
    { key: 'local', label: `${t('treasury.executive.local')}${unit}`, value: (c) => cell(c.local), sortValue: (c) => c.local, numeric: true },
    { key: 'total', label: `${t('treasury.executive.total')}${unit}`, value: (c) => cell(c.trust + c.local), sortValue: (c) => c.trust + c.local, numeric: true },
    { key: 'declared', label: `${t('treasury.executive.declared')}${unit}`, value: (c) => (c.declared === null ? '—' : cell(c.declared)), sortValue: (c) => c.declared ?? 0, numeric: true },
    { key: 'banked', label: `${t('treasury.executive.banked')}${unit}`, value: (c) => (c.banked === null ? '—' : cell(c.banked)), sortValue: (c) => c.banked ?? 0, numeric: true },
    {
      key: 'share',
      label: t('treasury.executive.trust_vs_local'),
      value: (c) => `${percentOf(c.trust, c.trust + c.local)}%`,
      render: (c) => (
        <View style={{ minWidth: 100, gap: 4 }}>
          <Text style={[styles.small, { color: theme.text }]}>{t('treasury.executive.share_trust', { pct: percentOf(c.trust, c.trust + c.local) })}</Text>
          <ProgressBar pct={percentOf(c.trust, c.trust + c.local)} />
        </View>
      ),
    },
  ];

  const exceptionText = (e: (typeof exceptions)[number]): string => {
    switch (e.kind) {
      case 'missing_receipt': return t('treasury.executive.ex_missing_receipt', { count: e.amount ?? 0 });
      case 'mismatch': return t('treasury.executive.ex_mismatch', { amount: money(Math.abs(e.amount ?? 0)) });
      case 'late_banking': return t('treasury.executive.ex_late_banking');
      case 'unusual_amount': return t('treasury.executive.ex_unusual_amount', { amount: money(e.amount ?? 0) });
      case 'not_banked': return t('treasury.executive.ex_not_banked');
    }
  };

  return (
    <View style={styles.wrap}>
      <Text style={[styles.small, { color: theme.textSoft }]}>{t('treasury.executive.text')}</Text>
      <View style={styles.kpis}>
        <View style={styles.kpi}><KpiCard label={t('treasury.executive.total')} value={trust + local} unit={currency.code} tone="blue" /></View>
        <View style={styles.kpi}><KpiCard label={t('treasury.executive.trust')} value={trust} unit={currency.code} tone="green" /></View>
        <View style={styles.kpi}><KpiCard label={t('treasury.executive.local')} value={local} unit={currency.code} tone="violet" /></View>
        <View style={styles.kpi}>
          <KpiCard label={t('treasury.executive.exceptions')} value={exceptions.length} tone={exceptions.length > 0 ? 'amber' : 'green'} />
        </View>
      </View>

      <View style={styles.cols}>
        <View style={{ flexGrow: 1, flexBasis: 320, maxWidth: 440, flexDirection: 'row' }}>
          <ChartCard
            title={t('treasury.executive.trust_vs_local')}
            kind="donut"
            data={[{ label: t('treasury.executive.trust'), value: trust }, { label: t('treasury.executive.local'), value: local }]}
            centerLabel={`${percentOf(trust, trust + local)}%`}
            centerSub={t('treasury.executive.trust')}
          />
        </View>
        <GlassCard style={[styles.reminders, { flexBasis: 320 }]}>
          <Text accessibilityRole="header" style={[styles.heading, { color: theme.text }]}>{t('treasury.executive.exceptions')}</Text>
          <Text style={[styles.small, { color: theme.textSoft }]}>
            {exceptions.length === 0 ? t('treasury.executive.exceptions_none') : t('treasury.executive.exceptions_count', { count: exceptions.length })}
          </Text>
          {exceptions.map((e, i) => (
            <View key={`${e.church}-${e.kind}-${i}`} style={[styles.reminder, { borderTopColor: theme.border }]}>
              <Icon name="alert" size={18} color={theme.danger} />
              <View style={{ flex: 1 }}>
                <Text style={[styles.bodyStrong, { color: theme.text }]}>{e.church}</Text>
                <Text style={[styles.small, { color: theme.textSoft }]}>{exceptionText(e)}</Text>
              </View>
            </View>
          ))}
        </GlassCard>
      </View>

      <Text accessibilityRole="header" style={[styles.heading, { color: theme.text }]}>{t('treasury.executive.by_church')}</Text>
      <DataTable columns={churchCols} rows={SAMPLE_CHURCH_WEEKS} rowKey={(c) => c.church} defaultSortKey="church" />
      <Text accessibilityRole="header" style={[styles.heading, { color: theme.text }]}>{t('treasury.executive.by_fund')}</Text>
      <DataTable columns={fundCols} rows={SAMPLE_FUND_TOTALS} rowKey={(f) => f.key} />
      <Text style={[styles.small, { color: theme.textSoft }]}>{t('treasury.executive.read_only')} {t('treasury.executive.export_note')}</Text>
    </View>
  );
}

const styles = StyleSheet.create({
  backRow: { alignItems: 'flex-start' },
  wrap: { gap: 16 },
  statusCard: { padding: 16, flexDirection: 'row', flexWrap: 'wrap', alignItems: 'center', justifyContent: 'space-between', gap: 12 },
  kpis: { flexDirection: 'row', flexWrap: 'wrap', gap: 12 },
  kpi: { flexGrow: 1, flexBasis: 220, flexDirection: 'row' },
  cols: { flexDirection: 'row', flexWrap: 'wrap', gap: 16, alignItems: 'flex-start' },
  reminders: { flexGrow: 1, flexBasis: 280, padding: 16, gap: 6 },
  reminder: { flexDirection: 'row', alignItems: 'center', gap: 10, borderTopWidth: 1, paddingVertical: 10, minHeight: 44 },
  actions: { flexDirection: 'row', flexWrap: 'wrap', gap: 8, marginTop: 6 },
  heading: { fontFamily: Fonts.heading, fontSize: FontSize.lg },
  body: { fontFamily: Fonts.body, fontSize: FontSize.sm, lineHeight: 20 },
  bodyStrong: { fontFamily: Fonts.bodySemi, fontSize: FontSize.sm },
  small: { fontFamily: Fonts.body, fontSize: FontSize.sm, lineHeight: 20 },
  note: { flexDirection: 'row', alignItems: 'center', gap: 10, borderWidth: 1, borderRadius: Radius.control, padding: 12 },
  search: { minHeight: 48, borderBottomWidth: 1, borderTopLeftRadius: Radius.control, borderTopRightRadius: Radius.control, paddingHorizontal: 12, justifyContent: 'center', maxWidth: 480 },
  searchInput: { fontFamily: Fonts.body, fontSize: FontSize.base, minHeight: 44 },
});
