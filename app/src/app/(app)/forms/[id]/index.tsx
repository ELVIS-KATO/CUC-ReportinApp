import { Redirect, router, useLocalSearchParams } from 'expo-router';
import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { Pressable, StyleSheet, Text, useWindowDimensions, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { FontSize } from '../../../../constants/theme';
import { deviceOnline } from '../../../../lib/deviceOnline';
import { useAuth } from '../../../../lib/auth';
import { useTheme } from '../../../../lib/theme';
import { useFetchSuggestions } from '../../../../features/forms/paper/api';
import type { Suggestion } from '../../../../features/forms/paper/types';
import { hasSuggestions, planSuggestions, reportsSummary, sourceReports } from '../../../../features/forms/paper/suggestions';
import { asAnswers } from '../../../../features/forms/answers';
import { newFieldPaths } from '../../../../features/forms/newFields';
import { askedChurch, draftChurchId } from '../../../../features/treasury/live/church';
import { useCurrentChurch } from '../../../../lib/CurrentChurchProvider';
import { pollSubmission, upgradeSubmission, useDraft, useEditDryRun, useEditSent, useMyForms, useRevisions, useSave, useSubmission } from '../../../../features/forms/api';
import { EditReviewSheet, type EditReview } from '../../../../features/forms/EditReviewSheet';
import { churchNames } from '../../../../features/forms/editChangeLabel';
import { naFromSubmission, answerChurchNames, answersFor } from '../../../../features/forms/naFlags';
import { addConflicts, byRowId, isBehind, isOldAnswer, reconcile, rowPath, sendable } from '../../../../features/forms/afterSave';
import { fieldLabelForPath } from '../../../../features/forms/fieldLabel';
import { UnfinishedInput, unfinishedPath, type Unfinished } from '../../../../features/forms/unfinished';
import { holdRefusal, type RefusalDetails } from '../../../../features/forms/refusal';
import { FieldFocus } from '../../../../features/forms/fieldFocus';
import { isGoneRow, nameNewRows, rowId } from '../../../../features/forms/rowId';
import { editedPaths, typedPaths } from '../../../../features/forms/calculatedPaths';
import { settleMarks, dropCovered } from '../../../../features/forms/markConflicts';
import { resolveChoices } from '../../../../features/forms/resolveChoices';
import { toReview, classifyEditFailure } from '../../../../features/forms/editReview';
import { editErrorText } from '../../../../features/forms/editErrors';
import { noteErrors } from '../../../../features/forms/noteErrors';
import { ConflictModal, type ConflictChoice, type DraftConflict } from '../../../../features/forms/ConflictModal';
import { recalculate } from '../../../../features/forms/calc';
import { diffPaths, hasUnnamedRows, readPath, removePath, writePath } from '../../../../features/forms/paths';
import { FillStepper } from '../../../../features/forms/FillStepper';
import { label, type Answers, type Submission } from '../../../../features/forms/types';
import { mayFillReport } from '../../../../features/forms/fillRights';
import { fillLayout } from '../../../../features/forms/fillLayout';
import { ProvenanceLine } from '../../../../features/forms/ProvenanceLine';
import { SegmentedControl } from '../../../../ui/SegmentedControl';
import { signOffConfirmations } from '../../../../features/forms/signOff';
import { useConfDate } from '../../../../lib/useConfDate';
import type { ChurchRowStatus } from '../../../../features/forms/churchStatus';
import { useTerms } from '../../../../i18n/useTerms';
import { ApiError } from '../../../../lib/api';
import { clearQueue, collapseQueue, getQueue } from '../../../../offline/queue';
import { settleQueue } from '../../../../offline/syncHealth';
import { GlassCard } from '../../../../ui/GlassCard';
import { NeuButton } from '../../../../ui/NeuButton';
import { Screen } from '../../../../ui/Screen';
import { StatusBadge } from '../../../../ui/StatusBadge';
import { ErrorState, SkeletonBlock } from '../../../../ui/states';
import { useToast } from '../../../../ui/ToastProvider';
import { startFailText } from '../../../../features/structure/model';
import { AttentionPanel } from '../../../../features/forms/AttentionPanel';
import { clearIfNothingChanges, needsAttention, offersFinish } from '../../../../features/forms/attention';
import { DiscardQueued } from '../../../../features/forms/DiscardQueued';
import { refusalText } from '../../../../features/treasury/refusals';
import { keepFailedSave, serverCannotAnswer } from '../../../../features/forms/keepSave';
import { useCachedSubmission } from '../../../../features/forms/useCachedSubmission';
import { askSession, type AskedSession } from '../../../../lib/askSession';
import { getToken } from '../../../../lib/storage';
import { useQueuedBatches } from '../../../../features/forms/useQueuedBatches';
import { TreasuryProvider } from '../../../../features/treasury/live/context';
import { cashBookSection, definitionPart } from '../../../../features/treasury/live/model';
import { useScreenTitles } from '../../../../features/treasury/live/useScreenTitles';
import { applyRollups, lockedPaths, type Replaced, type Rollups } from '../../../../features/forms/rollups';

type SyncState = 'idle' | 'saving' | 'saved' | 'failed' | 'offline' | 'choose';

/**
 * Fill screen — shared draft editor (spec 3, 9.9). Autosaves 1.5s after the last
 * edit sending only changed_paths + base_version; the server's recalculated
 * answers replace local values after each save.
 */
export default function FillScreen() {
  const params = useLocalSearchParams<{ id: string; form?: string; period?: string; church?: string; edit?: string; part?: string }>();
  const editMode = params.edit === '1'; // L176: editing a sent report inside its window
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
  const { churches, church: currentOne, multi, ready: churchReady } = useCurrentChurch();
  const { data: mine } = useMyForms();
  const save = useSave();
  const editSent = useEditSent();
  const dryRun = useEditDryRun();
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
  // L335: the ids of the rows this screen has sent; a row never sent goes only once something is typed in it.
  const sentRowsRef = useRef(new Set<string>());
  // Half-typed text by path, kept while its field is off the screen.
  const unfinishedRef = useRef<Unfinished>(new Map());
  // The paths of the saves still on their way.
  const flyingRef = useRef(new Set<string[]>());
  // The field with the cursor: no save or poll writes over it.
  const focusRef = useRef<string | null>(null);
  const typingRef = useRef(false);
  // Set as a field takes the cursor: the change that follows names the field and changes nothing.
  const namingRef = useRef(false);
  const onFieldFocus = useCallback((focused: boolean) => {
    typingRef.current = focused;
    namingRef.current = focused;
    if (!focused) focusRef.current = null;
  }, []);
  // L193.1: a mark set or lifted travels as the path `na_flags.<key>`; only the keys the user touched are sent.
  const naTouchedRef = useRef<Record<string, boolean>>({});
  const versionRef = useRef(0);
  const formVersionRef = useRef<number | undefined>(undefined); // D45: the form version the local answers were filled against
  const timerRef = useRef<ReturnType<typeof setTimeout> | null>(null);
  const [sync, setSync] = useState<SyncState>('idle');
  const [savedAt, setSavedAt] = useState<Date | null>(null);
  const [pendingCount, setPendingCount] = useState(0); // offline-queued paths
  const [updatedBy, setUpdatedBy] = useState<string | null>(null);
  const cd = useConfDate();
  // L186: the server's church status, refreshed by every save.
  const [churchRows, setChurchRows] = useState<ChurchRowStatus[] | undefined>(undefined);
  // L307.4: the figures the weekly reports fill, and any different figure they took the place of.
  // Newer than the report as first loaded: what the last save or poll answered.
  const [newerRollups, setRollups] = useState<Rollups | undefined>(undefined);
  const [replaced, setReplaced] = useState<Replaced>({});
  const noteReplaced = useCallback((found: Replaced) => {
    if (Object.keys(found).length > 0) setReplaced((cur) => ({ ...found, ...cur }));
  }, []);
  const etagRef = useRef<string | null>(null);
  const [entryChoice, setEntryChoice] = useState<'district' | 'per_church' | null>(null); // L174: the form-level switch
  const [editError, setEditError] = useState<string | null>(null);
  // Kept until the user chooses: nothing of a conflict is sent before that, and closing the dialog keeps it.
  const [conflicts, setConflicts] = useState<DraftConflict[]>([]);
  const conflictsRef = useRef<DraftConflict[]>([]);
  const [conflictsOpen, setConflictsOpen] = useState(false);
  const holdConflicts = useCallback((found: DraftConflict[]) => {
    const next = addConflicts(conflictsRef.current, found);
    if (next === conflictsRef.current) return;
    conflictsRef.current = next;
    setConflicts(conflictsRef.current);
    setConflictsOpen(true);
  }, []);
  const heldPaths = useCallback(() => conflictsRef.current.flatMap((c) => (c.value_path ? [c.path, c.value_path] : [c.path])), []);
  const droppedToldRef = useRef(false); // the "a value was dropped under a mark" notice is shown once
  const resolvedRef = useRef<string[]>([]); // paths re-sent after a draft_conflict choice (D66)

  const draftSubmission = draft.data?.submission;
  const fromDraft = useMemo(() => (draftSubmission ? upgradeSubmission(draftSubmission) : undefined), [draftSubmission]);
  const submission: Submission | undefined = fromDraft ?? fetched;
  const definition = useScreenTitles(submission?.definition);
  const serverFormVersion = submission?.form_version;
  const unsent = submission?.status === 'draft' || submission?.status === 'returned';
  // L348 (G1): a reader of another's unsent or returned report reads it.
  const readsOnly = !!submission && unsent && !mayFillReport(user, submission);
  const editable = submission && ((unsent && !readsOnly)
    || (editMode && submission.status === 'submitted' && submission.can?.edit === true));
  useEffect(() => {
    if (!readsOnly || id === null) return;
    let live = true;
    // With changes still queued on this device the screen stays, so they can be seen and discarded.
    void getQueue(id).then((queue) => { if (live && queue.length === 0) router.replace(`/(app)/reports/${id}` as never); });
    return () => { live = false; };
  }, [readsOnly, id]);

  // Seed local draft from the server copy once it arrives — offline-queued
  // edits (from a previous session) are applied on top so nothing is lost.
  useEffect(() => {
    if (!submission?.answers || baselineRef.current !== null || !id) return;
    void (async () => {
      const server = submission.answers!;
      const queue = await getQueue(id);
      if (queue.length > 0) {
        const collapsed = collapseQueue(queue);
        const { paths, values } = collapsed;
        const merged: Answers = JSON.parse(JSON.stringify(server));
        for (const p of paths) {
          if (p in values) writePath(merged, p, values[p]);
          else removePath(merged, p);
        }
        changedRef.current = paths;
        sentRowsRef.current = new Set(paths.flatMap((p) => rowPath(p)?.id ?? []));
        const queuedNa = Object.fromEntries(Object.entries(collapsed.na_flags ?? {}).map(([k, v]) => [k, !!v]));
        naTouchedRef.current = queuedNa;
        formVersionRef.current = collapsed.form_version ?? serverFormVersion;
        setPendingCount(paths.length);
        if (!editMode) setSync('offline');
        answersRef.current = merged;
        setDraftAnswers(merged);
      } else {
        formVersionRef.current = serverFormVersion;
        answersRef.current = server;
        setDraftAnswers(server);
      }
      // Saved "not applicable" marks come back with the payload; an older server sends none.
      const saved = { ...naFromSubmission(submission.na_flags), ...naTouchedRef.current };
      naFlagsRef.current = saved;
      setNaFlags(saved);
      baselineRef.current = server;
      versionRef.current = submission.answers_version ?? 0;
    })();
  }, [submission?.answers, submission?.answers_version, submission?.na_flags, serverFormVersion, id, editMode]);

  const rollups = newerRollups ?? submission?.rollups;

  // A locked figure is put into the draft and the baseline alike, so it is never counted as a change to send.
  useEffect(() => {
    if (!draftAnswers) return;
    // A sent report keeps the figures that were sent; only a draft or a returned one takes the weeks' sums.
    const takes = submission?.status === 'draft' || submission?.status === 'returned';
    const filled = takes ? applyRollups(draftAnswers, rollups) : { answers: draftAnswers, replaced: {} };
    const locked = lockedPaths(rollups);
    if (locked.size > 0) changedRef.current = changedRef.current.filter((path) => !locked.has(path));
    if (filled.answers === draftAnswers) return;
    // eslint-disable-next-line react-hooks/set-state-in-effect -- the draft and the server's figures are synchronised here
    noteReplaced(filled.replaced);
    if (definition) recalculate(definition.sections, filled.answers);
    if (baselineRef.current) {
      const base = applyRollups(baselineRef.current, rollups).answers;
      if (base !== baselineRef.current && definition) recalculate(definition.sections, base);
      baselineRef.current = base;
    }
    answersRef.current = filled.answers;
    setDraftAnswers(filled.answers);
  }, [draftAnswers, rollups, definition, noteReplaced, submission?.status]);

  // "new?form=X&period=Y" → create/find the draft then deep-link to it.
  useEffect(() => {
    if (isNew && churchReady && params.form && params.period && !draft.isPending && !draft.isSuccess) {
      draft.mutate(
        { formKey: params.form, periodId: Number(params.period), churchId: draftChurchId(churches, askedChurch(params.church, churches, currentOne?.id)) },
        { onSuccess: (d) => router.replace(`/(app)/forms/${d.submission.id}` as never) },
      );
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [isNew, churchReady, params.form, params.period, params.church]);

  const flushRef = useRef<() => Promise<void>>(() => Promise.resolve());
  const flush = useCallback((): Promise<void> => {
    const current = answersRef.current;
    // An edit of a sent report is saved once, with "Save changes"; there is no draft to autosave.
    if (editMode || !id || !current) return Promise.resolve();
    // Only what was typed is sent: the server works out the calculated figures itself (L334).
    const paths = sendable({ sections: definition?.sections, changed: changedRef.current, current, baseline: baselineRef.current, held: heldPaths(), sentRows: sentRowsRef.current });
    if (paths.length === 0) return Promise.resolve();
    // Everything pending goes now, so a timer still waiting would only send it a second time.
    if (timerRef.current) clearTimeout(timerRef.current);
    const held = heldPaths();
    const sentNa = Object.fromEntries(Object.entries(naTouchedRef.current).filter(([k]) => !held.includes(`na_flags.${k}`)));
    setSync('saving');
    const sent: Answers = JSON.parse(JSON.stringify(current));
    for (const p of paths) {
      const at = rowPath(p);
      if (at) sentRowsRef.current.add(at.id);
    }
    const body = { id, answers: answersFor(paths, current), na_flags: sentNa, changed_paths: paths, base_version: versionRef.current, form_version: formVersionRef.current, resolved_paths: resolvedRef.current.length ? resolvedRef.current : undefined };
    flyingRef.current.add(paths);
    // Promises, not mutate() callbacks: a save still has to be kept after its screen has gone (L210.1).
    return askSession(getToken).then((asked) => save.mutateAsync(body).then(
      async (d) => {
          flyingRef.current.delete(paths);
          if (!(await asked.unchanged())) {
            if (asked.owner !== null) await clearQueue(id, asked.owner);
            return;
          }
          resolvedRef.current = [];
          // L337: when another save's answer came first, this one's copy is older; what it sent is still settled.
          const old = isBehind(d.submission.answers_version, versionRef.current);
          const seen = old ? undefined : baselineRef.current;
          const server = (old && baselineRef.current) || asAnswers(d.submission.answers, d.submission.definition);
          if (!old) {
            baselineRef.current = server;
            versionRef.current = d.submission.answers_version ?? versionRef.current + 1;
            formVersionRef.current = d.submission.form_version ?? formVersionRef.current;
          }
          // Anything typed while this save was in flight must survive (L334.3).
          const local = answersRef.current ?? {};
          const after = reconcile({
            sections: d.submission.definition?.sections, changed: changedRef.current, base: sent, local, server, sent, sentPaths: paths,
            seen, inFlight: [...flyingRef.current].flat(), dropped: d.submission.dropped_rows, held: heldPaths(), focus: focusRef.current,
          });
          holdConflicts(after.conflicts);
          // Keys the user touched while this save was in flight stay touched, and their paths stay to be sent (L196.4);
          // the server's marks fill in the rest.
          const settled = settleMarks(sentNa, naTouchedRef.current);
          naTouchedRef.current = settled.touched;
          const serverMarks = old ? { ...naFlagsRef.current } : naFromSubmission(d.submission.na_flags);
          // A typed value under a mark the server holds is gone there: drop it from the dirty set so it is not re-sent in a loop.
          const split = dropCovered(after.dirty, serverMarks);
          if (split.dropped.length > 0 && !droppedToldRef.current) {
            droppedToldRef.current = true;
            toast.info(t('fill.mark_dropped_value'));
          }
          const dirty = [...new Set([...split.kept, ...settled.paths])];
          changedRef.current = dirty;
          const nextNa = { ...serverMarks, ...naTouchedRef.current };
          naFlagsRef.current = nextNa;
          setNaFlags(nextNa);
          if (asked.owner !== null) void settleQueue(id, asked.owner);
          setPendingCount(dirty.length);
          const merged = after.answers;
          for (const p of split.dropped) {
            const r = readPath(server, p);
            if (r.found) writePath(merged, p, r.value);
            else removePath(merged, p);
          }
          answersRef.current = merged;
          if (!old) {
            setChurchRows(d.submission.church_rows);
            noteReplaced(applyRollups(local, d.submission.rollups).replaced);
            if (d.submission.rollups) setRollups(d.submission.rollups);
          }
          // A value the server ignored in a locked field is shown beside the figure it kept.
          if (d.rollup_ignored?.length) setReplaced((cur) => ({ ...cur, ...Object.fromEntries(d.rollup_ignored!.map((r) => [r.path, r.typed])) }));
          setDraftAnswers(merged); // server's recalculated values win except for in-flight edits
          setSync('saved');
          setSavedAt(new Date());
          if (sendable({ sections: d.submission.definition?.sections, changed: dirty, current: merged, baseline: server, held: heldPaths(), sentRows: sentRowsRef.current }).length > 0) {
            if (timerRef.current) clearTimeout(timerRef.current);
            timerRef.current = setTimeout(() => flushRef.current(), 1500);
          }
        },
      async (e: unknown) => {
          flyingRef.current.delete(paths);
          // Offline or a server that cannot answer (L210.3): the pending paths are kept and replay on reconnect.
          const values: Record<string, unknown> = {};
          for (const p of paths) {
            const r = readPath(current, p);
            if (r.found) values[p] = r.value;
          }
          const kept = await keepFailedSave(asked, id, { paths, values, na_flags: sentNa, base_version: body.base_version, form_version: body.form_version }, e);
          if (!kept.mine) return;
          if (e instanceof ApiError && serverCannotAnswer(e.status)) {
            if (kept.queue) setPendingCount(collapseQueue(kept.queue).paths.length);
            setSync('offline');
          } else if (e instanceof ApiError && e.status === 409 && e.code === 'draft_conflict' && id) {
            // D66: the server kept every other path; the user chooses theirs or mine for these.
            const d = e.details as RefusalDetails | undefined;
            baselineRef.current = holdRefusal({ details: d, sent: current, baseline: baselineRef.current, hold: holdConflicts });
            // The version moves on with the server's copy: without it, the next poll still brings theirs.
            void pollSubmission(id, null).then((res) => {
              if (res.notModified) return;
              const old = isBehind(res.submission.answers_version, versionRef.current);
              const seen = old ? undefined : baselineRef.current;
              const remote = (old && baselineRef.current) || asAnswers(res.submission.answers, res.submission.definition);
              if (!old) {
                etagRef.current = res.etag;
                baselineRef.current = remote;
                versionRef.current = res.submission.answers_version ?? versionRef.current;
              }
              // What the save did merge is stored; the conflicting paths stay the screen's until the choice.
              const after = reconcile({
                sections: res.submission.definition?.sections, changed: changedRef.current, base: sent, local: answersRef.current ?? {},
                server: remote, sent, sentPaths: paths, seen, inFlight: [...flyingRef.current].flat(), dropped: d?.dropped_rows, held: heldPaths(), focus: focusRef.current,
              });
              changedRef.current = after.dirty;
              answersRef.current = after.answers;
              setDraftAnswers(after.answers);
              holdConflicts(after.conflicts);
            }).catch(() => undefined);
            setSync('failed');
          } else {
            setSync('failed');
            // L317.6: a save the audited period refuses says why, not only "not saved".
            const refused = refusalText(e, (k, v) => t(k, v ?? {}));
            if (refused) toast.error(refused);
          }
      },
    // L216.5: a storage failure while the answer is kept says so.
    )).catch(() => setSync('failed'));
  }, [id, save, editMode, toast, t, noteReplaced, definition, heldPaths, holdConflicts]);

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
    if (!id || !editable || editMode || sync === 'saving') return;
    try {
      // L337: a copy without row ids is asked for in full: naming them changed neither its version nor its ETag.
      const unnamed = hasUnnamedRows(answersRef.current) || hasUnnamedRows(baselineRef.current);
      const res = await pollSubmission(id, unnamed ? null : etagRef.current);
      if (res.notModified) return;
      // L336: an answer older than the last save would move the screen back and look like someone else's change.
      const version = res.submission.answers_version;
      if (isOldAnswer(version, versionRef.current) && !(unnamed && version === versionRef.current)) {
        // The answers are not news; the weekly reports' figures may be, and what waits still goes.
        if (version === versionRef.current) {
          etagRef.current = res.etag;
          noteReplaced(applyRollups(answersRef.current ?? {}, res.submission.rollups).replaced);
          if (res.submission.rollups) setRollups(res.submission.rollups);
          if (changedRef.current.length > 0) flush();
        }
        return;
      }
      etagRef.current = res.etag;
      const remote = asAnswers(res.submission.answers, res.submission.definition);
      const base = baselineRef.current;
      baselineRef.current = remote;
      noteReplaced(applyRollups(answersRef.current ?? {}, res.submission.rollups).replaced);
      if (res.submission.rollups) setRollups(res.submission.rollups);
      versionRef.current = res.submission.answers_version ?? versionRef.current;
      // The marks the user has not touched follow the server, as the answers do.
      const polledNa = { ...naFromSubmission(res.submission.na_flags), ...naTouchedRef.current };
      naFlagsRef.current = polledNa;
      setNaFlags(polledNa);
      const pending = changedRef.current;
      // Rows are matched by id; what is pending stays the screen's (L335).
      const sections = res.submission.definition?.sections;
      const merged = reconcile({ sections, changed: pending, base, local: answersRef.current ?? {}, server: remote, seen: base, inFlight: [...flyingRef.current].flat(), held: heldPaths(), focus: focusRef.current });
      holdConflicts(merged.conflicts);
      changedRef.current = merged.dirty;
      answersRef.current = merged.answers;
      setDraftAnswers(merged.answers);
      if (pending.length === 0) formVersionRef.current = res.submission.form_version ?? formVersionRef.current;
      else flush(); // connectivity is back — replay pending changes
      if (res.submission.last_edit?.user_name) setUpdatedBy(res.submission.last_edit.user_name);
    } catch {
      // poll failure is silent — the next tick retries
    }
  }, [id, editable, editMode, sync, flush, noteReplaced, heldPaths, holdConflicts]);

  // L337: a copy from before rows had ids is replaced as soon as it is on the screen, not at the next tick.
  const loaded = draftAnswers !== null;
  useEffect(() => {
    if (loaded && hasUnnamedRows(answersRef.current)) void poll();
  }, [loaded, poll]);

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
    const list = conflictsRef.current;
    for (const c of list) if (c.reason === 'row_removed' && choices[c.path] !== 'theirs') sentRowsRef.current.add(rowPath(c.path)!.id);
    const out = resolveChoices({ conflicts: list, choices, answers: answersRef.current ?? {}, latest: baselineRef.current, marks: naFlagsRef.current, touched: naTouchedRef.current, changed: changedRef.current });
    naTouchedRef.current = out.touched;
    naFlagsRef.current = out.marks;
    setNaFlags(out.marks);
    answersRef.current = out.answers;
    setDraftAnswers(out.answers);
    changedRef.current = out.changed;
    resolvedRef.current = out.resolved;
    conflictsRef.current = [];
    setConflicts([]);
    setConflictsOpen(false);
    setSync('idle');
    // Every choice was "theirs" and nothing is left to send: nothing is waiting either.
    if (changedRef.current.length === 0 && id) void clearQueue(id);
    flush();
  };

  /** The paths the screen's copy differs from the server's, added to what waits; calculated ones never are. */
  const noteChanges = useCallback((next: Answers) => {
    if (!baselineRef.current) return;
    changedRef.current = editedPaths(definition?.sections, [...changedRef.current, ...diffPaths(baselineRef.current, next)]);
  }, [definition]);

  const onChange = useCallback(
    (path: string, value: unknown) => {
      // L338.2: a picker left open while a poll removed its row must not bring the row back.
      if (isGoneRow(answersRef.current, path)) return;
      if (namingRef.current) {
        namingRef.current = false;
        focusRef.current = byRowId(answersRef.current ?? {}, path);
        return;
      }
      setDraftAnswers((current) => {
        const next: Answers = JSON.parse(JSON.stringify(current ?? {}));
        writePath(next, path, value);
        nameNewRows(current, next, path);
        // Only a text field holds a cursor; a choice made in a list or a box is not "being typed".
        if (typingRef.current) focusRef.current = byRowId(next, path);
        if (definition) recalculate(definition.sections, next); // instant feedback
        noteChanges(next);
        answersRef.current = next;
        return next;
      });
      scheduleSave();
    },
    [definition, scheduleSave, noteChanges],
  );

  // D72: write a whole plan in one update: one clone, one recalculation, one diff (an 80-church district has ~240 cells).
  const onApplyMany = useCallback(
    (cells: Suggestion[]) => {
      setDraftAnswers((current) => {
        const next: Answers = JSON.parse(JSON.stringify(current ?? {}));
        // Re-check at apply time: a cell the filler typed meanwhile is left alone.
        for (const cell of planSuggestions(next, cells).apply) {
          writePath(next, cell.path, cell.value);
          nameNewRows(current, next, cell.path);
        }
        if (definition) recalculate(definition.sections, next);
        noteChanges(next);
        answersRef.current = next;
        return next;
      });
      scheduleSave();
    },
    [definition, scheduleSave, noteChanges],
  );

  const onAddRow = useCallback(
    (sectionKey: string) => {
      setDraftAnswers((current) => {
        const next: Answers = JSON.parse(JSON.stringify(current ?? {}));
        const rows: unknown[] = Array.isArray(next[sectionKey]) ? [...next[sectionKey]] : [];
        rows.push({ _row: rowId() });
        next[sectionKey] = rows;
        // L332: a blank row is nothing to save (the server drops it); the first thing typed in it is.
        answersRef.current = next;
        return next;
      });
    },
    [],
  );

  const onRemoveRow = useCallback(
    (sectionKey: string, index: number) => {
      setDraftAnswers((current) => {
        const next: Answers = JSON.parse(JSON.stringify(current ?? {}));
        const rows: unknown[] = Array.isArray(next[sectionKey]) ? [...next[sectionKey]] : [];
        rows.splice(index, 1);
        next[sectionKey] = rows;
        focusRef.current = null;
        noteChanges(next);
        answersRef.current = next;
        return next;
      });
      scheduleSave();
    },
    [scheduleSave, noteChanges],
  );

  // L193.1, L193.2: a mark set or lifted is the path `na_flags.<key>`, sent as true or false; marking a field
  // empties its value in the form state (the server drops it too).
  const onToggleNa = useCallback(
    (path: string, fieldKey: string) => {
      const on = !naFlagsRef.current[fieldKey];
      const next = { ...naFlagsRef.current, [fieldKey]: on };
      naFlagsRef.current = next;
      setNaFlags(next);
      naTouchedRef.current = { ...naTouchedRef.current, [fieldKey]: on };
      changedRef.current = [...new Set([...changedRef.current, `na_flags.${fieldKey}`])];
      if (on) {
        setDraftAnswers((current) => {
          const answers: Answers = JSON.parse(JSON.stringify(current ?? {}));
          removePath(answers, path);
          if (definition) recalculate(definition.sections, answers);
          noteChanges(answers);
          answersRef.current = answers;
          return answers;
        });
      }
      scheduleSave();
    },
    [scheduleSave, definition, noteChanges],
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

  // L182: an edit first runs a dry run; the pastor sees the changes and confirms the warnings in one sheet.
  const [review, setReview] = useState<EditReview | null>(null);
  const [reviewSeq, setReviewSeq] = useState(0);
  const [noteProblems, setNoteProblems] = useState<Record<string, string>>({});
  const editPaths = () => sendable({ sections: definition?.sections, changed: changedRef.current, current: answersRef.current ?? {}, baseline: baselineRef.current, held: heldPaths() });
  const editBody = () => ({
    // The figures the server works out (calculated cells, totals) are not typed edits: they are left out of the paths (L194.5).
    id: id!, answers: answersFor(editPaths(), answersRef.current!), changed_paths: editPaths(), base_version: versionRef.current,
    // Only the marks the user changed are sent (L193.1); the path `na_flags.<key>` is in changed_paths.
    na_flags: Object.keys(naTouchedRef.current).length > 0 ? { ...naTouchedRef.current } : undefined,
  });
  // L209.2: what was queued is already in the report, so there is nothing to send and nothing to attend to.
  const [stuck, setStuck] = useState(false);
  const reportNow = () => ({ definition, answers: baselineRef.current ?? submission?.answers, na_flags: submission?.na_flags });
  const dropIfUnchanged = async (outcome: unknown, asked: AskedSession): Promise<boolean> => {
    if (!id || !(await asked.unchanged())) return false;
    const result = await clearIfNothingChanges(id, outcome, reportNow(), asked.owner);
    // L210.5: not held by the report, so the queue stays and the panel offers Discard.
    if (result === 'differs') setStuck(true);
    if (result !== 'cleared') return false;
    toast.info(t('fill.unsent_already_there'));
    router.replace(`/(app)/reports/${id}` as never);
    return true;
  };
  const saveEdit = async () => {
    if (!id || !answersRef.current) return;
    if (conflictsRef.current.length > 0) { setConflictsOpen(true); return; }
    if (editPaths().length === 0 && Object.keys(naTouchedRef.current).length === 0) { void clearIfNothingChanges(id, { code: 'no_changes' }, reportNow()); router.replace(`/(app)/reports/${id}` as never); return; }
    setEditError(null);
    const asked = await askSession(getToken);
    dryRun.mutate(editBody(), {
      onSuccess: (r) => void dropIfUnchanged(r, asked).then((dropped) => { if (!dropped) setReview(toReview(r)); }),
      onError: async (e) => {
        if (await dropIfUnchanged(e, asked)) return;
        // L196.2: someone changed the report since the edit began; take the new version, or every tap gives the same 409.
        if (classifyEditFailure(e).kind === 'conflict') { void recheckAfterConflict(e as ApiError); return; }
        setEditError(editErrorText(e, t));
      },
    });
  };
  // L193.3: someone changed the report since the dry run. Say so, take the new version, run the dry run again and show
  // the sheet again; the edit is never sent on figures the user did not see.
  const recheckAfterConflict = async (conflict: ApiError) => {
    if (!id) return;
    const by = (conflict.details as { paths?: { by?: { name?: string } | null }[] } | undefined)?.paths?.[0]?.by?.name;
    setEditError(by ? t('reports.edit_conflict_recheck_by', { name: by }) : t('reports.edit_conflict_recheck'));
    try {
      const res = await pollSubmission(id, null);
      if (res.notModified) return;
      const remote = asAnswers(res.submission.answers, res.submission.definition);
      baselineRef.current = remote;
      versionRef.current = res.submission.answers_version ?? versionRef.current;
      const merged = reconcile({ sections: res.submission.definition?.sections, changed: changedRef.current, base: null, local: answersRef.current ?? remote, server: remote });
      changedRef.current = merged.dirty;
      answersRef.current = merged.answers;
      setDraftAnswers(merged.answers);
      const r = await dryRun.mutateAsync(editBody());
      setReviewSeq((n) => n + 1); // earlier ticks were for figures the user has not seen in full: start the sheet clean
      setReview(toReview(r));
    } catch (e2) {
      setEditError(editErrorText(e2, t));
    }
  };
  const confirmEdit = async (acknowledged: string[], notes: Record<string, string>) => {
    if (!id || !answersRef.current) return;
    setEditError(null);
    setNoteProblems({});
    const asked = await askSession(getToken);
    editSent.mutate(
      { ...editBody(), acknowledged_warnings: acknowledged, warning_notes: Object.keys(notes).length ? notes : undefined },
      {
        onSuccess: () => { if (asked.owner !== null) void clearQueue(id, asked.owner); setReview(null); toast.success(t('reports.edit_saved')); router.replace(`/(app)/reports/${id}` as never); },
        onError: async (e) => {
          if (await dropIfUnchanged(e, asked)) return;
          if (classifyEditFailure(e).kind === 'conflict') { void recheckAfterConflict(e as ApiError); return; }
          // A warning raised since the dry run comes back with the error: show it in the same sheet.
          const w = e instanceof ApiError && e.code === 'warnings_unacknowledged'
            ? (e.details as { warnings?: { id: string; message: string }[] } | undefined)?.warnings
            : undefined;
          if (w) setReview((r) => (r ? { ...r, warnings: w } : r));
          // A bad note is shown against its warning, not as a bare error.
          const problems = noteErrors(e);
          setNoteProblems(problems);
          setEditError(Object.keys(problems).length > 0 ? null : editErrorText(e, t));
        },
      },
    );
  };

  const { data: revisions } = useRevisions(id);
  const queued = useQueuedBatches(id);
  // L210.6: a report with a queue that can no longer be opened is shown from the copy this device keeps.
  const noAccess = queued.length > 0 && error instanceof ApiError && (error.status === 403 || error.status === 404);
  const copy = useCachedSubmission(id, noAccess);
  const sendBackNote = useMemo(
    () => [...(revisions ?? [])].reverse().find((r) => r.action === 'return')?.note ?? null,
    [revisions],
  );

  // L319.2, L322.2: a report of an audited period only reads, however it was reached. It says so itself; My Forms
  // says it too, for a copy stored before the mark.
  if (id !== null && (submission?.closed || mine?.some((i) => i.submission_id === id && i.closed))) return <Redirect href={`/(app)/reports/${id}` as never} />;

  if (isNew) {
    return (
      <Screen>
        {draft.isError ? (
          <ErrorState message={startFailText(draft.error, (k, v) => t(k, v ?? {}), t('fill.start_failed'))} />
        ) : (
          <SkeletonBlock height={200} />
        )}
      </Screen>
    );
  }

  if (error && noAccess && id !== null) {
    if (copy === undefined) return <Screen><SkeletonBlock height={200} /></Screen>;
    return (
      <Screen>
        {copy ? (
          <AttentionPanel submission={{ ...copy, id, can: {}, edit_request: null }} queue={queued} names={{ ...answerChurchNames(copy.answers), ...churchNames(copy.church_rows) }} noAccess />
        ) : (
          <>
            <ErrorState message={error.message} onRetry={() => void refetch()} />
            <DiscardQueued submissionId={id} count={typedPaths(undefined, collapseQueue(queued).paths).length} />
          </>
        )}
      </Screen>
    );
  }
  if (error) {
    return (
      <Screen>
        {/* L219.1: the shell has the offline banner; this says why there is nothing here. */}
        <ErrorState
          message={error instanceof ApiError && error.status === 0 ? t(deviceOnline() ? 'auth.server_unavailable' : 'fill.not_on_device') : error.message}
          onRetry={() => void refetch()}
        />
      </Screen>
    );
  }
  if (isLoading || !submission || !definition || !draftAnswers) {
    return <Screen><SkeletonBlock height={200} /><SkeletonBlock height={200} /></Screen>;
  }

  const carryLocks = (draftAnswers._meta?.carry ?? {}) as Record<string, boolean>;
  const newFields = newFieldPaths(submission, draftAnswers);
  const moved = submission.version_moved ?? (draftAnswers._meta?.version_moved as { from_version: number; to_version: number } | undefined);
  const dueOn = submission.period?.due_on;
  // Days left are counted in the conference time zone (L187), never from the device clock.
  // A sent report has nothing left to count; an overdue one says so (it was clamped to 0 days left before).
  const left = dueOn && submission.status !== 'submitted' ? cd.daysLeft(dueOn) : null;

  // L208.1: what can no longer be saved as a draft is listed beside the report as the server holds it.
  const attention = needsAttention(submission.status, queued.length > 0, editMode && !!editable);
  const shownAnswers = attention ? submission.answers ?? draftAnswers : draftAnswers;
  const names = { ...answerChurchNames(draftAnswers), ...churchNames(churchRows ?? submission.church_rows) };
  const attentionPanel = attention || (stuck && queued.length > 0) ? (
    <AttentionPanel
      submission={submission}
      queue={queued}
      names={names}
      onReview={editMode ? undefined : () => router.push(`/(app)/forms/${id}?edit=1` as never)}
      onDiscarded={editMode ? () => router.replace(`/(app)/reports/${id}` as never) : undefined}
    />
  ) : null;

  const conflictModal = (
    <ConflictModal conflicts={conflictsOpen && conflicts.length > 0 ? conflicts : null} definition={definition} answers={draftAnswers} myValueOf={(p) => readPath(answersRef.current ?? {}, p).value} onResolve={resolveConflicts} onClose={() => setConflictsOpen(false)} />
  );
  const conflictBanner = conflicts.length > 0 ? (
    <GlassCard style={[styles.returnBanner, { borderColor: theme.warnBorder }]}>
      <Text accessibilityRole="alert" style={[styles.returnTitle, { color: theme.warnText }]}>{t('fill.conflicts_waiting', { count: conflicts.length })}</Text>
      <NeuButton title={t('fill.conflicts_choose')} variant="secondary" size="sm" onPress={() => setConflictsOpen(true)} />
    </GlassCard>
  ) : null;
  const syncIndicator = (
    <SyncIndicator state={conflicts.length > 0 ? 'choose' : sync} savedAt={savedAt} pending={pendingCount} updatedBy={updatedBy} onRetry={() => { setSync('idle'); flush(); }} />
  );
  const backLink = (
    <Pressable accessibilityRole="button" onPress={() => router.push('/(app)/forms' as never)} style={phone ? styles.backHit : undefined}>
      <Text style={[styles.backLink, { color: theme.textSoft }]}>‹ {t('forms.title')}</Text>
    </Pressable>
  );

  // L174: "Whole district / Church by church" shows when the form's entry_mode is both, and nowhere else.
  const hasBlocks = (definition.sections ?? []).some((s) => s.layout === 'blocks');
  const entryMode: 'district' | 'per_church' | undefined = definition.entry_mode === 'both'
    ? (entryChoice ?? (hasBlocks ? draftAnswers._meta?.scope : undefined) ?? (phone ? 'per_church' : 'district'))
    : undefined;
  const pickEntryMode = (v: string) => {
    setEntryChoice(v as 'district' | 'per_church');
    // A blocks section keeps the choice in its answers (the server reads it); other sections only use it as an entry aid.
    if (hasBlocks) onChange('_meta.scope', v);
  };
  // The switch is for church_table and blocks sections; a form whose church sections are all cards (monthly financial) has none.
  const churchSections = (definition.sections ?? []).filter((s) => s.layout === 'church_table' || s.layout === 'blocks');
  const allCards = churchSections.length > 0 && churchSections.every((s) => s.layout === 'church_table' && s.card_layout);
  const entrySwitch = entryMode && editable && !allCards ? (
    <View style={styles.entrySwitch}>
      <SegmentedControl
        options={[
          { value: 'district', label: t('forms.entry_district') },
          { value: 'per_church', label: t('forms.entry_church') },
        ]}
        value={entryMode}
        onChange={pickEntryMode}
      />
      <Text style={[styles.sub, { color: theme.textSoft }]}>{t('forms.entry_mode_hint')}</Text>
    </View>
  ) : null;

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
  const chipsAll = <><ProvenanceLine submission={submission} />{chips}{entrySwitch}</>;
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

  const editBanner = editMode && editable ? (
    <GlassCard style={[styles.returnBanner, { borderColor: theme.accent }]}>
      <Text style={[styles.returnTitle, { color: theme.text }]}>{t('reports.editing_sent')}</Text>
      <Text style={[styles.returnNote, { color: theme.textSoft }]}>{t('reports.editing_sent_hint')}</Text>
      {editError && !review ? <Text accessibilityRole="alert" style={[styles.returnNote, { color: theme.danger, marginTop: 6 }]}>{editError}</Text> : null}
    </GlassCard>
  ) : null;

  const movedBanner = moved && editable ? (
    <GlassCard style={[styles.returnBanner, { borderColor: theme.accent }]}>
      <Text style={[styles.returnTitle, { color: theme.text }]}>{t('fill.version_moved', { from: moved.from_version, to: moved.to_version })}</Text>
      <Text style={[styles.returnNote, { color: theme.textSoft }]}>{newFields.size > 0 ? t('fill.version_moved_hint') : t('fill.version_moved_none')}</Text>
    </GlassCard>
  ) : null;

  return (
    <>
      {conflictModal}
      <EditReviewSheet
        key={`${review ? 'open' : 'closed'}-${reviewSeq}`}
        review={review}
        noteProblems={noteProblems}
        names={names}
        definition={definition}
        saving={editSent.isPending}
        error={editError}
        onConfirm={confirmEdit}
        onClose={() => { setReview(null); setEditError(null); }}
      />
      {/* eslint-disable-next-line react-hooks/refs -- one map for the life of the screen; nothing renders from it here */}
      <UnfinishedInput.Provider value={unfinishedRef.current}>
      <FieldFocus.Provider value={onFieldFocus}>
      <TreasuryProvider submission={submission} editable={!!editable}>
      <FillStepper
        key={params.part ?? ''}
        initialSectionKey={params.part === '1' && phone ? cashBookSection(definition)?.key : undefined}
        variant={phone ? 'phone' : wide ? 'wide' : 'stepper'}
        definition={params.part === '1' || params.part === '2' ? definitionPart(definition, params.part === '2' ? 2 : 1) : definition}
        answers={shownAnswers}
        editable={!!editable}
        renderer={{
          onChange: editable ? onChange : undefined,
          onAddRow: editable ? onAddRow : undefined,
          onRemoveRow: editable ? onRemoveRow : undefined,
          carryLocks,
          newFields,
          naFlags: attention ? naFromSubmission(submission.na_flags) : naFlags,
          onToggleNa: editable ? onToggleNa : undefined,
          confirmations: signOffConfirmations(submission),
          rollups,
          replaced,
          autoValues: submission.auto_values,
          senderName: user?.name,
          entryMode,
          churchRows: churchRows ?? submission.church_rows,
          pendingPaths: () => changedRef.current,
        }}
        daysLeft={left}
        topRow={<>{backLink}{attention ? null : syncIndicator}</>}
        title={`${label(submission.form.title)} · ${submission.period?.label}`}
        badge={<StatusBadge status={submission.display_status} />}
        subline={`${multi && submission.subject?.church ? `${submission.subject.church.name} · ` : ''}${submission.district ?? submission.zone ?? ''} · ${t('common.due', { date: cd.day(dueOn, true) })}`}
        chips={chipsAll}
        suggest={suggestButton}
        banner={<>{conflictBanner}{attentionPanel}{editBanner}{movedBanner}{returnBanner}</>}
        finishLabel={editMode ? (dryRun.isPending ? t('forms.saving') : t('reports.review_changes')) : undefined}
        noFinish={!offersFinish(submission.status, editMode && !!editable)}
        onFinish={() => {
          // L337: half-typed input would be left behind: name the field and stay.
          const half = unfinishedPath(unfinishedRef.current, answersRef.current ?? {});
          if (half) { toast.error(t('fill.finish_field', { field: fieldLabelForPath(definition, half, answersRef.current) })); return; }
          if (editMode) { void saveEdit(); return; } if (conflictsRef.current.length > 0) { setConflictsOpen(true); return; } void flush().then(() => router.push(`/(app)/forms/${id}/preview` as never)); }}
      />
      </TreasuryProvider>
      </FieldFocus.Provider>
      </UnfinishedInput.Provider>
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
      {state === 'choose' ? <Text style={[styles.syncText, { color: theme.warnText }]}>{t('fill.waiting_choice')}</Text> : null}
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
  entrySwitch: { marginBottom: 12, gap: 6 },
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
