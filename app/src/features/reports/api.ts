import type { Routed } from './routed';
import type { WaiverBody } from './waive';
import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query';

import { api } from '../../lib/api';
import type { PaperModel } from '../forms/paper/types';
import type { Submission } from '../forms/types';
import type { CompiledDistrict, Roster } from './departmentModel';
import type { Cycle } from './periods';

export type ReportFilters = {
  form?: string;
  sort?: 'recent';
  period?: number;
  year?: number;
  /** L176: the month the report's period ends in, YYYY-MM. */
  month?: string;
  /** L176: a department key. */
  department?: string;
  /** L199: only the forms the caller's own units own, receive or see. */
  unit?: 'mine';
  /** L199: the calendar quarter the period ends in, YYYY-Qn (never with `month`). */
  quarter?: string;
  zone?: number;
  /** L346: one church's reports. */
  church?: number;
  /** One district id, or a comma list (the pastor's own districts, L185). */
  district?: number | string;
  /** One status or a comma list, e.g. submitted,returned (L183). */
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
      api<{ data: Submission[]; meta: { current_page: number; last_page: number; total: number; months?: Record<string, number> } }>(
        `submissions?${params.toString()}`,
      ),
  });
}

/** District roster state in roster mode (district-level form + period chosen). */
/** `missing` only once past due; `not_due` for an unsent report whose due date has not come (L194.6). */
export type RosterStatus = 'on_time' | 'late' | 'missing' | 'not_due' | 'returned' | 'draft';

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
  /** Zone nodes: zone or station (D38). */
  type?: 'zone' | 'station' | string;
  /** District nodes: whether the caller may see any church figure's form (G7). */
  can?: { church_figures?: boolean };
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

/**
 * Report tree: zone → district. With a district-level form and a
 * period the API switches to roster mode: every expected district appears,
 * missing ones included, and zones carry submission counts.
 */
export function useGroupedSubmissions(filters: ReportFilters, enabled = true) {
  const params = filterParams(filters);
  params.set('grouped', '1');
  return useQuery({
    queryKey: ['submissions-grouped', filters],
    enabled,
    placeholderData: keepPreviousData,
    queryFn: () =>
      api<{ groups: ReportGroup[]; total: number; roster: RosterSummary | null; meta?: { truncated: boolean; limit: number } }>(`submissions?${params.toString()}`),
  });
}

export type PublishedForm = {
  /** The listing name (L215.1), when the API sends it. */
  display_name?: string;
  key: string;
  name: string;
  cycle: Cycle | string;
  subject_level: 'district' | 'zone' | string;
  department: string | null;
  /** The owning department's key, when the API sends it (the display name is not a key). */
  department_key?: string | null;
  /** The caller belongs to the owning department. */
  owned?: boolean;
  /** `published` or `retired` (B6). */
  status?: string;
  retired_from?: string | null;
};

/**
 * Published forms (GET /forms): the forms open today. `includeRetired` lists every readable form, retired
 * ones too (B6), which a request to unretire a form needs.
 */
export function usePublishedForms(opts: { includeRetired?: boolean } = {}) {
  const retired = opts.includeRetired === true;
  return useQuery({
    queryKey: retired ? ['forms', 'with-retired'] : ['forms'],
    queryFn: () => api<{ data: PublishedForm[] }>(retired ? 'forms?include_retired=1' : 'forms'),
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
  /** A column whose form the caller may not see is null and named in `hidden` (G10). */
  members: number | null;
  baptisms: number | null;
  tithe_received: number | null;
  tithe_remitted: number | null;
  seventh_sabbath: number | null;
};

export type ChurchFigures = {
  data: ChurchFigureRow[];
  totals: Omit<ChurchFigureRow, 'church_id' | 'name' | 'type'>;
  hidden?: string[];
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

/** The department's reports across its forms (L199). `path` comes from `rosterPath`. */
export function useRoster(path: string, enabled = true) {
  return useQuery({
    queryKey: ['roster', path],
    enabled,
    placeholderData: keepPreviousData,
    queryFn: () => api<Roster>(path),
  });
}

export type Compiled = {
  paper: PaperModel;
  sent: number;
  expected: number;
  subject_level: 'district' | 'zone';
  scope: { type: 'conference' | 'zone' | 'station'; id: number | null; name: string };
  districts: CompiledDistrict[];
};

/** The zone summary or Union report of one period (L197). `422 not_compilable` is final: no retry. */
export function useCompiled(path: string | null) {
  return useQuery({
    queryKey: ['compiled', path],
    enabled: path !== null,
    retry: false,
    staleTime: 0,
    queryFn: () => api<Compiled>(path!),
  });
}

/** L224: the routed cards of the caller's offices. */
export function useRouted(enabled = true) {
  return useQuery({ queryKey: ['routed'], enabled, queryFn: () => api<Routed>('reports/routed') });
}

/** L225.5 (D64): waive a report not sent, or undo the waiver. The roster, the cards and the Home count it again. */
export function useWaive() {
  const qc = useQueryClient();
  const onSettled = () => Promise.all(['roster', 'routed', 'dashboard'].map((key) => qc.invalidateQueries({ queryKey: [key] })));
  return {
    waive: useMutation({ mutationFn: (body: WaiverBody) => api('waivers', { method: 'POST', body }), onSettled }),
    undo: useMutation({ mutationFn: (id: number) => api(`waivers/${id}`, { method: 'DELETE' }), onSettled }),
  };
}
