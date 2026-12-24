import { describe, expect, it } from 'vitest';

import type { MovePreview, RetirePreview, StructureTree } from '../src/features/structure/api';
import {
  actionKey, activeChildren, canConfirmMove, canConfirmRetire, dateTooEarly, describeChanges, findNode, flattenTree, hiddenCount, isIsoDate, isTypeKey,
  isZoneCode, knownError, levelRows, moveDistricts, moveZones, movePreviewGroups, parentRef, pathTo, retirePreviewGroups, structureWarnings,
  previewRefusal, suggestTypeKey, toggleKey, todayIn, typeChoices, typeOffered, zoneOfDistrict,
} from '../src/features/structure/model';

/** Same fields as lib/api.ts ApiError (which cannot load in node because it imports React Native). */
class ApiError extends Error {
  constructor(public status: number, public code: string, message: string, public fields?: Record<string, string[]>, public details?: unknown) {
    super(message);
  }
}

const TODAY = '2026-12-24';

const church = (id: number, name: string, districtId: number, extra: Record<string, unknown> = {}) => ({
  id, district_id: districtId, district: 'D', zone_id: 1, zone: 'Z', name, type: 'organised', type_name: 'Organized church', sort: 0,
  location: null, contact_name: null, contact_phone: null, contact_email: null, retired_on: null, active: true, pending_move: null, ...extra,
});
const district = (id: number, name: string, zoneId: number, churches: ReturnType<typeof church>[], extra: Record<string, unknown> = {}) => ({
  id, zone_id: zoneId, zone: 'Z', name, type: null, type_name: null, retired_on: null, status: 'active' as const, pending_move: null, churches, ...extra,
});
const zone = (id: number, name: string, districts: ReturnType<typeof district>[], extra: Record<string, unknown> = {}) => ({
  id, code: name.slice(0, 2).toUpperCase(), name, type: 'zone' as const, sort: id, retired_on: null, status: 'active' as const, districts, ...extra,
});

const tree = {
  on: '2026-12-24',
  zones: [
    zone(1, 'Central', [
      district(10, 'Makerere', 1, [church(100, 'Kasubi', 10), church(101, 'Old Church', 10, { retired_on: '2026-06-01', active: false })]),
      district(11, 'Mengo', 1, []),
    ]),
    zone(2, 'Kampala Station', [district(12, 'Rubaga', 2, [church(102, 'Rubaga Central', 12)])], { type: 'station' }),
    zone(3, 'Old Zone', [], { retired_on: '2026-01-01', status: 'retired' as const }),
  ],
  unplaced: { districts: [], churches: [church(200, 'Future Church', 10, { pending_move: null })] },
  warnings: [],
  counts: { zones: 2, stations: 1, districts: 3, churches: 3 },
} as unknown as StructureTree;

describe('tree rows', () => {
  it('shows only the zones when nothing is open', () => {
    const rows = flattenTree(tree, new Set(), false, TODAY);
    expect(rows.filter((r) => r.depth === 0 && !r.unplaced).map((r) => r.name)).toEqual(['Central', 'Kampala Station', 'Old Zone']);
    expect(rows.some((r) => r.ref.kind === 'district')).toBe(false);
  });

  it('opens a zone, then a district, and keeps the order and depth', () => {
    let open = toggleKey(new Set(), 'zone:1');
    open = toggleKey(open, 'district:10');
    const rows = flattenTree(tree, open, false, TODAY);
    expect(rows.map((r) => `${r.depth}:${r.name}`).slice(0, 6)).toEqual(['0:Central', '1:Makerere', '2:Kasubi', '2:Old Church', '1:Mengo', '0:Kampala Station']);
    expect(toggleKey(open, 'zone:1').has('zone:1')).toBe(false);
  });

  it('marks the station, retired items and the unplaced ones', () => {
    const rows = flattenTree(tree, new Set(['zone:1', 'district:10']), false, TODAY);
    expect(rows.find((r) => r.name === 'Kampala Station')?.station).toBe(true);
    expect(rows.find((r) => r.name === 'Old Church')?.retired).toBe(true);
    expect(rows.find((r) => r.name === 'Old Zone')?.retired).toBe(true);
    expect(rows.find((r) => r.name === 'Future Church')?.unplaced).toBe(true);
  });

  it('shows every branch while searching, because the API already kept only matches and their parents', () => {
    const rows = flattenTree(tree, new Set(), true, TODAY);
    expect(rows.map((r) => r.name)).toContain('Kasubi');
    expect(rows.find((r) => r.name === 'Makerere')?.expanded).toBe(true);
  });

  it('returns nothing without a tree', () => {
    expect(flattenTree(undefined, new Set(), false, TODAY)).toEqual([]);
  });
});

describe('lookup and the phone drill-down', () => {
  it('finds nodes and their parents', () => {
    expect(findNode(tree, { kind: 'church', id: 102 })?.name).toBe('Rubaga Central');
    expect(findNode(tree, { kind: 'church', id: 200 })?.name).toBe('Future Church');
    expect(findNode(tree, { kind: 'district', id: 999 })).toBeUndefined();
    expect(parentRef(tree, { kind: 'church', id: 100 })).toEqual({ kind: 'district', id: 10 });
    expect(parentRef(tree, { kind: 'district', id: 12 })).toEqual({ kind: 'zone', id: 2 });
    expect(parentRef(tree, { kind: 'zone', id: 1 })).toBeNull();
    expect(zoneOfDistrict(tree, 12)).toBe(2);
  });

  it('lists one level at a time and builds the breadcrumb', () => {
    expect(levelRows(tree, null, TODAY).map((r) => r.name)).toEqual(['Central', 'Kampala Station', 'Old Zone', 'Future Church']);
    expect(levelRows(tree, { kind: 'zone', id: 1 }, TODAY).map((r) => r.name)).toEqual(['Makerere', 'Mengo']);
    expect(levelRows(tree, { kind: 'district', id: 10 }, TODAY).map((r) => r.name)).toEqual(['Kasubi', 'Old Church']);
    expect(levelRows(tree, { kind: 'church', id: 100 }, TODAY)).toEqual([]);
    expect(pathTo(tree, { kind: 'church', id: 100 })).toEqual([{ kind: 'zone', id: 1 }, { kind: 'district', id: 10 }, { kind: 'church', id: 100 }]);
  });
});

describe('move targets (D25 cascade)', () => {
  it('offers zones and the station but never a retired zone or district', () => {
    expect(moveZones(tree).map((z) => z.name)).toEqual(['Central', 'Kampala Station']);
    expect(moveZones(tree).find((z) => z.name === 'Kampala Station')?.station).toBe(true);
    expect(moveDistricts(tree, 1).map((d) => d.name)).toEqual(['Makerere', 'Mengo']);
    expect(moveDistricts(tree, null)).toEqual([]);
  });
});

const ref = (id: number) => ({ submission_id: id, form: { key: 'f', title: 'Church monthly' }, period: { id: 1, label: 'Q4 2026' }, subject: { type: 'district', id: 2, name: 'Makerere' }, status: 'draft' });
const preview = (extra: Partial<MovePreview> = {}): MovePreview => ({
  item: { kind: 'church', id: 100, name: 'Kasubi' }, from: { id: 10, name: 'Makerere' }, to: { id: 11, name: 'Mengo' },
  from_date: '2026-12-01', min_date: '2026-10-02', suggested_date: '2026-12-01', allowed: true, refusal: null, applies: 'now',
  moves: { drafts: { count: 2, items: [ref(1), ref(2)] } },
  stays: { sent: { count: 14, items: [ref(3)] }, earlier_drafts: { count: 0, items: [] } },
  blocked_by: [], postings: [], ...extra,
});

describe('move preview mapping', () => {
  it('turns the preview into groups, leaving empty ones out', () => {
    const groups = movePreviewGroups(preview());
    expect(groups.map((g) => g.key)).toEqual(['moves', 'stays_sent']);
    expect(groups[0].tone).toBe('info');
    expect(groups[1].list.count).toBe(14);
    expect(hiddenCount(groups[1].list)).toBe(13);
  });

  it('shows blocking reports as a warning group and refuses to confirm', () => {
    const blocked = preview({ allowed: false, blocked_by: [ref(9)] });
    expect(movePreviewGroups(blocked).map((g) => g.key)).toContain('blocked');
    expect(canConfirmMove(blocked, false)).toBe(false);
  });

  it('disables Confirm when the preview carries a refusal, and exposes the code', () => {
    const refused = preview({ allowed: false, refusal: 'same_parent' });
    expect(canConfirmMove(refused, false)).toBe(false);
    expect(canConfirmMove(preview({ refusal: 'parent_retired' }), false)).toBe(false);
    expect(previewRefusal(refused)).toBe('same_parent');
    expect(previewRefusal(preview())).toBeNull();
    expect(previewRefusal(null)).toBeNull();
  });

  it('confirms only an allowed preview that is not busy', () => {
    expect(canConfirmMove(preview(), false)).toBe(true);
    expect(canConfirmMove(preview(), true)).toBe(false);
    expect(canConfirmMove(null, false)).toBe(false);
  });

  it('maps a retire preview and blocks while active children remain', () => {
    const p: RetirePreview = {
      item: { kind: 'district', id: 10, name: 'Makerere' }, retired_on: '2026-12-31', min_date: '2026-10-02', suggested_date: '2026-12-01', allowed: true, refusal: null,
      blocked_by: [], active_children: { count: 2, items: [{ kind: 'church', id: 100, name: 'Kasubi' }] }, drafts: { count: 1, items: [ref(1)] },
    };
    expect(retirePreviewGroups(p).map((g) => g.key)).toEqual(['moves']);
    expect(canConfirmRetire(p, false)).toBe(false);
    expect(canConfirmRetire({ ...p, active_children: { count: 0, items: [] } }, false)).toBe(true);
    expect(canConfirmRetire({ ...p, active_children: { count: 0, items: [] }, refusal: 'already_retired' }, false)).toBe(false);
  });
});

describe('warnings and errors from the API', () => {
  it('reads the codes of a 409 structure_warnings answer', () => {
    const e = new ApiError(409, 'structure_warnings', 'Warnings', undefined, { warnings: ['multiple_stations'] });
    expect(structureWarnings(e)).toEqual(['multiple_stations']);
  });

  it('also reads D31 posting_warnings, and ignores other errors', () => {
    expect(structureWarnings(new ApiError(409, 'posting_warnings', 'x', undefined, { warnings: ['post_vacant'] }))).toEqual(['post_vacant']);
    expect(structureWarnings(new ApiError(409, 'conflict', 'x'))).toBeNull();
    expect(structureWarnings(new ApiError(422, 'structure_warnings', 'x'))).toBeNull();
    expect(structureWarnings(new Error('boom'))).toBeNull();
    expect(structureWarnings(new ApiError(409, 'structure_warnings', 'x'))).toEqual([]);
  });

  it('reads the earliest date from a date_too_early refusal', () => {
    const e = new ApiError(422, 'date_too_early', 'Too early', {}, { min_date: '2026-11-01', blocked_by: [ref(1)] });
    expect(dateTooEarly(e)).toEqual({ minDate: '2026-11-01', blockedBy: [ref(1)] });
    expect(dateTooEarly(new ApiError(422, 'same_parent', 'x'))).toBeNull();
  });

  it('reads count and items from a has_active_children refusal', () => {
    const items = [{ kind: 'church', id: 100, name: 'Kasubi' }];
    expect(activeChildren(new ApiError(422, 'has_active_children', 'x', {}, { count: 12, items }))).toEqual({ count: 12, items });
    expect(activeChildren(new ApiError(422, 'has_active_children', 'x'))).toEqual({ count: 0, items: [] });
    expect(activeChildren(new ApiError(422, 'date_too_early', 'x'))).toBeNull();
  });

  it('reads blocked_by rows of a date_too_early refusal as the contract sends them', () => {
    const blocked = { submission_id: 9, form: { key: 'church_monthly', title: 'Church monthly' }, period: { id: 12, label: 'Q4 2026' }, subject: { type: 'church', id: 41, name: 'Kasubi' }, status: 'submitted' };
    const e = new ApiError(422, 'date_too_early', 'x', {}, { min_date: '2026-12-01', blocked_by: [blocked] });
    expect(dateTooEarly(e)?.blockedBy[0].subject.name).toBe('Kasubi');
    expect(dateTooEarly(new ApiError(422, 'date_too_early', 'x', {}, null))).toBeNull();
  });

  it('knows the structure rules it words itself', () => {
    expect(knownError(new ApiError(422, 'zone_code_taken', 'x'))).toBe('zone_code_taken');
    expect(knownError(new ApiError(422, 'validation_failed', 'x'))).toBeNull();
  });
});

describe('history', () => {
  it('lists only the fields that changed, before and after', () => {
    expect(describeChanges({ before: { name: 'Kasubi', type: 'branch' }, after: { name: 'Kasubi North', type: 'branch' } }))
      .toEqual([{ field: 'name', from: 'Kasubi', to: 'Kasubi North' }]);
  });

  it('shows empty values as a dash and handles a create', () => {
    expect(describeChanges({ before: null, after: { name: 'New', location: null } })).toEqual([{ field: 'name', from: '—', to: 'New' }]);
  });

  it('shows names, never ids, where the history keeps both', () => {
    expect(describeChanges({
      before: { district_id: 2, district: 'Makerere', zone_id: 1, zone: 'Central' },
      after: { district_id: 7, district: 'Masaka', zone_id: 1, zone: 'Central' },
    })).toEqual([{ field: 'district', from: 'Makerere', to: 'Masaka' }]);
    expect(describeChanges({ before: null, after: { district_id: 7, district: null } })).toEqual([]);
    expect(describeChanges({ before: null, after: { zone_id: 3 } })).toEqual([]);
  });

  it('shows the type by name, in the language the screen gives', () => {
    const entry = { before: { type: 'company', type_name: 'Company' }, after: { type: 'organised', type_name: 'Organized church' } };
    expect(describeChanges(entry)).toEqual([{ field: 'type', from: 'Company', to: 'Organized church' }]);
    expect(describeChanges(entry, (key, name) => `${key}:${name}`)).toEqual([{ field: 'type', from: 'company:Company', to: 'organised:Organized church' }]);
    expect(describeChanges({ before: { type: 'company', type_name: 'Company' }, after: { type: null, type_name: null } })).toEqual([{ field: 'type', from: 'Company', to: '—' }]);
  });

  it('lists no changes for entries written before phase 2B', () => {
    expect(describeChanges({ before: null, after: null })).toEqual([]);
  });

  it('turns an action into its label key', () => {
    expect(actionKey('church.move_applied')).toBe('move_applied');
    expect(actionKey('churches.import')).toBe('import');
  });
});

describe('types', () => {
  const types = [
    { key: 'organised', name: 'Organized church', retired_on: null },
    { key: 'company', name: 'Company', retired_on: null },
    { key: 'branch', name: 'Sabbath School branch', retired_on: '2026-01-01' },
  ];

  it('offers types not retired on or before today and keeps a record\'s own retired type', () => {
    const today = '2026-12-24';
    expect(typeChoices(types, null, today).map((o) => o.value)).toEqual(['organised', 'company']);
    expect(typeChoices(types, 'branch', today).map((o) => o.value)).toEqual(['organised', 'company', 'branch']);
    expect(typeChoices(types, 'gone', today).at(-1)).toEqual({ value: 'gone', label: 'gone' });
  });

  it('hides a type retired today but still offers one retired later', () => {
    expect(typeOffered({ retired_on: '2026-12-24' }, '2026-12-24')).toBe(false);
    expect(typeOffered({ retired_on: '2026-12-25' }, '2026-12-24')).toBe(true);
    expect(typeOffered({ retired_on: null }, '2026-12-24')).toBe(true);
    expect(typeChoices([{ key: 'a', name: 'A', retired_on: '2027-01-01' }], null, '2026-12-24')).toEqual([{ value: 'a', label: 'A' }]);
  });

  it('shows type names in the active language and keeps the API order', () => {
    const label = (key: string, name: string) => (key === 'company' ? 'Ekibiina' : name);
    expect(typeChoices(types, null, '2026-12-24', label)).toEqual([
      { value: 'organised', label: 'Organized church' }, { value: 'company', label: 'Ekibiina' },
    ]);
  });

  it('validates keys and suggests one from the English name', () => {
    expect(isTypeKey('house_church')).toBe(true);
    expect(isTypeKey('House')).toBe(false);
    expect(isTypeKey('1abc')).toBe(false);
    expect(isTypeKey('a'.repeat(17))).toBe(false);
    expect(suggestTypeKey('House church')).toBe('house_church');
    expect(suggestTypeKey('  Sabbath School branch!! ')).toBe('sabbath_school_b');
    expect(isZoneCode('ab1')).toBe(true);
    expect(isZoneCode('a b')).toBe(false);
  });
});

describe('dates', () => {
  it('accepts real Y-m-d dates only', () => {
    expect(isIsoDate('2026-12-24')).toBe(true);
    expect(isIsoDate('2026-02-30')).toBe(false);
    expect(isIsoDate('24-12-2026')).toBe(false);
    expect(isIsoDate('')).toBe(false);
  });

  it('gives today in the conference time zone', () => {
    const now = new Date('2026-12-24T22:30:00Z');
    expect(todayIn('Africa/Kampala', now)).toBe('2026-12-25');
    expect(todayIn('UTC', now)).toBe('2026-12-24');
    expect(todayIn('Not/AZone', now)).toBe('2026-12-24');
  });
});
