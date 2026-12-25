import { router, useLocalSearchParams } from 'expo-router';
import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { Pressable, StyleSheet, Text, useWindowDimensions, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { FontSize } from '../../../../constants/theme';
import { useAuth } from '../../../../lib/auth';
import { useTheme } from '../../../../lib/theme';
import { useFetchSuggestions } from '../../../../features/forms/paper/api';
import type { Suggestion } from '../../../../features/forms/paper/types';
import { hasSuggestions, planSuggestions, reportsSummary, sourceReports } from '../../../../features/forms/paper/suggestions';
import { pollSubmission, useDraft, useRevisions, useSave, useSubmission } from '../../../../features/forms/api';
import { ConflictModal, type ConflictChoice, type DraftConflict } from '../../../../features/forms/ConflictModal';
import { recalculate } from '../../../../features/forms/calc';
import { diffPaths, readPath, removePath, writePath } from '../../../../features/forms/paths';
import { FillStepper } from '../../../../features/forms/FillStepper';
import { label, type Answers, type Submission } from '../../../../features/forms/types';
import { fillLayout } from '../../../../features/forms/fillLayout';
import { signOffConfirmations } from '../../../../features/forms/signOff';
import { useTerms } from '../../../../i18n/useTerms';
import { ApiError } from '../../../../lib/api';
import { mergeRemoteAnswers } from '../../../../offline/merge';
import { clearQueue, collapseQueue, enqueue, getQueue } from '../../../../offline/queue';
import { GlassCard } from '../../../../ui/GlassCard';
import { NeuButton } from '../../../../ui/NeuButton';
import { Screen } from '../../../../ui/Screen';
import { StatusBadge } from '../../../../ui/StatusBadge';
import { ErrorState, OfflineBanner, SkeletonBlock } from '../../../../ui/states';
import { useToast } from '../../../../ui/ToastProvider';
import { retiredErrorKey } from '../../../../features/structure/model';

type SyncState = 'idle' | 'saving' | 'saved' | 'failed' | 'offline';

/**
 * Fill screen — shared draft editor (spec 3, 9.9). Autosaves 1.5s after the last
 * edit sending only changed_paths + base_version; the server's recalculated
 * answers replace local values after each save.
 */
export default function FillScreen() {
  const params = useLocalSearchParams<{ id: string; form?: string; period?: string }>();
  const { t } = useTranslation();
  const terms = useTerms();
  const { theme } = useTheme();
  const { user } = useAuth();
  const isNew = params.id === 'new';
  const id = isNew ? null : Number(params.id);
  const { width } = useWindowDimensions();
  const layout = fillLayout(width);
  const wide = !layout.stepper;
  const phone = layout.fixedChrome;

  const { data: fetched, isLoading, error, refetch } = useSubmission(id);
  const draft = useDraft();
  const save = useSave();
  const toast = useToast();
  const suggestions = useFetchSuggestions();

  const [draftAnswers, setDraftAnswers] = useState<Answers | null>(null);
  // Ref mirror: flush() runs inside setTimeout with a stale closure, so it
  // must read the latest answers from a ref — state would lag the last edit.
  const answersRef = useRef<Answers | null>(null);
  const [naFlags, setNaFlags] = useState<Record<string, boolean>>({});
  const naFlagsRef = useRef<Record<string, boolean>>({});
  const baselineRef = useRef<Answers | null>(null); // last server copy — changed_paths are diffed against this
  const changedRef = useRef<string[]>([]);
  const naDirtyRef = useRef(false); // na_flags are save-level state, not answer paths
  const versionRef = useRef(0);
  const timerRef = useRef<ReturnType<typeof setTimeout> | null>(null);
  const [sync, setSync] = useState<SyncState>('idle');
  const [savedAt, setSavedAt] = useState<Date | null>(null);
  const [pendingCount, setPendingCount] = useState(0); // offline-queued paths
  const [updatedBy, setUpdatedBy] = useState<string | null>(null);
  const [now] = useState(() => Date.now()); // fixed at mount so the "days left" pill is stable
  const etagRef = useRef<string | null>(null);
  const [conflicts, setConflicts] = useState<DraftConflict[] | null>(null);
  const resolvedRef = useRef<string[]>([]); // paths re-sent after a draft_conflict choice (D66)

  const submission: Submission | undefined = draft.data?.submission ?? fetched;
  const definition = submission?.definition;
  const editable = submission && (submission.status === 'draft' || submission.status === 'returned');

  // Seed local draft from the server copy once it arrives — offline-queued
  // edits (from a previous session) are applied on top so nothing is lost.
  useEffect(() => {
    if (!submission?.answers || baselineRef.current !== null || !id) return;
    void (async () => {
      const server = submission.answers!;
      const queue = await getQueue(id);
      if (queue.length > 0) {
        const { paths, values } = collapseQueue(queue);
        const merged: Answers = JSON.parse(JSON.stringify(server));
        for (const p of paths) {
          if (p in values) writePath(merged, p, values[p]);
          else removePath(merged, p);
        }
        changedRef.current = paths;
        setPendingCount(paths.length);
        setSync('offline');
        answersRef.current = merged;
        setDraftAnswers(merged);
      } else {
        answersRef.current = server;
        setDraftAnswers(server);
      }
      baselineRef.current = server;
      versionRef.current = submission.answers_version ?? 0;
    })();
  }, [submission?.answers, submission?.answers_version, id]);

  // "new?form=X&period=Y" → create/find the draft then deep-link to it.
  useEffect(() => {
    if (isNew && params.form && params.period && !draft.isPending && !draft.isSuccess) {
      draft.mutate(
        { formKey: params.form, periodId: Number(params.period) },
        { onSuccess: (d) => router.replace(`/(app)/forms/${d.submission.id}` as never) },
      );
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [isNew, params.form, params.period]);

  const flushRef = useRef<() => void>(() => {});
  const flush = useCallback(() => {
    const current = answersRef.current;
    if (!id || !current || (changedRef.current.length === 0 && !naDirtyRef.current)) return;
    const paths = [...new Set(changedRef.current)];
    setSync('saving');
    save.mutate(
      { id, answers: current, na_flags: naFlagsRef.current, changed_paths: paths, base_version: versionRef.current, resolved_paths: resolvedRef.current.length ? resolvedRef.current : undefined },
      {
        onSuccess: (d) => {
          resolvedRef.current = [];
          const server = d.submission.answers ?? {};
          baselineRef.current = server;
          versionRef.current = d.submission.answers_version ?? versionRef.current + 1;
          // Anything typed while this save was in flight must survive. A path
          // is still dirty when its local value differs from what the server
          // now holds — re-editing a just-saved field mid-flight included.
          const local = answersRef.current ?? {};
          const stillDirty = [...new Set(changedRef.current)].filter((p) => {
            const lv = readPath(local, p);
            const sv = readPath(server, p);
            return JSON.stringify(lv.found ? lv.value ?? null : null) !== JSON.stringify(sv.found ? sv.value ?? null : null);
          });
          changedRef.current = stillDirty;
          naDirtyRef.current = false;
          if (id) { void clearQueue(id); setPendingCount(stillDirty.length); }
          const merged: Answers = JSON.parse(JSON.stringify(server));
          for (const p of stillDirty) {
            const r = readPath(local, p);
            if (r.found) writePath(merged, p, r.value);
          }
          answersRef.current = merged;
          setDraftAnswers(merged); // server's recalculated values win except for in-flight edits
          setSync('saved');
          setSavedAt(new Date());
          if (stillDirty.length > 0) {
            if (timerRef.current) clearTimeout(timerRef.current);
            timerRef.current = setTimeout(() => flushRef.current(), 1500);
          }
        },
        onError: (e) => {
          if (e instanceof ApiError && e.status === 0 && id) {
            // Offline — persist the pending paths so they replay on reconnect.
            const values: Record<string, unknown> = {};
            for (const p of paths) {
              const r = readPath(current, p);
              if (r.found) values[p] = r.value;
            }
            void enqueue(id, { paths, values, na_flags: naFlagsRef.current, base_version: versionRef.current })
              .then((q) => setPendingCount(collapseQueue(q).paths.length));
            setSync('offline');
          } else if (e instanceof ApiError && e.status === 409 && e.code === 'draft_conflict' && id) {
            // D66: the server kept every other path; the user chooses theirs or mine for these.
            const d = e.details as { paths?: DraftConflict[]; answers_version?: number } | undefined;
            const list = d?.paths ?? [];
            const conflictPaths = list.map((c) => c.path);
            if (d?.answers_version) versionRef.current = d.answers_version;
            changedRef.current = changedRef.current.filter((p) => conflictPaths.includes(p));
            void pollSubmission(id, null).then((res) => {
              if (res.notModified) return;
              etagRef.current = res.etag;
              const remote = res.submission.answers ?? {};
              baselineRef.current = remote;
              versionRef.current = res.submission.answers_version ?? versionRef.current;
              setDraftAnswers((cur) => {
                const merged = cur ? mergeRemoteAnswers(cur, remote, conflictPaths).merged : remote;
                answersRef.current = merged;
                return merged;
              });
            }).catch(() => undefined);
            setConflicts(list);
            setSync('failed');
          } else {
            setSync('failed');
          }
        },
      },
    );
  }, [id, save]);

  useEffect(() => {
    flushRef.current = flush;
  }, [flush]);

  const scheduleSave = useCallback(() => {
    if (timerRef.current) clearTimeout(timerRef.current);
    timerRef.current = setTimeout(flush, 1500);
  }, [flush]);
  useEffect(() => () => { if (timerRef.current) clearTimeout(timerRef.current); }, []);

  // Shared-draft poll: every 15s + on window focus, If-None-Match → 304.
  // A newer server copy merges in under the user's pending paths; if we were
  // offline the pending changes flush straight back out on success.
  const poll = useCallback(async () => {
    if (!id || !editable || sync === 'saving') return;
    try {
      const res = await pollSubmission(id, etagRef.current);
      if (res.notModified) return;
      etagRef.current = res.etag;
      const remote = res.submission.answers ?? {};
      baselineRef.current = remote;
      versionRef.current = res.submission.answers_version ?? versionRef.current;
      const pending = changedRef.current;
      if (pending.length === 0) {
        answersRef.current = remote;
        setDraftAnswers(remote);
      } else {
        setDraftAnswers((cur) => {
          const merged = cur ? mergeRemoteAnswers(cur, remote, pending).merged : remote;
          answersRef.current = merged;
          return merged;
        });
        flush(); // connectivity is back — replay pending changes
      }
      if (res.submission.last_edit?.user_name) setUpdatedBy(res.submission.last_edit.user_name);
    } catch {
      // poll failure is silent — the next tick retries
    }
  }, [id, editable, sync, flush]);

  useEffect(() => {
    const t = setInterval(() => void poll(), 15_000);
    const onFocus = () => void poll();
    if (typeof window !== 'undefined') window.addEventListener('focus', onFocus);
    return () => {
      clearInterval(t);
      if (typeof window !== 'undefined') window.removeEventListener('focus', onFocus);
    };
  }, [poll]);

  const resolveConflicts = (choices: Record<string, ConflictChoice>) => {
    const list = conflicts ?? [];
    const next: Answers = JSON.parse(JSON.stringify(answersRef.current ?? {}));
    for (const c of list) {
      if (choices[c.path] === 'theirs') {
        if (c.theirs === null || c.theirs === undefined) removePath(next, c.path);
        else writePath(next, c.path, c.theirs);
      }
    }
    answersRef.current = next;
    setDraftAnswers(next);
    changedRef.current = list.map((c) => c.path);
    resolvedRef.current = list.map((c) => c.path);
    setConflicts(null);
    setSync('idle');
    flush();
  };

  const onChange = useCallback(
    (path: string, value: unknown) => {
      setDraftAnswers((current) => {
        const next: Answers = JSON.parse(JSON.stringify(current ?? {}));
        writePath(next, path, value);
        if (definition) recalculate(definition.sections, next); // instant feedback
        if (baselineRef.current) {
          changedRef.current = [...new Set([...changedRef.current, ...diffPaths(baselineRef.current, next)])];
        }
        answersRef.current = next;
        return next;
      });
      scheduleSave();
    },
    [definition, scheduleSave],
  );

  // D72: write a whole plan in one update: one clone, one recalculation, one diff (an 80-church district has ~240 cells).
  const onApplyMany = useCallback(
    (cells: Suggestion[]) => {
      setDraftAnswers((current) => {
        const next: Answers = JSON.parse(JSON.stringify(current ?? {}));
        // Re-check at apply time: a cell the filler typed meanwhile is left alone.
        for (const cell of planSuggestions(next, cells).apply) writePath(next, cell.path, cell.value);
        if (definition) recalculate(definition.sections, next);
        if (baselineRef.current) {
          changedRef.current = [...new Set([...changedRef.current, ...diffPaths(baselineRef.current, next)])];
        }
        answersRef.current = next;
        return next;
      });
      scheduleSave();
    },
    [definition, scheduleSave],
  );

  const onAddRow = useCallback(
    (sectionKey: string) => {
      setDraftAnswers((current) => {
        const next: Answers = JSON.parse(JSON.stringify(current ?? {}));
        const rows: unknown[] = Array.isArray(next[sectionKey]) ? [...next[sectionKey]] : [];
        rows.push({});
        next[sectionKey] = rows;
        if (baselineRef.current) {
          changedRef.current = [...new Set([...changedRef.current, ...diffPaths(baselineRef.current, next)])];
        }
        answersRef.current = next;
        return next;
      });
      scheduleSave();
    },
    [scheduleSave],
  );

  const onRemoveRow = useCallback(
    (sectionKey: string, index: number) => {
      setDraftAnswers((current) => {
        const next: Answers = JSON.parse(JSON.stringify(current ?? {}));
        const rows: unknown[] = Array.isArray(next[sectionKey]) ? [...next[sectionKey]] : [];
        rows.splice(index, 1);
        next[sectionKey] = rows;
        if (baselineRef.current) {
          changedRef.current = [...new Set([...changedRef.current, ...diffPaths(baselineRef.current, next)])];
        }
        answersRef.current = next;
        return next;
      });
      scheduleSave();
    },
    [scheduleSave],
  );

  const onToggleNa = useCallback(
    (_path: string, fieldKey: string) => {
      setNaFlags((f) => {
        const next = { ...f, [fieldKey]: !f[fieldKey] };
        naFlagsRef.current = next;
        return next;
      });
      naDirtyRef.current = true;
      scheduleSave();
    },
    [scheduleSave],
  );

  // D72, L113: "Fill from other reports" copies figures from the period's sent reports into blank cells only.
  // A value the filler has typed is never overwritten, and 0 counts as a value.
  const fillFromOtherReports = useCallback(() => {
    if (!id) return;
    suggestions.mutate(id, {
      onSuccess: ({ cells }) => {
        const plan = planSuggestions(answersRef.current ?? {}, cells);
        if (plan.apply.length === 0) {
          toast.info(t('fill.suggest_none'));
          return;
        }
        onApplyMany(plan.apply);
        const names = reportsSummary(sourceReports(plan.apply), 3, (count) => t('fill.suggest_more', { count }));
        toast.success(t('fill.suggest_done', { count: plan.apply.length, reports: names }), { duration: 10_000 });
      },
      onError: (e) => toast.error(e instanceof ApiError && e.status === 0 ? t('fill.suggest_offline') : e.message),
    });
  }, [id, suggestions, onApplyMany, toast, t]);

  const { data: revisions } = useRevisions(id);
  const sendBackNote = useMemo(
    () => [...(revisions ?? [])].reverse().find((r) => r.action === 'return')?.note ?? null,
    [revisions],
  );

  if (isNew) {
    return (
      <Screen>
        {draft.isError ? (
          <ErrorState message={retiredErrorKey(draft.error) ? t(retiredErrorKey(draft.error) as string) : draft.error instanceof Error ? draft.error.message : t('fill.start_failed')} />
        ) : (
          <SkeletonBlock height={200} />
        )}
      </Screen>
    );
  }

  if (error) {
    return (
      <Screen>
        {error instanceof ApiError && error.status === 0 ? <OfflineBanner /> : (
          <ErrorState message={error.message} onRetry={() => void refetch()} />
        )}
      </Screen>
    );
  }
  if (isLoading || !submission || !definition || !draftAnswers) {
    return <Screen><SkeletonBlock height={200} /><SkeletonBlock height={200} /></Screen>;
  }

  const carryLocks = (draftAnswers._meta?.carry ?? {}) as Record<string, boolean>;
  const dueOn = submission.period?.due_on;
  const left = dueOn ? Math.max(0, Math.ceil((new Date(`${dueOn}T00:00:00`).getTime() - now) / 86_400_000)) : null;

  const conflictModal = (
    <ConflictModal conflicts={conflicts} definition={definition} onResolve={resolveConflicts} onClose={() => setConflicts(null)} />
  );
  const syncIndicator = (
    <SyncIndicator state={sync} savedAt={savedAt} pending={pendingCount} updatedBy={updatedBy} onRetry={() => { setSync('idle'); flush(); }} />
  );
  const backLink = (
    <Pressable accessibilityRole="button" onPress={() => router.push('/(app)/forms' as never)} style={phone ? styles.backHit : undefined}>
      <Text style={[styles.backLink, { color: theme.textSoft }]}>‹ {t('forms.title')}</Text>
    </Pressable>
  );

  const chips = (
    <View style={styles.chipRow}>
      <View style={[styles.infoChip, { borderColor: theme.glassBorder, backgroundColor: theme.inputBg }]}>
        <Text style={[styles.infoChipText, { color: theme.textSoft }]}>
          {t('forms.goes_to', { who: submission.department ? terms.department(submission.department.key ?? '', submission.department.name) : t('forms.goes_officers') })}
        </Text>
      </View>
      {updatedBy ? (
        <View style={[styles.infoChip, { borderColor: theme.glassBorder, backgroundColor: theme.inputBg }]}>
          <Text style={[styles.infoChipText, { color: theme.textSoft }]}>{t('fill.also_editing', { name: updatedBy })}</Text>
        </View>
      ) : null}
    </View>
  );
  const suggestButton = editable && hasSuggestions(definition) ? (
    <View style={styles.suggestRow}>
      <NeuButton
        title={suggestions.isPending ? t('common.loading') : t('fill.suggest_button')}
        variant="secondary"
        size="sm"
        disabled={suggestions.isPending}
        onPress={fillFromOtherReports}
      />
      <Text style={[styles.sub, { color: theme.textSoft, flex: 1 }]}>{t('fill.suggest_hint')}</Text>
    </View>
  ) : null;
  const returnBanner = submission.status === 'returned' ? (
    <GlassCard style={[styles.returnBanner, { borderColor: theme.warnBorder }]}>
      <Text style={[styles.returnTitle, { color: theme.warnText }]}>{t('fill.sent_back')}</Text>
      {sendBackNote ? <Text style={[styles.returnNote, { color: theme.text }]}>{sendBackNote}</Text> : null}
    </GlassCard>
  ) : null;

  return (
    <>
      {conflictModal}
      <FillStepper
        variant={phone ? 'phone' : wide ? 'wide' : 'stepper'}
        definition={definition}
        answers={draftAnswers}
        editable={!!editable}
        renderer={{
          onChange: editable ? onChange : undefined,
          onAddRow: editable ? onAddRow : undefined,
          onRemoveRow: editable ? onRemoveRow : undefined,
          carryLocks,
          naFlags,
          onToggleNa: editable ? onToggleNa : undefined,
          confirmations: signOffConfirmations(submission),
          autoValues: submission.auto_values,
          senderName: user?.name,
        }}
        daysLeft={left}
        topRow={<>{backLink}{syncIndicator}</>}
        title={`${label(submission.form.title)} · ${submission.period?.label}`}
        badge={<StatusBadge status={submission.display_status} />}
        subline={`${submission.district ?? submission.zone ?? ''} · ${t('common.due', { date: dueOn })}`}
        chips={chips}
        suggest={suggestButton}
        banner={returnBanner}
        onFinish={() => { flush(); router.push(`/(app)/forms/${id}/preview` as never); }}
      />
    </>
  );
}

function SyncIndicator({ state, savedAt, pending, updatedBy, onRetry }: {
  state: SyncState; savedAt: Date | null; pending: number; updatedBy: string | null; onRetry: () => void;
}) {
  const { t } = useTranslation();
  const { theme } = useTheme();
  if (state === 'idle' && !savedAt && !updatedBy) return null;
  const text = [styles.syncText, { color: theme.textSoft }];
  return (
    <View style={styles.sync}>
      {state === 'saving' ? <Text style={text}>{t('fill.saving')}</Text> : null}
      {state === 'saved' ? (
        <View style={[styles.syncPill, { borderColor: theme.glassBorder }]}>
          <Text style={[styles.syncDot, { color: theme.good }]}>●</Text>
          <Text style={[styles.syncText, { color: theme.good }]}>{t('fill.saved_synced')}</Text>
        </View>
      ) : null}
      {state === 'offline' ? <Text style={[styles.syncText, { color: theme.warnText }]}>{t('fill.offline_pending', { count: pending })}</Text> : null}
      {state === 'failed' ? (
        <Pressable onPress={onRetry} accessibilityRole="button">
          <Text style={[styles.syncText, { color: theme.danger }]}>{t('fill.not_saved_retry')}</Text>
        </Pressable>
      ) : null}
      {updatedBy ? <Text style={text}>{t('fill.updated_by', { name: updatedBy })}</Text> : null}
    </View>
  );
}

const styles = StyleSheet.create({
  backLink: { fontSize: FontSize.sm, fontFamily: 'inherit' },
  sub: { fontSize: FontSize.xs, marginTop: 2 },
  suggestRow: { flexDirection: 'row', alignItems: 'center', gap: 10, marginBottom: 10, flexWrap: 'wrap' },
  chipRow: { flexDirection: 'row', flexWrap: 'wrap', gap: 8, marginBottom: 10 },
  infoChip: { borderWidth: 1, borderRadius: 999, paddingHorizontal: 12, paddingVertical: 6 },
  infoChipText: { fontSize: FontSize.xs, fontWeight: '600' },
  returnBanner: { marginBottom: 10 },
  returnTitle: { fontWeight: '800', marginBottom: 4 },
  returnNote: { fontSize: FontSize.sm },
  sync: { minHeight: 22, alignItems: 'flex-end' },
  syncPill: { flexDirection: 'row', alignItems: 'center', gap: 6, borderWidth: 1, borderRadius: 999, paddingHorizontal: 10, paddingVertical: 4 },
  syncDot: { fontSize: 8 },
  syncText: { fontSize: FontSize.xs, fontStyle: 'italic' },
  backHit: { minHeight: 44, justifyContent: 'center' },
});
