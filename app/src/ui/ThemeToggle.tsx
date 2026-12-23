import { Pressable, StyleSheet, Text } from 'react-native';
import { useTranslation } from 'react-i18next';

import { FontSize, Fonts, Radius } from '../constants/theme';
import { useTheme } from '../lib/theme';
import type { ThemeMode } from '../lib/preferences';

const ORDER: ThemeMode[] = ['light', 'dark', 'system'];
const GLYPH: Record<ThemeMode, string> = { light: '☀', dark: '☾', system: '◐' };

/** Theme toggle (spec 7.7/7.8): cycles light → dark → system; persisted via preferences. */
export function ThemeToggle() {
  const { t } = useTranslation();
  const { mode, setMode, theme } = useTheme();
  const next = ORDER[(ORDER.indexOf(mode) + 1) % ORDER.length];
  return (
    <Pressable
      accessibilityRole="button"
      accessibilityLabel={`${t('profile.theme')}: ${t(`profile.theme_${mode}`)}`}
      onPress={() => setMode(next)}
      style={[styles.pill, { backgroundColor: theme.inputBg, borderColor: theme.glassBorder }]}
    >
      <Text style={[styles.glyph, { color: theme.text }]}>{GLYPH[mode]}</Text>
    </Pressable>
  );
}

const styles = StyleSheet.create({
  pill: {
    minWidth: 44,
    height: 44,
    borderRadius: Radius.control,
    borderWidth: 1,
    alignItems: 'center',
    justifyContent: 'center',
    paddingHorizontal: 10,
    marginLeft: 4,
  },
  glyph: { fontSize: FontSize.base, fontFamily: Fonts.body },
});
