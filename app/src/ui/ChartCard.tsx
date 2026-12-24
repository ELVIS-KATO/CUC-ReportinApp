import { useState, type ReactNode } from 'react';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import { Circle, G, Line, Path, Polyline, Rect, Svg, Text as SvgText } from 'react-native-svg';

import { lineRange } from './chartScale';
import { useTranslation } from 'react-i18next';

import { FontSize, Fonts, Radius } from '../constants/theme';
import { useTheme } from '../lib/theme';
import { GlassCard } from './GlassCard';

export type ChartDatum = { label: string; value: number; color?: string };
export type ChartSeries = { name: string; color?: string; data: number[] };

type Props = {
  title: string;
  kind: 'bar' | 'line' | 'donut' | 'stacked' | 'ring' | 'grouped' | 'pie';
  /** Single-series charts (bar/line/donut/ring/pie). */
  data?: ChartDatum[];
  /** Multi-series charts (stacked/grouped/multi-line): one array per series, shared `labels`. */
  series?: ChartSeries[];
  labels?: string[];
  /** ring only: 0–100 progress. */
  progress?: number;
  /** donut only: text drawn in the ring's centre. */
  centerLabel?: string;
  centerSub?: string;
  /** Secondary line under the title. */
  subtitle?: string;
  /** Content rendered under the chart (still inside this card). */
  footer?: ReactNode;
  height?: number;
};

const W = 300;

/** SVG arc sector path for the filled pie kind. */
function pieSlice(cx: number, cy: number, r: number, a0: number, a1: number): string {
  const x0 = cx + r * Math.cos(a0);
  const y0 = cy + r * Math.sin(a0);
  const x1 = cx + r * Math.cos(a1);
  const y1 = cy + r * Math.sin(a1);
  const large = a1 - a0 > Math.PI ? 1 : 0;
  return `M ${cx} ${cy} L ${x0} ${y0} A ${r} ${r} 0 ${large} 1 ${x1} ${y1} Z`;
}


/**
 * Chart card (spec 7.5/7.7): bar, line, donut, stacked bars and progress ring
 * drawn with react-native-svg (bundled — no chart-service round-trip). Every
 * chart ships a data-table alternative so screen readers and colour-blind
 * users get the same figures (7.9).
 */
export function ChartCard({ title, kind, data = [], series = [], labels = [], progress, centerLabel, centerSub, subtitle, footer, height = 180 }: Props) {
  const { t } = useTranslation();
  const { theme } = useTheme();
  const [table, setTable] = useState(false);
  // Flow charts (bar/line/grouped/stacked) draw against the card's real measured
  // width so they fill it at any viewport; square kinds keep the W×height viewBox.
  const [cw, setCw] = useState(W);
  const FW = Math.max(120, cw - 8);
  const seriesColor = (i: number) => theme.chart[i % theme.chart.length];
  const palette = (i: number, d?: ChartDatum) => d?.color ?? seriesColor(i);
  const multiSeries = series.length > 0 && ['stacked', 'grouped', 'line'].includes(kind);

  const rows: { label: string; values: number[] }[] =
    multiSeries
      ? labels.map((label, i) => ({ label, values: series.map((s) => s.data[i] ?? 0) }))
      : data.map((d) => ({ label: d.label, values: [d.value] }));

  const total = Math.max(1, data.reduce((sum, d) => sum + d.value, 0));
  const chart = () => {
    const max = Math.max(1, ...data.map((d) => d.value), ...series.flatMap((s) => s.data));
    switch (kind) {
      case 'bar': {
        const top = 12;
        const base = height - 28;
        const ticks = [0, 0.5, 1];
        return (
          <Svg width="100%" height={height} viewBox={`0 0 ${FW} ${height}`}>
            {ticks.map((tk) => (
              <G key={tk}>
                <Line x1={34} x2={FW - 4} y1={base - tk * (base - top)} y2={base - tk * (base - top)} stroke={theme.border} strokeWidth={1} />
                <SvgText x={28} y={base - tk * (base - top) + 4} fontSize={10} fill={theme.textSoft} textAnchor="end">
                  {Math.round(max * tk).toLocaleString()}
                </SvgText>
              </G>
            ))}
            {data.map((d, i) => {
              const n = data.length;
              const slot = (FW - 44) / Math.max(1, n);
              const bw = Math.min(56, slot - 12);
              const x = 38 + i * slot + (slot - bw) / 2;
              const bh = Math.max(2, (d.value / max) * (base - top));
              return (
                <G key={`${d.label}-${i}`}>
                  <Rect x={x} y={base - bh} width={bw} height={bh} rx={3} fill={palette(0, d)} />
                  <SvgText x={x + bw / 2} y={height - 10} fontSize={10} fill={theme.textSoft} textAnchor="middle">
                    {d.label.length > 9 ? `${d.label.slice(0, 8)}…` : d.label}
                  </SvgText>
                </G>
              );
            })}
          </Svg>
        );
      }
      case 'line': {
        // Each line is scaled to its own padded range, so a small series (baptisms) next to a
        // large one (membership) is not drawn flat; the latest value is labelled instead of an axis.
        const xAt = (i: number, n: number) => 10 + (i / Math.max(1, n - 1)) * (FW - 20);
        const yAt = (v: number, vals: number[]) => {
          const { lo, hi } = lineRange(vals);
          return height - 30 - ((v - lo) / (hi - lo)) * (height - 56);
        };
        const toPts = (vals: number[]) => vals.map((v, i) => `${xAt(i, vals.length)},${yAt(v, vals)}`).join(' ');
        const endLabel = (vals: number[], color: string, key: string) =>
          vals.length > 0 ? (
            <SvgText
              key={key}
              x={xAt(vals.length - 1, vals.length) - 4}
              y={yAt(vals[vals.length - 1], vals) - 8}
              fontSize={11}
              fontWeight="600"
              fill={color}
              textAnchor="end"
            >
              {vals[vals.length - 1].toLocaleString()}
            </SvgText>
          ) : null;
        if (series.length > 0) {
          // multi-series: first solid with an area fill, the rest dashed — with legend
          const area = (vals: number[]) => {
            const pts = toPts(vals);
            const last = 10 + ((vals.length - 1) / Math.max(1, vals.length - 1)) * (FW - 20);
            return `M 10 ${height - 30} L ${pts.replace(/ /g, ' L ')} L ${last} ${height - 30} Z`;
          };
          return (
            <View>
              <Svg width="100%" height={height} viewBox={`0 0 ${FW} ${height}`}>
                {series.map((s, si) => (
                  <G key={`${s.name}-${si}`}>
                    {si === 0 ? <Path d={area(s.data)} fill={s.color ?? seriesColor(0)} opacity={0.15} /> : null}
                    <Polyline
                      points={toPts(s.data)}
                      fill="none"
                      stroke={s.color ?? seriesColor(si)}
                      strokeWidth={2.5}
                      strokeLinecap="round"
                      strokeDasharray={si === 0 ? undefined : '6 4'}
                    />
                    {endLabel(s.data, s.color ?? seriesColor(si), `end-${si}`)}
                  </G>
                ))}
                {labels.map((label, i) => (
                  <SvgText
                    key={`${label}-${i}`}
                    x={10 + (i / Math.max(1, labels.length - 1)) * (FW - 20)}
                    y={height - 8}
                    fontSize={10}
                    fill={theme.textSoft}
                    textAnchor="middle"
                  >
                    {label.length > 8 ? `${label.slice(0, 7)}…` : label}
                  </SvgText>
                ))}
              </Svg>
              <View style={styles.legendBottom}>
                {series.map((s, i) => (
                  <View key={`${s.name}-${i}`} style={styles.legendRow}>
                    <View style={[styles.swatch, { backgroundColor: s.color ?? seriesColor(i) }]} />
                    <Text style={[styles.legendText, { color: theme.text }]}>{s.name}</Text>
                  </View>
                ))}
              </View>
            </View>
          );
        }
        const pts = toPts(data.map((d) => d.value));
        const lastX = 10 + ((data.length - 1) / Math.max(1, data.length - 1)) * (FW - 20);
        return (
          <Svg width="100%" height={height} viewBox={`0 0 ${FW} ${height}`}>
            {/* soft area fill under the line (7.5) */}
            <Path d={`M 10 ${height - 30} L ${pts.replace(/ /g, ' L ')} L ${lastX} ${height - 30} Z`} fill={palette(0)} opacity={0.15} />
            <Polyline points={pts} fill="none" stroke={palette(0)} strokeWidth={8} opacity={0.15} strokeLinecap="round" />
            <Polyline points={pts} fill="none" stroke={palette(0)} strokeWidth={2.5} strokeLinecap="round" />
            {endLabel(data.map((d) => d.value), palette(0), 'end')}
            {data.map((d, i) => (
              <SvgText
                key={`${d.label}-${i}`}
                x={10 + (i / Math.max(1, data.length - 1)) * (FW - 20)}
                y={height - 8}
                fontSize={10}
                fill={theme.textSoft}
                textAnchor="middle"
              >
                {d.label.length > 8 ? `${d.label.slice(0, 7)}…` : d.label}
              </SvgText>
            ))}
          </Svg>
        );
      }
      case 'donut': {
        const r = height / 2 - 14;
        const cx = height / 2;
        const cy = height / 2;
        const circ = 2 * Math.PI * r;
        let offset = 0;
        return (
          <View style={styles.donutWrap}>
            <Svg width={height} height={height} viewBox={`0 0 ${height} ${height}`}>
              <Circle cx={cx} cy={cy} r={r} fill="none" stroke={theme.inputBg} strokeWidth={22} />
              {data.map((d, i) => {
                const len = (d.value / total) * circ;
                const el = (
                  <Circle
                    key={`${d.label}-${i}`}
                    cx={cx}
                    cy={cy}
                    r={r}
                    fill="none"
                    stroke={palette(i, d)}
                    strokeWidth={22}
                    strokeDasharray={`${len} ${circ - len}`}
                    strokeDashoffset={-offset}
                    transform={`rotate(-90 ${cx} ${cy})`}
                  />
                );
                offset += len;
                return el;
              })}
              {centerLabel ? (
                <SvgText x={cx} y={cy - 2} fontSize={18} fontFamily={Fonts.heading} fill={theme.text} textAnchor="middle">
                  {centerLabel}
                </SvgText>
              ) : null}
              {centerSub ? (
                <SvgText x={cx} y={cy + 16} fontSize={11} fill={theme.textSoft} textAnchor="middle">
                  {centerSub}
                </SvgText>
              ) : null}
            </Svg>
            <View style={styles.legend}>
              {data.map((d, i) => (
                <View key={`${d.label}-${i}`} style={styles.legendRow}>
                  <View style={[styles.swatch, { backgroundColor: palette(i, d) }]} />
                  <Text style={[styles.legendText, { color: theme.text }]}>
                    {d.label} · {d.value.toLocaleString()} ({Math.round((d.value / total) * 100)}%)
                  </Text>
                </View>
              ))}
            </View>
          </View>
        );
      }
      case 'stacked': {
        const n = labels.length;
        const totals = labels.map((_, i) => series.reduce((s, sr) => s + (sr.data[i] ?? 0), 0));
        const stackMax = Math.max(1, ...totals);
        return (
          <View>
          <Svg width="100%" height={height} viewBox={`0 0 ${FW} ${height}`}>
            {labels.map((label, i) => {
              const bw = Math.min(44, (FW - 20) / Math.max(1, n) - 10);
              const x = 10 + i * ((FW - 20) / Math.max(1, n)) + 5;
              let y = height - 26;
              return (
                <G key={`${label}-${i}`}>
                  {series.map((s, si) => {
                    const bh = Math.max(0, ((s.data[i] ?? 0) / stackMax) * (height - 42));
                    y -= bh;
                    return <Rect key={`${s.name}-${si}`} x={x} y={y} width={bw} height={bh} fill={s.color ?? seriesColor(si)} />;
                  })}
                  <SvgText x={x + bw / 2} y={height - 8} fontSize={10} fill={theme.textSoft} textAnchor="middle">
                    {label.length > 8 ? `${label.slice(0, 7)}…` : label}
                  </SvgText>
                </G>
              );
            })}
          </Svg>
          <View style={styles.legendBottom}>
            {series.map((s, i) => (
              <View key={`${s.name}-${i}`} style={styles.legendRow}>
                <View style={[styles.swatch, { backgroundColor: s.color ?? seriesColor(i) }]} />
                <Text style={[styles.legendText, { color: theme.text }]}>{s.name}</Text>
              </View>
            ))}
          </View>
          </View>
        );
      }
      case 'grouped': {
        const n = labels.length;
        const sCount = Math.max(1, series.length);
        return (
          <View>
            <Svg width="100%" height={height} viewBox={`0 0 ${FW} ${height}`}>
              {labels.map((label, i) => {
                const groupW = (FW - 20) / Math.max(1, n);
                const bw = Math.min(20, (groupW - 8) / sCount - 2);
                const gx = 10 + i * groupW + Math.max(0, (groupW - sCount * (bw + 2)) / 2);
                return (
                  <G key={`${label}-${i}`}>
                    {series.map((s, si) => {
                      const bh = Math.max(2, ((s.data[i] ?? 0) / max) * (height - 42));
                      const x = gx + si * (bw + 2);
                      return <Rect key={`${s.name}-${si}`} x={x} y={height - 26 - bh} width={bw} height={bh} rx={3} fill={s.color ?? seriesColor(si)} />;
                    })}
                    <SvgText x={10 + i * groupW + groupW / 2} y={height - 8} fontSize={10} fill={theme.textSoft} textAnchor="middle">
                      {label.length > 8 ? `${label.slice(0, 7)}…` : label}
                    </SvgText>
                  </G>
                );
              })}
            </Svg>
            <View style={styles.legendBottom}>
              {series.map((s, i) => (
                <View key={`${s.name}-${i}`} style={styles.legendRow}>
                  <View style={[styles.swatch, { backgroundColor: s.color ?? seriesColor(i) }]} />
                  <Text style={[styles.legendText, { color: theme.text }]}>{s.name}</Text>
                </View>
              ))}
            </View>
          </View>
        );
      }
      case 'pie': {
        const r = height / 2 - 14;
        const cx = height / 2;
        const cy = height / 2;
        let angle = -Math.PI / 2;
        return (
          <View style={styles.donutWrap}>
            <Svg width={height} height={height} viewBox={`0 0 ${height} ${height}`}>
              {data.map((d, i) => {
                const a0 = angle;
                const a1 = angle + (d.value / total) * Math.PI * 2;
                angle = a1;
                return <Path key={`${d.label}-${i}`} d={pieSlice(cx, cy, r, a0, a1)} fill={palette(i, d)} stroke={theme.card} strokeWidth={1} />;
              })}
            </Svg>
            <View style={styles.legend}>
              {data.map((d, i) => (
                <View key={`${d.label}-${i}`} style={styles.legendRow}>
                  <View style={[styles.swatch, { backgroundColor: palette(i, d) }]} />
                  <Text style={[styles.legendText, { color: theme.text }]}>
                    {d.label} · {Math.round((d.value / total) * 1000) / 10}%
                  </Text>
                </View>
              ))}
            </View>
          </View>
        );
      }
      case 'ring': {
        const pct = Math.max(0, Math.min(100, progress ?? data[0]?.value ?? 0));
        const r = Math.min(height, W) / 2 - 14;
        const cx = W / 2;
        const cy = height / 2;
        const circ = 2 * Math.PI * r;
        return (
          <Svg width="100%" height={height} viewBox={`0 0 ${W} ${height}`}>
            <Circle cx={cx} cy={cy} r={r} fill="none" stroke={theme.inputBg} strokeWidth={18} />
            <Circle
              cx={cx}
              cy={cy}
              r={r}
              fill="none"
              stroke={palette(0)}
              strokeWidth={18}
              strokeLinecap="round"
              strokeDasharray={`${(pct / 100) * circ} ${circ}`}
              transform={`rotate(-90 ${cx} ${cy})`}
            />
            <SvgText x={cx} y={cy + 8} fontSize={24} fontFamily={Fonts.heading} fill={theme.text} textAnchor="middle">
              {`${Math.round(pct)}%`}
            </SvgText>
          </Svg>
        );
      }
      default:
        return null;
    }
  };

  return (
    <GlassCard style={styles.card}>
      <View style={styles.header}>
        <Text style={[styles.title, { color: theme.text }]} numberOfLines={2}>{title}</Text>
        <Pressable
          accessibilityRole="button"
          accessibilityLabel={`${title}: ${t('common.data_table')}`}
          onPress={() => setTable((v) => !v)}
          style={[styles.tableBtn, { borderColor: theme.border }]}
        >
          <Text style={[styles.tableBtnText, { color: theme.textSoft }]} numberOfLines={1}>{table ? '▾' : '▸'} {t('common.data_table')}</Text>
        </Pressable>
      </View>
      {subtitle ? <Text style={[styles.subtitle, { color: theme.textSoft }]} numberOfLines={1}>{subtitle}</Text> : null}
      <View
        accessibilityLabel={`${title} — ${rows.map((r) => `${r.label} ${r.values.join('/')}`).join(', ')}`}
        onLayout={(e) => setCw(Math.round(e.nativeEvent.layout.width))}
      >
        {chart()}
      </View>
      {footer}
      {table ? (
        <View style={[styles.tableWrap, { borderColor: theme.border }]}>
          {multiSeries ? (
            <View style={styles.tHead}>
              <Text style={[styles.tCell, styles.tHeadText, { color: theme.textSoft }]}>{t('common.period')}</Text>
              {series.map((s, i) => (
                <Text key={`${s.name}-${i}`} style={[styles.tCell, styles.tHeadText, { color: s.color ?? seriesColor(i) }]}>{s.name}</Text>
              ))}
            </View>
          ) : null}
          {rows.map((row, ri) => (
            <View key={`${row.label}-${ri}`} style={styles.tRow}>
              <Text style={[styles.tCell, { color: theme.text }]}>{row.label}</Text>
              {row.values.map((v, i) => (
                <Text key={i} style={[styles.tCell, { color: theme.text }]}>{v.toLocaleString()}</Text>
              ))}
            </View>
          ))}
        </View>
      ) : null}
    </GlassCard>
  );
}

const styles = StyleSheet.create({
  card: { flexGrow: 1, flexShrink: 1, flexBasis: 440, minWidth: 280 },
  header: { flexDirection: 'row', flexWrap: 'wrap', alignItems: 'center', justifyContent: 'space-between', gap: 8, marginBottom: 8 },
  title: { fontSize: FontSize.lg, lineHeight: 24, fontFamily: Fonts.heading, flex: 1, minWidth: 180 },
  tableBtn: { minHeight: 44, paddingHorizontal: 10, borderRadius: Radius.control, borderWidth: 1, justifyContent: 'center', flexShrink: 0 },
  subtitle: { fontSize: FontSize.sm, fontFamily: Fonts.body, marginTop: -2, marginBottom: 10 },
  tableBtnText: { fontSize: FontSize.xs, fontFamily: Fonts.bodySemi },
  donutWrap: { flexDirection: 'row', flexWrap: 'wrap', alignItems: 'center', gap: 8 },
  legend: { flex: 1, minWidth: 150, marginLeft: 8, gap: 6 },
  legendBottom: { flexDirection: 'row', flexWrap: 'wrap', gap: 10, marginTop: 6 },
  legendRow: { flexDirection: 'row', alignItems: 'flex-start', gap: 6 },
  swatch: { width: 10, height: 10, borderRadius: 3, marginTop: 5 },
  legendText: { fontSize: FontSize.sm, fontFamily: Fonts.body, flexShrink: 1 },
  tableWrap: { marginTop: 10, borderTopWidth: 1, paddingTop: 8, gap: 4 },
  tHead: { flexDirection: 'row', gap: 12 },
  tRow: { flexDirection: 'row', gap: 12 },
  tCell: { flex: 1, fontSize: FontSize.xs, fontFamily: Fonts.body },
  tHeadText: { fontFamily: Fonts.bodySemi },
});
