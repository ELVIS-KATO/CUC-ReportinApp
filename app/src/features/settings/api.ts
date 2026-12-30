import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';

import { API_BASE, ApiError, api, refusedError, tokenRefused, transfer, assertSameSession } from '../../lib/api';
import { appHeaders } from '../../lib/appHeaders';
import { getToken } from '../../lib/storage';
import { getOwner } from '../../offline/owner';
import { MAX_ENTRIES, type Batch, type Namespace, type SettingGroup, type TranslationRow } from './model';

export type AdminSettings = {
  settings: {
    name: string; logo_url: string | null; default_language: string; default_currency: string;
    due_offset_days: number; reminder_days_before: number[]; reminder_days_after: number[];
  };
  groups: SettingGroup[];
};

export const SETTINGS_KEY = ['admin-settings'] as const;

/** `GET /admin/settings`: the registry `groups` and the phase 1 `settings` object. */
export function useSettingsRegistry() {
  return useQuery({ queryKey: SETTINGS_KEY, queryFn: () => api<AdminSettings>('admin/settings') });
}

/** Every settings write adds to the history (features/settings/history.tsx). */
const HISTORY_KEY = ['admin-settings-history'];

/** After organisation or language changes the app name, logo and language list follow without a reload. */
function useRefreshConfig() {
  const qc = useQueryClient();
  return () => {
    void qc.invalidateQueries({ queryKey: ['config'] });
  };
}

export function useSaveSettings() {
  const qc = useQueryClient();
  const refreshConfig = useRefreshConfig();
  return useMutation({
    mutationFn: (body: { values?: Record<string, unknown> } & Record<string, unknown>) =>
      api<AdminSettings>('admin/settings', { method: 'PUT', body }),
    onSuccess: (data) => {
      qc.setQueryData(SETTINGS_KEY, data);
      void qc.invalidateQueries({ queryKey: HISTORY_KEY });
      refreshConfig();
    },
  });
}

/** `POST /admin/settings/logo`: multipart, PNG/JPEG/WebP up to 1 MB. */
export function useUploadLogo() {
  const qc = useQueryClient();
  const refreshConfig = useRefreshConfig();
  return useMutation({
    // The browser's file dialog only: the logo is chosen on the web (see LogoBlock).
    mutationFn: async (file: File) => {
      const sender = getOwner();
      const token = await getToken();
      const body = new FormData();
      body.append('logo', file);
      const { res, json } = await transfer(async (signal) => {
        const res = await fetch(`${API_BASE}/admin/settings/logo`, {
          method: 'POST',
          headers: { Accept: 'application/json', ...appHeaders(), ...(token ? { Authorization: `Bearer ${token}` } : {}) },
          body,
          signal,
        });
        return { res, json: (await res.json().catch(() => ({}))) as { logo_url?: string | null; error?: { code?: string; message?: string; details?: { field?: string; message: string }[] } } };
      });
      if (res.status === 401 && token) await tokenRefused(token, json.error?.code, sender);
      if (!res.ok) {
        const detail = json.error?.details?.map((d) => d.message).join(' ');
        throw refusedError(res.status, { ...json.error, ...(detail ? { message: detail } : {}) }, res.headers, 'upload_failed', `Upload failed (${res.status})`);
      }
      await assertSameSession(token, sender);
      return json.logo_url ?? null;
    },
    onSuccess: () => {
      void qc.invalidateQueries({ queryKey: SETTINGS_KEY });
      void qc.invalidateQueries({ queryKey: HISTORY_KEY });
      refreshConfig();
    },
  });
}

export function useRemoveLogo() {
  const qc = useQueryClient();
  const refreshConfig = useRefreshConfig();
  return useMutation({
    mutationFn: () => api<{ logo_url: null }>('admin/settings/logo', { method: 'DELETE' }),
    onSuccess: () => {
      void qc.invalidateQueries({ queryKey: SETTINGS_KEY });
      void qc.invalidateQueries({ queryKey: HISTORY_KEY });
      refreshConfig();
    },
  });
}

export type TranslationsResponse = { data: TranslationRow[]; meta: { namespace: Namespace; form_key: string | null; locales: string[] } };

/** `GET /admin/translations`. The list is filtered on the screen, so the whole namespace is fetched once. */
export function useTranslations(namespace: Namespace, formKey?: string) {
  const qs = new URLSearchParams({ namespace });
  if (formKey) qs.set('form_key', formKey);
  return useQuery({
    queryKey: ['admin-translations', namespace, formKey ?? null],
    enabled: namespace !== 'form' || !!formKey,
    queryFn: () => api<TranslationsResponse>(`admin/translations?${qs}`),
  });
}

export function useSaveTranslations() {
  const qc = useQueryClient();
  const refreshConfig = useRefreshConfig();
  return useMutation({
    mutationFn: async (batches: Batch[]) => {
      // One request per locale (and per 500 entries); each is all-or-nothing.
      const results: { saved: number; removed: number }[] = [];
      for (const batch of batches) {
        if (batch.entries.length > MAX_ENTRIES) throw new Error('batch too large');
        try {
          results.push(await api<{ saved: number; removed: number }>('admin/translations', { method: 'PUT', body: batch }));
        } catch (e) {
          if (e instanceof ApiError) (e as ApiError & { batch?: Batch }).batch = batch;
          throw e;
        }
      }
      return results;
    },
    onSettled: () => {
      void qc.invalidateQueries({ queryKey: ['admin-translations'] });
      // The app and term overrides are merged when `translations_version` changes: refetch the config now.
      refreshConfig();
    },
  });
}

/** Forms with a published version, for the figure and export pickers and the translations form picker. */
export type FormChoice = { key: string; name: string; subject_level: string; published_version: number | null };

export function useFormChoices() {
  return useQuery({
    queryKey: ['design-forms-choices'],
    queryFn: () => api<{ data: (FormChoice & Record<string, unknown>)[] }>('design/forms'),
    select: (d) => d.data.map((f) => ({ key: f.key, name: f.name, subject_level: f.subject_level, published_version: f.published_version })),
  });
}

/** The published definition of a form (to list its metric fields). */
export function useFormDefinition(key: string | null) {
  return useQuery({
    queryKey: ['design-form', key],
    enabled: !!key,
    queryFn: () => api<{ published: { definition: unknown } | null }>(`design/forms/${key}`),
    select: (d) => d.published?.definition ?? null,
  });
}
