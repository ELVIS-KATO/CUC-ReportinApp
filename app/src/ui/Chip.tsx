import { Pressable, StyleSheet, Text } from 'react-native';

import { FontSize, Fonts, Radius } from '../constants/theme';
import { useTheme } from '../lib/theme';

/** Selectable pill (zone/district pickers, audience choices). 44px touch target; selected state is filled and announced. */
export function Chip({ label, selected, onPress }: { label: string; selected?: boolean; onPress: () => void }) {
  const { theme } = useTheme();
  return (
    <Pressable
      accessibilityRole="button"
      accessibilityState={{ selected: !!selected }}
      onPress={onPress}
      style={({ pressed }) => [
        styles.chip,
        { borderColor: selected ? theme.accent : theme.borderStrong, backgroundColor: selected ? theme.accent : theme.card },
        pressed && { opacity: 0.85 },
      ]}
    >
      <Text style={[styles.text, { color: selected ? theme.card : theme.text }]} numberOfLines={1}>{label}</Text>
    </Pressable>
  );
}

const styles = StyleSheet.create({
  chip: { minHeight: 44, paddingHorizontal: 14, borderRadius: Radius.pill, borderWidth: 1, justifyContent: 'center' },
  text: { fontSize: FontSize.sm, fontFamily: Fonts.bodySemi },
});
