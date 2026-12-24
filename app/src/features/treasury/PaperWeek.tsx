import type { ReactNode } from 'react';
import { StyleSheet, Text, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { FontSize, Fonts } from '../../constants/theme';
import { useConfig } from '../../lib/ConfigProvider';
import { useTheme } from '../../lib/theme';
import { GlassCard } from '../../ui/GlassCard';
import { combinedSplit, rowTotal, type CashRow } from './logic';
import { PaperGrid, type GridColumn, type GridRow } from './parts';
import { SAMPLE_FUNDS } from './sample';

/** Column 19 of the paper cash book, "Combined Offering (LCB) 50%": half of the row's combined offering. Calculated only in this sample (P50 is open). */
export function lcbOf(row: Pick<CashRow, 'amounts'>): number {
  const combined = SAMPLE_FUNDS.filter((f) => f.combined).reduce((s, f) => s + (row.amounts[f.key] ?? 0), 0);
  return combinedSplit(combined).remitted;
}

/** The paper cash book's columns in paper order (1 to 19). */
export function usePaperColumns(): GridColumn[] {
  const { t } = useTranslation();
  return [
    { key: 'name', label: t('treasury.book.name'), width: 190 },
    { key: 'gender', label: t('treasury.book.gender'), width: 80, align: 'center' },
    { key: 'receipt', label: t('treasury.book.receipt_no'), width: 110 },
    { key: 'total', label: t('treasury.book.receipt_total'), width: 120, align: 'right' },
    ...SAMPLE_FUNDS.map<GridColumn>((f) => ({
      key: f.key,
      label: f.label,
      width: 124,
      align: 'right',
      group: f.combined ? t('treasury.book.combined_group') : undefined,
    })),
    { key: 'lcb', label: t('treasury.book.lcb'), width: 150, align: 'right' },
  ];
}

/** Grid rows (and the TOTAL row) of the cash book. `nameCell` lets the editable view add its remove button. */
export function paperGridRows(
  rows: readonly CashRow[],
  grand: number,
  totals: Record<string, number>,
  cell: (v: number) => string,
  totalLabel: string,
  nameCell?: (r: CashRow) => ReactNode,
): GridRow[] {
  return [
    ...rows.map((r) => ({
      key: r.id,
      cells: {
        name: nameCell ? nameCell(r) : r.name,
        gender: r.gender,
        receipt: r.receipt === '' ? '—' : r.receipt,
        total: cell(rowTotal(r, SAMPLE_FUNDS)),
        ...Object.fromEntries(SAMPLE_FUNDS.map((f) => [f.key, r.amounts[f.key] ? cell(r.amounts[f.key]) : ''])),
        lcb: lcbOf(r) > 0 ? cell(lcbOf(r)) : '',
      },
    })),
    {
      key: 'total',
      total: true,
      cells: {
        name: totalLabel,
        gender: '',
        receipt: '',
        total: cell(grand),
        ...Object.fromEntries(SAMPLE_FUNDS.map((f) => [f.key, cell(totals[f.key] ?? 0)])),
        lcb: cell(rows.reduce((s, r) => s + lcbOf(r), 0)),
      },
    },
  ];
}

/** The paper's header line: SDA Church, Month, Date, B No. (what "B No." means is open, P48). */
export function PaperHeader({ church, month, date }: { church: string; month: string; date: string }) {
  const { t } = useTranslation();
  const { theme } = useTheme();
  const { currency } = useConfig();
  const items: [string, string][] = [
    [t('treasury.book.sda_church'), church],
    [t('treasury.book.month'), month],
    [t('treasury.book.date'), date],
    [t('treasury.book.b_no'), '—'],
  ];
  return (
    <GlassCard style={styles.header}>
      <View style={styles.headerRow}>
        {items.map(([label, value]) => (
          <View key={label} style={styles.headerItem}>
            <Text style={[styles.headerLabel, { color: theme.textSoft }]}>{label}</Text>
            <Text style={[styles.headerValue, { color: theme.text, borderBottomColor: theme.borderStrong }]}>{value}</Text>
          </View>
        ))}
      </View>
      <Text style={[styles.unit, { color: theme.textSoft }]}>
        {currency.code ? t('treasury.book.amounts_unit', { currency: currency.code }) : t('treasury.book.amounts_unit_plain')}
      </Text>
    </GlassCard>
  );
}

/** The signature rows under Funds Remitted and the "For Official Use Only" strip (blank lines, as on paper). */
export function SignatureBlock() {
  const { t } = useTranslation();
  const { theme } = useTheme();
  const names = ['sign_treasurer', 'sign_pastor', 'sign_district_treasurer', 'sign_auditor'] as const;
  return (
    <GlassCard style={styles.sign}>
      {names.map((k) => (
        <View key={k} style={[styles.signRow, { borderTopColor: theme.border }]}>
          <Text style={[styles.signLabel, { color: theme.text }]}>{t(`treasury.book.${k}`)}</Text>
          <View style={[styles.signLine, { borderBottomColor: theme.borderStrong }]} />
        </View>
      ))}
      <Text accessibilityRole="header" style={[styles.official, { color: theme.text }]}>{t('treasury.book.official_use')}</Text>
      <View style={styles.signRow}>
        <Text style={[styles.signLabel, { color: theme.textSoft }]}>{t('treasury.book.received_by')}</Text>
        <View style={[styles.signLine, { borderBottomColor: theme.borderStrong }]} />
        <Text style={[styles.signLabel, { color: theme.textSoft }]}>{t('treasury.book.date')}</Text>
        <View style={[styles.signLine, { borderBottomColor: theme.borderStrong }]} />
      </View>
      <View style={styles.signRow}>
        <Text style={[styles.signLabel, { color: theme.textSoft }]}>{t('treasury.book.receipt_no_line')}</Text>
        <View style={[styles.signLine, { borderBottomColor: theme.borderStrong }]} />
      </View>
    </GlassCard>
  );
}

/** Read-only cash book of one week (History): header, the grid, no edit controls. */
export function ReadOnlyWeek({ rows, grand, totals, cell, church, month, date }: {
  rows: readonly CashRow[];
  grand: number;
  totals: Record<string, number>;
  cell: (v: number) => string;
  church: string;
  month: string;
  date: string;
}) {
  const { t } = useTranslation();
  const columns = usePaperColumns();
  return (
    <View style={styles.readOnly}>
      <PaperHeader church={church} month={month} date={date} />
      <PaperGrid columns={columns} rows={paperGridRows(rows, grand, totals, cell, t('treasury.book.total'))} label={t('treasury.book.title')} />
    </View>
  );
}

const styles = StyleSheet.create({
  header: { padding: 16, gap: 8 },
  headerRow: { flexDirection: 'row', flexWrap: 'wrap', gap: 16 },
  headerItem: { flexGrow: 1, flexBasis: 140, gap: 2 },
  headerLabel: { fontFamily: Fonts.bodySemi, fontSize: FontSize.xs },
  headerValue: { fontFamily: Fonts.body, fontSize: FontSize.base, borderBottomWidth: 1, minHeight: 28 },
  unit: { fontFamily: Fonts.body, fontSize: FontSize.sm },
  sign: { padding: 16, gap: 4, flexGrow: 1, flexBasis: 280 },
  signRow: { flexDirection: 'row', alignItems: 'flex-end', gap: 8, minHeight: 40, borderTopWidth: 0 },
  signLabel: { fontFamily: Fonts.body, fontSize: FontSize.sm },
  signLine: { flex: 1, borderBottomWidth: 1, minHeight: 24 },
  official: { fontFamily: Fonts.heading, fontSize: FontSize.sm, marginTop: 12 },
  readOnly: { gap: 16 },
});
