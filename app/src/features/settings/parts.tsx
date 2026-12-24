import { router, usePathname } from 'expo-router';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { FontSize, Fonts, Radius } from '../../constants/theme';
import { useTheme } from '../../lib/theme';
import { useAuth } from '../../lib/auth';

/** Switches between the three settings screens (Settings, Translations, Terminology). */
export function SettingsNav() {
  const { t } = useTranslation();
  const { theme } = useTheme();
  const pathname = usePathname();
  const { can } = useAuth();
  if (!can('settings.manage')) return null;
  const tabs = [
    { href: '/(app)/admin/settings', match: '/admin/settings', label: t('settings.nav_settings') },
    { href: '/(app)/admin/translations', match: '/admin/translations', label: t('settings.nav_translations') },
    { href: '/(app)/admin/terminology', match: '/admin/terminology', label: t('settings.nav_terminology') },
  ];
  return (
    <View style={styles.row} accessibilityRole="tablist">
      {tabs.map((tab) => {
        const active = pathname.endsWith(tab.match);
        return (
          <Pressable
            key={tab.match}
            accessibilityRole="tab"
            accessibilityState={{ selected: active }}
            onPress={() => { if (!active) router.replace(tab.href as never); }}
            style={[styles.pill, { backgroundColor: active ? theme.accent : theme.card, borderColor: active ? theme.accent : theme.borderStrong }]}
          >
            <Text style={[styles.pillText, { color: active ? theme.card : theme.text }]}>{tab.label}</Text>
          </Pressable>
        );
      })}
    </View>
  );
}

/** Multi-select pill (checkbox semantics). */
export function ToggleChip({ label, on, onPress, disabled }: { label: string; on: boolean; onPress: () => void; disabled?: boolean }) {
  const { theme } = useTheme();
  return (
    <Pressable
      accessibilityRole="checkbox"
      accessibilityState={{ checked: on, disabled: !!disabled }}
      accessibilityLabel={label}
      disabled={disabled}
      onPress={onPress}
      style={[styles.pill, { backgroundColor: on ? theme.accent : theme.card, borderColor: on ? theme.accent : theme.borderStrong }, disabled && { opacity: 0.5 }]}
    >
      <Text style={[styles.pillText, { color: on ? theme.card : theme.text }]}>{on ? '✓ ' : ''}{label}</Text>
    </Pressable>
  );
}

/** Small status tag (kind of a figure, "Missing", "Overridden"). */
export function Tag({ label, tone = 'neutral' }: { label: string; tone?: 'neutral' | 'warn' | 'info' }) {
  const { theme } = useTheme();
  const colour = tone === 'warn' ? theme.warnText : tone === 'info' ? theme.link : theme.textSoft;
  return (
    <View style={[styles.tag, { borderColor: colour }]}>
      <Text style={[styles.tagText, { color: colour }]}>{label}</Text>
    </View>
  );
}

export function Banner({ tone, children }: { tone: 'ok' | 'error' | 'info'; children: string }) {
  const { theme } = useTheme();
  const colour = tone === 'error' ? theme.danger : tone === 'ok' ? theme.good : theme.link;
  return (
    <View accessibilityRole={tone === 'error' ? 'alert' : undefined} style={[styles.banner, { borderColor: colour, backgroundColor: theme.hover }]}>
      <Text style={[styles.bannerText, { color: theme.text }]}>{children}</Text>
    </View>
  );
}

const styles = StyleSheet.create({
  row: { flexDirection: 'row', flexWrap: 'wrap', gap: 8, marginBottom: 16 },
  pill: { minHeight: 44, paddingHorizontal: 16, borderRadius: Radius.pill, borderWidth: 1, alignItems: 'center', justifyContent: 'center' },
  pillText: { fontFamily: Fonts.bodySemi, fontSize: FontSize.sm },
  tag: { borderWidth: 1, borderRadius: Radius.pill, paddingHorizontal: 8, paddingVertical: 2 },
  tagText: { fontFamily: Fonts.bodySemi, fontSize: FontSize.xs },
  banner: { borderWidth: 1, borderLeftWidth: 4, borderRadius: Radius.control, padding: 10, marginBottom: 12 },
  bannerText: { fontFamily: Fonts.body, fontSize: FontSize.sm, lineHeight: 20 },
});
