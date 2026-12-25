import { useLocalSearchParams } from 'expo-router';
import { useMemo, useState } from 'react';
import { Pressable, ScrollView, StyleSheet, Text, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { Colors, FontSize } from '../../../../constants/theme';
import { useDesignActions, useDesignForm, useTestFormula, type Issue } from '../../../../features/builder/api';
import { summarizeFormula } from '../../../../features/builder/formulaSummary';
import { allKeys, describeIssuePath, labelMap, suggestKey, uniqueKey } from '../../../../features/builder/keys';
import { generateSampleAnswers } from '../../../../features/builder/sampleAnswers';
import { recalculate } from '../../../../features/forms/calc';
import { FormRenderer } from '../../../../features/forms/renderer/FormRenderer';
import { toV2 } from '../../../../features/forms/upgrade';
import { CHOICE_TYPES, definitionIssues, FIELD_TYPES as FIELD_TYPE_LIST, MARKER_TYPES } from '../../../../features/forms/validate';
import { label, type FieldDef, type FormDefinition, type SectionDef } from '../../../../features/forms/types';
import { ApiError } from '../../../../lib/api';
import { useTerms } from '../../../../i18n/useTerms';
import { useTheme } from '../../../../lib/theme';
import { GlassCard } from '../../../../ui/GlassCard';
import { Modal } from '../../../../ui/Modal';
import { NeuButton } from '../../../../ui/NeuButton';
import { NeuInput } from '../../../../ui/NeuInput';
import { Screen } from '../../../../ui/Screen';
import { SegmentedControl } from '../../../../ui/SegmentedControl';
import { EmptyState, ErrorState, SkeletonBlock } from '../../../../ui/states';

type Tab = 'sections' | 'checks' | 'settings' | 'preview' | 'json';
type Check = { id?: string; severity?: string; expr?: string; message?: { en?: string; lg?: string } };

const LAYOUTS = ['fields', 'table', 'repeating_table', 'church_table', 'two_column_items', 'matrix', 'blocks', 'narrative'];
const CONTAINERS: Record<string, string> = {
  fields: 'fields', narrative: 'fields',
  table: 'rows', repeating_table: 'rows',
  two_column_items: 'items', matrix: 'items', church_table: 'columns',
};
/** Every type the fill screen draws (docs/form-definition-v2.md 6.2); the v1 'choice' is gone. */
const FIELD_TYPES: string[] = [...FIELD_TYPE_LIST, ...MARKER_TYPES];
const CHOICE = new Set<string>(CHOICE_TYPES);
const ENTRY_MODE_OPTIONS = ['district', 'per_church', 'both'] as const;

/** Form builder editor — edits the draft definition, saves, publishes. */
export default function DesignEditor() {
  const { t } = useTranslation();
  const { key } = useLocalSearchParams<{ key: string }>();
  const detail = useDesignForm(key ?? null);

  if (detail.isLoading) return <Screen><SkeletonBlock lines={5} /></Screen>;
  if (detail.isError || !detail.data) return <Screen><ErrorState message={t('admin.load_form_failed')} onRetry={() => detail.refetch()} /></Screen>;

  const source = detail.data.draft?.definition ?? detail.data.published?.definition ?? null;
  if (!source) return <Screen><EmptyState title={t('admin.nothing_to_edit')} hint={t('admin.nothing_to_edit_hint')} /></Screen>;

  // Keying by draft version/updated_at resets local edits when the server returns
  // a new draft (after save/publish/discard) without an effect.
  return (
    <Editor
      key={`${detail.data.key}:${detail.data.draft_version ?? 'pub'}:${detail.data.draft?.updated_at ?? detail.data.published_at ?? ''}`}
      formKey={detail.data.key}
      detail={detail.data}
      initial={source}
    />
  );
}

function Editor({ formKey, detail, initial }: { formKey: string; detail: NonNullable<ReturnType<typeof useDesignForm>['data']>; initial: FormDefinition }) {
  const { t } = useTranslation();
  const terms = useTerms();
  const { theme } = useTheme();
  const actions = useDesignActions(formKey);
  const testFormula = useTestFormula();

  const [definition, setDefinition] = useState<FormDefinition>(() => JSON.parse(JSON.stringify(initial)) as FormDefinition);
  const [dirty, setDirty] = useState(false);
  const [tab, setTab] = useState<Tab>('sections');
  const [sectionIndex, setSectionIndex] = useState(0);
  const [issues, setIssues] = useState<Issue[]>([]);
  const [confirm, setConfirm] = useState<'publish' | 'discard' | null>(null);
  const [notice, setNotice] = useState<string | null>(null);

  const localIssues = useMemo(() => definitionIssues(toV2(definition)), [definition]);
  const labels = useMemo(() => (definition ? labelMap(definition) : new Map<string, string>()), [definition]);
  const labelOf = useMemo(() => (k: string) => labels.get(k), [labels]);
  const taken = useMemo(() => (definition ? allKeys(definition) : new Set<string>()), [definition]);


  const update = (mutate: (d: FormDefinition) => void) => {
    const next = JSON.parse(JSON.stringify(definition)) as FormDefinition;
    mutate(next);
    setDefinition(next);
    setDirty(true);
  };

  const save = async () => {
    setIssues([]);
    setNotice(null);
    try {
      await actions.saveDraft.mutateAsync(definition);
      setDirty(false);
      setNotice(t('admin.draft_saved'));
    } catch (e) {
      if (e instanceof ApiError && e.status === 422 && e.fields) {
        setIssues(Object.entries(e.fields).map(([path, msgs]) => ({ path, message: msgs.join('; ') })));
      }
      setNotice(e instanceof Error ? e.message : t('admin.save_failed'));
    }
  };

  const publish = async () => {
    setConfirm(null);
    try {
      const res = await actions.publish.mutateAsync();
      setDirty(false);
      setNotice(t('admin.published_version', { v: res.version, extra: res.applies_to ? ` — ${t('admin.applies_from', { label: res.applies_to.label })}` : '' }));
    } catch (e) {
      setNotice(e instanceof Error ? e.message : t('admin.publish_failed'));
    }
  };

  const discard = async () => {
    setConfirm(null);
    await actions.discardDraft.mutateAsync();
    setDirty(false);
    setNotice(t('admin.draft_discarded'));
  };

  const section = definition.sections?.[sectionIndex];
  const container = section ? (CONTAINERS[section.layout] ?? 'fields') : 'fields';
  const elements = (section?.[container as 'fields'] as FieldDef[] | undefined) ?? [];

  return (
    <Screen>
      <View style={styles.header}>
        <View style={{ flex: 1 }}>
          <Text style={[styles.title, { color: theme.text }]}>{label(definition.title)}</Text>
          <Text style={[styles.hint, { color: theme.textSoft }]}>
            {definition.key} · {detail.draft_version ? t('admin.draft_v', { v: detail.draft_version }) : t('admin.no_draft')}
            {detail.published_version ? ` · ${t('admin.published_v', { v: detail.published_version })}` : ''}
            {dirty ? ` · ${t('admin.unsaved_changes')}` : ''}
          </Text>
        </View>
      </View>

      <View style={styles.actions}>
        <NeuButton title={t('admin.save_draft')} onPress={save} loading={actions.saveDraft.isPending} disabled={!dirty} />
        <NeuButton title={t('common.publish')} variant="secondary" onPress={() => setConfirm('publish')} disabled={dirty || !detail.draft_version && !detail.draft} />
        {detail.draft_version || detail.draft ? (
          <NeuButton title={t('common.discard')} variant="danger" onPress={() => setConfirm('discard')} />
        ) : null}
      </View>
      {notice ? <Text style={[styles.notice, { color: theme.accent }]}>{notice}</Text> : null}
      {issues.length || localIssues.length ? (
        <GlassCard style={styles.issueCard}>
          <Text style={styles.issueTitle}>{issues.length ? t('admin.definition_problems') : t('admin.local_problems')}</Text>
          {(issues.length ? issues : localIssues).map((i, n) => (
            <Text key={n} style={styles.issue}>
              {i.path ? `${describeIssuePath(i.path, definition)}: ` : ''}{i.message}
            </Text>
          ))}
        </GlassCard>
      ) : null}

      <SegmentedControl
        options={[
          { value: 'sections', label: t('admin.tab_sections') },
          { value: 'checks', label: t('admin.tab_checks') },
          { value: 'settings', label: t('admin.settings') },
          { value: 'preview', label: t('common.preview') },
          { value: 'json', label: 'JSON' },
        ]}
        value={tab}
        onChange={(v) => setTab(v as Tab)}
      />

      {tab === 'sections' && (
        <View>
          <View style={styles.sectionPicker}>
            <ScrollView horizontal showsHorizontalScrollIndicator={false}>
              {(definition.sections ?? []).map((s, i) => (
                <Pressable key={s.key ?? i} onPress={() => setSectionIndex(i)} style={[styles.chip, i === sectionIndex && styles.chipActive]}>
                  <Text style={[styles.chipText, i === sectionIndex && styles.chipTextActive]}>{s.key}</Text>
                </Pressable>
              ))}
              <Pressable
                style={styles.chip}
                accessibilityRole="button"
                accessibilityLabel={t('common.add')}
                onPress={() =>
                  update((d) => {
                    const k = uniqueKey(suggestKey(`section_${(d.sections?.length ?? 0) + 1}`), taken);
                    (d.sections ??= []).push({ key: k, title: { en: 'New section' }, layout: 'fields', fields: [] });
                    setSectionIndex((d.sections ?? []).length - 1);
                  })
                }
              >
                <Text style={styles.chipText}>+ {t('common.add')}</Text>
              </Pressable>
            </ScrollView>
          </View>

          {section ? (
            <GlassCard style={styles.card}>
              <View style={styles.row}>
                <NeuInput label={t('admin.section_key')} value={section.key} onChangeText={(v) => update((d) => { d.sections![sectionIndex].key = v; })} />
                <NeuInput label={t('admin.title_en')} value={label(section.title)} onChangeText={(v) => update((d) => { d.sections![sectionIndex].title = { ...(d.sections![sectionIndex].title as object), en: v }; })} />
                <NeuInput label={t('admin.title_lg')} value={(section.title as { lg?: string })?.lg ?? ''} onChangeText={(v) => update((d) => { d.sections![sectionIndex].title = { ...(d.sections![sectionIndex].title as object), lg: v }; })} />
              </View>
              <NeuInput label={t('admin.section_letter')} value={section.letter ?? ''} autoCapitalize="characters" maxLength={3} onChangeText={(v) => update((d) => { d.sections![sectionIndex].letter = v.trim() === '' ? undefined : v.trim().toUpperCase(); })} />
              <View style={styles.toggles}>
                <Toggle label={t('admin.page_break_before')} value={!!section.page_break_before} onChange={(v) => update((d) => { d.sections![sectionIndex].page_break_before = v || undefined; })} />
                <Toggle label={t('admin.keep_together')} value={!!section.keep_together} onChange={(v) => update((d) => { d.sections![sectionIndex].keep_together = v || undefined; })} />
              </View>
              <Text style={[styles.fieldLabel, { color: theme.textSoft }]}>{t('admin.layout')}</Text>
              <SegmentedControl options={LAYOUTS.map((l) => ({ value: l, label: t(`layouts.${l}`, l) }))} value={section.layout} onChange={(l) => update((d) => { d.sections![sectionIndex].layout = l as SectionDef['layout']; })} />
              <View style={styles.rowButtons}>
                <NeuButton title={t('admin.move_up')} variant="secondary" disabled={sectionIndex === 0} onPress={() => update((d) => { const s = d.sections!; [s[sectionIndex - 1], s[sectionIndex]] = [s[sectionIndex], s[sectionIndex - 1]]; setSectionIndex(sectionIndex - 1); })} />
                <NeuButton title={t('admin.move_down')} variant="secondary" disabled={sectionIndex >= (definition.sections?.length ?? 1) - 1} onPress={() => update((d) => { const s = d.sections!; [s[sectionIndex], s[sectionIndex + 1]] = [s[sectionIndex + 1], s[sectionIndex]]; setSectionIndex(sectionIndex + 1); })} />
                <NeuButton title={t('admin.remove_section')} variant="danger" onPress={() => update((d) => { d.sections!.splice(sectionIndex, 1); setSectionIndex(Math.max(0, sectionIndex - 1)); })} />
              </View>
            </GlassCard>
          ) : null}

          {section && container !== 'columns' ? (
            <ElementList
              title={t('admin.elements_in', { container, section: section.key })}
              elements={elements}
              taken={taken}
              labelOf={labelOf}
              onTest={(expr) => testFormula.mutateAsync({ expr })}
              onChange={(next) => update((d) => { (d.sections![sectionIndex] as Record<string, unknown>)[container] = next; })}
            />
          ) : null}
          {section && container === 'columns' ? (
            <ElementList
              title={t('admin.elements_in', { container: 'columns', section: section.key })}
              elements={(section.columns as FieldDef[] | undefined) ?? []}
              taken={taken}
              labelOf={labelOf}
              onTest={(expr) => testFormula.mutateAsync({ expr })}
              onChange={(next) => update((d) => { d.sections![sectionIndex].columns = next; })}
            />
          ) : null}
        </View>
      )}

      {tab === 'checks' && (
        <GlassCard style={styles.card}>
          <Text style={[styles.subtitle, { color: theme.text }]}>{t('admin.checks_subtitle')}</Text>
          {((definition.checks ?? []) as Check[]).map((c, i) => (
            <View key={i} style={styles.checkRow}>
              <NeuInput label="ID" value={c.id ?? ''} onChangeText={(v) => update((d) => { ((d.checks ?? []) as Check[])[i].id = v; })} />
              <SegmentedControl
                options={[{ value: 'error', label: t('admin.severity_error') }, { value: 'warning', label: t('admin.severity_warning') }]}
                value={c.severity ?? 'error'}
                onChange={(v) => update((d) => { ((d.checks ?? []) as Check[])[i].severity = v; })}
              />
              <NeuInput label={t('admin.expression')} value={c.expr ?? ''} onChangeText={(v) => update((d) => { ((d.checks ?? []) as Check[])[i].expr = v; })} />
              {c.expr ? <FormulaHelp expr={c.expr} labelOf={labelOf} onTest={(expr) => testFormula.mutateAsync({ expr })} /> : null}
              <NeuInput label={t('admin.message_en')} value={c.message?.en ?? ''} onChangeText={(v) => update((d) => { ((d.checks ?? []) as Check[])[i].message = { ...((d.checks as Check[])[i].message), en: v }; })} />
              <NeuInput label={t('admin.message_lg')} value={c.message?.lg ?? ''} onChangeText={(v) => update((d) => { ((d.checks ?? []) as Check[])[i].message = { ...((d.checks as Check[])[i].message), lg: v }; })} />
              <NeuButton title={t('admin.remove_check')} variant="danger" onPress={() => update((d) => { (d.checks as Check[]).splice(i, 1); })} />
            </View>
          ))}
          <NeuButton title={t('admin.add_check')} variant="secondary" onPress={() => update((d) => { (d.checks as Check[]).push({ id: `check_${(d.checks?.length ?? 0) + 1}`, severity: 'error', expr: '', message: { en: '' } }); })} />
        </GlassCard>
      )}

      {tab === 'settings' && (
        <GlassCard style={styles.card}>
          <NeuInput label={t('admin.title_en')} value={label(definition.title)} onChangeText={(v) => update((d) => { d.title = { ...(d.title as object), en: v }; })} />
          <NeuInput label={t('admin.title_lg')} value={(definition.title as { lg?: string })?.lg ?? ''} onChangeText={(v) => update((d) => { d.title = { ...(d.title as object), lg: v }; })} />
          <Text style={[styles.fieldLabel, { color: theme.textSoft }]}>{t('admin.cycle')}</Text>
          <SegmentedControl
            options={[{ value: 'weekly', label: t('admin.cycle_weekly') }, { value: 'monthly', label: t('admin.cycle_monthly') }, { value: 'quarterly', label: t('admin.cycle_quarterly') }, { value: 'biannual', label: t('admin.cycle_biannual') }, { value: 'annual', label: t('admin.cycle_annual') }]}
            value={definition.cycle ?? 'quarterly'}
            onChange={(v) => update((d) => { d.cycle = v; })}
          />
          <Text style={[styles.fieldLabel, { color: theme.textSoft }]}>{t('admin.subject_level')}</Text>
          <SegmentedControl
            options={[{ value: 'district', label: terms.level('district') }, { value: 'zone', label: terms.level('zone') }]}
            value={definition.subject_level ?? 'district'}
            onChange={(v) => update((d) => { d.subject_level = v; })}
          />
          <NeuInput
            label={t('admin.due_offset_label')}
            keyboardType="number-pad"
            value={String((definition as unknown as Record<string, { offset_days?: number }>).due_rule?.offset_days ?? '')}
            onChangeText={(v) => update((d) => { (d as Record<string, unknown>).due_rule = v.trim() === '' ? null : { offset_days: Number(v) }; })}
          />
          <NeuInput label={t('admin.owner_department')} value={definition.owner_department ?? ''} onChangeText={(v) => update((d) => { d.owner_department = v.trim() || null; })} />
          <Text style={[styles.fieldLabel, { color: theme.textSoft }]}>{t('admin.entry_mode')}</Text>
          <SegmentedControl
            options={ENTRY_MODE_OPTIONS.map((m) => ({ value: m, label: t(`admin.entry_mode_${m}`) }))}
            value={definition.entry_mode ?? 'district'}
            onChange={(v) => update((d) => { d.entry_mode = v as FormDefinition['entry_mode']; })}
          />
          <Text style={[styles.fieldLabel, { color: theme.textSoft }]}>{t('admin.print_orientation')}</Text>
          <SegmentedControl
            options={[{ value: 'portrait', label: t('admin.orientation_portrait') }, { value: 'landscape', label: t('admin.orientation_landscape') }]}
            value={definition.print?.orientation ?? 'portrait'}
            onChange={(v) => update((d) => { d.print = { ...d.print, orientation: v as 'portrait' | 'landscape' }; })}
          />
          <Text style={[styles.fieldLabel, { color: theme.textSoft }]}>{t('admin.paper_size')}</Text>
          <SegmentedControl
            options={[{ value: 'A4', label: 'A4' }]}
            value={definition.print?.paper ?? 'A4'}
            onChange={(v) => update((d) => { d.print = { ...d.print, paper: v as 'A4' }; })}
          />
        </GlassCard>
      )}

      {tab === 'preview' && (
        <PreviewPane definition={definition} />
      )}

      {tab === 'json' && (
        <GlassCard style={styles.card}>
          <Text style={[styles.json, { color: theme.text }]}>{JSON.stringify(definition, null, 2)}</Text>
        </GlassCard>
      )}

      <Modal visible={confirm === 'publish'} onClose={() => setConfirm(null)} title={t('admin.publish_draft')}>
        <Text style={[styles.hint, { color: theme.textSoft }]}>
          {t('admin.publish_explainer')}
          {detail.applies_to ? ` — ${t('admin.starting', { label: detail.applies_to.label })}` : ''}
          {' '}{t('admin.publish_explainer2')}
        </Text>
        {dirty ? <Text style={styles.issue}>{t('admin.save_draft_first')}</Text> : null}
        <NeuButton title={t('common.publish')} onPress={publish} disabled={dirty} loading={actions.publish.isPending} />
      </Modal>
      <Modal visible={confirm === 'discard'} onClose={() => setConfirm(null)} title={t('admin.discard_draft')}>
        <Text style={[styles.hint, { color: theme.textSoft }]}>{t('admin.discard_explainer')}</Text>
        <NeuButton title={t('admin.discard_draft')} variant="danger" onPress={discard} loading={actions.discardDraft.isPending} />
      </Modal>
    </Screen>
  );
}

/** Live preview of the draft with generated sample answers (never persisted). */
function PreviewPane({ definition }: { definition: FormDefinition }) {
  const preview = useMemo(() => {
    const answers = generateSampleAnswers(definition);
    return recalculate(definition.sections ?? [], answers);
  }, [definition]);
  return <FormRenderer definition={definition} answers={preview} readOnly />;
}

/** Plain-language summary + server test button under a formula input. */
function FormulaHelp({ expr, labelOf, onTest }: { expr: string; labelOf: (k: string) => string | undefined; onTest: (expr: string) => Promise<unknown> }) {
  const { t } = useTranslation();
  const { theme } = useTheme();
  const [result, setResult] = useState<string | null>(null);
  const summary = summarizeFormula(expr, labelOf);
  return (
    <View>
      {summary.error ? <Text style={styles.issue}>{t('admin.parse_error', { error: summary.error })}</Text> : <Text style={[styles.hint, { color: theme.textSoft }]}>≈ {summary.text}</Text>}
      <Pressable accessibilityRole="button" onPress={() => { setResult(null); void onTest(expr).then((r) => setResult(JSON.stringify((r as { value: unknown }).value ?? (r as { error: string }).error))); }}>
        <Text style={styles.testLink}>{t('admin.test_on_server')}</Text>
      </Pressable>
      {result ? <Text style={[styles.hint, { color: theme.textSoft }]}>{t('admin.server_result', { result })}</Text> : null}
    </View>
  );
}

/** Element list editor: add/remove/reorder fields (or rows/items/columns). */
function ElementList({
  title,
  elements,
  taken,
  labelOf,
  onChange,
  onTest,
}: {
  title: string;
  elements: FieldDef[];
  taken: Set<string>;
  labelOf: (k: string) => string | undefined;
  onChange: (next: FieldDef[]) => void;
  onTest: (expr: string) => Promise<unknown>;
}) {
  const { t } = useTranslation();
  const { theme } = useTheme();
  const patch = (i: number, p: Partial<FieldDef>) => onChange(elements.map((el, j) => (j === i ? { ...el, ...p } : el)));
  const move = (i: number, dir: -1 | 1) => {
    const next = [...elements];
    const target = i + dir;
    if (target < 0 || target >= next.length) return;
    [next[i], next[target]] = [next[target], next[i]];
    onChange(next);
  };

  return (
    <GlassCard style={styles.card}>
      <Text style={[styles.subtitle, { color: theme.text }]}>{title}</Text>
      {elements.map((el, i) => {
        const dupe = el.key ? [...taken].filter((k) => k === el.key).length > 1 : false;
        return (
          <View key={i} style={styles.element}>
            <View style={styles.row}>
              <View style={{ flex: 1 }}>
                <NeuInput
                  label={t('admin.element_key')}
                  value={el.key}
                  error={dupe ? t('admin.duplicate_key') : undefined}
                  onChangeText={(v) => patch(i, { key: v })}
                  autoCapitalize="none"
                />
              </View>
              <View style={styles.elButtons}>
                <Pressable accessibilityRole="button" accessibilityLabel={t('admin.move_up')} onPress={() => move(i, -1)}><Text style={styles.move}>↑</Text></Pressable>
                <Pressable accessibilityRole="button" accessibilityLabel={t('admin.move_down')} onPress={() => move(i, 1)}><Text style={styles.move}>↓</Text></Pressable>
                <Pressable accessibilityRole="button" accessibilityLabel={t('common.remove')} onPress={() => onChange(elements.filter((_, j) => j !== i))}><Text style={styles.remove}>✕</Text></Pressable>
              </View>
            </View>
            <NeuInput label={t('admin.label_en')} value={label(el.label)} onChangeText={(v) => patch(i, { label: { ...(el.label as object), en: v } })} />
            <NeuInput label={t('admin.label_lg')} value={(el.label as { lg?: string })?.lg ?? ''} onChangeText={(v) => patch(i, { label: { ...(el.label as object), lg: v } })} />
            <Text style={[styles.fieldLabel, { color: theme.textSoft }]}>{t('admin.element_type')}</Text>
            <SegmentedControl options={FIELD_TYPES.map((ft) => ({ value: ft, label: t(`field_types.${ft}`, ft) }))} value={el.type ?? 'integer'} onChange={(v) => patch(i, { type: v as FieldDef['type'] })} />
            <View style={styles.row}>
              <NeuInput label={t('common.min')} keyboardType="number-pad" value={el.min === undefined ? '' : String(el.min)} onChangeText={(v) => patch(i, { min: v === '' ? undefined : Number(v) })} />
              <NeuInput label={t('common.max')} keyboardType="number-pad" value={el.max === undefined ? '' : String(el.max)} onChangeText={(v) => patch(i, { max: v === '' ? undefined : Number(v) })} />
            </View>
            {CHOICE.has(el.type ?? '') ? <OptionsEditor options={el.options ?? []} onChange={(options) => patch(i, { options })} /> : null}
            {el.type === 'rating' ? (
              <NeuInput label={t('admin.rating_step')} keyboardType="number-pad" value={el.step === undefined ? '' : String(el.step)} onChangeText={(v) => patch(i, { step: v === '' ? undefined : Number(v) })} />
            ) : null}
            {el.type === 'static_text' ? (
              <NeuInput label={t('admin.static_text_text')} value={label(el.text ?? el.label)} onChangeText={(v) => patch(i, { text: { ...(typeof el.text === 'object' ? el.text : {}), en: v } })} />
            ) : null}
            <View style={styles.toggles}>
              <Toggle label={t('common.required')} value={!!el.required} onChange={(v) => patch(i, { required: v })} />
              <Toggle label={t('forms.na_allowed')} value={!!el.na} onChange={(v) => patch(i, { na: v })} />
              <Toggle label={t('admin.zero_allowed')} value={el.zero !== 'not_allowed'} onChange={(v) => patch(i, { zero: v ? 'allowed' : 'not_allowed' })} />
              <Toggle label={t('admin.carry_forward')} value={!!el.carry_forward} onChange={(v) => patch(i, { carry_forward: v })} />
              <Toggle label={t('forms.read_only')} value={!!el.read_only} onChange={(v) => patch(i, { read_only: v })} />
            </View>
            <NeuInput label={t('admin.formula_calc')} value={el.calc ?? ''} autoCapitalize="none" onChangeText={(v) => patch(i, { calc: v || undefined })} />
            {el.calc ? <FormulaHelp expr={el.calc} labelOf={labelOf} onTest={onTest} /> : null}
          </View>
        );
      })}
      <NeuButton
        title={t('admin.add_element')}
        variant="secondary"
        onPress={() => {
          const k = uniqueKey(suggestKey(`field_${elements.length + 1}`), taken);
          onChange([...elements, { key: k, type: 'integer', label: { en: 'New field' }, required: false }]);
        }}
      />
    </GlassCard>
  );
}

/** Options of a choice field: unique text value and English label per row. */
function OptionsEditor({ options, onChange }: { options: NonNullable<FieldDef['options']>; onChange: (next: NonNullable<FieldDef['options']>) => void }) {
  const { t } = useTranslation();
  const { theme } = useTheme();
  const set = (i: number, p: Partial<{ value: string; label: { en: string } }>) =>
    onChange(options.map((o, j) => (j === i ? { ...o, ...p, label: p.label ?? o.label } : o)));
  return (
    <View>
      <Text style={[styles.fieldLabel, { color: theme.textSoft }]}>{t('admin.options')}</Text>
      {options.map((o, i) => (
        <View key={i} style={styles.row}>
          <NeuInput label={t('admin.option_value')} value={o.value} autoCapitalize="none" onChangeText={(v) => set(i, { value: v })} />
          <NeuInput label={t('admin.option_label')} value={label(o.label)} onChangeText={(v) => set(i, { label: { ...(typeof o.label === 'object' ? o.label : {}), en: v } })} />
          <Pressable accessibilityRole="button" accessibilityLabel={t('common.remove')} onPress={() => onChange(options.filter((_, j) => j !== i))}><Text style={styles.remove}>✕</Text></Pressable>
        </View>
      ))}
      <NeuButton title={t('admin.add_option')} variant="secondary" onPress={() => onChange([...options, { value: `option_${options.length + 1}`, label: { en: '' } }])} />
    </View>
  );
}

function Toggle({ label: text, value, onChange }: { label: string; value: boolean; onChange: (v: boolean) => void }) {
  const { theme } = useTheme();
  return (
    <Pressable accessibilityRole="button" accessibilityState={{ checked: value }} onPress={() => onChange(!value)} style={styles.toggle}>
      <View style={[styles.box, value && styles.boxOn]}>{value ? <Text style={styles.tick}>✓</Text> : null}</View>
      <Text style={[styles.toggleText, { color: theme.text }]}>{text}</Text>
    </Pressable>
  );
}

const styles = StyleSheet.create({
  header: { flexDirection: 'row', marginBottom: 8 },
  title: { fontSize: FontSize.lg, fontWeight: '800' },
  hint: { fontSize: FontSize.sm, marginTop: 2, marginBottom: 8 },
  notice: { marginVertical: 6 },
  actions: { flexDirection: 'row', gap: 8, marginBottom: 8, flexWrap: 'wrap' },
  card: { marginTop: 12 },
  issueCard: { marginVertical: 8, borderColor: Colors.danger, borderWidth: 1 },
  issueTitle: { fontWeight: '700', color: Colors.danger, marginBottom: 4 },
  issue: { color: Colors.danger, fontSize: FontSize.sm, marginVertical: 2 },
  subtitle: { fontWeight: '700', marginBottom: 8 },
  sectionPicker: { marginTop: 12 },
  chip: { minHeight: 44, justifyContent: 'center', paddingHorizontal: 12, paddingVertical: 6, borderRadius: 16, backgroundColor: Colors.white, marginRight: 6, borderWidth: 1, borderColor: Colors.mist },
  chipActive: { backgroundColor: Colors.teal, borderColor: Colors.teal },
  chipText: { fontSize: FontSize.sm, color: Colors.navy },
  chipTextActive: { color: Colors.white, fontWeight: '700' },
  row: { flexDirection: 'row', gap: 8 },
  rowButtons: { flexDirection: 'row', gap: 8, marginTop: 10, flexWrap: 'wrap' },
  fieldLabel: { fontSize: FontSize.sm, marginTop: 10, marginBottom: 4 },
  element: { borderTopWidth: 1, borderTopColor: Colors.mist, paddingTop: 10, marginTop: 10 },
  elButtons: { flexDirection: 'row', gap: 10, alignItems: 'center' },
  move: { fontSize: 18, color: Colors.teal, padding: 4 },
  remove: { fontSize: 16, color: Colors.danger, padding: 4 },
  toggles: { flexDirection: 'row', flexWrap: 'wrap', gap: 12, marginTop: 6 },
  toggle: { flexDirection: 'row', alignItems: 'center', gap: 6, minHeight: 44 },
  box: { width: 20, height: 20, borderRadius: 5, borderWidth: 1, borderColor: Colors.mist, alignItems: 'center', justifyContent: 'center' },
  boxOn: { backgroundColor: Colors.teal, borderColor: Colors.teal },
  tick: { color: Colors.white, fontSize: 12, fontWeight: '700' },
  toggleText: { fontSize: FontSize.sm },
  checkRow: { borderTopWidth: 1, borderTopColor: Colors.mist, paddingTop: 8, marginTop: 8 },
  testLink: { color: Colors.teal, fontSize: FontSize.sm, marginTop: 4 },
  json: { fontFamily: 'monospace', fontSize: 11 },
});
