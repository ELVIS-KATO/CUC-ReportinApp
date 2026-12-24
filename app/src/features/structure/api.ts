import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';

import { api } from '../../lib/api';

/** Phase 2B (API_CONTRACT "Phase 2B: structure"): the IT admin's structure console. All routes need `structure.manage`. */

export type Kind = 'zone' | 'district' | 'church';
export type HistoryKind = Kind | 'type';

export type Zone = { id: number; code: string; name: string; type: 'zone' | 'station'; sort: number; retired_on: string | null; status: 'active' | 'retired' };
export type District = {
  id: number; zone_id: number; zone: string; name: string; type: string | null; type_name: string | null;
  retired_on: string | null; status: 'active' | 'retired';
  pending_move: { zone_id: number; zone: string; from_date: string } | null;
};
export type StructureChurch = {
  id: number; district_id: number; district: string; zone_id: number; zone: string; name: string; type: string; type_name: string | null;
  sort: number; location: string | null; contact_name: string | null; contact_phone: string | null; contact_email: string | null;
  retired_on: string | null; active: boolean;
  pending_move: { district_id: number; district: string; from_date: string } | null;
};
export type StructureType = { id: number; level: 'church' | 'district'; key: string; name: string; sort: number; retired_on: string | null; in_use: number };

export type TreeDistrict = District & { churches: StructureChurch[] };
export type TreeZone = Zone & { districts: TreeDistrict[] };
export type StructureTree = {
  on: string;
  zones: TreeZone[];
  unplaced: { districts: District[]; churches: StructureChurch[] };
  warnings: string[];
  counts: { zones: number; stations: number; districts: number; churches: number };
};

export type SentRef = {
  submission_id: number; form: { key: string; title: string }; period: { id: number; label: string };
  subject: { type: string; id: number; name: string }; status: string; how?: 'subject' | 'row';
};
export type RefList = { count: number; items: SentRef[] };

export type MovePreview = {
  item: { kind: Kind; id: number; name: string };
  from: { id: number; name: string } | null;
  to: { id: number; name: string } | null;
  from_date: string; min_date: string; suggested_date: string;
  allowed: boolean; refusal: string | null; applies: 'now' | 'on_date';
  moves: { drafts: RefList };
  stays: { sent: RefList; earlier_drafts: RefList };
  blocked_by: SentRef[];
  postings: { posting_id: number; user: string; position: string; code: string }[];
  children?: { churches: number };
};

export type RetirePreview = {
  item: { kind: Kind; id: number; name: string };
  retired_on: string; min_date: string; suggested_date: string; allowed: boolean; refusal: string | null;
  blocked_by: SentRef[];
  active_children: { count: number; items: { kind: Kind; id: number; name: string }[] };
  drafts: RefList;
};

export type HistoryEntry = {
  id: number; action: string; at: string; by: { id: number; name: string } | null;
  before: Record<string, unknown> | null; after: Record<string, unknown> | null;
  from_date: string | null; retired_on: string | null;
};
export type History = {
  item: { id: number; name: string };
  placements?: { parent: { id: number; name: string }; from_date: string; to_date: string | null }[];
  data: HistoryEntry[];
};

const PATH: Record<HistoryKind, string> = { zone: 'zones', district: 'districts', church: 'churches', type: 'types' };

export function useStructureTree(params: { includeRetired: boolean; search: string; on?: string }) {
  const qs = new URLSearchParams();
  if (params.on) qs.set('on', params.on);
  if (params.includeRetired) qs.set('include_retired', '1');
  if (params.search.trim()) qs.set('search', params.search.trim());
  return useQuery({
    queryKey: ['structure-tree', params.includeRetired, params.search.trim(), params.on ?? ''],
    queryFn: () => api<StructureTree>(`admin/structure/tree?${qs}`),
    placeholderData: (previous) => previous,
  });
}

export function useStructureTypes(level: 'church' | 'district' | undefined, includeRetired: boolean, enabled = true) {
  const qs = new URLSearchParams();
  if (level) qs.set('level', level);
  if (includeRetired) qs.set('include_retired', '1');
  return useQuery({
    queryKey: ['structure-types', level ?? 'all', includeRetired],
    enabled,
    queryFn: () => api<{ data: StructureType[] }>(`admin/structure/types?${qs}`),
    select: (d) => d.data,
  });
}

export function useStructureHistory(kind: HistoryKind, id: number | null) {
  return useQuery({
    queryKey: ['structure-history', kind, id],
    enabled: id !== null,
    queryFn: () => api<History>(`admin/structure/${PATH[kind]}/${id}/history`),
  });
}

/** Every structure change refreshes the tree, the lists that other screens read and the item's history. */
export function useInvalidateStructure() {
  const qc = useQueryClient();
  return () => {
    for (const key of ['structure-tree', 'structure-types', 'structure-history', 'churches', 'directory-org', 'church-types', 'admin-users', 'admin-zone-leaders']) {
      void qc.invalidateQueries({ queryKey: [key] });
    }
  };
}

export type SaveBody = Record<string, unknown> & { acknowledge_warnings?: boolean };

export function useStructureWrite() {
  const done = useInvalidateStructure();
  const opts = { onSuccess: done };
  return {
    create: useMutation({
      mutationFn: ({ kind, body }: { kind: Kind; body: SaveBody }) => api<Record<string, unknown>>(`admin/structure/${PATH[kind]}`, { method: 'POST', body }),
      ...opts,
    }),
    update: useMutation({
      mutationFn: ({ kind, id, body }: { kind: Kind; id: number; body: SaveBody }) => api<Record<string, unknown>>(`admin/structure/${PATH[kind]}/${id}`, { method: 'PUT', body }),
      ...opts,
    }),
    move: useMutation({
      mutationFn: ({ kind, id, body }: { kind: 'district' | 'church'; id: number; body: { zone_id?: number; district_id?: number; from_date: string } }) =>
        api<{ applied: boolean; preview: MovePreview }>(`admin/structure/${PATH[kind]}/${id}/move`, { method: 'POST', body }),
      ...opts,
    }),
    retire: useMutation({
      mutationFn: ({ kind, id, retired_on }: { kind: Kind; id: number; retired_on: string }) =>
        api(`admin/structure/${PATH[kind]}/${id}/retire`, { method: 'POST', body: { retired_on } }),
      ...opts,
    }),
    restore: useMutation({
      mutationFn: ({ kind, id, from_date }: { kind: HistoryKind; id: number; from_date?: string }) =>
        api(`admin/structure/${PATH[kind]}/${id}/restore`, { method: 'POST', body: from_date ? { from_date } : {} }),
      ...opts,
    }),
    retireType: useMutation({
      mutationFn: (id: number) => api(`admin/structure/types/${id}/retire`, { method: 'POST' }),
      ...opts,
    }),
    createType: useMutation({
      mutationFn: (body: { level: 'church' | 'district'; key: string; name: string; sort?: number }) => api('admin/structure/types', { method: 'POST', body }),
      ...opts,
    }),
    updateType: useMutation({
      mutationFn: ({ id, ...body }: { id: number; name?: string; sort?: number }) => api(`admin/structure/types/${id}`, { method: 'PUT', body }),
      ...opts,
    }),
  };
}

export function previewMove(kind: 'district' | 'church', id: number, body: { zone_id?: number; district_id?: number; from_date: string }) {
  return api<MovePreview>(`admin/structure/${PATH[kind]}/${id}/move/preview`, { method: 'POST', body });
}

export function previewRetire(kind: Kind, id: number, retired_on: string) {
  return api<RetirePreview>(`admin/structure/${PATH[kind]}/${id}/retire/preview`, { method: 'POST', body: { retired_on } });
}
