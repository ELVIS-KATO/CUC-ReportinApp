import { Redirect, useLocalSearchParams } from 'expo-router';
import { useState } from 'react';
import { Pressable, StyleSheet, Text, useWindowDimensions, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { FontSize, Fonts, Radius } from '../../../constants/theme';
import { useSettingsRegistry } from '../../../features/settings/api';
import { LetterheadPreview } from '../../../features/settings/LetterheadPreview';
import { LogoBlock } from '../../../features/settings/LogoBlock';
import { SettingsNav } from '../../../features/settings/parts';
import { RemindersSection } from '../../../features/settings/RemindersSection';
import { SettingsSection } from '../../../features/settings/SettingsSection';
import { useAuth } from '../../../lib/auth';
import { useTheme } from '../../../lib/theme';
import { PageHeader } from '../../../ui/PageHeader';
import { Screen } from '../../../ui/Screen';
import { ErrorState, SkeletonBlock } from '../../../ui/states';

const REMINDERS = 'reminders';

/** IT admin: organisation settings, one section at a time, rendered from `GET /admin/settings` groups. */
export default function AdminSettings() {
  const { can, user } = useAuth();
  const { t } = useTranslation();
  const { theme } = useTheme();
  const { width } = useWindowDimensions();
  const wide = width >= 900;
  const params = useLocalSearchParams<{ section?: string }>();
  const { data, error, refetch } = useSettingsRegistry();
  const [picked, setPicked] = useState<string | null>(null);

  if (!can('settings.manage')) return <Redirect href="/(app)/admin" />;

  const groups = data?.groups ?? [];
  const keys = [...groups.map((g) => g.key), ...(data ? [REMINDERS] : [])];
  const active = [picked, params.section].find((k) => k && keys.includes(k)) ?? keys[0];
  const group = groups.find((g) => g.key === active);

  const nav = (
    <View style={wide ? styles.sideNav : styles.topNav} accessibilityRole="tablist">
      {keys.map((k) => {
        const on = k === active;
        return (
          <Pressable
            key={k}
            accessibilityRole="tab"
            accessibilityState={{ selected: on }}
            onPress={() => setPicked(k)}
            style={[
              wide ? styles.sideItem : styles.pill,
              { borderColor: on ? theme.accent : theme.borderStrong, backgroundColor: on ? theme.accent : wide ? 'transparent' : theme.card },
            ]}
          >
            <Text style={[styles.navText, { color: on ? theme.card : theme.text }]}>{t(`settings.groups.${k}`, { defaultValue: k })}</Text>
          </Pressable>
        );
      })}
    </View>
  );

  return (
    <Screen>
      <View style={styles.page}>
        <PageHeader title={t('settings.title')} description={t('settings.description')} />
        <SettingsNav />
        {error && !data ? <ErrorState message={error.message} onRetry={() => void refetch()} /> : null}
        {!data && !error ? <SkeletonBlock lines={6} /> : null}
        {data ? (
          <View style={wide ? styles.twoCol : undefined}>
            {nav}
            <View style={styles.content}>
              {group ? (
                <SettingsSection
                  key={group.key}
                  group={group}
                  intro={t(`settings.intro.${group.key}`, { defaultValue: '' }) || undefined}
                  aside={group.key === 'organisation' ? (ctx) => (
                    <View>
                      <LogoBlock logoUrl={String(group.items.find((i) => i.key === 'org.logo')?.value ?? '') || null} />
                      <Text style={[styles.previewTitle, { color: theme.text }]}>{t('settings.preview_title')}</Text>
                      <LetterheadPreview
                        values={Object.fromEntries(group.items.map((i) => [i.key, String(ctx.valueOf(i.key) ?? '')]))}
                        slug={user?.conference?.slug ?? ''}
                        logoUrl={String(group.items.find((i) => i.key === 'org.logo')?.value ?? '') || null}
                      />
                      <Text style={[styles.previewNote, { color: theme.textSoft }]}>{t('settings.preview_note')}</Text>
                    </View>
                  ) : undefined}
                />
              ) : active === REMINDERS ? <RemindersSection settings={data.settings} /> : null}
            </View>
          </View>
        ) : null}
      </View>
    </Screen>
  );
}

const styles = StyleSheet.create({
  page: { width: '100%', maxWidth: 1100, alignSelf: 'center' },
  twoCol: { flexDirection: 'row', gap: 24, alignItems: 'flex-start' },
  sideNav: { width: 220, gap: 6 },
  topNav: { flexDirection: 'row', flexWrap: 'wrap', gap: 8, marginBottom: 14 },
  sideItem: { minHeight: 44, borderWidth: 1, borderRadius: Radius.control, paddingHorizontal: 14, justifyContent: 'center' },
  pill: { minHeight: 44, borderWidth: 1, borderRadius: Radius.pill, paddingHorizontal: 16, justifyContent: 'center' },
  navText: { fontFamily: Fonts.bodySemi, fontSize: FontSize.sm },
  content: { flex: 1, minWidth: 0 },
  previewTitle: { fontFamily: Fonts.bodySemi, fontSize: FontSize.sm, marginBottom: 6 },
  previewNote: { fontFamily: Fonts.body, fontSize: FontSize.xs, marginTop: 6 },
});
