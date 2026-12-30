import type { Page } from '@playwright/test';
import fs from 'node:fs';
import path from 'node:path';

import { USER } from './p2-mocks';
import { mockP6 } from './p6-mocks';
import { API, mockP8 } from './p8-mocks';

/**
 * Mocked API for phase 11 (API_CONTRACT "Phase 11"). The weekly definition is the backend's proposed
 * `church_weekly` file, expanded here the way a publish expands it, with made-up funds. All names and figures are
 * invented.
 */
export type P11Who = 'treasurer' | 'pastor' | 'et' | 'auditor' | 'it';

const CHURCH = { id: 1, name: 'Kasubi Church' };
const DISTRICT = { id: 3, name: 'Makerere District' };
const ZONE = { id: 1, name: 'Central Zone' };

const FUNDS = [
  { key: 'tithe', label: { en: 'Tithe' }, kind: 'trust' },
  { key: 'offering', label: { en: 'Offering' }, kind: 'trust' },
  { key: 'camp', label: { en: 'Camp Meeting' }, kind: 'trust' },
  { key: 'building', label: { en: 'Church Building' }, kind: 'local' },
];

type Obj = Record<string, unknown>;

function weeklyDefinition() {
  const file = path.resolve(__dirname, '../../api/database/forms/church_weekly.json');
  const def = JSON.parse(fs.readFileSync(file, 'utf-8')) as Obj & { sections: (Obj & { key: string; columns?: Obj[]; rows?: Obj[] })[] };
  const book = def.sections.find((s) => s.key === 'cash_book')!;
  const funds = [
    ...FUNDS.map((f) => ({ key: `fund_${f.key}`, label: f.label, type: 'currency', total: 'sum', fund: { key: f.key, kind: f.kind }, generated: true })),
    ...[1, 2].map((n) => ({ key: `local_${n}`, label: { en: `Local fund ${n}` }, type: 'currency', total: 'sum', local_slot: n, generated: true })),
  ];
  const sum = [...FUNDS.map((f) => `$fund_${f.key}`), '$local_1', '$local_2'].join(' + ');
  const own = book.columns!.filter((c) => c.key !== 'combined_lcb');
  const at = own.findIndex((c) => c.key === 'receipt_total') + 1;
  book.columns = [...own.slice(0, at), ...funds, ...own.slice(at)].map((c) => (c.key === 'receipt_total' ? { ...c, calc: sum } : c));
  const rem = def.sections.find((s) => s.key === 'remitted')!;
  const trust = FUNDS.filter((f) => f.kind === 'trust');
  rem.rows = [
    ...trust.map((f) => ({ key: `trust_${f.key}`, label: f.label, type: 'calculated', calc: `sumcol($cash_book.fund_${f.key})`, generated: true })),
    ...rem.rows!.map((r) => (r.key === 'total_remitted' ? { ...r, calc: trust.map((f) => `sumcol($cash_book.fund_${f.key})`).join(' + ') } : r)),
  ];
  const statement = def.sections.find((s) => s.key === 'statement')!;
  statement.rows = statement.rows!.map((r) => (r.key === 'received_week' ? { ...r, calc: 'sumcol($cash_book.fund_building) + sumcol($cash_book.local_1) + sumcol($cash_book.local_2)' } : r));
  return { ...def, title: def.title };
}

const GIVERS = [
  { id: 11, church_id: 1, name: 'Nakato Grace', gender: 'F' },
  { id: 12, church_id: 1, name: 'Okello Peter', gender: 'M' },
  { id: 13, church_id: 1, name: 'Nambi Ruth', gender: 'F' },
  { id: 14, church_id: 1, name: 'Ssali Joseph', gender: 'M' },
];

const row = (g: (typeof GIVERS)[number] | null, no: number, f: Record<string, number>) => ({
  giver: g ? { giver_id: g.id, name: g.name, gender: g.gender } : { loose: true },
  receipt_no: no,
  ...f,
  receipt_total: Object.values(f).reduce((a, b) => a + b, 0),
});

const ROWS = [
  row(GIVERS[0]!, 101, { fund_tithe: 250000, fund_offering: 30000, fund_building: 20000 }),
  row(GIVERS[1]!, 102, { fund_tithe: 180000, fund_camp: 15000 }),
  row(GIVERS[2]!, 103, { fund_tithe: 320000, fund_offering: 40000, local_1: 25000 }),
  row(null, 104, { fund_offering: 87000 }),
];

const ANSWERS = {
  cash_book: ROWS,
  participants: { participants: 3 },
  remitted: { trust_tithe: 750000, trust_offering: 157000, trust_camp: 15000, total_remitted: 922000 },
  funds_remitted: { cash: 0, bankslips_cash: 922000, bankslips_cheques: 0, cheques_total: 0, grand_total: 922000 },
  statement: { brought_forward: 410000, received_week: 45000, statement_total: 455000, less_payment: 100000, balance_end: 355000, cash_in_hand: 55000, cash_at_bank: 300000 },
  cash: [{ denomination: 50000, qty: 18, amount: 900000 }, { denomination: 20000, qty: 3, amount: 60000 }, { denomination: 1000, qty: 7, amount: 7000 }],
  decl_head: { receipt_from: 101, receipt_to: 104 },
  decl_totals: { total_trust: 922000, total_local: 45000, total_bankings: 967000 },
};

const SIGN_SENT = { treasurer: { by: 'Tina Treasurer', at: '2026-12-26T16:10:00Z' }, pastor: null, finalised_at: null, requires: [{ condition: 'attachment:deposit_slips', met: false }], deposit_slip_missing: true, conference_receipt: null, audited: null };

/** What the server fills (`auto_values`). */
const AUTO: Record<string, string> = {
  'header.church_name': CHURCH.name, 'decl_head.decl_date': 'Sabbath 19 December 2026', 'decl_head.decl_church': CHURCH.name, 'decl_head.decl_district': DISTRICT.name,
};

function submission(id: number, sent: boolean, who: P11Who) {
  return {
    id, reference_no: sent ? `CUC/W/${id}/2026` : null, form: { key: 'church_weekly', title: 'Church Weekly Treasury Report' }, form_key: 'church_weekly',
    period: { id: 400 + id, label: sent ? 'Sabbath 19 December 2026' : 'Sabbath 26 December 2026', due_on: sent ? '2026-12-22' : '2026-12-29', ends_on: sent ? '2026-12-19' : '2026-12-26' },
    district: DISTRICT.name, district_id: DISTRICT.id, zone: ZONE.name, zone_id: ZONE.id, department: null,
    subject: { type: 'church', id: CHURCH.id, name: CHURCH.name, church: CHURCH },
    status: sent ? 'submitted' : 'draft', display_status: sent ? 'submitted' : 'draft', is_late: false, completeness_pct: sent ? 100 : 60,
    submitted_at: sent ? '2026-12-19T16:10:00Z' : null, received_at: null, answers_version: 2, form_version: 1,
    definition: weeklyDefinition(), answers: ANSWERS, attachments: [], auto_values: AUTO,
    can: sent ? { sign_off: who === 'pastor', return: who === 'pastor' } : { edit: who === 'treasurer' },
    sent: sent ? { by: { id: 40, name: 'Tina Treasurer' }, at: '2026-12-19T16:10:00Z' } : null,
    sign_off: sent ? SIGN_SENT : { treasurer: null, pastor: null, requires: SIGN_SENT.requires, deposit_slip_missing: true },
  };
}

/**
 * The weekly report's two papers (§17 cash book, §18 cash declaration under its own letterhead), laid out from the same
 * proposed definition in the block kinds `GET /submissions/{id}/paper` answers. A mock: the server's model is the truth.
 */
function weeklyPaper(id: number, sent: boolean) {
  type Section = Obj & { key: string; layout: string; row_numbers?: boolean; title?: { en: string }; columns?: Obj[]; rows?: Obj[]; fields?: Obj[]; entries?: Obj[]; totals_label?: { en: string } };
  const def = weeklyDefinition() as unknown as { title: { en: string }; notes: { en: string }; header: Obj[]; pages: { title?: { en: string }; sections: string[] }[]; sections: Section[] };
  const answers = ANSWERS as unknown as Record<string, unknown>;
  const en = (v: unknown) => (v as { en?: string } | undefined)?.en ?? '';
  const show = (v: unknown): string | null => {
    if (v === null || v === undefined || v === '') return null;
    if (typeof v === 'number') return v.toLocaleString('en-US');
    if (typeof v === 'object') return (v as { name?: string }).name ?? 'Loose cash';
    return String(v);
  };
  const auto: Record<string, string> = { ...AUTO, 'header.sabbath_label': 'Sabbath 19 December 2026' };
  const table = (columns: { label: string; width: number; align: string }[], rows: unknown[], totals: unknown[] | null) => ({
    kind: 'table', repeat_header: true,
    columns: columns.map((c, i) => ({ key: `c${i}`, ...c })),
    header_rows: [columns.map((c) => ({ text: c.label, colspan: 1, rowspan: 1 }))],
    rows,
    totals: totals ? { cells: totals } : null,
  });
  const values = (cells: (string | null)[]) => ({ kind: 'data', cells: cells.map((text) => ({ kind: 'value', text })) });
  const blocks: unknown[] = [];
  def.pages.forEach((page, p) => {
    if (p > 0) {
      blocks.push({ kind: 'page_break' });
      blocks.push({ kind: 'section_title', section: null, letter: null, title: en(page.title), instructions: null, page_title: true, letterhead: true });
    }
    for (const key of page.sections) {
      const section = def.sections.find((s) => s.key === key)!;
      if (section.fields?.every((f) => f.type === 'attachment')) continue;
      if (en(section.title)) blocks.push({ kind: 'section_title', section: key, letter: null, title: en(section.title), instructions: null, keep_together: true });
      const own = (answers[key] ?? {}) as Record<string, unknown>;
      if (section.layout === 'fields') {
        blocks.push({ kind: 'lines', section: key, items: section.fields!.map((f) => ({ no: null, label: en(f.label), value: show(auto[`${key}.${String(f.key)}`] ?? own[f.key as string]) })) });
      } else if (section.layout === 'table') {
        blocks.push(table(
          [{ label: en(section.columns![0]!.label), width: 4, align: 'left' }, { label: en(section.columns![1]!.label), width: 1.5, align: 'right' }],
          section.rows!.map((r) => (r.type === 'blank' ? values([null, null])
            : r.type === 'heading' ? { kind: 'heading', cells: [{ kind: 'heading', text: en(r.label), colspan: 2 }] }
              : values([en(r.label), show(own[r.key as string])]))), null,
        ));
      } else if (section.layout === 'repeating_table') {
        const data = (Array.isArray(answers[key]) ? answers[key] : []) as Record<string, unknown>[];
        const cols = section.columns!;
        // A giver prints as two columns, the name and the gender (B12); the row number column is the paper's.
        const printed = cols.flatMap((c) => (c.type === 'giver' ? [{ c, gender: false }, { c, gender: true }] : [{ c, gender: false }]));
        // A table with `row_numbers: false` prints no number column (P51).
        const numbered = section.row_numbers !== false;
        const headed = [...(numbered ? [{ label: 'No.', width: 0.4, align: 'center' }] : []), ...printed.map(({ c, gender }) => ({
          label: en(gender ? c.gender_label : c.label), width: gender ? 0.6 : c.type === 'giver' ? 2.2 : 1,
          align: gender ? 'center' : c.type === 'giver' || c.type === 'text' ? 'left' : 'right',
        }))];
        const rows = data.map((r, i) => values([...(numbered ? [String(i + 1)] : []), ...printed.map(({ c, gender }) => (gender ? (r.giver as { gender?: string } | undefined)?.gender ?? null : show(r[c.key as string])))]));
        // The total row is named across the number and the leading columns with no total (B11).
        const first = Math.max(0, printed.findIndex(({ c, gender }) => !gender && c.total === 'sum'));
        const totals = cols.some((c) => c.total) ? [
          { kind: 'heading', text: en(section.totals_label) || 'Total', colspan: first + (numbered ? 1 : 0) },
          ...printed.slice(first).map(({ c, gender }) => (!gender && c.total ? { kind: 'calc', text: show(data.reduce((sum, r) => sum + Number(r[c.key as string] ?? 0), 0)) } : { kind: 'value', text: null })),
        ] : null;
        blocks.push(table(headed, rows, totals));
      } else if (section.layout === 'sign_off') {
        blocks.push({ kind: 'sign_off', section: key, entries: section.entries!.map((e) => ({
          role: e.role, label: en(e.label), name: sent && e.role === 'treasurer' ? 'Tina Treasurer' : null, at: sent && e.role === 'treasurer' ? '2026-12-19T16:10:00Z' : null,
        })) });
      }
    }
  });
  blocks.push({ kind: 'note', role: 'footnote', text: en(def.notes) });
  return {
    model: 1, locale: 'en', form: { key: 'church_weekly', version: 1, entry_mode: 'district' },
    submission: { id, status: sent ? 'submitted' : 'draft', revision: sent ? 1 : null, latest_revision: sent ? 1 : null },
    page: { size: 'A4', orientation: 'landscape', font_pt: 8, margins_mm: { top: 12, right: 10, bottom: 18, left: 10 }, width_mm: 297, height_mm: 210 },
    letterhead: { conference: 'Central Uganda Conference', lines: [], logo_url: null, office_use_label: null },
    title: def.title.en, subtitle: null,
    title_block: def.header.map((h) => ({ label: en(h.label), value: auto[`header.${String(h.key)}`] ?? null })),
    meta: { period: 'Sabbath 19 December 2026', subject: CHURCH.name, subject_level: 'church', submitted_by: sent ? 'Tina Treasurer' : null, submitted_at: sent ? '2026-12-19T16:10:00Z' : null, received_at: null },
    blocks,
    footer: { reference_no: sent ? `CUC/W/${id}/2026` : null, version: sent ? 1 : null, verify: null, edited: null, text: null },
    warnings: [],
  };
}

const myForm = (id: number, sent: boolean) => ({
  form: { key: 'church_weekly', title: 'Church Weekly Treasury Report', cycle: 'weekly' },
  period: { id: 400 + id, label: sent ? 'Sabbath 19 December 2026' : 'Sabbath 26 December 2026', due_on: sent ? '2026-12-22' : '2026-12-29', starts_on: sent ? '2026-12-13' : '2026-12-20' },
  submission_id: id, display_status: sent ? 'submitted' : 'draft', completeness_pct: sent ? 100 : 60, submitted_at: sent ? '2026-12-19T16:10:00Z' : null,
  department: null, days_left: sent ? 0 : 1, send_open: true, send_opens_on: null, quarter_end: false, subject: { type: 'church', id: CHURCH.id, name: CHURCH.name },
});

const WEEKS = ['2026-12-19', '2026-12-12', '2026-12-05'].flatMap((sabbath, i) => ['Kasubi Church', 'Wandegeya Church', 'Nakulabye Church'].map((name, c) => ({
  church: { id: c + 1, name }, district: DISTRICT, sabbath, submission_id: 800 + i * 3 + c, status: i === 0 && c === 2 ? 'not_sent' : i === 0 ? 'sent' : 'final',
  sent_by: i === 0 && c === 2 ? null : { id: 40, name: 'Tina Treasurer' }, sent_at: null, finalised_at: null, deposit_slip_missing: i === 0 && c === 0, total: i === 0 && c === 2 ? null : `${(967000 + c * 210000 - i * 40000).toFixed(4)}`, currency: 'UGX',
})));

const EXCEPTIONS = [
  { type: 'slip_missing', church: CHURCH, district: DISTRICT, sabbath: '2026-12-19', submission_id: 800, detail: {}, acknowledged_note: null },
  { type: 'receipts_gap', church: { id: 2, name: 'Wandegeya Church' }, district: DISTRICT, sabbath: '2026-12-12', submission_id: 804, detail: {}, acknowledged_note: 'Receipt 57 was spoiled' },
  { type: 'not_sent', church: { id: 3, name: 'Nakulabye Church' }, district: DISTRICT, sabbath: '2026-12-19', submission_id: null, detail: {}, acknowledged_note: null },
];

const FINDING = { id: 5, submission_id: 2, church: CHURCH, path: 'cash_book.1.fund_tithe', note: 'The receipt book shows 190,000 for receipt 102.', correction: { path: 'cash_book.1.fund_tithe', old: 180000, new: 190000 }, status: 'open', outcome: null, raised_by: { id: 60, name: 'Ann Auditor' }, raised_at: '2026-12-22T09:00:00Z', answer: null, confirmed: null };

const ASSIGNMENTS = [
  { id: 1, auditor: { id: 60, name: 'Ann Auditor' }, church: null, district: DISTRICT, starts_on: '2026-12-01', ends_on: null, status: 'confirmed', assigned_by: { id: 3, name: 'Treasurer Moses' }, confirmed_by: { id: 3, name: 'Treasurer Moses' }, confirmed_at: '2026-12-01T09:00:00Z', lapses_at: null },
  { id: 2, auditor: { id: 61, name: 'Ben Auditor' }, church: CHURCH, district: null, starts_on: '2027-01-01', ends_on: '2027-03-31', status: 'pending', assigned_by: { id: 4, name: 'Ivan Admin' }, confirmed_by: null, confirmed_at: null, lapses_at: '2027-01-02T09:00:00Z' },
];

const REGISTER = {
  document: {
    organisation: 'Central Uganda Conference of the Seventh-day Adventist Church', title: 'TITHE AND OFFERING REGISTER', lines: ['Kasubi Church, Makerere District', 'December 2026', 'Total Members Involved in Tithes and Offerings: 2'], orientation: 'landscape',
    tables: [{ caption: null, head: ['#', "Member's Name", 'Age', 'Sex', 'Tithe', 'Offering', 'Camp Meeting'], align: ['right', 'left', 'center', 'center', 'right', 'right', 'right'], rows: [['1', 'Nakato Grace', '', 'F', '1,000,000', '120,000', '0'], ['2', 'Okello Peter', '', 'M', '720,000', '0', '60,000'], ['3', 'Loose cash', '', '', '0', '348,000', '0']], foot: ['', 'Total', '', '', '1,720,000', '468,000', '60,000'] }],
  },
  meta: { weeks_final: 2, weeks_expected: 4, givers: 2 },
};

const ANALYSIS = {
  document: {
    organisation: 'Central Uganda Conference of the Seventh-day Adventist Church', title: 'SABBATH COLLECTIONS ANALYSIS', lines: ['Makerere District, 2026'], orientation: 'landscape',
    tables: ['Kasubi Church', 'Wandegeya Church'].map((caption) => ({ caption, head: ['Fund', 'Oct', 'Nov', 'Dec', 'Total'], align: ['left', 'right', 'right', 'right', 'right'], rows: [['Tithe', '2,100,000', '2,350,000', '2,200,000', '6,650,000'], ['Tithe Variance', '', '11.90', '-6.38', ''], ['Offering', '400,000', '380,000', '520,000', '1,300,000']], foot: ['Total', '2,500,000', '2,730,000', '2,720,000', '7,950,000'] })),
  },
  meta: { district: DISTRICT.name, year: 2026 },
};

const USERS: Record<P11Who, Obj> = {
  treasurer: { ...USER, name: 'Tina Treasurer', roles: ['church_treasurer'], permissions: ['reports.fill.church', 'reports.view.church', 'reports.export', 'giving.view', 'givers.view', 'givers.manage', 'audit.findings.answer'], views: [], postings: [], zone_leaderships: [], all_postings: [{ post_type: 'church', position: 'treasurer', church: CHURCH, unit: null }] },
  pastor: { ...USER, abilities: { treasury_analysis: true }, name: 'Pr. Paul Pastor', roles: ['district_pastor'], permissions: ['reports.fill.district', 'reports.fill.church', 'reports.view.district', 'reports.export', 'giving.view', 'treasurers.approve', 'structure.rename', 'givers.view', 'givers.merge.confirm', 'audit.findings.confirm', 'reports.sign_off'], views: ['district'], postings: [{ position: 'district_pastor', district: DISTRICT, zone: ZONE }], zone_leaderships: [] },
  et: { ...USER, abilities: { treasury_analysis: true }, name: 'Treasurer Moses', roles: ['executive_treasurer'], permissions: ['reports.view.all', 'reports.export', 'giving.view', 'givers.view', 'treasury.workspace', 'treasury.manage', 'auditors.assign', 'audit.findings.raise', 'targets.manage', 'staff.view'], views: ['conference'], postings: [], zone_leaderships: [] },
  auditor: { ...USER, abilities: { treasury_analysis: true }, name: 'Ann Auditor', roles: ['church_auditor'], permissions: ['givers.view', 'giving.view', 'reports.export', 'audit.findings.raise', 'audit.periods.mark'], views: [], postings: [], zone_leaderships: [] },
  it: { ...USER, name: 'Ivan Admin', roles: ['it_admin'], permissions: ['users.manage', 'auditors.assign', 'staff.view', 'settings.manage'], views: [], postings: [], zone_leaderships: [] },
};

/** `filled`: the draft's "Balance brought forward" reads as a roll-up figure, only to show how a locked one looks (L307.4). */
export async function mockP11(page: Page, who: P11Who, { filled = false }: { filled?: boolean } = {}) {
  // The pastor's Home is the district view, which the phase 6 mocks answer.
  const requests: { method: string; path: string; search: string; body: unknown }[] = [];
  if (who === 'pastor') await mockP6(page, 'pastor');
  else await mockP8(page);
  await page.route(`${API}/**`, async (route) => {
    const req = route.request();
    if (req.method() === 'OPTIONS') return route.fallback();
    const url = new URL(req.url());
    const p = url.pathname.replace('/api/v1/', '');
    const method = req.method();
    const cors = { 'access-control-allow-origin': '*', 'access-control-allow-headers': '*', 'access-control-allow-methods': '*' };
    const json = (data: unknown, status = 200) => route.fulfill({ status, headers: cors, contentType: 'application/json', body: JSON.stringify(data) });
    const answer = (): unknown => {
      if (p === 'me') return { user: USERS[who] };
      if (p === 'treasurer-registrations') return { data: [{ id: 71, name: 'Sarah Namutebi', email: 'sarah@example.test', phone: '0700 000000', requested_at: '2026-12-27T10:00:00Z', district: DISTRICT.name, church: CHURCH, position: 'church_treasurer' }, { id: 72, name: 'David Kato', email: null, phone: '0700 000001', requested_at: '2026-12-28T10:00:00Z', district: DISTRICT.name, church: { id: 2, name: 'Wandegeya Church' }, position: 'assistant_treasurer' }] };
      if (p === 'churches/1/givers') return { data: GIVERS, meta: { page: 1, per_page: 200, total: GIVERS.length } };
      if (/^churches\/\d+\/local-funds$/.test(p)) return { data: p === 'churches/1/local-funds' ? [{ id: 9, slot: 1, label: 'Youth Choir', status: 'approved' }] : [], max: 2 };
      if (p === 'givers/notice') return { version: 1, text: 'Your name, your gender and what you give are recorded by the church treasurer to keep the church accounts. (Placeholder text.)', locale: 'en', placeholder: true };
      if (p === 'giver-merges') return { data: who === 'pastor' ? [{ id: 4, church_id: 1, keep: GIVERS[0], merge: { ...GIVERS[0], id: 19, name: 'Nakato G.' }, note: null, status: 'pending', proposed_by: { id: 40, name: 'Tina Treasurer' }, proposed_at: '2026-12-20T09:00:00Z', decided_by: null, decided_at: null, decision_note: null }] : [] };
      if (p === 'findings') return { data: [who === 'pastor' ? { ...FINDING, status: 'accepted', answer: { by: { id: 40, name: 'Tina Treasurer' }, at: '2026-12-23T09:00:00Z', response: 'accept', note: 'Agreed.' } } : FINDING] };
      if (/^submissions\/\d+\/findings$/.test(p)) return { data: p === 'submissions/2/findings' ? [FINDING] : [] };
      if (p === 'my/forms') return { data: who === 'treasurer' ? [myForm(1, false), myForm(2, true)] : [], meta: { reminder_days_before: [], reminder_days_after: [] } };
      if (p === 'submissions' && who === 'treasurer') return { data: [2, 1].map((id) => ({ ...myForm(id, id === 2), id, status: id === 2 ? 'submitted' : 'draft', reference_no: `W-${id}` })), meta: { current_page: 1, last_page: 1, total: 2 } };
      const sub = /^submissions\/(\d+)(?:\/(\w+))?$/.exec(p);
      if (sub) {
        const id = Number(sub[1]);
        const part = sub[2];
        if (part === 'preview') return { answers: ANSWERS, completeness: { pct: 100, missing: [] }, violations: [] };
        if (part === 'revisions') return { data: [] };
        if (part === 'paper') return { paper: weeklyPaper(id, id !== 1) };
        if (part === 'suggestions') return { cells: [] };
        if (!part) {
          const rollups = filled ? { 'statement.brought_forward': { value: '410000.0000', currency: 'UGX', weeks_final: 3, weeks_expected: 4, locked: true } } : {};
          return { submission: { ...submission(id, id !== 1, who), rollups } };
        }
      }
      if (p === 'treasury/weekly' || p === 'audit/churches/1/weekly') return { data: p.startsWith('audit') ? WEEKS.filter((w) => w.church.id === 1) : WEEKS, meta: { page: 1, per_page: 50, total: WEEKS.length } };
      if (p === 'treasury/exceptions' || p === 'audit/churches/1/exceptions') return { data: EXCEPTIONS, meta: { page: 1, per_page: 50, total: 3 } };
      if (p === 'treasury/ledger') return {
        by: 'fund', currency: 'UGX', months: ['2026-10', '2026-11'],
        rows: [{ fund: 'tithe', kind: 'trust', label: 'Tithe', months: { '2026-10': '5100000.0000', '2026-11': '5600000.0000' }, total: '10700000.0000' }, { fund: 'building', kind: 'local', label: 'Church Building', months: { '2026-10': '900000.0000', '2026-11': '840000.0000' }, total: '1740000.0000' }],
        totals: { months: { '2026-10': '6000000.0000', '2026-11': '6440000.0000' }, total: '12440000.0000' },
      };
      if (p === 'treasury/trust-local') {
        const f = { trust: '5100000.0000', combined_remitted: '250000.0000', combined_local: '250000.0000', local: '900000.0000', remitted: '5350000.0000', retained: '1150000.0000', total: '6500000.0000' };
        return { data: [{ month: '2026-10', from: '2026-10-01', to: '2026-10-31', ...f }, { month: '2026-11', from: '2026-11-01', to: '2026-11-30', ...f }], totals: f, currency: 'UGX' };
      }
      if (p === 'treasury/remittances') return {
        data: [{ church: CHURCH, district: DISTRICT, month: '2026-11', weeks_final: 4, due: '5060002.0000', received_weeks: 3, received: '3795001.5000', outstanding: '1265000.5000', receipts: ['R-0042', 'R-0043', 'R-0051'] }],
        totals: { due: '5060002.0000', received: '3795001.5000', outstanding: '1265000.5000' }, meta: { page: 1, per_page: 50, total: 1 }, currency: 'UGX',
      };
      if (p === 'treasury/trends') return { by: 'month', currency: 'UGX', data: [{ period: '2026-11', from: '2026-11-01', to: '2026-11-30', fund: 'tithe', kind: 'trust', label: 'Tithe', amount: '1250000.0000', previous: '1100000.0000', change: '150000.0000', change_pct: '13.64' }] };
      if (p === 'admin/settings' && who === 'it') return {
        settings: { name: 'Central Uganda Conference', logo_url: null, default_language: 'en', default_currency: 'UGX', due_offset_days: 5, reminder_days_before: [3], reminder_days_after: [1] },
        groups: [{ key: 'money', items: [
          { key: 'money.fund_columns', type: 'fund_columns', applies: 'now', value: [{ key: 'tithe', label: { en: 'Tithe' }, kind: 'trust', order: 1, active: true }, { key: 'sabbath_school', label: { en: 'Sabbath School' }, kind: 'combined', group: 'combined_offering', order: 2, active: true }, { key: 'building', label: { en: 'Church Building' }, kind: 'local', order: 3, active: false }] },
          { key: 'money.combined_local_pct', type: 'number', applies: 'now', value: 50 },
        ] }],
      };
      if (p === 'districts/3') return { district: DISTRICT, churches: [{ id: 1, name: 'Kasubi Church', treasury_live_from: '2027-01-01' }, { id: 2, name: 'Wandegeya Church', treasury_live_from: null }] };
      if (p === 'treasury/register') return REGISTER;
      if (p === 'treasury/analysis') return ANALYSIS;
      if (p === 'audit/churches') return { data: [{ church: CHURCH, district: DISTRICT, open_exceptions: 2, open_findings: 1, last_audited: { period: 'Q3 2026', at: '2026-10-12T09:00:00Z', status: 'approved' } }, { church: { id: 2, name: 'Wandegeya Church' }, district: DISTRICT, open_exceptions: 0, open_findings: 0, last_audited: null }] };
      if (p === 'audit/periods' && method === 'GET') return { data: [{ id: 1, church_id: 1, period: { id: 3, label: 'Q3 2026' }, starts_on: '2026-07-01', ends_on: '2026-09-30', by: { id: 60, name: 'Ann Auditor' }, at: '2026-10-12T09:00:00Z', note: null, status: 'awaiting', approved: null, returned: null, can: { approve: false, return: false } }], meta: { total: 1 } };
      if (p === 'auditor-assignments') return { data: ASSIGNMENTS };
      if (p === 'admin/targets') return { current_page: 1, per_page: 25, total: 2, data: [{ id: 1, form: { id: 2, key: 'church_monthly', name: 'Church monthly report' }, field_key: 'tithe', scope_type: 'church', scope_id: 1, scope_name: 'Kasubi Church', year: 2026, quarter: null, value: '48000000.0000', currency: 'UGX' }, { id: 2, form: { id: 2, key: 'church_monthly', name: 'Church monthly report' }, field_key: 'tithe', scope_type: 'church', scope_id: 2, scope_name: 'Wandegeya Church', year: 2026, quarter: 4, value: '15000000.0000', currency: 'UGX' }] };
      return undefined;
    };
    const data = answer();
    if (data === undefined) return route.fallback();
    requests.push({ method, path: p, search: url.search, body: req.postData() ? req.postDataJSON() : null });
    return json(data);
  });
  return { requests };
}
