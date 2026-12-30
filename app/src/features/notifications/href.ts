/** A notification and where it opens, pure (no react-native), so it is unit-tested in node. */
export type AppNotification = {
  id: number;
  type: string;
  title: string;
  body: string | null;
  data: { submission_id?: number; delegation_id?: number; announcement_id?: number; [k: string]: unknown } | null;
  read_at: string | null;
  created_at: string;
};

/**
 * Where a notification opens. Report notifications open the report; a granted delegation
 * (D67, sent to the officer who asked) opens Reports, where the district's reports now show
 * who may fill them. Officers have no delegation screen of their own.
 */
export function notificationHref(n: Pick<AppNotification, 'type' | 'data'>): string | null {
  // A push carries `data` alone; it names the type there (phase 9). Older ones do not.
  const type = n.type || (typeof n.data?.type === 'string' ? n.data.type : '');
  // L274.3: the IT admin's notices of maintenance have nothing to open.
  if (type === 'maintenance_started' || type === 'maintenance_ended') return null;
  // G9, before `submission_id`: notices written earlier still carry one. A request opens the decision
  // (the recipients' Access requests), a decision opens the requester's own request.
  const iid = n.data?.intervention_id;
  if (Number.isInteger(iid)) {
    const decided = type === 'intervention_decided' || (!type && n.data?.decision !== undefined);
    return decided ? `/(app)/admin/interventions?id=${iid}` : `/(app)/access-requests?id=${iid}`;
  }
  // L247: the IT admin's notice names the request, not the report.
  if (Number.isInteger(n.data?.edit_request_id)) return '/(app)/admin/edit-requests';
  // L254.2: the IT admin's notice opens the queue; the person's opens their Profile.
  if (Number.isInteger(n.data?.deletion_request_id)) {
    const decided = type === 'account_deletion_decided' || (!type && n.data?.decision !== undefined);
    return decided ? '/(app)/profile?tab=security' : '/(app)/admin/deletion-requests';
  }
  // L242.4: a failed backup.
  if (Number.isInteger(n.data?.backup_id)) return '/(app)/admin/backups';
  // L342.1: an Audited mark waits in the Executive Treasurer's workspace; her decision opens the church's marks.
  if (type === 'period_audit_awaiting') return '/(app)/workspace?tab=audit_marks';
  if (Number.isInteger(n.data?.audited_period_id) && Number.isInteger(n.data?.church_id)) return `/(app)/audit/${n.data?.church_id}?tab=audited`;
  const sid = n.data?.submission_id;
  if (Number.isInteger(sid)) return `/(app)/reports/${sid}`;
  const aid = n.data?.announcement_id;
  if (Number.isInteger(aid)) return `/(app)/announcements?id=${aid}`;
  if (type === 'delegation_granted') return '/(app)/reports';
  // L265.2: the officer's card is on Home; whoever prepared it goes to the tab it was prepared on.
  if (type === 'assistant_seat_requested' || type === 'delegation_requested') return '/(app)/dashboard';
  if (Number.isInteger(n.data?.assistant_seat_id)) return '/(app)/dashboard';
  if (type === 'confirmation_declined' || type === 'confirmation_lapsed') {
    return `/(app)/admin/teams?tab=${n.data?.kind === 'delegation' ? 'delegations' : 'assistants'}`;
  }
  const security = '/(app)/profile?tab=security';
  if (type === 'security_new_device' || type === 'security_second_step_changed') return security;
  // Phase 9's account changes: by type, else by `change` or `session_id` alone (a push without a type).
  const change = n.data?.change;
  if (typeof change === 'string') return ['posting_changed', 'assistant_seated', 'delegation_granted'].includes(change) ? '/(app)/profile?tab=overview' : security;
  return Number.isInteger(n.data?.session_id) ? security : null;
}

/** Where a tapped push notification opens (L203.4): the push carries the in-app notification's `data`. */
export function pushHref(data: unknown): string | null {
  if (!data || typeof data !== 'object') return null;
  return notificationHref({ type: '', data: data as AppNotification['data'] });
}
