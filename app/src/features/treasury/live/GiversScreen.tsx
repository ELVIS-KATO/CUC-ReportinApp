import { useState } from 'react';
import { StyleSheet, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { mayOpen } from '../../../lib/adminAccess';
import { useAuth } from '../../../lib/auth';
import { useCurrentChurch } from '../../../lib/CurrentChurchProvider';
import { useChurchDescription } from './ChurchPicker';
import { Combobox } from '../../../ui/Combobox';
import { DataTable, type DataColumn } from '../../../ui/DataTable';
import { Modal } from '../../../ui/Modal';
import { NeuButton } from '../../../ui/NeuButton';
import { NeuCheckbox } from '../../../ui/NeuCheckbox';
import { NeuInput } from '../../../ui/NeuInput';
import { PageHeader } from '../../../ui/PageHeader';
import { Screen } from '../../../ui/Screen';
import { SegmentedControl } from '../../../ui/SegmentedControl';
import { LoadNotice, SkeletonBlock } from '../../../ui/states';
import { useGivers, useLocalFunds, useMerges, useProposeLocalFund, useProposeMerge, useRenameLocalFund, useDecideLocalFund, useUpdateGiver } from './api';
import { AddGiverForm } from './GiverDialogs';
import { MergeList } from './MergeList';
import { maySeeGiverNames, mayProposeMerges, pendingMerge, type Giver, type LocalFund } from './model';
import { Line, Panel, Pill, useErrorText, NoAccess } from './parts';

/** Givers (L303): the church's list, new givers with the notice, corrections, merge proposals and the church's local funds. */
export function GiversScreen() {
  const { church } = useCurrentChurch();
  // Another church: the search, the page and any open dialog are dropped with the list.
  return <ChurchGivers key={church?.id ?? 0} />;
}

function ChurchGivers() {
  const { user, can } = useAuth();
  const { church } = useCurrentChurch();
  const describe = useChurchDescription();
  const { t } = useTranslation();
  const allowed = !!user && maySeeGiverNames(user.roles, can) && mayOpen('/treasury', can);
  const manage = !!user && mayProposeMerges(user.roles, can);
  const [text, setText] = useState('');
  const [page, setPage] = useState(1);
  const [merged, setMerged] = useState(false);
  const q = text.trim().length >= 2 ? text.trim() : undefined;
  const list = useGivers(church?.id, { q, page: q ? undefined : page, include_merged: merged || undefined }, allowed);
  const merges = useMerges({ church: church?.id }, allowed && church !== undefined);
  const [adding, setAdding] = useState(false);
  const [editing, setEditing] = useState<Giver | null>(null);
  const [merging, setMerging] = useState(false);
  if (!allowed || !church) return <NoAccess />;

  const givers = list.data?.data ?? [];
  const meta = list.data?.meta;
  const columns: DataColumn<Giver>[] = [
    { key: 'name', label: t('common.name'), value: (g) => g.name, flex: 2 },
    { key: 'gender', label: t('p11.givers.gender'), value: (g) => t(`p11.givers.gender_${g.gender}`) },
    { key: 'merged', label: t('p11.givers.merged_into'), value: (g) => g.merged_into?.name ?? '' },
    ...(manage ? [{ key: 'edit', label: '', render: (g: Giver) => g.merged_into || g.anonymised ? null : <NeuButton title={t('p11.givers.correct')} size="sm" variant="ghost" onPress={() => setEditing(g)} /> } satisfies DataColumn<Giver>] : []),
  ];
  const pages = meta ? Math.max(1, Math.ceil(meta.total / meta.per_page)) : 1;

  return (
    <Screen>
      <PageHeader
        title={t('p11.givers.title')}
        description={describe(t('p11.givers.private_note'))}
        actions={manage && church ? (
          <>
            <NeuButton title={t('p11.givers.new')} size="sm" onPress={() => setAdding(true)} />
            <NeuButton title={t('p11.merge.propose')} size="sm" variant="secondary" onPress={() => setMerging(true)} />
          </>
        ) : undefined}
      />
      <NeuInput label={t('p11.givers.search_label')} value={text} onChangeText={(v) => { setText(v); setPage(1); }} autoCorrect={false} />
      <NeuCheckbox label={t('p11.givers.show_merged')} value={merged} onChange={setMerged} />
      <LoadNotice of={list} />
      {list.isLoading ? <SkeletonBlock lines={6} /> : (
        <DataTable columns={columns} rows={givers} rowKey={(g) => g.id} sortable={false} emptyTitle={t(q ? 'p11.givers.no_match' : 'p11.givers.empty')} />
      )}
      {!q && meta && pages > 1 ? (
        <View style={styles.pager}>
          <NeuButton title={t('common.back')} size="sm" variant="secondary" disabled={page <= 1} onPress={() => setPage((p) => p - 1)} />
          <Line>{t('p11.common.page', { page, pages })}</Line>
          <NeuButton title={t('common.next')} size="sm" variant="secondary" disabled={page >= pages} onPress={() => setPage((p) => p + 1)} />
        </View>
      ) : null}

      {(merges.data ?? []).length > 0 ? (
        <View style={styles.block}>
          <Line strong>{t('p11.merge.title')}</Line>
          <MergeList merges={merges.data ?? []} />
        </View>
      ) : null}

      {church ? <LocalFundsPanel church={church.id} manage={manage} /> : null}

      <Modal visible={adding} title={t('p11.givers.new')} onClose={() => setAdding(false)}>
        {church && adding ? <AddGiverForm church={church.id} initialName="" onAdded={() => setAdding(false)} onUse={() => setAdding(false)} onCancel={() => setAdding(false)} /> : null}
      </Modal>
      <Modal visible={editing !== null} title={t('p11.givers.correct')} onClose={() => setEditing(null)}>
        {editing && church ? <EditGiver church={church.id} giver={editing} onDone={() => setEditing(null)} /> : null}
      </Modal>
      <Modal visible={merging} title={t('p11.merge.propose')} onClose={() => setMerging(false)}>
        {merging && church ? <ProposeMerge church={church.id} onDone={() => setMerging(false)} /> : null}
      </Modal>
    </Screen>
  );
}

function EditGiver({ church, giver, onDone }: { church: number; giver: Giver; onDone: () => void }) {
  const { t } = useTranslation();
  const errorText = useErrorText();
  const update = useUpdateGiver(church);
  const [name, setName] = useState(giver.name);
  const [gender, setGender] = useState<'M' | 'F'>(giver.gender);
  return (
    <View>
      <NeuInput label={t('common.name')} value={name} onChangeText={setName} autoCapitalize="words" />
      <SegmentedControl accessibilityLabel={t('p11.givers.gender')} value={gender} onChange={(v) => setGender(v as 'M' | 'F')} options={[{ value: 'F', label: t('p11.givers.gender_F') }, { value: 'M', label: t('p11.givers.gender_M') }]} />
      <Line soft>{t('p11.givers.correct_hint')}</Line>
      {update.error ? <Line>{errorText(update.error)}</Line> : null}
      <NeuButton title={t('common.save')} loading={update.isPending} disabled={name.trim().length < 2} onPress={() => update.mutate({ id: giver.id, name: name.trim(), gender }, { onSuccess: onDone })} />
    </View>
  );
}

function ProposeMerge({ church, onDone }: { church: number; onDone: () => void }) {
  const { t } = useTranslation();
  const errorText = useErrorText();
  const all = useGivers(church, { per_page: 200 });
  const propose = useProposeMerge(church);
  const [keep, setKeep] = useState<string | null>(null);
  const [drop, setDrop] = useState<string | null>(null);
  const [note, setNote] = useState('');
  const merges = useMerges({ church }, true);
  // After a refusal or no answer the list is read again; a proposal that is there is shown, not sent twice.
  const waiting = propose.error && keep && drop ? pendingMerge(merges.data, Number(keep), Number(drop)) : undefined;
  const options = (all.data?.data ?? []).filter((g) => !g.anonymised).map((g) => ({ value: String(g.id), label: g.name }));
  return (
    <View>
      <Line soft>{t('p11.merge.hint')}</Line>
      <Combobox label={t('p11.merge.keep')} options={options} value={keep} onChange={setKeep} />
      <Combobox label={t('p11.merge.duplicate')} options={options.filter((o) => o.value !== keep)} value={drop} onChange={setDrop} />
      <NeuInput label={t('p11.common.note_optional')} value={note} onChangeText={setNote} />
      {waiting ? (
        <View>
          <Line>{t('p11.merge.already_waiting')}</Line>
          <MergeList merges={[waiting]} />
        </View>
      ) : propose.error ? <Line>{errorText(propose.error)}</Line> : null}
      <NeuButton title={t('p11.merge.send')} loading={propose.isPending} disabled={!keep || !drop || keep === drop || !!waiting} onPress={() => propose.mutate({ keep_id: Number(keep), merge_id: Number(drop), note: note.trim() || undefined }, { onSuccess: onDone })} />
    </View>
  );
}

/** The church's own local funds (L304.2, P49): proposed by the treasurer, approved by the pastor. */
function LocalFundsPanel({ church, manage }: { church: number; manage: boolean }) {
  const { t } = useTranslation();
  const errorText = useErrorText();
  const funds = useLocalFunds(church);
  const propose = useProposeLocalFund(church);
  const rename = useRenameLocalFund();
  const decide = useDecideLocalFund();
  const [name, setName] = useState('');
  const [renaming, setRenaming] = useState<LocalFund | null>(null);
  const [newName, setNewName] = useState('');
  const rows = (funds.data?.data ?? []).filter((f) => f.status !== 'retired');
  const full = funds.data ? rows.filter((f) => f.status !== 'refused').length >= funds.data.max : false;
  return (
    <Panel title={t('p11.funds.title')} hint={t('p11.funds.hint')}>
      {rows.map((f) => (
        <View key={f.id} style={styles.fund}>
          <Line strong style={styles.fundName}>{f.label}</Line>
          <Pill tone={f.status === 'approved' ? 'received' : f.status === 'refused' ? 'returned' : 'due_soon'} label={t(`p11.funds.status_${f.status}`)} />
          {manage ? <NeuButton title={t('p11.funds.rename')} size="sm" variant="ghost" onPress={() => { setRenaming(f); setNewName(f.label); }} /> : null}
          {manage ? <NeuButton title={t('p11.funds.retire')} size="sm" variant="ghost" onPress={() => decide.mutate({ id: f.id, action: 'retire' })} /> : null}
        </View>
      ))}
      {manage && !full ? (
        <View>
          <NeuInput label={t('p11.funds.new_name')} value={name} onChangeText={setName} />
          {propose.error ? <Line>{errorText(propose.error)}</Line> : null}
          <NeuButton title={t('p11.funds.propose')} size="sm" variant="secondary" disabled={name.trim().length < 2 || propose.isPending} onPress={() => propose.mutate(name.trim(), { onSuccess: () => setName('') })} />
        </View>
      ) : null}
      {decide.error ? <Line>{errorText(decide.error)}</Line> : null}
      <Modal visible={renaming !== null} title={t('p11.funds.rename')} onClose={() => setRenaming(null)}>
        <NeuInput label={t('p11.funds.new_name')} value={newName} onChangeText={setNewName} />
        {rename.error ? <Line>{errorText(rename.error)}</Line> : null}
        <NeuButton title={t('common.save')} disabled={newName.trim().length < 2 || rename.isPending} onPress={() => renaming && rename.mutate({ id: renaming.id, label: newName.trim() }, { onSuccess: () => setRenaming(null) })} />
      </Modal>
    </Panel>
  );
}

const styles = StyleSheet.create({
  pager: { flexDirection: 'row', gap: 12, alignItems: 'center', justifyContent: 'center', marginTop: 8 },
  block: { marginTop: 16 },
  fund: { flexDirection: 'row', flexWrap: 'wrap', alignItems: 'center', gap: 8, marginBottom: 6 },
  fundName: { minWidth: 120 },
});
