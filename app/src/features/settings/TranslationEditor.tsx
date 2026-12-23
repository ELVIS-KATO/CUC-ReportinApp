import { Link } from 'expo-router';
import { memo, useCallback, useMemo, useState } from 'react';
import { StyleSheet, Text, TextInput, useWindowDimensions, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { FontSize, Fonts, Radius } from '../../constants/theme';
import { ApiError } from '../../lib/api';
import { useTheme } from '../../lib/theme';
import { NeuButton } from '../../ui/NeuButton';
import { fieldBox } from '../../ui/field';
import { useSaveTranslations } from './api';
import { Banner, Tag } from './parts';
import {
  buildBatches, countChanges, draftId, initialText, isLockedTerm, mapEntryErrors, termSubject,
  type Batch, type DraftMap, type Locale, type Namespace, type TranslationRow,
} from './model';

/** Drafts, batch building and saving for a list of translation rows (shared by Translations and Terminology). */
export function useTranslationEditor(opts: { namespace: Namespace; formKey?: string; rows: TranslationRow[]; locales: Locale[] }) {
  const { t } = useTranslation();
  const save = useSaveTranslations();
  const [drafts, setDrafts] = useState<DraftMap>({});
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [banner, setBanner] = useState<{ tone: 'ok' | 'error'; text: string } | null>(null);

  const batches = useMemo(
    () => buildBatches(opts.namespace, opts.formKey, opts.rows, drafts, opts.locales),
    [opts.namespace, opts.formKey, opts.rows, drafts, opts.locales],
  );
  const changes = countChanges(batches);

  const setDraft = useCallback((locale: Locale, key: string, value: string) => {
    setBanner(null);
    setDrafts((d) => ({ ...d, [draftId(locale, key)]: value }));
  }, []);

  const discard = () => { setDrafts({}); setErrors({}); setBanner(null); };

  const submit = () => {
    setBanner(null);
    setErrors({});
    save.mutate(batches, {
      onSuccess: (results) => {
        const saved = results.reduce((n, r) => n + r.saved, 0);
        const removed = results.reduce((n, r) => n + r.removed, 0);
        setDrafts({});
        setBanner({ tone: 'ok', text: t('translations.saved', { saved, removed }) });
      },
      onError: (e) => {
        if (e instanceof ApiError && e.status === 422) {
          const batch = (e as ApiError & { batch?: Batch }).batch;
          const mapped = batch ? mapEntryErrors(e.fields, batch) : { byKey: {}, other: [] as string[] };
          setErrors(mapped.byKey);
          setBanner({ tone: 'error', text: mapped.other.join(' ') || t('translations.fix_rows') });
        } else {
          setBanner({ tone: 'error', text: e.message });
        }
      },
    });
  };

  return { drafts, setDraft, changes, discard, submit, saving: save.isPending, banner, errors };
}

export function SaveBar({ changes, saving, onSave, onDiscard }: { changes: number; saving: boolean; onSave: () => void; onDiscard: () => void }) {
  const { t } = useTranslation();
  const { theme } = useTheme();
  return (
    <View style={styles.saveBar}>
      <Text accessibilityLiveRegion="polite" style={[styles.changes, { color: changes ? theme.text : theme.textSoft }]}>
        {changes ? t('translations.unsaved', { count: changes }) : t('translations.no_changes')}
      </Text>
      <NeuButton title={t('common.save')} onPress={onSave} disabled={changes === 0} loading={saving} />
      {changes > 0 ? <NeuButton title={t('translations.discard')} variant="ghost" onPress={onDiscard} /> : null}
    </View>
  );
}

type RowProps = {
  row: TranslationRow;
  locales: Locale[];
  namespace: Namespace;
  drafts: DraftMap;
  setDraft: (locale: Locale, key: string, value: string) => void;
  error?: string;
  title?: string;
  stacked: boolean;
};

const LOCALE_NAME: Record<string, string> = { en: 'English', lg: 'Luganda' };

function RowView({ row, locales, namespace, drafts, setDraft, error, title, stacked }: RowProps) {
  const { t } = useTranslation();
  const { theme } = useTheme();
  return (
    <View style={[styles.row, { borderColor: error ? theme.danger : theme.border, backgroundColor: theme.card }]}>
      <View style={styles.rowHead}>
        <Text style={[styles.key, { color: theme.textSoft }]} selectable>{title ?? row.key}</Text>
        {row.missing ? <Tag label={t('translations.missing')} tone="warn" /> : null}
      </View>
      <View style={stacked ? styles.cols : styles.colsWide}>
        {locales.map((locale) => {
          const id = draftId(locale, row.key);
          const start = initialText(row, locale);
          const value = id in drafts ? drafts[id] : start;
          const locked = namespace === 'term' && isLockedTerm(row.key, locale);
          const hasOverride = !!row.override?.[locale];
          const def = row.default?.[locale];
          const lgNeedsText = locale !== 'en' && row.missing && !hasOverride;
          const name = `${LOCALE_NAME[locale] ?? locale}`;
          return (
            <View key={locale} style={styles.col}>
              <View style={styles.colHead}>
                <Text style={[styles.colLabel, { color: theme.text }]}>{name}</Text>
                {hasOverride ? <Tag label={t('translations.overridden')} tone="info" /> : null}
              </View>
              {locked ? (
                <View>
                  <Text style={[styles.lockedText, { color: theme.text }]}>{value || '—'}</Text>
                  <Link href="/(app)/admin/teams?tab=departments" accessibilityLabel={t('terminology.edit_on_departments')}>
                    <Text style={[styles.link, { color: theme.link }]}>{t('terminology.edit_on_departments')}</Text>
                  </Link>
                </View>
              ) : (
                <>
                  <TextInput
                    value={value}
                    onChangeText={(v) => setDraft(locale, row.key, v)}
                    multiline
                    placeholder={lgNeedsText ? t('translations.not_translated') : undefined}
                    placeholderTextColor={theme.textSoft}
                    accessibilityLabel={`${title ?? row.key} (${name})`}
                    style={[fieldBox(theme, { error: !!error }), styles.input, { color: theme.text }]}
                  />
                  {hasOverride && def ? <Text style={[styles.def, { color: theme.textSoft }]}>{t('translations.default_is', { text: def })}</Text> : null}
                  {lgNeedsText && def ? <Text style={[styles.def, { color: theme.textSoft }]}>{t('translations.english_copy')}</Text> : null}
                </>
              )}
            </View>
          );
        })}
      </View>
      {error ? <Text accessibilityRole="alert" style={[styles.err, { color: theme.danger }]}>{error}</Text> : null}
    </View>
  );
}

const Row = memo(RowView);

/** Rows in pages of 40 (the app list has about 850 labels). */
export function TranslationRows({ rows, locales, namespace, drafts, setDraft, errors, titleOf, pageSize = 40 }: {
  rows: TranslationRow[]; locales: Locale[]; namespace: Namespace; drafts: DraftMap; setDraft: RowProps['setDraft'];
  errors: Record<string, string>; titleOf?: (row: TranslationRow) => string; pageSize?: number;
}) {
  const { t } = useTranslation();
  const { theme } = useTheme();
  const { width } = useWindowDimensions();
  const stacked = width < 768;
  const [shown, setShown] = useState(pageSize);
  const visible = rows.slice(0, shown);
  if (rows.length === 0) return <Text style={[styles.empty, { color: theme.textSoft }]}>{t('translations.empty')}</Text>;
  return (
    <View>
      <Text style={[styles.count, { color: theme.textSoft }]}>{t('translations.count', { shown: visible.length, total: rows.length })}</Text>
      {visible.map((row) => (
        <Row key={row.key} row={row} locales={locales} namespace={namespace} drafts={drafts} setDraft={setDraft} error={errors[row.key]} title={titleOf?.(row)} stacked={stacked} />
      ))}
      {shown < rows.length ? <NeuButton title={t('translations.show_more')} variant="secondary" onPress={() => setShown((n) => n + pageSize)} /> : null}
    </View>
  );
}

export { Banner, termSubject };

const styles = StyleSheet.create({
  saveBar: { flexDirection: 'row', alignItems: 'center', gap: 10, flexWrap: 'wrap', marginBottom: 12 },
  changes: { fontFamily: Fonts.bodySemi, fontSize: FontSize.sm, flexGrow: 1 },
  row: { borderWidth: 1, borderRadius: Radius.tile, padding: 12, marginBottom: 10 },
  rowHead: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', gap: 8, marginBottom: 8 },
  key: { fontFamily: Fonts.bodyMedium, fontSize: FontSize.xs, flexShrink: 1 },
  cols: { gap: 10 },
  colsWide: { flexDirection: 'row', gap: 12, alignItems: 'flex-start' },
  col: { flex: 1, minWidth: 0 },
  colHead: { flexDirection: 'row', alignItems: 'center', gap: 8, marginBottom: 4 },
  colLabel: { fontFamily: Fonts.bodySemi, fontSize: FontSize.xs },
  input: { fontFamily: Fonts.body, fontSize: FontSize.sm, paddingVertical: 8, minHeight: 48 },
  def: { fontFamily: Fonts.body, fontSize: FontSize.xs, marginTop: 4 },
  lockedText: { fontFamily: Fonts.body, fontSize: FontSize.sm, paddingVertical: 6 },
  link: { fontFamily: Fonts.bodySemi, fontSize: FontSize.sm, textDecorationLine: 'underline', paddingVertical: 4 },
  err: { fontFamily: Fonts.bodySemi, fontSize: FontSize.xs, marginTop: 6 },
  empty: { fontFamily: Fonts.body, fontSize: FontSize.sm, paddingVertical: 24, textAlign: 'center' },
  count: { fontFamily: Fonts.body, fontSize: FontSize.xs, marginBottom: 8 },
});
