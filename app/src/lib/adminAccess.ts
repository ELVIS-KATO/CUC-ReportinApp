/**
 * Who may open the admin pages (G8, L228), pure: the permission the screen needs, the same check the menu and
 * the console's cards use. Anyone else is sent to Home, so typing the address shows nothing.
 *
 * Phase 11: the pages outside the console (pastors' approvals, the treasury workspace, auditors, targets).
 */
type Can = (permission: string) => boolean;

/** Permissions that open at least one console page (the IT admin's Home). */
export const ADMIN_PERMISSIONS = ['users.manage', 'departments.manage', 'delegations.manage', 'currencies.manage', 'settings.manage', 'audit.view', 'data.purge', 'structure.manage', 'interventions.request', 'postings.manage', 'edit_requests.decide', 'reporting_policies.manage', 'users.approve', 'backups.manage', 'forms.design', 'support.manage'];

/** First path segment after `/admin`, to the permissions any one of which opens it. */
const PAGES: Record<string, readonly string[]> = {
  users: ['users.manage'],
  teams: ['departments.manage', 'users.manage', 'delegations.manage'],
  structure: ['structure.manage'],
  settings: ['settings.manage'],
  translations: ['settings.manage'],
  terminology: ['settings.manage'],
  reference: ['currencies.manage'],
  system: ['audit.view', 'settings.manage', 'data.purge'],
  audit: ['audit.view'],
  security: ['audit.view'],
  status: ['settings.manage'],
  support: ['support.manage'],
  forms: ['forms.design'],
  interventions: ['interventions.request'],
  postings: ['postings.manage'],
  'edit-requests': ['edit_requests.decide'],
  reporting: ['reporting_policies.manage'],
  approvals: ['users.approve'],
  backups: ['backups.manage', 'system.portal'],
  'deletion-requests': ['users.manage'],
};

/** Pages outside `/admin`: two addresses that moved into the console, and the recipients' access requests. */
const OTHERS: Record<string, readonly string[]> = {
  approvals: ['users.approve'],
  backups: ['backups.manage', 'system.portal'],
  // L245.4: the recipients' side, outside the console.
  'access-requests': ['interventions.decide'],
  // D101: the officers' dashboard, on a page of its own.
  overview: ['reports.view.all'],
  // Phase 11.
  'treasurer-approvals': ['treasurers.approve'],
  workspace: ['treasury.workspace'],
  audit: ['audit.findings.raise', 'audit.periods.mark'],
  auditors: ['auditors.assign'],
  targets: ['targets.manage'],
  treasury: ['givers.view', 'reports.fill.church'],
};

/** The analysis (#20, L315.5.10): the server says who may read it, on `/me`. */
export const mayOpenAnalysis = (user: { abilities?: { treasury_analysis?: boolean } } | null | undefined): boolean => user?.abilities?.treasury_analysis === true;

/** True for a path that is not an admin page. A path may carry the `(app)` group and a query. */
export function mayOpen(path: string, can: Can): boolean {
  const [first, second] = path.split('?')[0]!.split('/').filter((s) => s !== '' && s !== '(app)');
  if (first === 'admin') return (second ? PAGES[second] ?? ADMIN_PERMISSIONS : ADMIN_PERMISSIONS).some(can);
  return first && OTHERS[first] ? OTHERS[first].some(can) : true;
}
