import { useState } from 'react';
import { ActivityIndicator, Platform, Pressable, StyleSheet, Text, type ViewStyle } from 'react-native';

import { FontSize, Fonts, Radius } from '../constants/theme';
import { useTheme } from '../lib/theme';

type Props = {
  title: string;
  onPress: () => void;
  variant?: 'primary' | 'secondary' | 'danger' | 'ghost';
  disabled?: boolean;
  loading?: boolean;
};

/** OpenMRS O3 button: flat fill, 8px radius, >= 48px tall, visible focus ring on web. */
export function NeuButton({ title, onPress, variant = 'primary', disabled, loading }: Props) {
  const { theme } = useTheme();
  const [focused, setFocused] = useState(false);
  // The accent is navy on light and the light blue on dark, so the fill stays AA against the page.
  const primaryBg = theme.accent;
  const primaryFg = theme.onAccent;

  const palette = {
    primary: { bg: primaryBg, fg: primaryFg, border: primaryBg },
    secondary: { bg: theme.card, fg: theme.text, border: theme.borderStrong },
    ghost: { bg: 'transparent', fg: theme.link, border: 'transparent' },
    danger: { bg: theme.danger, fg: theme.onDanger, border: theme.danger },
  }[variant];

  const focusRing = (Platform.OS === 'web'
    ? { outlineStyle: 'solid', outlineWidth: focused ? 2 : 0, outlineColor: theme.link, outlineOffset: 2 }
    : null) as unknown as ViewStyle;

  return (
    <Pressable
      accessibilityRole="button"
      accessibilityState={{ disabled: !!(disabled || loading), busy: !!loading }}
      disabled={disabled || loading}
      onPress={onPress}
      onFocus={() => setFocused(true)}
      onBlur={() => setFocused(false)}
      style={({ pressed }) => [
        styles.base,
        { backgroundColor: palette.bg, borderColor: palette.border },
        focusRing,
        pressed && styles.pressed,
        (disabled || loading) && styles.disabled,
      ]}
    >
      {loading ? (
        <ActivityIndicator color={palette.fg} />
      ) : (
        <Text style={[styles.label, { color: palette.fg }]}>{title}</Text>
      )}
    </Pressable>
  );
}

const styles = StyleSheet.create({
  base: {
    minHeight: 48,
    borderRadius: Radius.control,
    borderWidth: 1,
    alignItems: 'center',
    justifyContent: 'center',
    paddingHorizontal: 20,
    marginVertical: 6,
  },
  pressed: { opacity: 0.86, transform: [{ scale: 0.99 }] },
  disabled: { opacity: 0.5 },
  label: { fontSize: FontSize.base, fontFamily: Fonts.bodySemi },
});
