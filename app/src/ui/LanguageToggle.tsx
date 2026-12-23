import { Pressable, StyleSheet, Text } from 'react-native';
import { useTranslation } from 'react-i18next';

import { Colors, FontSize, Fonts, Radius } from '../constants/theme';
import { useAuth } from '../lib/auth';
import { pushPreferences, setLocalPreferences, type AppLanguage } from '../lib/preferences';
import { useTheme } from '../lib/theme';

const LABELS: Record<AppLanguage, string> = { en: 'EN', lg: 'LG' };

/**
 * Language toggle (spec 7.7/7.8): flips English ↔ Luganda. Persists locally
 * always, and to the account via PATCH me/preferences once signed in.
 */
export function LanguageToggle() {
  const { i18n } = useTranslation();
  const { user } = useAuth();
  const { theme } = useTheme();
  const current: AppLanguage = i18n.language === 'lg' ? 'lg' : 'en';
  const next: AppLanguage = current === 'en' ? 'lg' : 'en';

  const flip = async () => {
    await i18n.changeLanguage(next);
    void setLocalPreferences({ language: next });
    if (user) void pushPreferences({ language: next }).catch(() => undefined);
  };

  return (
    <Pressable
      accessibilityRole="button"
      accessibilityLabel={`Language: ${current === 'en' ? 'English' : 'Luganda'}. Switch to ${next === 'en' ? 'English' : 'Luganda'}`}
      onPress={() => void flip()}
      style={[styles.pill, { backgroundColor: theme.inputBg, borderColor: theme.glassBorder }]}
    >
      <Text style={[styles.text, { color: theme.text }]}>{LABELS[current]}</Text>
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
  text: { fontFamily: Fonts.bodySemi, fontSize: FontSize.xs, color: Colors.navy },
});
