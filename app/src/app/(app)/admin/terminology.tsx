import { Redirect } from 'expo-router';
import { useMemo } from 'react';
import { StyleSheet, Text, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { FontSize, Fonts } from '../../../constants/theme';
import { useTranslations } from '../../../features/settings/api';
import { termGroup, termSubject, type TermGroup, type TranslationRow } from '../../../features/settings/model';
import { Banner, SettingsNav } from '../../../features/settings/parts';
import { SaveBar, TranslationRows, useTranslationEditor } from '../../../features/settings/TranslationEditor';
import { useAuth } from '../../../lib/auth';
import { useConfig } from '../../../lib/ConfigProvider';
import { useTheme } from '../../../lib/theme';
import { PageHeader } from '../../../ui/PageHeader';
import { Screen } from '../../../ui/Screen';
import { ErrorState, SkeletonBlock } from '../../../ui/states';

const NO_ROWS: TranslationRow[] = [];
const GROUPS: TermGroup[] = ['level', 'role', 'department', 'other'];

/** IT admin: level, role and department names in every enabled language (the `term` namespace). */
export default function AdminTerminology() {
  const { can } = useAuth();
  const { t } = useTranslation();
  const { theme } = useTheme();
  const { config } = useConfig();
  const list = useTranslations('term');
  const rows = list.data?.data ?? NO_ROWS;
  const locales = useMemo(() => {
    const enabled = config.languages.enabled;
    return ['en', ...enabled.filter((l) => l !== 'en')].filter((l) => enabled.includes(l));
  }, [config.languages.enabled]);
  const editor = useTranslationEditor({ namespace: 'term', rows, locales });

  if (!can('settings.manage')) return <Redirect href="/(app)/admin" />;

  const titleOf = (row: TranslationRow) => {
    const subject = termSubject(row.key);
    if (row.key.startsWith('level.')) {
      const [name, form] = subject.split('.');
      return `${t(`terminology.level_${name}`, { defaultValue: name })} · ${t(form === 'one' ? 'terminology.singular' : 'terminology.plural')}`;
    }
    return row.default?.en ?? subject;
  };

  return (
    <Screen>
      <View style={styles.page}>
        <PageHeader title={t('terminology.title')} description={t('terminology.description')} />
        <SettingsNav />
        <SaveBar changes={editor.changes} saving={editor.saving} onSave={editor.submit} onDiscard={editor.discard} />
        {editor.banner ? <Banner tone={editor.banner.tone}>{editor.banner.text}</Banner> : null}
        {list.isLoading ? <SkeletonBlock lines={6} /> : null}
        {list.error ? <ErrorState message={list.error.message} onRetry={() => void list.refetch()} /> : null}
        {GROUPS.map((g) => {
          const group = rows.filter((r) => termGroup(r.key) === g);
          if (group.length === 0) return null;
          return (
            <View key={g} style={styles.group}>
              <Text accessibilityRole="header" style={[styles.groupTitle, { color: theme.text }]}>{t(`terminology.group_${g}`)}</Text>
              <Text style={[styles.groupHint, { color: theme.textSoft }]}>{t(`terminology.hint_${g}`)}</Text>
              <TranslationRows
                rows={group}
                locales={locales}
                namespace="term"
                drafts={editor.drafts}
                setDraft={editor.setDraft}
                errors={editor.errors}
                titleOf={titleOf}
                pageSize={200}
              />
            </View>
          );
        })}
      </View>
    </Screen>
  );
}

const styles = StyleSheet.create({
  page: { width: '100%', maxWidth: 1100, alignSelf: 'center' },
  group: { marginBottom: 20 },
  groupTitle: { fontFamily: Fonts.headingSemi, fontSize: FontSize.lg },
  groupHint: { fontFamily: Fonts.body, fontSize: FontSize.sm, marginBottom: 10, marginTop: 2 },
});
