/**
 * Server-state hooks and types for the form builder (API_CONTRACT.md "Phase 5"). The contract is
 * written before the backend steps land; these modules follow it as written.
 */
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';

import { api } from '../../lib/api';
import type { FormDefinition } from '../forms/types';
import { toV2 } from '../forms/upgrade';
import type { PaperModel } from '../forms/paper/types';

export type Unit = { key: string; name: string; kind?: 'department' | 'office' | string };
export type UserRef = { id: number; name: string };

export type VersionState = 'draft' | 'in_review' | 'published';
/** The builder's badge: retired, in review, draft (an unpublished version) or published. */
export type BuilderState = 'draft' | 'in_review' | 'published' | 'retired';

/** Contract: Issue. `error` blocks review and publish; `warning` never does (L154). */
export type Issue = {
  path: string | null;
  code?: string;
  message: string;
  severity?: 'error' | 'warning';
  meta?: { ref?: string; cycle?: string[]; locale?: string };
};

export type Approval = {
  id: number;
  version: number;
  checksum: string;
  decision: 'approved' | 'changes_requested';
  applies_to_current_period: boolean;
  note: string | null;
  decided_by: UserRef;
  unit: Unit;
  decided_at: string;
  current: boolean;
};

export type DesignFormSummary = {
  key: string;
  name: string;
  cycle: string;
  subject_level: string;
  department: string | null;
  department_key: string | null;
  status: 'draft' | 'published' | 'retired' | string;
  published_version: number | null;
  published_at: string | null;
  draft_version: number | null;
  can_publish: boolean;
  state?: BuilderState;
  draft_state?: 'draft' | 'in_review' | null;
  retired_from?: string | null;
  open_request_id?: number | null;
  approval?: { decision: Approval['decision']; at: string; by_unit: Unit; current: boolean } | null;
};

export type VersionRow = {
  version: number;
  state: VersionState;
  checksum: string | null;
  published_at: string | null;
  applies_from: string | null;
  cycle: string;
  subject_level: string;
  created_by: UserRef | null;
  submitted_at: string | null;
  submitted_by: UserRef | null;
  request_id: number | null;
};

export type AudienceRow = { unit_key: string | null; unit?: string | null; audience: 'unit' | 'zone_leaders' | string; section_key: string | null };
export type Audiences = {
  owner: { key: string; name: string } | null;
  recipients: AudienceRow[];
  viewers: AudienceRow[];
  staged?: { recipients: AudienceRow[]; viewers: AudienceRow[] } | null;
};

export type RequestFile = { id: number; name: string; mime: string; size: number; uploaded_by?: UserRef; uploaded_at?: string };
export type FormRequest = {
  id: number;
  kind: 'new' | 'change' | 'retire' | 'settings';
  status: 'open' | 'building' | 'in_review' | 'approved' | 'published' | 'declined' | 'withdrawn';
  unit: Unit;
  form: { key: string; name: string } | null;
  title: string;
  details: string;
  requested_by: UserRef;
  created_at: string;
  decided_by: UserRef | null;
  decided_at: string | null;
  decision_note: string | null;
  files: RequestFile[];
  version: { version: number; state: VersionState } | null;
};

export type DesignFormDetail = DesignFormSummary & {
  published: { version: number; published_at: string | null; definition: FormDefinition } | null;
  draft: {
    version: number;
    definition: FormDefinition;
    updated_at: string | null;
    state?: 'draft' | 'in_review';
    checksum?: string;
    submitted_at?: string | null;
    submitted_by?: UserRef | null;
    request_id?: number | null;
    staged_settings?: { audiences?: unknown; home_stats?: unknown } | null;
  } | null;
  applies_to: { id: number; label: string; starts_on: string } | null;
  versions?: VersionRow[];
  approvals?: Approval[];
  retired?: { from: string; at: string; by: UserRef; request_id: number | null } | null;
  audiences?: Audiences;
  requests?: FormRequest[];
};

export type SaveResult = { version: number; state: 'draft'; checksum: string; saved_at: string; issues: Issue[] };

export function useDesignForms() {
  return useQuery({
    queryKey: ['design-forms'],
    queryFn: () => api<{ data: DesignFormSummary[] }>('design/forms'),
    select: (d) => d.data,
  });
}

export function useDesignForm(key: string | null) {
  return useQuery({
    queryKey: ['design-form', key],
    enabled: key !== null,
    queryFn: () => api<DesignFormDetail>(`design/forms/${key}`),
    // The API sends v2; this is a no-op safety net (L106).
    select: (d) => ({
      ...d,
      published: d.published ? { ...d.published, definition: toV2(d.published.definition) } : null,
      draft: d.draft ? { ...d.draft, definition: toV2(d.draft.definition) } : null,
    }),
  });
}

export function useTemplates() {
  return useQuery({
    queryKey: ['design-templates'],
    queryFn: () => api<{ data: { key: string; name: string; description: string | null }[] }>('design/templates'),
    select: (d) => d.data,
  });
}

export function useDesignActions(key: string) {
  const qc = useQueryClient();
  const done = () => {
    void qc.invalidateQueries({ queryKey: ['design-form', key] });
    void qc.invalidateQueries({ queryKey: ['design-forms'] });
  };
  return {
    saveDraft: useMutation({
      mutationFn: (definition: FormDefinition) =>
        api<SaveResult>(`design/forms/${key}/draft`, { method: 'PUT', body: { definition } }),
      onSuccess: done,
    }),
    submitReview: useMutation({
      mutationFn: (body: { note?: string; request_id?: number } = {}) =>
        api<{ version: number; state: 'in_review'; checksum: string; submitted_at: string }>(`design/forms/${key}/submit-review`, { method: 'POST', body }),
      onSuccess: done,
    }),
    withdrawReview: useMutation({
      mutationFn: () => api<{ version: number; state: 'draft' }>(`design/forms/${key}/withdraw-review`, { method: 'POST' }),
      onSuccess: done,
    }),
    publish: useMutation({
      mutationFn: () =>
        api<{ version: number; applies_from: string | null; applies_to: DesignFormDetail['applies_to']; applies_to_current_period: boolean; moved_drafts: number }>(`design/forms/${key}/publish`, { method: 'POST' }),
      onSuccess: done,
    }),
    discardDraft: useMutation({
      mutationFn: () => api(`design/forms/${key}/draft`, { method: 'DELETE' }),
      onSuccess: done,
    }),
  };
}

export function useCreateForm() {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: (body: Record<string, unknown>) => api<DesignFormDetail>('design/forms', { method: 'POST', body }),
    onSuccess: () => void qc.invalidateQueries({ queryKey: ['design-forms'] }),
  });
}

export function useTestFormula() {
  return useMutation({
    mutationFn: (body: { expr: string; answers?: Record<string, unknown> }) =>
      api<{ value: unknown; error: string | null }>('design/formula/test', { method: 'POST', body }),
  });
}

/** The paper model of a definition filled with sample answers (L151): nothing is stored. */
export type SamplePaper = PaperModel & { sample?: boolean };

export function usePaperPreview(key: string) {
  return useMutation({
    mutationFn: (body: { definition?: FormDefinition; answers?: Record<string, unknown>; locale?: string }) =>
      api<{ paper: SamplePaper }>(`design/forms/${key}/paper-preview`, { method: 'POST', body }),
  });
}

// ---- ticks (D27, L147) -----------------------------------------------------------------------------

export function useAudiences(key: string | null) {
  return useQuery({
    queryKey: ['form-audiences', key],
    enabled: key !== null,
    queryFn: () => api<Audiences>(`admin/forms/${key}/audiences`),
  });
}

/** Ticks change with an owner request (`request_id`) or staged on the unpublished version for the owner's approval (`stage`). */
export type AudienceChange = { recipients: AudienceRow[]; viewers: AudienceRow[] } & ({ request_id: number; stage?: never } | { stage: true; request_id?: never });

export function useSaveAudiences(key: string) {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: (body: AudienceChange) => api<Audiences>(`admin/forms/${key}/audiences`, { method: 'PUT', body }),
    onSuccess: () => {
      void qc.invalidateQueries({ queryKey: ['form-audiences', key] });
      void qc.invalidateQueries({ queryKey: ['design-form', key] });
    },
  });
}

/** The requests about one form that may carry a ticks change: kind settings or change, still open (L147). */
export function tickRequests(requests: readonly FormRequest[] | undefined): FormRequest[] {
  return (requests ?? []).filter((r) => (r.kind === 'settings' || r.kind === 'change') && ['open', 'building', 'approved'].includes(r.status));
}
