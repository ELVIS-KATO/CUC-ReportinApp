/**
 * Phase 11 treasury rules (pure, L300 to L312). Everything that depends on the weekly report's columns reads the
 * published definition: fund names and columns are never written here.
 */
import { addDaysYmd } from '../../../lib/confDate';
import type { PaperModel, SectionTitleBlock } from '../../forms/paper/types';
import type { Answers, ColumnDef, FormDefinition, Label, SectionDef } from '../../forms/types';

type Can = (permission: string) => boolean;

export const TREASURER_ROLE = 'church_treasurer';
export const AUDITOR_ROLE = 'church_auditor';
const PASTOR_ROLES = ['district_pastor', 'associate_pastor'];
const OTHER_POSTS = [...PASTOR_ROLES, 'zone_leader', 'departmental_director', 'president', 'executive_secretary', 'executive_treasurer', 'it_admin', 'system_owner'];
const ADMIN_ROLES = ['it_admin', 'system_owner'];

/** The treasurer menu and Home (L311): a church treasurer or assistant with no other post. */
export const isTreasurerHome = (roles: readonly string[]): boolean => roles.includes(TREASURER_ROLE) && !OTHER_POSTS.some((r) => roles.includes(r));
export const isAuditorHome = (roles: readonly string[]): boolean => roles.includes(AUDITOR_ROLE) && !OTHER_POSTS.some((r) => roles.includes(r)) && !roles.includes(TREASURER_ROLE);

/**
 * D2, D51: who may be shown a giver's name by the app: the permission `givers.view` (treasurer, district pastorate,
 * officers, assigned auditors) and never an IT admin or a system owner (D69: their intervention views are masked by
 * the server). The server decides per church; this only keeps the screens and links away from everyone else.
 */
export function maySeeGiverNames(roles: readonly string[], can: Can): boolean {
  return !ADMIN_ROLES.some((r) => roles.includes(r)) && can('givers.view');
}
export const mayProposeMerges = (roles: readonly string[], can: Can): boolean => maySeeGiverNames(roles, can) && can('givers.manage');
export const mayDecideMerges = (roles: readonly string[], can: Can): boolean => maySeeGiverNames(roles, can) && can('givers.merge.confirm');
/**
 * The register (#19) names givers, so it follows the same gate, and since D101 a system owner reading the
 * conference opens it too (`reading`), but never the givers list. The analysis (#20) has no names.
 */
export const mayOpenRegister = (roles: readonly string[], can: Can, reading = false): boolean =>
  maySeeGiverNames(roles, can) || (reading && can('giving.view'));

/** The treasurer's church: their church posting. */
export function treasurerChurch(user: { all_postings?: { post_type: string; church?: { id: number; name: string } | null }[] } | null | undefined): { id: number; name: string } | undefined {
  return user?.all_postings?.find((p) => p.post_type === 'church' && p.church)?.church ?? undefined;
}

// ------------------------------------------------------------------ shared shapes

export type Person = { id: number; name: string };
export type Giver = { id: number; church_id: number; name: string; gender: 'M' | 'F'; notice_version?: number; informed_at?: string | null; added_by?: Person | null; merged_into?: { id: number; name: string | null } | null; anonymised?: boolean; created_at?: string };
export type GiverCellValue = { giver_id?: number; name?: string; gender?: string; loose?: boolean; anonymised?: boolean };
export type MergeProposal = { id: number; church_id: number; keep: Giver | null; merge: Giver | null; note: string | null; status: 'pending' | 'confirmed' | 'refused' | 'withdrawn'; proposed_by: Person | null; proposed_at: string | null; decided_by: Person | null; decided_at: string | null; decision_note: string | null };

export type TreasuryExceptionType = 'receipts_gap' | 'receipts_repeated' | 'declaration_mismatch' | 'slip_missing' | 'late_banking' | 'unusual_amount' | 'not_sent' | 'check_warning';
export const EXCEPTION_TYPES: readonly TreasuryExceptionType[] = ['receipts_gap', 'receipts_repeated', 'declaration_mismatch', 'slip_missing', 'late_banking', 'unusual_amount', 'not_sent', 'check_warning'];

export const isGiverValue = (v: unknown): v is GiverCellValue => typeof v === 'object' && v !== null && ('giver_id' in v || 'loose' in v || 'anonymised' in v);

/** What a giver cell reads as, or null when it is empty. `loose` and `removed` are the translated words. */
export function giverText(value: unknown, words: { loose: string; removed: string }): string | null {
  if (!isGiverValue(value)) return null;
  if (value.anonymised) return words.removed;
  if (value.loose) return words.loose;
  return value.name ?? (value.giver_id ? `#${value.giver_id}` : null);
}

/** The giver type-ahead's names kept for the offline case (memory only, never written to the device). */
export function matchGivers(query: string, givers: readonly Giver[], limit = 10): Giver[] {
  const words = normaliseName(query).split(' ').filter(Boolean);
  if (words.length === 0) return [];
  return givers.filter((g) => !g.merged_into && !g.anonymised && words.every((w) => normaliseName(g.name).includes(w))).slice(0, limit);
}
export const normaliseName = (name: string): string => name.normalize('NFD').replace(/\p{M}/gu, '').toLowerCase().replace(/[^\p{L}\p{N}]+/gu, ' ').trim();

// ------------------------------------------------------------------ decimal strings

/** "1250000.0000" shown with the currency's decimals and grouping, without going through a float. */
export function formatDecimal(value: string | number | null | undefined, decimals: number): string {
  if (value === null || value === undefined || value === '') return '—';
  const m = /^(-?)(\d+)(?:\.(\d*))?$/.exec(String(value));
  if (!m) return String(value);
  const [, sign, int, frac = ''] = m;
  const scaled = BigInt(int + frac.padEnd(decimals + 1, '0').slice(0, decimals + 1));
  const rounded = ((scaled + 5n) / 10n).toString().padStart(decimals + 1, '0');
  const whole = rounded.slice(0, rounded.length - decimals).replace(/\B(?=(\d{3})+(?!\d))/g, ',');
  const rest = decimals > 0 ? `.${rounded.slice(-decimals)}` : '';
  return `${sign && /[1-9]/.test(rounded) ? '-' : ''}${whole}${rest}`;
}

/** Adds decimal strings or numbers exactly (four places), returning a four-place string. */
export function sumDecimals(values: readonly (string | number | null | undefined)[]): string {
  let total = 0n;
  for (const v of values) {
    if (v === null || v === undefined || v === '') continue;
    const m = /^(-?)(\d+)(?:\.(\d*))?$/.exec(typeof v === 'number' ? v.toFixed(4) : v);
    if (!m) continue;
    const n = BigInt(m[2] + (m[3] ?? '').padEnd(4, '0').slice(0, 4));
    total += m[1] ? -n : n;
  }
  const neg = total < 0n;
  const s = (neg ? -total : total).toString().padStart(5, '0');
  return `${neg ? '-' : ''}${s.slice(0, -4)}.${s.slice(-4)}`;
}

// ------------------------------------------------------------------ the weekly report, read from its definition

export const giverColumn = (section: SectionDef): ColumnDef | undefined => (section.columns ?? []).find((c) => (c.type as string) === 'giver');
export const cashBookSection = (definition: FormDefinition | undefined): SectionDef | undefined => definition?.sections.find((s) => s.layout === 'repeating_table' && giverColumn(s) !== undefined);
export const isTreasuryDefinition = (definition: FormDefinition | undefined): boolean => definition?.filler === 'treasury';

/** The money columns of the cash book: every summed column that is typed (not calculated). */
export const moneyColumns = (section: SectionDef): ColumnDef[] => (section.columns ?? []).filter((c) => c.total === 'sum' && c.type !== 'calculated' && !c.calc);

/** The slot of a church's local column (`local_2` is slot 2), or null. */
export function localSlot(key: string): number | null {
  const m = /^local_(\d+)$/.exec(key);
  return m ? Number(m[1]) : null;
}

export type LocalFund = { id: number; slot: number; label: string; status: 'pending' | 'approved' | 'refused' | 'retired'; proposed_by?: Person | null; approved_by?: Person | null; approved_at?: string | null };

/** A local column shows the approved fund's name of its slot; with none it keeps the definition's label. */
export function localColumnLabel(column: ColumnDef, funds: readonly LocalFund[] | undefined): ColumnDef {
  const slot = localSlot(column.key);
  const fund = slot === null ? undefined : funds?.find((f) => f.slot === slot && f.status === 'approved');
  return fund ? { ...column, label: fund.label } : column;
}

export type WeekSummary = {
  rows: number;
  givers: number;
  total: string;
  /** Per money column with an amount. */
  funds: { key: string; column: ColumnDef; amount: string }[];
  /** The "to be remitted" rows the server computed (trust and the remitted share), and the local figure. */
  remitted: { key: string; label: SectionDef['title']; amount: string }[];
  totalRemitted: string | null;
  localReceived: string | null;
};

/** The week's figures, from the answers and the definition only. */
export function summariseWeek(definition: FormDefinition | undefined, answers: Answers | undefined): WeekSummary | null {
  const book = cashBookSection(definition);
  if (!definition || !book) return null;
  const rows: Record<string, unknown>[] = Array.isArray(answers?.[book.key]) ? (answers![book.key] as Record<string, unknown>[]) : [];
  const giver = giverColumn(book)!.key;
  const columns = moneyColumns(book);
  const funds = columns.map((c) => ({ key: c.key, column: c, amount: sumDecimals(rows.map((r) => r[c.key] as number | null)) })).filter((f) => f.amount !== '0.0000');
  const ids = new Set<number>();
  for (const r of rows) {
    const v = r[giver];
    if (isGiverValue(v) && v.giver_id) ids.add(v.giver_id);
  }
  const remittedSection = definition.sections.find((s) => s.rows_from !== undefined && s.layout === 'table');
  const remittedData = (remittedSection && answers?.[remittedSection.key]) as Record<string, unknown> | undefined;
  const remitted: WeekSummary['remitted'] = [];
  let totalRemitted: string | null = null;
  for (const row of remittedSection?.rows ?? []) {
    const v = remittedData?.[row.key];
    const amount = v === null || v === undefined || v === '' ? null : sumDecimals([v as number]);
    if ((row as { sum_of_funds?: unknown }).sum_of_funds !== undefined) totalRemitted = amount;
    else if (amount !== null && amount !== '0.0000') remitted.push({ key: row.key, label: row.label, amount });
  }
  let localReceived: string | null = null;
  for (const s of definition.sections) {
    for (const row of s.layout === 'table' ? s.rows ?? [] : []) {
      const measure = (row as { sum_of_funds?: { measure?: string } | string }).sum_of_funds;
      if (measure === 'local' || (typeof measure === 'object' && measure.measure === 'local')) {
        const v = (answers?.[s.key] as Record<string, unknown> | undefined)?.[row.key];
        if (v !== null && v !== undefined && v !== '') localReceived = sumDecimals([v as number]);
      }
    }
  }
  return { rows: rows.length, givers: ids.size, total: sumDecimals(funds.map((f) => f.amount)), funds, remitted, totalRemitted, localReceived };
}

/** A row's receipt total, from its money cells (the server computes the stored one). */
export const rowSum = (section: SectionDef, row: Record<string, unknown>): string => sumDecimals(moneyColumns(section).map((c) => row[c.key] as number | null));

/**
 * The declaration is a paper of its own: it starts at the paper's second page (`pages`), or at a `page_break_before`.
 * Part 1 is the cash book and its statements, part 2 the declaration and the slips. A definition with neither has one part.
 */
export function definitionPart(definition: FormDefinition, part: 1 | 2): FormDefinition {
  const second = definition.pages?.[1]?.sections[0];
  const at = definition.sections.findIndex((s) => s.page_break_before || (second !== undefined && s.key === second));
  if (at <= 0) return definition;
  return { ...definition, sections: part === 1 ? definition.sections.slice(0, at) : definition.sections.slice(at) };
}

/** The app's own words for a weekly report section the paper leaves untitled. */
export type SectionWords = { cashBook: string; cashCount: string; totals: string; signatures: string };

/**
 * The weekly report's paper has no heading over most of its parts, but the screens need one: a step name, a line in the
 * finding's "Part of the report". An untitled section of a treasury report takes the paper's own words where it has some
 * (the page's title, a table's first column heading, its only field or signature), else the app's. Screens only: the
 * paper view and the exports come from the server. Any other form is returned as it is.
 */
export function screenTitles(definition: FormDefinition, words: SectionWords): FormDefinition {
  if (!cashBookSection(definition)) return definition;
  const titleOf = (s: SectionDef): Label | undefined => {
    const page = definition.pages?.find((p) => p.title && p.sections[0] === s.key);
    if (page) return page.title;
    switch (s.layout) {
      case 'repeating_table': return { en: giverColumn(s) ? words.cashBook : words.cashCount };
      case 'table': return s.columns?.[0]?.label;
      case 'sign_off': return (s.entries?.length === 1 ? s.entries[0].label : undefined) ?? { en: words.signatures };
      default: return (s.fields?.length === 1 ? s.fields[0].label : undefined) ?? { en: words.totals };
    }
  };
  return { ...definition, sections: definition.sections.map((s) => ((typeof s.title === 'string' ? s.title : s.title?.en) ? s : { ...s, title: titleOf(s) })) };
}

/**
 * The week "This Sabbath" opens: a returned report first, else the newest Sabbath that has been, sent or not
 * (an older week still unsent stays in History), else the week now open.
 */
export function currentWeek<T extends { form: { cycle?: string }; display_status: string; closed?: string | null; period: { ends_on?: string; due_on: string } }>(items: readonly T[] | undefined, today: string): T | undefined {
  const weekly = (items ?? []).filter((i) => i.form.cycle === 'weekly' && !i.closed).sort((a, b) => a.period.due_on.localeCompare(b.period.due_on));
  const returned = weekly.find((i) => i.display_status === 'returned');
  const ended = weekly.filter((i) => i.period.ends_on !== undefined && i.period.ends_on <= today);
  return returned ?? ended[ended.length - 1] ?? weekly.find((i) => ['draft', 'due_soon', 'overdue', 'not_started'].includes(i.display_status)) ?? weekly[weekly.length - 1];
}

/** Whether a My Forms item is still to be sent; any other status is a sent report. */
export const isUnsent = (displayStatus: string): boolean => ['not_started', 'draft', 'due_soon', 'overdue', 'returned'].includes(displayStatus);

/** An answer path as words, for a list that has no definition to name it: "statement · cash in hand". */
export function pathWords(path: string): string {
  return path.split('.').map((part) => (/^\d+$/.test(part) ? String(Number(part) + 1) : part.replace(/_/g, ' '))).join(' · ');
}

/** A finding's path that still names its row by id: the row is no longer in the report (L336.8), so no id is shown. */
export const isRemovedRow = (path: string, rowRemoved: boolean | undefined) => !!rowRemoved && /(^|\.)~/.test(path);

/** An assignment that has not begun is cancelled, not ended (L319.5). */
export const notStarted = (startsOn: string, today: string): boolean => startsOn > today;

/**
 * L319.5, L323 (N3): "cancel" or "end", or neither, as the server allows. One not yet begun is cancelled, by anyone who
 * manages assignments; a pending one also whatever its date, by whoever made it (it never took effect). A running one is
 * ended.
 */
export function assignmentClose(a: { status: string; starts_on: string; ends_on: string | null }, today: string, mine: boolean): 'cancel' | 'end' | null {
  if (a.status !== 'pending' && a.status !== 'confirmed') return null;
  if (notStarted(a.starts_on, today)) return 'cancel';
  if (a.status === 'pending') return mine ? 'cancel' : null;
  return a.ends_on === null || a.ends_on >= today ? 'end' : null;
}

/** The day sent: today to end; the day before the start to cancel. */
export const assignmentEndDate = (startsOn: string, today: string, close: 'cancel' | 'end'): string => (close === 'cancel' ? addDaysYmd(startsOn, -1) : today);

/** The open proposal for these two names, in either direction (one per pair, `409 merge_pending`). */
export function pendingMerge<T extends { status: string; keep?: { id: number } | null; merge?: { id: number } | null }>(merges: readonly T[] | undefined, a: number, b: number): T | undefined {
  return merges?.find((m) => m.status === 'pending' && [m.keep?.id, m.merge?.id].includes(a) && [m.keep?.id, m.merge?.id].includes(b));
}

/**
 * The cash declaration alone on screen, as its PDF (`?part=declaration`, B5): the blocks from the declaration's page on,
 * its title as the document's, the cash book's title block left out, portrait. Null when the paper has no such page.
 */
export function declarationPaper(paper: PaperModel): PaperModel | null {
  const titled = (test: (b: SectionTitleBlock) => boolean) => paper.blocks.findIndex((b) => b.kind === 'section_title' && test(b));
  let at = titled((b) => !!b.letterhead);
  if (at < 0) at = titled((b) => !!b.page_break_before);
  if (at < 0) return null;
  const head = paper.blocks[at] as SectionTitleBlock;
  const { page } = paper;
  return {
    ...paper,
    title: head.title,
    title_block: [],
    page: page.orientation === 'portrait' ? page : { ...page, orientation: 'portrait', width_mm: page.height_mm, height_mm: page.width_mm },
    blocks: [...(head.instructions ? [{ kind: 'note' as const, role: 'instructions' as const, text: head.instructions }] : []), ...paper.blocks.slice(at + 1)],
  };
}
