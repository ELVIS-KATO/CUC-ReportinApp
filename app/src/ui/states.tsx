import { useEffect, useState } from 'react';
import { Animated, Easing, StyleSheet, Text, View, type DimensionValue, type StyleProp, type ViewStyle } from 'react-native';
import { useTranslation } from 'react-i18next';

import { FontSize, Fonts, Radius } from '../constants/theme';
import { useReducedMotion } from '../hooks/use-reduced-motion';
import { useTheme } from '../lib/theme';
import { NeuButton } from './NeuButton';

/** One shimmering placeholder shape. Pulse stops under reduce-motion. */
export function Skeleton({ width = '100%', height = 14, radius = 6, style }: {
  width?: DimensionValue; height?: number; radius?: number; style?: StyleProp<ViewStyle>;
}) {
  const { theme } = useTheme();
  const reduceMotion = useReducedMotion();
  const [pulse] = useState(() => new Animated.Value(0.55));
  useEffect(() => {
    if (reduceMotion) return undefined;
    const loop = Animated.loop(
      Animated.sequence([
        Animated.timing(pulse, { toValue: 1, duration: 800, easing: Easing.inOut(Easing.quad), useNativeDriver: true }),
        Animated.timing(pulse, { toValue: 0.55, duration: 800, easing: Easing.inOut(Easing.quad), useNativeDriver: true }),
      ]),
    );
    loop.start();
    return () => loop.stop();
  }, [reduceMotion, pulse]);
  return <Animated.View style={[{ width, height, borderRadius: radius, backgroundColor: theme.skeleton, opacity: pulse }, style]} />;
}

/** Loading placeholder: skeleton lines, or a single card-shaped block. */
export function SkeletonBlock({ height = 120, lines = 0 }: { height?: number; lines?: number }) {
  const { theme } = useTheme();
  return (
    <View style={styles.wrap} accessibilityRole="progressbar" accessibilityLabel="Loading">
      {lines > 0 ? (
        Array.from({ length: lines }).map((_, i) => (
          <Skeleton key={i} width={`${90 - i * 12}%`} style={{ marginBottom: 10 }} />
        ))
      ) : (
        <View style={[styles.block, { height, backgroundColor: theme.card, borderColor: theme.border }]}>
          <Skeleton width="40%" height={14} />
          <Skeleton width="70%" height={10} style={{ marginTop: 10 }} />
        </View>
      )}
    </View>
  );
}

/** Dashboard-shaped skeleton: KPI tiles then two chart cards. */
export function DashboardSkeleton() {
  const { theme } = useTheme();
  const tile = { backgroundColor: theme.card, borderColor: theme.border };
  return (
    <View accessibilityRole="progressbar" accessibilityLabel="Loading">
      <View style={styles.tiles}>
        {[0, 1, 2, 3].map((i) => (
          <View key={i} style={[styles.tile, tile]}>
            <Skeleton width="55%" height={12} />
            <Skeleton width="35%" height={34} radius={8} style={{ marginTop: 14 }} />
          </View>
        ))}
      </View>
      <View style={styles.tiles}>
        {[0, 1].map((i) => (
          <View key={i} style={[styles.tile, styles.chartTile, tile]}>
            <Skeleton width="45%" height={16} />
            <Skeleton width="30%" height={10} style={{ marginTop: 8 }} />
            <Skeleton height={140} radius={10} style={{ marginTop: 18 }} />
          </View>
        ))}
      </View>
    </View>
  );
}

/** Empty state (spec 7.9). */
export function EmptyState({ title, hint }: { title: string; hint?: string }) {
  const { theme } = useTheme();
  return (
    <View style={styles.empty}>
      <View style={[styles.emptyIcon, { backgroundColor: theme.hover, borderColor: theme.border }]}>
        <View style={[styles.emptyDot, { backgroundColor: theme.borderStrong }]} />
      </View>
      <Text style={[styles.emptyTitle, { color: theme.text }]}>{title}</Text>
      {hint ? <Text style={[styles.emptyHint, { color: theme.textSoft }]}>{hint}</Text> : null}
    </View>
  );
}

/** Error state (spec 7.9) — message plus retry. */
export function ErrorState({ message, onRetry }: { message: string; onRetry?: () => void }) {
  const { t } = useTranslation();
  const { theme } = useTheme();
  return (
    <View style={styles.empty}>
      <Text style={[styles.emptyTitle, { color: theme.danger }]}>{t('common.error_generic')}</Text>
      <Text style={[styles.emptyHint, { color: theme.textSoft }]}>{message}</Text>
      {onRetry ? <NeuButton title={t('states.try_again')} variant="secondary" onPress={onRetry} /> : null}
    </View>
  );
}

/** Offline banner (spec 7.9) — shown when a fetch failed with a network error. */
export function OfflineBanner() {
  const { t } = useTranslation();
  const { resolved } = useTheme();
  const dark = resolved === 'dark';
  return (
    <View style={[styles.banner, dark ? { backgroundColor: '#4a3205', borderColor: '#7f5a12' } : null]}>
      <Text style={[styles.bannerText, dark ? { color: '#ffd27a' } : null]}>{t('states.offline_banner')}</Text>
    </View>
  );
}

const styles = StyleSheet.create({
  wrap: { marginBottom: 12 },
  block: { borderRadius: Radius.card, borderWidth: 1, padding: 20, justifyContent: 'center' },
  tiles: { flexDirection: 'row', flexWrap: 'wrap', gap: 12, marginBottom: 12 },
  tile: { flexGrow: 1, flexBasis: 200, minWidth: 150, borderRadius: Radius.tile, borderWidth: 1, padding: 16 },
  chartTile: { flexBasis: 320 },
  empty: { alignItems: 'center', paddingVertical: 40, paddingHorizontal: 24 },
  emptyIcon: { width: 56, height: 56, borderRadius: 28, borderWidth: 1, alignItems: 'center', justifyContent: 'center', marginBottom: 14 },
  emptyDot: { width: 20, height: 20, borderRadius: 10 },
  emptyTitle: { fontSize: FontSize.lg, fontFamily: Fonts.heading, marginBottom: 6, textAlign: 'center' },
  emptyHint: { fontSize: FontSize.sm, fontFamily: Fonts.body, textAlign: 'center', maxWidth: 360 },
  banner: {
    backgroundColor: '#fff5e0',
    borderWidth: 1,
    borderColor: '#f0d28f',
    borderRadius: Radius.control,
    padding: 10,
    marginBottom: 12,
  },
  bannerText: { color: '#7a4800', fontSize: FontSize.sm, fontFamily: Fonts.bodySemi, textAlign: 'center' },
});
