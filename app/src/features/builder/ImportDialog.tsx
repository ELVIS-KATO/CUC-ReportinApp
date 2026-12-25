/**
 * Import a form file (design section 6, F9): choose the `.cucform.json`, send it, read the report of
 * issues and warnings. An import only ever makes a draft; ticks and Home statistics in the file are staged
 * on it for the owner's approval. Web only, like the church CSV import (editing is a desktop job, L153).
 */
import { useState } from 'react';
import { Platform, StyleSheet, Text, View } from 'react-native';
import { useTranslation } from 'react-i18next';
import { useQueryClient } from '@tanstack/react-query';

import { FontSize } from '../../constants/theme';
import { ApiError } from '../../lib/api';
import { useTheme } from '../../lib/theme';
import { InlineMessage } from '../../ui/InlineMessage';
import { Modal } from '../../ui/Modal';
import { NeuButton } from '../../ui/NeuButton';
import { NeuInput } from '../../ui/NeuInput';
import { pickFileWeb, postFile } from '../admin/upload';
import type { ImportResult } from './api';
import { checkExportFile } from './exportFile';
import { importReport } from './importReport';

type Props = {
  visible: boolean;
  onClose: () => void;
  /** `new` makes a new form; `draft_of` makes the next draft of `formKey`. */
  mode: 'new' | 'draft_of';
  formKey?: string;
  onOpen: (key: string) => void;
};

export function ImportDialog({ visible, onClose, mode, formKey, onOpen }: Props) {
  const { t } = useTranslation();
  const { theme } = useTheme();
  const qc = useQueryClient();
  const [file, setFile] = useState<File | null>(null);
  const [key, setKey] = useState('');
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [result, setResult] = useState<ImportResult | null>(null);

  const reset = () => { setFile(null); setKey(''); setError(null); setResult(null); setBusy(false); };
  const close = () => { reset(); onClose(); };

  const pick = async () => {
    const f = await pickFileWeb('.json,application/json');
    if (!f) return;
    // The same first checks as the server, so a damaged or foreign file is refused before it is sent.
    const check = checkExportFile(await f.text());
    if (!check.ok) { setFile(null); setResult(null); setError(t(`builder.io.err.${check.error}`)); return; }
    setFile(f);
    setError(null);
    setResult(null);
  };

  const send = async () => {
    if (!file) return;
    setBusy(true);
    setError(null);
    try {
      const extra: Record<string, string> = { mode };
      if (mode === 'draft_of' && formKey) extra.key = formKey;
      if (mode === 'new' && key.trim() !== '') extra.key = key.trim();
      const res = await postFile<ImportResult>('design/forms/import', 'file', file, extra);
      setResult(res);
      void qc.invalidateQueries({ queryKey: ['design-forms'] });
      if (formKey) void qc.invalidateQueries({ queryKey: ['design-form', formKey] });
    } catch (e) {
      setError(e instanceof ApiError ? t(`builder.io.err.${e.code}`, { defaultValue: e.message }) : t('builder.io.failed'));
    } finally {
      setBusy(false);
    }
  };

  const report = result ? importReport(result) : null;

  return (
    <Modal visible={visible} onClose={close} title={mode === 'new' ? t('builder.io.import_new') : t('builder.io.import_draft')}>
      <View>
        <Text style={[styles.hint, { color: theme.textSoft }]}>{mode === 'new' ? t('builder.io.hint_new') : t('builder.io.hint_draft')}</Text>
        {Platform.OS !== 'web' ? <Text style={[styles.hint, { color: theme.textSoft }]}>{t('builder.io.web_only')}</Text> : null}
        {!result ? (
          <>
            <NeuButton title={file ? t('builder.io.change_file') : t('builder.io.choose_file')} variant="secondary" onPress={() => void pick()} disabled={busy || Platform.OS !== 'web'} />
            {file ? <Text style={[styles.file, { color: theme.text }]}>{file.name}</Text> : null}
            {mode === 'new' ? <NeuInput label={t('builder.io.key_override')} helper={t('builder.io.key_override_hint')} value={key} autoCapitalize="none" onChangeText={(v) => setKey(v.replace(/[^a-z0-9_]/g, ''))} /> : null}
            {error ? <InlineMessage kind="error">{error}</InlineMessage> : null}
            <View style={styles.buttons}>
              <NeuButton title={t('builder.io.import')} onPress={() => void send()} loading={busy} disabled={!file} />
              <NeuButton title={t('common.cancel')} variant="secondary" onPress={close} />
            </View>
          </>
        ) : report ? (
          <View>
            <InlineMessage kind="ok">{t('builder.io.created', { key: result!.form.key })}</InlineMessage>
            <Text style={[styles.hint, { color: theme.textSoft }]}>{t('builder.io.never_publishes')}</Text>
            <Text style={[styles.head, { color: report.errors.length ? theme.danger : theme.text }]}>{t('builder.io.issues', { count: report.errors.length })}</Text>
            {report.errors.map((i, n) => <Text key={`e${n}`} style={[styles.line, { color: theme.danger }]}>{i.path ? `${i.path}: ` : ''}{i.message}</Text>)}
            {report.warnings.length ? <Text style={[styles.head, { color: theme.warnText }]}>{t('builder.io.warnings', { count: report.warnings.length })}</Text> : null}
            {report.warnings.map((i, n) => <Text key={`w${n}`} style={[styles.line, { color: theme.warnText }]}>{i.path ? `${i.path}: ` : ''}{i.message}</Text>)}
            {report.dropped.length ? <Text style={[styles.head, { color: theme.warnText }]}>{t('builder.io.dropped', { count: report.dropped.length })}</Text> : null}
            {report.dropped.map((w, n) => <Text key={`d${n}`} style={[styles.line, { color: theme.warnText }]}>{t(`builder.io.warn.${w.code}`, { defaultValue: w.code, what: w.key ?? w.field_key ?? '' })}</Text>)}
            <View style={styles.buttons}>
              <NeuButton title={t('builder.io.open_draft')} onPress={() => { const k = result!.form.key; close(); onOpen(k); }} />
              <NeuButton title={t('common.close')} variant="secondary" onPress={close} />
            </View>
          </View>
        ) : null}
      </View>
    </Modal>
  );
}

const styles = StyleSheet.create({
  hint: { fontSize: FontSize.sm, marginBottom: 8 },
  file: { fontSize: FontSize.sm, fontWeight: '700', marginVertical: 8 },
  head: { fontSize: FontSize.sm, fontWeight: '800', marginTop: 10 },
  line: { fontSize: FontSize.sm, marginVertical: 2 },
  buttons: { flexDirection: 'row', gap: 8, marginTop: 12, flexWrap: 'wrap' },
});
