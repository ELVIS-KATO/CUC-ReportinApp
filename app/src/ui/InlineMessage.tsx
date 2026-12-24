import { StyleSheet, Text } from 'react-native';

import { Fonts } from '../constants/theme';
import { useTheme } from '../lib/theme';

/** Short success or error line under a form or action; colours come from the theme (AA in both). */
export function InlineMessage({ kind, children }: { kind: 'ok' | 'error'; children: string }) {
  const { theme } = useTheme();
  return (
    <Text
      accessibilityRole={kind === 'error' ? 'alert' : undefined}
      accessibilityLiveRegion="polite"
      style={[styles.text, { color: kind === 'ok' ? theme.good : theme.danger }]}
    >
      {children}
    </Text>
  );
}

const styles = StyleSheet.create({ text: { fontFamily: Fonts.bodySemi, marginTop: 8 } });
