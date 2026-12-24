import type { Page } from '@playwright/test';

import { CONFIG, USER } from './p2-mocks';

/**
 * Mocked API for the phase 3 specs (route interception, no database). Roles and permissions are copied from
 * `api/app/Support/Access.php` by hand: the L33 demo accounts need the seeded API, so the Lead records that mocks
 * replace them for these proofs.
 */
export const API = 'http://api.test/api/v1';

export const OFFICER_PERMS = ['reports.view.all', 'reports.export', 'reports.return', 'reports.mark_received', 'reports.waive', 'giving.view', 'staff.view', 'structure.rename', 'forms.request', 'announcements.send', 'reminders.send', 'targets.manage', 'interventions.decide'];
export const PASTOR_PERMS = ['reports.fill.district', 'reports.fill.church', 'reports.view.district', 'reports.export', 'reports.edit_submitted', 'reports.request_edit', 'reports.return', 'reports.sign_off', 'giving.view', 'treasurers.approve', 'structure.rename'];
export const TREASURER_PERMS = ['reports.fill.church', 'reports.view.church', 'reports.export', 'giving.view'];
export const IT_PERMS = ['staff.view', 'structure.rename', 'structure.manage', 'users.manage', 'users.approve', 'postings.manage', 'departments.manage', 'forms.design', 'form_audiences.manage', 'announcements.send', 'reminders.send', 'delegations.manage', 'audit.view', 'edit_requests.decide', 'interventions.request', 'settings.manage', 'reporting_policies.manage', 'currencies.manage', 'backups.manage', 'data.purge'];

export type Role = { key: string; name: string; roles: string[]; permissions: string[] };
export const ROLES: Role[] = [
  { key: 'pastor', name: 'Paul Pastor', roles: ['district_pastor'], permissions: PASTOR_PERMS },
  { key: 'associate', name: 'Amy Associate', roles: ['associate_pastor'], permissions: PASTOR_PERMS },
  { key: 'treasurer', name: 'Tina Treasurer', roles: ['church_treasurer'], permissions: TREASURER_PERMS },
  { key: 'director', name: 'Dan Director', roles: ['departmental_director'], permissions: ['reports.view.seen_by', 'reports.export', 'reports.return', 'reports.mark_received', 'reports.waive', 'forms.request', 'announcements.send', 'interventions.decide'] },
  { key: 'officer', name: 'Olive Officer', roles: ['executive_treasurer'], permissions: OFFICER_PERMS },
  { key: 'itadmin', name: 'Ivy Admin', roles: ['it_admin'], permissions: IT_PERMS },
  { key: 'owner', name: 'Sam Owner', roles: ['system_owner'], permissions: ['it_admins.manage', 'interventions.request', 'audit.view', 'conferences.manage', 'demo.manage', 'system.portal'] },
];
export const role = (key: string): Role => ROLES.find((r) => r.key === key) as Role;

export const STAFF = [
  { id: 1, name: 'Olive Officer', roles: ['executive_treasurer'], postings: [{ post_type: 'office', position: 'executive_treasurer', target: null }], phone: '+256 700 111222', email: 'olive@example.test' },
  { id: 2, name: 'Paul Pastor', roles: ['district_pastor'], postings: [{ post_type: 'district', position: 'district_pastor', target: 'Placeholder District' }], phone: '+256 700 333444', email: 'paul@example.test' },
  { id: 3, name: 'Dan Director', roles: ['departmental_director'], postings: [{ post_type: 'department', position: 'director', target: 'Placeholder Department' }], phone: null, email: 'dan@example.test' },
];

export async function mockApi(page: Page, who: Role): Promise<void> {
  page.on('pageerror', (e) => console.log('PAGEERROR', who.key, e.message));
  page.on('console', (m) => { if (m.type() === 'error' && !/api\.test|Failed to load resource/.test(m.text())) console.log('CONSOLE', who.key, m.text().slice(0, 300)); });
  await page.context().addInitScript((api) => {
    window.localStorage.setItem('api_base', api);
    window.localStorage.setItem('auth.token', 'test-token');
    window.localStorage.setItem('cuc_pref_theme', 'system');
  }, API);
  const user = { ...USER, name: who.name, email: `${who.key}@example.test`, roles: who.roles, permissions: who.permissions };
  await page.route(`${API}/**`, async (route) => {
    const req = route.request();
    const cors = { 'access-control-allow-origin': '*', 'access-control-allow-headers': '*', 'access-control-allow-methods': '*' };
    if (req.method() === 'OPTIONS') return route.fulfill({ status: 204, headers: cors });
    const p = new URL(req.url()).pathname.replace('/api/v1/', '');
    const json = (body: unknown) => route.fulfill({ status: 200, headers: cors, contentType: 'application/json', body: JSON.stringify(body) });
    if (p === 'me') return json({ user });
    if (p === 'config') return json(CONFIG);
    if (p === 'staff') return json({ data: STAFF });
    if (p.startsWith('i18n/')) return json({ locale: p.slice(5), version: 'v-test-1', app: {}, term: {} });
    return json({ data: [], unread: 0 });
  });
}
