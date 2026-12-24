import { useState } from 'react';
import { StyleSheet, Text, TextInput, View, type TextInputProps } from 'react-native';

import { FontSize, Fonts, Spacing } from '../constants/theme';
import { useTheme } from '../lib/theme';
import { FIELD_INPUT_PROPS, FIELD_PROPS, fieldBox, labelStyle } from './field';
import { FieldMessage } from './FieldMessage';

export type InputVariant = 'text' | 'number' | 'money' | 'multiline';

type Props = TextInputProps & {
  label: string;
  /** Keeps the label for screen readers but does not draw it (a column header already names the field). */
  hideLabel?: boolean;
  error?: string;
  /** Helper text under the field (hidden while an error is shown). */
  helper?: string;
  /** Alias of `helper`. */
  hint?: string;
  /**
   * text (default), number (digits), money (decimal, right-aligned, optional currency prefix)
   * or multiline. Set `keyboardType` yourself to override the one the variant picks.
   */
  variant?: InputVariant;
  /** Currency symbol or code shown before a money amount (from settings, never hard-coded). */
  currency?: string;
};

const KEYBOARD: Record<InputVariant, TextInputProps['keyboardType']> = {
  text: 'default',
  number: 'number-pad',
  money: 'decimal-pad',
  multiline: 'default',
};

/** Underline text input (L25): label above, filled field, bottom border that thickens on focus, helper, error with icon. */
export function NeuInput({ label, hideLabel, error, helper: helperProp, hint, variant = 'text', currency, onFocus, onBlur, editable, style, ...inputProps }: Props) {
  const helper = helperProp ?? hint;
  const { theme } = useTheme();
  const [focused, setFocused] = useState(false);
  const multiline = variant === 'multiline';
  const numeric = variant === 'number' || variant === 'money';
  const box = fieldBox(theme, { focused, error: !!error, disabled: editable === false });
  return (
    <View style={styles.wrap}>
      {hideLabel ? null : <Text style={labelStyle(theme)}>{label}</Text>}
      <View {...FIELD_PROPS} style={[box, styles.row, multiline && styles.rowMulti]}>
        {variant === 'money' && currency ? <Text style={[styles.prefix, { color: theme.textSoft }]}>{currency}</Text> : null}
        <TextInput
          {...FIELD_INPUT_PROPS}
          placeholderTextColor={theme.textSoft}
          accessibilityLabel={label}
          accessibilityState={{ disabled: editable === false }}
          editable={editable}
          multiline={multiline}
          textAlignVertical={multiline ? 'top' : 'center'}
          keyboardType={KEYBOARD[variant]}
          style={[styles.input, multiline && styles.inputMulti, numeric && styles.numeric, { color: theme.text }, style]}
          onFocus={(e) => { setFocused(true); onFocus?.(e); }}
          onBlur={(e) => { setFocused(false); onBlur?.(e); }}
          {...inputProps}
        />
      </View>
      <FieldMessage error={error} helper={helper} />
    </View>
  );
}

const styles = StyleSheet.create({
  wrap: { marginBottom: Spacing(4) },
  row: { flexDirection: 'row', alignItems: 'center', paddingHorizontal: 14 },
  rowMulti: { alignItems: 'flex-start', minHeight: 110 },
  input: { flex: 1, minWidth: 0, minHeight: 46, paddingHorizontal: 0, fontSize: FontSize.base, fontFamily: Fonts.body },
  inputMulti: { minHeight: 106, paddingVertical: 12 },
  numeric: { textAlign: 'right' },
  prefix: { fontSize: FontSize.base, fontFamily: Fonts.bodySemi, marginRight: 8 },
});
