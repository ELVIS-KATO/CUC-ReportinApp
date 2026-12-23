<?php

namespace App\Support;

/**
 * The role and permission catalogue and the grant of permissions to roles (docs/p1/DESIGN.md 1.2,
 * RBAC_MATRIX.md). Code checks permissions, never role names, except for data scope. Actions marked
 * "Rec" in the matrix also need RecipientResolver to say the user receives the form.
 */
final class Access
{
    public const SYSTEM_OWNER = 'system_owner';

    public const IT_ADMIN = 'it_admin';

    public const PRESIDENT = 'president';

    public const EXECUTIVE_SECRETARY = 'executive_secretary';

    public const EXECUTIVE_TREASURER = 'executive_treasurer';

    public const OFFICER_ASSISTANT = 'officer_assistant';

    public const DEPARTMENTAL_DIRECTOR = 'departmental_director';

    public const ZONE_LEADER = 'zone_leader';

    public const DISTRICT_PASTOR = 'district_pastor';

    public const ASSOCIATE_PASTOR = 'associate_pastor';

    public const CHURCH_TREASURER = 'church_treasurer';

    public const DELEGATED_USER = 'delegated_user';

    /** Role key => English label. */
    public const ROLES = [
        self::SYSTEM_OWNER => 'System Owner',
        self::IT_ADMIN => 'IT Administrator',
        self::PRESIDENT => 'President',
        self::EXECUTIVE_SECRETARY => 'Executive Secretary',
        self::EXECUTIVE_TREASURER => 'Executive Treasurer',
        self::OFFICER_ASSISTANT => 'Officer Assistant',
        self::DEPARTMENTAL_DIRECTOR => 'Departmental Director',
        self::ZONE_LEADER => 'Zone Leader',
        self::DISTRICT_PASTOR => 'District Pastor',
        self::ASSOCIATE_PASTOR => 'Associate Pastor',
        self::CHURCH_TREASURER => 'Church Treasurer',
        self::DELEGATED_USER => 'Delegated User',
    ];

    /** Global roles (no conference): the system owners. */
    public const GLOBAL_ROLES = [self::SYSTEM_OWNER];

    public const OFFICERS = [self::PRESIDENT, self::EXECUTIVE_SECRETARY, self::EXECUTIVE_TREASURER];

    /** May approve or reject registrations, except church treasurers (D19, D37). */
    public const APPROVERS = [self::IT_ADMIN];

    /** The platform's administrators: no report content and no giving outside an intervention (D2, D62). */
    public const ADMIN_ROLES = [self::IT_ADMIN, self::SYSTEM_OWNER];

    /**
     * Roles that cannot be combined with the IT admin account (D19, DESIGN 1.1). New combinations are
     * refused (postings, assistants, delegations); combinations made before phase 1 are only reported
     * by access:report-conflicts, never changed.
     */
    public const NOT_WITH_IT_ADMIN = [
        self::PRESIDENT, self::EXECUTIVE_SECRETARY, self::EXECUTIVE_TREASURER, self::DEPARTMENTAL_DIRECTOR,
        self::DISTRICT_PASTOR, self::ASSOCIATE_PASTOR, self::ZONE_LEADER, self::CHURCH_TREASURER,
        self::OFFICER_ASSISTANT, self::DELEGATED_USER,
    ];

    /**
     * N9 (recommended, unconfirmed): officers no longer read the security audit log; each report's own
     * history stays visible to them. Set to true to give it back (one line, then re-run the seeder).
     */
    public const OFFICERS_READ_AUDIT_LOG = false;

    public const PERMISSIONS = [
        'reports.fill.district', 'reports.fill.zone', 'reports.fill.church',
        'reports.view.district', 'reports.view.zone', 'reports.view.church', 'reports.view.seen_by', 'reports.view.all',
        'reports.export', 'reports.edit_submitted', 'reports.request_edit',
        'reports.return', 'reports.mark_received', 'reports.waive', 'reports.sign_off',
        'giving.view', 'treasurers.approve', 'staff.view',
        'structure.rename', 'structure.manage',
        'users.manage', 'users.approve', 'postings.manage', 'departments.manage', 'it_admins.manage',
        'forms.design', 'forms.request', 'form_audiences.manage',
        'announcements.send', 'reminders.send', 'delegations.manage', 'targets.manage', 'audit.view',
        'edit_requests.decide', 'interventions.request', 'interventions.decide',
        'settings.manage', 'reporting_policies.manage', 'currencies.manage', 'backups.manage', 'data.purge',
        'conferences.manage', 'demo.manage', 'system.portal',
    ];

    /** Old permission name => new name, renamed in place by the p1 migration so direct grants survive. */
    public const RENAMED_PERMISSIONS = [
        'users.update' => 'users.manage',
        'departments.create' => 'departments.manage',
        'forms.design.any' => 'forms.design',
        'reports.view.owned_forms' => 'reports.view.seen_by',
    ];

    /** Old permissions removed outright (merged into another or replaced by a flow). */
    public const REMOVED_PERMISSIONS = ['users.reset_password', 'forms.design.own', 'reports.reopen'];

    private const IT_ADMIN_GRANTS = [
        'staff.view', 'structure.rename', 'structure.manage',
        'users.manage', 'users.approve', 'postings.manage', 'departments.manage',
        'forms.design', 'form_audiences.manage',
        'announcements.send', 'reminders.send', 'delegations.manage', 'audit.view',
        'edit_requests.decide', 'interventions.request',
        'settings.manage', 'reporting_policies.manage', 'currencies.manage', 'backups.manage',
        // N14 (recommended, unconfirmed): hard purge of soft-deleted rows stays with the IT admin.
        // Remove this one line to take it away (then re-run the seeder).
        'data.purge',
    ];

    private const OFFICER_GRANTS = [
        'reports.view.all', 'reports.export', 'reports.return', 'reports.mark_received', 'reports.waive',
        'giving.view', 'staff.view', 'structure.rename', 'forms.request',
        'announcements.send', 'reminders.send', 'targets.manage', 'interventions.decide',
    ];

    private const PASTOR_GRANTS = [
        'reports.fill.district', 'reports.fill.church', 'reports.view.district', 'reports.export',
        'reports.edit_submitted', 'reports.request_edit', 'reports.return', 'reports.sign_off',
        'giving.view', 'treasurers.approve', 'structure.rename',
    ];

    /** @return array<string, list<string>> role => permissions */
    public static function grants(): array
    {
        $officers = self::OFFICERS_READ_AUDIT_LOG ? [...self::OFFICER_GRANTS, 'audit.view'] : self::OFFICER_GRANTS;

        return [
            self::SYSTEM_OWNER => ['it_admins.manage', 'interventions.request', 'audit.view', 'conferences.manage', 'demo.manage', 'system.portal'],
            self::IT_ADMIN => self::IT_ADMIN_GRANTS,
            self::PRESIDENT => $officers,
            self::EXECUTIVE_SECRETARY => $officers,
            self::EXECUTIVE_TREASURER => $officers,
            self::OFFICER_ASSISTANT => ['reports.view.all', 'reports.export'],
            self::DEPARTMENTAL_DIRECTOR => [
                'reports.view.seen_by', 'reports.export', 'reports.return', 'reports.mark_received', 'reports.waive',
                'forms.request', 'announcements.send', 'interventions.decide',
            ],
            self::ZONE_LEADER => ['reports.fill.zone', 'reports.view.zone', 'reports.export'],
            self::DISTRICT_PASTOR => self::PASTOR_GRANTS,
            self::ASSOCIATE_PASTOR => self::PASTOR_GRANTS,
            self::CHURCH_TREASURER => [
                'reports.fill.church', 'reports.view.church', 'reports.export',
                'reports.edit_submitted', 'reports.request_edit', 'reports.sign_off', 'giving.view',
            ],
            self::DELEGATED_USER => [],
        ];
    }
}
