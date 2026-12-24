import type {
  HistoryEntry, Kind, MovePreview, RefList, RetirePreview, SentRef, StructureChurch, StructureTree, TreeDistrict, TreeZone,
} from './api';

/** The shape of `ApiError` (lib/api.ts), checked by its fields so this module stays free of React Native imports and runs in node tests. */
type ApiErrorLike = { status: number; code: string; details?: unknown };
function isApiError(e: unknown): e is ApiErrorLike {
  return typeof e === 'object' && e !== null && typeof (e as ApiErrorLike).status === 'number' && typeof (e as ApiErrorLike).code === 'string';
}

/** Pure helpers of the structure console (tree rows, search, move preview, warnings, history). Unit-tested in node. */

export type NodeRef = { kind: Kind; id: number };
export const refKey = (r: NodeRef) => `${r.kind}:${r.id}`;
export const sameRef = (a: NodeRef | null, b: NodeRef | null) => !!a && !!b && a.kind === b.kind && a.id === b.id;

export type TreeRow = {
  key: string;
  ref: NodeRef;
  depth: number;
  name: string;
  /** Short second line: code, type, parent. */
  sub: string;
  /** A district's or church's type key, so the screen can show the name in the active language. */
  typeKey: string | null;
  station: boolean;
  /** Retired today or earlier (L60); a later `retired_on` keeps the item in use. */
  retired: boolean;
  /** The date a scheduled retirement starts, while it is still in the future. */
  retiresOn: string | null;
  pendingMove: boolean;
  unplaced: boolean;
  childCount: number;
  expanded: boolean;
};

type AnyNode = TreeZone | TreeDistrict | StructureChurch;

/** Retired today or earlier. A `retired_on` in the future is only scheduled: the item stays fully usable until then (L60). */
export function isRetired(item: { retired_on?: string | null }, today: string): boolean {
  return !!item.retired_on && item.retired_on <= today;
}

/** The scheduled retirement date while it is still ahead, else null. */
export function retiresOn(item: { retired_on?: string | null }, today: string): string | null {
  return item.retired_on && item.retired_on > today ? item.retired_on : null;
}

function zoneRow(z: TreeZone, expanded: boolean, today: string): TreeRow {
  return {
    key: `zone:${z.id}`, ref: { kind: 'zone', id: z.id }, depth: 0, name: z.name, sub: z.code, typeKey: null,
    station: z.type === 'station', retired: isRetired(z, today), retiresOn: retiresOn(z, today), pendingMove: false, unplaced: false,
    childCount: z.districts.length, expanded,
  };
}

function districtRow(d: { id: number; name: string; type_name: string | null; type: string | null; retired_on: string | null; pending_move: unknown }, depth: number, children: number, expanded: boolean, unplaced: boolean, today: string): TreeRow {
  return {
    key: `district:${d.id}`, ref: { kind: 'district', id: d.id }, depth, name: d.name, sub: d.type_name ?? d.type ?? '', typeKey: d.type,
    station: false, retired: isRetired(d, today), retiresOn: retiresOn(d, today), pendingMove: !!d.pending_move, unplaced, childCount: children, expanded,
  };
}

function churchRow(c: StructureChurch, depth: number, unplaced: boolean, today: string): TreeRow {
  return {
    key: `church:${c.id}`, ref: { kind: 'church', id: c.id }, depth, name: c.name, sub: c.type_name ?? c.type, typeKey: c.type,
    station: false, retired: isRetired(c, today), retiresOn: retiresOn(c, today), pendingMove: !!c.pending_move, unplaced, childCount: 0, expanded: false,
  };
}

export function toggleKey(set: Set<string>, key: string): Set<string> {
  const next = new Set(set);
  if (next.has(key)) next.delete(key);
  else next.add(key);
  return next;
}

/**
 * The visible rows of the tree on a wide screen. While searching, the API already keeps only matches with their parents,
 * so every branch is shown open; otherwise the admin's open branches decide.
 */
export function flattenTree(tree: StructureTree | undefined, open: Set<string>, searching: boolean, today: string): TreeRow[] {
  if (!tree) return [];
  const rows: TreeRow[] = [];
  for (const z of tree.zones) {
    const zOpen = searching || open.has(`zone:${z.id}`);
    rows.push(zoneRow(z, zOpen, today));
    if (!zOpen) continue;
    for (const d of z.districts) {
      const dOpen = searching || open.has(`district:${d.id}`);
      rows.push(districtRow(d, 1, d.churches.length, dOpen, false, today));
      if (!dOpen) continue;
      for (const c of d.churches) rows.push(churchRow(c, 2, false, today));
    }
  }
  for (const d of tree.unplaced.districts) rows.push(districtRow(d, 0, 0, false, true, today));
  for (const c of tree.unplaced.churches) rows.push(churchRow(c, 0, true, today));
  return rows;
}

export function findZone(tree: StructureTree | undefined, id: number): TreeZone | undefined {
  return tree?.zones.find((z) => z.id === id);
}

export function findDistrict(tree: StructureTree | undefined, id: number): TreeDistrict | undefined {
  for (const z of tree?.zones ?? []) {
    const d = z.districts.find((x) => x.id === id);
    if (d) return d;
  }
  const loose = tree?.unplaced.districts.find((x) => x.id === id);
  return loose ? { ...loose, churches: [] } : undefined;
}

export function findChurch(tree: StructureTree | undefined, id: number): StructureChurch | undefined {
  for (const z of tree?.zones ?? []) {
    for (const d of z.districts) {
      const c = d.churches.find((x) => x.id === id);
      if (c) return c;
    }
  }
  return tree?.unplaced.churches.find((x) => x.id === id);
}

export function findNode(tree: StructureTree | undefined, ref: NodeRef): AnyNode | undefined {
  return ref.kind === 'zone' ? findZone(tree, ref.id) : ref.kind === 'district' ? findDistrict(tree, ref.id) : findChurch(tree, ref.id);
}

/** The parent of a node in the current tree (a district's zone, a church's district), for the phone's drill-down path. */
export function parentRef(tree: StructureTree | undefined, ref: NodeRef): NodeRef | null {
  if (!tree) return null;
  if (ref.kind === 'zone') return null;
  for (const z of tree.zones) {
    for (const d of z.districts) {
      if (ref.kind === 'district' && d.id === ref.id) return { kind: 'zone', id: z.id };
      if (ref.kind === 'church' && d.churches.some((c) => c.id === ref.id)) return { kind: 'district', id: d.id };
    }
  }
  return null;
}

/** Rows shown at one level of the phone's drill-down list: the zones at the top, then a zone's districts, then a district's churches. */
export function levelRows(tree: StructureTree | undefined, parent: NodeRef | null, today: string): TreeRow[] {
  if (!tree) return [];
  if (!parent) {
    const rows = tree.zones.map((z) => zoneRow(z, false, today));
    for (const d of tree.unplaced.districts) rows.push(districtRow(d, 0, 0, false, true, today));
    for (const c of tree.unplaced.churches) rows.push(churchRow(c, 0, true, today));
    return rows;
  }
  if (parent.kind === 'zone') {
    return (findZone(tree, parent.id)?.districts ?? []).map((d) => districtRow(d, 0, d.churches.length, false, false, today));
  }
  if (parent.kind === 'district') {
    return (findDistrict(tree, parent.id)?.churches ?? []).map((c) => churchRow(c, 0, false, today));
  }
  return [];
}

/** Breadcrumb from the top to a node, parents first. */
export function pathTo(tree: StructureTree | undefined, ref: NodeRef): NodeRef[] {
  const out: NodeRef[] = [];
  let cur: NodeRef | null = ref;
  while (cur) {
    out.unshift(cur);
    cur = parentRef(tree, cur);
  }
  return out;
}

/**
 * Zones (and the station) a move may target: none retired, and none with a retirement date either, because the API refuses
 * a parent that retires later (`parent_retired`, L83) while still letting the item itself be used until then.
 */
export function moveZones(tree: StructureTree | undefined): { id: number; name: string; station: boolean }[] {
  return (tree?.zones ?? []).filter((z) => !z.retired_on).map((z) => ({ id: z.id, name: z.name, station: z.type === 'station' }));
}

export function moveDistricts(tree: StructureTree | undefined, zoneId: number | null): { id: number; name: string }[] {
  if (zoneId === null) return [];
  return (findZone(tree, zoneId)?.districts ?? []).filter((d) => !d.retired_on).map((d) => ({ id: d.id, name: d.name }));
}

/**
 * The parents an item may move to. The current parent is left out, except while a move is pending: choosing it with the
 * pending move's date cancels that move (L67).
 */
export function withoutCurrent<T extends { id: number }>(options: T[], currentId: number | null | undefined, pending: boolean): T[] {
  return pending || currentId === undefined || currentId === null ? options : options.filter((o) => o.id !== currentId);
}

/**
 * What the move dialog asks the tree for: never the console's search or its "show retired" switch (B1), so the targets are
 * every listed zone and district, as on the chosen date.
 */
export function moveTreeParams(date: string): { includeRetired: false; search: ''; on?: string } {
  return isIsoDate(date) ? { includeRetired: false, search: '', on: date } : { includeRetired: false, search: '' };
}

/** The `from_date` a restore sends: nothing when the box is empty (the earliest allowed date applies). */
export function restoreFromDate(date: string): string | undefined {
  return date === '' ? undefined : date;
}

/** The zone that holds a district today (for pre-selecting the cascade). */
export function zoneOfDistrict(tree: StructureTree | undefined, districtId: number): number | null {
  const ref = parentRef(tree, { kind: 'district', id: districtId });
  return ref ? ref.id : null;
}

/** Search on the device for the unfiltered offline case: names and codes, case-insensitive, literal. */
export function matches(text: string, needle: string): boolean {
  const n = needle.trim().toLowerCase();
  return n === '' || text.toLowerCase().includes(n);
}

// ---- dates ----

export const ISO_DATE = /^\d{4}-\d{2}-\d{2}$/;

export function isIsoDate(value: string): boolean {
  if (!ISO_DATE.test(value)) return false;
  const d = new Date(`${value}T00:00:00Z`);
  return !Number.isNaN(d.getTime()) && d.toISOString().slice(0, 10) === value;
}

/** Today as `Y-m-d` in a given time zone (the conference's), by the device clock. */
export function todayIn(timeZone: string, now: Date = new Date()): string {
  try {
    const parts = new Intl.DateTimeFormat('en-CA', { timeZone, year: 'numeric', month: '2-digit', day: '2-digit' }).format(now);
    if (ISO_DATE.test(parts)) return parts;
  } catch {
    // unknown zone: fall through to UTC
  }
  return now.toISOString().slice(0, 10);
}

// ---- move and retire previews ----

export type PreviewGroup = { key: 'moves' | 'stays_sent' | 'stays_earlier' | 'blocked'; tone: 'info' | 'ok' | 'warn'; list: RefList };

const asList = (items: SentRef[]): RefList => ({ count: items.length, items });

/** The groups the admin reads before confirming: what moves, what stays, what blocks the date. Empty groups are left out. */
export function movePreviewGroups(p: MovePreview): PreviewGroup[] {
  const groups: PreviewGroup[] = [
    { key: 'moves', tone: 'info', list: p.moves.drafts },
    { key: 'stays_sent', tone: 'ok', list: p.stays.sent },
    { key: 'stays_earlier', tone: 'ok', list: p.stays.earlier_drafts },
    { key: 'blocked', tone: 'warn', list: asList(p.blocked_by) },
  ];
  return groups.filter((g) => g.list.count > 0 || g.list.items.length > 0);
}

export function retirePreviewGroups(p: RetirePreview): PreviewGroup[] {
  const groups: PreviewGroup[] = [
    { key: 'moves', tone: 'info', list: p.drafts },
    { key: 'blocked', tone: 'warn', list: asList(p.blocked_by) },
  ];
  return groups.filter((g) => g.list.count > 0 || g.list.items.length > 0);
}

/** A preview the admin asked for, kept with the target and date it belongs to. */
export type ShownPreview<P> = { key: string; preview: P };

export const previewKey = (target: number | null, date: string) => `${target}|${date}`;

/** L59: a preview belongs to the target and date it was asked for; changing either hides it. */
export function activePreview<P>(shown: ShownPreview<P> | null, target: number | null, date: string): P | null {
  return shown && shown.key === previewKey(target, date) ? shown.preview : null;
}

/** The preview itself allows the move (an allowed date, no refusal, no sent report in the way) and nothing is running. */
export function canConfirmMove(p: MovePreview | null, busy: boolean): boolean {
  return !!p && p.allowed && !p.refusal && p.blocked_by.length === 0 && !busy;
}

/** Confirm needs a preview for exactly the current target and date (L59). */
export function canConfirmMoveFor(shown: ShownPreview<MovePreview> | null, target: number | null, date: string, busy: boolean): boolean {
  return canConfirmMove(activePreview(shown, target, date), busy);
}

export function canConfirmRetire(p: RetirePreview | null, busy: boolean): boolean {
  return !!p && p.allowed && !p.refusal && p.blocked_by.length === 0 && p.active_children.count === 0 && !busy;
}

/** The error code a preview says the action would answer, or null when it is allowed (shown as a sentence, Confirm disabled). */
export function previewRefusal(p: { refusal?: string | null } | null): string | null {
  return p?.refusal ? p.refusal : null;
}

/** How many items the list hides when it shows at most 10 of `count`. */
export function hiddenCount(list: RefList): number {
  return Math.max(0, list.count - list.items.length);
}

// ---- errors and warnings ----

/** Codes of a `409 structure_warnings` answer (also accepts D31's `posting_warnings`), else null. */
export function structureWarnings(error: unknown): string[] | null {
  if (!isApiError(error) || error.status !== 409) return null;
  if (error.code !== 'structure_warnings' && error.code !== 'posting_warnings') return null;
  const w = (error.details as { warnings?: unknown } | undefined)?.warnings;
  return Array.isArray(w) ? w.map(String) : [];
}

/** Details of `422 date_too_early`: the earliest date and the sent reports in the way. */
export function dateTooEarly(error: unknown): { minDate: string; blockedBy: SentRef[] } | null {
  if (!isApiError(error) || error.status !== 422 || error.code !== 'date_too_early') return null;
  const d = (error.details ?? {}) as { min_date?: string; blocked_by?: SentRef[] };
  return d.min_date ? { minDate: d.min_date, blockedBy: d.blocked_by ?? [] } : null;
}

/** Details of `422 has_active_children`: how many items are still listed under the one being retired, and which (at most 10). */
export function activeChildren(error: unknown): { count: number; items: { kind: Kind; id: number; name: string }[] } | null {
  if (!isApiError(error) || error.status !== 422 || error.code !== 'has_active_children') return null;
  const d = (error.details ?? {}) as { count?: number; items?: { kind: Kind; id: number; name: string }[] };
  const items = Array.isArray(d.items) ? d.items : [];
  return { count: typeof d.count === 'number' ? d.count : items.length, items };
}

/** Codes of the structure rules the screen words itself; anything else shows the API's own message. */
export const KNOWN_ERRORS = [
  'same_parent', 'parent_retired', 'item_retired', 'subject_retired', 'post_retired', 'already_retired', 'not_retired', 'has_active_children', 'type_retired',
  'type_key_taken', 'zone_code_taken', 'district_name_taken', 'church_name_taken', 'date_too_early', 'invalid_phone',
] as const;

/** The field a refusal points at (`details.field`, for example `district_id`), else null. */
export function errorField(error: unknown): string | null {
  if (!isApiError(error)) return null;
  const f = (error.details as { field?: unknown } | null | undefined)?.field;
  return typeof f === 'string' && f !== '' ? f : null;
}

/** The sentence for a failed "start a report": ours for a retired subject, else the API's message, else the fallback. */
export function startFailText(error: unknown, say: (key: string) => string, fallback: string): string {
  const key = retiredErrorKey(error);
  if (key) return say(key);
  return error instanceof Error && error.message ? error.message : fallback;
}

/** Refusals for a retired district, church or zone: a new draft (`subject_retired`), a posting (`item_retired`, `post_retired`). */
export const RETIRED_ERRORS = ['item_retired', 'subject_retired', 'post_retired'] as const;

/** The translation key for a retired-item refusal, else null (so other screens can show it as a sentence). */
export function retiredErrorKey(error: unknown): string | null {
  const code = errorCode(error);
  return code && (RETIRED_ERRORS as readonly string[]).includes(code) ? `structure.err.${code}` : null;
}

/** An item whose retirement date is still ahead can have it cancelled (L86): the restore route is called with no date. */
export function canCancelRetirement(item: { retired_on?: string | null }, today: string): boolean {
  return retiresOn(item, today) !== null;
}

/**
 * Whether the chosen target and date only undo a pending move (L67): the target is where the item is now and the date is the
 * pending move's own date. The preview then reads "Cancels the pending move" and Confirm says "Cancel the move".
 */
export function cancelsPendingMove(
  pending: { from_date: string } | null | undefined,
  currentParentId: number | null | undefined,
  target: number | null,
  date: string,
): boolean {
  return !!pending && target !== null && currentParentId === target && date === pending.from_date;
}

/** The sentence for a known refusal, with the field it points at (when the API gave one) so the screen can highlight it. */
export function refusalSentence(error: unknown): { key: string; field: string | null } | null {
  const key = retiredErrorKey(error);
  return key ? { key, field: errorField(error) } : null;
}

/**
 * Whether a church contact box is shown (L81). Contacts are null for readers who neither maintain nor oversee the church, and
 * empty when none is recorded: a box that cannot be edited and holds nothing shows no label, no dash and no placeholder.
 */
export function contactVisible(value: string | null | undefined, editable: boolean): boolean {
  return editable || (typeof value === 'string' && value.trim() !== '');
}

/** Everything a structure change can make stale: the console's own lists, the other screens' pickers and the terms (`config`). */
export const STRUCTURE_QUERY_KEYS = [
  'structure-tree', 'structure-types', 'structure-history', 'churches', 'directory-org', 'admin-users', 'admin-zone-leaders', 'config',
] as const;

export function errorCode(error: unknown): string | null {
  return isApiError(error) ? error.code : null;
}

export function knownError(error: unknown): (typeof KNOWN_ERRORS)[number] | null {
  const code = errorCode(error);
  return code && (KNOWN_ERRORS as readonly string[]).includes(code) ? (code as (typeof KNOWN_ERRORS)[number]) : null;
}

// ---- history ----

export type Change = { field: string; from: string; to: string };

/** The translation key of a known error code (`structure.err.<code>`), else null. Used for the import's `error_codes`. */
export function errorCodeKey(code: string): string | null {
  return (KNOWN_ERRORS as readonly string[]).includes(code) ? `structure.err.${code}` : null;
}

/**
 * The sentences of one import row: a known code in `error_codes` becomes our sentence, an unknown or missing one keeps the
 * API's own message at the same position (`errors[i]`).
 */
export function importRowMessages(row: { errors: string[]; error_codes?: string[] }, say: (key: string) => string): string[] {
  const codes = row.error_codes ?? [];
  const n = Math.max(codes.length, row.errors.length);
  const out: string[] = [];
  for (let i = 0; i < n; i++) {
    // These two sentences need figures from the answer a row does not carry: the API's own message says them.
    const key = codes[i] && codes[i] !== 'date_too_early' && codes[i] !== 'has_active_children' ? errorCodeKey(codes[i]) : null;
    const text = key ? say(key) : row.errors[i] ?? codes[i];
    if (text) out.push(text);
  }
  return out;
}

const show = (v: unknown): string => (v === null || v === undefined || v === '' ? '—' : typeof v === 'object' ? JSON.stringify(v) : String(v));

/**
 * `before` -> `after` per changed field, in names. The history keeps the ids and adds the names beside them (`district_id` +
 * `district`, `zone_id` + `zone`, `type` + `type_name`); only the names are shown, never an id. Entries written before 2B
 * carry neither before nor after, so they list no changes. `typeLabel` lets the screen show a type in the active language.
 */
export function describeChanges(
  entry: Pick<HistoryEntry, 'before' | 'after'>,
  typeLabel?: (key: string, name: string | null) => string,
): Change[] {
  const before = entry.before ?? {};
  const after = entry.after ?? {};
  const keys = [...new Set([...Object.keys(before), ...Object.keys(after)])];
  const out: Change[] = [];
  for (const field of keys) {
    if (field === 'type_name' || field.endsWith('_id')) continue; // the name beside the id is what is shown
    if (field === 'type' && ('type_name' in before || 'type_name' in after)) {
      const label = (side: Record<string, unknown>) => {
        const key = side.type === undefined || side.type === null || side.type === '' ? null : String(side.type);
        const name = side.type_name === undefined || side.type_name === null ? null : String(side.type_name);
        return key === null ? '—' : typeLabel ? typeLabel(key, name) : (name ?? key);
      };
      const from = label(before);
      const to = label(after);
      if (from !== to) out.push({ field, from, to });
      continue;
    }
    const from = show(before[field]);
    const to = show(after[field]);
    if (from !== to) out.push({ field, from, to });
  }
  return out;
}

/** `church.move_applied` -> `move_applied` for the label lookup. */
export function actionKey(action: string): string {
  return action.split('.').slice(1).join('.') || action;
}

// ---- types ----

export type TypeLike = { key: string; name: string; retired_on: string | null };

/** A type may be chosen for a new record while it is not retired on or before today (L60); `retired_on` is a `Y-m-d` date. */
export function typeOffered(type: { retired_on: string | null }, today: string): boolean {
  return !type.retired_on || type.retired_on > today;
}

/**
 * Choices for a type field: the types offered today, plus the record's own type when it is retired, so its name still shows
 * and an edit keeps it (the API allows that). `label` shows a type name in the active language (`church_type.<key>` terms).
 */
export function typeChoices(
  types: TypeLike[],
  current: string | null | undefined,
  today: string,
  label: (key: string, name: string) => string = (_k, name) => name,
): { value: string; label: string }[] {
  const out = types.filter((t) => typeOffered(t, today)).map((t) => ({ value: t.key, label: label(t.key, t.name) }));
  if (current && !out.some((o) => o.value === current)) {
    const own = types.find((t) => t.key === current);
    out.push({ value: current, label: own ? label(own.key, own.name) : current });
  }
  return out;
}

/** Validates the key of a new type the way the API does (`/^[a-z][a-z0-9_]{0,15}$/`). */
export function isTypeKey(key: string): boolean {
  return /^[a-z][a-z0-9_]{0,15}$/.test(key);
}

/** Suggests a key from an English name: lower-case words joined with underscores, at most 16 characters. */
export function suggestTypeKey(name: string): string {
  const key = name.trim().toLowerCase().replace(/[^a-z0-9]+/g, '_').replace(/^_+|_+$/g, '').replace(/^[0-9_]+/, '').slice(0, 16).replace(/_+$/, '');
  return key;
}

export function isZoneCode(code: string): boolean {
  return /^[A-Z0-9]{1,16}$/.test(code.trim().toUpperCase());
}
