import { Pressable, StyleSheet, Text, View } from 'react-native';

import { FontSize, Fonts, Radius } from '../constants/theme';
import { useTheme } from '../lib/theme';

export type Option = { value: string; label: string };

type Props = {
  options: Option[];
  value: string | null;
  onChange: (value: string) => void;
  disabled?: boolean;
  /** Accessible name of the group. */
  accessibilityLabel?: string;
  /** 'pills' (default) wrap onto lines; 'joined' is one bar of equal segments (2 to 4 short choices). */
  appearance?: 'pills' | 'joined';
  /** Touch target height; defaults to 44. Phones in the fill screen pass 48 (L115). */
  minHeight?: number;
};

/** Single-choice control: pills (yes/no, scope switch, small choices) or a joined bar. Touch targets are 44 px. */
export function SegmentedControl({ options, value, onChange, disabled, accessibilityLabel, appearance = 'pills', minHeight }: Props) {
  const { theme } = useTheme();
  const joined = appearance === 'joined';
  return (
    <View
      accessibilityRole="radiogroup"
      accessibilityLabel={accessibilityLabel}
      style={joined ? [styles.bar, { borderColor: theme.borderStrong }] : styles.row}
    >
      {options.map((option, i) => {
        const active = option.value === value;
        return (
          <Pressable
            key={option.value}
            accessibilityRole="radio"
            accessibilityState={{ checked: active, selected: active, disabled: !!disabled }}
            disabled={disabled}
            onPress={() => onChange(option.value)}
            style={[
              joined ? styles.segment : styles.pill,
              joined
                ? [i > 0 && { borderLeftWidth: 1, borderLeftColor: theme.borderStrong }, { backgroundColor: active ? theme.accent : theme.field }]
                : { backgroundColor: active ? theme.accent : theme.inputBg, borderColor: active ? theme.accent : theme.borderStrong },
              minHeight ? { minHeight } : null,
              disabled && styles.dim,
            ]}
          >
            <Text style={[styles.text, { color: active ? theme.onAccent : theme.text }]} numberOfLines={1}>{option.label}</Text>
          </Pressable>
        );
      })}
    </View>
  );
}

const styles = StyleSheet.create({
  row: { flexDirection: 'row', flexWrap: 'wrap', gap: 8 },
  bar: { flexDirection: 'row', borderWidth: 1, borderRadius: Radius.control, overflow: 'hidden', alignSelf: 'flex-start' },
  segment: { minHeight: 44, minWidth: 64, paddingHorizontal: 16, alignItems: 'center', justifyContent: 'center' },
  pill: {
    minHeight: 44,
    paddingHorizontal: 16,
    borderRadius: Radius.pill,
    borderWidth: 1,
    alignItems: 'center',
    justifyContent: 'center',
  },
  text: { fontFamily: Fonts.bodySemi, fontSize: FontSize.sm },
  dim: { opacity: 0.5 },
});
