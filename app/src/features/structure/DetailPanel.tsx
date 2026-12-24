import { useState } from 'react';
import { StyleSheet, Text, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { FontSize, Fonts } from '../../constants/theme';
import { useTerms } from '../../i18n/useTerms';
import { ApiError } from '../../lib/api';
import { useConfig } from '../../lib/ConfigProvider';
import { useTheme } from '../../lib/theme';
import { GlassCard } from '../../ui/GlassCard';
import { NeuButton } from '../../ui/NeuButton';
import { NeuInput } from '../../ui/NeuInput';
import { NeuSelect } from '../../ui/NeuSelect';
import { SegmentedControl } from '../../ui/SegmentedControl';
import { Banner, Tag } from '../settings/parts';
import {
  useStructureTypes, useStructureWrite, type District, type Kind, type StructureChurch, type StructureTree, type Zone,
} from './api';
import { CreateDialog } from './CreateDialog';
import { HistoryDialog } from './HistoryDialog';
import { MoveDialog } from './MoveDialog';
import { canCancelRetirement, contactVisible, findNode, isRetired, isZoneCode, retiresOn, structureWarnings, todayIn, typeChoices, type NodeRef } from './model';
import { dialogStyles, ErrorLine, errorText, WarningsDialog } from './parts';
import { CancelRetirementDialog, RestoreDialog, RetireDialog } from './RetireDialog';

type Item = Zone | District | StructureChurch;
type Dialogs = 'move' | 'retire' | 'restore' | 'cancel_retire' | 'history' | 'add' | null;

/** The right-hand panel (or the phone's detail page): edit, move, retire or restore, history, and add a child. */
export function DetailPanel({ refNode, tree, onNotice }: { refNode: NodeRef; tree: StructureTree | undefined; onNotice: (message: string) => void }) {
  const { t } = useTranslation();
  const { theme } = useTheme();
  const terms = useTerms();
  const { config } = useConfig();
  const today = todayIn(config.signed_in?.calendar.timezone ?? 'UTC');
  const node = findNode(tree, refNode) as Item | undefined;
  const [dialog, setDialog] = useState<Dialogs>(null);

  if (!node) {
    return (
      <GlassCard>
        <Text style={[styles.hint, { color: theme.textSoft }]}>{t('structure.not_in_view')}</Text>
      </GlassCard>
    );
  }

  const retired = isRetired(node, today);
  const retiring = retiresOn(node, today);
  const isZone = refNode.kind === 'zone';
  const station = isZone && (node as Zone).type === 'station';
  const levelName = isZone ? terms.level(station ? 'station' : 'zone') : terms.level(refNode.kind);
  const pending = !isZone ? (node as District | StructureChurch).pending_move : null;
  const pendingTarget = pending ? ('zone' in pending ? pending.zone : pending.district) : null;
  const parentName = refNode.kind === 'district' ? (node as District).zone : refNode.kind === 'church' ? (node as StructureChurch).district : null;
  const addKind: Kind | null = refNode.kind === 'zone' ? 'district' : refNode.kind === 'district' ? 'church' : null;

  const done = (message: string) => { setDialog(null); onNotice(message); };

  return (
    <GlassCard>
      <View style={styles.head}>
        <View style={{ flexShrink: 1 }}>
          <Text accessibilityRole="header" style={[styles.title, { color: theme.text }]}>{node.name}</Text>
          <Text style={[styles.hint, { color: theme.textSoft }]}>{levelName}{parentName ? ` · ${parentName}` : ''}</Text>
        </View>
        <View style={styles.tags}>
          {station ? <Tag label={terms.level('station')} tone="info" /> : null}
          {retired ? <Tag label={t('structure.retired_on', { date: node.retired_on })} tone="warn" /> : null}
          {retiring ? <Tag label={t('structure.retires_on', { date: retiring })} tone="warn" /> : null}
        </View>
      </View>

      {pending ? <Banner tone="info">{t('structure.pending_move', { to: pendingTarget ?? '', date: pending.from_date })}</Banner> : null}

      <ItemForm key={`${refNode.kind}:${refNode.id}`} refNode={refNode} node={node} disabled={retired} onSaved={() => onNotice(t('structure.saved'))} />

      <View style={styles.actions}>
        {addKind ? <NeuButton title={t('structure.add_child', { level: terms.level(addKind) })} variant="secondary" onPress={() => setDialog('add')} disabled={retired || !!retiring} /> : null}
        {!isZone ? <NeuButton title={t('structure.move')} variant="secondary" onPress={() => setDialog('move')} disabled={retired} /> : null}
        {retired
          ? <NeuButton title={t('structure.restore')} onPress={() => setDialog('restore')} />
          : (
            <>
              {canCancelRetirement(node, today) ? <NeuButton title={t('structure.cancel_retirement')} variant="secondary" onPress={() => setDialog('cancel_retire')} /> : null}
              <NeuButton title={t('structure.retire')} variant="danger" onPress={() => setDialog('retire')} />
            </>
          )}
        <NeuButton title={t('structure.history')} variant="ghost" onPress={() => setDialog('history')} />
      </View>

      {dialog === 'move' && !isZone ? (
        <MoveDialog
          kind={refNode.kind as 'district' | 'church'}
          item={{ id: node.id, name: node.name, zone_id: (node as District).zone_id, district_id: (node as StructureChurch).district_id }}
          pending={pending ? { to: pendingTarget ?? '', from_date: pending.from_date } : null}
          onClose={() => setDialog(null)}
          onDone={done}
        />
      ) : null}
      {dialog === 'retire' ? <RetireDialog kind={refNode.kind} item={node} onClose={() => setDialog(null)} onDone={done} /> : null}
      {dialog === 'cancel_retire' ? <CancelRetirementDialog kind={refNode.kind} item={node} onClose={() => setDialog(null)} onDone={done} /> : null}
      {dialog === 'restore' ? <RestoreDialog kind={refNode.kind} item={node} onClose={() => setDialog(null)} onDone={done} /> : null}
      {dialog === 'history' ? <HistoryDialog kind={refNode.kind} item={node} onClose={() => setDialog(null)} /> : null}
      {dialog === 'add' && addKind ? <CreateDialog kind={addKind} parent={node} onClose={() => setDialog(null)} onDone={done} /> : null}
    </GlassCard>
  );
}

/** Edit name / code / type / sort (and a church's location and contacts); only changed fields are sent. */
function ItemForm({ refNode, node, disabled, onSaved }: { refNode: NodeRef; node: Item; disabled: boolean; onSaved: () => void }) {
  const { t } = useTranslation();
  const terms = useTerms();
  const write = useStructureWrite();
  const kind = refNode.kind;
  const types = useStructureTypes(kind === 'zone' ? undefined : kind, true, kind !== 'zone');

  const initial = (): Record<string, string> => {
    if (kind === 'zone') {
      const z = node as Zone;
      return { code: z.code, name: z.name, type: z.type, sort: String(z.sort ?? 0) };
    }
    if (kind === 'district') {
      const d = node as District;
      return { name: d.name, type: d.type ?? '' };
    }
    const c = node as StructureChurch;
    return {
      name: c.name, type: c.type, sort: String(c.sort ?? 0), location: c.location ?? '', contact_name: c.contact_name ?? '',
      contact_phone: c.contact_phone ?? '', contact_email: c.contact_email ?? '',
    };
  };
  const [values, setValues] = useState<Record<string, string>>(initial);
  const [error, setError] = useState<string | null>(null);
  const [fields, setFields] = useState<Record<string, string[]>>({});
  const [warn, setWarn] = useState<string[] | null>(null);

  const set = (k: string, v: string) => setValues((s) => ({ ...s, [k]: v }));
  const base = initial();
  const changed = Object.keys(values).filter((k) => values[k] !== base[k]);
  const valid = values.name.trim() !== '' && (kind !== 'zone' || isZoneCode(values.code));

  const save = (acknowledge: boolean) => {
    setError(null);
    setFields({});
    const body: Record<string, unknown> = {};
    for (const k of changed) {
      const v = values[k];
      if (k === 'sort') body[k] = Number(v) || 0;
      else if (k === 'type' && kind === 'district') body[k] = v === '' ? null : v;
      else if (k === 'code') body[k] = v.trim().toUpperCase();
      else body[k] = v.trim();
    }
    if (acknowledge) body.acknowledge_warnings = true;
    write.update.mutate({ kind, id: node.id, body }, {
      onSuccess: () => {
        setWarn(null);
        // What the server stored is the trimmed value; show that, so the form reads as saved.
        setValues((s) => ({ ...s, ...Object.fromEntries(changed.map((k) => [k, k === 'sort' ? String(Number(s[k]) || 0) : k === 'code' ? s[k].trim().toUpperCase() : s[k].trim()])) }));
        onSaved();
      },
      onError: (e) => {
        const codes = structureWarnings(e);
        if (codes) { setWarn(codes); return; }
        setWarn(null);
        if (e instanceof ApiError && e.fields) setFields(e.fields);
        setError(errorText(t, e));
      },
    });
  };

  const { config } = useConfig();
  const today = todayIn(config.signed_in?.calendar.timezone ?? 'UTC');
  const choices = typeChoices(types.data ?? [], values.type || null, today, (key, name) => terms.typeName(kind === 'district' ? 'district' : 'church', key, name));
  return (
    <View style={styles.form}>
      {kind === 'zone' ? (
        <>
          <SegmentedControl
            options={[{ value: 'zone', label: terms.level('zone') }, { value: 'station', label: terms.level('station') }]}
            value={values.type}
            onChange={(v) => set('type', v)}
            disabled={disabled}
          />
          <View style={{ height: 12 }} />
          <NeuInput label={t('structure.code')} value={values.code} onChangeText={(v) => set('code', v.toUpperCase())} editable={!disabled} maxLength={16} error={fields.code?.[0]} helper={t('structure.code_help')} />
        </>
      ) : null}
      <NeuInput label={t('common.name')} value={values.name} onChangeText={(v) => set('name', v)} editable={!disabled} maxLength={200} error={fields.name?.[0]} />
      {kind !== 'zone' ? (
        <NeuSelect
          label={t('structure.type')}
          value={values.type}
          options={kind === 'district' ? [{ value: '', label: t('structure.no_type') }, ...choices] : choices}
          onChange={(v) => set('type', v)}
          disabled={disabled}
          placeholder={t('structure.no_type')}
          error={fields.type?.[0]}
        />
      ) : null}
      {kind !== 'district' ? (
        <NeuInput label={t('structure.sort')} value={values.sort} onChangeText={(v) => set('sort', v.replace(/[^0-9]/g, ''))} keyboardType="number-pad" editable={!disabled} maxLength={5} helper={t('structure.sort_help')} />
      ) : null}
      {kind === 'church' ? (
        <>
          {contactVisible(values.location, !disabled) ? <NeuInput label={t('structure.location')} value={values.location} onChangeText={(v) => set('location', v)} editable={!disabled} maxLength={200} /> : null}
          {contactVisible(values.contact_name, !disabled) ? <NeuInput label={t('structure.contact_name')} value={values.contact_name} onChangeText={(v) => set('contact_name', v)} editable={!disabled} maxLength={120} /> : null}
          {contactVisible(values.contact_phone, !disabled) ? <NeuInput label={t('structure.contact_phone')} value={values.contact_phone} onChangeText={(v) => set('contact_phone', v)} editable={!disabled} keyboardType="phone-pad" error={fields.contact_phone?.[0]} /> : null}
          {contactVisible(values.contact_email, !disabled) ? <NeuInput label={t('structure.contact_email')} value={values.contact_email} onChangeText={(v) => set('contact_email', v)} editable={!disabled} keyboardType="email-address" autoCapitalize="none" maxLength={191} error={fields.contact_email?.[0]} /> : null}
        </>
      ) : null}
      <ErrorLine>{error}</ErrorLine>
      <View style={dialogStyles.buttons}>
        <NeuButton title={t('common.save')} onPress={() => save(false)} disabled={disabled || !valid || changed.length === 0 || write.update.isPending} loading={write.update.isPending} />
        {changed.length > 0 ? <NeuButton title={t('structure.discard')} variant="secondary" onPress={() => { setValues(initial()); setError(null); }} /> : null}
      </View>
      <WarningsDialog codes={warn} busy={write.update.isPending} onClose={() => setWarn(null)} onConfirm={() => save(true)} />
    </View>
  );
}

const styles = StyleSheet.create({
  head: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'flex-start', gap: 12, marginBottom: 12 },
  title: { fontFamily: Fonts.headingSemi, fontSize: FontSize.lg },
  hint: { fontFamily: Fonts.body, fontSize: FontSize.sm, marginTop: 2 },
  tags: { flexDirection: 'row', flexWrap: 'wrap', gap: 6, justifyContent: 'flex-end' },
  form: { marginTop: 4 },
  actions: { flexDirection: 'row', flexWrap: 'wrap', gap: 10, marginTop: 18 },
});
