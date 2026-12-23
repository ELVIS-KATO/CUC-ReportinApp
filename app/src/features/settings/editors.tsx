import { useState } from 'react';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { FontSize, Fonts, Radius, Spacing } from '../../constants/theme';
import { useTheme } from '../../lib/theme';
import { NeuButton } from '../../ui/NeuButton';
import { NeuInput } from '../../ui/NeuInput';
import { NeuSelect } from '../../ui/NeuSelect';
import { labelStyle, errorStyle, helperStyle } from '../../ui/field';
import { useFormChoices, useFormDefinition } from './api';
import { Tag, ToggleChip } from './parts';
import {
  figureOptions, hasChurchTable, metricFields, normaliseDenominations, parseDenomination, pickFigureForm,
  type DefinitionLike, type FigureSource, type SettingItem,
} from './model';

/** Denominations per currency: `{CODE: [number...]}`; highest first, no repeats. */
export function DenominationsEditor({ label, value, currencies, onChange, error }: {
  label: string; value: Record<string, number[]>; currencies: string[]; onChange: (v: Record<string, number[]>) => void; error?: string;
}) {
  const { t } = useTranslation();
  const { theme } = useTheme();
  const [raw, setRaw] = useState<Record<string, string>>({});
  const [bad, setBad] = useState<string | null>(null);
  const codes = Object.keys(value);
  const addable = currencies.filter((c) => !(c in value));

  const add = (code: string) => {
    const n = parseDenomination(raw[code] ?? '');
    if (n === null) { setBad(code); return; }
    setBad(null);
    onChange({ ...value, [code]: normaliseDenominations([...(value[code] ?? []), n]) });
    setRaw((r) => ({ ...r, [code]: '' }));
  };
  return (
    <View style={styles.block}>
      <Text style={labelStyle(theme)}>{label}</Text>
      {codes.length === 0 ? <Text style={[styles.note, { color: theme.textSoft }]}>{t('settings.denominations_none')}</Text> : null}
      {codes.map((code) => (
        <View key={code} style={[styles.card, { borderColor: theme.border }]}>
          <Text style={[styles.code, { color: theme.text }]}>{code}</Text>
          <View style={styles.chips}>
            {value[code].map((d) => (
              <Pressable
                key={d}
                accessibilityRole="button"
                accessibilityLabel={t('settings.remove_denomination', { value: d, code })}
                onPress={() => onChange({ ...value, [code]: value[code].filter((x) => x !== d) })}
                style={[styles.denom, { borderColor: theme.borderStrong, backgroundColor: theme.inputBg }]}
              >
                <Text style={[styles.denomText, { color: theme.text }]}>{d.toLocaleString('en-US')}  ✕</Text>
              </Pressable>
            ))}
          </View>
          <View style={styles.addRow}>
            <View style={{ flex: 1 }}>
              <NeuInput
                label={t('settings.add_denomination', { code })}
                value={raw[code] ?? ''}
                onChangeText={(v) => setRaw((r) => ({ ...r, [code]: v }))}
                keyboardType="number-pad"
                error={bad === code ? t('settings.denomination_invalid') : undefined}
                onSubmitEditing={() => add(code)}
              />
            </View>
            <NeuButton title={t('common.add')} variant="secondary" onPress={() => add(code)} />
          </View>
          <Pressable accessibilityRole="button" onPress={() => { const { [code]: _gone, ...rest } = value; void _gone; onChange(rest); }}>
            <Text style={[styles.remove, { color: theme.danger }]}>{t('settings.remove_currency', { code })}</Text>
          </Pressable>
        </View>
      ))}
      {addable.length > 0 ? (
        <View style={styles.chips}>
          {addable.map((c) => (
            <ToggleChip key={c} label={t('settings.add_currency', { code: c })} on={false} onPress={() => onChange({ ...value, [c]: [] })} />
          ))}
        </View>
      ) : null}
      {error ? <Text accessibilityRole="alert" style={errorStyle(theme)}>{error}</Text> : null}
    </View>
  );
}

/** Fund columns are shown read-only: set up with the treasurer work (phase 11, L4). */
export function FundColumnsView({ label, value }: { label: string; value: unknown }) {
  const { t, i18n } = useTranslation();
  const { theme } = useTheme();
  const cols = Array.isArray(value) ? (value as { key: string; label?: { en?: string; lg?: string }; kind?: string; active?: boolean }[]) : [];
  return (
    <View style={styles.block}>
      <Text style={labelStyle(theme)}>{label}</Text>
      <Text style={helperStyle(theme)}>{t('settings.fund_columns_note')}</Text>
      {cols.length === 0 ? <Text style={[styles.note, { color: theme.textSoft }]}>{t('settings.fund_columns_none')}</Text> : null}
      {cols.map((c) => (
        <View key={c.key} style={[styles.fundRow, { borderColor: theme.border }]}>
          <Text style={[styles.fundName, { color: theme.text }]}>{c.label?.[i18n.language as 'en' | 'lg'] || c.label?.en || c.key}</Text>
          {c.kind ? <Tag label={c.kind} /> : null}
          {c.active === false ? <Tag label={t('common.inactive')} tone="warn" /> : null}
        </View>
      ))}
    </View>
  );
}

function FigureRow({ figure, kind, source, onChange, error, formChoices }: {
  figure: string; kind: string; source: FigureSource | undefined; onChange: (s: FigureSource) => void; error?: string;
  formChoices: { value: string; label: string }[];
}) {
  const { t } = useTranslation();
  const { theme } = useTheme();
  const formKey = source?.form_key ?? '';
  const def = useFormDefinition(formKey || null);
  const definition = (def.data ?? null) as DefinitionLike | null;
  const fields = kind === 'report' ? [] : metricFields(definition, kind);
  const current = source?.field_key;
  // A field that is saved but no longer listed stays selectable, so it is never silently dropped.
  const fieldOptions = [...new Set([...(current ? [current] : []), ...fields])].map((f) => ({ value: f, label: f }));
  const kindLabel = t(`settings.figure_kind.${kind}`, { defaultValue: kind });
  return (
    <View style={[styles.card, { borderColor: error ? theme.danger : theme.border }]}>
      <View style={styles.figHead}>
        <Text style={[styles.code, { color: theme.text }]}>{t(`settings.figures.${figure}`, { defaultValue: figure })}</Text>
        <Tag label={kindLabel} tone="info" />
      </View>
      <NeuSelect
        label={t('settings.figure_form')}
        value={formKey || null}
        placeholder={t('settings.figure_no_form')}
        options={[{ value: '', label: t('settings.figure_no_form') }, ...formChoices]}
        onChange={(v) => onChange(pickFigureForm(source, v))}
      />
      {kind !== 'report' && formKey ? (
        fieldOptions.length > 0 || def.isLoading ? (
          <NeuSelect
            label={t('settings.figure_field')}
            value={current ?? null}
            placeholder={def.isLoading ? t('common.loading') : t('settings.figure_pick_field')}
            options={fieldOptions}
            onChange={(v) => onChange({ ...(source as FigureSource), field_key: v })}
          />
        ) : (
          <NeuInput
            label={t('settings.figure_field')}
            value={current ?? ''}
            onChangeText={(v) => onChange({ ...(source as FigureSource), field_key: v })}
            autoCapitalize="none"
            helper={t('settings.figure_field_manual')}
          />
        )
      ) : null}
      {figure === 'church_grid' && formKey && definition && !hasChurchTable(definition) ? (
        <Text style={[styles.note, { color: theme.warn }]}>{t('settings.figure_needs_church_table')}</Text>
      ) : null}
      {error ? <Text accessibilityRole="alert" style={errorStyle(theme)}>{error}</Text> : null}
    </View>
  );
}

/** Dashboard figure sources: per figure a form, then a field; the kind says what fits. */
export function FiguresEditor({ item, value, onChange, errors }: {
  item: SettingItem; value: Record<string, FigureSource>; onChange: (v: Record<string, FigureSource>) => void;
  errors: { own?: string; sub: Record<string, string> };
}) {
  const { t } = useTranslation();
  const { theme } = useTheme();
  const forms = useFormChoices();
  const formChoices = (forms.data ?? []).filter((f) => f.published_version !== null).map((f) => ({ value: f.key, label: `${f.name} (${f.key})` }));
  // A saved form that is not in the list (no builder access) stays visible.
  for (const src of Object.values(value)) {
    if (src?.form_key && !formChoices.some((c) => c.value === src.form_key)) formChoices.push({ value: src.form_key, label: src.form_key });
  }
  const figures = figureOptions(item.options);
  return (
    <View style={styles.block}>
      <Text style={helperStyle(theme)}>{t('settings.figures_note')}</Text>
      {figures.map((f) => (
        <FigureRow
          key={f.figure}
          figure={f.figure}
          kind={String(f.kind)}
          source={value[f.figure]}
          formChoices={formChoices}
          error={errors.sub[f.figure]}
          onChange={(s) => onChange({ ...value, [f.figure]: s })}
        />
      ))}
      {errors.own ? <Text accessibilityRole="alert" style={errorStyle(theme)}>{errors.own}</Text> : null}
    </View>
  );
}

const styles = StyleSheet.create({
  block: { marginBottom: Spacing(4) },
  card: { borderWidth: 1, borderRadius: Radius.tile, padding: 12, marginBottom: 10 },
  code: { fontFamily: Fonts.headingSemi, fontSize: FontSize.base, marginBottom: 6 },
  figHead: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', gap: 8, flexWrap: 'wrap' },
  chips: { flexDirection: 'row', flexWrap: 'wrap', gap: 8, marginBottom: 8 },
  denom: { borderWidth: 1, borderRadius: Radius.pill, paddingHorizontal: 12, minHeight: 36, justifyContent: 'center' },
  denomText: { fontFamily: Fonts.bodySemi, fontSize: FontSize.sm },
  addRow: { flexDirection: 'row', alignItems: 'flex-end', gap: 8 },
  remove: { fontFamily: Fonts.bodySemi, fontSize: FontSize.sm, paddingVertical: 8 },
  note: { fontFamily: Fonts.body, fontSize: FontSize.sm, marginVertical: 4 },
  fundRow: { flexDirection: 'row', alignItems: 'center', gap: 8, borderBottomWidth: 1, paddingVertical: 8 },
  fundName: { fontFamily: Fonts.bodyMedium, fontSize: FontSize.sm, flex: 1 },
});
