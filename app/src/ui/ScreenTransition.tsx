import { useLayoutEffect, type ReactNode } from 'react';
import { StyleSheet } from 'react-native';
import Animated, { useAnimatedStyle, useSharedValue, withTiming } from 'react-native-reanimated';

import { useMotion } from '../hooks/use-motion';

/**
 * Fades the screen in when `routeKey` changes (L28: screen changes 200 ms; none with reduce
 * motion). It does not remount the children, so screen state and scroll position survive.
 */
export function ScreenTransition({ routeKey, children }: { routeKey: string; children: ReactNode }) {
  const motion = useMotion();
  const duration = motion.ms('screen');
  const progress = useSharedValue(1);

  useLayoutEffect(() => {
    if (duration === 0) {
      progress.set(1);
      return;
    }
    progress.set(0);
    progress.set(withTiming(1, { duration }));
  }, [routeKey, duration, progress]);

  const style = useAnimatedStyle(() => ({
    opacity: progress.get(),
    transform: [{ translateY: (1 - progress.get()) * 8 }],
  }));

  return <Animated.View style={[styles.fill, style]}>{children}</Animated.View>;
}

const styles = StyleSheet.create({ fill: { flex: 1 } });
