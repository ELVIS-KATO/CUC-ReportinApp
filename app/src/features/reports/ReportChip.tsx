import { Pressable, StyleSheet, Text } from 'react-native';

import { Colors, Fonts, Radius } from '../../constants/theme';
import { useReportsPalette } from './palette';

type Props = {
  label: string;
  onPress: () => void;
  /** Toggled-on chip (teal fill, light-blue edge). */
  selected?: boolean;
  /** Primary action chip (navy fill), e.g. Export Excel. */
  primary?: boolean;
  disabled?: boolean;
  accessibilityLabel?: string;
};

/** Pill button of the Reports toolbar (mockup `.chip`): 44px tall, 13px semibold. */
export function ReportChip({ label, onPress, selected, primary, disabled, accessibilityLabel }: Props) {
  const p = useReportsPalette();
  const filled = selected || primary;
  return (
    <Pressable
      accessibilityRole="button"
      accessibilityLabel={accessibilityLabel}
      accessibilityState={selected === undefined ? { disabled: !!disabled } : { selected, disabled: !!disabled }}
      disabled={disabled}
      onPress={onPress}
      style={({ pressed }) => [
        styles.chip,
        { backgroundColor: p.chipBg, borderColor: p.chipBorder },
        selected && { backgroundColor: Colors.teal, borderColor: p.dark ? '#6cc3e6' : Colors.teal },
        primary && { backgroundColor: p.dark ? p.theme.accent : Colors.navy, borderColor: p.dark ? p.theme.accent : Colors.navy },
        pressed && styles.pressed,
        disabled && styles.disabled,
      ]}
    >
      <Text style={[styles.text, { color: primary && p.dark ? '#061528' : filled ? Colors.white : p.theme.text }]} numberOfLines={1}>
        {label}
      </Text>
    </Pressable>
  );
}

const styles = StyleSheet.create({
  chip: {
    minHeight: 44,
    paddingHorizontal: 16,
    borderRadius: Radius.pill,
    borderWidth: 1,
    alignItems: 'center',
    justifyContent: 'center',
  },
  text: { fontSize: 13, fontFamily: Fonts.bodySemi },
  pressed: { opacity: 0.8 },
  disabled: { opacity: 0.45 },
});
