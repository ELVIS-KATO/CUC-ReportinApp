import { keepPreviousData, useQuery } from '@tanstack/react-query';

import { api } from '../../lib/api';
import type { Submission } from '../forms/types';
import type { Cycle } from './periods';

export type ReportFilters = {
  form?: string;
  sort?: 'recent';
  period?: number;
  year?: number;
  zone?: number;
  district?: number;
  status?: string;
  late?: boolean;
};

export function filterParams(filters: ReportFilters): URLSearchParams {
  const params = new URLSearchParams();
  for (const [k, v] of Object.entries(filters)) {
    if (v === undefined || v === null || v === '') continue;
    // Laravel's boolean rule takes 1/0, not "true"/"false".
    params.set(k, typeof v === 'boolean' ? (v ? '1' : '0') : String(v));
  }

  return params;
}

export function useSubmissions(filters: ReportFilters, page = 1, enabled = true) {
  const params = filterParams(filters);
  params.set('page', String(page));
  return useQuery({
    queryKey: ['submissions', filters, page],
    enabled,
    placeholderData: keepPreviousData,
    queryFn: () =>
      api<{ data: Submission[]; meta: { current_page: number; last_page: number; total: number } }>(
        `submissions?${params.toString()}`,
      ),
  });
}

/** District roster state in roster mode (district-level form + period chosen). */
export type RosterStatus = 'on_time' | 'late' | 'missing' | 'returned' | 'draft';

export type PastorContact = { name: string; phone: string | null; email: string | null };

export type ReportGroup = {
  key: string;
  label: string | null;
  sort: number;
  count: number;
  children: ReportGroup[];
  submissions: Submission[];
  /** Zone nodes: zone code (e.g. KMZ). */
  code?: string | null;
  /** Zone nodes in roster mode: active districts expected to report. */
  expected?: number;
  submitted?: number;
  on_time?: number;
  late?: number;
  /** Zone nodes: missing count; district nodes: true when nothing was filed. */
  missing?: number | boolean;
  /** District nodes: churches on the register (the cards' "N churches" line). */
  church_count?: number;
  /** District nodes in roster mode. */
  status?: RosterStatus;
  due_on?: string;
  pastors?: PastorContact[];
  reference?: string | null;
  submitted_at?: string | null;
  submission_id?: number | null;
};

export type RosterSummary = {
  form: string;
  period_id: number;
  due_on: string;
  expected: number;
  submitted: number;
  on_time: number;
  late: number;
  missing: number;
};

export type GroupBy = 'zone' | 'department';

/**
 * Report tree: zone → district (default) or department → zone → district
 * (`group=department`, officers only). With a district-level form and a
 * period the API switches to roster mode: every expected district appears,
 * missing ones included, and zones carry submission counts.
 */
export function useGroupedSubmissions(filters: ReportFilters, enabled = true, group: GroupBy = 'zone') {
  const params = filterParams(filters);
  params.set('grouped', '1');
  params.set('group', group);
  return useQuery({
    queryKey: ['submissions-grouped', filters, group],
    enabled,
    placeholderData: keepPreviousData,
    queryFn: () =>
      api<{ groups: ReportGroup[]; total: number; roster: RosterSummary | null }>(`submissions?${params.toString()}`),
  });
}

export type PublishedForm = {
  key: string;
  name: string;
  cycle: Cycle | string;
  subject_level: 'district' | 'zone' | string;
  department: string | null;
  /** The caller belongs to the owning department. */
  owned?: boolean;
};

/** Published forms (GET /forms). */
export function usePublishedForms() {
  return useQuery({
    queryKey: ['forms'],
    queryFn: () => api<{ data: PublishedForm[] }>('forms'),
    select: (d) => d.data,
    staleTime: 300_000,
  });
}


export type FormPeriod = {
  id: number;
  label: string;
  year: number;
  number: number;
  starts_on: string;
  ends_on: string;
  due_on: string;
};

/** Periods of a form's cycle that have already begun, newest first. */
export function useFormPeriods(formKey: string | undefined) {
  return useQuery({
    queryKey: ['form-periods', formKey],
    enabled: !!formKey,
    queryFn: () => api<{ periods: FormPeriod[] }>(`forms/${formKey}?started=1`),
    select: (d) => d.periods,
    staleTime: 300_000,
  });
}

export type ChurchFigureRow = {
  church_id: number;
  name: string;
  type: string;
  members: number;
  baptisms: number;
  tithe_received: number;
  tithe_remitted: number;
  seventh_sabbath: number;
};

export type ChurchFigures = {
  data: ChurchFigureRow[];
  totals: Omit<ChurchFigureRow, 'church_id' | 'name' | 'type'>;
};

/** Per-church figures of one district and period — fetched only when a district is expanded. */
export function useChurchFigures(districtId: number | null, periodId: number | undefined, enabled = true) {
  return useQuery({
    queryKey: ['church-figures', districtId, periodId],
    enabled: enabled && districtId != null && periodId != null,
    queryFn: () => api<ChurchFigures>(`reports/church-figures?district_id=${districtId}&period_id=${periodId}`),
    staleTime: 60_000,
  });
}
