import { Redirect } from 'expo-router';
import { useMemo, useState } from 'react';
import { StyleSheet, TextInput, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { FontSize, Fonts } from '../../../constants/theme';
import en from '../../../i18n/en.json';
import lg from '../../../i18n/lg.json';
import { useFormChoices, useTranslations } from '../../../features/settings/api';
import { buildAppRows, filterRows, type Namespace, type TranslationRow } from '../../../features/settings/model';
import { Banner, SettingsNav } from '../../../features/settings/parts';
import { SaveBar, TranslationRows, useTranslationEditor } from '../../../features/settings/TranslationEditor';
import { useAuth } from '../../../lib/auth';
import { useConfig } from '../../../lib/ConfigProvider';
import { useTheme } from '../../../lib/theme';
import { fieldBox } from '../../../ui/field';
import { NeuSelect } from '../../../ui/NeuSelect';
import { NeuToggle } from '../../../ui/NeuToggle';
import { PageHeader } from '../../../ui/PageHeader';
import { Screen } from '../../../ui/Screen';
import { SegmentedControl } from '../../../ui/SegmentedControl';
import { ErrorState, SkeletonBlock } from '../../../ui/states';

const NO_ROWS: TranslationRow[] = [];

/** IT admin: side-by-side English and Luganda for the app, the terms and each form (D43, L10, L13). */
export default function AdminTranslations() {
  const { can } = useAuth();
  const { t } = useTranslation();
  const { theme } = useTheme();
  const { config } = useConfig();
  const [namespace, setNamespace] = useState<Namespace>('app');
  const [formKey, setFormKey] = useState<string | null>(null);
  const [search, setSearch] = useState('');
  const [missingOnly, setMissingOnly] = useState(false);
  const forms = useFormChoices();
  const list = useTranslations(namespace, formKey ?? undefined);

  const locales = useMemo(() => {
    const enabled = config.languages.enabled;
    return ['en', ...enabled.filter((l) => l !== 'en')].filter((l) => enabled.includes(l));
  }, [config.languages.enabled]);

  const serverRows = list.data?.data ?? NO_ROWS;
  const rows = useMemo(
    () => (namespace === 'app' ? buildAppRows(en, lg, serverRows) : serverRows),
    [namespace, serverRows],
  );
  const filtered = useMemo(() => filterRows(rows, { search, missingOnly }), [rows, search, missingOnly]);
  const editor = useTranslationEditor({ namespace, formKey: formKey ?? undefined, rows, locales });
  const missingCount = rows.filter((r) => r.missing).length;

  if (!can('settings.manage')) return <Redirect href="/(app)/admin" />;

  const formOptions = (forms.data ?? []).filter((f) => f.published_version !== null).map((f) => ({ value: f.key, label: `${f.name} (${f.key})` }));
  const waitingForForm = namespace === 'form' && !formKey;

  return (
    <Screen>
      <View style={styles.page}>
        <PageHeader title={t('translations.title')} description={t('translations.description')} />
        <SettingsNav />
        <SegmentedControl
          options={[
            { value: 'app', label: t('translations.ns_app') },
            { value: 'term', label: t('translations.ns_term') },
            { value: 'form', label: t('translations.ns_form') },
          ]}
          value={namespace}
          onChange={(v) => { setNamespace(v as Namespace); editor.discard(); }}
        />
        <View style={{ height: 14 }} />
        {namespace === 'form' ? (
          <NeuSelect
            label={t('translations.pick_form')}
            value={formKey}
            options={formOptions}
            placeholder={t('translations.pick_form_placeholder')}
            onChange={(v) => { setFormKey(v); editor.discard(); }}
          />
        ) : null}
        {!waitingForForm ? (
          <>
            <View style={styles.filters}>
              <TextInput
                value={search}
                onChangeText={setSearch}
                placeholder={t('translations.search')}
                placeholderTextColor={theme.textSoft}
                accessibilityLabel={t('translations.search')}
                style={[fieldBox(theme, {}), styles.search, { color: theme.text }]}
              />
              <NeuToggle label={t('translations.missing_only', { count: missingCount })} value={missingOnly} onChange={setMissingOnly} />
            </View>
            <SaveBar changes={editor.changes} saving={editor.saving} onSave={editor.submit} onDiscard={editor.discard} />
            {editor.banner ? <Banner tone={editor.banner.tone}>{editor.banner.text}</Banner> : null}
            {list.isLoading ? <SkeletonBlock lines={6} /> : null}
            {list.error ? <ErrorState message={list.error.message} onRetry={() => void list.refetch()} /> : null}
            {!list.isLoading && !list.error ? (
              <TranslationRows
                key={`${namespace}:${formKey}:${search}:${missingOnly}`}
                rows={filtered}
                locales={locales}
                namespace={namespace}
                drafts={editor.drafts}
                setDraft={editor.setDraft}
                errors={editor.errors}
              />
            ) : null}
          </>
        ) : null}
      </View>
    </Screen>
  );
}

const styles = StyleSheet.create({
  page: { width: '100%', maxWidth: 1100, alignSelf: 'center' },
  filters: { flexDirection: 'row', flexWrap: 'wrap', alignItems: 'center', gap: 16, marginBottom: 12 },
  search: { flex: 1, minWidth: 220, fontFamily: Fonts.body, fontSize: FontSize.base },
});
