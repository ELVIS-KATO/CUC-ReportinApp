import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';

import { useTerms } from '../../i18n/useTerms';
import { api } from '../../lib/api';
import { useConfig } from '../../lib/ConfigProvider';
import { typeChoices, todayIn } from '../structure/model';

export type Church = {
  id: number;
  district_id: number;
  district: string | null;
  zone: string | null;
  name: string;
  /** A church type key from the types list (D42); the name is `type_name`. */
  type: string;
  type_name?: string | null;
  active: boolean;
  retired_on?: string | null;
  sort: number;
};

export type TypeMeta = { key: string; name: string; retired_on: string | null };
export type TypeLists = { church: TypeMeta[]; district: TypeMeta[] };
type ChurchList = { data: Church[]; meta?: { types?: Partial<TypeLists> } };

/** `activeOnly` leaves out retired churches: pickers for a new choice never offer them (D29). */
export function useChurches(districtId?: number, options: { activeOnly?: boolean } = {}) {
  return useQuery(churchListQuery(districtId, options, (d) => d.data));
}

function churchListQuery<T>(districtId: number | undefined, options: { activeOnly?: boolean }, select: (d: ChurchList) => T) {
  const qs = new URLSearchParams();
  if (districtId) qs.set('district', String(districtId));
  if (options.activeOnly) qs.set('active', '1');
  const params = qs.size > 0 ? `?${qs}` : '';
  return {
    queryKey: ['churches', districtId ?? 'own', options.activeOnly ? 'active' : 'all'],
    queryFn: () => api<ChurchList>(`churches${params}`),
    select,
  };
}

/**
 * The church and district types of the conference, by sort, from `GET /churches` (`meta.types`). Pastors and officers cannot
 * read the admin types list, so every picker for a type takes this one. It shares the register's query, so no extra request.
 */
export function useTypeLists(districtId?: number): TypeLists {
  const q = useQuery(churchListQuery(districtId, {}, (d) => ({ church: d.meta?.types?.church ?? [], district: d.meta?.types?.district ?? [] })));
  return q.data ?? { church: [], district: [] };
}

/**
 * Options for a church (or district) type field: types retired today or earlier are not offered for a new choice, but the
 * record's own type stays so its name shows and an edit keeps it (L60). Names are the active language's `church_type.<key>` term.
 */
export function useTypeChoices(level: 'church' | 'district', current: string | null | undefined, districtId?: number): { value: string; label: string }[] {
  const lists = useTypeLists(districtId);
  const terms = useTerms();
  const { config } = useConfig();
  const today = todayIn(config.signed_in?.calendar.timezone ?? 'UTC');
  return typeChoices(lists[level], current, today, (key, name) => terms.typeName(level, key, name));
}

export function useSaveChurch() {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: ({ id, ...body }: { id?: number; district_id?: number; name: string; type: string; active?: boolean; sort?: number }) =>
      id
        ? api<{ church: Church }>(`churches/${id}`, { method: 'PUT', body })
        : api<{ church: Church }>('churches', { method: 'POST', body }),
    onSuccess: () => {
      void qc.invalidateQueries({ queryKey: ['churches'] });
      void qc.invalidateQueries({ queryKey: ['structure-tree'] });
    },
  });
}
