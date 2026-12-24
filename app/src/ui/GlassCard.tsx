import type { ReactNode } from 'react';
import { StyleSheet, View, type StyleProp, type ViewStyle } from 'react-native';

import { Radius, elevation } from '../constants/theme';
import { useTheme } from '../lib/theme';
import { GlassSurface } from './GlassSurface';

/**
 * Card container. Solid surface by default, 1px hairline border and a soft resting shadow
 * (OpenMRS/Carbon look, D16/D58). Keeps its historical name so every screen that already
 * wraps content in it picks up the redesign. Text on it always sits on an opaque fill, so
 * contrast is AA in both themes. Pass `glass` only for dashboard cards (L26): form section
 * panels, inputs and table cells stay solid (L27).
 */
export function GlassCard({ children, style, glass }: { children: ReactNode; style?: StyleProp<ViewStyle>; glass?: boolean }) {
  const { theme } = useTheme();
  if (glass) {
    return (
      <GlassSurface level="card" style={[styles.card, elevation(theme, 1), style]}>
        {children}
      </GlassSurface>
    );
  }
  return (
    <View style={[styles.card, elevation(theme, 1), { backgroundColor: theme.surface1, borderColor: theme.border }, style]}>
      {children}
    </View>
  );
}

export const Card = GlassCard;

const styles = StyleSheet.create({
  card: {
    borderRadius: Radius.card,
    borderWidth: 1,
    padding: 20,
    overflow: 'hidden',
  },
});
