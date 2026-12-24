import { ActivityIndicator, Pressable, StyleSheet, Text } from 'react-native';

import { FontSize, Fonts, Radius } from '../constants/theme';
import { useTheme } from '../lib/theme';

type Props = {
  title: string;
  onPress: () => void;
  variant?: 'primary' | 'secondary' | 'danger' | 'ghost';
  disabled?: boolean;
  loading?: boolean;
  /** sm and md are 44 px and 48 px tall (touch targets), lg is 56 px. */
  size?: 'sm' | 'md' | 'lg';
  /** Stretch to the full width of the parent. */
  fullWidth?: boolean;
  accessibilityLabel?: string;
  testID?: string;
};

/** Flat rectangular button (O3): primary, secondary, danger, ghost; sizes; loading and disabled states. Focus ring comes from the global :focus-visible rule. */
export function NeuButton({ title, onPress, variant = 'primary', disabled, loading, size = 'md', fullWidth, accessibilityLabel, testID }: Props) {
  const { theme } = useTheme();
  // The accent is navy on light and the light blue on dark, so the fill stays AA against the page.
  const primaryBg = theme.accent;
  const primaryFg = theme.onAccent;

  const palette = {
    primary: { bg: primaryBg, fg: primaryFg, border: primaryBg },
    secondary: { bg: theme.card, fg: theme.text, border: theme.borderStrong },
    ghost: { bg: 'transparent', fg: theme.link, border: 'transparent' },
    danger: { bg: theme.danger, fg: theme.onDanger, border: theme.danger },
  }[variant];

  return (
    <Pressable
      accessibilityRole="button"
      accessibilityLabel={accessibilityLabel ?? title}
      testID={testID}
      accessibilityState={{ disabled: !!(disabled || loading), busy: !!loading }}
      disabled={disabled || loading}
      onPress={onPress}
      style={({ pressed }) => [
        styles.base,
        { backgroundColor: palette.bg, borderColor: palette.border },
        { minHeight: SIZE[size] },
        fullWidth && styles.full,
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

const SIZE = { sm: 44, md: 48, lg: 56 } as const;

const styles = StyleSheet.create({
  full: { alignSelf: 'stretch' },
  base: {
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
