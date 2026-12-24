import { useMemo, useState, type ReactNode } from 'react';
import { Platform, Pressable, ScrollView, StyleSheet, Text, useWindowDimensions, View, type ViewStyle } from 'react-native';
import { useTranslation } from 'react-i18next';

import { FontSize, Fonts, Radius, Spacing } from '../constants/theme';
import { useTheme } from '../lib/theme';
import { GlassCard } from './GlassCard';
import { EmptyState, SkeletonTable } from './states';

const WIDE = 900;

export type DataColumn<Row> = {
  key: string;
  label: string;
  /** Rendered cell (badges, buttons). Falls back to `value(row)` as text. */
  render?: (row: Row) => ReactNode;
  /** Display/CSV value for this cell. */
  value?: (row: Row) => string | number | null | undefined;
  /** Sort key when different from the display value (e.g. sort a period by id). */
  sortValue?: (row: Row) => string | number | null | undefined;
  /** Column can be hidden via the column chooser (default true). */
  hideable?: boolean;
  flex?: number;
  /** Figures: right-aligned with tabular digits, in the header too. */
  numeric?: boolean;
};

type Props<Row> = {
  columns: DataColumn<Row>[];
  rows: Row[];
  rowKey: (row: Row) => string | number;
  onRowPress?: (row: Row) => void;
  /** Column key sorted on first render; user taps a header to re-sort (tap again reverses). */
  defaultSortKey?: string;
  defaultSortDesc?: boolean;
  /** Columns hidden until the user enables them in the chooser. */
  defaultHidden?: string[];
  /** When set, shows an "Export CSV" chip that downloads/shares the visible columns. */
  exportName?: string;
  /** Show skeleton rows instead of the table. */
  loading?: boolean;
  /** Shown when there are no rows. */
  emptyTitle?: string;
  emptyHint?: string;
  /** Wide screens: keep the first column in view while the table scrolls sideways. Default true. */
  stickyFirst?: boolean;
};

/** Narrowest a column gets on wide screens before the table scrolls sideways. */
const MIN_COL = 132;
const NUM_STYLE = { textAlign: 'right', fontVariant: ['tabular-nums'] } as const;

/**
 * Responsive data table (spec 7.7): a sortable table on wide screens, stacked
 * cards on phones. Includes a column chooser and CSV export of the rows the
 * caller passed in (server-side exports stay separate).
 */
export function DataTable<Row>({
  columns,
  rows,
  rowKey,
  onRowPress,
  defaultSortKey,
  defaultSortDesc = false,
  defaultHidden,
  exportName,
  loading,
  emptyTitle,
  emptyHint,
  stickyFirst = true,
}: Props<Row>) {
  const { t } = useTranslation();
  const { theme } = useTheme();
  const { width } = useWindowDimensions();
  const wide = width >= WIDE;

  const [sortKey, setSortKey] = useState<string | null>(defaultSortKey ?? null);
  const [sortDesc, setSortDesc] = useState(defaultSortDesc);
  const [hidden, setHidden] = useState<ReadonlySet<string>>(() => new Set(defaultHidden));
  const [chooserOpen, setChooserOpen] = useState(false);
  const [exporting, setExporting] = useState(false);

  const visible = columns.filter((c) => !hidden.has(c.key));

  const sorted = useMemo(() => {
    const col = columns.find((c) => c.key === sortKey);
    if (!col) return rows;
    const get = col.sortValue ?? col.value;
    if (!get) return rows;
    const copy = [...rows];
    copy.sort((a, b) => {
      const av = get(a) ?? '';
      const bv = get(b) ?? '';
      const cmp = typeof av === 'number' && typeof bv === 'number' ? av - bv : String(av).localeCompare(String(bv));
      return sortDesc ? -cmp : cmp;
    });
    return copy;
  }, [columns, rows, sortKey, sortDesc]);

  const pressHeader = (key: string) => {
    if (sortKey === key) setSortDesc((d) => !d);
    else {
      setSortKey(key);
      setSortDesc(false);
    }
  };

  const cellText = (col: DataColumn<Row>, row: Row): string => {
    const v = col.value?.(row);
    return v === null || v === undefined || v === '' ? '—' : String(v);
  };

  const exportCsv = async () => {
    setExporting(true);
    try {
      const esc = (v: string) => (/[",\n]/.test(v) ? `"${v.replace(/"/g, '""')}"` : v);
      const lines = [
        visible.map((c) => esc(c.label)).join(','),
        ...sorted.map((r) => visible.map((c) => esc(cellText(c, r))).join(',')),
      ];
      await shareText(`${exportName}.csv`, lines.join('\n'));
    } finally {
      setExporting(false);
    }
  };

  const arrow = sortDesc ? ' ↓' : ' ↑';
  const sticky = (i: number, bg: string): ViewStyle | null =>
    stickyFirst && i === 0 && Platform.OS === 'web'
      ? ({ position: 'sticky', left: 0, zIndex: 1, backgroundColor: bg } as unknown as ViewStyle)
      : null;
  const cellAlign = (c: DataColumn<Row>) => (c.numeric ? styles.alignEnd : null);

  return (
    <View>
      {(exportName || columns.some((c) => c.hideable !== false)) && (
        <View style={styles.toolbar}>
          {exportName ? (
            <Pressable
              accessibilityRole="button"
              disabled={exporting}
              onPress={() => void exportCsv()}
              style={[styles.toolChip, { borderColor: theme.borderStrong, backgroundColor: theme.card }, exporting && styles.dim]}
            >
              <Text style={[styles.toolText, { color: theme.text }]}>{t('common.export_csv')}</Text>
            </Pressable>
          ) : null}
          <Pressable
            accessibilityRole="button"
            accessibilityState={{ expanded: chooserOpen }}
            onPress={() => setChooserOpen((o) => !o)}
            style={[styles.toolChip, { borderColor: theme.borderStrong, backgroundColor: theme.card }]}
          >
            <Text style={[styles.toolText, { color: theme.text }]}>{t('common.columns')}</Text>
          </Pressable>
        </View>
      )}
      {chooserOpen ? (
        <GlassCard style={styles.chooser}>
          {columns.map((c) => {
            const on = !hidden.has(c.key);
            const locked = c.hideable === false;
            return (
              <Pressable
                key={c.key}
                accessibilityRole="checkbox"
                accessibilityState={{ checked: on, disabled: locked }}
                disabled={locked}
                onPress={() =>
                  setHidden((h) => {
                    const next = new Set(h);
                    if (next.has(c.key)) next.delete(c.key);
                    else next.add(c.key);
                    return next;
                  })
                }
                style={styles.chooserRow}
              >
                <Text style={[styles.chooserMark, { color: on ? theme.good : theme.textSoft }]}>{on ? '✓' : '○'}</Text>
                <Text style={[styles.chooserLabel, { color: theme.text }, locked && styles.dim]}>{c.label}</Text>
              </Pressable>
            );
          })}
        </GlassCard>
      ) : null}

      {loading ? <SkeletonTable rows={5} columns={Math.min(4, visible.length)} /> : sorted.length === 0 ? (
        <GlassCard>
          <EmptyState title={emptyTitle ?? t('common.empty_generic')} hint={emptyHint} />
        </GlassCard>
      ) : wide ? (
        <GlassCard style={styles.tableCard}>
          <ScrollView horizontal showsHorizontalScrollIndicator contentContainerStyle={{ minWidth: Math.max(visible.length * MIN_COL, 0), flexGrow: 1 }}>
          <View style={styles.tableBody}>
          <View accessibilityRole="header" style={[styles.tr, styles.thRow, { backgroundColor: theme.hover, borderBottomColor: theme.border }]}>
            {visible.map((c, i) => (
              <Pressable
                key={c.key}
                accessibilityRole="button"
                accessibilityLabel={c.label}
                accessibilityState={{ selected: sortKey === c.key }}
                onPress={() => pressHeader(c.key)}
                style={[{ flex: c.flex ?? 1, minWidth: MIN_COL - 12 }, sticky(i, theme.hover)]}
              >
                <Text style={[styles.th, { color: theme.textSoft }, c.numeric && NUM_STYLE]} numberOfLines={1}>
                  {c.label}
                  {sortKey === c.key ? arrow : ''}
                </Text>
              </Pressable>
            ))}
          </View>
          {sorted.map((r) => (
            <Pressable
              key={rowKey(r)}
              accessibilityRole={onRowPress ? 'button' : undefined}
              onPress={onRowPress ? () => onRowPress(r) : undefined}
            >
              {(state) => {
              const hovered = !!(state as { hovered?: boolean }).hovered;
              const rowBg = hovered ? theme.hover : theme.surface1;
              return (
              <View style={[styles.tr, styles.bodyRow, { borderBottomColor: theme.border, backgroundColor: rowBg }]}>
                {visible.map((c, i) => (
                  <View key={c.key} style={[{ flex: c.flex ?? 1, minWidth: MIN_COL - 12 }, cellAlign(c), sticky(i, rowBg)]}>
                    {c.render ? (
                      c.render(r)
                    ) : (
                      <Text style={[styles.td, { color: theme.text }, c.numeric && NUM_STYLE]} numberOfLines={1}>
                        {cellText(c, r)}
                      </Text>
                    )}
                  </View>
                ))}
              </View>
              );
              }}
            </Pressable>
          ))}
          </View>
          </ScrollView>
        </GlassCard>
      ) : (
        sorted.map((r) => (
          <Pressable
            key={rowKey(r)}
            accessibilityRole={onRowPress ? 'button' : undefined}
            onPress={onRowPress ? () => onRowPress(r) : undefined}
          >
            <GlassCard style={styles.card}>
              {visible.map((c, i) =>
                i === 0 ? (
                  <View key={c.key} style={styles.cardTitleRow}>
                    <Text style={[styles.cardTitle, { color: theme.text }]} numberOfLines={1}>
                      {cellText(c, r)}
                    </Text>
                  </View>
                ) : (
                  <View key={c.key} style={styles.cardLine}>
                    <Text style={[styles.cardLabel, { color: theme.textSoft }]}>{c.label}</Text>
                    {c.render ? (
                      c.render(r)
                    ) : (
                      <Text style={[styles.cardValue, { color: theme.text }, c.numeric && NUM_STYLE]} numberOfLines={2}>
                        {cellText(c, r)}
                      </Text>
                    )}
                  </View>
                ),
              )}
            </GlassCard>
          </Pressable>
        ))
      )}
    </View>
  );
}

/** Saves text and hands it to the OS: blob download on web, share sheet on native. */
async function shareText(filename: string, contents: string): Promise<void> {
  if (Platform.OS === 'web') {
    const blob = new Blob([contents], { type: 'text/csv;charset=utf-8' });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = filename;
    document.body.appendChild(a);
    a.click();
    a.remove();
    setTimeout(() => URL.revokeObjectURL(url), 10_000);
    return;
  }
  const FileSystem = await import('expo-file-system/legacy');
  const Sharing = await import('expo-sharing');
  const target = `${FileSystem.cacheDirectory}${filename}`;
  await FileSystem.writeAsStringAsync(target, contents);
  if (await Sharing.isAvailableAsync()) await Sharing.shareAsync(target, { mimeType: 'text/csv' });
}

const styles = StyleSheet.create({
  toolbar: { flexDirection: 'row', gap: 8, justifyContent: 'flex-end', marginBottom: Spacing(2) },
  toolChip: {
    minHeight: 44,
    paddingHorizontal: 14,
    borderRadius: Radius.control,
    borderWidth: 1,
    justifyContent: 'center',
  },
  toolText: { fontSize: FontSize.xs, fontFamily: Fonts.bodyBold },
  chooser: { marginBottom: Spacing(2), padding: 12 },
  chooserRow: { flexDirection: 'row', alignItems: 'center', minHeight: 44, gap: 10 },
  chooserMark: { fontSize: FontSize.base, fontFamily: Fonts.bodyBold, width: 18 },
  chooserLabel: { fontSize: FontSize.sm, fontFamily: Fonts.body },
  tableCard: { padding: 0 },
  tableBody: { flexGrow: 1 },
  alignEnd: { alignItems: 'flex-end' },
  thRow: { minHeight: 44, paddingHorizontal: 16 },
  bodyRow: { minHeight: 56, paddingHorizontal: 16 },
  tr: { flexDirection: 'row', alignItems: 'center', paddingVertical: 8, gap: 12, borderBottomWidth: 1, borderBottomColor: 'transparent' },
  th: { fontSize: FontSize.xs, fontFamily: Fonts.bodyBold, textTransform: 'uppercase', letterSpacing: 0.4 },
  td: { fontSize: FontSize.sm, fontFamily: Fonts.body },
  card: { marginBottom: Spacing(3), padding: 16 },
  cardTitleRow: { marginBottom: 4 },
  cardTitle: { fontSize: FontSize.base, fontFamily: Fonts.heading },
  cardLine: { flexDirection: 'row', alignItems: 'center', gap: 8, marginTop: 4 },
  cardLabel: { fontSize: FontSize.xs, fontFamily: Fonts.bodySemi, width: 96 },
  cardValue: { fontSize: FontSize.sm, fontFamily: Fonts.body, flex: 1 },
  dim: { opacity: 0.45 },
});
