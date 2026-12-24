import { useState } from 'react';
import { StyleSheet, Text, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { useConfig } from '../../lib/ConfigProvider';
import { useTheme } from '../../lib/theme';
import { NeuButton } from '../../ui/NeuButton';
import { Banner } from '../settings/parts';
import { previewRetire, useStructureWrite, type Kind, type RetirePreview } from './api';
import { activeChildren, canConfirmRetire, dateTooEarly, isIsoDate, restoreFromDate, retirePreviewGroups, todayIn } from './model';
import { Dialog, DateField, dialogStyles, ErrorLine, errorText, GroupBlock, refusalText } from './parts';

type Props = { kind: Kind; item: { id: number; name: string }; onClose: () => void; onDone: (message: string) => void };

/** Retire from a date: preview what leaves the lists and what blocks, then confirm. */
export function RetireDialog({ kind, item, onClose, onDone }: Props) {
  const { t } = useTranslation();
  const { theme } = useTheme();
  const { config } = useConfig();
  const write = useStructureWrite();
  const [date, setDate] = useState(() => todayIn(config.signed_in?.calendar.timezone ?? 'UTC'));
  const [shown, setShown] = useState<{ key: string; preview: RetirePreview } | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [minDate, setMinDate] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const [kids, setKids] = useState<{ count: number; items: { kind: string; id: number; name: string }[] } | null>(null);
  const preview = shown && shown.key === date ? shown.preview : null;
  const dateOk = isIsoDate(date);

  const run = async (forDate = date) => {
    setBusy(true);
    setError(null);
    setKids(null);
    try {
      setShown({ key: forDate, preview: await previewRetire(kind, item.id, forDate) });
    } catch (e) {
      const early = dateTooEarly(e);
      if (early) setMinDate(early.minDate);
      setError(errorText(t, e));
    } finally {
      setBusy(false);
    }
  };

  const confirm = async () => {
    setBusy(true);
    setError(null);
    try {
      await write.retire.mutateAsync({ kind, id: item.id, retired_on: date });
      onDone(t('structure.retired_done', { name: item.name, date }));
    } catch (e) {
      setShown(null); // a failed confirm needs a fresh preview before it can be tried again
      setKids(activeChildren(e));
      const early = dateTooEarly(e);
      if (early) setMinDate(early.minDate);
      setError(errorText(t, e));
    } finally {
      setBusy(false);
    }
  };

  const groups = preview ? retirePreviewGroups(preview) : [];
  const applyDate = (d: string) => { setDate(d); setMinDate(null); void run(d); };

  return (
    <Dialog visible title={t('structure.retire_title', { name: item.name })} onClose={onClose}
      footer={(
        <>
        <NeuButton title={t('common.cancel')} variant="secondary" onPress={onClose} />
        {!preview ? (
          <NeuButton title={t('structure.preview')} onPress={() => void run()} disabled={!dateOk || busy} loading={busy} />
        ) : (
          <NeuButton title={t('structure.confirm_retire')} variant="danger" onPress={() => void confirm()} disabled={!canConfirmRetire(preview, busy)} loading={busy} />
        )}
        </>
      )}
    >
      <Text style={[dialogStyles.line, { color: theme.textSoft }]}>{t('structure.retire_intro')}</Text>
      <DateField
        label={t('structure.retire_date')}
        value={date}
        onChange={(v) => { setDate(v); setError(null); setMinDate(null); }}
        error={date !== '' && !dateOk ? t('structure.date_invalid') : undefined}
        helper={t('structure.retire_date_help')}
      />
      <ErrorLine>{error}</ErrorLine>
      {kids && !preview ? (
        <View style={styles.kids}>
          {kids.items.map((c) => <Text key={`${c.kind}-${c.id}`} style={[dialogStyles.line, { color: theme.text }]}>• {c.name}</Text>)}
          {kids.count > kids.items.length ? <Text style={[dialogStyles.line, { color: theme.textSoft }]}>{t('structure.and_more', { count: kids.count - kids.items.length })}</Text> : null}
        </View>
      ) : null}
      {minDate ? (
        <View style={dialogStyles.row}>
          <Text style={[dialogStyles.line, { color: theme.text, marginBottom: 0 }]}>{t('structure.earliest', { date: minDate })}</Text>
          <NeuButton title={t('structure.use_date', { date: minDate })} variant="secondary" onPress={() => applyDate(minDate)} />
        </View>
      ) : null}
      {preview ? (
        <View>
          <Banner tone={preview.allowed && !preview.refusal && preview.active_children.count === 0 ? 'info' : 'error'}>
            {preview.refusal && preview.refusal !== 'has_active_children'
              ? refusalText(t, preview.refusal, { min: preview.min_date, count: preview.active_children.count })
              : preview.active_children.count > 0
              ? t('structure.has_children', { count: preview.active_children.count })
              : preview.allowed ? t('structure.retire_ok', { date: preview.retired_on }) : t('structure.not_allowed', { date: preview.min_date })}
          </Banner>
          {preview.active_children.count > 0 ? (
            <View style={styles.kids}>
              {preview.active_children.items.map((c) => (
                <Text key={`${c.kind}-${c.id}`} style={[dialogStyles.line, { color: theme.text }]}>• {c.name}</Text>
              ))}
              <Text style={[dialogStyles.line, { color: theme.textSoft }]}>{t('structure.children_hint')}</Text>
            </View>
          ) : null}
          {(!preview.allowed || preview.refusal === 'date_too_early') && preview.suggested_date !== preview.retired_on ? (
            <View style={dialogStyles.row}>
              <NeuButton title={t('structure.use_date', { date: preview.suggested_date })} variant="secondary" onPress={() => applyDate(preview.suggested_date)} />
            </View>
          ) : null}
          {groups.map((g) => <GroupBlock key={g.key} title={t(`structure.group.retire_${g.key}`)} count={g.list.count} tone={g.tone} list={g.list} />)}
          <Text style={[dialogStyles.line, { color: theme.textSoft }]}>{t('structure.retire_keeps')}</Text>
        </View>
      ) : null}
    </Dialog>
  );
}

/** Restore from a date (blank = the earliest allowed date). */
export function RestoreDialog({ kind, item, onClose, onDone }: Props) {
  const { t } = useTranslation();
  const { theme } = useTheme();
  const write = useStructureWrite();
  const [date, setDate] = useState('');
  const [error, setError] = useState<string | null>(null);
  const [minDate, setMinDate] = useState<string | null>(null);
  const dateOk = date === '' || isIsoDate(date);

  const confirm = () => {
    setError(null);
    write.restore.mutate(
      { kind, id: item.id, from_date: restoreFromDate(date) },
      {
        onSuccess: () => onDone(t('structure.restored_done', { name: item.name })),
        onError: (e) => {
          const early = dateTooEarly(e);
          setMinDate(early ? early.minDate : null);
          setError(errorText(t, e));
        },
      },
    );
  };

  return (
    <Dialog visible title={t('structure.restore_title', { name: item.name })} onClose={onClose}
      footer={(
        <>
        <NeuButton title={t('common.cancel')} variant="secondary" onPress={onClose} />
        <NeuButton title={t('structure.confirm_restore')} onPress={() => confirm()} disabled={!dateOk || write.restore.isPending} loading={write.restore.isPending} />
        </>
      )}
    >
      <Text style={[dialogStyles.line, { color: theme.textSoft }]}>{t('structure.restore_intro')}</Text>
      <DateField label={t('structure.restore_date')} value={date} onChange={(v) => { setDate(v); setError(null); setMinDate(null); }} error={!dateOk ? t('structure.date_invalid') : undefined} helper={t('structure.restore_date_help')} />
      <ErrorLine>{error}</ErrorLine>
      {minDate ? (
        <View style={dialogStyles.row}>
          <Text style={[dialogStyles.line, { color: theme.text, marginBottom: 0 }]}>{t('structure.earliest', { date: minDate })}</Text>
          <NeuButton title={t('structure.use_date', { date: minDate })} variant="secondary" onPress={() => setDate(minDate)} />
        </View>
      ) : null}
    </Dialog>
  );
}

/** Cancel a retirement that has not started yet (L86): the restore route with no date; the parent may refuse (`parent_retired`). */
export function CancelRetirementDialog({ kind, item, onClose, onDone }: Props & { item: { id: number; name: string; retired_on?: string | null } }) {
  const { t } = useTranslation();
  const { theme } = useTheme();
  const write = useStructureWrite();
  const [error, setError] = useState<string | null>(null);

  const confirm = () => {
    setError(null);
    write.restore.mutate(
      { kind, id: item.id },
      {
        onSuccess: () => onDone(t('structure.retirement_cancelled_done', { name: item.name })),
        onError: (e) => setError(errorText(t, e)),
      },
    );
  };

  return (
    <Dialog visible title={t('structure.cancel_retirement_title', { name: item.name })} onClose={onClose}
      footer={(
        <>
        <NeuButton title={t('common.close')} variant="secondary" onPress={onClose} />
        <NeuButton title={t('structure.confirm_cancel_retirement')} onPress={confirm} disabled={write.restore.isPending} loading={write.restore.isPending} />
        </>
      )}
    >
      <Text style={[dialogStyles.line, { color: theme.text }]}>{t('structure.cancel_retirement_intro', { date: item.retired_on ?? '' })}</Text>
      <ErrorLine>{error}</ErrorLine>
    </Dialog>
  );
}

const styles = StyleSheet.create({
  kids: { marginBottom: 8 },
});
