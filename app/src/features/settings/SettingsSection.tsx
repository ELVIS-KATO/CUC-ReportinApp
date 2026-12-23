import { useState, type ReactNode } from 'react';
import { StyleSheet, Text, useWindowDimensions, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { FontSize, Fonts } from '../../constants/theme';
import { ApiError } from '../../lib/api';
import { useTheme } from '../../lib/theme';
import { GlassCard } from '../../ui/GlassCard';
import { NeuButton } from '../../ui/NeuButton';
import { useSaveSettings } from './api';
import { ItemField, errorsFor } from './ItemField';
import { Banner } from './parts';
import {
  baselineOf, buildValuesPayload, cleanFigures, controlFor, editableItems, mapFieldErrors, type FigureSource, type SettingGroup,
} from './model';

export type SectionContext = {
  /** What a key shows now: the draft if edited, else where the editor started. */
  valueOf: (key: string) => unknown;
};

/** The error banner text for a failed save: `period_in_use` explains itself, other 422s are shown per field. */
export function saveErrorText(error: unknown, texts: { periodInUse: string; fixFields: string }, other: string[]): string | null {
  if (!(error instanceof ApiError)) return error instanceof Error ? error.message : null;
  if (error.code === 'period_in_use') return `${texts.periodInUse} ${error.message}`;
  if (error.status === 422) return other.length > 0 ? other.join(' ') : texts.fixFields;
  return error.message;
}

/** One group of the registry as a form: one Save, all-or-nothing as the API is. */
export function SettingsSection({ group, intro, extra, aside }: {
  group: SettingGroup; intro?: string; extra?: (ctx: SectionContext) => ReactNode; aside?: (ctx: SectionContext) => ReactNode;
}) {
  const { width } = useWindowDimensions();
  const wide = width >= 1100;
  const { t } = useTranslation();
  const { theme } = useTheme();
  const save = useSaveSettings();
  const [drafts, setDrafts] = useState<Record<string, unknown>>({});
  const [byKey, setByKey] = useState<Record<string, string>>({});
  const [banner, setBanner] = useState<{ tone: 'ok' | 'error'; text: string } | null>(null);

  const items = editableItems(group);
  const valueOf = (key: string): unknown => {
    if (key in drafts) return drafts[key];
    const item = group.items.find((i) => i.key === key);
    return item ? baselineOf(item) : undefined;
  };
  const payload = buildValuesPayload(group, drafts);
  const dirty = Object.keys(payload).length > 0;

  const onSave = () => {
    setBanner(null);
    setByKey({});
    const values = { ...payload };
    if ('dashboard.figures' in values) values['dashboard.figures'] = cleanFigures(values['dashboard.figures'] as Record<string, FigureSource>);
    save.mutate({ values }, {
      onSuccess: () => { setDrafts({}); setBanner({ tone: 'ok', text: t('common.saved') }); },
      onError: (e) => {
        const mapped = e instanceof ApiError && e.status === 422 ? mapFieldErrors(e.fields) : { byKey: {}, other: [] as string[] };
        setByKey(mapped.byKey);
        setBanner({ tone: 'error', text: saveErrorText(e, { periodInUse: t('settings.period_in_use'), fixFields: t('settings.fix_fields') }, mapped.other) ?? t('settings.save_failed') });
      },
    });
  };

  return (
    <GlassCard style={styles.card}>
      <Text accessibilityRole="header" style={[styles.title, { color: theme.text }]}>{t(`settings.groups.${group.key}`, { defaultValue: group.key })}</Text>
      {intro ? <Text style={[styles.intro, { color: theme.textSoft }]}>{intro}</Text> : null}
      {extra?.({ valueOf })}
      <View style={wide && aside ? styles.twoCol : undefined}>
        <View style={wide && aside ? styles.main : undefined}>
      {group.items.map((item) => {
        const control = controlFor(item);
        if (control === 'readonly' && item.key === 'org.logo') return null; // handled by the logo block
        return (
          <ItemField
            key={item.key}
            item={item}
            value={control === 'fund_columns' || control === 'readonly' ? item.value : valueOf(item.key)}
            onChange={(v) => { setBanner(null); setDrafts((d) => ({ ...d, [item.key]: v })); }}
            errors={errorsFor(byKey, item.key)}
          />
        );
      })}
        </View>
        {aside ? <View style={wide ? styles.aside : styles.asideStack}>{aside({ valueOf })}</View> : null}
      </View>
      {banner ? <Banner tone={banner.tone}>{banner.text}</Banner> : null}
      {items.length > 0 ? (
        <View style={styles.actions}>
          <NeuButton title={t('common.save')} onPress={onSave} loading={save.isPending} disabled={!dirty} />
          {dirty ? <NeuButton title={t('common.cancel')} variant="ghost" onPress={() => { setDrafts({}); setByKey({}); setBanner(null); }} /> : null}
        </View>
      ) : null}
    </GlassCard>
  );
}

const styles = StyleSheet.create({
  card: { padding: 20 },
  title: { fontFamily: Fonts.headingSemi, fontSize: FontSize.lg, marginBottom: 6 },
  intro: { fontFamily: Fonts.body, fontSize: FontSize.sm, lineHeight: 20, marginBottom: 14 },
  twoCol: { flexDirection: 'row', gap: 24, alignItems: 'flex-start' },
  main: { flex: 1 },
  aside: { width: 360 },
  asideStack: { marginTop: 12, marginBottom: 12 },
  actions: { flexDirection: 'row', alignItems: 'center', gap: 8, marginTop: 8, flexWrap: 'wrap' },
});
