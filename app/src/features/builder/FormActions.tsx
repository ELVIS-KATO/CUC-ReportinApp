/**
 * "More" in the builder's top bar: duplicate (L150), export and import (design section 6), retire and
 * unretire (D27, L145). Retiring needs an owner request: the IT admin picks the request that carries it.
 * Nothing here deletes anything.
 */
import { useRouter } from 'expo-router';
import { useState } from 'react';
import { StyleSheet, Text, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { FontSize } from '../../constants/theme';
import { ApiError } from '../../lib/api';
import { useTheme } from '../../lib/theme';
import { InlineMessage } from '../../ui/InlineMessage';
import { Modal } from '../../ui/Modal';
import { NeuButton } from '../../ui/NeuButton';
import { NeuInput } from '../../ui/NeuInput';
import { NeuSelect } from '../../ui/NeuSelect';
import { useToast } from '../../ui/ToastProvider';
import { downloadExport } from '../reports/download';
import { label } from '../forms/types';
import { openRequestsOfKind, useDuplicateForm, useRetireActions, type DesignFormDetail } from './api';
import { exportFileName } from './importReport';
import { ImportDialog } from './ImportDialog';

type Dialog = 'menu' | 'duplicate' | 'retire' | 'unretire' | 'import' | null;

export function FormActions({ detail, visible, onClose }: { detail: DesignFormDetail; visible: boolean; onClose: () => void }) {
  const { t } = useTranslation();
  const { theme } = useTheme();
  const router = useRouter();
  const toast = useToast();
  const key = detail.key;
  const [dialog, setDialog] = useState<Dialog>('menu');
  const [error, setError] = useState<string | null>(null);
  const [copy, setCopy] = useState({ key: '', title: '' });
  const [requestId, setRequestId] = useState<string | null>(null);
  const duplicate = useDuplicateForm(key);
  const { retire, unretire } = useRetireActions(key);

  const retired = detail.status === 'retired';
  const version = detail.draft?.version ?? detail.published?.version ?? null;
  const retireRequests = openRequestsOfKind(detail.requests, retired ? ['retire', 'change'] : ['retire']);
  const requestOptions = retireRequests.map((r) => ({ value: String(r.id), label: `#${r.id} ${r.title}` }));
  const chosen = requestId ?? (requestOptions.length === 1 ? requestOptions[0].value : null);

  const close = () => { setDialog('menu'); setError(null); setRequestId(null); onClose(); };
  const fail = (e: unknown) => setError(e instanceof ApiError ? t(`builder.err.${e.code}`, { defaultValue: e.message }) : t('builder.actions.failed'));

  const doExport = async () => {
    setError(null);
    try {
      await downloadExport(`design/forms/${key}/export`, exportFileName(key, version ?? 1));
      toast.success(t('builder.io.exported'));
      close();
    } catch (e) { fail(e); }
  };

  const doDuplicate = () => {
    setError(null);
    duplicate.mutate(
      { key: copy.key.trim(), title: copy.title.trim() },
      { onSuccess: (res) => { close(); router.push(`/(app)/admin/forms/${res.form.key}` as never); }, onError: fail },
    );
  };

  const doRetire = () => {
    if (chosen === null) return;
    setError(null);
    const run = retired ? unretire : retire;
    run.mutate({ request_id: Number(chosen) }, {
      onSuccess: () => { toast.success(retired ? t('builder.actions.unretired') : t('builder.actions.retired')); close(); },
      onError: fail,
    });
  };

  const sub = (d: Dialog) => () => { setError(null); setDialog(d); };
  const back = <NeuButton title={t('common.back')} variant="secondary" onPress={sub('menu')} />;

  if (dialog === 'import') {
    return <ImportDialog visible={visible} onClose={close} mode="draft_of" formKey={key} onOpen={() => close()} />;
  }

  return (
    <Modal visible={visible} onClose={close} title={dialog === 'duplicate' ? t('builder.actions.duplicate') : dialog === 'retire' || dialog === 'unretire' ? (retired ? t('builder.actions.unretire') : t('builder.actions.retire')) : t('builder.actions.more')}>
      <View>
        {dialog === 'menu' ? (
          <View style={styles.menu}>
            <NeuButton title={t('builder.actions.duplicate')} variant="secondary" onPress={() => { setCopy({ key: `${key}_copy`.slice(0, 64), title: `${label(detail.draft?.definition.title ?? detail.published?.definition.title)} (copy)` }); sub('duplicate')(); }} />
            <Text style={[styles.hint, { color: theme.textSoft }]}>{t('builder.actions.duplicate_hint')}</Text>
            <NeuButton title={t('builder.io.export')} variant="secondary" onPress={() => void doExport()} disabled={version === null} />
            <Text style={[styles.hint, { color: theme.textSoft }]}>{t('builder.io.export_hint')}</Text>
            <NeuButton title={t('builder.io.import_draft')} variant="secondary" onPress={sub('import')} disabled={detail.draft !== null} />
            <Text style={[styles.hint, { color: theme.textSoft }]}>{detail.draft ? t('builder.io.import_blocked') : t('builder.io.import_hint')}</Text>
            {detail.published_version !== null ? (
              <>
                <NeuButton title={retired ? t('builder.actions.unretire') : t('builder.actions.retire')} variant={retired ? 'secondary' : 'danger'} onPress={sub(retired ? 'unretire' : 'retire')} />
                <Text style={[styles.hint, { color: theme.textSoft }]}>{retired ? t('builder.actions.unretire_hint') : t('builder.actions.retire_hint')}</Text>
              </>
            ) : null}
            {error ? <InlineMessage kind="error">{error}</InlineMessage> : null}
          </View>
        ) : null}

        {dialog === 'duplicate' ? (
          <View>
            <Text style={[styles.hint, { color: theme.textSoft }]}>{t('builder.actions.duplicate_explainer')}</Text>
            <NeuInput label={t('admin.form_key_label')} value={copy.key} autoCapitalize="none" onChangeText={(v) => setCopy({ ...copy, key: v.replace(/[^a-z0-9_]/g, '') })} />
            <NeuInput label={t('admin.form_title_label')} value={copy.title} onChangeText={(v) => setCopy({ ...copy, title: v })} />
            {error ? <InlineMessage kind="error">{error}</InlineMessage> : null}
            <View style={styles.buttons}>
              <NeuButton title={t('builder.actions.duplicate')} onPress={doDuplicate} loading={duplicate.isPending} disabled={!copy.key.trim() || !copy.title.trim()} />
              {back}
            </View>
          </View>
        ) : null}

        {dialog === 'retire' || dialog === 'unretire' ? (
          <View>
            <Text style={[styles.hint, { color: theme.textSoft }]}>{retired ? t('builder.actions.unretire_explainer') : t('builder.actions.retire_explainer', { date: detail.applies_to?.starts_on ?? '' })}</Text>
            {requestOptions.length === 0 ? (
              <InlineMessage kind="error">{t(retired ? 'builder.actions.need_request_unretire' : 'builder.actions.need_request_retire')}</InlineMessage>
            ) : (
              <NeuSelect label={t('builder.linked_request')} value={chosen} options={requestOptions} placeholder={t('builder.pick_request')} onChange={setRequestId} />
            )}
            {error ? <InlineMessage kind="error">{error}</InlineMessage> : null}
            <View style={styles.buttons}>
              <NeuButton title={retired ? t('builder.actions.unretire') : t('builder.actions.retire')} variant={retired ? 'primary' : 'danger'} onPress={doRetire} loading={retire.isPending || unretire.isPending} disabled={chosen === null} />
              {back}
            </View>
          </View>
        ) : null}
      </View>
    </Modal>
  );
}

const styles = StyleSheet.create({
  menu: { gap: 4 },
  hint: { fontSize: FontSize.sm, marginBottom: 8 },
  buttons: { flexDirection: 'row', gap: 8, marginTop: 12, flexWrap: 'wrap' },
});
