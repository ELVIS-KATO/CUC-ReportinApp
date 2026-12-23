import { StyleSheet, View } from 'react-native';

import { Colors } from '../constants/theme';
import { useTheme } from '../lib/theme';

/** Completeness bar (spec 7.7 ProgressBar). */
/** `color`/`trackColor` override the default teal-to-green fill (e.g. roster progress). */
export function ProgressBar({ pct, height = 8, color, trackColor }: { pct: number; height?: number; color?: string; trackColor?: string }) {
  const { theme } = useTheme();
  const clamped = Math.max(0, Math.min(100, pct));
  return (
    <View style={[styles.track, { height, borderRadius: height / 2 }, { backgroundColor: trackColor ?? theme.skeleton }]}>
      <View
        style={[
          styles.fill,
          { height, borderRadius: height / 2, width: `${clamped}%`, backgroundColor: color ?? (clamped >= 100 ? Colors.success : theme.link) },
        ]}
      />
    </View>
  );
}

const styles = StyleSheet.create({
  track: { overflow: 'hidden', width: '100%' },
  fill: { backgroundColor: Colors.teal },
});
