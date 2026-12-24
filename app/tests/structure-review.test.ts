import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { afterEach, describe, expect, it } from 'vitest';

import { withoutRetired, type OrgZone } from '../src/features/admin/orgFilter';
import type { MovePreview, StructureTree } from '../src/features/structure/api';
import {
  activePreview, canConfirmMoveFor, flattenTree, isRetired, levelRows, moveDistricts, moveTreeParams, moveZones, previewKey,
  restoreFromDate, retiredErrorKey, retiresOn, STRUCTURE_QUERY_KEYS, typeChoices, withoutCurrent, knownError, type ShownPreview,
} from '../src/features/structure/model';
import { resetTerms, setTerms, termFor } from '../src/i18n/terms';
import { formatDateTime } from '../src/lib/format';

const TODAY = '2026-12-24';

class ApiError extends Error {
  constructor(public status: number, public code: string, message: string, public fields?: Record<string, string[]>, public details?: unknown) {
    super(message);
  }
}

const church = (id: number, name: string, extra: Record<string, unknown> = {}) => ({
  id, district_id: 10, district: 'Makerere', zone_id: 1, zone: 'Central', name, type: 'organised', type_name: 'Organized church', sort: 0,
  location: null, contact_name: null, contact_phone: null, contact_email: null, retired_on: null, active: true, pending_move: null, ...extra,
});
const district = (id: number, name: string, churches: ReturnType<typeof church>[], extra: Record<string, unknown> = {}) => ({
  id, zone_id: 1, zone: 'Central', name, type: null, type_name: null, retired_on: null, status: 'active' as const, pending_move: null, churches, ...extra,
});
const zone = (id: number, name: string, districts: ReturnType<typeof district>[], extra: Record<string, unknown> = {}) => ({
  id, code: name.slice(0, 2).toUpperCase(), name, type: 'zone' as const, sort: id, retired_on: null, status: 'active' as const, districts, ...extra,
});
const tree = (zones: ReturnType<typeof zone>[]) => ({
  on: TODAY, zones, unplaced: { districts: [], churches: [] }, warnings: [], counts: { zones: zones.length, stations: 0, districts: 0, churches: 0 },
}) as unknown as StructureTree;

const full = tree([
  zone(1, 'Central', [district(10, 'Makerere', [church(100, 'Kasubi')]), district(11, 'Mengo', [])]),
  zone(2, 'Kampala', [district(12, 'Rubaga', [])]),
]);

describe('B1: move targets come from an unfiltered tree', () => {
  it('asks for no search, no retired items, on the chosen date', () => {
    expect(moveTreeParams('2027-01-05')).toEqual({ includeRetired: false, search: '', on: '2027-01-05' });
    expect(moveTreeParams('')).toEqual({ includeRetired: false, search: '' });
    expect(moveTreeParams('2027-1-5')).toEqual({ includeRetired: false, search: '' });
  });

  it('lists every target of the unfiltered tree even when the console searched for a church (the filtered tree would leave one zone)', () => {
    const searched = tree([zone(1, 'Central', [district(10, 'Makerere', [church(100, 'Kasubi')])])]);
    expect(moveZones(searched).map((z) => z.name)).toEqual(['Central']);
    expect(moveDistricts(searched, 1).map((d) => d.name)).toEqual(['Makerere']);
    expect(moveZones(full).map((z) => z.name)).toEqual(['Central', 'Kampala']);
    expect(moveDistricts(full, 1).map((d) => d.name)).toEqual(['Makerere', 'Mengo']);
    expect(moveZones(undefined)).toEqual([]);
  });
});

describe('S1: the current parent stays while a move is pending', () => {
  const options = [{ id: 10, name: 'Makerere' }, { id: 11, name: 'Mengo' }];
  it('leaves the current parent out when nothing is pending', () => {
    expect(withoutCurrent(options, 10, false).map((o) => o.id)).toEqual([11]);
  });
  it('keeps it while a move is pending, so choosing it cancels the move (L67)', () => {
    expect(withoutCurrent(options, 10, true).map((o) => o.id)).toEqual([10, 11]);
  });
  it('filters nothing when the item has no such parent', () => {
    expect(withoutCurrent(options, undefined, false)).toEqual(options);
    expect(withoutCurrent(options, null, false)).toEqual(options);
  });
});

describe('S2: a future retired_on is not retired yet', () => {
  it('compares with today in the conference time zone', () => {
    expect(isRetired({ retired_on: '2026-12-23' }, TODAY)).toBe(true);
    expect(isRetired({ retired_on: TODAY }, TODAY)).toBe(true);
    expect(isRetired({ retired_on: '2026-12-25' }, TODAY)).toBe(false);
    expect(isRetired({ retired_on: null }, TODAY)).toBe(false);
    expect(retiresOn({ retired_on: '2026-12-25' }, TODAY)).toBe('2026-12-25');
    expect(retiresOn({ retired_on: TODAY }, TODAY)).toBeNull();
    expect(retiresOn({}, TODAY)).toBeNull();
  });

  const soon = tree([zone(1, 'Central', [
    district(10, 'Makerere', [church(100, 'Leaving', { retired_on: '2027-02-01' }), church(101, 'Gone', { retired_on: '2026-06-01' })], { retired_on: '2027-03-01' }),
  ], { retired_on: '2027-04-01' })]);

  it('keeps the item usable in the tree rows and shows when it retires', () => {
    const rows = flattenTree(soon, new Set(['zone:1', 'district:10']), false, TODAY);
    expect(rows.map((r) => [r.name, r.retired, r.retiresOn])).toEqual([
      ['Central', false, '2027-04-01'], ['Makerere', false, '2027-03-01'], ['Leaving', false, '2027-02-01'], ['Gone', true, null],
    ]);
    expect(levelRows(soon, { kind: 'district', id: 10 }, TODAY).map((r) => r.retired)).toEqual([false, true]);
  });

  it('does not offer an item that retires later as a move target, because the API refuses such a parent (L83)', () => {
    expect(moveZones(soon)).toEqual([]);
    expect(moveDistricts(soon, 1)).toEqual([]);
  });

  it('withoutRetired leaves out only what is retired today or earlier', () => {
    const zones: OrgZone[] = [
      { id: 1, code: 'A', name: 'Retired zone', retired_on: '2026-01-01', districts: [{ id: 9, name: 'In retired zone' }] },
      { id: 2, code: 'B', name: 'Live zone', retired_on: '2027-06-01', districts: [
        { id: 10, name: 'Old', retired_on: '2026-12-24' }, { id: 11, name: 'Leaving', retired_on: '2027-01-01' }, { id: 12, name: 'Plain' },
      ] },
    ];
    const out = withoutRetired(zones, TODAY);
    expect(out.map((z) => z.name)).toEqual(['Live zone']);
    expect(out[0].districts.map((d) => d.name)).toEqual(['Leaving', 'Plain']);
  });
});

describe('S3: structure changes refresh the terms', () => {
  it('invalidates config and no dead key', () => {
    expect(STRUCTURE_QUERY_KEYS).toContain('config');
    expect(STRUCTURE_QUERY_KEYS).toContain('directory-org');
    expect(STRUCTURE_QUERY_KEYS).toContain('churches');
    expect(STRUCTURE_QUERY_KEYS as readonly string[]).not.toContain('church-types');
  });
});

describe('S4: a type shows its term first, the API name second', () => {
  afterEach(() => resetTerms());
  it('uses the active language term, then the English term, then the name the API sent', () => {
    expect(termFor('lg', 'church_type.company', undefined, 'Company')).toBe('Company');
    setTerms('en', { 'church_type.company': 'Company (en)' });
    setTerms('lg', { 'church_type.company': 'Ekibiina' });
    expect(termFor('lg', 'church_type.company', undefined, 'Company')).toBe('Ekibiina');
    expect(termFor('en', 'church_type.company', undefined, 'Company')).toBe('Company (en)');
    expect(termFor('lg', 'church_type.new_kind', undefined, 'New kind')).toBe('New kind');
  });
});

describe('type choices on the churches screen', () => {
  const types = [
    { key: 'organised', name: 'Organized church', retired_on: null },
    { key: 'branch', name: 'Branch', retired_on: '2027-01-01' },
    { key: 'mission', name: 'Mission', retired_on: '2026-09-01' },
  ];
  it('offers listed and soon-to-retire types for a new church, never a retired one', () => {
    expect(typeChoices(types, null, TODAY).map((o) => o.value)).toEqual(['organised', 'branch']);
  });
  it('keeps the church\'s own retired type so an edit does not lose it', () => {
    expect(typeChoices(types, 'mission', TODAY).map((o) => o.value)).toEqual(['organised', 'branch', 'mission']);
  });
});

describe('L59: the preview gates Confirm', () => {
  const ok = (): MovePreview => ({
    item: { kind: 'church', id: 100, name: 'Kasubi' }, from: { id: 10, name: 'Makerere' }, to: { id: 11, name: 'Mengo' },
    from_date: TODAY, min_date: '2026-10-02', suggested_date: TODAY, allowed: true, refusal: null, applies: 'now',
    moves: { drafts: { count: 0, items: [] } }, stays: { sent: { count: 0, items: [] }, earlier_drafts: { count: 0, items: [] } },
    blocked_by: [], postings: [],
  });
  const shown: ShownPreview<MovePreview> = { key: previewKey(11, TODAY), preview: ok() };

  it('Confirm is on for the target and date the preview was asked for', () => {
    expect(activePreview(shown, 11, TODAY)).toBe(shown.preview);
    expect(canConfirmMoveFor(shown, 11, TODAY, false)).toBe(true);
  });
  it('changing the target clears the preview and disables Confirm', () => {
    expect(activePreview(shown, 12, TODAY)).toBeNull();
    expect(canConfirmMoveFor(shown, 12, TODAY, false)).toBe(false);
  });
  it('changing the date clears the preview and disables Confirm', () => {
    expect(activePreview(shown, 11, '2026-12-25')).toBeNull();
    expect(canConfirmMoveFor(shown, 11, '2026-12-25', false)).toBe(false);
  });
  it('clearing the preview after a failed confirm disables Confirm until a new preview', () => {
    expect(canConfirmMoveFor(null, 11, TODAY, false)).toBe(false);
  });
  it('a refused or busy preview never confirms', () => {
    expect(canConfirmMoveFor({ key: shown.key, preview: { ...ok(), allowed: false, refusal: 'same_parent' } }, 11, TODAY, false)).toBe(false);
    expect(canConfirmMoveFor(shown, 11, TODAY, true)).toBe(false);
  });
  it('no target (null) never matches a stored preview', () => {
    expect(activePreview(shown, null, TODAY)).toBeNull();
  });
});

describe('S5: restore', () => {
  it('sends no date when the box is empty and the typed date otherwise', () => {
    expect(restoreFromDate('')).toBeUndefined();
    expect(restoreFromDate('2026-12-30')).toBe('2026-12-30');
  });
});

describe('S8: retired-item refusals read as sentences', () => {
  it('maps the three codes to structure.err keys on every screen', () => {
    for (const code of ['item_retired', 'subject_retired', 'post_retired']) {
      expect(retiredErrorKey(new ApiError(422, code, 'x'))).toBe(`structure.err.${code}`);
      expect(knownError(new ApiError(422, code, 'x'))).toBe(code);
    }
    expect(retiredErrorKey(new ApiError(422, 'validation_failed', 'x'))).toBeNull();
    expect(retiredErrorKey(new Error('boom'))).toBeNull();
  });

  const read = (f: string) => JSON.parse(readFileSync(resolve(__dirname, `../src/i18n/${f}.json`), 'utf8')) as { structure: { err: Record<string, string> } & Record<string, unknown>; auth: Record<string, string> };
  it.each(['en', 'lg'])('has the sentences, a neutral fallback and the position labels in %s', (f) => {
    const j = read(f);
    for (const k of ['subject_retired', 'post_retired', 'item_retired']) expect(j.structure.err[k]).toBeTruthy();
    expect(j.structure.err.refused).toBe('This change is refused.');
    expect(j.auth.position_church_treasurer).toBe('Church Treasurer');
    expect(j.auth.position_assistant_treasurer).toBe('Assistant Treasurer');
  });
  it.each(['en', 'lg'])('never says "the API" in the structure texts of %s', (f) => {
    expect(JSON.stringify(read(f).structure)).not.toMatch(/\bAPI\b/);
  });
});

describe('history date-times', () => {
  it('shows the time in the conference zone', () => {
    expect(formatDateTime('2026-12-10T22:30:00Z', 'en', 'Africa/Kampala')).toContain('01:30');
    expect(formatDateTime('2026-12-10T22:30:00Z', 'en', 'UTC')).toContain('22:30');
    expect(formatDateTime('2026-12-10T22:30:00Z', 'en', 'Not/AZone')).not.toBe('');
  });
});
