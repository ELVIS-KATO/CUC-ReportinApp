import { useEffect, useState, type ReactNode } from 'react';
import { Animated, Pressable, StyleSheet, Text, View } from 'react-native';
import Svg, { Polyline } from 'react-native-svg';
import { useTranslation } from 'react-i18next';

import { Fonts, FontSize, Radius, Type, kpiTone, type KpiTone } from '../constants/theme';
import { useMotion } from '../hooks/use-motion';
import { useTheme } from '../lib/theme';
import { useBreakpoint } from './Screen';

type Props = {
  label: string;
  value: number | string | null;
  unit?: string | null;
  /** Previous-period value — drives the trend arrow and "was N". */
  previous?: number | null;
  /** Mini series for the sparkline. */
  spark?: number[];
  /** Delta line rendered instead of "was N" — e.g. "▲ 2.1% on Q3". */
  delta?: string | null;
  /** Extra content under the footer row (e.g. a ProgressBar). */
  footer?: ReactNode;
  /** Surface tint: colour carries meaning (blue neutral, green good, amber/red needs attention). */
  tone?: KpiTone;
  /** When set, an "open" arrow button appears top right. */
  onOpen?: () => void;
};

/**
 * KPI tile (home-dashboard-insights.png): tinted surface, label on top, a big
 * number, an "open" arrow and a delta/sparkline footer. Count-up stops under
 * reduce-motion.
 */
export function KpiCard({ label, value, unit, previous, spark, delta, footer, tone = 'blue', onOpen }: Props) {
  const { t } = useTranslation();
  const { theme } = useTheme();
  const c = kpiTone(tone, theme);
  const { phone } = useBreakpoint();
  const motion = useMotion();
  const reduceMotion = motion.reduced;
  const countUpMs = motion.ms('countUp');
  const parsed = typeof value === 'number' ? value : value == null ? null : Number(value);
  const numeric = parsed != null && Number.isFinite(parsed) ? parsed : null;
  const [display, setDisplay] = useState(numeric ?? 0);

  // When the target changes, snap directly (render-phase adjustment) so a skipped
  // animation never leaves a stale number; the effect below animates the rest.
  const [seenNumeric, setSeenNumeric] = useState(numeric);
  if (numeric !== seenNumeric) {
    setSeenNumeric(numeric);
    if (numeric == null || reduceMotion) setDisplay(numeric ?? 0);
  }

  useEffect(() => {
    if (numeric == null || reduceMotion) return undefined;
    const anim = new Animated.Value(0);
    const id = anim.addListener(({ value: v }) => setDisplay(Math.round(v)));
    Animated.timing(anim, { toValue: numeric, duration: countUpMs, useNativeDriver: false }).start();
    return () => {
      // Never leave a half-counted figure behind: stop and show the real value.
      anim.stopAnimation();
      anim.removeListener(id);
      setDisplay(numeric);
    };
  }, [numeric, reduceMotion, countUpMs]);

  const up = numeric != null && previous != null && numeric >= Number(previous);
  const trendColor = up ? c.fg : theme.danger;

  const sparkPoints = spark && spark.length > 1
    ? spark.map((v, i) => {
        const min = Math.min(...spark);
        const max = Math.max(...spark);
        const span = max - min || 1;
        return `${(i / (spark.length - 1)) * 96},${26 - ((v - min) / span) * 22}`;
      }).join(' ')
    : null;

  return (
    <View style={[styles.card, { backgroundColor: c.bg, borderColor: c.border }]}>
      <View style={styles.top}>
        <Text style={[styles.label, { color: c.fg }]} numberOfLines={2}>{label}</Text>
        {onOpen ? (
          <Pressable
            accessibilityRole="button"
            accessibilityLabel={`${t('common.open')}: ${label}`}
            onPress={onOpen}
            style={[styles.arrow, { backgroundColor: theme.card, borderColor: c.border }]}
          >
            <Text style={[styles.arrowText, { color: theme.text }]}>↗</Text>
          </Pressable>
        ) : null}
      </View>
      <Text style={[styles.value, phone && styles.valuePhone, { color: c.fg }]}>
        {numeric == null ? (value ?? '—') : display.toLocaleString()}
        {unit ? <Text style={styles.unit}> {unit}</Text> : null}
      </Text>
      <View style={styles.footer}>
        {delta ? (
          <Text style={[styles.trend, { color: trendColor }]}>{delta}</Text>
        ) : previous != null && numeric != null ? (
          <Text style={[styles.trend, { color: trendColor }]}>
            {up ? '▲' : '▼'} {t('dashboard.was', { value: Number(previous).toLocaleString() })}
          </Text>
        ) : (
          <View />
        )}
        {sparkPoints ? (
          <Svg width={96} height={28}>
            <Polyline points={sparkPoints} fill="none" stroke={c.fg} strokeWidth={2} strokeLinecap="round" />
          </Svg>
        ) : null}
      </View>
      {footer}
    </View>
  );
}

const styles = StyleSheet.create({
  card: {
    flexGrow: 1,
    flexBasis: 170,
    minWidth: 140,
    borderRadius: Radius.tile,
    borderWidth: 1,
    padding: 16,
  },
  top: { flexDirection: 'row', alignItems: 'flex-start', justifyContent: 'space-between', gap: 8 },
  label: { flex: 1, fontSize: FontSize.base, fontFamily: Fonts.bodySemi, lineHeight: 22 },
  arrow: { width: 44, height: 44, borderRadius: Radius.control, borderWidth: 1, alignItems: 'center', justifyContent: 'center' },
  arrowText: { fontSize: 16, fontFamily: Fonts.bodySemi },
  value: { fontSize: Type.kpi.fontSize, lineHeight: Type.kpi.lineHeight, fontFamily: Fonts.heading, marginTop: 2 },
  valuePhone: { fontSize: 32, lineHeight: 38 },
  unit: { fontSize: FontSize.sm, fontFamily: Fonts.body },
  footer: { flexDirection: 'row', alignItems: 'flex-end', justifyContent: 'space-between', marginTop: 8, minHeight: 28, gap: 8 },
  trend: { flexShrink: 1, fontSize: FontSize.xs, fontFamily: Fonts.bodySemi },
});
