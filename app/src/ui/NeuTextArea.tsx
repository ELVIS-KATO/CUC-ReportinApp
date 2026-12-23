import { useState } from 'react';
import { StyleSheet, Text, TextInput, View, type TextInputProps } from 'react-native';

import { FontSize, Fonts, Spacing } from '../constants/theme';
import { useTheme } from '../lib/theme';
import { errorStyle, fieldBox, helperStyle, labelStyle } from './field';

type Props = TextInputProps & {
  label: string;
  error?: string;
  helper?: string;
};

/** Multi-line O3 input: same label, helper, focus and error affordances as NeuInput. */
export function NeuTextArea({ label, error, helper, onFocus, onBlur, ...inputProps }: Props) {
  const { theme } = useTheme();
  const [focused, setFocused] = useState(false);
  return (
    <View style={styles.wrap}>
      <Text style={labelStyle(theme)}>{label}</Text>
      <TextInput
        multiline
        placeholderTextColor={theme.textSoft}
        accessibilityLabel={label}
        style={[fieldBox(theme, { focused, error: !!error }), styles.input, { color: theme.text }]}
        textAlignVertical="top"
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
  input: { minHeight: 110, paddingVertical: 12, fontSize: FontSize.base, fontFamily: Fonts.body },
});
