/** Server-state hooks for the paper view, the verify page and "Fill from other reports" (API_CONTRACT.md Phase 4). */
import { useMutation, useQuery } from '@tanstack/react-query';

import { api } from '../../../lib/api';
import type { PaperModel, Suggestion, VerifyResponse } from './types';

export function usePaper(id: number | null, options: { revision?: number | null; locale?: string } = {}) {
  const { revision, locale } = options;
  return useQuery({
    queryKey: ['paper', id, revision ?? null, locale ?? 'en'],
    enabled: id != null,
    // A returned or edited report changes what the paper shows: never serve a stale copy on mount.
    staleTime: 0,
    queryFn: () => {
      const q = new URLSearchParams();
      if (locale) q.set('locale', locale);
      if (revision) q.set('revision', String(revision));
      const qs = q.toString();
      return api<{ paper: PaperModel }>(`submissions/${id}/paper${qs ? `?${qs}` : ''}`);
    },
    select: (d) => d.paper,
  });
}

export function useVerify(token: string | undefined, locale?: string) {
  return useQuery({
    queryKey: ['verify', token, locale ?? 'en'],
    enabled: !!token,
    retry: false, // 404 not_available is a final answer
    queryFn: () => api<VerifyResponse>(`verify/${token}${locale ? `?locale=${locale}` : ''}`),
  });
}

/** Fetched on demand, when the filler taps the button (nothing is written by the server). */
export function useFetchSuggestions() {
  return useMutation({
    mutationFn: (id: number) => api<{ cells: Suggestion[] }>(`submissions/${id}/suggestions`),
  });
}
