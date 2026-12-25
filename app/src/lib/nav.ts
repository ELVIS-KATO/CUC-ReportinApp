/**
 * Role-based navigation (phase 3, L23, D19, D39). One pure function decides which entries the
 * sidebar and the phone tab bar show; the shell only draws them. Notifications and Profile are never
 * entries: they live in the top bar for every role.
 *
 * Roles pick the shape of the menu (a pastor, a departmental director and an officer each have their own
 * short list); permissions then keep an entry out when the server would refuse it (code checks the
 * permission, the role only chooses the layout).
 */
import type { IconName } from '../ui/Icon';

export type NavItem = { href: string; labelKey: string; icon: IconName };

type Who = { roles: readonly string[]; can: (permission: string) => boolean };

const OFFICERS = ['president', 'executive_secretary', 'executive_treasurer'];
const ADMINS = ['it_admin', 'system_owner'];

const HOME: NavItem = { href: '/(app)/dashboard', labelKey: 'nav.home', icon: 'home' };
const MY_FORMS: NavItem = { href: '/(app)/forms', labelKey: 'nav.my_forms', icon: 'forms' };
const REPORTS: NavItem = { href: '/(app)/reports', labelKey: 'nav.reports', icon: 'reports' };
const MY_REPORTS: NavItem = { href: '/(app)/reports', labelKey: 'nav.my_reports', icon: 'reports' };
const CHURCHES: NavItem = { href: '/(app)/churches', labelKey: 'nav.churches', icon: 'churches' };
const STAFF: NavItem = { href: '/(app)/staff', labelKey: 'nav.staff', icon: 'user' };
const APPROVALS: NavItem = { href: '/(app)/approvals', labelKey: 'nav.approvals', icon: 'approvals' };
const ANNOUNCEMENTS: NavItem = { href: '/(app)/announcements', labelKey: 'nav.announcements', icon: 'announcements' };
const ADMIN: NavItem = { href: '/(app)/admin', labelKey: 'nav.admin', icon: 'admin' };
const BACKUPS: NavItem = { href: '/(app)/backups', labelKey: 'nav.backups', icon: 'backups' };

/** Permissions that open at least one console page (the IT admin's Admin entry). */
const ADMIN_PERMISSIONS = ['users.manage', 'departments.manage', 'delegations.manage', 'currencies.manage', 'settings.manage', 'audit.view', 'data.purge', 'structure.manage'];

/** Any permission that lets the account see or fill a report; Reports stays out of the menu without one. */
const REPORT_PERMISSIONS = [
  'reports.view.all', 'reports.view.district', 'reports.view.zone', 'reports.view.church', 'reports.view.seen_by', 'reports.view.owned_forms',
  'reports.fill.district', 'reports.fill.zone', 'reports.fill.church',
];

export function navFor({ roles, can }: Who): NavItem[] {
  const has = (r: string) => roles.includes(r);
  const isAdmin = ADMINS.some(has);
  const isOfficer = OFFICERS.some(has);
  const canFill = can('reports.fill.district') || can('reports.fill.zone') || has('delegated_user');
  const canAnnounce = can('announcements.send') || can('reminders.send');
  const canReports = REPORT_PERMISSIONS.some(can);
  const out: NavItem[] = [HOME];

  if (isAdmin) {
    // The console keeps its entries (unchanged by L23).
    if (canReports) out.push(REPORTS);
    if (can('structure.rename')) out.push(CHURCHES);
    if (can('users.approve')) out.push(APPROVALS);
    if (can('staff.view')) out.push(STAFF);
    if (canAnnounce) out.push(ANNOUNCEMENTS);
    if (ADMIN_PERMISSIONS.some(can)) out.push(ADMIN);
    if (can('backups.manage')) out.push(BACKUPS);
    return out;
  }

  if (isOfficer) {
    // L23: no Approvals, no Admin, whatever else the account holds.
    if (canReports) out.push(MY_REPORTS);
    if (can('structure.rename')) out.push(CHURCHES);
    if (can('staff.view')) out.push(STAFF);
    if (canAnnounce) out.push(ANNOUNCEMENTS);
    return out;
  }

  if (has('departmental_director')) {
    if (canReports) out.push(MY_REPORTS);
    if (canAnnounce) out.push(ANNOUNCEMENTS);
    return out;
  }

  // Pastors, associates, zone leaders, delegated users: fill forms, see reports, their churches.
  // Church treasurers have no menu of their own until D39's sample screens are approved: Home and Reports.
  if (canFill) out.push(MY_FORMS);
  if (canReports) out.push(REPORTS);
  if (can('reports.fill.district') || can('structure.rename')) out.push(CHURCHES);
  if (can('staff.view')) out.push(STAFF);
  if (canAnnounce) out.push(ANNOUNCEMENTS);
  return out;
}

/** Most tabs the phone bar shows without a "More" button. */
export const MAX_TABS = 5;

/**
 * Phone tab bar: all entries when they fit in five slots; otherwise the first four plus "More"
 * (which lists the rest).
 */
export function splitTabs(items: NavItem[]): { tabs: NavItem[]; more: NavItem[] } {
  if (items.length <= MAX_TABS) return { tabs: items, more: [] };
  return { tabs: items.slice(0, MAX_TABS - 1), more: items.slice(MAX_TABS - 1) };
}

/**
 * The floating "Continue" button (the most urgent form) is hidden where the user is already filling a form:
 * it would float over the fixed Next button (phase 4 images).
 */
export function showsContinueButton(pathname: string): boolean {
  return !/^\/forms(\/|$)/.test(pathname);
}
