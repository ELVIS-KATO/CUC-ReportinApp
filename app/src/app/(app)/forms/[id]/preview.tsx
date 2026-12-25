import { router, useLocalSearchParams } from 'expo-router';
import { useEffect, useState } from 'react';
import { Pressable, StyleSheet, Text, TextInput, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { FontSize, Radius } from '../../../../constants/theme';
import { usePreview, useSubmission, useSubmit } from '../../../../features/forms/api';
import { PaperPanel } from '../../../../features/forms/paper/PaperPanel';
import { FormRenderer } from '../../../../features/forms/renderer/FormRenderer';
import { pickAndUploadAttachment } from '../../../../features/forms/upload';
import { label, type Answers, type FormDefinition, type Violation } from '../../../../features/forms/types';
import { ApiError } from '../../../../lib/api';
import { useAuth } from '../../../../lib/auth';
import { useTheme } from '../../../../lib/theme';
import { isOnline } from '../../../../offline/net';
import { GlassCard } from '../../../../ui/GlassCard';
import { NeuButton } from '../../../../ui/NeuButton';
import { Screen } from '../../../../ui/Screen';
import { ErrorState, SkeletonBlock } from '../../../../ui/states';

/** Up to four headline figures for the summary card: table totals first, then *total* scalars. */
function keyFigures(definition: FormDefinition | undefined, answers: Answers | undefined): { label: string; value: string }[] {
  const out: { label: string; value: string }[] = [];
  if (!definition || !answers) return out;
  const fmt = (v: unknown) => typeof v === 'number' ? v.toLocaleString() : null;

  for (const s of definition.sections) {
    if (out.length >= 4) break;
    const letter = s.letter ?? s.id ?? '';
    const data = answers[s.key];
    if (data && typeof data === 'object' && !Array.isArray(data)) {
      const totals = (data as Record<string, unknown>)._totals;
      if (totals && typeof totals === 'object') {
        for (const col of s.columns ?? []) {
          const text = fmt((totals as Record<string, unknown>)[col.key]);
          if (text !== null) { out.push({ label: `${letter} ${label(col.label)}`.trim(), value: text }); break; }
        }
        continue;
      }
      const d = data as Record<string, unknown>;
      for (const f of [...(s.fields ?? []), ...(s.items ?? []), ...(s.rows ?? [])]) {
        if (!/total/i.test(f.key)) continue;
        const text = fmt(d[f.key]);
        if (text !== null) { out.push({ label: `${letter} ${label(f.label)}`.trim(), value: text }); break; }
      }
    }
  }
  return out;
}

/**
 * Preview & submit — paper-like read-only render, blank-field markers, errors
 * block submit, warnings each need "I have checked this" (+optional note).
 */
export default function PreviewScreen() {
  const { id } = useLocalSearchParams<{ id: string }>();
  const { t } = useTranslation();
  const { theme } = useTheme();
  const { user } = useAuth();
  const numId = Number(id);
  const { data: submission } = useSubmission(numId);
  const preview = usePreview();
  const submit = useSubmit();

  const [ack, setAck] = useState<Record<string, boolean>>({});
  const [notes, setNotes] = useState<Record<string, string>>({});
  const [confirm, setConfirm] = useState(false);
  const [showFull, setShowFull] = useState(false);
  const [submitted, setSubmitted] = useState<string | null>(null);
  const [submitError, setSubmitError] = useState<string | null>(null);
  const [attaching, setAttaching] = useState(false);

  // eslint-disable-next-line react-hooks/exhaustive-deps -- run once per id
  useEffect(() => { if (numId) preview.mutate(numId); }, [numId]);

  const result = preview.data;
  const errors = (result?.violations ?? []).filter((v) => v.severity === 'error');
  const warnings = (result?.violations ?? []).filter((v) => v.severity === 'warning');
  const missing = new Set(result?.completeness.missing ?? []);
  const allAcked = warnings.every((w) => ack[warningKey(w)]);
  const canSubmit = missing.size === 0 && errors.length === 0 && allAcked && confirm && !submit.isPending;
  const sectionCount = (submission?.definition?.sections ?? []).filter((s) => !s.review_panel).length;
  const figures = keyFigures(submission?.definition, result?.answers);

  if (!submission) return <Screen><SkeletonBlock height={200} /></Screen>;

  const doSubmit = () => {
    setSubmitError(null);
    void isOnline().then((online) => {
      if (!online) {
        setSubmitError(t('fill.offline_submit_blocked'));
        return;
      }
      submit.mutate(
        {
          id: numId,
          acknowledged_warnings: warnings.filter((w) => ack[warningKey(w)]).map(warningKey),
          warning_notes: Object.fromEntries(Object.entries(notes).filter(([, v]) => v.trim() !== '')),
        },
        {
          onSuccess: (d) => setSubmitted(d.submission.reference_no ?? `#${d.submission.id}`),
          onError: (e) => setSubmitError(
            e instanceof ApiError && e.code === 'already_submitted'
              ? t('fill.already_submitted')
              : e.message,
          ),
        },
      );
    });
  };

  return (
    <Screen>
      <Pressable accessibilityRole="button" onPress={() => (router.canGoBack() ? router.back() : router.replace('/(app)/forms' as never))}>
        <Text style={[styles.backLink, { color: theme.textSoft }]}>‹ {t('fill.back_to_form')}</Text>
      </Pressable>
      <Text style={[styles.title, { color: theme.text }]}>{t('fill.preview_submit_title')}</Text>
      <Text style={[styles.sub, { color: theme.textSoft }]}>
        {label(submission.form.title)} · {submission.period?.label} · {submission.district ?? submission.zone ?? ''}
      </Text>

      {submitted ? (
        <GlassCard style={{ marginTop: 16 }}>
          <Text style={[styles.successTitle, { color: theme.good }]}>{t('fill.submitted_title')}</Text>
          <Text style={[styles.sub, { color: theme.textSoft }]}>{t('fill.reference_number')}</Text>
          <Text style={[styles.refNo, { color: theme.text }]}>{submitted}</Text>
          <NeuButton title={t('fill.back_to_my_forms')} onPress={() => router.replace('/(app)/forms' as never)} />
        </GlassCard>
      ) : preview.isError ? (
        <ErrorState message={preview.error.message} />
      ) : preview.isPending || !result ? (
        <SkeletonBlock height={220} />
      ) : (
        <>
          {missing.size === 0 && errors.length === 0 ? (
            <GlassCard style={[styles.okCard, { borderColor: theme.okBorder }]}>
              <Text style={[styles.okTitle, { color: theme.good }]}>✓ {t('fill.all_sections_complete', { count: sectionCount })}</Text>
              <Text style={[styles.okSub, { color: theme.textSoft }]}>
                {warnings.length > 0
                  ? t('fill.warnings_pending', { count: warnings.length })
                  : t('fill.nothing_sent')}
              </Text>
            </GlassCard>
          ) : (
            <GlassCard style={[styles.errorCard, { borderColor: theme.dangerBorder }]}>
              <Text style={[styles.errorTitle, { color: theme.danger }]}>{t('fill.incomplete')}</Text>
              <Text style={[styles.errorText, { color: theme.text }]}>
                {missing.size > 0 ? t('fill.missing_count', { count: missing.size }) : null}
                {errors.length > 0 ? ` ${t('fill.errors_title')}` : null}
              </Text>
              <NeuButton title={t('fill.back_to_form')} variant="secondary" onPress={() => (router.canGoBack() ? router.back() : router.replace('/(app)/forms' as never))} />
            </GlassCard>
          )}

          <GlassCard style={{ marginTop: 12 }}>
            {figures.map((f, i) => (
              <View key={i} style={[styles.figureRow, { borderBottomColor: theme.glassBorder }]}>
                <Text style={[styles.figureLabel, { color: theme.text }]} numberOfLines={1}>{f.label}</Text>
                <Text style={[styles.figureValue, { color: theme.text }]}>{f.value}</Text>
              </View>
            ))}
            <Pressable accessibilityRole="button" onPress={() => setShowFull((v) => !v)}>
              <Text style={[styles.fullLink, { color: theme.accent }]}>
                {showFull ? t('fill.hide_full_preview') : t('fill.open_full_preview')}
              </Text>
            </Pressable>
            {showFull ? (
              <View style={{ marginTop: 8 }}>
                <PaperPanel
                  submissionId={numId}
                  details={(
                    <FormRenderer
                      definition={submission.definition!}
                      answers={result.answers}
                      readOnly
                      missing={missing}
                      autoValues={submission.auto_values}
                      senderName={user?.name}
                    />
                  )}
                />
              </View>
            ) : null}
          </GlassCard>

          {(submission.recipients ?? []).length > 0 ? (
            <GlassCard style={{ marginTop: 12 }}>
              <Text style={[styles.recvTitle, { color: theme.text }]}>{t('fill.who_receives')}</Text>
              {submission.recipients!.map((r, i) => (
                <View key={i} style={[styles.recvRow, { borderBottomColor: theme.glassBorder }]}>
                  <Text style={[styles.recvLabel, { color: theme.text }]}>{r.label}</Text>
                  <View style={[styles.recvTag, { borderColor: theme.glassBorder }]}>
                    <Text style={[styles.recvTagText, { color: theme.textSoft }]}>{t(`fill.recv_${r.tag}`, r.tag)}</Text>
                  </View>
                </View>
              ))}
            </GlassCard>
          ) : null}

          {errors.length > 0 ? (
            <GlassCard style={[styles.errorCard, { borderColor: theme.dangerBorder }]}>
              <Text style={[styles.errorTitle, { color: theme.danger }]}>{t('fill.errors_title')}</Text>
              {errors.map((v, i) => <Text key={i} style={[styles.errorText, { color: theme.text }]}>• {v.message}</Text>)}
            </GlassCard>
          ) : null}

          {warnings.map((w, i) => {
            const key = warningKey(w);
            return (
              <GlassCard key={i} style={[styles.warnCard, { borderColor: theme.warnBorder }]}>
                <Text style={[styles.warnTitle, { color: theme.warnText }]}>⚠ {w.message}</Text>
                <Pressable
                  accessibilityRole="checkbox"
                  accessibilityState={{ checked: !!ack[key] }}
                  accessibilityLabel={t('fill.checked_this')}
                  onPress={() => setAck((a) => ({ ...a, [key]: !a[key] }))}
                  style={styles.checkRow}
                >
                  <View style={[styles.checkbox, { backgroundColor: theme.inputBg, borderColor: theme.glassBorder }, ack[key] && { backgroundColor: theme.accent, borderColor: theme.accent }]}>
                    {ack[key] ? <Text style={[styles.checkmark, { color: theme.onAccent }]}>✓</Text> : null}
                  </View>
                  <Text style={[styles.checkLabel, { color: theme.text }]}>{t('fill.checked_this')}</Text>
                </Pressable>
                {ack[key] ? (
                  <TextInput
                    value={notes[key] ?? ''}
                    onChangeText={(v) => setNotes((n) => ({ ...n, [key]: v }))}
                    placeholder={t('fill.optional_note')}
                    placeholderTextColor={theme.textSoft}
                    style={[styles.note, { borderColor: theme.glassBorder, backgroundColor: theme.inputBg, color: theme.text }]}
                    accessibilityLabel={t('fill.optional_note')}
                  />
                ) : null}
              </GlassCard>
            );
          })}

          {(submission.status === 'draft' || submission.status === 'returned') ? (
            <GlassCard style={{ marginTop: 12 }}>
              <Text style={[styles.attachTitle, { color: theme.text }]}>{t('fill.stamped_page')}</Text>
              {(submission.attachments ?? []).map((a) => (
                <Text key={a.id} style={[styles.attachLine, { color: theme.textSoft }]}>
                  • {a.field_key} — {a.mime === 'application/pdf' ? 'PDF' : t('fill.photo')}, {Math.round(a.size / 1024)} KB
                </Text>
              ))}
              <NeuButton
                title={attaching ? t('common.uploading') : t('fill.attach_stamped')}
                variant="secondary"
                disabled={attaching}
                onPress={() => {
                  setSubmitError(null);
                  void isOnline().then((online) => {
                    if (!online) {
                      setSubmitError(t('fill.attach_offline'));
                      return;
                    }
                    setAttaching(true);
                    pickAndUploadAttachment(numId, 'stamped_page')
                      .catch((e) => {
                        if (!(e instanceof ApiError && e.code === 'cancelled')) {
                          setSubmitError(e instanceof Error ? e.message : t('fill.upload_failed'));
                        }
                      })
                      .finally(() => setAttaching(false));
                  });
                }}
              />
            </GlassCard>
          ) : null}

          {(submission.status === 'draft' || submission.status === 'returned') ? (
            <GlassCard style={{ marginTop: 12 }}>
              <Pressable
                accessibilityRole="checkbox"
                accessibilityState={{ checked: confirm }}
                accessibilityLabel={t('fill.confirm_correct')}
                onPress={() => setConfirm((v) => !v)}
                style={styles.checkRow}
              >
                <View style={[styles.checkbox, { backgroundColor: theme.inputBg, borderColor: theme.glassBorder }, confirm && { backgroundColor: theme.accent, borderColor: theme.accent }]}>
                  {confirm ? <Text style={[styles.checkmark, { color: theme.onAccent }]}>✓</Text> : null}
                </View>
                <View style={{ flex: 1 }}>
                  <Text style={[styles.checkLabel, { color: theme.text }]}>{t('fill.confirm_correct')}</Text>
                  <Text style={[styles.confirmSub, { color: theme.textSoft }]}>
                    {t('fill.confirm_line', {
                      name: user?.name ?? '',
                      date: new Date().toLocaleString(undefined, { day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' }),
                    })}
                  </Text>
                </View>
              </Pressable>
            </GlassCard>
          ) : null}

          {submitError ? <ErrorState message={submitError} /> : null}

          <NeuButton
            title={submit.isPending ? t('common.submitting') : t('fill.submit_report')}
            disabled={!canSubmit}
            onPress={doSubmit}
          />
          <View style={{ height: 30 }} />
        </>
      )}
    </Screen>
  );
}

function warningKey(v: Violation): string {
  return `${v.id}${v.row ? `:${v.row}` : ''}`;
}

const styles = StyleSheet.create({
  backLink: { fontSize: FontSize.sm, marginBottom: 6 },
  title: { fontSize: FontSize.lg, fontWeight: '800' },
  sub: { fontSize: FontSize.xs, marginTop: 2 },
  okCard: { marginTop: 14 },
  okTitle: { fontWeight: '800', fontSize: FontSize.base },
  okSub: { fontSize: FontSize.xs, marginTop: 4 },
  figureRow: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', paddingVertical: 10, borderBottomWidth: 1 },
  figureLabel: { flex: 1, fontSize: FontSize.sm, marginRight: 10 },
  figureValue: { fontSize: FontSize.lg, fontWeight: '800' },
  fullLink: { fontSize: FontSize.sm, fontWeight: '700', marginTop: 12 },
  recvTitle: { fontWeight: '800', fontSize: FontSize.base, marginBottom: 6 },
  recvRow: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', paddingVertical: 8, borderBottomWidth: 1, gap: 10 },
  recvLabel: { flex: 1, fontSize: FontSize.sm },
  recvTag: { borderWidth: 1, borderRadius: 999, paddingHorizontal: 10, paddingVertical: 3 },
  recvTagText: { fontSize: FontSize.xs, fontWeight: '600' },
  confirmSub: { fontSize: FontSize.xs, marginTop: 2 },
  errorCard: { marginTop: 12 },
  errorTitle: { fontWeight: '800', marginBottom: 6 },
  errorText: { fontSize: FontSize.sm, marginBottom: 4 },
  warnCard: { marginTop: 12 },
  warnTitle: { fontWeight: '700', marginBottom: 8, fontSize: FontSize.sm },
  attachTitle: { fontWeight: '800', marginBottom: 8, fontSize: FontSize.base },
  attachLine: { fontSize: FontSize.xs, marginBottom: 4 },
  checkRow: { flexDirection: 'row', alignItems: 'center', gap: 10, minHeight: 44 },
  checkbox: {
    width: 26,
    height: 26,
    borderRadius: 6,
    borderWidth: 1,
    alignItems: 'center',
    justifyContent: 'center',
  },
  checkmark: { fontWeight: '800' },
  checkLabel: { fontSize: FontSize.sm, fontWeight: '600' },
  note: {
    marginTop: 6,
    minHeight: 44,
    borderRadius: Radius.control,
    borderWidth: 1,
    paddingHorizontal: 12,
    fontSize: FontSize.sm,
  },
  actions: { flexDirection: 'row', justifyContent: 'space-between', marginTop: 18, marginBottom: 30 },
  successTitle: { fontSize: FontSize.lg, fontWeight: '800', marginBottom: 8 },
  refNo: { fontSize: FontSize.xl, fontWeight: '800', marginVertical: 10 },
});
