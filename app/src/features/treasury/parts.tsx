import { useMemo, type ReactNode } from 'react';
import { ScrollView, StyleSheet, Text, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { FontSize, Fonts, Radius, statusTone } from '../../constants/theme';
import { useConfig } from '../../lib/ConfigProvider';
import { formatAmount } from '../../lib/money';
import { useTheme } from '../../lib/theme';
import { Icon } from '../../ui/Icon';
import { GlassCard } from '../../ui/GlassCard';
import type { WeekStatus } from './logic';

/** The visible "Sample — not live" banner (L32). Shown on every treasurer screen; it is a status, so it uses the warning tone and an icon, not colour alone. */
export function SampleBanner() {
  const { t } = useTranslation();
  const { theme } = useTheme();
  const tone = statusTone('due_soon', theme);
  return (
    <View
      accessibilityRole="alert"
      testID="sample-banner"
      style={[styles.banner, { backgroundColor: tone.bg, borderColor: tone.border }]}
    >
      <Icon name="alert" size={22} color={tone.fg} />
      <View style={styles.bannerText}>
        <Text style={[styles.bannerTitle, { color: tone.fg }]}>{t('treasury.sample_banner')}</Text>
        <Text style={[styles.bannerBody, { color: tone.fg }]}>{t('treasury.sample_banner_text')}</Text>
      </View>
    </View>
  );
}

/** Money helpers from the configured currency (settings, never hard-coded). */
export function useMoney() {
  const { currency, money } = useConfig();
  return useMemo(
    () => ({
      currency,
      /** "CODE 1,234": for totals and summary lines. */
      money,
      /** "1,234": for table cells, where the column or table header states the currency once. */
      cell: (v: number) => formatAmount(v, currency.decimals),
    }),
    [currency, money],
  );
}

export function statusLabelKey(status: WeekStatus): string {
  return `treasury.status.${status}`;
}

export function statusTone2(status: WeekStatus): 'not_started' | 'draft' | 'due_soon' | 'received' {
  return ({ not_started: 'not_started', draft: 'draft', awaiting_pastor: 'due_soon', confirmed: 'received' } as const)[status];
}

// ------------------------------------------------------------------ paper grid

export type GridColumn = { key: string; label: string; width: number; align?: 'left' | 'right' | 'center'; group?: string };
export type GridRow = { key: string; cells: Record<string, ReactNode>; total?: boolean };

/**
 * A ruled paper table that keeps the paper's columns and order (D9). The table scrolls sideways when the
 * screen is narrower than the columns, so a phone sees the same table as a desktop, not a re-arranged one.
 * A group heading (for example COMBINED OFFERING) spans its neighbouring columns.
 */
export function PaperGrid({ columns, rows, label }: { columns: GridColumn[]; rows: GridRow[]; label: string }) {
  const { theme } = useTheme();
  const groups = columns.some((c) => c.group)
    ? columns.reduce<{ label: string | undefined; width: number }[]>((acc, c) => {
        const last = acc[acc.length - 1];
        if (last && last.label === c.group) last.width += c.width;
        else acc.push({ label: c.group, width: c.width });
        return acc;
      }, [])
    : null;
  const total = columns.reduce((s, c) => s + c.width, 0);
  const cellStyle = (c: GridColumn) => [
    styles.cell,
    { width: c.width, borderRightColor: theme.border, justifyContent: 'center' as const },
  ];
  const textAlign = (c: GridColumn) => (c.align ?? 'left');
  return (
    <GlassCard style={styles.gridCard}>
      <ScrollView horizontal accessibilityLabel={label} showsHorizontalScrollIndicator keyboardShouldPersistTaps="handled">
        <View style={{ width: total }}>
          {groups ? (
            <View style={[styles.row, { backgroundColor: theme.surface2, borderBottomColor: theme.border }]}>
              {groups.map((g, i) => (
                <View key={i} style={[styles.cell, { width: g.width, borderRightColor: theme.border, justifyContent: 'center' }]}>
                  <Text style={[styles.groupText, { color: theme.textSoft }]} numberOfLines={1}>{g.label ?? ''}</Text>
                </View>
              ))}
            </View>
          ) : null}
          <View style={[styles.row, { backgroundColor: theme.surface2, borderBottomColor: theme.borderStrong }]}>
            {columns.map((c) => (
              <View key={c.key} style={cellStyle(c)}>
                <Text style={[styles.head, { color: theme.text, textAlign: textAlign(c) }]}>{c.label}</Text>
              </View>
            ))}
          </View>
          {rows.map((r) => (
            <View
              key={r.key}
              style={[
                styles.row,
                { borderBottomColor: theme.border },
                r.total && { backgroundColor: theme.surface2, borderTopWidth: 2, borderTopColor: theme.borderStrong },
              ]}
            >
              {columns.map((c) => {
                const v = r.cells[c.key];
                return (
                  <View key={c.key} style={cellStyle(c)}>
                    {typeof v === 'string' || typeof v === 'number' ? (
                      <Text
                        style={[
                          r.total ? styles.totalText : styles.body,
                          { color: theme.text, textAlign: textAlign(c) },
                          c.align === 'right' && styles.num,
                        ]}
                      >
                        {v}
                      </Text>
                    ) : (
                      v ?? null
                    )}
                  </View>
                );
              })}
            </View>
          ))}
        </View>
      </ScrollView>
    </GlassCard>
  );
}

// ------------------------------------------------------------------ paper block (label and amount lines)

export type BlockLine = { key: string; label: string; value: string; strong?: boolean; warn?: boolean };

/** One of the cash book's bottom blocks: a heading and ruled label/amount lines. */
export function PaperBlock({ title, lines, caption }: { title: string; lines: BlockLine[]; caption?: string }) {
  const { theme } = useTheme();
  return (
    <GlassCard style={styles.block}>
      <Text accessibilityRole="header" style={[styles.blockTitle, { color: theme.text }]}>{title}</Text>
      {caption ? <Text style={[styles.caption, { color: theme.textSoft }]}>{caption}</Text> : null}
      {lines.map((l) => (
        <View key={l.key} style={[styles.line, { borderTopColor: theme.border }]}>
          <Text style={[styles.lineLabel, { color: l.warn ? theme.danger : theme.text }, l.strong && styles.strong]}>{l.label}</Text>
          <Text style={[styles.lineValue, { color: l.warn ? theme.danger : theme.text }, l.strong && styles.strong]}>{l.value}</Text>
        </View>
      ))}
    </GlassCard>
  );
}

const styles = StyleSheet.create({
  banner: { flexDirection: 'row', gap: 12, alignItems: 'flex-start', borderWidth: 1, borderRadius: Radius.card, padding: 14, marginBottom: 16 },
  bannerText: { flex: 1, gap: 2 },
  bannerTitle: { fontFamily: Fonts.heading, fontSize: FontSize.base },
  bannerBody: { fontFamily: Fonts.body, fontSize: FontSize.sm, lineHeight: 20 },
  gridCard: { padding: 0, overflow: 'hidden', marginBottom: 16 },
  row: { flexDirection: 'row', borderBottomWidth: 1, minHeight: 44 },
  cell: { paddingHorizontal: 8, paddingVertical: 6, borderRightWidth: 1 },
  head: { fontFamily: Fonts.bodySemi, fontSize: FontSize.sm },
  groupText: { fontFamily: Fonts.bodySemi, fontSize: FontSize.xs, textAlign: 'center' },
  body: { fontFamily: Fonts.body, fontSize: FontSize.sm },
  totalText: { fontFamily: Fonts.heading, fontSize: FontSize.sm },
  num: { fontVariant: ['tabular-nums'] },
  block: { padding: 16, flexGrow: 1, flexBasis: 280, marginBottom: 0 },
  blockTitle: { fontFamily: Fonts.heading, fontSize: FontSize.base, marginBottom: 6 },
  caption: { fontFamily: Fonts.body, fontSize: FontSize.sm, marginBottom: 6 },
  line: { flexDirection: 'row', justifyContent: 'space-between', gap: 12, borderTopWidth: 1, paddingVertical: 10, minHeight: 44, alignItems: 'center' },
  lineLabel: { flex: 1, fontFamily: Fonts.body, fontSize: FontSize.sm },
  lineValue: { fontFamily: Fonts.body, fontSize: FontSize.sm, fontVariant: ['tabular-nums'], textAlign: 'right' },
  strong: { fontFamily: Fonts.heading },
});
