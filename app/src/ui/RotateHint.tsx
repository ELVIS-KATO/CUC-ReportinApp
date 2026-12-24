import { StyleSheet, Text, useWindowDimensions, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { FontSize, Fonts, Radius } from '../constants/theme';
import { shouldSuggestRotate } from '../lib/responsive';
import { useTheme } from '../lib/theme';
import { Icon } from './Icon';

/**
 * D30: shown above a landscape paper form on a phone held upright ("turn your phone sideways").
 * Renders nothing on tablets, PCs, in landscape, or for portrait forms. Use: `<RotateHint formOrientation="landscape" />`.
 */
export function RotateHint({ formOrientation }: { formOrientation: 'portrait' | 'landscape' }) {
  const { t } = useTranslation();
  const { theme } = useTheme();
  const { width, height } = useWindowDimensions();
  if (!shouldSuggestRotate(width, height, formOrientation)) return null;
  return (
    <View accessibilityRole="alert" style={[styles.box, { backgroundColor: theme.infoBg, borderColor: theme.border }]}>
      <Icon name="alert" size={20} color={theme.text} />
      <Text style={[styles.text, { color: theme.text }]}>{t('ui.rotate_hint')}</Text>
    </View>
  );
}

const styles = StyleSheet.create({
  box: { flexDirection: 'row', alignItems: 'center', gap: 10, padding: 12, borderRadius: Radius.control, borderWidth: 1, marginBottom: 12 },
  text: { flex: 1, fontFamily: Fonts.body, fontSize: FontSize.sm },
});
