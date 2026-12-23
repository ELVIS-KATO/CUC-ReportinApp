import { Pressable, StyleSheet, Text } from 'react-native';

import { FontSize, Fonts, Radius } from '../constants/theme';
import { useTheme } from '../lib/theme';
import { Icon } from './Icon';

/** Dropdown-style filter button (label + chevron) used in filter rows above dashboards and lists. */
export function FilterChip({ label, accessibilityLabel, onPress }: { label: string; accessibilityLabel?: string; onPress: () => void }) {
  const { theme } = useTheme();
  return (
    <Pressable
      accessibilityRole="button"
      accessibilityLabel={accessibilityLabel ?? label}
      onPress={onPress}
      style={({ pressed }) => [styles.chip, { backgroundColor: theme.card, borderColor: theme.borderStrong }, pressed && { backgroundColor: theme.hover }]}
    >
      <Text style={[styles.text, { color: theme.text }]} numberOfLines={1}>{label}</Text>
      <Icon name="chevron-down" size={16} color={theme.textSoft} />
    </Pressable>
  );
}

const styles = StyleSheet.create({
  chip: { minHeight: 44, flexDirection: 'row', alignItems: 'center', gap: 10, paddingHorizontal: 14, borderRadius: Radius.control, borderWidth: 1 },
  text: { fontSize: FontSize.sm, fontFamily: Fonts.bodySemi, flexShrink: 1 },
});
