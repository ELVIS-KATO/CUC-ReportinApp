/** Server-state hooks for the form builder (design endpoints). */
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';

import { api } from '../../lib/api';
import type { FormDefinition } from '../forms/types';
import { toV2 } from '../forms/upgrade';

export type DesignFormSummary = {
  key: string;
  name: string;
  cycle: string;
  subject_level: string;
  department: string | null;
  department_key: string | null;
  status: string;
  published_version: number | null;
  published_at: string | null;
  draft_version: number | null;
  can_publish: boolean;
};

export type DesignFormDetail = DesignFormSummary & {
  published: { version: number; published_at: string | null; definition: FormDefinition } | null;
  draft: { version: number; definition: FormDefinition; updated_at: string | null } | null;
  applies_to: { id: number; label: string; starts_on: string } | null;
};

export type Issue = { path: string | null; message: string };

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
        api<{ version: number }>(`design/forms/${key}/draft`, { method: 'PUT', body: { definition } }),
      onSuccess: done,
    }),
    publish: useMutation({
      mutationFn: () => api<{ version: number; applies_to: DesignFormDetail['applies_to'] }>(`design/forms/${key}/publish`, { method: 'POST' }),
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
