import { useState, type ReactNode } from 'react';
import { StyleSheet, View, type StyleProp, type ViewStyle } from 'react-native';

import { useReduceTransparency } from '../hooks/use-reduce-transparency';
import { GLASS_BLUR_PX, glassMode, type GlassMode } from '../lib/glass';
import { useTheme } from '../lib/theme';
import { glassColors, type GlassLevel, type GlassTone } from './glass-style';

type Props = {
  children?: ReactNode;
  style?: StyleProp<ViewStyle>;
  level?: GlassLevel;
  tone?: GlassTone;
  /** Mark as app chrome: the print stylesheet hides it. */
  chrome?: boolean;
  testID?: string;
};

type WebBlur = { backdropFilter?: string; WebkitBackdropFilter?: string };

function supportsBackdropFilter(): boolean {
  if (typeof CSS === 'undefined' || typeof CSS.supports !== 'function') return false;
  return CSS.supports('backdrop-filter', 'blur(1px)') || CSS.supports('-webkit-backdrop-filter', 'blur(1px)');
}

export function useGlassMode(): GlassMode {
  const { liteLook } = useTheme();
  const reduceTransparency = useReduceTransparency();
  const [supported] = useState(supportsBackdropFilter);
  return glassMode({ platform: 'web', liteLook, reduceTransparency, backdropFilterSupported: supported });
}

/**
 * The one glass primitive (L26), web build: translucent fill plus CSS backdrop-filter only
 * when the browser supports it and the user has not asked for reduced transparency or lite
 * look; otherwise a solid surface. The print stylesheet (lib/print-css) turns it solid.
 */
export function GlassSurface({ children, style, level = 'card', tone = 'surface', chrome, testID }: Props) {
  const { theme } = useTheme();
  const mode = useGlassMode();
  const colors = glassColors(theme, level, tone, mode);
  const blur: WebBlur = mode === 'blur'
    ? { backdropFilter: `blur(${GLASS_BLUR_PX}px) saturate(1.4)`, WebkitBackdropFilter: `blur(${GLASS_BLUR_PX}px) saturate(1.4)` }
    : {};
  const attrs = { dataSet: { glass: '1', ...(chrome ? { chrome: '1' } : {}), ...(tone === 'rail' ? { rail: '1' } : {}) } };
  return (
    <View
      testID={testID}
      {...attrs}
      style={[styles.base, { borderColor: colors.borderColor, backgroundColor: colors.backgroundColor }, blur, style]}
    >
      {children}
    </View>
  );
}

const styles = StyleSheet.create({
  base: { borderWidth: StyleSheet.hairlineWidth },
});
