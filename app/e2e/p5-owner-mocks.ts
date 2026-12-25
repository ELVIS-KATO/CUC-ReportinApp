/** Mock API answers for the phase 5 owner and admin screens (API_CONTRACT.md "Phase 5"; no backend needed). */
import { DETAIL, DRAFT_DEF, SUMMARY, UNITS } from './p5-mocks';

const L = (en: string, lg?: string) => (lg ? { en, lg } : { en });
const unit = { key: 'youth_ministries', name: 'Youth Ministries', kind: 'department' };
const director = { id: 5, name: 'Dir. Mukasa' };

export const APPROVAL = {
  id: 3, version: 2, checksum: 'abc', decision: 'approved', applies_to_current_period: true, note: 'Looks right. Please start this quarter.',
  decided_by: director, unit, decided_at: '2026-12-24T14:20:00+03:00', current: true,
};

export const REQUEST_NEW = {
  id: 7, kind: 'new', status: 'in_review', unit, form: null, title: 'Quarterly youth report', details: 'The paper form for the Youth Ministries quarterly report. Scans of both pages are attached.',
  requested_by: director, created_at: '2026-12-20T08:00:00+03:00', decided_by: null, decided_at: null, decision_note: null,
  files: [
    { id: 1, name: 'youth-report-page-1.jpg', mime: 'image/jpeg', size: 812_000, uploaded_by: director, uploaded_at: '2026-12-20T08:05:00+03:00' },
    { id: 2, name: 'youth-report-page-2.pdf', mime: 'application/pdf', size: 1_900_000, uploaded_by: director, uploaded_at: '2026-12-20T08:06:00+03:00' },
  ],
  version: { version: 2, state: 'in_review' },
};

export const REQUEST_OPEN = {
  id: 9, kind: 'change', status: 'open', unit, form: { key: 'youth_q', name: 'Youth Ministries quarterly report' }, title: 'Add a camps section', details: 'We now report camps every quarter.',
  requested_by: director, created_at: '2026-12-23T09:00:00+03:00', decided_by: null, decided_at: null, decision_note: null, files: [], version: null,
};

export const REQUEST_DECLINED = {
  id: 5, kind: 'retire', status: 'declined', unit, form: { key: 'old_form', name: 'Old youth sheet' }, title: 'Retire the old youth sheet', details: '',
  requested_by: director, created_at: '2026-11-02T09:00:00+03:00', decided_by: { id: 1, name: 'Ivy Admin' }, decided_at: '2026-11-03T09:00:00+03:00', decision_note: 'Still used by two zones until March.', files: [], version: null,
};

const inReview = { ...DETAIL, status: 'published', published_version: 1, published_at: '2026-09-01T00:00:00Z', state: 'in_review', draft_state: 'in_review', can_publish: true, approval: { decision: 'approved', at: '2026-12-24T14:20:00+03:00', by_unit: unit, current: true } };

export const DETAIL_IN_REVIEW = {
  ...inReview,
  published: { version: 1, published_at: '2026-09-01T00:00:00Z', definition: { ...DRAFT_DEF, sections: DRAFT_DEF.sections.slice(0, 2) } },
  draft: { version: 2, definition: DRAFT_DEF, updated_at: '2026-12-24T08:00:00Z', state: 'in_review', checksum: 'abc', submitted_at: '2026-12-23T10:00:00+03:00', submitted_by: { id: 1, name: 'Ivy Admin' }, request_id: 7, staged_settings: null },
  versions: [
    { version: 2, state: 'in_review', checksum: 'abcdef0123456789abcdef0123456789', published_at: null, applies_from: null, cycle: 'quarterly', subject_level: 'district', created_by: { id: 1, name: 'Ivy Admin' }, submitted_at: '2026-12-23T10:00:00+03:00', submitted_by: { id: 1, name: 'Ivy Admin' }, request_id: 7 },
    { version: 1, state: 'published', checksum: '0123456789abcdef0123456789abcdef', published_at: '2026-09-01T00:00:00Z', applies_from: null, cycle: 'quarterly', subject_level: 'district', created_by: { id: 1, name: 'Ivy Admin' }, submitted_at: null, submitted_by: null, request_id: null },
  ],
  approvals: [APPROVAL, { ...APPROVAL, id: 2, decision: 'changes_requested', applies_to_current_period: false, note: 'Please add the camps question.', decided_at: '2026-12-22T11:00:00+03:00', current: false, version: 2 }],
  requests: [REQUEST_NEW, REQUEST_OPEN],
  home_stats: [
    { id: 1, field_key: 'general.members', kind: 'kpi', label: L('Youth members', 'Abavubuka'), total: 'latest', sort: 1, active: true },
    { id: 2, field_key: 'general.baptisms', kind: 'line', label: L('Baptisms over the year'), total: 'sum', sort: 2, active: true },
    { id: 3, field_key: 'churches.youth', kind: 'bars_zone', label: L('Youth by zone'), total: 'sum', sort: 3, active: true },
  ],
};

export const SUMMARIES = [
  { ...SUMMARY, key: 'youth_q', state: 'in_review', published_version: 1, draft_version: 2, can_publish: true, approval: { decision: 'approved', at: '2026-12-24T14:20:00+03:00', by_unit: unit, current: true } },
  { ...SUMMARY, key: 'health_m', name: 'Health Ministries monthly report', cycle: 'monthly', department: 'Health Ministries', department_key: 'health_ministries', state: 'draft', published_version: null, draft_version: 1, approval: null },
  { ...SUMMARY, key: 'church_monthly', name: 'Monthly Report to the Office of the CUC President', cycle: 'monthly', department: 'Office of the President', department_key: 'president_office', state: 'published', published_version: 4, draft_version: null, approval: null },
  { ...SUMMARY, key: 'old_form', name: 'Old youth sheet', cycle: 'quarterly', state: 'retired', published_version: 2, draft_version: null, approval: null },
];

export const IMPACT = {
  first_version: false,
  current_period: { id: 11, label: 'Q4 2026', starts_on: '2026-10-01' },
  next_period: { id: 12, label: 'Q1 2027', starts_on: '2027-01-01' },
  choices: {
    next_period: { drafts_moved: 0, drafts_stay: 14, reports_unchanged: 9 },
    current_period: { drafts_moved: 14, returned_stay: 2, reports_unchanged: 9 },
  },
};

export const HOME_CARDS = [
  { id: 1, form_key: 'youth_q', field_key: 'general.members', kind: 'kpi', label: 'Youth members', total: 'latest', value: 4820, previous: 4610, period: { id: 11, label: 'Q4 2026' }, unit: null, series: [], by: [], sample: true },
  { id: 2, form_key: 'youth_q', field_key: 'general.baptisms', kind: 'line', label: 'Baptisms over the year', total: 'sum', value: null, previous: null, period: null, unit: null, series: [{ label: 'Q1', value: 120 }, { label: 'Q2', value: 150 }, { label: 'Q3', value: 140 }, { label: 'Q4', value: 190 }], by: [], sample: true },
  { id: 3, form_key: 'youth_q', field_key: 'churches.youth', kind: 'bars_zone', label: 'Youth by zone', total: 'sum', value: null, previous: null, period: { id: 11, label: 'Q4 2026' }, unit: null, series: [], by: [{ name: 'Central', value: 1400 }, { name: 'North', value: 980 }, { name: 'South', value: 1210 }, { name: 'East', value: 1230 }], sample: true },
  { id: 4, form_key: 'youth_q', field_key: 'general.members', kind: 'donut', label: 'Members by zone', total: 'latest', value: null, previous: null, period: { id: 11, label: 'Q4 2026' }, unit: null, series: [], by: [{ name: 'Central', value: 1400 }, { name: 'North', value: 980 }, { name: 'South', value: 1210 }, { name: 'East', value: 1230 }], sample: true },
];

export const REVIEWS = [
  { version_id: 21, form: { key: 'youth_q', name: 'Youth Ministries quarterly report' }, version: 2, state: 'in_review', checksum: 'abc', submitted_at: '2026-12-23T10:00:00+03:00', submitted_by: { id: 1, name: 'Ivy Admin' }, request: { id: 7, kind: 'new', title: 'Quarterly youth report' }, approval: null },
];

const previous = { ...DRAFT_DEF, sections: DRAFT_DEF.sections.slice(0, 2) };

export const REVIEW = {
  form: SUMMARIES[0],
  version: { version: 2, state: 'in_review', checksum: 'abc', published_at: null, applies_from: null, cycle: 'quarterly', subject_level: 'district', created_by: { id: 1, name: 'Ivy Admin' }, submitted_at: '2026-12-23T10:00:00+03:00', submitted_by: { id: 1, name: 'Ivy Admin' }, request_id: 7 },
  definition: DRAFT_DEF,
  previous_definition: previous,
  diff: [
    { path: 'sections[general].fields[members].label.en', kind: 'changed', before: 'Members', after: 'Youth members at end of quarter' },
    { path: 'sections[general].fields[camp]', kind: 'added', before: null, after: { key: 'camp', type: 'yes_no' } },
    { path: 'sections[churches]', kind: 'added', before: null, after: { key: 'churches', layout: 'church_table' } },
    { path: 'sections[clubs].columns[clubs].total', kind: 'removed', before: 'sum', after: null },
  ],
  impact: IMPACT,
  audiences: DETAIL.audiences,
  staged_settings: null,
  home_stats: DETAIL_IN_REVIEW.home_stats,
  home_cards: HOME_CARDS.slice(0, 3),
  request: REQUEST_NEW,
  approvals: [],
};

export const AUDIT = [
  { id: 91, action: 'form.review.approve', subject_type: 'form_version', subject_id: '21', created_at: '2026-12-24 14:20:11', user: { name: 'Dir. Mukasa' }, meta: { version: 2, checksum: 'abcdef0123456789', applies_to_current_period: true, note: 'Looks right. Please start this quarter.', before: { state: 'in_review', approval: null }, after: { state: 'in_review', approval: 'approved' } } },
  { id: 90, action: 'form.draft.save', subject_type: 'form', subject_id: '14', created_at: '2026-12-23 09:41:02', user: { name: 'Ivy Admin' }, meta: { version: 2, seq: 6, changes: [{ path: 'sections[general].fields[members].label.en', kind: 'changed', before: 'Members', after: 'Youth members at end of quarter' }, { path: 'sections[general].fields[camp]', kind: 'added', before: null, after: 'Held a camp this quarter' }] } },
  { id: 89, action: 'form.retire', subject_type: 'form', subject_id: '9', created_at: '2026-12-20 10:00:00', user: { name: 'Ivy Admin' }, meta: { request_id: 5, before: { status: 'published', retired_from: null }, after: { status: 'retired', retired_from: '2027-01-01' } } },
  { id: 88, action: 'user.login', subject_type: null, subject_id: null, created_at: '2026-12-20 08:00:00', user: { name: 'Ivy Admin' }, meta: null },
];

export const UNIT_LIST = UNITS;
