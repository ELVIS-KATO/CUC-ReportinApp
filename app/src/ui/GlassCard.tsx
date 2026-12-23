import type { ReactNode } from 'react';
import { StyleSheet, View, type StyleProp, type ViewStyle } from 'react-native';

import { Radius, elevation } from '../constants/theme';
import { useTheme } from '../lib/theme';

/**
 * Card container. Solid surface, 1px hairline border and a soft resting shadow
 * (OpenMRS/Carbon look, D16/D58). Keeps its historical name so every screen that
 * already wraps content in it picks up the redesign. Text on it always sits on an
 * opaque fill, so contrast is AA in both themes.
 */
export function GlassCard({ children, style }: { children: ReactNode; style?: StyleProp<ViewStyle> }) {
  const { theme } = useTheme();
  return (
    <View style={[styles.card, elevation(theme, 1), { backgroundColor: theme.card, borderColor: theme.border }, style]}>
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
