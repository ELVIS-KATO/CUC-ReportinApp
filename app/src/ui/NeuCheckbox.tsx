import { Pressable, StyleSheet, Text, View } from 'react-native';

import { FontSize, Fonts, Spacing } from '../constants/theme';
import { useTheme } from '../lib/theme';

type Props = {
  label: string;
  value: boolean;
  onChange: (value: boolean) => void;
  disabled?: boolean;
  error?: string;
};

/** Neumorphic checkbox (spec 7.4): soft inset box, navy check, 44pt touch row. */
export function NeuCheckbox({ label, value, onChange, disabled, error }: Props) {
  const { theme } = useTheme();
  return (
    <View style={styles.wrap}>
      <Pressable
        accessibilityRole="checkbox"
        accessibilityState={{ checked: value, disabled: !!disabled }}
        disabled={disabled}
        onPress={() => onChange(!value)}
        style={styles.row}
      >
        <View style={[styles.box, { backgroundColor: theme.inputBg, borderColor: error ? theme.danger : theme.borderStrong }, value && { backgroundColor: theme.accent, borderColor: theme.accent }, disabled && styles.dim]}>
          {value ? <Text style={[styles.tick, { color: theme.card }]}>✓</Text> : null}
        </View>
        <Text style={[styles.label, { color: theme.text }]}>{label}</Text>
      </Pressable>
      {error ? <Text style={[styles.error, { color: theme.danger }]}>{error}</Text> : null}
    </View>
  );
}

const styles = StyleSheet.create({
  wrap: { marginBottom: Spacing(2) },
  row: { flexDirection: 'row', alignItems: 'center', minHeight: 44, gap: 12 },
  box: {
    width: 26,
    height: 26,
    borderRadius: 4,
    borderWidth: 1,
    alignItems: 'center',
    justifyContent: 'center',
  },
  tick: { fontSize: 16, fontWeight: '800', lineHeight: 20 },
  label: { fontSize: FontSize.base, fontFamily: Fonts.body, flex: 1 },
  error: { fontSize: FontSize.xs, marginTop: 2, fontFamily: Fonts.body },
  dim: { opacity: 0.5 },
});
