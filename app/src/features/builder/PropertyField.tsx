/**
 * One control per property kind (docs/p5/DESIGN.md 4.1). The control is chosen from the registry
 * descriptor alone, so the panel never needs to know which key it draws. Objects and lists draw their
 * own members with the same component, which is how options, checks, pages, entries and column groups
 * are all edited.
 */
import { useState } from 'react';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { FontSize } from '../../constants/theme';
import { useTheme } from '../../lib/theme';
import { Combobox } from '../../ui/Combobox';
import { NeuButton } from '../../ui/NeuButton';
import { NeuInput } from '../../ui/NeuInput';
import { NeuSelect } from '../../ui/NeuSelect';
import { NeuToggle } from '../../ui/NeuToggle';
import { SegmentedControl } from '../../ui/SegmentedControl';
import { summarizeFormula } from './formulaSummary';
import { humanize, labelParts, withLabel } from './labels';
import { OBJECT_PROPS, type PropertyDef } from './properties';

/** What the controls need from the screen around them. */
export type FieldContext = {
  /** Labels of fields by key, for the plain-language formula summary. */
  labelOf: (key: string) => string | undefined;
  testFormula: (expr: string) => Promise<unknown>;
  units: { value: string; label: string; hint?: string }[];
  sectionKeys: string[];
  /** Column keys of the section being edited (column groups, derive_rows). */
  columnKeys: string[];
  /** Keys already used in the form, to flag a duplicate. */
  takenKeys: Set<string>;
  /** Keys of the selected node, so its own key is not a duplicate of itself. */
  ownKey?: string;
};

export function usePropLabel() {
  const { t } = useTranslation();
  return (key: string) => t(`builder.prop.${key}`, { defaultValue: humanize(key) });
}

function useValueLabel(key: string) {
  const { t } = useTranslation();
  if (key === 'type') return (value: string | number) => t(`field_types.${value}`, { defaultValue: humanize(String(value)) });
  if (key === 'layout') return (value: string | number) => t(`layouts.${value}`, { defaultValue: humanize(String(value)) });
  return (value: string | number) => t(`builder.value.${String(value).replace(/\./g, '_').replace(/[<>]/g, '')}`, { defaultValue: humanize(String(value)) });
}

type FieldProps = { def: PropertyDef; value: unknown; onChange: (v: unknown) => void; ctx: FieldContext; disabled?: boolean };

export function PropertyField({ def, value, onChange, ctx, disabled }: FieldProps) {
  const { t } = useTranslation();
  const { theme } = useTheme();
  const propLabel = usePropLabel();
  const valueLabel = useValueLabel(def.key);
  const label = propLabel(def.key);
  const kind = def.kind;

  if (kind === 'label') {
    const parts = labelParts(value);
    return (
      <View>
        <NeuInput label={`${label} (${t('builder.english')})`} value={parts.en} editable={!disabled} onChangeText={(v) => onChange(withLabel(value, 'en', v))} />
        <NeuInput label={`${label} (${t('builder.luganda')})`} value={parts.lg} editable={!disabled} onChangeText={(v) => onChange(withLabel(value, 'lg', v))} />
      </View>
    );
  }
  if (kind === 'key') {
    const text = typeof value === 'string' ? value : '';
    const dupe = def.key === 'key' && text !== '' && text !== ctx.ownKey && ctx.takenKeys.has(text);
    return <NeuInput label={label} value={text} autoCapitalize="none" autoCorrect={false} editable={!disabled} error={dupe ? t('admin.duplicate_key') : undefined} onChangeText={(v) => onChange(v.replace(/[^a-z0-9_]/g, ''))} />;
  }
  if (kind === 'text' || kind === 'date') {
    return <NeuInput label={label} value={typeof value === 'string' ? value : ''} autoCapitalize="none" editable={!disabled} helper={kind === 'date' ? 'YYYY-MM-DD' : undefined} onChangeText={(v) => onChange(v === '' ? undefined : v)} />;
  }
  if (kind === 'notes') {
    return <NeuInput label={label} variant="multiline" value={typeof value === 'string' ? value : ''} editable={!disabled} onChangeText={(v) => onChange(v === '' ? undefined : v)} />;
  }
  if (kind === 'bool') {
    const on = value === undefined ? def.default === true : value === true;
    return <NeuToggle label={label} value={on} disabled={disabled} onChange={(v) => onChange(def.default === true ? v : v ? true : undefined)} />;
  }
  if (kind === 'number' || kind === 'integer') {
    return <NumberField label={label} value={value} integer={kind === 'integer'} placeholder={def.default !== undefined ? String(def.default) : undefined} disabled={disabled} onChange={onChange} />;
  }
  if (kind === 'enum') {
    const values = def.values ?? [];
    if (values.length === 1) {
      return <NeuToggle label={label} value={value === values[0]} disabled={disabled} onChange={(v) => onChange(v ? values[0] : undefined)} />;
    }
    const options = values.map((v) => ({ value: String(v), label: valueLabel(v) }));
    const current = value === undefined || value === null ? (def.default !== undefined ? String(def.default) : null) : String(value);
    if (values.length <= 3 && (def.required || def.default !== undefined)) {
      return (
        <View style={styles.block}>
          <Text style={[styles.caption, { color: theme.textSoft }]}>{label}</Text>
          <SegmentedControl options={options} value={current} disabled={disabled} accessibilityLabel={label} onChange={(v) => onChange(v)} />
        </View>
      );
    }
    return (
      <NeuSelect
        label={label}
        value={current}
        disabled={disabled}
        placeholder={t('builder.not_set')}
        options={def.required ? options : [{ value: '', label: t('builder.not_set') }, ...options]}
        onChange={(v) => onChange(v === '' ? undefined : (typeof values[0] === 'number' ? Number(v) : v))}
      />
    );
  }
  if (kind === 'formula') {
    return <FormulaField label={label} value={typeof value === 'string' ? value : ''} ctx={ctx} disabled={disabled} onChange={onChange} />;
  }
  if (kind === 'unit_key') {
    return (
      <Combobox
        label={label}
        value={typeof value === 'string' && value !== '' ? value : null}
        options={ctx.units}
        placeholder={t('builder.pick_unit')}
        disabled={disabled}
        clearable
        onChange={(v) => onChange(v ?? undefined)}
      />
    );
  }
  if (kind === 'margins') {
    const obj = typeof value === 'number' ? { top: value, right: value, bottom: value, left: value } : ((value ?? {}) as Record<string, unknown>);
    return <ObjectField label={label} props={OBJECT_PROPS.margins} value={obj} ctx={ctx} disabled={disabled} onChange={onChange} />;
  }
  if (kind.startsWith('object:')) {
    const props = OBJECT_PROPS[kind.slice(7)] ?? [];
    return <ObjectField label={label} props={props} value={(value ?? {}) as Record<string, unknown>} ctx={ctx} disabled={disabled} onChange={onChange} />;
  }
  if (kind === 'list:section_key' || kind === 'list:column_key') {
    const keys = kind === 'list:section_key' ? ctx.sectionKeys : ctx.columnKeys;
    return (
      <Combobox
        label={label}
        multiple
        value={Array.isArray(value) ? (value as string[]) : []}
        options={keys.map((k) => ({ value: k, label: k }))}
        disabled={disabled}
        onChange={(v) => onChange(v.length === 0 ? undefined : v)}
      />
    );
  }
  if (kind === 'list:text') {
    return (
      <NeuInput
        label={label}
        value={Array.isArray(value) ? (value as string[]).join(', ') : ''}
        autoCapitalize="none"
        editable={!disabled}
        helper={t('builder.comma_list')}
        onChangeText={(v) => onChange(v.trim() === '' ? undefined : v.split(',').map((x) => x.trim()).filter(Boolean))}
      />
    );
  }
  if (kind.startsWith('list:')) {
    return <ListField label={label} name={kind.slice(5)} value={Array.isArray(value) ? (value as Record<string, unknown>[]) : []} ctx={ctx} disabled={disabled} onChange={onChange} />;
  }
  return null;
}

function NumberField({ label, value, integer, placeholder, disabled, onChange }: { label: string; value: unknown; integer: boolean; placeholder?: string; disabled?: boolean; onChange: (v: unknown) => void }) {
  // Keeps what is typed ("1." on the way to "1.5") until the field is left.
  const [text, setText] = useState<string | null>(null);
  const shown = text ?? (typeof value === 'number' ? String(value) : '');
  return (
    <NeuInput
      label={label}
      value={shown}
      placeholder={placeholder}
      keyboardType={integer ? 'number-pad' : 'decimal-pad'}
      editable={!disabled}
      onChangeText={(v) => {
        setText(v);
        if (v.trim() === '') { onChange(undefined); return; }
        const n = Number(v);
        if (Number.isFinite(n)) onChange(integer ? Math.trunc(n) : n);
      }}
      onBlur={() => setText(null)}
    />
  );
}

function FormulaField({ label, value, ctx, disabled, onChange }: { label: string; value: string; ctx: FieldContext; disabled?: boolean; onChange: (v: unknown) => void }) {
  const { t } = useTranslation();
  const { theme } = useTheme();
  const [result, setResult] = useState<string | null>(null);
  const summary = value ? summarizeFormula(value, ctx.labelOf) : null;
  return (
    <View>
      <NeuInput label={label} value={value} autoCapitalize="none" autoCorrect={false} editable={!disabled} onChangeText={(v) => onChange(v === '' ? undefined : v)} />
      {summary ? (
        summary.error
          ? <Text style={[styles.hint, { color: theme.danger }]}>{t('admin.parse_error', { error: summary.error })}</Text>
          : <Text style={[styles.hint, { color: theme.textSoft }]}>≈ {summary.text}</Text>
      ) : null}
      {value ? (
        <Pressable
          accessibilityRole="button"
          onPress={() => { setResult(null); void ctx.testFormula(value).then((r) => setResult(JSON.stringify((r as { value?: unknown }).value ?? (r as { error?: string }).error))); }}
          style={styles.linkHit}
        >
          <Text style={[styles.link, { color: theme.accent }]}>{t('admin.test_on_server')}</Text>
        </Pressable>
      ) : null}
      {result ? <Text style={[styles.hint, { color: theme.textSoft }]}>{t('admin.server_result', { result })}</Text> : null}
    </View>
  );
}

function ObjectField({ label, props, value, ctx, disabled, onChange }: { label: string; props: PropertyDef[]; value: Record<string, unknown>; ctx: FieldContext; disabled?: boolean; onChange: (v: unknown) => void }) {
  const { theme } = useTheme();
  return (
    <View style={[styles.group, { borderColor: theme.border }]}>
      <Text style={[styles.groupTitle, { color: theme.text }]}>{label}</Text>
      {props.map((p) => (
        <PropertyField
          key={p.key}
          def={p}
          value={value[p.key]}
          ctx={ctx}
          disabled={disabled}
          onChange={(v) => {
            const next = { ...value };
            if (v === undefined || v === '' || (Array.isArray(v) && v.length === 0)) delete next[p.key];
            else next[p.key] = v;
            onChange(Object.keys(next).length === 0 ? undefined : next);
          }}
        />
      ))}
    </View>
  );
}

function ListField({ label, name, value, ctx, disabled, onChange }: { label: string; name: string; value: Record<string, unknown>[]; ctx: FieldContext; disabled?: boolean; onChange: (v: unknown) => void }) {
  const { t } = useTranslation();
  const { theme } = useTheme();
  const props = OBJECT_PROPS[name] ?? [];
  const set = (i: number, key: string, v: unknown) => {
    const next = value.map((item, j) => {
      if (j !== i) return item;
      const copy = { ...item };
      if (v === undefined || v === '' || (Array.isArray(v) && v.length === 0)) delete copy[key];
      else copy[key] = v;
      return copy;
    });
    onChange(next);
  };
  const move = (i: number, d: -1 | 1) => {
    const next = [...value];
    const to = i + d;
    if (to < 0 || to >= next.length) return;
    [next[i], next[to]] = [next[to], next[i]];
    onChange(next);
  };
  const blank = (): Record<string, unknown> => {
    if (name === 'option') return { value: `option_${value.length + 1}`, label: { en: '' } };
    if (name === 'check') return { id: `check_${value.length + 1}`, severity: 'error', expr: '', message: { en: '' } };
    if (name === 'page') return { no: value.length + 1, sections: [] };
    if (name === 'sign_off_entry') return { role: 'submitter', label: { en: '' } };
    return {};
  };
  return (
    <View style={styles.block}>
      <Text style={[styles.groupTitle, { color: theme.text }]}>{label}</Text>
      {value.map((item, i) => (
        <View key={i} style={[styles.group, { borderColor: theme.border }]}>
          <View style={styles.listHead}>
            <Text style={[styles.caption, { color: theme.textSoft }]}>{i + 1}</Text>
            <View style={styles.listButtons}>
              <Pressable accessibilityRole="button" accessibilityLabel={t('admin.move_up')} disabled={disabled || i === 0} onPress={() => move(i, -1)} style={styles.iconHit}><Text style={[styles.icon, { color: theme.accent }]}>↑</Text></Pressable>
              <Pressable accessibilityRole="button" accessibilityLabel={t('admin.move_down')} disabled={disabled || i === value.length - 1} onPress={() => move(i, 1)} style={styles.iconHit}><Text style={[styles.icon, { color: theme.accent }]}>↓</Text></Pressable>
              <Pressable accessibilityRole="button" accessibilityLabel={t('common.remove')} disabled={disabled} onPress={() => onChange(value.filter((_, j) => j !== i))} style={styles.iconHit}><Text style={[styles.icon, { color: theme.danger }]}>✕</Text></Pressable>
            </View>
          </View>
          {props.map((p) => <PropertyField key={p.key} def={p} value={item[p.key]} ctx={ctx} disabled={disabled} onChange={(v) => set(i, p.key, v)} />)}
        </View>
      ))}
      <NeuButton title={t('builder.add_item', { name: label })} variant="secondary" size="sm" disabled={disabled} onPress={() => onChange([...value, blank()])} />
    </View>
  );
}

const styles = StyleSheet.create({
  block: { marginBottom: 12 },
  caption: { fontSize: FontSize.sm, marginBottom: 4 },
  hint: { fontSize: FontSize.xs, marginTop: 2, marginBottom: 4 },
  link: { fontSize: FontSize.sm, fontWeight: '600' },
  linkHit: { minHeight: 44, justifyContent: 'center' },
  group: { borderWidth: 1, padding: 10, marginBottom: 10 },
  groupTitle: { fontSize: FontSize.sm, fontWeight: '700', marginBottom: 6 },
  listHead: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' },
  listButtons: { flexDirection: 'row' },
  iconHit: { minWidth: 44, minHeight: 44, alignItems: 'center', justifyContent: 'center' },
  icon: { fontSize: 18 },
});
