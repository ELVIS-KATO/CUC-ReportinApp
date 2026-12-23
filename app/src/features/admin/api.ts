import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';

import { api } from '../../lib/api';

/** Admin-suite endpoints (R5) — every hook mirrors one API group, gated by its permission. */

export type AdminUser = {
  id: number; name: string; email: string; phone: string | null; status: string;
  roles: string[]; district: string | null; zone: string | null; last_login_at: string | null;
  must_change_password?: boolean;
  /** ISO time the temporary password (D76) stops working; null when none is pending. */
  password_temporary_until?: string | null;
  postings?: { id: number; district: string | null; zone: string | null; church: string | null; church_id: number | null; position: string; status: string; starts_on: string | null; ends_on: string | null }[];
  departments?: { key: string; name: string }[];
};

/** Answer of create / reset-password (D76): shown once to the IT admin. */
export type TemporaryPassword = { temporary_password: string; temporary_password_expires_at: string };

export function useAdminUsers(params: { search?: string; status?: string; role?: string; district?: number; page?: number }) {
  const qs = new URLSearchParams();
  if (params.search) qs.set('search', params.search);
  if (params.status) qs.set('status', params.status);
  if (params.role) qs.set('role', params.role);
  if (params.district) qs.set('district', String(params.district));
  qs.set('page', String(params.page ?? 1));
  return useQuery({
    queryKey: ['admin-users', params],
    queryFn: () => api<{ data: AdminUser[]; meta: { last_page: number; total: number } }>(`admin/users?${qs}`),
  });
}

/** Every page of the users list for a filter (small sets such as one role); approved accounts only when asked. */
export function useAllAdminUsers(params: { role?: string; status?: string }) {
  return useQuery({
    queryKey: ['admin-users-all', params],
    queryFn: async () => {
      const qs = (page: number) => {
        const q = new URLSearchParams();
        if (params.role) q.set('role', params.role);
        if (params.status) q.set('status', params.status);
        q.set('page', String(page));
        return q;
      };
      const first = await api<{ data: AdminUser[]; meta: { last_page: number } }>(`admin/users?${qs(1)}`);
      const rest = await Promise.all(
        Array.from({ length: Math.max(0, first.meta.last_page - 1) }, (_, i) =>
          api<{ data: AdminUser[] }>(`admin/users?${qs(i + 2)}`)),
      );
      return [first.data, ...rest.map((r) => r.data)].flat();
    },
  });
}

export function useAdminUser(id: number | null) {
  return useQuery({
    queryKey: ['admin-user', id],
    enabled: id !== null,
    queryFn: () => api<{ user: AdminUser }>(`admin/users/${id}`),
    select: (d) => d.user,
  });
}

export function useUserAction() {
  const qc = useQueryClient();
  const done = () => {
    void qc.invalidateQueries({ queryKey: ['admin-users'] });
    void qc.invalidateQueries({ queryKey: ['admin-user'] });
  };
  return {
    create: useMutation({
      mutationFn: (body: Record<string, unknown>) => api<TemporaryPassword & { user: AdminUser }>('admin/users', { method: 'POST', body }),
      onSuccess: done,
    }),
    update: useMutation({
      mutationFn: ({ id, ...body }: { id: number } & Record<string, unknown>) => api(`admin/users/${id}`, { method: 'PUT', body }),
      onSuccess: done,
    }),
    posting: useMutation({
      mutationFn: ({ id, ...body }: { id: number; district_id: number; position: string; starts_on?: string; church_id?: number | null }) =>
        api(`admin/users/${id}/posting`, { method: 'POST', body }),
      onSuccess: done,
    }),
    act: useMutation({
      mutationFn: ({ id, action }: { id: number; action: 'deactivate' | 'reactivate' }) =>
        api(`admin/users/${id}/${action}`, { method: 'POST' }),
      onSuccess: done,
    }),
    resetPassword: useMutation({
      mutationFn: ({ id, password }: { id: number; password?: string }) =>
        api<TemporaryPassword>(`admin/users/${id}/reset-password`, { method: 'POST', body: password ? { password } : {} }),
      onSuccess: done,
    }),
  };
}

export type OrgDistrict = { id: number; name: string; type?: string | null; retired_on?: string | null; status?: string };
export type OrgZone = { id: number; code: string; name: string; type?: string; retired_on?: string | null; status?: string; districts: OrgDistrict[] };

/**
 * Zones and districts for pickers. `GET /directory/org` lists retired ones too (past reports keep them), so they are left out
 * unless the screen filters past periods (`includeRetired`): a retired item is never offered for a new choice (D29).
 */
export function withoutRetired(zones: OrgZone[]): OrgZone[] {
  return zones.filter((z) => !z.retired_on).map((z) => ({ ...z, districts: z.districts.filter((d) => !d.retired_on) }));
}

export function useOrgDirectory(options: { includeRetired?: boolean } = {}) {
  const includeRetired = options.includeRetired ?? false;
  return useQuery({
    queryKey: ['directory-org'],
    queryFn: () => api<{ zones: OrgZone[] }>('directory/org'),
    select: (d) => (includeRetired ? d.zones : withoutRetired(d.zones)),
    staleTime: 300_000,
  });
}

export type Department = { id: number; key: string; name: string; members: number };

export function useDepartments() {
  return useQuery({
    queryKey: ['admin-departments'],
    queryFn: () => api<{ data: Department[] }>('admin/departments'),
    select: (d) => d.data,
  });
}

export function useDepartmentMembers(id: number | null) {
  return useQuery({
    queryKey: ['admin-dept-members', id],
    enabled: id !== null,
    queryFn: () => api<{ data: { id: number; user_id: number; name: string; email: string }[] }>(`admin/departments/${id}/members`),
    select: (d) => d.data,
  });
}

export function useAdminMutation<TBody, TRes = unknown>(
  fn: (body: TBody) => Promise<TRes>,
  keys: string[],
) {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: fn,
    onSuccess: () => keys.forEach((k) => void qc.invalidateQueries({ queryKey: [k] })),
  });
}

export function useDelegations() {
  return useQuery({
    queryKey: ['admin-delegations'],
    queryFn: () => api<{ data: { id: number; user: { name: string }; form: { key: string } | null; scope_type: string; scope_id: number | null; expires_on: string | null; live: boolean; revoked: boolean }[] }>('admin/delegations'),
    select: (d) => d.data,
  });
}

export function useZoneLeaders() {
  return useQuery({
    queryKey: ['admin-zone-leaders'],
    queryFn: () => api<{ data: { id: number; zone: { id: number; name: string; type?: string }; user: { id: number; name: string }; starts_on: string | null; ends_on: string | null }[] }>('admin/zone-leaders'),
    select: (d) => d.data,
  });
}

export function useAssistants() {
  return useQuery({
    queryKey: ['admin-assistants'],
    queryFn: () => api<{ data: { id: number; assistant: { id: number; name: string }; officer: { name: string }; permissions: string[] }[] }>('admin/assistants'),
    select: (d) => d.data,
  });
}

export function useCurrencies() {
  return useQuery({
    queryKey: ['admin-currencies'],
    queryFn: () => api<{ data: { id: number; code: string; name: string; symbol: string; is_default: boolean; active: boolean }[] }>('admin/currencies'),
    select: (d) => d.data,
  });
}

export function useTargets(form?: string) {
  return useQuery({
    queryKey: ['admin-targets', form ?? 'all'],
    queryFn: () => api<{ data: { id: number; field_key: string; scope_type: string; scope_id: number | null; year: number; quarter: number | null; value: string }[] }>(`admin/targets${form ? `?form=${form}` : ''}`),
    select: (d) => d.data,
  });
}

export function useAuditLogs(params: { action?: string; user_id?: number; page?: number }) {
  const qs = new URLSearchParams();
  if (params.action) qs.set('action', params.action);
  if (params.user_id) qs.set('user_id', String(params.user_id));
  qs.set('page', String(params.page ?? 1));
  return useQuery({
    queryKey: ['admin-audit', params],
    queryFn: () => api<{ data: { id: number; action: string; subject_type: string | null; subject_id: string | null; created_at: string; user?: { name: string } | null }[]; meta: { last_page: number } }>(`admin/audit-logs?${qs}`),
  });
}

export function useAdminAnnouncements() {
  return useQuery({
    queryKey: ['admin-announcements'],
    queryFn: () => api<{ data: { id: number; title: string; body: string; published_at: string | null; reads_count: number }[] }>('admin/announcements'),
    select: (d) => d.data,
  });
}

export function useAnnouncements() {
  return useQuery({
    queryKey: ['announcements'],
    queryFn: () => api<{ data: { id: number; title: string; body: string; author: string | null; published_at: string; read: boolean }[] }>('announcements'),
    select: (d) => d.data,
  });
}

export type CsvPreviewRow = {
  line: number; ok: boolean; errors: string[]; district: string | null;
  church_name: string; type: string; active: boolean; action: 'create' | 'update';
};
