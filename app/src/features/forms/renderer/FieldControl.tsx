import { Pressable, StyleSheet, Text, TextInput, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { Colors, FontSize, Fonts, Radius } from '../../../constants/theme';
import { useTheme } from '../../../lib/theme';
import { SegmentedControl } from '../../../ui/SegmentedControl';
import { label, type FieldDef } from '../types';

export type ControlProps = {
  field: FieldDef;
  value: unknown;
  onChange: (value: unknown) => void;
  onToggleNa?: () => void;
  na?: boolean;
  locked?: boolean;
  readOnly?: boolean;
  error?: string;
  compact?: boolean;
};

const NUMERIC = new Set(['integer', 'decimal', 'percent', 'currency']);

/** One control per field type (spec 9.2). Neumorphic inset input, 1px border, error style. */
export function FieldControl({ field, value, onChange, onToggleNa, na, locked, readOnly, error, compact }: ControlProps) {
  const { t } = useTranslation();
  const { theme } = useTheme();
  const type = field.type ?? 'text';
  const disabled = readOnly || locked || na === true;
  const isCalculated = Boolean(field.calc) || type === 'auto' || field.read_only === true;
  const showValue = value === null || value === undefined || value === '' ? '' : String(value);

  if (type === 'yes_no' || type === 'declaration') {
    const strVal = value === true || value === 'yes' || value === 'true' ? 'yes' : value === false || value === 'no' || value === 'false' ? 'no' : null;
    return (
      <View style={styles.wrap}>
        <SegmentedControl
          options={[
            { value: 'yes', label: type === 'declaration' ? t('forms.certify') : t('common.yes') },
            { value: 'no', label: t('common.no') },
          ]}
          value={strVal}
          disabled={disabled}
          onChange={(v) => onChange(v === 'yes')}
        />
        {naPill(field, na, onToggleNa)}
        {error ? <Text style={styles.error}>{error}</Text> : null}
      </View>
    );
  }

  if (type === 'attachment') {
    // Files upload via the preview screen (multipart endpoint) — the stored
    // value is the attachment id; show state here.
    return (
      <View style={styles.wrap}>
        <Text style={[styles.attachHint, { color: theme.textSoft }]}>
          {showValue ? t('forms.photo_attached') : t('forms.attach_hint')}
        </Text>
        {error ? <Text style={styles.error}>{error}</Text> : null}
      </View>
    );
  }

  if (type === 'choice' || type === 'multi_choice') {
    const options = (field.options ?? []).map((o) => ({ value: o.value, label: label(o.label) }));
    return (
      <View style={styles.wrap}>
        <SegmentedControl options={options} value={showValue || null} disabled={disabled} onChange={(v) => onChange(v)} />
        {naPill(field, na, onToggleNa)}
        {error ? <Text style={styles.error}>{error}</Text> : null}
      </View>
    );
  }

  if (isCalculated || readOnly) {
    return (
      <View style={styles.wrap}>
        <View style={[styles.input, styles.readonly, compact && styles.compact]}>
          <Text style={[styles.readonlyText, { color: theme.text }]}>
            {showValue === '' ? '—' : formatDisplay(type, showValue)}
          </Text>
        </View>
        {locked ? <Text style={[styles.lockHint, { color: theme.textSoft }]}>{t('forms.carried_forward')}</Text> : null}
      </View>
    );
  }

  return (
    <View style={styles.wrap}>
      <View style={styles.row}>
        <TextInput
          value={showValue}
          editable={!disabled}
          onChangeText={(text) => onChange(NUMERIC.has(type) ? numericValue(type, text) : text)}
          keyboardType={NUMERIC.has(type) ? 'decimal-pad' : 'default'}
          multiline={type === 'long_text'}
          placeholder={type === 'date' ? 'YYYY-MM-DD' : ''}
          placeholderTextColor={theme.textSoft}
          accessibilityLabel={label(field.label) || field.key}
          style={[
            styles.input,
            { backgroundColor: theme.inputBg, color: theme.text },
            compact && styles.compact,
            type === 'long_text' && styles.longText,
            error ? styles.inputError : null,
            disabled && styles.disabled,
          ]}
        />
        {naPill(field, na, onToggleNa)}
      </View>
      {locked ? <Text style={[styles.lockHint, { color: theme.textSoft }]}>{t('forms.read_only')}</Text> : null}
      {error ? <Text style={styles.error}>{error}</Text> : null}
    </View>
  );
}

function naPill(field: FieldDef, na: boolean | undefined, onToggleNa?: () => void) {
  if (!field.na || !onToggleNa) return null;
  return (
    <Pressable
      accessibilityRole="button"
      onPress={onToggleNa}
      style={[styles.naPill, na && styles.naPillActive]}
    >
      <Text style={[styles.naText, na && styles.naTextActive]}>N/A</Text>
    </Pressable>
  );
}

/** Numeric input keeps the raw text until it parses — an empty string stays blank, not 0. */
function numericValue(type: string, text: string): unknown {
  const trimmed = text.replace(/[^0-9.\-]/g, '');
  if (trimmed === '' || trimmed === '-' || trimmed === '.') return trimmed === '' ? null : trimmed;
  const n = Number(trimmed);
  return Number.isNaN(n) ? trimmed : n;
}

function formatDisplay(type: string, value: string): string {
  if (type === 'currency') {
    const n = Number(value);
    if (!Number.isNaN(n)) return n.toLocaleString('en-US', { maximumFractionDigits: 0 });
  }
  return value;
}

const styles = StyleSheet.create({
  wrap: { marginBottom: 4 },
  row: { flexDirection: 'row', alignItems: 'center', gap: 8 },
  input: {
    minHeight: 44,
    flex: 1,
    // Web: a native <input> refuses to shrink below its intrinsic width
    // (flexbox min-width:auto), so inside narrow grid cells it overflowed and
    // neighbouring cells hit-tested on top of it — taps never reached the input.
    minWidth: 0,
    borderRadius: Radius.control,
    borderWidth: 1,
    borderColor: 'rgba(0, 51, 101, 0.18)',
    paddingHorizontal: 12,
    fontSize: FontSize.sm,
    fontFamily: Fonts.body,
  },
  compact: { minHeight: 40, paddingHorizontal: 8 },
  longText: { minHeight: 88, textAlignVertical: 'top', paddingTop: 10 },
  inputError: { borderColor: Colors.danger },
  disabled: { opacity: 0.6 },
  readonly: { justifyContent: 'center', backgroundColor: 'rgba(0,51,101,0.04)' },
  readonlyText: { fontSize: FontSize.sm, fontFamily: Fonts.bodySemi },
  error: { color: Colors.danger, fontSize: FontSize.xs, marginTop: 2, fontFamily: Fonts.body },
  attachHint: { fontSize: FontSize.xs, fontStyle: 'italic', paddingVertical: 8, fontFamily: Fonts.body },
  lockHint: { fontSize: FontSize.xs, marginTop: 2, fontStyle: 'italic', fontFamily: Fonts.body },
  naPill: {
    minHeight: 36,
    paddingHorizontal: 12,
    borderRadius: Radius.pill,
    borderWidth: 1,
    borderColor: 'rgba(0,51,101,0.2)',
    alignItems: 'center',
    justifyContent: 'center',
  },
  naPillActive: { backgroundColor: Colors.teal, borderColor: Colors.teal },
  naText: { color: Colors.inkSoft, fontSize: FontSize.xs, fontFamily: Fonts.bodySemi },
  naTextActive: { color: Colors.white },
});
