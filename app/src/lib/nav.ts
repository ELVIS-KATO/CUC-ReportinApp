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
import { isAuditorHome, isTreasurerHome } from '../features/treasury/live/model';
import { ADMIN_PERMISSIONS } from './adminAccess';

export type NavItem = { href: string; labelKey: string; icon: IconName };

type Who = {
  roles: readonly string[];
  can: (permission: string) => boolean;
  /** L177: the zone view of a zone leader hides My Forms (no filling in the zone). L198: the department view is the director's menu. */
  view?: 'district' | 'zone' | 'department';
  /** L177: a station director sees Home, Reports and Announcements only. */
  station?: boolean;
  /** L175: reports wait for the pastor's confirmation (GET /sign-offs/pending is not empty). */
  signOffPending?: boolean;
  /** L185: in the zone view My Forms shows only when a zone-level report is listed. */
  zoneForms?: boolean;
  /** D101: a system owner reading the home conference (`reading_conference`): the officers' reading screens. */
  reading?: boolean;
  /** L315.5.10: the server says this account may read the analysis. */
  analysis?: boolean;
};

export const OFFICERS = ['president', 'executive_secretary', 'executive_treasurer'];
const ADMINS = ['it_admin', 'system_owner'];

const HOME: NavItem = { href: '/(app)/dashboard', labelKey: 'nav.home', icon: 'home' };
const MY_FORMS: NavItem = { href: '/(app)/forms', labelKey: 'nav.my_forms', icon: 'forms' };
const REPORTS: NavItem = { href: '/(app)/reports', labelKey: 'nav.reports', icon: 'reports' };
const MY_REPORTS: NavItem = { href: '/(app)/reports', labelKey: 'nav.my_reports', icon: 'reports' };
const UNION_REPORTS: NavItem = { href: '/(app)/union-reports', labelKey: 'nav.union_reports', icon: 'union' };
const CHURCHES: NavItem = { href: '/(app)/churches', labelKey: 'nav.churches', icon: 'churches' };
const STAFF: NavItem = { href: '/(app)/staff', labelKey: 'nav.staff', icon: 'user' };
const ANNOUNCEMENTS: NavItem = { href: '/(app)/announcements', labelKey: 'nav.announcements', icon: 'announcements' };
/** L250: the console is the IT admin's Home. */
const CONSOLE: NavItem = { href: '/(app)/admin', labelKey: 'nav.home', icon: 'home' };
const SIGN_OFF: NavItem = { href: '/(app)/sign-off', labelKey: 'nav.sign_off', icon: 'approvals' };
/** Phase 11 (L301, L309, L310, L311). */
const APPROVALS: NavItem = { href: '/(app)/treasurer-approvals', labelKey: 'nav.treasurer_approvals', icon: 'approvals' };
const TREASURER_MENU: NavItem[] = [
  { href: '/(app)/treasury/sabbath', labelKey: 'nav.this_sabbath', icon: 'forms' },
  { href: '/(app)/treasury/declaration', labelKey: 'nav.declaration', icon: 'approvals' },
  { href: '/(app)/treasury/givers', labelKey: 'nav.givers', icon: 'user' },
  { href: '/(app)/treasury/history', labelKey: 'nav.history', icon: 'reports' },
];
const WORKSPACE: NavItem = { href: '/(app)/workspace', labelKey: 'nav.treasury', icon: 'union' };
const AUDIT_FINDINGS: NavItem = { href: '/(app)/audit/findings', labelKey: 'nav.findings', icon: 'reports' };
const AUDITORS: NavItem = { href: '/(app)/auditors', labelKey: 'nav.auditors', icon: 'user' };
/** D101: the officers' reading screens for a system owner; officers reach them from Home and the workspace. */
const OVERVIEW: NavItem = { href: '/(app)/overview', labelKey: 'nav.dashboard', icon: 'union' };
const REGISTER: NavItem = { href: '/(app)/treasury/register', labelKey: 'nav.register', icon: 'forms' };
const ANALYSIS: NavItem = { href: '/(app)/treasury/analysis', labelKey: 'nav.analysis', icon: 'reports' };
const TARGETS: NavItem = { href: '/(app)/targets', labelKey: 'nav.targets', icon: 'forms' };

/** Any permission that lets the account see or fill a report; Reports stays out of the menu without one. */
const REPORT_PERMISSIONS = [
  'reports.view.all', 'reports.view.district', 'reports.view.zone', 'reports.view.church', 'reports.view.seen_by', 'reports.view.owned_forms',
  'reports.fill.district', 'reports.fill.zone', 'reports.fill.church',
];

/** An IT admin or system owner with a console page: their Home is the console (L250). */
export const isConsoleUser = (roles: readonly string[], can: (permission: string) => boolean): boolean =>
  ADMINS.some((r) => roles.includes(r)) && ADMIN_PERMISSIONS.some(can);

export function navFor({ roles, can, view = 'district', station = false, signOffPending = false, zoneForms = false, reading = false, analysis = false }: Who): NavItem[] {
  const has = (r: string) => roles.includes(r);
  const isAdmin = ADMINS.some(has);
  const isOfficer = OFFICERS.some(has);
  const canFill = can('reports.fill.district') || can('reports.fill.zone') || has('delegated_user');
  const canAnnounce = can('announcements.send') || can('reminders.send');
  const canReports = REPORT_PERMISSIONS.some(can);
  const out: NavItem[] = [HOME];

  if (isAdmin) {
    // L250.3: Home is the console; approvals and backups are inside it.
    if (isConsoleUser(roles, can)) out[0] = CONSOLE;
    if (reading) out.push(OVERVIEW);
    if (canReports) out.push(REPORTS);
    if (reading && can('reports.export')) out.push(UNION_REPORTS);
    if (reading && can('giving.view')) out.push(REGISTER);
    if (reading && analysis) out.push(ANALYSIS);
    if (reading || can('structure.rename')) out.push(CHURCHES);
    if (can('staff.view')) out.push(STAFF);
    if (canAnnounce) out.push(ANNOUNCEMENTS);
    // Targets are the officers' only (L249, L313.8): never in the IT admin's menu.
    if (can('auditors.assign')) out.push(AUDITORS);
    return out;
  }

  if (isOfficer) {
    // L23: no Approvals, no Admin, whatever else the account holds.
    if (canReports) out.push(MY_REPORTS);
    if (can('treasury.workspace')) out.push(WORKSPACE);
    if (can('structure.rename')) out.push(CHURCHES);
    if (can('staff.view')) out.push(STAFF);
    if (canAnnounce) out.push(ANNOUNCEMENTS);
    if (can('targets.manage')) out.push(TARGETS);
    return out;
  }

  // L311: a treasurer (or assistant) with no other post has the treasurer's menu; L310: an auditor's Home is the visit list.
  if (isTreasurerHome(roles)) return [HOME, ...TREASURER_MENU];
  if (isAuditorHome(roles)) return [HOME, AUDIT_FINDINGS];

  // L198: a director who also pastors or leads a zone sees that menu in the district or zone view.
  const otherPost = has('district_pastor') || has('associate_pastor') || has('zone_leader');
  if (has('departmental_director') && (view === 'department' || !otherPost)) {
    if (canReports) out.push(MY_REPORTS);
    if (canReports && can('reports.export')) out.push(UNION_REPORTS);
    if (canAnnounce) out.push(ANNOUNCEMENTS);
    return out;
  }

  if (station) {
    // L177, D38: the station view only; a station director never fills.
    if (canReports) out.push(REPORTS);
    out.push(ANNOUNCEMENTS); // everyone may read announcements; a zone leader holds no announcements.send
    return out;
  }

  // Pastors, associates, zone leaders, delegated users: fill forms, see reports, their churches.
  // L177, L185: the zone view fills zone-level reports only, so My Forms shows there only when one is listed.
  if (canFill && (view === 'district' || zoneForms)) out.push(MY_FORMS);
  if (signOffPending && (has('district_pastor') || has('associate_pastor')) && view === 'district') out.push(SIGN_OFF);
  if (canReports) out.push(REPORTS);
  if (can('reports.fill.district') || can('structure.rename')) out.push(CHURCHES);
  if (can('treasurers.approve') && view === 'district') out.push(APPROVALS);
  if (can('staff.view')) out.push(STAFF);
  if (canAnnounce) out.push(ANNOUNCEMENTS);
  return out;
}

/** The path of this account's Home entry: the console for an IT admin, else the dashboard (L285.3). */
export const homePath = (roles: readonly string[], can: (permission: string) => boolean): string =>
  navFor({ roles, can })[0].href.replace('/(app)', '');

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
  // Not over Reports or a report either: it covered the Edit and Fix and resend buttons and the History on a phone.
  return !/^\/(forms|sign-off|reports)(\/|$)/.test(pathname);
}
