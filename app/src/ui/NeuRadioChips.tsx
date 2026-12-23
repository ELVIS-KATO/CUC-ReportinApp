import { Pressable, StyleSheet, Text, View } from 'react-native';

import { FontSize, Fonts, Radius, Spacing } from '../constants/theme';
import { useTheme } from '../lib/theme';
import type { Option } from './SegmentedControl';

type Props = {
  label?: string;
  options: Option[];
  value: string | null;
  onChange: (value: string) => void;
  disabled?: boolean;
  error?: string;
};

/** Radio chips (spec 7.4): soft inset chips for single-choice fields. */
export function NeuRadioChips({ label, options, value, onChange, disabled, error }: Props) {
  const { theme } = useTheme();
  return (
    <View style={styles.wrap}>
      {label ? <Text style={[styles.label, { color: theme.text }]}>{label}</Text> : null}
      <View style={styles.row} accessibilityRole="radiogroup">
        {options.map((option) => {
          const active = option.value === value;
          return (
            <Pressable
              key={option.value}
              accessibilityRole="radio"
              accessibilityState={{ checked: active, disabled: !!disabled }}
              disabled={disabled}
              onPress={() => onChange(option.value)}
              style={[styles.chip, { backgroundColor: theme.inputBg, borderColor: active ? theme.accent : theme.borderStrong }, disabled && styles.dim]}
            >
              <View style={[styles.dot, { borderColor: theme.borderStrong }, active && { borderColor: theme.accent, backgroundColor: theme.accent }]} />
              <Text style={[styles.text, { color: theme.text }]}>{option.label}</Text>
            </Pressable>
          );
        })}
      </View>
      {error ? <Text style={[styles.error, { color: theme.danger }]}>{error}</Text> : null}
    </View>
  );
}

const styles = StyleSheet.create({
  wrap: { marginBottom: Spacing(3) },
  label: { fontSize: FontSize.sm, fontFamily: Fonts.bodySemi, marginBottom: 6 },
  row: { flexDirection: 'row', flexWrap: 'wrap', gap: 8 },
  chip: {
    minHeight: 44,
    flexDirection: 'row',
    alignItems: 'center',
    gap: 8,
    paddingHorizontal: 14,
    borderRadius: Radius.control,
    borderWidth: 1,
  },
  dot: {
    width: 14,
    height: 14,
    borderRadius: 7,
    borderWidth: 2,
  },
  text: { fontSize: FontSize.sm, fontFamily: Fonts.bodySemi },
  error: { fontSize: FontSize.xs, marginTop: 4, fontFamily: Fonts.body },
  dim: { opacity: 0.5 },
});
