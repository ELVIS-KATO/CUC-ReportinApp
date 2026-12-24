import { StyleSheet, Text, View } from 'react-native';

import { useTheme } from '../lib/theme';
import { errorStyle, helperStyle } from './field';
import { Icon } from './Icon';

/** The line under a field: the error (red, with an icon, announced as an alert) or else the helper text. */
export function FieldMessage({ error, helper }: { error?: string; helper?: string }) {
  const { theme } = useTheme();
  if (error) {
    return (
      <View style={styles.row} accessibilityRole="alert" accessibilityLiveRegion="polite">
        <Icon name="alert" size={16} color={theme.danger} />
        <Text style={[errorStyle(theme), styles.text]}>{error}</Text>
      </View>
    );
  }
  return helper ? <Text style={helperStyle(theme)}>{helper}</Text> : null;
}

const styles = StyleSheet.create({
  row: { flexDirection: 'row', alignItems: 'flex-start', gap: 6, marginTop: 4 },
  text: { marginTop: 0, flex: 1 },
});
