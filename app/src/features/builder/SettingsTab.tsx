/**
 * The Settings tab (D27, L147, docs/p5/DESIGN.md 4.1): who owns the form, who it is sent to and who may see
 * it, for the whole form and per section. The owner and the recipients are always among the viewers and
 * cannot be unticked. Ticks go to the server only with an owner request, or staged on the draft for the
 * owner's approval, so the request is chosen here.
 */
import { useMemo, useState } from 'react';
import { StyleSheet, Text, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { FontSize } from '../../constants/theme';
import { ApiError } from '../../lib/api';
import { useTheme } from '../../lib/theme';
import { useDepartments } from '../admin/api';
import { Combobox } from '../../ui/Combobox';
import { GlassCard } from '../../ui/GlassCard';
import { InlineMessage } from '../../ui/InlineMessage';
import { NeuButton } from '../../ui/NeuButton';
import { NeuSelect } from '../../ui/NeuSelect';
import { SelectPane } from '../../ui/SelectPane';
import { useToast } from '../../ui/ToastProvider';
import type { FormDefinition } from '../forms/types';
import { label } from '../forms/types';
import { tickRequests, useAudiences, useSaveAudiences, type DesignFormDetail } from './api';
import { PropertyField, type FieldContext } from './PropertyField';
import { DOCUMENT_PROPS } from './properties';
import { setProp } from './setProp';
import { compact, lockedViewers, rowsToTicks, ticksToRows, withLocked, ZONE_LEADERS, type Ticks } from './ticks';

type Props = {
  formKey: string;
  detail: DesignFormDetail;
  definition: FormDefinition;
  onChange: (next: FormDefinition) => void;
  readOnly: boolean;
  /** The draft has edits that are not saved: section ticks are checked against the saved draft. */
  dirty: boolean;
  ctx: Omit<FieldContext, 'ownKey' | 'columnKeys'>;
};

const STAGE = 'stage';
const SETTINGS_KEYS = ['cycle', 'subject_level', 'entry_mode', 'due_rule'];

export function SettingsTab({ formKey, detail, definition, onChange, readOnly, dirty, ctx }: Props) {
  const { t } = useTranslation();
  const { theme } = useTheme();
  const toast = useToast();
  const departments = useDepartments();
  const audiences = useAudiences(formKey);
  const save = useSaveAudiences(formKey);

  const units = useMemo(
    () => (departments.data ?? []).map((d) => ({ value: d.key, label: d.name, hint: d.kind ? t(`builder.unit_${d.kind}`, { defaultValue: d.kind }) : undefined })),
    [departments.data, t],
  );
  const ownerKey = definition.owner_department ?? audiences.data?.owner?.key ?? null;

  // What is on screen: the server's lists until the first tick, then the edited ones.
  const [edits, setEdits] = useState<{ recipients: Ticks; viewers: Ticks } | null>(null);
  const [requestChoice, setRequestChoice] = useState<string | null>(null);
  const [error, setError] = useState<string | null>(null);
  const loaded = audiences.data;
  const recipients = edits?.recipients ?? rowsToTicks(loaded?.recipients ?? []);
  const viewers = edits?.viewers ?? rowsToTicks(loaded?.viewers ?? []);
  const touched = edits !== null;

  const sections = (definition.sections ?? []).filter((s) => !s.review_panel);
  const requests = tickRequests(detail.requests);
  const hasDraft = detail.draft !== null;
  const choices = [
    ...requests.map((r) => ({ value: String(r.id), label: `#${r.id} ${r.title}` })),
    ...(hasDraft ? [{ value: STAGE, label: t('builder.stage_on_draft') }] : []),
  ];
  const choice = requestChoice ?? (choices.length === 1 ? choices[0].value : null);

  const locked = lockedViewers(ownerKey, recipients);
  const viewerOptions = [
    ...units.map((u) => ({ ...u, disabled: locked.includes(u.value) })),
    { value: ZONE_LEADERS, label: t('builder.zone_leaders'), hint: undefined, disabled: false },
  ];
  const viewerTicks = withLocked(viewers.form, locked);

  const editRecipients = (fn: (cur: Ticks) => Ticks) => setEdits({ recipients: fn(recipients), viewers });
  const editViewers = (fn: (cur: Ticks) => Ticks) => setEdits({ recipients, viewers: fn(viewers) });

  const submit = () => {
    setError(null);
    const body = {
      recipients: ticksToRows(compact(recipients)),
      viewers: ticksToRows(compact({ form: viewers.form.filter((v) => !locked.includes(v) || v === ZONE_LEADERS), sections: viewers.sections })),
    };
    const change = choice === STAGE ? ({ ...body, stage: true } as const) : ({ ...body, request_id: Number(choice) } as const);
    save.mutate(change, {
      onSuccess: () => { setEdits(null); toast.success(t('builder.ticks_saved')); },
      onError: (e) => setError(e instanceof ApiError ? t(`builder.err.${e.code}`, { defaultValue: e.message }) : String(e)),
    });
  };

  const settingsProps = DOCUMENT_PROPS.filter((p) => SETTINGS_KEYS.includes(p.key));
  const owner = DOCUMENT_PROPS.find((p) => p.key === 'owner_department')!;

  return (
    <View>
      <GlassCard style={styles.card}>
        <Text style={[styles.title, { color: theme.text }]}>{t('builder.owner')}</Text>
        <Text style={[styles.hint, { color: theme.textSoft }]}>{t('builder.owner_hint')}</Text>
        <PropertyField def={owner} value={definition.owner_department ?? undefined} ctx={{ ...ctx, units, columnKeys: [] }} disabled={readOnly} onChange={(v) => onChange(setProp(definition, [], 'owner_department', v))} />
        {settingsProps.map((p) => (
          <PropertyField key={p.key} def={p} value={(definition as unknown as Record<string, unknown>)[p.key]} ctx={{ ...ctx, columnKeys: [] }} disabled={readOnly} onChange={(v) => onChange(setProp(definition, [], p.key, v))} />
        ))}
      </GlassCard>

      <GlassCard style={styles.card}>
        <Text style={[styles.title, { color: theme.text }]}>{t('builder.sent_to')}</Text>
        <Text style={[styles.hint, { color: theme.textSoft }]}>{t('builder.sent_to_hint')}</Text>
        {departments.isLoading || audiences.isLoading ? <Text style={{ color: theme.textSoft }}>{t('common.loading')}</Text> : null}
        <SelectPane label={t('builder.sent_to')} options={units} selected={recipients.form} maxHeight={220} onChange={(v) => !readOnly && editRecipients((c) => ({ ...c, form: v }))} />
        <PerSection sections={sections} value={recipients} options={units} disabled={readOnly} labelText={t('builder.sent_to')} onChange={(next) => editRecipients(() => next)} />
      </GlassCard>

      <GlassCard style={styles.card}>
        <Text style={[styles.title, { color: theme.text }]}>{t('builder.seen_by')}</Text>
        <Text style={[styles.hint, { color: theme.textSoft }]}>{t('builder.seen_by_hint')}</Text>
        <SelectPane label={t('builder.seen_by')} options={viewerOptions} selected={viewerTicks} maxHeight={220} onChange={(v) => !readOnly && editViewers((c) => ({ ...c, form: withLocked(v, locked) }))} />
        <PerSection sections={sections} value={viewers} options={viewerOptions} disabled={readOnly} labelText={t('builder.seen_by')} locked={locked} onChange={(next) => editViewers(() => next)} />
      </GlassCard>

      {!readOnly ? (
        <GlassCard style={styles.card}>
          <Text style={[styles.title, { color: theme.text }]}>{t('builder.ticks_request')}</Text>
          <Text style={[styles.hint, { color: theme.textSoft }]}>{t('builder.ticks_request_hint')}</Text>
          {choices.length === 0 ? <InlineMessage kind="error">{t('builder.ticks_need_request')}</InlineMessage> : (
            <NeuSelect label={t('builder.linked_request')} value={choice} options={choices} placeholder={t('builder.pick_request')} onChange={setRequestChoice} />
          )}
          {dirty ? <InlineMessage kind="error">{t('builder.ticks_save_first')}</InlineMessage> : null}
          {error ? <InlineMessage kind="error">{error}</InlineMessage> : null}
          <NeuButton title={t('builder.save_ticks')} loading={save.isPending} disabled={!touched || choice === null || dirty} onPress={submit} />
        </GlassCard>
      ) : null}
    </View>
  );
}

/** One compact tick list per section. A section with nothing ticked follows the whole form. */
function PerSection({ sections, value, options, labelText, disabled, locked, onChange }: {
  sections: FormDefinition['sections'];
  value: Ticks;
  options: { value: string; label: string; hint?: string; disabled?: boolean }[];
  labelText: string;
  disabled: boolean;
  locked?: string[];
  onChange: (next: Ticks) => void;
}) {
  const { t } = useTranslation();
  const { theme } = useTheme();
  if (sections.length === 0) return null;
  return (
    <View style={styles.perSection}>
      <Text style={[styles.sub, { color: theme.text }]}>{t('builder.per_section')}</Text>
      <Text style={[styles.hint, { color: theme.textSoft }]}>{t('builder.per_section_hint')}</Text>
      {sections.map((s) => {
        const selected = value.sections[s.key] ?? [];
        return (
          <Combobox
            key={s.key}
            multiple
            label={`${label(s.title) || s.key} — ${labelText}`}
            value={locked && selected.length > 0 ? withLocked(selected, locked) : selected}
            options={options}
            disabled={disabled}
            placeholder={t('builder.follows_form')}
            onChange={(v) => onChange({ ...value, sections: { ...value.sections, [s.key]: locked ? v.filter((x) => !locked.includes(x) || x === ZONE_LEADERS) : v } })}
          />
        );
      })}
    </View>
  );
}

const styles = StyleSheet.create({
  card: { marginBottom: 12 },
  title: { fontSize: FontSize.base, fontWeight: '800', marginBottom: 2 },
  sub: { fontSize: FontSize.sm, fontWeight: '800', marginTop: 12 },
  hint: { fontSize: FontSize.sm, marginBottom: 8 },
  perSection: { marginTop: 8 },
});
