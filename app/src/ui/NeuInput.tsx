import { StyleSheet, Text, TextInput, View, type TextInputProps } from 'react-native';

import { Colors, FontSize, Fonts, Radius, Spacing } from '../constants/theme';
import { useTheme } from '../lib/theme';

type Props = TextInputProps & {
  label: string;
  error?: string;
  /** Helper text under the input, hidden while there is an error. */
  hint?: string;
};

/** Inset neumorphic input (spec 7.4) with visible border, label and error text. */
export function NeuInput({ label, error, hint, ...inputProps }: Props) {
  const { theme } = useTheme();
  return (
    <View style={styles.wrap}>
      <Text style={[styles.label, { color: theme.textSoft }]}>{label}</Text>
      <TextInput
        placeholderTextColor={theme.textSoft}
        style={[styles.input, { backgroundColor: theme.inputBg, color: theme.text }, error ? styles.inputError : null]}
        {...inputProps}
      />
      {error ? <Text style={styles.error}>{error}</Text> : hint ? <Text style={[styles.hint, { color: theme.textSoft }]}>{hint}</Text> : null}
    </View>
  );
}

const styles = StyleSheet.create({
  wrap: { marginBottom: Spacing(3) },
  label: {
    fontSize: FontSize.sm,
    fontFamily: Fonts.bodySemi,
    marginBottom: 6,
  },
  input: {
    minHeight: 48,
    borderRadius: Radius.control,
    borderWidth: 1,
    borderColor: 'rgba(0, 51, 101, 0.18)',
    paddingHorizontal: 16,
    fontSize: FontSize.base,
    fontFamily: Fonts.body,
  },
  inputError: { borderColor: Colors.danger },
  hint: { fontSize: FontSize.xs, marginTop: 4, fontFamily: Fonts.body },
  error: { color: Colors.danger, fontSize: FontSize.xs, marginTop: 4, fontFamily: Fonts.body },
});
