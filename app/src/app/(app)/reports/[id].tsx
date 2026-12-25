import { useLocalSearchParams } from 'expo-router';
import { useState } from 'react';
import { StyleSheet, Text, TextInput, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { Colors, FontSize, Fonts, Radius } from '../../../constants/theme';
import { useRevisions, useSubmission, useWorkflowAction } from '../../../features/forms/api';
import { PaperPanel } from '../../../features/forms/paper/PaperPanel';
import { FormRenderer } from '../../../features/forms/renderer/FormRenderer';
import { signOffConfirmations } from '../../../features/forms/signOff';
import { formatDateTime } from '../../../lib/format';
import { label } from '../../../features/forms/types';
import { downloadExport } from '../../../features/reports/download';
import { ApiError } from '../../../lib/api';
import { useAuth } from '../../../lib/auth';
import { useConfig } from '../../../lib/ConfigProvider';
import { useTheme } from '../../../lib/theme';
import { GlassCard } from '../../../ui/GlassCard';
import { Modal } from '../../../ui/Modal';
import { NeuButton } from '../../../ui/NeuButton';
import { Screen } from '../../../ui/Screen';
import { SegmentedControl } from '../../../ui/SegmentedControl';
import { printDateTime } from '../../../features/forms/paper/layout';
import { StatusBadge } from '../../../ui/StatusBadge';
import { ErrorState, OfflineBanner, SkeletonBlock } from '../../../ui/states';

/** Report detail — paper-mode render, revisions timeline, workflow actions. */
export default function ReportDetailScreen() {
  const { id } = useLocalSearchParams<{ id: string }>();
  const numId = Number(id);
  const { can } = useAuth();
  const { t, i18n } = useTranslation();
  const { theme } = useTheme();
  const { data: submission, isLoading, error, refetch } = useSubmission(numId);
  const { data: revisions } = useRevisions(numId);
  const action = useWorkflowAction;

  const [returnOpen, setReturnOpen] = useState(false);
  const [note, setNote] = useState('');
  const [actionError, setActionError] = useState<string | null>(null);
  // Prints default to English (the paper originals); the choice shows only when more than one language is enabled.
  const { config } = useConfig();
  const enabledLanguages = config.languages.enabled;
  const [exportLocale, setExportLocale] = useState<string>('en');

  const doReturn = action('return');
  const doReceived = action('received');

  if (isLoading || !submission) {
    return (
      <Screen>
        {error ? (
          error instanceof ApiError && error.status === 0 ? <OfflineBanner /> : <ErrorState message={error.message} onRetry={() => void refetch()} />
        ) : (
          <SkeletonBlock height={220} />
        )}
      </Screen>
    );
  }

  // Phase 1: recipients act per unit; the server says what this caller may do (submission.can).
  const canReturn = (submission.can?.return ?? can('reports.return')) && submission.status === 'submitted';
  const canReceived = (submission.can?.receive ?? can('reports.mark_received')) && submission.status === 'submitted';
  const canExport = can('reports.export');

  const exportFile = async (format: 'pdf' | 'xlsx') => {
    setActionError(null);
    try {
      await downloadExport(`submissions/${numId}/${format}${exportLocale ? `?locale=${exportLocale}` : ''}`, `${submission.reference_no ?? `submission-${numId}`}.${format === 'pdf' ? 'pdf' : 'xlsx'}`);
    } catch (e) {
      setActionError(e instanceof Error ? e.message : 'Export failed');
    }
  };

  const run = (mut: typeof doReturn, body: { id: number; note?: string }, after?: () => void) => {
    setActionError(null);
    mut.mutate(body, {
      onSuccess: () => { setNote(''); after?.(); },
      onError: (e) => setActionError(e.message),
    });
  };

  return (
    <Screen>
      <View style={styles.header}>
        <View style={{ flex: 1 }}>
          <Text style={[styles.title, { color: theme.text }]}>{label(submission.form.title)}</Text>
          <Text style={[styles.sub, { color: theme.textSoft }]}>
            {submission.period?.label} · {submission.district ?? submission.zone ?? ''} · {submission.reference_no ?? 'draft'}
          </Text>
          {submission.received_at ? <Text style={[styles.sub, { color: theme.textSoft }]}>{submission.received_by ? t('reports.received_by', { date: printDateTime(submission.received_at) ?? '', name: submission.received_by.name }) : t('reports.received', { date: printDateTime(submission.received_at) ?? '' })}</Text> : null}
        </View>
        <StatusBadge status={submission.display_status} />
      </View>

      {submission.pastors?.length ? (
        <GlassCard style={{ marginBottom: 12 }}>
          <Text style={[styles.actionsTitle, { color: theme.accent }]}>{t('reports.pastors')}</Text>
          {submission.pastors.map((p, i) => (
            <Text key={i} style={styles.pastorLine}>
              {p.name}{p.phone ? ` · ${p.phone}` : ''}{p.email ? ` · ${p.email}` : ''}
            </Text>
          ))}
        </GlassCard>
      ) : null}

      {submission.receipts?.length ? (
        <GlassCard style={{ marginBottom: 12 }}>
          <Text style={[styles.actionsTitle, { color: theme.accent }]}>{t('reports.receipts')}</Text>
          {submission.receipts.map((r, i) => (
            <Text key={i} style={[styles.sub, { color: theme.text }]}>
              {typeof r.unit === 'string' ? r.unit : r.unit.name ?? r.unit.key} · {t(r.source === 'auto' ? 'reports.receipt_auto' : 'reports.receipt_manual')} · {formatDateTime(r.at, i18n.language)}
            </Text>
          ))}
        </GlassCard>
      ) : null}

      {actionError ? <ErrorState message={actionError} /> : null}

      {(canReturn || canReceived || canExport) ? (
        <View style={styles.actions}>
          {canReturn ? <NeuButton title={t('reports.send_back')} variant="secondary" onPress={() => setReturnOpen(true)} /> : null}
          {canReceived ? (
            <NeuButton
              title={t('reports.mark_received')}
              variant="secondary"
              onPress={() => run(doReceived, { id: numId })}
            />
          ) : null}
          {canExport ? <NeuButton title={t('reports.download_pdf')} variant="secondary" onPress={() => void exportFile('pdf')} /> : null}
          {canExport ? <NeuButton title={t('reports.download_xlsx')} variant="secondary" onPress={() => void exportFile('xlsx')} /> : null}
          {canExport && enabledLanguages.length > 1 ? (
            <View accessibilityLabel={t('reports.download_language')}>
              <SegmentedControl
                options={enabledLanguages.map((l) => ({ value: l, label: l.toUpperCase() }))}
                value={exportLocale}
                onChange={setExportLocale}
              />
            </View>
          ) : null}
        </View>
      ) : null}

      <PaperPanel
        submissionId={numId}
        locale={exportLocale}
        details={(
          <GlassCard>
            <FormRenderer definition={submission.definition!} answers={submission.answers ?? {}} readOnly confirmations={signOffConfirmations(submission)} autoValues={submission.auto_values} />
          </GlassCard>
        )}
      />

      {(revisions ?? []).length > 0 ? (
        <GlassCard style={{ marginTop: 14 }}>
          <Text style={[styles.actionsTitle, { color: theme.accent }]}>{t('reports.history')}</Text>
          {revisions!.map((r, i) => (
            <View key={i} style={[styles.revRow, { borderBottomColor: theme.glassBorder }]}>
              <Text style={styles.revAction}>{r.action}</Text>
              <Text style={[styles.revMeta, { color: theme.textSoft }]}>
                {r.actor?.name ?? t('admin.system_actor')} · {formatDateTime(r.created_at, i18n.language, config.signed_in?.calendar.timezone)}{r.note ? ` — ${r.note}` : ''}
              </Text>
            </View>
          ))}
        </GlassCard>
      ) : null}

      <Modal visible={returnOpen} title={t('reports.send_back_title')} onClose={() => setReturnOpen(false)}>
        <TextInput
          value={note}
          onChangeText={setNote}
          placeholder={t('reports.note_placeholder')}
          placeholderTextColor={theme.textSoft}
          multiline
          style={[styles.noteInput, { backgroundColor: theme.inputBg, color: theme.text, borderColor: theme.borderStrong }]}
        />
        <NeuButton
          title={t('reports.send_back')}
          disabled={note.trim() === '' || doReturn.isPending}
          onPress={() => run(doReturn, { id: numId, note }, () => setReturnOpen(false))}
        />
      </Modal>
    </Screen>
  );
}

const styles = StyleSheet.create({
  header: { flexDirection: 'row', alignItems: 'flex-start', gap: 12, marginBottom: 12 },
  title: { fontSize: FontSize.lg, fontFamily: Fonts.headingExtra },
  sub: { fontSize: FontSize.xs, fontFamily: Fonts.body, marginTop: 2 },
  pastorLine: { fontSize: FontSize.sm, color: Colors.teal, fontFamily: Fonts.body, marginTop: 4 },
  actions: { flexDirection: 'row', gap: 10, marginBottom: 12, flexWrap: 'wrap' },
  actionsTitle: { fontFamily: Fonts.heading, marginBottom: 8, fontSize: FontSize.base },
  revRow: { flexDirection: 'row', gap: 10, paddingVertical: 6, borderBottomWidth: 1 },
  revAction: { width: 90, fontFamily: Fonts.bodySemi, color: Colors.teal, fontSize: FontSize.xs, textTransform: 'uppercase' },
  revMeta: { flex: 1, fontSize: FontSize.xs, fontFamily: Fonts.body },
  noteInput: {
    minHeight: 88,
    borderRadius: Radius.control,
    borderWidth: 1,
    padding: 10,
    fontSize: FontSize.sm,
    fontFamily: Fonts.body,
    textAlignVertical: 'top',
    marginBottom: 12,
  },
  confirmText: { fontSize: FontSize.sm, fontFamily: Fonts.body, marginBottom: 12 },
});
