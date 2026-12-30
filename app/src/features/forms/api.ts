/** Server-state hooks for the reporting flow (react-query). */
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';

import { draftBody } from '../treasury/live/church';
import { api, API_BASE, ApiError, refusedError, tokenRefused } from '../../lib/api';
import { appHeaders } from '../../lib/appHeaders';
import { askSession, readThrough } from '../../lib/askSession';
import { getToken } from '../../lib/storage';
import { REQUEST_MS, withTimeLimit } from '../../lib/timeLimit';
import { cacheKeys } from '../../offline/cache';
import { keepCopy, noteStarted } from '../../offline/copies';
import { getOwner } from '../../offline/owner';
import type { RowsByTable } from './afterSave';
import { upgradeSubmission } from './upgradeSubmission';
import type { EditReview } from './editReview';
import type { FieldChange } from './historyChanges';
import type { MyFormItem, MyFormsMeta, PreviewResult, Submission } from './types';

/**
 * L216.6: the queries that read through the offline store run once even with no connection (TanStack's
 * `offlineFirst` pauses only the retries), and a lost connection is not retried, so they never hang on a skeleton.
 */
const READ_THROUGH = {
  networkMode: 'offlineFirst' as const,
  retry: (failures: number, error: Error) => !(error instanceof ApiError && error.status === 0) && failures < 1,
};

const myFormsQuery = (includePast: boolean) => ({
  ...READ_THROUGH,
  queryKey: ['my-forms', includePast] as const,
  queryFn: () => readThrough(getToken, cacheKeys.myForms, () =>
    api<{ data: MyFormItem[]; meta?: MyFormsMeta }>(includePast ? 'my/forms?include_past=1' : 'my/forms')),
});

export function useMyForms(enabled = true, includePast = false) {
  return useQuery({ ...myFormsQuery(includePast), enabled, select: (d) => d.data });
}

/** Configured reminder offsets from the same cached my/forms response. */
export function useMyFormsMeta(enabled = true) {
  return useQuery({ ...myFormsQuery(false), enabled, select: (d) => d.meta });
}

export function useSubmission(id: number | null) {
  return useQuery({
    ...READ_THROUGH,
    queryKey: ['submission', id],
    enabled: id != null,
    // Status changes externally (an officer returns a report, a co-editor's
    // merge lands) — never serve a cached copy on mount.
    staleTime: 0,
    queryFn: () => readThrough(getToken, () => cacheKeys.submission(id!), () => api<{ submission: Submission }>(`submissions/${id}`), (key, answer, owner) => keepCopy(key, answer, owner, id!)),
    // The API sends v2; an offline-cached older copy is upgraded here (no-op on v2).
    select: (d) => upgradeSubmission(d.submission),
  });
}

export { upgradeSubmission };

export type PollResult =
  | { notModified: true }
  | { notModified: false; submission: Submission; etag: string | null };

/** Shared-draft poll — If-None-Match → 304 short-circuit (spec: 15s while open). */
export async function pollSubmission(id: number, etag: string | null): Promise<PollResult> {
  const key = cacheKeys.submission(id);
  const asked = await askSession(getToken);
  let answer: { res: Response; body: { submission: Submission } | null; refusal?: { code?: string; message?: string; details?: unknown } };
  try {
    answer = await withTimeLimit(REQUEST_MS, async (signal) => {
      const res = await fetch(`${API_BASE}/submissions/${id}`, {
        headers: {
          Accept: 'application/json',
          ...appHeaders(),
          ...(asked.token ? { Authorization: `Bearer ${asked.token}` } : {}),
          ...(etag ? { 'If-None-Match': etag } : {}),
        },
        signal,
      });
      const refusal = res.ok || res.status === 304 ? undefined : ((await res.json().catch(() => null)) as { error?: { code?: string; message?: string; details?: unknown } } | null)?.error;
      return { res, body: res.ok ? ((await res.json()) as { submission: Submission }) : null, refusal };
    });
  } catch {
    throw new ApiError(0, 'network', 'Cannot reach the server. Check your connection and try again.');
  }
  const { res, body, refusal } = answer;
  const code = refusal?.code;
  if (res.status === 401 && asked.token) {
    await tokenRefused(asked.token, code, asked.owner);
    throw new ApiError(401, code ?? 'unauthenticated', 'Please sign in again.');
  }
  // L216.5: an answer for a session that is gone is not handed to the screen.
  if (!(await asked.unchanged())) throw new ApiError(0, 'session_changed', 'Cannot reach the server. Check your connection and try again.');
  if (res.status === 304) return { notModified: true };
  if (!body) throw refusedError(res.status, refusal, res.headers, 'poll_failed', `Poll failed (${res.status})`);
  void keepCopy(key, body, asked.owner, id);
  return { notModified: false, submission: upgradeSubmission(body.submission), etag: res.headers.get('ETag') };
}

export function useDraft() {
  const qc = useQueryClient();
  return useMutation({
    // `churchId` only for someone posted to two or more churches (L346).
    mutationFn: ({ formKey, periodId, churchId }: { formKey: string; periodId: number; churchId?: number }) =>
      api<{ submission: Submission }>(`forms/${formKey}/periods/${periodId}/draft`, { method: 'POST', body: draftBody(churchId) }),
    onSuccess: async (d, { formKey, periodId }) => {
      await noteStarted(getOwner(), formKey, periodId, d.submission.id, d.submission.subject);
      qc.setQueryData(['submission', d.submission.id], { submission: upgradeSubmission(d.submission) });
    },
  });
}

export type SaveInput = {
  id: number;
  answers: Record<string, unknown>;
  na_flags?: Record<string, unknown>;
  changed_paths?: string[];
  base_version?: number;
  /** D45, P5R-03: the number of the form version the answers were filled against (online and queued saves). */
  form_version?: number;
  /** Paths re-sent after the user chose in a draft_conflict (D66). */
  resolved_paths?: string[];
};

/** L307.4: a value sent for a field the weekly reports fill; the server kept `value` instead. */
export type RollupIgnored = { path: string; typed: unknown; value: string };

export function useSave() {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: ({ id, ...body }: SaveInput) =>
      api<{ submission: Submission & { dropped_rows?: RowsByTable }; rollup_ignored?: RollupIgnored[] }>(`submissions/${id}`, { method: 'PUT', body, anySession: true }),
    onMutate: () => askSession(getToken),
    onSuccess: async (d, _v, asked) => {
      if (await asked?.unchanged()) qc.setQueryData(['submission', d.submission.id], { submission: d.submission });
    },
  });
}

export function usePreview() {
  return useMutation({
    mutationFn: (id: number) => api<PreviewResult>(`submissions/${id}/preview`, { method: 'POST', body: {} }),
  });
}

export function useSubmit() {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: ({ id, acknowledged_warnings, warning_notes }: {
      id: number;
      acknowledged_warnings?: string[];
      warning_notes?: Record<string, string>;
    }) => api<{ submission: Submission }>(`submissions/${id}/submit`, {
      method: 'POST',
      body: { acknowledged_warnings, warning_notes },
    }),
    onSuccess: (d) => {
      qc.setQueryData(['submission', d.submission.id], { submission: d.submission });
      void qc.invalidateQueries({ queryKey: ['my-forms'] });
      void qc.invalidateQueries({ queryKey: ['submissions'] });
    },
  });
}

export function useWorkflowAction(action: 'return' | 'received') {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: ({ id, note }: { id: number; note?: string }) =>
      api<{ submission: Submission }>(`submissions/${id}/${action}`, { method: 'POST', body: { note } }),
    onSuccess: (d) => {
      qc.setQueryData(['submission', d.submission.id], { submission: d.submission });
      void qc.invalidateQueries({ queryKey: ['submission', d.submission.id] });
      void qc.invalidateQueries({ queryKey: ['revisions', d.submission.id] });
      void qc.invalidateQueries({ queryKey: ['changes', d.submission.id] });
      void qc.invalidateQueries({ queryKey: ['submissions'] });
      void qc.invalidateQueries({ queryKey: ['my-forms'] });
    },
  });
}

export function useRevisions(id: number | null) {
  return useQuery({
    queryKey: ['revisions', id],
    enabled: id != null,
    // Revision list changes externally (return/receive) — refetch on mount.
    staleTime: 0,
    queryFn: () =>
      api<{ data: { version: number; action: string; actor: { id: number; name: string } | null; note: string | null; created_at: string }[] }>(
        `submissions/${id}/revisions`,
      ),
    select: (d) => d.data,
  });
}

export type EditBody = {
  id: number; answers: Record<string, unknown>; changed_paths: string[]; base_version?: number; na_flags?: Record<string, boolean>;
  acknowledged_warnings?: string[]; warning_notes?: Record<string, string>;
};

/** L182: the dry run of an edit: what would change and what blocks or warns (`POST submissions/{id}/edits`, `dry_run: true`). Saves nothing. */
export function useEditDryRun() {
  return useMutation({
    mutationFn: ({ id, ...body }: EditBody) =>
      api<EditReview>(`submissions/${id}/edits`, { method: 'POST', body: { ...body, dry_run: true } }),
  });
}

/** L194.11: the field changes of a report, for its History (`GET /submissions/{id}/changes`). */
export function useChanges(id: number | null, enabled = true) {
  return useQuery({
    queryKey: ['changes', id],
    enabled: id != null && enabled,
    staleTime: 0,
    retry: false,
    queryFn: () => api<{ data: FieldChange[] }>(`submissions/${id}/changes`),
    select: (d) => d.data,
  });
}

/** L176: edit a sent report inside its edit window (`POST submissions/{id}/edits`); the answers and the paths that changed. */
export function useEditSent() {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: ({ id, ...body }: EditBody) =>
      api<{ submission: Submission }>(`submissions/${id}/edits`, { method: 'POST', body, anySession: true }),
    onMutate: () => askSession(getToken),
    onSuccess: async (d, _v, asked) => {
      if (!(await asked?.unchanged())) return;
      qc.setQueryData(['submission', d.submission.id], { submission: d.submission });
      void qc.invalidateQueries({ queryKey: ['submissions'] });
      void qc.invalidateQueries({ queryKey: ['revisions', d.submission.id] });
    },
  });
}

/** L176: after the window closed, ask for the report to be opened for editing (`POST submissions/{id}/edit-requests`). */
export function useRequestEdit() {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: ({ id, reason }: { id: number; reason: string }) =>
      api<unknown>(`submissions/${id}/edit-requests`, { method: 'POST', body: { reason } }),
    onSuccess: (_d, v) => {
      void qc.invalidateQueries({ queryKey: ['submission', v.id] });
      void qc.invalidateQueries({ queryKey: ['submissions'] });
    },
  });
}
