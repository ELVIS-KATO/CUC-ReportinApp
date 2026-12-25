import { ActivityIndicator, Pressable, StyleSheet, Text, View } from 'react-native';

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
  /** Longest the title runs, in lines; longer text is cut with an ellipsis. Default: no limit. */
  maxLines?: number;
  /** A mark kept beside the title and never cut (a chevron), hidden from screen readers. */
  trailing?: string;
  testID?: string;
};

/** Flat rectangular button (O3): primary, secondary, danger, ghost; sizes; loading and disabled states. Focus ring comes from the global :focus-visible rule. */
export function NeuButton({ title, onPress, variant = 'primary', disabled, loading, size = 'md', fullWidth, accessibilityLabel, maxLines, trailing, testID }: Props) {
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
        <View style={styles.content}>
          <Text style={[styles.label, styles.title, { color: palette.fg }]} numberOfLines={maxLines} ellipsizeMode="tail">{title}</Text>
          {trailing ? <Text accessible={false} importantForAccessibility="no" style={[styles.label, { color: palette.fg }]}>{trailing}</Text> : null}
        </View>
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
  content: { flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 6, maxWidth: '100%' },
  title: { flexShrink: 1, textAlign: 'center' },
  label: { fontSize: FontSize.base, fontFamily: Fonts.bodySemi },
});
