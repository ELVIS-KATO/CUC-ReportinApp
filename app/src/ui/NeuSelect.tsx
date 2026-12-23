import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { Modal, Pressable, ScrollView, StyleSheet, Text, View, type StyleProp, type ViewStyle } from 'react-native';

import { FontSize, Fonts, Radius, Spacing } from '../constants/theme';
import { errorStyle, fieldBox, helperStyle, labelStyle } from './field';
import { useTheme } from '../lib/theme';
import type { Option } from './SegmentedControl';

type Props = {
  label: string;
  value: string | null;
  options: Option[];
  onChange: (value: string) => void;
  placeholder?: string;
  error?: string;
  helper?: string;
  disabled?: boolean;
  /** Outer container style (e.g. flex sizing inside a filter bar). */
  style?: StyleProp<ViewStyle>;
};

/** Inset dropdown (spec 7.4) — a field-looking control opening a glass option sheet. */
export function NeuSelect({ label, value, options, onChange, placeholder = '—', error, helper, disabled, style }: Props) {
  const { theme } = useTheme();
  const { t } = useTranslation();
  const [open, setOpen] = useState(false);
  const [focused, setFocused] = useState(false);
  const selected = options.find((o) => o.value === value);
  return (
    <View style={[styles.wrap, style]}>
      <Text style={labelStyle(theme)}>{label}</Text>
      <Pressable
        accessibilityRole="button"
        accessibilityState={{ disabled: !!disabled, expanded: open }}
        disabled={disabled}
        onPress={() => setOpen(true)}
        onFocus={() => setFocused(true)}
        onBlur={() => setFocused(false)}
        style={[fieldBox(theme, { focused, error: !!error, disabled }), styles.field]}
      >
        <Text style={[styles.value, { color: selected ? theme.text : theme.textSoft }]} numberOfLines={1}>{selected?.label ?? placeholder}</Text>
        <Text style={[styles.chevron, { color: theme.textSoft }]}>▾</Text>
      </Pressable>
      {error ? <Text accessibilityRole="alert" style={errorStyle(theme)}>{error}</Text> : helper ? <Text style={helperStyle(theme)}>{helper}</Text> : null}
      <Modal visible={open} transparent animationType="fade" onRequestClose={() => setOpen(false)}>
        {/* The backdrop click-catcher is a sibling behind the sheet, never its parent:
            option Pressables inside it rendered invalid <button>-in-<button> on web. */}
        <View style={styles.backdrop}>
          <Pressable
            style={StyleSheet.absoluteFill}
            onPress={() => setOpen(false)}
            accessibilityRole="button"
            accessibilityLabel={t('common.close')}
          />
          <View
            style={[styles.sheet, { backgroundColor: theme.card, borderColor: theme.border }]}
            onStartShouldSetResponder={() => true}
          >
            <ScrollView style={styles.optionList} keyboardShouldPersistTaps="handled">
              {options.map((option) => {
                const active = option.value === value;
                return (
                  <Pressable
                    key={option.value}
                    accessibilityRole="button"
                    onPress={() => {
                      onChange(option.value);
                      setOpen(false);
                    }}
                    style={[styles.option, active && { backgroundColor: theme.accent }]}
                  >
                    <Text style={[styles.optionText, { color: active ? theme.card : theme.text }]}>{option.label}</Text>
                  </Pressable>
                );
              })}
            </ScrollView>
          </View>
        </View>
      </Modal>
    </View>
  );
}

const styles = StyleSheet.create({
  wrap: { marginBottom: Spacing(4) },
  field: {
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'space-between',
  },
  value: { fontSize: FontSize.base, fontFamily: Fonts.body, flex: 1 },
  chevron: { fontSize: FontSize.base, marginLeft: 8 },
  backdrop: { flex: 1, backgroundColor: 'rgba(11,31,51,0.4)', justifyContent: 'flex-end' },
  sheet: {
    borderTopLeftRadius: Radius.card,
    borderTopRightRadius: Radius.card,
    borderWidth: 1,
    maxHeight: '60%',
    padding: 12,
    zIndex: 1,
    elevation: 4,
  },
  optionList: { flexGrow: 0 },
  option: { minHeight: 48, justifyContent: 'center', paddingHorizontal: 16, borderRadius: Radius.control },
  optionText: { fontSize: FontSize.base, fontFamily: Fonts.body },
});
