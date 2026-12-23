import { Pressable, StyleSheet, Text, View } from 'react-native';

import { FontSize, Fonts, Radius, Spacing } from '../constants/theme';
import { useTheme } from '../lib/theme';

type Props = {
  label: string;
  value: number;
  onChange: (value: number) => void;
  min?: number;
  max?: number;
  step?: number;
  disabled?: boolean;
};

/** +/- stepper control (spec 7.4) with inset value well. Touch targets ≥44pt. */
export function NeuStepper({ label, value, onChange, min = 0, max = 999, step = 1, disabled }: Props) {
  const { theme } = useTheme();
  const clamp = (n: number) => Math.max(min, Math.min(max, n));
  const button = (delta: number, glyph: string, a11y: string) => (
    <Pressable
      accessibilityRole="button"
      accessibilityLabel={a11y}
      accessibilityState={{ disabled: !!disabled }}
      disabled={disabled}
      onPress={() => onChange(clamp(value + delta))}
      style={[styles.button, { backgroundColor: theme.inputBg, borderColor: theme.borderStrong }, disabled && styles.dim]}
    >
      <Text style={[styles.glyph, { color: theme.text }]}>{glyph}</Text>
    </Pressable>
  );
  return (
    <View style={styles.wrap}>
      <Text style={[styles.label, { color: theme.textSoft }]}>{label}</Text>
      <View style={styles.row}>
        {button(-step, '−', 'decrease')}
        <View style={[styles.well, { backgroundColor: theme.inputBg, borderColor: theme.borderStrong }]}>
          <Text style={[styles.value, { color: theme.text }]}>{value}</Text>
        </View>
        {button(step, '+', 'increase')}
      </View>
    </View>
  );
}

const styles = StyleSheet.create({
  wrap: { marginBottom: Spacing(3) },
  label: { fontSize: FontSize.sm, fontFamily: Fonts.bodySemi, marginBottom: 6 },
  row: { flexDirection: 'row', alignItems: 'center', gap: 10 },
  button: {
    width: 44,
    height: 44,
    borderRadius: Radius.control,
    borderWidth: 1,
    alignItems: 'center',
    justifyContent: 'center',
  },
  glyph: { fontSize: 20, fontFamily: Fonts.bodySemi },
  well: {
    minWidth: 72,
    height: 44,
    borderRadius: Radius.control,
    borderWidth: 1,
    borderColor: 'rgba(0,51,101,0.18)',
    alignItems: 'center',
    justifyContent: 'center',
    paddingHorizontal: 12,
  },
  value: { fontSize: FontSize.lg, fontFamily: Fonts.bodySemi },
  dim: { opacity: 0.5 },
});
