/** D101 (L342.3): a system owner reads the officers' screens, and is offered nothing to write. */
import { describe, expect, it } from 'vitest';

import { mayOpenRegister, maySeeGiverNames } from '../src/features/treasury/live/model';
import { mayOpen } from '../src/lib/adminAccess';
import { navFor } from '../src/lib/nav';
import { conferenceName, isReader } from '../src/lib/reading';
import { SCREEN_SCRIPTS } from '../src/lib/screenScripts';

/** The system owner's grants (API_CONTRACT "Final finish" §7). */
const OWNER = ['it_admins.manage', 'interventions.request', 'audit.view', 'conferences.manage', 'demo.manage', 'system.portal', 'accounts.privileged.manage', 'reports.view.all', 'reports.export', 'giving.view'];
const can = (p: string) => OWNER.includes(p);
const menu = (reading: boolean) => navFor({ roles: ['system_owner'], can, reading, analysis: reading }).map((i) => i.href.replace('/(app)/', ''));

describe('the reading system owner', () => {
  it('is known by the conference /me says it reads, not by its role', () => {
    expect(isReader({ conference: null, reading_conference: { name: 'CUC' } })).toBe(true);
    expect(isReader({ conference: { name: 'CUC' }, reading_conference: null })).toBe(false);
    expect(conferenceName({ conference: null, reading_conference: { name: 'CUC' } })).toBe('CUC');
  });

  it('gets the reading screens beside the console, and no filling, workspace, givers or audit', () => {
    expect(menu(true)).toEqual(['admin', 'overview', 'reports', 'union-reports', 'treasury/register', 'treasury/analysis', 'churches']);
    for (const path of ['/workspace', '/audit', '/treasury', '/auditors', '/treasurer-approvals']) expect(mayOpen(path, can)).toBe(false);
  });

  it('keeps the old menu where the server says it reads nothing', () => {
    expect(menu(false)).toEqual(['admin', 'reports']);
  });

  it('opens the register but never the givers list', () => {
    expect(mayOpenRegister(['system_owner'], can, true)).toBe(true);
    expect(mayOpenRegister(['system_owner'], can)).toBe(false);
    expect(maySeeGiverNames(['system_owner'], can)).toBe(false);
  });

  it('an IT admin, who reads nothing, is unchanged', () => {
    const it = navFor({ roles: ['it_admin'], can: (p) => p === 'users.manage' }).map((i) => i.href);
    expect(it).toEqual(['/(app)/admin']);
  });

  it('has a script to fetch ahead for each of its screens', () => {
    for (const i of navFor({ roles: ['system_owner'], can, reading: true, analysis: true })) expect(SCREEN_SCRIPTS[i.href]).toBeDefined();
  });
});
