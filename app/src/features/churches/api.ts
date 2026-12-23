import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';

import { useTerms } from '../../i18n/useTerms';
import { api } from '../../lib/api';
import { useAuth } from '../../lib/auth';
import { useStructureTypes } from '../structure/api';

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

/** `activeOnly` leaves out retired churches: pickers for a new choice never offer them (D29). */
export function useChurches(districtId?: number, options: { activeOnly?: boolean } = {}) {
  const qs = new URLSearchParams();
  if (districtId) qs.set('district', String(districtId));
  if (options.activeOnly) qs.set('active', '1');
  const params = qs.size > 0 ? `?${qs}` : '';
  return useQuery({
    queryKey: ['churches', districtId ?? 'own', options.activeOnly ? 'active' : 'all'],
    queryFn: () => api<{ data: Church[] }>(`churches${params}`),
    select: (d) => d.data,
  });
}

/**
 * Church types a church may be given (D42): the IT admin reads the types list; pastors and officers, who cannot, read the
 * `church_type.<key>` terms that arrive with the translations (retired types are not marked there; the API refuses them).
 */
export function useChurchTypes(): { value: string; label: string }[] {
  const { can } = useAuth();
  const terms = useTerms();
  const admin = can('structure.manage');
  const list = useStructureTypes('church', false, admin);
  if (admin && list.data) return list.data.map((x) => ({ value: x.key, label: terms.typeName('church', x.key, x.name) }));
  return terms.typeKeys('church').map((key) => ({ value: key, label: terms.typeName('church', key) }));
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
