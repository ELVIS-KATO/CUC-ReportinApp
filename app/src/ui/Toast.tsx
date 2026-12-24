import { useEffect } from 'react';
import { Pressable, StyleSheet, Text } from 'react-native';
import Animated from 'react-native-reanimated';

import { FontSize, Fonts, Radius, elevation } from '../constants/theme';
import { useMotion } from '../hooks/use-motion';
import { useTheme } from '../lib/theme';

type Props = {
  visible: boolean;
  message: string;
  kind?: 'info' | 'success' | 'error';
  onHide?: () => void;
  /** Auto-hide delay, ms. 0 = manual dismiss only. */
  duration?: number;
};

/** Glass toast (spec 7.3/7.7) — transient status line above content. */
export function Toast({ visible, message, kind = 'info', onHide, duration = 3500 }: Props) {
  const { theme } = useTheme();
  const motion = useMotion();
  const dot = { info: theme.accent, success: theme.good, error: theme.danger }[kind];

  useEffect(() => {
    if (!visible || !duration || !onHide) return undefined;
    const timer = setTimeout(onHide, duration);
    return () => clearTimeout(timer);
  }, [visible, duration, onHide]);

  if (!visible) return null;
  return (
    <Animated.View entering={motion.toast.entering} exiting={motion.toast.exiting} style={styles.anchor}>
      <Pressable
        accessibilityRole="alert"
        accessibilityLiveRegion="polite"
        onPress={onHide}
        style={[styles.toast, elevation(theme, 2), { backgroundColor: theme.surface3, borderColor: theme.border }]}
      >
        <Text style={[styles.dot, { color: dot }]}>●</Text>
        <Text style={[styles.text, { color: theme.text }]}>{message}</Text>
      </Pressable>
    </Animated.View>
  );
}

const styles = StyleSheet.create({
  anchor: { position: 'absolute', bottom: 24, left: 0, right: 0, alignItems: 'center', zIndex: 50, pointerEvents: 'box-none' },
  toast: {
    minHeight: 44,
    flexDirection: 'row',
    alignItems: 'center',
    gap: 8,
    borderRadius: Radius.pill,
    borderWidth: 1,
    paddingHorizontal: 18,
    paddingVertical: 10,
  },
  dot: { fontSize: 10 },
  text: { fontSize: FontSize.sm, fontFamily: Fonts.bodySemi },
});
