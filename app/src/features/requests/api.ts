/**
 * Server state for the owner's side of the builder (API_CONTRACT.md "Requests" and "Reviews", D4, D27,
 * L141, L148): form requests with their paper scans, and the versions waiting for the owner's approval.
 */
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';

import { api } from '../../lib/api';
import type { FormDefinition } from '../forms/types';
import type { Approval, Audiences, FormRequest, HomeCard, HomeStat, Impact, Unit, UserRef, VersionRow, DesignFormSummary } from '../builder/api';

export type { FormRequest } from '../builder/api';
export type RequestKind = FormRequest['kind'];

export function useFormRequests() {
  return useQuery({
    queryKey: ['form-requests'],
    queryFn: () => api<{ data: FormRequest[] }>('form-requests'),
    select: (d) => d.data,
  });
}

export type NewRequest = { kind: RequestKind; unit_key: string; form_key?: string; title: string; details: string };

export function useCreateRequest() {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: (body: NewRequest) => api<{ request: FormRequest }>('form-requests', { method: 'POST', body }),
    onSuccess: () => void qc.invalidateQueries({ queryKey: ['form-requests'] }),
  });
}

export function useWithdrawRequest() {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: (id: number) => api<{ request: FormRequest }>(`form-requests/${id}/withdraw`, { method: 'POST' }),
    onSuccess: () => void qc.invalidateQueries({ queryKey: ['form-requests'] }),
  });
}

export function useRemoveRequestFile() {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: (v: { id: number; file: number }) => api<{ ok: true }>(`form-requests/${v.id}/files/${v.file}`, { method: 'DELETE' }),
    onSuccess: () => void qc.invalidateQueries({ queryKey: ['form-requests'] }),
  });
}

// ---- reviews -----------------------------------------------------------------------------------------------

export type ReviewRow = {
  version_id: number;
  form: { key: string; name: string };
  version: number;
  state: 'in_review';
  checksum: string;
  submitted_at: string | null;
  submitted_by: UserRef | null;
  request: { id: number; kind: RequestKind; title: string } | null;
  approval: Approval | null;
};

export function useReviews(enabled = true) {
  return useQuery({
    queryKey: ['form-reviews'],
    enabled,
    queryFn: () => api<{ data: ReviewRow[] }>('form-reviews'),
    select: (d) => d.data,
  });
}

/** `GET /diff` entry: `moved` carries the old and new positions in `before` and `after`. */
export type DiffEntry = { path: string; kind: 'added' | 'removed' | 'changed' | 'moved'; before: unknown; after: unknown };

export type Review = {
  form: DesignFormSummary;
  version: VersionRow & { id?: number };
  definition: FormDefinition;
  previous_definition: FormDefinition | null;
  diff: DiffEntry[];
  impact: Impact;
  audiences: Audiences;
  staged_settings: { audiences?: unknown; home_stats?: unknown } | null;
  home_stats: HomeStat[];
  home_cards: HomeCard[];
  request: FormRequest | null;
  approvals: Approval[];
};

export function useReview(versionId: number | null) {
  return useQuery({
    queryKey: ['form-review', versionId],
    enabled: versionId !== null,
    queryFn: () => api<Review>(`form-reviews/${versionId}`),
  });
}

export function useReviewDecision(versionId: number) {
  const qc = useQueryClient();
  const done = () => {
    void qc.invalidateQueries({ queryKey: ['form-review', versionId] });
    void qc.invalidateQueries({ queryKey: ['form-reviews'] });
    void qc.invalidateQueries({ queryKey: ['form-requests'] });
  };
  return {
    approve: useMutation({
      mutationFn: (body: { checksum: string; applies_to_current_period: boolean; note?: string }) =>
        api<{ approval: Approval }>(`form-reviews/${versionId}/approve`, { method: 'POST', body }),
      onSuccess: done,
    }),
    requestChanges: useMutation({
      mutationFn: (body: { note: string }) => api<{ approval: Approval }>(`form-reviews/${versionId}/request-changes`, { method: 'POST', body }),
      onSuccess: done,
    }),
  };
}

export type { Unit };
