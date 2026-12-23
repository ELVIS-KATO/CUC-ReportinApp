import type { ReactElement } from 'react';
import { StyleSheet, Text, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { FontSize, Fonts, Spacing } from '../../constants/theme';
import { useTheme } from '../../lib/theme';
import { NeuInput } from '../../ui/NeuInput';
import { NeuSelect } from '../../ui/NeuSelect';
import { labelStyle, helperStyle } from '../../ui/field';
import { DenominationsEditor, FiguresEditor, FundColumnsView } from './editors';
import { Banner, ToggleChip } from './parts';
import { TimezonePicker } from './TimezonePicker';
import { useFormChoices } from './api';
import { choicesOf, controlFor, type FigureSource, type SettingItem } from './model';

export const itemId = (key: string) => key.replace(/\./g, '_');

/** Month names in the active language, for the fiscal year start. */
function monthName(month: number, locale: string): string {
  try {
    return new Intl.DateTimeFormat(locale === 'lg' ? 'en' : locale, { month: 'long' }).format(new Date(2026, month - 1, 1));
  } catch {
    return String(month);
  }
}

export type ItemErrors = { own?: string; sub: Record<string, string> };

/** Splits `byKey` errors into the one for this item and those below it (`dashboard.figures.membership`). */
export function errorsFor(byKey: Record<string, string>, key: string): ItemErrors {
  const out: ItemErrors = { sub: {} };
  for (const [k, v] of Object.entries(byKey)) {
    if (k === key) out.own = v;
    else if (k.startsWith(`${key}.`)) out.sub[k.slice(key.length + 1).split('.')[0]] = v;
  }
  return out;
}

function formatForNote(value: unknown): string {
  if (Array.isArray(value)) return value.join(', ');
  if (value && typeof value === 'object') return JSON.stringify(value);
  return String(value ?? '');
}

/**
 * One setting, rendered by its `type` (control chosen in model.controlFor). The label and help
 * text come from the bundled labels (`settings.items.<key>`); the key list itself is the server's.
 */
export function ItemField({ item, value, onChange, errors }: {
  item: SettingItem; value: unknown; onChange: (v: unknown) => void; errors: ItemErrors;
}) {
  const { t, i18n } = useTranslation();
  const { theme } = useTheme();
  const id = itemId(item.key);
  const label = t(`settings.items.${id}.label`, { defaultValue: item.key });
  const help = t(`settings.items.${id}.help`, { defaultValue: '' });
  const nextPeriod = item.applies === 'next_period';
  const control = controlFor(item);
  const helper = [help, nextPeriod ? t('settings.applies_next') : ''].filter(Boolean).join(' ');
  const err = errors.own;
  const optionLabel = (v: string, own?: string) => own ?? t(`settings.opt.${v}`, { defaultValue: v });

  const pending = item.pending ? (
    <Banner tone="info">
      {t('settings.pending', { value: typeof item.pending.value === 'string' ? optionLabel(item.pending.value) : formatForNote(item.pending.value), date: item.pending.applies_from })}
    </Banner>
  ) : null;

  let body: ReactElement;
  switch (control) {
    case 'text':
    case 'email':
    case 'url':
    case 'multiline':
      body = (
        <NeuInput
          label={label}
          value={String(value ?? '')}
          onChangeText={onChange}
          error={err}
          helper={helper || undefined}
          multiline={control === 'multiline'}
          autoCapitalize="none"
          autoCorrect={false}
          keyboardType={control === 'email' ? 'email-address' : control === 'url' ? 'url' : 'default'}
        />
      );
      break;
    case 'number': {
      const isMonth = item.key.endsWith('fiscal_year_start_month');
      if (isMonth) {
        body = (
          <NeuSelect
            label={label}
            value={String(value ?? '')}
            options={Array.from({ length: 12 }, (_, i) => ({ value: String(i + 1), label: `${i + 1} · ${monthName(i + 1, i18n.language)}` }))}
            onChange={(v) => onChange(Number(v))}
            error={err}
            helper={helper || undefined}
          />
        );
      } else {
        body = (
          <NeuInput
            label={label}
            value={String(value ?? '')}
            onChangeText={(v) => onChange(/^\d+$/.test(v.trim()) ? Number(v.trim()) : v)}
            keyboardType="number-pad"
            error={err}
            helper={helper || undefined}
          />
        );
      }
      break;
    }
    case 'timezone':
      body = <TimezonePicker label={label} value={String(value ?? '')} onChange={onChange} error={err} helper={helper || undefined} extra={choicesOf(item.options).map((c) => c.value)} />;
      break;
    case 'select': {
      const choices = choicesOf(item.options);
      const current = String(value ?? '');
      const list = choices.some((c) => c.value === current) ? choices : [...choices, { value: current }];
      body = (
        <NeuSelect
          label={label}
          value={current || null}
          options={list.map((c) => ({ value: c.value, label: optionLabel(c.value, c.label) }))}
          onChange={onChange}
          error={err}
          helper={helper || undefined}
        />
      );
      break;
    }
    case 'multi': {
      const selected = Array.isArray(value) ? (value as unknown[]).map(String) : [];
      let choices = choicesOf(item.options);
      if (choices.length === 0) {
        const pool = new Set<string>([...selected, ...(Array.isArray(item.default) ? (item.default as unknown[]).map(String) : [])]);
        choices = [...pool].map((v) => ({ value: v }));
      }
      body = (
        <View accessibilityRole="group" accessibilityLabel={label}>
          <Text style={labelStyle(theme)}>{label}</Text>
          <View style={styles.chips}>
            {choices.map((c) => {
              const on = selected.includes(c.value);
              return (
                <ToggleChip
                  key={c.value}
                  label={optionLabel(c.value, c.label)}
                  on={on}
                  onPress={() => onChange(on ? selected.filter((s) => s !== c.value) : choices.map((x) => x.value).filter((v) => v === c.value || selected.includes(v)))}
                />
              );
            })}
          </View>
          {err ? <Text accessibilityRole="alert" style={[helperStyle(theme), { color: theme.danger }]}>{err}</Text> : helper ? <Text style={helperStyle(theme)}>{helper}</Text> : null}
        </View>
      );
      break;
    }
    case 'denominations': {
      const currencies = choicesOf(item.options).map((c) => c.value);
      body = (
        <DenominationsEditor
          label={label}
          value={(value && typeof value === 'object' ? value : {}) as Record<string, number[]>}
          currencies={currencies}
          onChange={onChange}
          error={err}
        />
      );
      break;
    }
    case 'fund_columns':
      body = <FundColumnsView label={label} value={value} />;
      break;
    case 'figures':
      body = <FiguresEditor item={item} value={(value && typeof value === 'object' ? value : {}) as Record<string, FigureSource>} onChange={onChange} errors={errors} />;
      break;
    case 'forms':
      body = <FormKeysPicker item={item} label={label} helper={helper} value={Array.isArray(value) ? (value as string[]) : []} onChange={onChange} error={err} />;
      break;
    default:
      body = (
        <View>
          <Text style={labelStyle(theme)}>{label}</Text>
          <Text style={[styles.readonly, { color: theme.textSoft }]}>{formatForNote(item.value) || '—'}</Text>
        </View>
      );
  }
  return (
    <View style={styles.item}>
      {body}
      {pending}
    </View>
  );
}

/** `exports.assembled_forms`: zone-subject forms with a published version; the server's options win when it sends them. */
function FormKeysPicker({ item, label, helper, value, onChange, error }: {
  item: SettingItem; label: string; helper: string; value: string[]; onChange: (v: string[]) => void; error?: string;
}) {
  const { theme } = useTheme();
  const forms = useFormChoices();
  const fromServer = choicesOf(item.options);
  const fromBuilder = (forms.data ?? []).filter((f) => f.published_version !== null && f.subject_level === 'zone').map((f) => ({ value: f.key, label: `${f.name} (${f.key})` }));
  const choices = fromServer.length > 0 ? fromServer.map((c) => ({ value: c.value, label: c.label ?? c.value })) : fromBuilder;
  for (const v of value) if (!choices.some((c) => c.value === v)) choices.push({ value: v, label: v });
  return (
    <View accessibilityRole="group" accessibilityLabel={label}>
      <Text style={labelStyle(theme)}>{label}</Text>
      <View style={styles.chips}>
        {choices.map((c) => {
          const on = value.includes(c.value);
          return <ToggleChip key={c.value} label={c.label} on={on} onPress={() => onChange(on ? value.filter((v) => v !== c.value) : [...value, c.value])} />;
        })}
      </View>
      {error ? <Text accessibilityRole="alert" style={[helperStyle(theme), { color: theme.danger }]}>{error}</Text> : helper ? <Text style={helperStyle(theme)}>{helper}</Text> : null}
    </View>
  );
}

const styles = StyleSheet.create({
  item: { marginBottom: Spacing(2) },
  chips: { flexDirection: 'row', flexWrap: 'wrap', gap: 8, marginBottom: 6 },
  readonly: { fontFamily: Fonts.body, fontSize: FontSize.sm },
});
