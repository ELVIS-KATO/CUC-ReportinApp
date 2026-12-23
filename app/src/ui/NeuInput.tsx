import { useState } from 'react';
import { StyleSheet, Text, TextInput, View, type TextInputProps } from 'react-native';

import { FontSize, Fonts, Spacing } from '../constants/theme';
import { useTheme } from '../lib/theme';
import { errorStyle, fieldBox, helperStyle, labelStyle } from './field';

type Props = TextInputProps & {
  label: string;
  error?: string;
  /** Helper text under the field (hidden while an error is shown). */
  helper?: string;
  /** Alias of `helper`. */
  hint?: string;
};

/** OpenMRS O3 text input: label above, helper text, clear focus ring, error state. */
export function NeuInput({ label, error, helper: helperProp, hint, onFocus, onBlur, editable, ...inputProps }: Props) {
  const helper = helperProp ?? hint;
  const { theme } = useTheme();
  const [focused, setFocused] = useState(false);
  return (
    <View style={styles.wrap}>
      <Text style={labelStyle(theme)}>{label}</Text>
      <TextInput
        placeholderTextColor={theme.textSoft}
        accessibilityLabel={label}
        editable={editable}
        style={[fieldBox(theme, { focused, error: !!error, disabled: editable === false }), styles.input, { color: theme.text }]}
        onFocus={(e) => { setFocused(true); onFocus?.(e); }}
        onBlur={(e) => { setFocused(false); onBlur?.(e); }}
        {...inputProps}
      />
      {error ? <Text accessibilityRole="alert" style={errorStyle(theme)}>{error}</Text> : helper ? <Text style={helperStyle(theme)}>{helper}</Text> : null}
    </View>
  );
}

const styles = StyleSheet.create({
  wrap: { marginBottom: Spacing(4) },
  input: { fontSize: FontSize.base, fontFamily: Fonts.body },
});
