/** Server calls of phase 11 (API_CONTRACT "Phase 11"). Givers are never written to the device: memory only. */
import { useMutation, useQuery, useQueryClient, type QueryKey } from '@tanstack/react-query';

import { api, ApiError } from '../../../lib/api';
import type { Submission } from '../../forms/types';
import { AWAITING_COUNT_PATH, awaitingPath, churchMarksPath, type MarkStatus } from './markState';
import type { Giver, LocalFund, MergeProposal, Person, TreasuryExceptionType } from './model';

const query = (params: Record<string, string | number | boolean | null | undefined>): string => {
  const q = new URLSearchParams();
  for (const [k, v] of Object.entries(params)) if (v !== undefined && v !== null && v !== '') q.set(k, v === true ? '1' : v === false ? '0' : String(v));
  const s = q.toString();
  return s ? `?${s}` : '';
};

/** A write that refreshes the named lists. */
function useWrite<TVars, TOut = unknown>(run: (vars: TVars) => Promise<TOut>, keys: QueryKey[], readAgain?: (error: unknown) => boolean) {
  const qc = useQueryClient();
  const reload = () => Promise.all(keys.map((queryKey) => qc.invalidateQueries({ queryKey })));
  return useMutation({ mutationFn: run, onSuccess: reload, onError: (error) => (readAgain?.(error) ? reload() : undefined) });
}

/** L316.3.3: the server may hold the write already (no answer in time), or says one is waiting: read the list again. */
const mayHaveArrived = (error: unknown): boolean => error instanceof ApiError && (error.status === 0 || error.code === 'merge_pending');

// ---- treasurer registrations (D37, L301)

export type TreasurerRegistration = { id: number; name: string; email: string | null; phone: string | null; requested_at: string | null; district: string | null; church: Person | null; position: string; warnings?: unknown[] };

export const useTreasurerRegistrations = (enabled = true) =>
  useQuery({ queryKey: ['treasurer-registrations'], enabled, queryFn: () => api<{ data: TreasurerRegistration[] }>('treasurer-registrations'), select: (d) => d.data });

export const useApproveTreasurer = () => useWrite((id: number) => api(`treasurer-registrations/${id}/approve`, { method: 'POST', body: {} }), [['treasurer-registrations']]);
export const useRefuseTreasurer = () => useWrite(({ id, reason }: { id: number; reason: string }) => api(`treasurer-registrations/${id}/reject`, { method: 'POST', body: { reason } }), [['treasurer-registrations']]);

// ---- givers (L303)

export type GiverPage = { data: Giver[]; meta: { page: number; per_page: number; total: number } };

export const useGivers = (church: number | undefined, params: { q?: string; page?: number; per_page?: number; include_merged?: boolean }, enabled = true) =>
  useQuery({
    queryKey: ['givers', church, params],
    enabled: enabled && church !== undefined,
    gcTime: 60_000,
    staleTime: 30_000,
    retry: false,
    queryFn: () => api<GiverPage>(`churches/${church}/givers${query(params)}`),
  });

export const fetchSimilarGivers = (church: number, name: string) => api<{ data: Giver[] }>(`churches/${church}/givers/similar${query({ name })}`).then((d) => d.data);

export type GiverNotice = { version: number; text: string; locale: string; placeholder: boolean };
export const useGiverNotice = (locale: string, enabled = true) =>
  useQuery({ queryKey: ['giver-notice', locale], enabled, queryFn: () => api<GiverNotice>(`givers/notice${query({ locale })}`) });

export const useAddGiver = (church: number | undefined) =>
  useWrite((body: { name: string; gender: 'M' | 'F'; notice_version: number; informed: boolean; similar_seen?: boolean }) =>
    api<{ giver: Giver }>(`churches/${church}/givers`, { method: 'POST', body }), [['givers', church]]);
export const useUpdateGiver = (church: number | undefined) =>
  useWrite(({ id, ...body }: { id: number; name?: string; gender?: 'M' | 'F' }) => api<{ giver: Giver }>(`givers/${id}`, { method: 'PUT', body }), [['givers', church]]);

export const useMerges = (params: { status?: string; church?: number }, enabled = true) =>
  useQuery({ queryKey: ['giver-merges', params], enabled, gcTime: 60_000, retry: false, queryFn: () => api<{ data: MergeProposal[] }>(`giver-merges${query(params)}`), select: (d) => d.data });
export const useProposeMerge = (church: number | undefined) =>
  useWrite((body: { keep_id: number; merge_id: number; note?: string }) => api(`churches/${church}/giver-merges`, { method: 'POST', body }), [['giver-merges']], mayHaveArrived);
export const useDecideMerge = () =>
  useWrite(({ id, action, note }: { id: number; action: 'confirm' | 'refuse' | 'withdraw'; note?: string }) =>
    api(`giver-merges/${id}/${action}`, { method: 'POST', body: note ? { note } : {} }), [['giver-merges'], ['givers']]);

// ---- church local funds (L304.2)

export const useLocalFunds = (church: number | undefined, enabled = true) =>
  useQuery({ queryKey: ['local-funds', church], enabled: enabled && church !== undefined, retry: false, queryFn: () => api<{ data: LocalFund[]; max: number }>(`churches/${church}/local-funds`) });
export const useProposeLocalFund = (church: number | undefined) => useWrite((label: string) => api(`churches/${church}/local-funds`, { method: 'POST', body: { label } }), [['local-funds']]);
export const useRenameLocalFund = () => useWrite(({ id, label }: { id: number; label: string }) => api(`local-funds/${id}`, { method: 'PUT', body: { label } }), [['local-funds']]);
export const useDecideLocalFund = () =>
  useWrite(({ id, action, note }: { id: number; action: 'approve' | 'refuse' | 'retire'; note?: string }) =>
    api(`local-funds/${id}/${action}`, { method: 'POST', body: note ? { note } : {} }), [['local-funds']]);

// ---- report extras: slips and the Official Use record

export const useUpdateSlip = (submissionId: number) =>
  useWrite(({ id, ...body }: { id: number; banking_date?: string; amount?: string }) => api(`attachments/${id}`, { method: 'PATCH', body }), [['submission', submissionId]]);
export const useRemoveSlip = (submissionId: number) => useWrite((id: number) => api(`attachments/${id}`, { method: 'DELETE' }), [['submission', submissionId]]);

export const useConferenceReceipt = (submissionId: number) =>
  useWrite((body: { received_by: string; date: string; receipt_no: string } | null) =>
    body ? api(`submissions/${submissionId}/conference-receipt`, { method: 'PUT', body }) : api(`submissions/${submissionId}/conference-receipt`, { method: 'DELETE' }),
  [['submission', submissionId], ['treasury']]);

export const useSetLiveFrom = () =>
  useWrite(({ church, date }: { church: number; date: string | null }) => api(`treasury/churches/${church}/live-from`, { method: 'PUT', body: { treasury_live_from: date } }), [['treasury'], ['structure-tree']]);

/** Past weeks of the treasurer's church: the report list (drafts and sent). */
export type WeekListRow = Pick<Submission, 'id' | 'status' | 'closed' | 'period' | 'display_status' | 'reference_no'> & { church?: string | null; sign_off?: Submission['sign_off'] };

// ---- the Executive Treasurer's workspace (L309) and the auditor's views (L310.6)

export type Range = { district?: number; church?: number; from?: string; to?: string; page?: number; per_page?: number };
export type Named = { id: number; name: string };
export type Meta = { page: number; per_page: number; total: number };

export type WeekRow = { church: Named; district: Named | null; sabbath: string; submission_id: number | null; status: 'draft' | 'sent' | 'final' | 'returned' | 'not_sent'; sent_by: Named | null; sent_at: string | null; finalised_at: string | null; deposit_slip_missing: boolean | null; total: string | null; currency: string; exceptions?: number };
export type ExceptionRow = { type: TreasuryExceptionType; church: Named; district: Named | null; sabbath: string; submission_id: number | null; detail: Record<string, unknown>; acknowledged_note: string | null };

export const useWeekly = (params: Range & { status?: string }, enabled = true, audit?: number) =>
  useQuery({ queryKey: ['treasury', 'weekly', audit ?? null, params], enabled, queryFn: () => api<{ data: WeekRow[]; meta: Meta }>(`${audit ? `audit/churches/${audit}` : 'treasury'}/weekly${query(params)}`) });
export const useExceptions = (params: Range & { type?: string; sort?: string; dir?: string }, enabled = true, audit?: number) =>
  useQuery({ queryKey: ['treasury', 'exceptions', audit ?? null, params], enabled, queryFn: () => api<{ data: ExceptionRow[]; meta: Meta }>(`${audit ? `audit/churches/${audit}` : 'treasury'}/exceptions${query(params)}`) });

// The shapes of the workspace routes (API_CONTRACT, L309). Money is a 4-place string.

export type Fund = { fund: string; kind: string; label: string };
type Place = { church: Named; district: Named | null };

export type LedgerByFund = {
  by: 'fund'; months: string[]; currency: string;
  rows: (Fund & { months: Record<string, string>; total: string })[];
  totals: { months: Record<string, string>; total: string };
};
export type LedgerByChurch = {
  by: 'church'; funds: Fund[]; currency: string;
  rows: (Place & { funds: Record<string, string>; total: string })[];
  totals: { funds: Record<string, string>; total: string };
};
export const useLedger = (params: Range & { by: 'fund' | 'church' }, enabled = true) =>
  useQuery({ queryKey: ['treasury', 'ledger', params], enabled, queryFn: () => api<LedgerByFund | LedgerByChurch>(`treasury/ledger${query(params)}`) });

export const TRUST_LOCAL_KEYS = ['trust', 'combined_remitted', 'combined_local', 'local', 'remitted', 'retained', 'total'] as const;
export type TrustLocalFigures = Record<(typeof TRUST_LOCAL_KEYS)[number], string>;
export type TrustLocal = { data: ({ month: string; from: string; to: string } & TrustLocalFigures)[]; totals: TrustLocalFigures; currency: string };

export type RemittanceRow = Place & { month: string; weeks_final: number; due: string; received_weeks: number; received: string; outstanding: string; receipts: string[] };
export type Remittances = { data: RemittanceRow[]; totals: { due: string; received: string; outstanding: string }; meta: Meta; currency: string };

export type ReconciliationRow = {
  sabbath: string; submission_id: number; status: 'sent' | 'final';
  cash_book: string; declaration: string | null; slips: string; slips_count: number;
  cash_book_less_declaration: string | null; declaration_less_slips: string | null; cash_book_less_slips: string;
};
export type Reconciliation = { data: ReconciliationRow[]; meta: Meta; currency: string };

export type TrendRow = Fund & { period: string; from: string; to: string; amount: string; previous: string; change: string; change_pct: string | null };
export type Trends = { by: 'month' | 'quarter'; data: TrendRow[]; currency: string };

/** A church's statement: `document` is the one model its PDF and Excel print (D30). */
export type Statement = { document: PaperDoc; meta: { weeks_final: number; weeks_expected: number }; currency: string };

export function useWorkspace<T>(path: 'trust-local' | 'remittances' | 'reconciliation' | 'trends' | 'statements', params: Record<string, string | number | undefined>, enabled = true) {
  return useQuery({ queryKey: ['treasury', path, params], enabled, retry: false, queryFn: () => api<T>(`treasury/${path}${query(params)}`) });
}

// ---- auditors (L310)

export type Assignment = { id: number; auditor: Named; church: Named | null; district: Named | null; starts_on: string; ends_on: string | null; status: 'pending' | 'confirmed' | 'declined' | 'lapsed' | 'cancelled'; assigned_by: Named | null; confirmed_by: Named | null; confirmed_at: string | null; lapses_at: string | null };
export const useAssignments = (enabled = true) =>
  useQuery({ queryKey: ['auditor-assignments'], enabled, queryFn: () => api<{ data: Assignment[] }>('auditor-assignments'), select: (d) => d.data });
export const useAssign = () => useWrite((body: { user_id: number; church_id?: number; district_id?: number; starts_on: string; ends_on?: string }) => api<{ assignment: Assignment }>('auditor-assignments', { method: 'POST', body }), [['auditor-assignments']]);
export const useAssignmentAction = () =>
  useWrite(({ id, action, ends_on }: { id: number; action: 'confirm' | 'decline' | 'end'; ends_on?: string }) => api(`auditor-assignments/${id}/${action}`, { method: 'POST', body: ends_on ? { ends_on } : {} }), [['auditor-assignments']]);

export type VisitRow = { church: Named; district: Named | null; open_exceptions: number; open_findings: number; last_audited: { period: string | null; at: string | null; status: MarkStatus } | null };
export const useVisitList = (enabled = true) => useQuery({ queryKey: ['audit', 'churches'], enabled, queryFn: () => api<{ data: VisitRow[] }>('audit/churches'), select: (d) => d.data });

export type Finding = { id: number; submission_id: number; church: Named | null; path: string | null; row_removed?: boolean; note: string; correction: { path: string; old: unknown; new: unknown } | null; status: 'open' | 'accepted' | 'disputed' | 'closed'; outcome: 'applied' | 'not_applied' | null; raised_by: Named | null; raised_at: string | null; answer: { by: Named | null; at: string; response: 'accept' | 'dispute'; note: string } | null; confirmed: { by: Named | null; at: string; note: string | null } | null };
export const useSubmissionFindings = (id: number | undefined, enabled = true) =>
  useQuery({ queryKey: ['findings', 'submission', id], enabled: enabled && id !== undefined, retry: false, queryFn: () => api<{ data: Finding[] }>(`submissions/${id}/findings`), select: (d) => d.data });
export const useFindings = (params: { status?: string; church?: number }, enabled = true) =>
  useQuery({ queryKey: ['findings', params], enabled, retry: false, queryFn: () => api<{ data: Finding[] }>(`findings${query(params)}`), select: (d) => d.data });
export const useRaiseFinding = (submissionId: number) =>
  useWrite((body: { note: string; path?: string; correction?: { path: string; value: unknown; old: unknown } }) => api(`submissions/${submissionId}/findings`, { method: 'POST', body }), [['findings'], ['audit']]);
export const useFindingAction = () =>
  useWrite(({ id, action, body }: { id: number; action: 'answer' | 'confirm'; body: Record<string, unknown> }) => api(`findings/${id}/${action}`, { method: 'POST', body }), [['findings'], ['submission'], ['audit']]);

export type AuditedMark = {
  id: number; church_id: number; church?: Named; district?: Named | null; period: { id: number; label: string } | null; starts_on: string; ends_on: string;
  by: Named | null; at: string | null; note?: string | null;
  status: MarkStatus;
  approved: { by: Named | null; at: string | null; note?: string | null } | null;
  returned: { by: Named | null; at: string | null; reason: string } | null;
  can: { approve: boolean; return: boolean };
};
export const useAuditedPeriods = (church: number | undefined) =>
  useQuery({ queryKey: ['audit', 'periods', church], enabled: church !== undefined, queryFn: () => api<{ data: AuditedMark[] }>(churchMarksPath(church!)), select: (d) => d.data });
export const useAwaitingMarks = (page: number) =>
  useQuery({ queryKey: ['audit', 'periods', 'awaiting', page], queryFn: () => api<{ data: AuditedMark[]; meta: Meta }>(awaitingPath(page)) });
export const useAwaitingCount = (enabled: boolean) =>
  useQuery({ queryKey: ['audit', 'periods', 'count'], enabled, retry: false, queryFn: () => api<{ meta: { total: number } }>(AWAITING_COUNT_PATH), select: (d) => d.meta.total });
/** Approve or return (L342.1). A mark someone else already decided answers `not_pending`: read the list again. */
export const useDecideMark = () =>
  useWrite(({ path, body }: { path: string; body: { note?: string; reason?: string } }) => api<{ audited_period: AuditedMark }>(path, { method: 'POST', body }),
    [['audit'], ['submission'], ['my-forms'], ['submissions'], ['submissions-grouped'], ['treasury', 'weekly']], (error) => error instanceof ApiError && (error.status === 0 || error.code === 'not_pending'));
export const useMarkPeriod = () => useWrite((body: { church_id: number; period_id: number; note?: string }) => api('audit/periods', { method: 'POST', body }), [['audit']]);

// ---- derived reports (L308)

export type PaperDoc = { organisation?: string; title?: string; lines?: string[]; orientation?: string; tables: { caption?: string | null; head: string[]; align?: ('left' | 'right' | 'center')[]; rows: (string | number | null)[][]; foot?: (string | number | null)[] | (string | number | null)[][] }[] };
export const useDerived = (path: 'register' | 'analysis', params: Record<string, number | undefined>, enabled = true) =>
  useQuery({ queryKey: ['treasury', path, params], enabled, retry: false, gcTime: 0, queryFn: () => api<{ document: PaperDoc; meta: Record<string, unknown> }>(`treasury/${path}${query(params)}`) });
