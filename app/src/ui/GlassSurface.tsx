import { useState, type ReactNode } from 'react';
import { Platform, StyleSheet, View, type StyleProp, type ViewStyle } from 'react-native';
import { GlassView, isGlassEffectAPIAvailable, isLiquidGlassAvailable } from 'expo-glass-effect';

import { useReduceTransparency } from '../hooks/use-reduce-transparency';
import { glassMode, type GlassMode, type GlassPlatform } from '../lib/glass';
import { useTheme } from '../lib/theme';
import { glassColors, type GlassLevel, type GlassTone } from './glass-style';

type Props = {
  children?: ReactNode;
  style?: StyleProp<ViewStyle>;
  level?: GlassLevel;
  tone?: GlassTone;
  /** Mark as app chrome (hidden when printing). Web only. */
  chrome?: boolean;
  testID?: string;
};

function platform(): GlassPlatform {
  return Platform.OS === 'ios' ? 'ios' : Platform.OS === 'android' ? 'android' : 'web';
}

/** What the surface will actually draw, for callers that need to know (gallery, tests). */
export function useGlassMode(): GlassMode {
  const { liteLook } = useTheme();
  const reduceTransparency = useReduceTransparency();
  // isLiquidGlassAvailable reads a native constant; compute once per mount.
  const [nativeAvailable] = useState(() => Platform.OS === 'ios' && isGlassEffectAPIAvailable() && isLiquidGlassAvailable());
  return glassMode({ platform: platform(), liteLook, reduceTransparency, nativeGlassAvailable: nativeAvailable, glassApiAvailable: nativeAvailable });
}

/**
 * The one glass primitive (L26). iOS: expo-glass-effect where the OS has it. Android and
 * every fallback: a solid tinted surface. Use it for bars, sidebar, sheets, dialogs and
 * dashboard cards only; never on inputs, table cells or form section panels (L27).
 */
export function GlassSurface({ children, style, level = 'card', tone = 'surface', testID }: Props) {
  const { theme, resolved } = useTheme();
  const mode = useGlassMode();
  const colors = glassColors(theme, level, tone, mode);
  const base: StyleProp<ViewStyle> = [styles.base, { borderColor: colors.borderColor }, style];
  if (mode === 'native') {
    return (
      <GlassView
        testID={testID}
        glassEffectStyle="regular"
        colorScheme={resolved}
        tintColor={colors.backgroundColor}
        style={base}
      >
        {children}
      </GlassView>
    );
  }
  return (
    <View testID={testID} style={[base, { backgroundColor: colors.backgroundColor }]}>
      {children}
    </View>
  );
}

const styles = StyleSheet.create({
  base: { borderWidth: StyleSheet.hairlineWidth },
});
