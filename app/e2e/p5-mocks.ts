/** Mock API answers shaped like API_CONTRACT.md "Phase 5" (builder screenshots and interaction checks; no backend needed). */
import type { Page } from '@playwright/test';

import { paperModel } from './p4-mocks';

export const API = 'http://api.test/api/v1';

const L = (en: string, lg?: string) => (lg ? { en, lg } : { en });

export const DRAFT_DEF = {
  schema_version: 2,
  key: 'youth_q',
  title: L('Youth Ministries quarterly report', 'Alipoota y’abavubuka'),
  cycle: 'quarterly',
  subject_level: 'district',
  entry_mode: 'district',
  owner_department: 'youth_ministries',
  print: { paper: 'A4', orientation: 'portrait' },
  checks: [{ id: 'baptisms_vs_members', severity: 'warning', expr: '$baptisms > $members', message: L('Baptisms are more than members') }],
  sections: [
    {
      key: 'general', letter: 'A', title: L('General', 'Ebikulu'), layout: 'fields',
      fields: [
        { key: 'members', type: 'integer', label: L('Youth members at end of quarter', 'Abavubuka'), required: true, min: 0 },
        { key: 'baptisms', type: 'integer', label: L('Baptisms this quarter'), required: true, min: 0 },
        { key: 'new_clubs', type: 'integer', label: L('New clubs started'), min: 0 },
        { key: 'ratio', type: 'calculated', label: L('Baptisms per 100 members'), calc: 'pct($baptisms, $members)', decimals: 1 },
        { key: 'camp', type: 'yes_no', label: L('Held a camp this quarter'), required: true },
        { key: 'note', type: 'long_text', label: L('Highlights of the quarter') },
      ],
    },
    {
      key: 'clubs', letter: 'B', title: L('Clubs by type'), layout: 'matrix',
      rows: [{ key: 'adventurers', label: L('Adventurers') }, { key: 'pathfinders', label: L('Pathfinders') }, { key: 'ambassadors', label: L('Ambassadors') }],
      columns: [{ key: 'clubs', type: 'integer', label: L('Clubs'), total: 'sum' }, { key: 'members', type: 'integer', label: L('Members'), total: 'sum' }],
    },
    {
      key: 'churches', letter: 'C', title: L('By church'), layout: 'church_table',
      columns: [{ key: 'youth', type: 'integer', label: L('Youth'), total: 'sum' }, { key: 'visits', type: 'integer', label: L('Visits'), total: 'sum' }],
    },
    { key: 'signoff', title: L('Sign-off'), layout: 'sign_off', entries: [{ role: 'submitter', label: L('Submitted by') }] },
  ],
};

export const UNITS = [
  { id: 1, key: 'youth_ministries', name: 'Youth Ministries', members: 3, kind: 'department' },
  { id: 2, key: 'health_ministries', name: 'Health Ministries', members: 2, kind: 'department' },
  { id: 3, key: 'president_office', name: 'Office of the President', members: 1, kind: 'office' },
  { id: 4, key: 'secretary_office', name: 'Office of the Executive Secretary', members: 1, kind: 'office' },
  { id: 5, key: 'treasury_office', name: 'Office of the Treasurer', members: 2, kind: 'office' },
];

const ROWS = (u: string, section: string | null = null) => ({ unit_key: u, unit: UNITS.find((x) => x.key === u)?.name, audience: 'unit', section_key: section });

export const DETAIL = {
  key: 'youth_q', name: 'Youth Ministries quarterly report', cycle: 'quarterly', subject_level: 'district', department: 'Youth Ministries', department_key: 'youth_ministries',
  status: 'draft', published_version: null, published_at: null, draft_version: 1, can_publish: false, state: 'draft', draft_state: 'draft', retired_from: null, open_request_id: 7, approval: null,
  published: null,
  draft: { version: 1, definition: DRAFT_DEF, updated_at: '2026-12-25T08:00:00Z', state: 'draft', checksum: 'abc', submitted_at: null, submitted_by: null, request_id: 7, staged_settings: null },
  applies_to: null,
  versions: [], approvals: [], retired: null, home_stats: [],
  audiences: { owner: { key: 'youth_ministries', name: 'Youth Ministries' }, recipients: [ROWS('president_office'), ROWS('secretary_office', 'clubs')], viewers: [ROWS('treasury_office')] },
  requests: [{
    id: 7, kind: 'new', status: 'building', unit: { key: 'youth_ministries', name: 'Youth Ministries', kind: 'department' }, form: null, title: 'Quarterly youth report', details: 'Paper form attached',
    requested_by: { id: 5, name: 'Dir. Mukasa' }, created_at: '2026-12-20T08:00:00Z', decided_by: null, decided_at: null, decision_note: null, files: [], version: null,
  }, {
    id: 8, kind: 'settings', status: 'open', unit: { key: 'youth_ministries', name: 'Youth Ministries', kind: 'department' }, form: { key: 'youth_q', name: 'Youth' }, title: 'Let Treasury see the figures', details: '',
    requested_by: { id: 5, name: 'Dir. Mukasa' }, created_at: '2026-12-22T08:00:00Z', decided_by: null, decided_at: null, decision_note: null, files: [], version: null,
  }],
};

export const SUMMARY = (({ key, name, cycle, subject_level, department, department_key, status, published_version, published_at, draft_version, can_publish, state, draft_state, retired_from, open_request_id, approval }) =>
  ({ key, name, cycle, subject_level, department, department_key, status, published_version, published_at, draft_version, can_publish, state, draft_state, retired_from, open_request_id, approval }))(DETAIL);

/** Registers the builder endpoints on top of the p2 `mockApi` (later routes win). */
export async function mockBuilder(page: Page, opts: { onPaper?: () => void } = {}): Promise<void> {
  await page.route(`${API}/**`, async (route) => {
    const req = route.request();
    const cors = { 'access-control-allow-origin': '*', 'access-control-allow-headers': '*', 'access-control-allow-methods': '*' };
    const p = new URL(req.url()).pathname.replace('/api/v1/', '');
    const json = (body: unknown, status = 200) => route.fulfill({ status, headers: cors, contentType: 'application/json', body: JSON.stringify(body) });
    if (req.method() === 'OPTIONS') return route.fulfill({ status: 204, headers: cors });
    if (p === 'design/forms') return json({ data: [SUMMARY] });
    if (p === 'design/forms/youth_q' && req.method() === 'GET') return json(DETAIL);
    if (p === 'design/forms/youth_q/draft' && req.method() === 'PUT') {
      const body = JSON.parse(req.postData() ?? '{}');
      return json({ version: 1, state: 'draft', checksum: 'def', saved_at: '2026-12-25T09:00:00Z', issues: [{ path: 'sections[0].fields[0].label.lg', code: 'missing_translation', message: 'No Luganda text', severity: 'warning', meta: { locale: 'lg' } }], echo: body.definition?.key });
    }
    if (p === 'design/forms/youth_q/paper-preview') { opts.onPaper?.(); return json({ paper: { ...paperModel({ rows: 6 }), sample: true, title: 'YOUTH MINISTRIES QUARTERLY REPORT', form: { key: 'youth_q', version: 1, entry_mode: 'district' }, qr: null } }); }
    if (p === 'admin/departments') return json({ data: UNITS });
    if (p === 'admin/forms/youth_q/audiences') return json({ ...DETAIL.audiences, staged: null });
    if (p === 'design/formula/test') return json({ value: 12.5, error: null });
    return route.fallback();
  });
}
