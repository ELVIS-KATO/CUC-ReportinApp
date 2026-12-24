import type { Page } from '@playwright/test';

import { API } from './p3-mocks';

/** A paper model in the shape of API_CONTRACT.md "Phase 4" (mocked: no database). Two pages long, with a continued table. */
export function paperModel(opts: { orientation?: 'portrait' | 'landscape'; revision?: number; latest?: number; rows?: number } = {}) {
  const landscape = opts.orientation === 'landscape';
  const rows = Array.from({ length: opts.rows ?? 34 }, (_, i) => ({
    kind: 'data',
    cells: [{ kind: 'value', text: String(i + 1) }, { kind: 'value', text: `Reporting indicator number ${i + 1}` }, i % 5 === 4 ? { kind: 'dotted', text: null } : { kind: 'value', text: String((i + 1) * 3) }],
  }));
  return {
    model: 1,
    locale: 'en',
    form: { key: 'district_monthly', version: 3, entry_mode: 'district' },
    submission: { id: 812, status: 'submitted', revision: opts.revision ?? 2, latest_revision: opts.latest ?? 2 },
    page: { size: 'A4', orientation: landscape ? 'landscape' : 'portrait', font_pt: 10, margins_mm: { top: 18, right: 14, bottom: 18, left: 14 }, width_mm: landscape ? 297 : 210, height_mm: landscape ? 210 : 297 },
    letterhead: { conference: 'Central Uganda Conference', lines: ['P.O. Box 22, Kampala', 'info@example.org'], logo_url: null, office_use_label: 'FOR CUC OFFICE USE' },
    title: "MONTHLY DISTRICT LEADER'S REPORT",
    subtitle: null,
    title_block: [{ label: 'DISTRICT', value: 'Makerere' }, { label: 'MONTH / YEAR', value: 'November 2026' }, { label: 'DISTRICT LEADER', value: null }],
    meta: { period: 'November 2026', subject: 'Makerere', subject_level: 'district', submitted_by: 'Paul Pastor', submitted_at: '2026-11-30T14:05:00+03:00', received_at: null },
    blocks: [
      { kind: 'section_title', section: 'a', letter: 'A', title: 'GENERAL INFORMATION', instructions: null, page_break_before: false, keep_together: true, review_panel: false, caption: false },
      { kind: 'lines', section: 'a', items: [
        { no: '1', label: 'Number of organised churches', value: '12' },
        { no: '2', label: 'Membership at the end of the month', value: null },
        { no: null, label: 'OTHER', value: null, heading: true },
        { no: '3', label: 'Companies', value: '4' },
      ] },
      { kind: 'section_title', section: 'b', letter: 'B', title: 'PASTORAL MINISTRY AND CHURCH VISITATION', instructions: 'Report each figure for the month.', page_break_before: false, keep_together: false, review_panel: false, caption: false },
      { kind: 'table', section: 'b', repeat_header: true,
        columns: [{ key: '_no', label: 'No.', width: 0.5, align: 'center' }, { key: '_label', label: 'Reporting Indicator', width: 4, align: 'left' }, { key: 'value', label: 'Number', width: 1, align: 'right' }],
        header_rows: [[{ text: 'No.', colspan: 1, rowspan: 1 }, { text: 'Reporting Indicator', colspan: 1, rowspan: 1 }, { text: 'Number', colspan: 1, rowspan: 1 }]],
        rows: [...rows, { kind: 'heading', cells: [{ kind: 'heading', text: 'Hospital visits', colspan: 3 }] }, { kind: 'dotted', cells: [{ kind: 'value', text: '35' }, { kind: 'dotted', text: null }, { kind: 'dotted', text: null }] }],
        totals: { cells: [{ kind: 'heading', text: 'TOTAL', colspan: 2 }, { kind: 'calc', text: '1,785' }] } },
      { kind: 'section_title', section: 'j', letter: 'J', title: 'KEY ACHIEVEMENTS', instructions: null, page_break_before: false, keep_together: false, review_panel: false, caption: false },
      { kind: 'narrative', section: 'j', label: 'Key achievements during the month', text: 'Two baptisms at Kasubi.', lines: 6 },
      { kind: 'section_title', section: 'n', letter: 'N', title: 'CERTIFICATION', instructions: null, page_break_before: false, keep_together: true, review_panel: false, caption: false },
      { kind: 'note', section: 'n', text: 'I declare that the information above is correct.' },
      { kind: 'sign_off', section: 'n', entries: [{ role: 'submitter', label: 'District leader', name: 'Paul Pastor', at: '2026-11-30T14:05:00+03:00' }, { role: 'receiver', label: 'Received by', name: null, at: null }] },
    ],
    footer: { reference_no: 'CUC/DM/2026/00042', version: opts.revision ?? 2, verify: { code: 'q8Zt3kLm0aB7xYc2Vd9eWf4gHi5jKl6M', path: '/v/q8Zt3kLm0aB7xYc2Vd9eWf4gHi5jKl6M' }, edited: { count: 1, at: '2026-12-02T09:10:00+03:00', by: 'Paul Pastor' }, text: 'Central Uganda Conference — reporting system' },
    warnings: [{ id: 'zero_not_allowed.a.a_members', message: 'Members is 0. Check the figure; acknowledge it if 0 is right.', note: 'New district' }],
  };
}

const SUBMISSION = {
  id: 812, reference_no: 'CUC/DM/2026/00042', form: { key: 'district_monthly', title: "Monthly District Leader's Report" }, form_key: 'district_monthly',
  period: { id: 5, label: 'November 2026', due_on: '2026-12-05' }, district: 'Makerere', district_id: 3, zone_id: 1, zone: 'Central', department: null,
  status: 'submitted', display_status: 'submitted', is_late: false, completeness_pct: 100, submitted_at: '2026-11-30T14:05:00+03:00', received_at: null, answers_version: 4,
  answers: { a: { a1: 12 } },
  definition: { key: 'district_monthly', schema_version: 2, sections: [{ key: 'a', id: 'A', title: 'GENERAL INFORMATION', layout: 'fields', fields: [{ key: 'a1', label: 'Number of organised churches', type: 'integer' }] }] },
  can: {}, receipts: [],
};

/** Registers the paper, report, verify and suggestions endpoints on top of `mockApi` (later routes win). */
export async function mockPaper(page: Page, opts: { orientation?: 'portrait' | 'landscape'; notLatest?: boolean; notAvailable?: boolean } = {}): Promise<void> {
  await page.route(`${API}/**`, async (route) => {
    const req = route.request();
    const cors = { 'access-control-allow-origin': '*', 'access-control-allow-headers': '*', 'access-control-allow-methods': '*' };
    const p = new URL(req.url()).pathname.replace('/api/v1/', '');
    const json = (status: number, body: unknown) => route.fulfill({ status, headers: cors, contentType: 'application/json', body: JSON.stringify(body) });
    if (req.method() === 'OPTIONS') return route.fulfill({ status: 204, headers: cors });
    if (p === 'submissions/812') return json(200, { submission: SUBMISSION });
    if (p === 'submissions/812/revisions') return json(200, { data: [] });
    if (p === 'submissions/812/paper') return json(200, { paper: paperModel({ orientation: opts.orientation }) });
    if (p.startsWith('verify/')) {
      if (opts.notAvailable) return json(404, { error: { code: 'not_available', message: 'This report is not available to you.' } });
      const latest = opts.notLatest ? 2 : 1;
      return json(200, {
        verify: { submission_id: 812, reference_no: 'CUC/DM/2026/00042', form: { key: 'district_monthly', name: "Monthly District Leader's Report" }, period: 'November 2026', subject: 'Makerere', revision: 1, latest_revision: latest, is_latest: !opts.notLatest, sent_at: '2026-11-30T14:05:00+03:00' },
        paper: paperModel({ orientation: opts.orientation, revision: 1, latest }),
      });
    }
    return route.fallback();
  });
}
