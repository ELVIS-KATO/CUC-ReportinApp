import { useState } from 'react';
import { StyleSheet, Text, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { FontSize, Fonts } from '../../constants/theme';
import { ApiError } from '../../lib/api';
import { useTheme } from '../../lib/theme';
import { InlineMessage } from '../../ui/InlineMessage';
import { NeuButton } from '../../ui/NeuButton';
import { NeuInput } from '../../ui/NeuInput';
import { NeuRadioChips } from '../../ui/NeuRadioChips';
import { pickAttachment, useCreateAnnouncement, useUpdateAnnouncement, type Picked } from './api';
import { withReference } from '../../lib/requestRef';
import {
  AUDIENCES, BODY_MAX, EMPTY_COMPOSE, TITLE_MAX, audienceKey, composeFrom, composeReady, editReady,
  type ComposeState, type SentAnnouncement,
} from './model';

/** Writes an announcement (four audiences, an optional attachment), or edits one (`row`). */
export function ComposeForm({ row, onDone }: { row?: SentAnnouncement; onDone?: () => void }) {
  const { t } = useTranslation();
  const { theme } = useTheme();
  const create = useCreateAnnouncement();
  const update = useUpdateAnnouncement();
  const [state, setState] = useState<ComposeState>(() => (row ? composeFrom(row) : EMPTY_COMPOSE));
  const [picked, setPicked] = useState<Picked | null>(null);
  const [removed, setRemoved] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [done, setDone] = useState<string | null>(null);
  const busy = create.isPending || update.isPending;
  const published = !!row?.published_at;
  const ready = row ? editReady(state, row) : composeReady(state);
  const current = !removed && !picked ? row?.attachment ?? null : null;

  const fail = (e: unknown) => setError(e instanceof ApiError ? withReference(t(`announcements.err.${e.code}`, { defaultValue: e.message }), e) : String(e));
  const set = (patch: Partial<ComposeState>) => { setState((s) => ({ ...s, ...patch })); setDone(null); setError(null); };

  const attach = () => {
    setError(null);
    pickAttachment().then((f) => { if (f) { setPicked(f); setRemoved(false); } }).catch(fail);
  };

  const submit = (publish: boolean) => {
    setError(null);
    if (row) {
      update.mutate({ row, state, attachment: picked, removeAttachment: removed }, { onSuccess: () => onDone?.(), onError: fail });
      return;
    }
    create.mutate({ state, publish, attachment: picked }, {
      onSuccess: () => {
        setState(EMPTY_COMPOSE);
        setPicked(null);
        setDone(t(publish ? 'announcements.published_done' : 'announcements.draft_done'));
      },
      onError: fail,
    });
  };

  return (
    <View>
      <NeuInput label={t('admin.announcement_title')} value={state.title} maxLength={TITLE_MAX} onChangeText={(v) => set({ title: v })} />
      <NeuInput label={t('admin.announcement_body')} variant="multiline" value={state.body} maxLength={BODY_MAX} onChangeText={(v) => set({ body: v })} />
      {published ? (
        <Text style={[styles.note, { color: theme.textSoft }]}>{t('announcements.audience_locked', { audience: t(audienceKey(row!.audience_kind)) })}</Text>
      ) : (
        <NeuRadioChips
          label={t('announcements.audience')}
          options={AUDIENCES.map((a) => ({ value: a, label: t(audienceKey(a)) }))}
          value={state.audience}
          onChange={(v) => set({ audience: v as ComposeState['audience'] })}
        />
      )}
      <View style={styles.file}>
        {current ? <Text style={[styles.note, { color: theme.text }]}>{current.name ?? t('announcements.attachment')}</Text> : null}
        {picked ? <Text style={[styles.note, { color: theme.text }]}>{picked.name}</Text> : null}
        <View style={styles.buttons}>
          <NeuButton title={current || picked ? t('announcements.replace_attachment') : t('announcements.add_attachment')} variant="secondary" size="sm" onPress={attach} />
          {current || picked ? (
            <NeuButton title={t('announcements.remove_attachment')} variant="ghost" size="sm" onPress={() => { setPicked(null); if (row?.attachment) setRemoved(true); }} />
          ) : null}
        </View>
        <Text style={[styles.note, { color: theme.textSoft }]}>{t('announcements.attachment_hint')}</Text>
      </View>
      {error ? <InlineMessage kind="error">{error}</InlineMessage> : null}
      {done ? <InlineMessage kind="ok">{done}</InlineMessage> : null}
      <View style={styles.buttons}>
        {row ? (
          <NeuButton title={t('common.save')} disabled={!ready || busy} loading={busy} onPress={() => submit(false)} />
        ) : (
          <>
            <NeuButton title={t('common.publish')} disabled={!ready || busy} onPress={() => submit(true)} />
            <NeuButton title={t('announcements.save_draft')} variant="secondary" disabled={!ready || busy} onPress={() => submit(false)} />
          </>
        )}
      </View>
    </View>
  );
}

const styles = StyleSheet.create({
  note: { fontSize: FontSize.sm, fontFamily: Fonts.body, marginBottom: 8 },
  file: { marginTop: 4, marginBottom: 8 },
  buttons: { flexDirection: 'row', flexWrap: 'wrap', gap: 8, marginTop: 8, marginBottom: 4 },
});
