import { describe, expect, it } from 'vitest';

import { MAX_TABS, navFor, splitTabs } from '../src/lib/nav';

const PASTOR = ['reports.fill.district', 'reports.fill.church', 'reports.view.district', 'reports.export', 'giving.view', 'treasurers.approve', 'structure.rename'];
const OFFICER = ['reports.view.all', 'reports.export', 'giving.view', 'staff.view', 'structure.rename', 'forms.request', 'announcements.send', 'reminders.send', 'targets.manage', 'settings.manage'];
const DEPARTMENTAL = ['reports.view.seen_by', 'reports.export', 'forms.request', 'announcements.send'];
const TREASURER = ['reports.fill.church', 'reports.view.church', 'reports.export', 'giving.view'];
const IT = ['staff.view', 'structure.rename', 'structure.manage', 'users.manage', 'users.approve', 'postings.manage', 'departments.manage', 'forms.design', 'announcements.send', 'reminders.send', 'settings.manage', 'backups.manage', 'audit.view'];

const labels = (roles: string[], perms: string[]) => navFor({ roles, can: (p) => perms.includes(p) }).map((i) => i.labelKey.replace('nav.', ''));

describe('navFor', () => {
  it('pastors and associates: Home, My Forms, Reports, Churches', () => {
    expect(labels(['district_pastor'], PASTOR)).toEqual(['home', 'my_forms', 'reports', 'churches']);
    expect(labels(['associate_pastor'], PASTOR)).toEqual(['home', 'my_forms', 'reports', 'churches']);
  });
  it('departmental directors: Home, My Reports, Announcements', () => {
    expect(labels(['departmental_director'], DEPARTMENTAL)).toEqual(['home', 'my_reports', 'announcements']);
  });
  it('officers (L23): Home, My Reports, Churches, Staff, Announcements; no Approvals or Admin', () => {
    for (const role of ['president', 'executive_secretary', 'executive_treasurer']) {
      expect(labels([role], OFFICER)).toEqual(['home', 'my_reports', 'churches', 'staff', 'announcements']);
    }
  });
  it('an officer never gets Approvals or Admin even holding those permissions', () => {
    const l = labels(['president'], [...OFFICER, 'users.approve', 'users.manage', 'backups.manage']);
    expect(l).not.toContain('approvals');
    expect(l).not.toContain('admin');
    expect(l).not.toContain('backups');
  });
  it('church treasurers: Home and Reports until D39 screens are approved', () => {
    expect(labels(['church_treasurer'], TREASURER)).toEqual(['home', 'reports']);
  });
  it('IT admin keeps the console entries', () => {
    expect(labels(['it_admin'], IT)).toEqual(['home', 'churches', 'approvals', 'staff', 'announcements', 'admin', 'backups']);
  });
  it('system owner holds no reports.view permission: Home and Admin until the owner portal (phase 10)', () => {
    expect(labels(['system_owner'], ['audit.view'])).toEqual(['home', 'admin']);
  });
  it('Reports needs a reports permission, in every branch', () => {
    expect(labels(['it_admin'], IT)).not.toContain('reports');
    expect(labels(['district_pastor'], ['structure.rename'])).not.toContain('reports');
    expect(labels(['president'], ['staff.view'])).not.toContain('my_reports');
    expect(labels(['departmental_director'], ['announcements.send'])).not.toContain('my_reports');
  });
  it('a delegated user can fill forms and sees Reports only with a view permission', () => {
    expect(labels(['delegated_user'], [])).toEqual(['home', 'my_forms']);
    expect(labels(['delegated_user'], ['reports.view.church'])).toEqual(['home', 'my_forms', 'reports']);
  });
  it('Notifications and Profile are never menu entries', () => {
    for (const [roles, perms] of [[['district_pastor'], PASTOR], [['president'], OFFICER], [['it_admin'], IT]] as const) {
      const l = labels([...roles], [...perms]);
      expect(l).not.toContain('notifications');
      expect(l).not.toContain('profile');
    }
  });
  it('staff entry needs staff.view', () => {
    expect(labels(['president'], OFFICER.filter((p) => p !== 'staff.view'))).not.toContain('staff');
  });
});

describe('splitTabs', () => {
  it('keeps up to five entries as tabs', () => {
    const items = navFor({ roles: ['president'], can: (p) => OFFICER.includes(p) });
    expect(items).toHaveLength(MAX_TABS);
    expect(splitTabs(items)).toEqual({ tabs: items, more: [] });
  });
  it('moves the rest under More when there are more than five', () => {
    const items = navFor({ roles: ['it_admin'], can: (p) => IT.includes(p) });
    const { tabs, more } = splitTabs(items);
    expect(tabs).toHaveLength(MAX_TABS - 1);
    expect([...tabs, ...more]).toEqual(items);
    expect(more.length).toBe(items.length - (MAX_TABS - 1));
  });
});

describe('showsContinueButton', () => {
  it('is hidden on the fill screen so it never covers the Next button', async () => {
    const { showsContinueButton } = await import('../src/lib/nav');
    expect(showsContinueButton('/forms/12')).toBe(false);
    expect(showsContinueButton('/forms/new')).toBe(false);
    expect(showsContinueButton('/')).toBe(true);
    expect(showsContinueButton('/reports/12')).toBe(true);
    expect(showsContinueButton('/my-forms')).toBe(true);
  });
});
