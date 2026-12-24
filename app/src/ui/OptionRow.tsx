import { Pressable, StyleSheet, Text, View } from 'react-native';

import { FontSize, Fonts, Radius } from '../constants/theme';
import { useTheme } from '../lib/theme';
import { Icon } from './Icon';

export const OPTION_ROW_HEIGHT = 48;

type Props = {
  label: string;
  hint?: string;
  selected: boolean;
  /** 'check' draws a checkbox (multi-select); 'radio' a trailing tick (single). */
  mode: 'check' | 'radio';
  /** Keyboard cursor row (combobox). */
  active?: boolean;
  disabled?: boolean;
  onPress: () => void;
  /** DOM id so the combobox input can point at it with aria-activedescendant. */
  nativeID?: string;
  /** Row of a combobox list box: role option with aria-selected (otherwise checkbox or button). */
  listbox?: boolean;
};

/** One option of a list box or select pane: 48 px tall, label, optional hint, check state. */
export function OptionRow({ label, hint, selected, mode, active, disabled, onPress, nativeID, listbox }: Props) {
  const { theme } = useTheme();
  return (
    <Pressable
      nativeID={nativeID}
      {...(listbox ? { role: 'option' as const } : null)}
      accessibilityRole={mode === 'check' ? 'checkbox' : 'button'}
      accessibilityLabel={hint ? `${label}, ${hint}` : label}
      accessibilityState={mode === 'check' ? { checked: selected, disabled: !!disabled } : { selected, disabled: !!disabled }}
      aria-selected={selected}
      disabled={disabled}
      onPress={onPress}
      style={({ hovered }: { hovered?: boolean }) => [
        styles.row,
        (active || hovered) && { backgroundColor: theme.hover },
        active && { borderLeftColor: theme.link },
        disabled && styles.dim,
      ]}
    >
      {mode === 'check' ? (
        <View style={[styles.box, { borderColor: selected ? theme.accent : theme.borderStrong, backgroundColor: selected ? theme.accent : theme.field }]}>
          {selected ? <Icon name="check" size={16} color={theme.onAccent} /> : null}
        </View>
      ) : null}
      <View style={styles.texts}>
        <Text style={[styles.label, { color: theme.text }, selected && mode === 'radio' && styles.bold]} numberOfLines={1}>{label}</Text>
        {hint ? <Text style={[styles.hint, { color: theme.textSoft }]} numberOfLines={1}>{hint}</Text> : null}
      </View>
      {mode === 'radio' && selected ? <Icon name="check" size={18} color={theme.link} /> : null}
    </Pressable>
  );
}

const styles = StyleSheet.create({
  row: { minHeight: OPTION_ROW_HEIGHT, flexDirection: 'row', alignItems: 'center', gap: 12, paddingHorizontal: 14, borderLeftWidth: 3, borderLeftColor: 'transparent', borderRadius: Radius.control },
  box: { width: 22, height: 22, borderRadius: 4, borderWidth: 1.5, alignItems: 'center', justifyContent: 'center' },
  texts: { flex: 1 },
  label: { fontSize: FontSize.base, fontFamily: Fonts.body },
  bold: { fontFamily: Fonts.bodySemi },
  hint: { fontSize: FontSize.xs, fontFamily: Fonts.body },
  dim: { opacity: 0.45 },
});
