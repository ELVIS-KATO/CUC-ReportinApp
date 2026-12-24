import { CONFIG, USER } from './p2-mocks';

/** Mock API answers shaped like API_CONTRACT "Phase 2B: structure" (screenshot spec only). */
export const ADMIN = { ...USER, permissions: [...USER.permissions, 'structure.manage'] };
export { CONFIG };

const church = (id: number, name: string, d: { id: number; name: string }, z: { id: number; name: string }, extra: Record<string, unknown> = {}) => ({
  id, district_id: d.id, district: d.name, zone_id: z.id, zone: z.name, name, type: 'organised', type_name: 'Organized church', sort: id,
  location: 'Kampala', contact_name: 'A. Contact', contact_phone: '+256700000001', contact_email: 'church@example.test',
  retired_on: null, active: true, pending_move: null, ...extra,
});
const Z1 = { id: 1, name: 'Central Zone' };
const Z2 = { id: 2, name: 'Kampala Station' };
const D1 = { id: 10, name: 'Makerere' };
const D2 = { id: 11, name: 'Mengo' };
const D3 = { id: 12, name: 'Rubaga' };
const dist = (d: { id: number; name: string }, z: { id: number; name: string }, churches: unknown[], extra: Record<string, unknown> = {}) => ({
  id: d.id, zone_id: z.id, zone: z.name, name: d.name, type: null, type_name: null, retired_on: null, status: 'active', pending_move: null, churches, ...extra,
});

export const TREE = {
  on: '2026-12-24',
  zones: [
    { id: 1, code: 'CZ', name: 'Central Zone', type: 'zone', sort: 1, retired_on: null, status: 'active', districts: [
      dist(D1, Z1, [
        church(100, 'Kasubi Church', D1, Z1),
        church(101, 'Wandegeya Company', D1, Z1, { type: 'company', type_name: 'Company', pending_move: { district_id: 11, district: 'Mengo', from_date: '2027-01-05' } }),
        church(102, 'Old Mulago Branch', D1, Z1, { type: 'branch', type_name: 'Sabbath School branch', retired_on: '2026-06-30', active: false }),
      ]),
      dist(D2, Z1, [church(103, 'Mengo Central', D2, Z1, { retired_on: '2027-03-31' })]),
    ] },
    { id: 2, code: 'KS', name: 'Kampala Station', type: 'station', sort: 2, retired_on: null, status: 'active', districts: [dist(D3, Z2, [church(104, 'Rubaga Cathedral', D3, Z2)])] },
  ],
  unplaced: { districts: [], churches: [] },
  warnings: [],
  counts: { zones: 1, stations: 1, districts: 3, churches: 4 },
};

export const TYPES = [
  { id: 1, level: 'church', key: 'organised', name: 'Organized church', sort: 1, retired_on: null, in_use: 41 },
  { id: 2, level: 'church', key: 'company', name: 'Company', sort: 2, retired_on: null, in_use: 7 },
  { id: 3, level: 'church', key: 'branch', name: 'Sabbath School branch', sort: 3, retired_on: null, in_use: 12 },
  { id: 4, level: 'church', key: 'mission', name: 'Mission outpost', sort: 4, retired_on: '2026-09-01', in_use: 1 },
];

const ref = (id: number, form: string, label: string, subject: string, status: string, how?: string) => ({
  submission_id: id, form: { key: form, title: form }, period: { id: 12, label }, subject: { type: 'district', id: 10, name: subject }, status, ...(how ? { how } : {}),
});

export const MOVE_PREVIEW = {
  item: { kind: 'church', id: 100, name: 'Kasubi Church' }, from: { id: 10, name: 'Makerere' }, to: { id: 11, name: 'Mengo' },
  from_date: '2026-12-24', min_date: '2026-10-02', suggested_date: '2026-12-24', allowed: true, refusal: null, applies: 'now',
  moves: { drafts: { count: 2, items: [ref(90, 'Church monthly report', 'December 2026', 'Makerere', 'draft', 'row'), ref(91, 'Development form', 'Q4 2026', 'Makerere', 'draft', 'row')] } },
  stays: {
    sent: { count: 14, items: [ref(70, 'Church monthly report', 'November 2026', 'Makerere', 'submitted'), ref(71, 'Church monthly report', 'October 2026', 'Makerere', 'submitted')] },
    earlier_drafts: { count: 1, items: [ref(60, 'Church monthly report', 'September 2026', 'Makerere', 'draft')] },
  },
  blocked_by: [], postings: [{ posting_id: 5, user: 'J. Pastor', position: 'associate_pastor', code: 'church_outside_district' }], children: undefined,
};

export const HISTORY = {
  item: { id: 100, name: 'Kasubi Church' },
  placements: [
    { parent: { id: 10, name: 'Makerere' }, from_date: '2025-01-05', to_date: '2026-03-01' },
    { parent: { id: 11, name: 'Mengo' }, from_date: '2026-03-01', to_date: null },
  ],
  data: [
    { id: 3, action: 'church.update', at: '2026-12-10T08:15:00Z', by: { id: 2, name: 'R. Officer' }, before: { name: 'Kasubi', type: 'branch', type_name: 'Sabbath School branch' }, after: { name: 'Kasubi Church', type: 'organised', type_name: 'Organized church' }, from_date: null, retired_on: null },
    { id: 2, action: 'church.move', at: '2026-02-20T09:00:00Z', by: { id: 1, name: 'Ivy Admin' }, before: { district_id: 10, district: 'Makerere' }, after: { district_id: 11, district: 'Mengo' }, from_date: '2026-03-01', retired_on: null },
    { id: 1, action: 'church.create', at: '2025-01-05T07:00:00Z', by: { id: 1, name: 'Ivy Admin' }, before: null, after: { name: 'Kasubi', type: 'branch', type_name: 'Sabbath School branch', district_id: 10, district: 'Makerere' }, from_date: null, retired_on: null },
  ],
};

/** History of a church whose scheduled retirement was cancelled (L86). */
export const HISTORY_CANCELLED = {
  item: { id: 103, name: 'Mengo Central' },
  placements: [{ parent: { id: 11, name: 'Mengo' }, from_date: '2025-01-05', to_date: null }],
  data: [
    { id: 12, action: 'church.retire_cancelled', at: '2026-12-22T10:30:00Z', by: { id: 1, name: 'Ivy Admin' }, before: { retired_on: '2027-03-31' }, after: { retired_on: null }, from_date: null, retired_on: null },
    { id: 11, action: 'church.retire', at: '2026-12-01T09:00:00Z', by: { id: 1, name: 'Ivy Admin' }, before: { retired_on: null }, after: { retired_on: '2027-03-31' }, from_date: null, retired_on: '2027-03-31' },
    { id: 1, action: 'church.create', at: '2025-01-05T07:00:00Z', by: { id: 1, name: 'Ivy Admin' }, before: null, after: { name: 'Mengo Central', type: 'organised', type_name: 'Organized church', district_id: 11, district: 'Mengo' }, from_date: null, retired_on: null },
  ],
};

export const RETIRE_BLOCKED = {
  item: { kind: 'district', id: 10, name: 'Makerere' }, retired_on: '2026-12-24', min_date: '2026-10-02', suggested_date: '2026-12-24', allowed: true, refusal: null,
  blocked_by: [], active_children: { count: 2, items: [{ kind: 'church', id: 100, name: 'Kasubi Church' }, { kind: 'church', id: 101, name: 'Wandegeya Company' }] },
  drafts: { count: 0, items: [] },
};

export const TERM_EN = {
  'church_type.organised': 'Organized church', 'church_type.company': 'Company', 'church_type.branch': 'Sabbath School branch',
};

export const ORG = { zones: [
  { id: 1, code: 'CZ', name: 'Central Zone', type: 'zone', retired_on: null, status: 'active', districts: [{ id: 10, name: 'Makerere' }, { id: 11, name: 'Mengo' }] },
  { id: 2, code: 'KS', name: 'Kampala Station', type: 'station', retired_on: null, status: 'active', districts: [{ id: 12, name: 'Rubaga' }] },
] };

/** `meta.types` of `GET /churches` (every type of the conference by sort; a retired one is not offered for new choices). */
export const CHURCH_META = {
  types: {
    church: TYPES.map(({ key, name, retired_on }) => ({ key, name, retired_on })),
    district: [] as { key: string; name: string; retired_on: string | null }[],
  },
};

/** `GET /directory/registration`: only what is listed today; each district carries its churches. */
export const REGISTRATION = { conferences: [{ id: 1, name: 'Central Uganda Conference', zones: [
  { id: 1, code: 'CZ', name: 'Central Zone', type: 'zone', districts: [
    { id: 10, name: 'Makerere', churches: [{ id: 100, name: 'Kasubi Church' }, { id: 101, name: 'Wandegeya Company' }] },
    { id: 11, name: 'Mengo', churches: [{ id: 103, name: 'Mengo Central' }] },
  ] },
] }] };

/** A move that the preview refuses (a report already sent for a later period), for the refusal screenshot. */
export const MOVE_REFUSED = {
  ...MOVE_PREVIEW, to: { id: 12, name: 'Rubaga' }, allowed: false, refusal: 'date_too_early', min_date: '2027-01-02', suggested_date: '2027-01-02',
  moves: { drafts: { count: 0, items: [] } },
  blocked_by: [ref(80, 'Church monthly report', 'December 2026', 'Makerere', 'submitted', 'subject')],
};

/** Moving a church with a pending move back to its current district: the preview that cancels it (L67). */
export const MOVE_CANCEL = {
  ...MOVE_PREVIEW, item: { kind: 'church', id: 101, name: 'Wandegeya Company' }, from: { id: 10, name: 'Makerere' }, to: { id: 10, name: 'Makerere' },
  from_date: '2027-01-05', suggested_date: '2027-01-05', applies: 'on_date',
  moves: { drafts: { count: 0, items: [] } }, stays: { sent: { count: 0, items: [] }, earlier_drafts: { count: 0, items: [] } }, postings: [],
};

/** `GET /churches?district=10` rows (the register), with a church that retires later and one already retired. */
export const CHURCHES = [
  { id: 100, district_id: 10, district: 'Makerere', zone: 'Central Zone', zone_id: 1, name: 'Kasubi Church', type: 'organised', type_name: 'Organized church', active: true, retired_on: null, sort: 1 },
  { id: 101, district_id: 10, district: 'Makerere', zone: 'Central Zone', zone_id: 1, name: 'Wandegeya Company', type: 'company', type_name: 'Company', active: true, retired_on: '2027-03-31', sort: 2 },
  { id: 102, district_id: 10, district: 'Makerere', zone: 'Central Zone', zone_id: 1, name: 'Old Mulago Branch', type: 'branch', type_name: 'Sabbath School branch', active: false, retired_on: '2026-06-30', sort: 3 },
];
