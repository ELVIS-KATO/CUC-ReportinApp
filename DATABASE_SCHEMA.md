# Database schema

MariaDB, database `cuc_v3` (tests: `cuc_v3_testing`; phase 11's worktree `cuc_v3_testing_p11`). 15 migration files in `api/database/migrations/`, 44 tables. Generated from `information_schema` on 21 December 2026 (phase 0 baseline); the migrations are the source of truth.

Conventions: money `DECIMAL(20,4)` with a currency code; every tenant table carries `conference_id` with a global scope; soft deletes (`deleted_at`) everywhere except `audit_logs`.

## Change log

Every new migration is described here **before** it is written: date, phase, file name, tables and columns added or changed, reason and D-numbers, and how existing data is kept.

| Date | Phase | Migration | Change | Why |
|---|---|---|---|---|
| 2026-12-30 | final | `2026_12_30_300004_grant_system_owners_report_reading.php` | Data only (spatie rows), no schema change: the `system_owner` role gains `reports.view.all`, `reports.export` and `giving.view` (read only; nothing that writes). On a fresh database the seeder grants them from `Access::grants()`. The permission cache is cleared. `down()` removes the three grants. | D101 (Q33), L341.8, L342.3 |
| 2026-12-30 | final | `2026_12_30_300003_fold_hope_tv_into_hope_channel.php` | Data only, no schema change (frozen constants, no app code), in one transaction: (1) each conference's `money.fund_columns` row: `hope_tv` leaves the list; `hope_channel` stays (or `hope_tv` is renamed to it when it is alone), active when either was; its English label becomes "Hope Channel TV Uganda" only while it is still a seeded one ("Hope Channel" or "Hope TV"), so a label the IT admin changed is kept; a list with neither, or with only a relabelled `hope_channel`, is not written. (2) `treasury_week_totals`: a live `hope_tv` fund line becomes a `hope_channel` line, or, when its report already has a live `hope_channel` line, its `amount`, `remitted` and `retained` are added to that line in SQL (`cast(? as decimal(20,4))`, never through a float) and the `hope_tv` line is soft-deleted. (3) `dashboard.figures`: a treasury source naming `hope_tv` names `hope_channel`. Stored report answers are not rewritten (a report keeps its version's columns, D45). `down()` does nothing (folded lines cannot be split). | D100, L342.2 |
| 2026-12-30 | final | `2026_12_30_300002_add_audit_period_approve_permission.php` | Data only (spatie rows), no schema change: the permission `audit.periods.approve`, granted to the `executive_treasurer` role of every conference. The permission cache is cleared. `down()` removes the permission and its grants. | D97 (P53), L342.1 |
| 2026-12-30 | final | `2026_12_30_300001_add_approval_to_audited_periods.php` | Additive: `audited_periods` gains `status` varchar(10) not null default `awaiting` (`awaiting`, `approved`, `returned`), `approved_by` FK → `users` null, `approved_at` timestamp null, `approve_note` varchar(1000) null, `returned_by` FK → `users` null, `returned_at` timestamp null, `return_reason` varchar(1000) null, after `note`, and index `audited_periods_status_index (conference_id, status)`. Existing marks take `awaiting` from the default: they wait for the Executive Treasurer too (B27), and keep their lock meanwhile. A returned mark is soft-deleted with its status kept (the record stays; the unique `(church_id, period_id, alive_key)` lets the auditor mark the period again). `down()` drops the index, the two foreign keys and the columns. | D97 (P53), L341.7, L342.1 |
| 2026-12-31 | p11 | `2026_12_30_200010_add_outcome_reason_to_audit_findings.php` | Adds `audit_findings.outcome_reason` varchar(20), nullable, after `outcome`: `row_removed` when a confirmed finding closed `not_applied` because the row its correction names was gone, else null. Existing rows keep null (no finding has closed that way before: L336.8 refused such a confirmation). `down()` drops the column. | L336.9 |
| 2026-12-31 | p11 | `2026_12_30_200009_name_finding_rows.php` | Data only, no schema change: an `audit_findings` row whose `path` or `correction.path` names a repeating-table row by place (`cash_book.3.fund_tithe`, inside blocks `<section>.<block>.<table>.3…`) gets the `~<id>` path of the row at that place in its report's current answers (the layout from the report's `form_versions.definition`; the rules frozen in the migration, no app code), **only when that is sure to be the same row (L337.7)**: a correction is converted only when the cell at its place still holds its `old` (numbers compared by value, a giver cell by its keys); a finding's own `path` is converted when its report has no `edit`, `audit_adjustment`, `return` or `resubmit` revision created at or after the finding's `created_at` (a returned report takes draft saves that write no revision, L338.1), or when it names the row of a correction converted with it. Anything else, a row without an id, or a place the report no longer holds, is left as it is (resolved by place, as before). Corrected in place before release (L337.7). Only `path` and `correction` are updated, through the query builder, in chunks of 200 by id, and only while the finding's `updated_at`, `path` and status are as read: no model events, so statuses, values, timestamps and audit rows are untouched. Idempotent: an id path is never changed. `down()` does nothing. Runs after 200008, which gave every stored row its id. | L336.8 |
| 2026-12-31 | p11 | `2026_12_30_200008_name_repeating_rows.php` | Data only, no schema change: every `submissions.answers` row of a `repeating_table` (top level and inside each block of a `blocks` section, the blocks `_meta` and `_totals` excepted; `_` keys such as `_totals` are not rows) gets `_row`, a random id of 10 characters `[a-z0-9]`, the rules of `SubmissionService::withRowIds` frozen in the migration (no app code): a valid id is kept, a row without one, or whose id an earlier row of its table holds, gets a new one. The table layout is read from the submission's own `form_versions.definition`. Drafts, returned and sent reports alike, soft-deleted ones too. Idempotent: a submission whose rows all hold valid distinct ids is not written. A query-builder update of `answers` only, in chunks of 200 by id, and only while the report's `answers_version` and `updated_at` are still as read (a save made meanwhile on a live site is never overwritten; that save named its rows itself): no model events, so `answers_version`, `updated_at`, status, figures, revisions and audit rows are untouched. Revision snapshots, offline copies and `_meta.removed` are kept as they are (read for printing and history only, never edited by path). `down()` does nothing (the ids are harmless). | L335, L336.2 |
| 2026-12-30 | p11 | `2026_12_30_200007_seed_fund_columns.php` | Data only, no schema change: for each conference whose `money.fund_columns` setting row is missing or holds `[]`, the 15 funds of every paper (L304.1, D91) in the cash book's order, each active, with their kinds and the `combined_offering` group (frozen constants in the migration, no app code). A conference that already saved its own list is left as it is. `down()` removes only a row still equal to the seeded list. | D91, D92, L304.1 |
| 2026-12-30 | p11 | `2026_12_30_200006_add_phase11_roles_and_permissions.php` | Data only (spatie rows), no schema change: the role `church_auditor` in every conference, and the permissions `givers.view`, `givers.manage`, `givers.merge.confirm`, `givers.rights.log`, `givers.rights.carry_out`, `treasury.workspace`, `treasury.manage`, `auditors.assign`, `audit.findings.raise`, `audit.findings.answer`, `audit.findings.confirm`, `audit.periods.mark`, granted as `RBAC_MATRIX.md` says (the auditor also gets `giving.view` and `reports.export`). No other grant is touched. The permission cache is cleared. `down()` removes the grants, the permissions and the role (only when no account holds it). | D2, D51, L303, L309, L310 |
| 2026-12-30 | p11 | `2026_12_30_200005_create_audit_tables.php` | New tables `auditor_assignments` (with the Executive Treasurer's confirmation columns, L310.2), `audit_findings` and `audited_periods` ("Tables and columns added in phase 11"). No existing data. `down()` drops them. | D51, L310, L265.10 |
| 2026-12-30 | p11 | `2026_12_30_200004_create_treasury_week_totals_table.php` | New table `treasury_week_totals` (below): the per-fund totals of each final weekly report, read by the roll-ups. No existing data (no weekly form is published). `down()` drops it. | D13, L307 |
| 2026-12-30 | p11 | `2026_12_30_200003_add_treasury_columns.php` | Additive, nullable, no data change: `churches.treasury_live_from` date, `submissions.conference_receipt` json, `attachments.banking_date` date, `attachments.amount` decimal(20,4), `attachments.currency_code` varchar(8). Existing rows keep nulls. `down()` drops the columns. | L305.2, L305.4, L307.4 |
| 2026-12-30 | p11 | `2026_12_30_200002_create_church_local_funds_table.php` | New table `church_local_funds` (below): a church's own local funds heading the cash book's blank columns. No existing data. `down()` drops it. | L304.2, P49 |
| 2026-12-30 | p11 | `2026_12_30_200001_create_givers_tables.php` | New tables `givers`, `giver_merge_proposals` and `giver_rights_requests` (below): the givers list per church with its notice and consent, merges, and rights requests. No existing data. `down()` drops them. | D32, D47, D93, L303 |
| 2026-12-30 | p10 | `2026_12_30_100009_create_owner_alerts_sent_table.php` | New platform table `owner_alerts_sent` (below): one row per owner alert sent, its kind, the level that received it and the time, never the email's content. No existing data. `down()` drops the table. | L276.6 |
| 2026-12-30 | p10 | `2026_12_30_100008_create_maintenance_windows_table.php` | New platform table `maintenance_windows` (below): maintenance mode with its message, kept in the database (not `artisan down`, which would stop the portal and the scheduler too). On while a row has no `ended_at`. No existing data. `down()` drops the table. | L274.3 |
| 2026-12-30 | p10 | `2026_12_30_100007_create_incidents_tables.php` | Two new platform tables, `incidents` and `incident_steps` (below): the breach checklist (D47). Never deleted. No existing data. `down()` drops both tables. | D47, L271.3 |
| 2026-12-30 | p10 | `2026_12_30_100006_create_security_findings_table.php` | New table `security_findings` (below): what `security:scan` found, stored once per rule, subject and window, with the owner's review. No existing data. `down()` drops the table. | L271.2 |
| 2026-12-30 | p10 | `2026_12_30_100005_create_device_sync_states_table.php` | New tenant table `device_sync_states` (below): the offline queue's health per session, from `POST /me/sync-health`; a row goes with its token (FK on delete cascade). No existing data. `down()` drops the table. | L270.6 |
| 2026-12-30 | p10 | `2026_12_30_100004_create_server_samples_table.php` | New platform table `server_samples` (below): load, memory and disks every 5 minutes, the database and `storage/app` sizes hourly; kept 400 days. No existing data. `down()` drops the table. | L268.5 |
| 2026-12-30 | p10 | `2026_12_30_100003_create_request_samples_table.php` | New table `request_samples` (below): D90's sampled request log, copied from the request lines by `requests:aggregate`; kept 30 days. No existing data. `down()` drops the table. | D90, L268.2, L270.7 |
| 2026-12-30 | p10 | `2026_12_30_100002_create_request_stats_hourly_table.php` | New platform table `request_stats_hourly` (below): per route pattern, method and hour, the counts, durations and a duration histogram; kept 400 days. No existing data. `down()` drops the table. | D90, L268.2, L268.4 |
| 2026-12-30 | p10 | `2026_12_30_100001_add_app_version_to_personal_access_tokens.php` | Additive, no data change: `personal_access_tokens` gains `app_version` varchar(20) null and `app_build` varchar(40) null, the `X-App-Version` parts the session was last used with (L270.5). Existing tokens keep null until their next request with the header. `down()` drops the two columns. | L270.5 |
| 2026-12-29 | p9 | `2026_12_29_980002_add_subject_index_to_audit_logs.php` | Index only, no data change: `audit_logs` gains `audit_logs_subject_index (subject_type, subject_id)`. It serves the readers that look an entry up by what it is about, without the person: an intervention's views (`intervention.view` on its report), the audit log's `subject_type`/`subject_id` filter and a report's history, which would otherwise read every row of the conference; the log is never deleted and grows for 20 years (D55). In place and non-blocking on MariaDB. `down()` drops the index. | D55, L265.4 |
| 2026-12-29 | p9 | `2026_12_29_980001_add_confirmation_to_seats_and_delegations.php` | Additive, with a data step. `officer_assistants` gains `confirmation` varchar(12) not null default `pending` (`pending`, `confirmed`, `declined`, `lapsed`), `prepared_by` bigint unsigned null FK → `users` (the IT admin who prepared the seat; null on older rows), `lapses_at` timestamp null and `decided_at` timestamp null, and the index `officer_assistants_confirmation_index (conference_id, confirmation)`. `delegations` gains `confirmation`, `lapses_at` and `decided_at` (the same; `granted_by` already names who prepared it, `requested_by` the officer who confirms) and `delegations_confirmation_index (conference_id, confirmation)`. Existing rows are set to `confirmed` with `decided_at` = `created_at`, so every live seat and delegation stays live; a new row is `pending` unless the code says otherwise (fail closed). `down()` drops the columns and indexes. | L265.2, D19, D62, D67, L241 |
| 2026-12-29 | p9 | `2026_12_29_970003_add_support_manage_permission.php` | Data only (spatie permission rows), no schema change: the permission `support.manage`, granted to `it_admin` in every conference. The permission cache is cleared. No other grant is touched. `down()` removes the permission and its grants. | L253.1 |
| 2026-12-29 | p9 | `2026_12_29_970002_create_support_issues_table.php` | New table `support_issues` (below): the IT admin's support log. No existing data. `down()` drops the table. | L251.5, L253 |
| 2026-12-29 | p9 | `2026_12_29_970001_create_scheduled_task_runs_table.php` | New table `scheduled_task_runs` (below): the last run of each scheduled command, written by the scheduler's hooks, read by `GET /admin/system/status`. One row per command, updated in place (not one row per run). No existing data. `down()` drops the table. | L252.1 |
| 2026-12-29 | p9 | `2026_12_29_960002_create_account_deletion_requests_table.php` | New table `account_deletion_requests` (below): a person's request to close their own account, and the IT admin's decision. No existing data. `down()` drops the table. | L254.2 |
| 2026-12-29 | p9 | `2026_12_29_960001_add_policy_approval_department_retirement_target_currency.php` | Additive. `reporting_policies` gains `approved_by` varchar(200) null, `approval_reference` varchar(100) null and `approved_on` date null: who approved a policy, the minute or letter, and the day (L256.15). Existing rows keep nulls: they were written before an approval was asked for, and their audit entries hold none either. `departments` gains `retired_on` date null, the first day the unit is no longer listed, as for zones, districts and churches (L19); existing rows keep null (none is retired). `targets` gains `currency` varchar(8) null; existing rows are filled with their conference's `conferences.default_currency`, the currency their value was always read in. `down()` drops the five columns. | L248.1, L248.2, L249, L256.15 |
| 2026-12-29 | p9 | `2026_12_29_950001_add_suspension_and_grant_end_columns.php` | Additive, no data change. `users` gains `suspended_until` date null (the last day of a suspension, a conference calendar date) and `suspension_reason` varchar(500) null (shown to the IT admin, never at sign-in); both are null unless `status` is `suspended` (a new value of the existing varchar(16) `status`, no column change). `edit_requests` gains `ended_at` timestamp null and `ended_by` bigint unsigned null (FK → `users`): a live grant ended early by the IT admin; `grant_ends_at` is then set to that moment, so every reader of a live grant sees it end. Existing rows keep nulls: no account is suspended and no grant was ended early. `down()` drops the four columns. | L246.4, L247.2 |
| 2026-12-28 | p9 | `2026_12_28_910004_add_conference_action_index_to_audit_logs.php` | Index only, no data change: `audit_logs` gains `audit_logs_conference_action_index (conference_id, action)`. It serves the audit log's scope with an action prefix or category (`GET /admin/audit-logs`, L243.1: `conference_id = ? AND (action LIKE 'auth.%' OR …)`, newest first) and the filter menu's distinct actions (`GET /admin/audit-logs/actions`), which would otherwise read every row of the conference; the log is never deleted and grows for 20 years (D55). In place and non-blocking on MariaDB. The `conference_id` foreign key keeps the baseline `(conference_id, created_at)` index. `down()` drops the index. | D55, G5, L243 |
| 2026-12-28 | p9 | `2026_12_28_910003_add_privileged_account_permissions.php` | Data only (spatie permission rows), no schema change: two permissions, `accounts.privileged.manage` (granted to `system_owner`, team 0) and `account_changes.view` (granted to `president`, `executive_secretary` and `executive_treasurer` in every conference). The permission cache is cleared. Existing grants are not touched; nothing is removed from any role. `down()` removes the two permissions and their grants. | L241.1, L241.2, L256.4 |
| 2026-12-28 | p9 | `2026_12_28_910002_add_status_and_encryption_to_backups.php` | `backups` gains the run's state and proof (below, "Columns added in phase 9"): `status`, `kind` (`schedule` or `manual`; the API calls it `trigger`, a word MariaDB reserves), `file_name`, `encrypted`, `sha256` (of the file), `plain_sha256` (of the gzip inside), `error_code`, `manifest` (rows per table), `started_at`, `finished_at`, `duration_ms`, index `backups_status_started_index (status, started_at)`; `path` becomes nullable (a failed run has no file). Backfill, frozen SQL: existing rows (plaintext dumps made before phase 9) keep `status = succeeded` and `encrypted = 0`, get `kind = schedule` when `created_by` is null (else `manual`), `file_name` = the last part of `path`, and `started_at` = `finished_at` = `created_at`. Nothing is deleted: those rows answer `409 backup_not_encrypted` and the retention sweep never touches them (L256.12). New table `backup_restore_tests` (below), platform-wide like `backups`. `down()` drops the table and the new columns; `path` stays nullable. | G1, L242, L256.12, L256.13 |
| 2026-12-28 | p9 | `2026_12_28_910001_set_explicit_defaults_on_first_timestamps.php` | Column definitions only, no data change (L257.5). On MariaDB with `explicit_defaults_for_timestamp` off, the first NOT NULL timestamp of a table that names no default gets `DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP`, so any update of the row, a soft delete included, rewrote it. Four columns had that: `submission_signoffs.signed_at`, `submission_receipts.received_at`, `form_version_approvals.decided_at`, `revoked_tokens.revoked_at`. Each is redefined `timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP` with no ON UPDATE (`->useCurrent()->change()`); each stays NOT NULL and keeps its index; the stored values are not touched. The fix is right on every MariaDB and MySQL version, whatever the setting. A guard test (`Phase9TimestampsTest`) reads `information_schema.COLUMNS` and fails when any column other than `updated_at` has `on update` in `EXTRA`. `down()` is a no-op: the old definition is the fault. | D3, L257.5 |
| 2026-12-28 | p9 | `2026_12_28_900001_add_second_step_to_users.php` | `users` gains the second step's columns (below, "Columns added in phase 9"): the authenticator secret (`totp_secret`, encrypted with the app key), when it was confirmed, the last TOTP step used (no code twice), a pending secret while it is being set up, its expiry and tries, the recovery codes (HMAC-SHA256 hashes only, never the codes) and `email_fallback_blocked_until` (L238.7). All nullable or with a default: existing accounts have no second step until they enrol. `down()` drops the columns. | D46, L238 |
| 2026-12-28 | p9 | `2026_12_28_900002_create_login_challenges_table.php` | New table `login_challenges` (below): the short challenge a right password returns to an enrolled account instead of a token (10 minutes, 5 tries), stored by its sha256 hash, with the email code's HMAC when one was sent. **No soft deletes**: it holds secrets, which must be gone when deleted; pruned daily one day after it expired (`model:prune`). No existing data is touched. | D46, L238.3, L238.7, L256.18 |
| 2026-12-28 | p9 | `2026_12_28_900003_add_session_details_to_personal_access_tokens.php` | `personal_access_tokens` gains `client`, `session_class`, `device_id_hash`, `label` and `ip_hint` (below): each token is one session with its class and limits (L239.2), its device (only the sha256 of the device id) and what the device list shows. Existing tokens keep NULL and are read as `web` sessions of the strictest class (L256.1). `down()` drops the columns. | D46, L239, L256.1, L256.3 |
| 2026-12-28 | p9 | `2026_12_28_900004_create_sign_in_devices_table.php` | New table `sign_in_devices` (below): the devices each account has signed in from, by the sha256 of the device id, so a sign-in from a new one is told (L239.4). **No soft deletes**, like `personal_access_tokens`: forgetting a device must forget it. No existing data is touched. | D46, L239.4 |
| 2026-12-28 | p9 | `2026_12_28_900005_create_sign_in_locks_table.php` | New table `sign_in_locks` (below): the growing lockouts of L240.2, per sign-in identifier (known accounts and unknown names alike, by the sha256 of the normalised identifier) and per account for the second step; the user's id when the account is known, so the IT admin can list and unlock locked accounts. **No soft deletes**: an unlock clears the lock; rows are pruned 7 days after their last lock ended. The failure counts within 15 minutes stay in the cache (the rate limiter), as before. No existing data is touched. | D46, L240.2 |
| 2026-12-28 | p7 | `2026_12_28_700006_create_revoked_tokens_table.php` | New table `revoked_tokens` (below): the sha256 hash of each token deleted when an account is deactivated or rejected, so a request still bearing one answers `401 account_deactivated` or `account_rejected` and the app wipes that person's local data. Written in the same transaction as the token deletion; a password reset or a sign-out writes nothing (L205). **No soft deletes** (L207.1): it is a log, pruned daily after 180 days (`model:prune`). No existing data is touched; `down()` drops the table. | AGENT_PROMPT offline wipe, L205, L207 |
| 2026-12-27 | p7 | `2026_12_27_700005_add_announcement_id_to_app_notifications.php` | `app_notifications` gains `announcement_id` bigint unsigned NULL, after `type`, FK → `announcements` (on delete set null), index `app_notifications_announcement_index (announcement_id)`: the announcement a notification tells about, so hide, unhide, delete and edit find its notifications without reading every row's JSON (G5, L200). Backfill, frozen SQL: every `type = 'announcement'` row whose `data.announcement_id` names an existing announcement (soft-deleted included) gets that id; then the rows of announcements already hidden or deleted are withdrawn (`deleted_at` set) so they leave the inbox as later ones will. Other rows keep NULL. `down()` restores the withdrawn rows whose announcement is hidden or deleted (`deleted_at` back to NULL for those only), then drops the key, the index and the column. | D40, L200, G5 |
| 2026-12-27 | p7 | `2026_12_27_700004_add_announcements_moderate_permission.php` | Data only, frozen constants. Adds the permission `announcements.moderate` (guard `web`) when missing and grants it to every role named `it_admin` (every conference): the IT admin may edit, publish, hide, unhide and delete any author's announcement and list them all; everyone else acts only on their own (G1 to G3, L200). No other grant changes; `Access::grants()` carries the same line, so a new conference's seed gives it too. Clears the permission cache. `down()` removes the grant rows and the permission. | D19, L200, G2, G3 |
| 2026-12-27 | p7 | `2026_12_27_700003_add_denominator_key_to_form_home_stats.php` | `form_home_stats` gains `denominator_key` varchar(191) NULL, after `field_key`: the denominator of a `ratio` statistic (L198), a metric key or a matrix cell `<section>.<row>.<column>` of the same form; `field_key` is then the numerator. NULL for every other kind; existing rows keep NULL. `down()` soft-deletes the `ratio` rows (their kind cannot stand without the column), then drops the column. | D41, L198 |
| 2026-12-27 | p7 | `2026_12_27_700002_add_attachment_details_to_announcements.php` | `announcements` gains `attachment_name` varchar(255) NULL (the uploaded file's own name, shown in the inbox and the Sent list), `attachment_mime` varchar(100) NULL and `attachment_size` int unsigned NULL (bytes), after `attachment_path`. Existing rows keep NULL (the app shows "Attachment"); the stored files are unchanged. `down()` drops the three columns. | L200 |
| 2026-12-27 | p7 | `2026_12_27_700001_soft_delete_giving_metrics.php` | Data only, frozen logic (no app code), no schema change. For every form version (soft-deleted included) whose definition has a section with `personal_data: "giving"` (or such a section inside a `blocks` section's `block_sections`), soft-deletes (`deleted_at` = now) the live `metrics` rows of that version's submissions that came from it: `field_key` whose part before the first `.` is the section's key (for an inner section of blocks: the inner section's key, with a non-NULL `row_key`). Members' giving is then in no aggregate (D2, G9); `MetricsFlattener` writes no such row from now on. The answers themselves are untouched. On `cuc_v3_testing` after a seed it changes 0 rows (no seeded form has a giving section and the seed has no metrics). `down()` is a no-op: giving metrics must not come back. | D2, L197, G9 |
| 2026-12-27 | p6 | `2026_12_27_600003_add_read_dedupe_index_to_audit_logs.php` | Index only, no data change: `audit_logs` gains the index `audit_logs_read_dedupe_index` on `(user_id, action, subject_type, subject_id, created_at)`. It serves the autosave's check for a `giving.view` entry by the same user on the same report in the last 30 minutes (`PUT /submissions/{id}`, L193: `user_id = ? AND action = ? AND subject_type = ? AND subject_id = ? AND created_at >= ?`, then `meta.context` on the few rows found), which would otherwise scan every audit row of the user. The audit log is never deleted and grows for 20 years (D55). Adding a secondary index is an in-place, non-blocking change on MariaDB; existing rows are indexed as they are. The `user_id` foreign key then uses this index, and InnoDB drops the index it had made for the key (`audit_logs_user_id_foreign`). `down()` gives the key a plain `user_id` index back (same name) when it has none, then drops this index (checked on `cuc_v3_testing`: down, then up again; after such a rollback the plain index stays beside the new one, which is harmless). | D2, D55, L193, L196 |
| 2026-12-27 | p6 | `2026_12_27_600002_add_na_flags_to_submissions.php` | `submissions` gains `na_flags` JSON NULL, after `answers`: the report's "not applicable" marks, `{"<field key>": true}` or, inside a `blocks` section, `{"<section>.<block>.<field>": true}`. Only fields whose definition has `na: true` are kept (the server drops every other key); only `true` marks are stored. Existing rows get NULL (no marks: none were ever stored). `down()` drops the column. No other change. | L190 |
| 2026-12-27 | p6 | `2026_12_27_600001_add_phase6_dashboard_figures.php` | Data only, frozen constants (no app code). For every conference (soft-deleted included) that has a `dashboard.figures` settings row, adds the phase 6 figure sources that are **missing** from its stored value (L168, L169): `membership_opening` (`secretary_stats_q` · `stats.3c`), `gain_profession` (`stats.4b`), `gain_letters` (`stats.4c`), `gain_adjustments` (`stats.4d`), `loss_letters` (`stats.5a`), `loss_deaths` (`stats.5b`), `loss_apostasy` (`stats.5c`), `loss_missing` (`stats.5d`), `loss_adjustments` (`stats.5e`), `tithe_received_m1` to `_m3` (`church_tithe_q` · `tithe.m1_received` to `tithe.m3_received`), `tithe_remitted_m1` to `_m3` (`tithe.m1_remitted` to `tithe.m3_remitted`), `tithe_target` (`tithe.quarterly_target`). A key already in the value (one the IT admin set) is never changed; a conference with no row gets none (the registry default `{}` stands). Only conferences whose stored value points `membership` at `secretary_stats_q` get the stats figures, and only those pointing `tithe_received` at `church_tithe_q` get the tithe ones, so a conference with other sources is left alone. No column changes. `down()` removes every one of these keys whose stored source still equals the one listed here, in every conference's row: it cannot tell a key `up()` added from one that already held the same source before (that one is removed too); a key pointing at another source stays (L193). `ConferenceSettingsSeeder::FIGURES` carries the same sources for new conferences. | D81, L168, L169 |
| 2026-12-26 | p5 | `2026_12_26_000001_create_form_requests.php` | New tenant table `form_requests` (below, M3): a unit's request for a new form, a change, a retirement or a ticks change (D4, L142, L155). No existing data changes. `down()` drops the table. | D4, D27, L142, L155 |
| 2026-12-26 | p5 | `2026_12_26_000002_add_review_state_to_form_versions.php` | `form_versions` (M1): `state` varchar(12) default `draft` (`draft`, `in_review`, `published`), `submitted_at` timestamp null, `submitted_by` FK users null, `request_id` FK form_requests null, `staged_settings` json null (ticks and Home statistics staged on an unpublished version, applied when the owner approves it, L147; not in the design's M1, needed by the contract's `draft.staged_settings`), index `(form_id, state)`. Backfill: every row with `published_at` set (soft-deleted included) gets `state = published`; the others keep `draft`. `published_at` stays the source of truth for the existing reads (`draftVersion()` is still `published_at IS NULL`). No definition, checksum or other column changes. `down()` drops the index, the foreign keys and the columns. | D45, L141, L142, L147, L148 |
| 2026-12-26 | p5 | `2026_12_26_000003_add_retirement_to_forms.php` | `forms` (M2): `retired_from` date null (the first period start for which the form is no longer offered), `retired_at` timestamp null, `retired_by` FK users null, `retire_request_id` FK form_requests null. `forms.status` may now also be `retired` (a value, no column change). Existing rows keep null. `down()` drops them. | D27, D45, L145 |
| 2026-12-26 | p5 | `2026_12_26_000004_create_form_request_files.php` | New tenant table `form_request_files` (below, M4): the paper scans attached to a request (`attachments.submission_id` is NOT NULL, so they cannot live there). Adds `name` (the uploaded file name; the design's M4 had no column for it, the contract's RequestFile needs it). `down()` drops the table (the files on disk are left). | D4 |
| 2026-12-26 | p5 | `2026_12_26_000005_create_form_version_approvals.php` | New tenant table `form_version_approvals` (below, M5): the owner's decisions on a version in review, bound to the checksum approved. Append-only (the model refuses update and delete); `deleted_at` is kept for the house rule only. `conference_id`, timestamps and `deleted_at` added to the design's M5 (tenant rule). `down()` drops the table. | D27, D45, L141, L148 |
| 2026-12-26 | p5 | `2026_12_26_000006_create_form_draft_saves.php` | New tenant table `form_draft_saves` (below, M6): every builder save of an unpublished version first appends the definition it replaces, so a draft's full history is kept (D45 "nothing is ever deleted") and the audit can stay small. `conference_id`, `updated_at` and `deleted_at` added to the design's M6 (tenant rule). Append-only. `down()` drops the table. | D45, L143 |
| 2026-12-26 | p5 | `2026_12_26_000008_add_review_round_to_form_versions.php` | Review fixes P5R-05 and P5R-16. `form_versions`: `review_round` int unsigned default 0 (1, 2, … one more at each submit for review), `submitted_checksum` char(64) null (the checksum of the definition as last submitted for review). `form_version_approvals`: `review_round` int unsigned default 0 (the round decided on), `current_period_id` FK periods null (the current period of the version's cycle when the owner decided). An approval counts for publishing only in the round it was given, so a withdraw and resubmit needs a fresh one; an approval with the current-period choice given in an earlier period is stale (D45). Backfill: versions with `submitted_at` set get `review_round = 1` and their approvals `review_round = 1`; versions in review get `submitted_checksum = checksum`; `current_period_id` stays null (not checked). No definition, checksum or other frozen column changes (the published rows' frozen columns are untouched). `down()` drops the foreign key and the columns. | D4, D27, D45, L148 |
| 2026-12-26 | p5 | `2026_12_26_000007_create_form_home_stats.php` | New tenant table `form_home_stats` (below, M7): the figures of a form shown on its owner's Home (D41), kept outside the version like `form_audiences` (L149). Created now; filled from step B11 only, and nothing is seeded until the owner confirms (L158). `down()` drops the table. | D41, L149, L158 |
| 2026-12-26 | p5 | (none, M8) | No schema change for the form key. The builder's `key_taken` check is now made in code, scoped to the conference and including soft-deleted forms (keys are never reused); the existing unique `(conference_id, key, alive_key)` index stays as it is, so no existing row can make the migration fail. | L141 (design M8) |
| 2026-12-26 | p5 | (none) | Data only, through `FormSeeder` (never a migration): `church_monthly` and `district_monthly` now name `owner_department: "president"` and `secretary_stats_q` `"executive_secretary"` (L157; the forms rows already point at these offices since `2026_12_22_000006`). The changed files add one `form_versions` row each on the next seed, stored as written, with `state = published`; older versions and the reports on them are untouched (D45). `FormSeeder` checks `database/forms/*.json` with the review checks (strict plus owner) and `history/*.json` with the structural checks only (L144). | D27, D45, L144, L157 |
| 2026-12-24 | p4 | `2026_12_24_400001_create_reference_counters_table.php` | New tenant table `reference_counters` (below): `conference_id` FK, `year` smallint unsigned (the period year printed in the reference), `last_value` int unsigned default 0, timestamps, `deleted_at`; unique `reference_counters_unique (conference_id, year)`. The reference sequence is taken from it under a row lock (`App\Services\ReferenceSequence`), so two sends at once never get the same number; before, it was `count() + 1` over the conference's references. Backfill, frozen (no app code): one row per conference and period year that has references, `last_value` = the highest sequence already printed for that year (the trailing digits of `reference_no`), soft-deleted reports included. No reference is changed; the format is the same. A year with no row starts after the highest number printed for it (0 when none). `down()` drops the table. | D13, L112 |
| 2026-12-24 | p4 | `2026_12_24_400002_add_verify_token_to_submission_revisions.php` | `submission_revisions.verify_token` char(32) null, after `note`, unique `submission_revisions_verify_token_unique` (several NULLs allowed). Every sent version (a `submit`, `resubmit` or `edit` revision) gets a random 32-character token of letters and digits when it is created (model hook); `return`, `received`, `review` and `reopen` revisions keep null. Backfill: every existing sent revision, soft-deleted included, gets its own random token, so a report printed again carries one. No other data changes. `down()` drops the index and the column. | D13, L112 |
| 2026-12-24 | p4 | (none) | No schema change in stage B2. Data only, through `FormSeeder` (never a migration): the 14 definitions in `api/database/forms/` are now schema v2 files, so the next seed adds one `form_versions` row per form (a changed checksum), stored as written. Earlier versions, submissions and drafts are untouched and stay on their `form_version_id` (D45); a form whose current version came from the form builder is skipped as before. `womens_ministries_q` gets a version with `subject_level = district` and `applies_from` null (it governs from the first period starting after the day it is published, L118); its zone version is kept as `api/database/forms/history/womens_ministries_q.v1.json`, published only into a database where the form has no version yet, so a fresh database gets the same chain. | D36, D45, D65, L108, L118 |
| 2026-12-24 | p4 | (none) | No schema change in stage B1. `form_versions.definition` is now read through `App\Casts\FormDefinitionCast`: the stored JSON is kept exactly as written (a v1 row is never rewritten, D45) and every read returns it upgraded to schema v2 (`DefinitionUpgrader::toV2`, L106, `docs/form-definition-v2.md`). New versions written by the form builder are stored as v2. The reference-number counter and verify tokens (L112) are stage B3, listed above. | D45, L106, L107 |
| 2026-12-21 | p0 | (none) | Baseline recorded below | |
| 2026-12-21 | p1 | `2026_12_21_000001_normalise_associate_posting_position.php` | Data only: `UPDATE postings SET position = 'associate_pastor' WHERE position = 'associate'` (all rows, soft-deleted included). No column changes. `down()` is a no-op: once normalised the legacy rows cannot be told apart, and `associate_pastor` is the only correct value. | D25, D61: registration stored `associate`, the code reads `associate_pastor` (dashboard view, admin screens). Non-destructive; no row is removed. Registration still accepts `associate` input and stores `associate_pastor`. |
| 2026-12-21 | p1 | `2026_12_21_000002_create_password_reset_tokens_table.php` | New table `password_reset_tokens` (`email` varchar(255) PK, `token` varchar(255) hashed, `created_at` timestamp null), Laravel 12's standard shape; created only if missing. Not tenant-scoped (the broker looks it up by email before any conference is known; tokens are short-lived, 60 min) a row is deleted by the broker when its token is used or a new link replaces it; expired, unused rows are removed by the scheduled `auth:clear-resets` (hourly, `routes/console.php`). | D46, D61: self-service forgot password by email, no SMS. |
| 2026-12-22 | p1 | `2026_12_22_000001_rename_roles_and_sync_permissions.php` | Data only. Roles renamed in place (`platform_owner` → `system_owner`, `conference_admin` → `it_admin`); a `church_treasurer` role per conference. Permissions renamed in place (`users.update` → `users.manage`, `departments.create` → `departments.manage`, `forms.design.any` → `forms.design`, `reports.view.owned_forms` → `reports.view.seen_by`), new ones created, obsolete ones (`users.reset_password`, `forms.design.own`, `reports.reopen`) deleted, then every role's grants are **synced** to `App\Support\Access::grants()`. `officer_assistants.permissions` JSON mapped to the new names and cut to the new ceiling. `down()` restores the old names and the frozen pre-p1 grant table. | D19, D37; fixes removals that never reached the database (the old seeder was additive). User ↔ role rows untouched. |
| 2026-12-22 | p1 | `2026_12_22_000002_add_kind_to_departments_and_offices.php` | `departments.kind` varchar(16) default `department`; three `office` rows per conference (`president`, `executive_secretary`, `executive_treasurer`). `down()` removes them and the column. | D27 |
| 2026-12-22 | p1 | `2026_12_22_000003_extend_postings_for_all_posts.php` | `postings`: `post_type` varchar(16) default `district`, `zone_id`, `department_id`, `handover_from_id`, `ended_by`, `end_reason`, `legacy_source`, `legacy_id`; `district_id` nullable; generated `active_pastor_district` and its unique dropped (no hard block). `down()` restores them. | D24, D31, D38, D40, D63 |
| 2026-12-22 | p1 | `2026_12_22_000004_copy_zone_leaders_departments_officers_to_postings.php` | Data only: `zone_leaders` → zone postings; `department_users` → unit postings (`director`/`member`, `starts_on = created_at`); officer role holders → office `holder` postings from `decided_at`/`created_at`. Copies carry `legacy_source/legacy_id`; old tables untouched and frozen. `down()` deletes the copies. | D31, D40 |
| 2026-12-22 | p1 | `2026_12_22_000005_add_routing_columns_to_forms_and_versions.php` | `forms.requires_sign_off`, `forms.filler`; `form_versions.subject_level`, `cycle`, `applies_from`, `applies_to_current_period`. Backfill: versions copy their form's cycle/subject; `applies_from = DATE(published_at) + 1 day` (today's "published before the period starts" rule, unchanged). | D3, D45, D65, D70 |
| 2026-12-22 | p1 | `2026_12_22_000006_create_form_audiences.php` | New table + backfill from `database/data/form_routing.json` (owners, Sent to, Seen by, section routing); `forms.department_id` set to the offices for `church_monthly`, `district_monthly` (President) and `secretary_stats_q` (Executive Secretary). `down()` reverses both. | D21, D27, D64, D68, D71, D73, D74 |
| 2026-12-22 | p1 | `2026_12_22_000007_add_church_subject_and_edit_columns_to_submissions.php` | `submissions`: `church_id`, `first_submitted_by`, `first_submitted_at`, `edit_window_ends_at`, `edit_count`, `last_edited_at`, `last_edited_by`, `finalised_at`; `subject_key` regenerated to cover `church:<id>` (same values for existing rows), unique recreated (a plain `submissions_form_id_p1_index` is added first because the `form_id` foreign key leans on the unique index). Backfill `first_submitted_*` from the earliest `submit` revision; `edit_window_ends_at` only for reports sent in the last 48 h. | D24, D26, D35, D50, D63 |
| 2026-12-22 | p1 | `2026_12_22_000008_create_submission_changes.php` | New table. | D26, D50 |
| 2026-12-22 | p1 | `2026_12_22_000009_create_edit_requests.php` | New table. | D35 |
| 2026-12-22 | p1 | `2026_12_22_000010_create_submission_signoffs.php` | New table. | D3 |
| 2026-12-22 | p1 | `2026_12_22_000011_create_interventions.php` | New table; `platform.support_access_until` setting rows soft-deleted (restored by `down()`). | D62, D69 |
| 2026-12-22 | p1 | `2026_12_22_000012_generalise_period_waivers_subject.php` | `period_waivers`: `subject_type`, `zone_id`, `church_id`, generated `subject_key`, `district_id` nullable; unique becomes `(form_id, period_id, subject_key, alive_key)`. | D64 |
| 2026-12-22 | p1 | `2026_12_22_000013_create_reporting_policies.php` | New table + rows per conference: quarterly `send_gate = after_monthlies` from 2000-01-01 and `after_period_end` from 2027-01-01; copies of `reporting.due_offset_days`, `reporting.reminder_days_before/after` and per-form `due_rule.offset_days` (effective 2000-01-01). | D33, D34, D35 |
| 2026-12-22 | p1 | `2026_12_22_000014_add_audience_kind_to_announcements.php` | `announcements.audience_kind` (default `everyone`), `edited_at`, `edited_by`, `hidden_at`, `hidden_by`. Backfill `{}`→`everyone`, exactly the three officer roles→`officers`, else `legacy`. | D40 |
| 2026-12-22 | p1 | `2026_12_22_000015_add_answers_version_to_draft_field_edits.php` | `draft_field_edits.answers_version` int unsigned null; index `(submission_id, field_path)`. | D66 |
| 2026-12-22 | p1 | `2026_12_22_000016_create_submission_receipts.php` | New table; backfill one `manual` row per submission already marked received, for the form's owner unit. | D64, D74, D75 |
| 2026-12-23 | p1 | `2026_12_22_000017_add_requested_by_to_delegations.php` | `delegations.requested_by` bigint unsigned null FK→users, after `granted_by` (the officer who asked for the delegation). Existing rows keep null. `down()` drops the FK and column. | DESIGN 1.3, D67 (review F7) |
| 2026-12-23 | p1 | edits to **unrun** `000001`, `000006`, `000013`, `000014` | Review fixes made before any phase 1 migration has run in production (`migrate:status` on `cuc_v3`: all phase 1 migrations Pending). `000001`: permission names, grants and the treasurer grant are frozen constants in the migration (no longer read from `App\Support\Access`). `000006`: routing read from the frozen copy `database/data/p1/form_routing.2026-12-22.json` (logic inlined, no seeder call); generated `audience_key` = `relation:audience:coalesce(department_id,0):coalesce(section_key,'*')`, unique `(form_id, audience_key, alive_key)` (the old unique let NULL `department_id`/`section_key` rows repeat). `000013`: generated `policy_key` = `scope:coalesce(cycle,''):coalesce(form_id,0)`, unique `(conference_id, policy_key, key, effective_from, alive_key)` (same NULL issue); starting rows inlined with frozen constants; an empty reminder list maps to 0 days on that side and both empty to `enabled: false`. `000014`: the backfill maps old role keys (`conference_admin`, `platform_owner`) in stored legacy audiences to the new keys. | Review P1-DS-02, P1-DS-08, P1-DS-10, F14 |
| 2026-12-23 | p1 | (none) | No schema change. `submission_changes` now also receives one row per derived path (recalculated totals, defaults, derived rows) an edit changed, beside the named paths, in the same revision; `officer_assistants` rows are now required for the `officer_assistant` role to grant anything (fail closed; a soft-deleted row is a revoked seat). | DESIGN 6.2, D19 (Lead follow-ups) |
| 2026-12-23 | p1 | `2026_12_23_100001_add_password_temporary_until_to_users.php` | `users.password_temporary_until` timestamp null, after `must_change_password`: when the temporary password the IT admin set stops working if it has not been used to sign in (set to now + 72 h, config `auth.temporary_password_hours`). `must_change_password = 1` stays the flag that limits the account to changing its password; the new column only carries the expiry. Cleared (null) when the user chooses their own password (change or self-service reset). Existing rows keep null: an account flagged before D76 has no expiry (it can still only change its password). `down()` drops the column. | D76 |
| 2026-12-23 | p1 | `2026_12_23_100002_expire_pre_d76_temporary_passwords.php` | Data only: `UPDATE users SET password_temporary_until = <migration time> + auth.temporary_password_hours (72) WHERE must_change_password = 1 AND password_temporary_until IS NULL` (soft-deleted rows included, so a restored account is treated the same). Accounts flagged to change their password before D76 get the same 72-hour limit, counted from the deploy. No column changes; no row is removed; `updated_at` is left as it was. `down()` is a no-op: the rows cannot be told apart from expiries set later, and putting null back would only re-open a password that should have expired. | D77 |
| 2026-12-23 | p1 | `2026_12_23_200001_add_aggregate_index_to_metrics.php` | Index only: `metrics_aggregate_index` on `metrics (conference_id, form_id, field_key, row_key, period_id, district_id, deleted_at, value_num)`: the equality columns, then the district and period lists, then the soft-delete column and the summed value so the sums are answered from the index alone. No column or data changes; `down()` drops the index. The existing `metrics_lookup_index` and the foreign-key indexes stay. | Performance: the dashboard aggregates (`sum(value_num)` by form, field, `_totals` row, district list and period) used only the single-column `period_id` index and scanned most of the table (seconds per query on 45k rows). |
| 2026-12-23 | p2 | `2026_12_23_300001_create_translations_table.php` | New tenant table `translations` (below): `conference_id` FK with the global scope, soft deletes, generated `alive_key` and `scope_key = coalesce(form_key, '')`, unique `(conference_id, locale, namespace, scope_key, key, alive_key)` (the generated-key pattern of phase 1, so a NULL `form_key` cannot repeat a row). No existing data changes. `down()` drops the table. | D43, L10, L11 |
| 2026-12-23 | p2 | `2026_12_23_300002_write_conference_settings.php` | Data only, frozen constants (no app code). For every conference (soft-deleted included), inserts the `settings` rows that are missing (an existing row is never overwritten): `org.short_name` (from `conferences.settings.short_name`, else the slug upper-cased), `org.app_name` (`<short name> Reporting`), `org.reference_prefix` (`{short_name}` when the short name equals the upper-cased slug, else the upper-cased slug, so every new reference reads as before), `pdf.office_use_label` `— for {short_name} office use`, `pdf.footer_text` `Generated from the {short_name} reporting system`, `calendar.timezone` `Africa/Kampala`, `languages.enabled` `["en","lg"]`, `money.denominations` (UGX paper values, when the conference has a UGX currency), `dashboard.figures` (the mapping of `API_CONTRACT.md` "Figure sources"), `exports.assembled_forms` `["womens_ministries_q"]`, `backups.file_prefix` `cuc-backup-`. Also one `reporting_policies` row per conference: cycle `quarterly`, key `send_gate_monthly_forms`, value `["church_monthly"]`, effective 2000-01-01 (it was the code default; the default becomes `[]`), unless one exists. The demo conference gets the same rows with its own short name (`DEMO`). `down()` hard-deletes the `settings` rows of these keys (every one is new in phase 2, so nothing older is touched) and the policy rows with the note `Phase 2: was the code default`. **Note (review S10):** `down()` removes every row of these keys, including values the IT admin saved later on the settings screen (they cannot be told apart from the rows `up()` inserted); a rollback therefore loses those edits, and re-running `up()` writes CUC's values again. Export the `settings` rows first if a rollback is ever needed. | D80, D81, D82, L2–L6, L9 |
| 2026-12-24 | p2 | `2026_12_24_300003_clear_svg_logos.php` | Data only, frozen (no app code), update only. For every conference (soft-deleted included) whose `logo_path` ends in `.svg` (any case): sets `logo_path` to null and deletes the file from the public disk (review S9: an SVG is never served again; the bundled logo shows until a PNG, JPEG or WebP is uploaded). `down()` is a no-op (the files are gone and must not come back). | D80, L16 |
| 2026-12-23 | p2 | (none) | No schema change. `settings` rows now carry the registry keys (`App\Support\Settings\Registry`); next-period keys (`calendar.week_start`, `calendar.fiscal_year_start_month`) store `{"history": [{"value", "from"}]}` (`from` null for the first entry). Weekly and annual `periods` that start after a week-start or fiscal-year change takes effect, and have no report, are soft-deleted and generated again with the new dates. | L7 |
| 2026-12-24 | p2 | `2026_12_24_100001_create_structure_types_table.php` | New tenant table `structure_types` (below). Data: for every conference (soft-deleted included) the three church types of phase 1, frozen constants: `organised` "Organized church" (sort 1), `company` "Company" (2), `branch` "Sabbath School branch" (3), names from the paper Development form (D42, D9). No district types. Existing `churches.type` values are these keys already, so no record changes. `down()` drops the table. | D29, D42, L20, L65 |
| 2026-12-24 | p2 | `2026_12_24_100002_add_retirement_and_details_to_structure.php` | `zones.retired_on` date null (after `sort`); `districts.type` varchar(16) null (a district type key, after `name`) and `districts.retired_on` date null; `churches.retired_on` date null, `location` varchar(200) null, `contact_name` varchar(120) null, `contact_phone` varchar(40) null, `contact_email` varchar(191) null (after `sort`). Data: churches with `active = 0` and districts with `status <> 'active'` get `retired_on` = the conference's **epoch** (the earliest `starts_on` of its periods that are not soft-deleted, else `2000-01-01`), so they stay out of every list exactly as before. Existing rows otherwise unchanged. `down()` drops the columns. | D29, L19, L64, L69 |
| 2026-12-24 | p2 | `2026_12_24_100003_drop_church_active_and_district_status.php` | Drops `churches.active` and `districts.status`: `retired_on` is the one source of truth (L64; the API still sends `active`/`status`, derived). Runs after `100002` moved the data. `down()` adds them back (`active` tinyint(1) default 1, `status` varchar(16) default `active`) and fills them from `retired_on` (`active = 0` / `status = 'retired'` where `retired_on` is on or before the day `down()` runs: `curdate()`, the database server's date, not the conference's; near midnight a row retired that day can come back with the other value. The API's derived values always use the conference timezone). | L64 |
| 2026-12-24 | p2 | `2026_12_24_100004_create_placements_tables.php` | New tenant tables `church_placements` and `district_placements` (below). Backfill, frozen SQL: one open placement per church (`district_id` = `churches.district_id`) and per district (`zone_id` = `districts.zone_id`), soft-deleted rows included, `from_date` = the conference's epoch (as above), `to_date` null. `churches.district_id` and `districts.zone_id` stay as the placement in force today. `down()` drops both tables. | D29, L17, L18 |


## Tables and columns added in phase 11

Design `docs/p11/DESIGN.md` section 4; contract `API_CONTRACT.md` "Phase 11". Every new table carries `conference_id` (FK → `conferences`) with the `BelongsToConference` global scope and soft deletes, except where a row says otherwise. Money is `decimal(20,4)` with a `currency_code`. Migrations are numbered `2026_12_30_2xxxxx` (phase 10, built at the same time, uses `2026_12_30_1xxxxx`).

### `givers` (L303.1, D32, D93, D47; migration `200001`)
| Column | Type | Null | Notes |
|---|---|---|---|
| `id` | bigint unsigned | no | PK |
| `conference_id` | bigint unsigned | no | FK → `conferences` |
| `church_id` | bigint unsigned | no | FK → `churches`; a giver is never shared between churches (D93) |
| `name` | varchar(120) | no | as the treasurer typed it; `''` once anonymised |
| `name_normalised` | varchar(120) | no | lower case, accents removed, every run of non-letters one space, trimmed; index `(church_id, name_normalised)` |
| `gender` | char(1) | no | `M` or `F` (D93) |
| `notice_version` | int unsigned | no | the `privacy.giver_notice_version` the giver was told (D47) |
| `informed_at` | timestamp | no | when the treasurer recorded that the giver was told and agreed; default CURRENT_TIMESTAMP (always set by the app) |
| `added_by` | bigint unsigned | no | FK → `users` |
| `merged_into_id` | bigint unsigned | yes | FK → `givers` (the one kept, D93); index |
| `merged_at` | timestamp | yes | |
| `anonymised_at` | timestamp | yes | retention (L303.6) |
| `created_at`, `updated_at`, `deleted_at` | timestamp | yes | |

No phone, no age group (D93).

### `giver_merge_proposals` (L303.4, D93; migration `200001`)
| Column | Type | Null | Notes |
|---|---|---|---|
| `id` | bigint unsigned | no | PK |
| `conference_id` | bigint unsigned | no | FK |
| `church_id` | bigint unsigned | no | FK → `churches` |
| `keep_giver_id` | bigint unsigned | no | FK → `givers` (A) |
| `merge_giver_id` | bigint unsigned | no | FK → `givers` (B, merged into A) |
| `status` | varchar(12) | no | `pending`, `confirmed`, `refused`, `withdrawn`; default `pending`; index `(church_id, status)` |
| `note` | varchar(500) | yes | the treasurer's |
| `proposed_by` | bigint unsigned | no | FK → `users` |
| `decided_by` | bigint unsigned | yes | FK → `users` |
| `decided_at` | timestamp | yes | |
| `decision_note` | varchar(500) | yes | |
| `created_at`, `updated_at`, `deleted_at` | timestamp | yes | |

### `giver_rights_requests` (L303.6, D47, D2; migration `200001`)
| Column | Type | Null | Notes |
|---|---|---|---|
| `id` | bigint unsigned | no | PK |
| `conference_id` | bigint unsigned | no | FK |
| `church_id` | bigint unsigned | no | FK → `churches` |
| `type` | varchar(12) | no | `access` or `correction` |
| `giver_name` | varchar(120) | no | the name as the requester gave it to the IT admin |
| `details` | text | yes | what to correct, as the requester said |
| `status` | varchar(12) | no | `open`, `done`, `refused`; default `open`; index `(church_id, status)` |
| `logged_by` | bigint unsigned | no | FK → `users` (the IT admin) |
| `giver_id` | bigint unsigned | yes | FK → `givers`, set by the pastor or officer who matches it |
| `handled_by` | bigint unsigned | yes | FK → `users` |
| `handled_at` | timestamp | yes | |
| `outcome_note` | varchar(1000) | yes | |
| `created_at`, `updated_at`, `deleted_at` | timestamp | yes | |

### `church_local_funds` (L304.2, P49; migration `200002`)
| Column | Type | Null | Notes |
|---|---|---|---|
| `id` | bigint unsigned | no | PK |
| `conference_id` | bigint unsigned | no | FK |
| `church_id` | bigint unsigned | no | FK → `churches` |
| `slot` | tinyint unsigned | no | 1 to `treasury.local_columns_max`: the cash book's `local_<slot>` column |
| `label` | varchar(60) | no | the treasurer's name for the fund |
| `status` | varchar(12) | no | `pending`, `approved`, `refused`, `retired`; index `(church_id, slot, status)` |
| `proposed_by` | bigint unsigned | no | FK → `users` |
| `approved_by` | bigint unsigned | yes | FK → `users` (the pastor or associate) |
| `approved_at` | timestamp | yes | |
| `decision_note` | varchar(500) | yes | |
| `from_date` | date | yes | the first Sabbath it heads its column (the approval's week) |
| `to_date` | date | yes | the last Sabbath (set on retire) |
| `created_at`, `updated_at`, `deleted_at` | timestamp | yes | |

### Columns added in phase 11 (migration `200003`)
- `churches.treasury_live_from` date null (L307.4): from this date the church's `rollup` fields are filled from its final weekly reports. Null for every existing church (typed as today).
- `submissions.conference_receipt` json null (L305.4): `{received_by, date, receipt_no, recorded_by, recorded_at}`, the Executive Treasurer's office's Official Use record. Null for every existing report.
- `attachments.banking_date` date null, `attachments.amount` decimal(20,4) null, `attachments.currency_code` varchar(8) null (L305.2): a deposit slip's banking date and amount. Null on every existing attachment.

### `treasury_week_totals` (L307.1; migration `200004`)
| Column | Type | Null | Notes |
|---|---|---|---|
| `id` | bigint unsigned | no | PK |
| `conference_id` | bigint unsigned | no | FK |
| `church_id` | bigint unsigned | no | FK → `churches` |
| `district_id` | bigint unsigned | yes | FK → `districts` (the report's, at its period) |
| `submission_id` | bigint unsigned | no | FK → `submissions` |
| `revision_version` | int unsigned | no | the `submission_revisions.version` the totals were read from |
| `sabbath_on` | date | no | the week's Sabbath; index `(conference_id, church_id, sabbath_on)` and `(conference_id, sabbath_on)` |
| `line` | varchar(8) | no | `fund` (one fund or local column) or `group` (a combined group) |
| `fund_key` | varchar(40) | no | the fund's key, `local_<slot>`, or the group's key |
| `kind` | varchar(10) | no | `trust`, `local` or `combined` |
| `fund_group` | varchar(40) | yes | the combined group of a combined fund |
| `amount` | decimal(20,4) | no | the week's total |
| `remitted` | decimal(20,4) | no | trust: the amount; local: 0; group: the remitted share, half up at the version's `columns_from.expanded.share_places` (the currency's decimal places, UGX 0; the fourth place for a version without it, L319.4); combined fund: its part of the group line by largest remainder, so the funds add up to it (L321.2; each fund half up at the fourth place for a version without `share_places`) |
| `retained` | decimal(20,4) | no | the local church's share: `amount − remitted` |
| `currency_code` | varchar(8) | no | the conference currency when written |
| `is_final` | tinyint(1) | no | true while both confirmations stand; an edit or return sets false |
| `finalised_at` | timestamp | yes | |
| `created_at`, `updated_at`, `deleted_at` | timestamp | yes | |

Unique `(submission_id, line, fund_key, alive_key)`: one live row per fund per report (rewritten in place on each finalising). Sums read `is_final = 1` and no `deleted_at`, in SQL `SUM` over `decimal(20,4)`.

### `auditor_assignments` (L310.2, D51; migration `200005`)
| Column | Type | Null | Notes |
|---|---|---|---|
| `id` | bigint unsigned | no | PK |
| `conference_id` | bigint unsigned | no | FK |
| `user_id` | bigint unsigned | no | FK → `users` (holds `church_auditor`); index |
| `church_id` | bigint unsigned | yes | FK → `churches` |
| `district_id` | bigint unsigned | yes | FK → `districts` (covers its churches as they are on each day); exactly one of the two |
| `starts_on` | date | no | |
| `ends_on` | date | yes | open = until ended |
| `assigned_by` | bigint unsigned | no | FK → `users` |
| `lapses_at` | timestamp | yes | L310.2 (L265.10): set when the IT admin prepares it, 7 days on; null when the Executive Treasurer made it |
| `confirmed_at` | timestamp | yes | set when the Executive Treasurer confirms it, or at once when she made it; only a confirmed assignment grants anything |
| `confirmed_by` | bigint unsigned | yes | FK → `users` (the Executive Treasurer) |
| `declined_at` | timestamp | yes | she declined it |
| `lapsed_at` | timestamp | yes | not answered by `lapses_at` (hourly `confirmations:lapse`) |
| `ended_by` | bigint unsigned | yes | FK → `users` |
| `created_at`, `updated_at`, `deleted_at` | timestamp | yes | |

### `audit_findings` (L310.4; migration `200005`; `outcome_reason` `200010`)
| Column | Type | Null | Notes |
|---|---|---|---|
| `id` | bigint unsigned | no | PK |
| `conference_id` | bigint unsigned | no | FK |
| `submission_id` | bigint unsigned | no | FK → `submissions`; index |
| `church_id` | bigint unsigned | no | FK → `churches`; index `(church_id, status)` |
| `path` | varchar(200) | yes | the cell the finding is about |
| `note` | text | no | the auditor's |
| `correction` | json | yes | `{path, old, new}` |
| `status` | varchar(10) | no | `open`, `accepted`, `disputed`, `closed` |
| `outcome` | varchar(12) | yes | `applied` or `not_applied` when closed |
| `outcome_reason` | varchar(20) | yes | `row_removed` when it closed `not_applied` because its correction's row was gone (L336.9), else null |
| `raised_by` | bigint unsigned | no | FK → `users` |
| `answered_by` | bigint unsigned | yes | FK → `users` (the treasurer) |
| `answered_at` | timestamp | yes | |
| `answer_response` | varchar(8) | yes | `accept` or `dispute` (kept after the finding is closed) |
| `answer_note` | text | yes | |
| `confirmed_by` | bigint unsigned | yes | FK → `users` (the pastor or associate) |
| `confirmed_at` | timestamp | yes | |
| `confirm_note` | text | yes | |
| `revision_version` | int unsigned | yes | the audit adjustment's revision |
| `created_at`, `updated_at`, `deleted_at` | timestamp | yes | |

### `audited_periods` (L310.5; migration `200005`)
| Column | Type | Null | Notes |
|---|---|---|---|
| `id` | bigint unsigned | no | PK |
| `conference_id` | bigint unsigned | no | FK |
| `church_id` | bigint unsigned | no | FK → `churches` |
| `period_id` | bigint unsigned | no | FK → `periods` (monthly or quarterly) |
| `starts_on`, `ends_on` | date | no | copied from the period; index `(church_id, starts_on, ends_on)` |
| `auditor_id` | bigint unsigned | no | FK → `users` |
| `audited_at` | timestamp | no | default CURRENT_TIMESTAMP (always set by the app) |
| `note` | varchar(1000) | yes | |
| `status` | varchar(10) | no | default `awaiting`; `awaiting`, `approved` or `returned` (final finish, migration `300001`, L342.1) |
| `approved_by` | bigint unsigned | yes | FK → `users`: the Executive Treasurer who approved (`300001`) |
| `approved_at` | timestamp | yes | (`300001`) |
| `approve_note` | varchar(1000) | yes | (`300001`) |
| `returned_by` | bigint unsigned | yes | FK → `users`: the Executive Treasurer who returned it (`300001`) |
| `returned_at` | timestamp | yes | (`300001`) |
| `return_reason` | varchar(1000) | yes | required by the API on a return (`300001`) |
| `created_at`, `updated_at`, `deleted_at` | timestamp | yes | a returned mark is soft-deleted, status `returned` (its lock is lifted: every lock reads the live marks) |

Unique `(church_id, period_id, alive_key)`. Index `audited_periods_status_index (conference_id, status)` (`300001`).

## Columns added in phase 10

Migration `2026_12_30_100001` (change log above); nine new tables under "Tables added in phase 10" below.
- `personal_access_tokens` (L270.5): `app_version` varchar(20) null (the version part of `X-App-Version`, `1.2.0`), `app_build` varchar(40) null (its build part). Written at sign-in and when a later request of the session sends other values; never on every request. The portal counts the people on each version from the tokens used in the last 30 days.
- No column changes for the portal's sessions: they are rows of the existing `sessions` table (`SESSION_DRIVER=database`), under their own cookie.

## Tables added in phase 10

None of them has soft deletes (L268.3): they are logs or records that no person deletes, pruned only by age (`health:prune`), like `audit_logs`; incidents are never deleted at all.

**Conference scope.** Four kinds:
- **Platform tables, no `conference_id`**, like `backups` and `scheduled_task_runs`: `request_stats_hourly`, `server_samples`, `incidents`, `incident_steps`, `maintenance_windows`, `owner_alerts_sent`. They describe the one server and its one deployment (D6).
- **`device_sync_states`** is a tenant table with the conference global scope: it is written by a signed-in person in their conference. The portal reads it without the scope, across every conference, as `users:privileged close` reads deletion requests.
- **Accepted exception: `request_samples` and `security_findings`** carry `conference_id` (null for a request with no account, or a finding about an address) but have **no global scope**, as `audit_logs` (L260.3). They are written by scheduled commands outside any conference, from lines that hold the conference id, and only the system owners read them, across every conference. A global scope would hide every row from the owners, whose conference is null.
- Every reader in the portal names the conference it filters by, when it filters.

### `request_stats_hourly` (L268.2, migration `100002`)
| Column | Type | Null | Notes |
|---|---|---|---|
| `id` | bigint unsigned | no | PK |
| `hour` | timestamp | no | the hour's start, UTC; default CURRENT_TIMESTAMP (always set; explicit, so MariaDB adds no ON UPDATE) |
| `method` | varchar(8) | no | `GET`, `POST`, … |
| `route` | varchar(191) | no | the route pattern (`api/v1/submissions/{submission}`), never a URL or a query; `(unmatched)` for a path with no route |
| `count` | int unsigned | no | requests; default 0 |
| `count_4xx`, `count_5xx` | int unsigned | no | answers by class; default 0 |
| `total_ms` | bigint unsigned | no | sum of durations; default 0 |
| `max_ms` | int unsigned | no | the slowest; default 0 |
| `le_100`, `le_250`, `le_500`, `le_1000`, `le_2500`, `le_5000`, `over_5000` | int unsigned | no | the duration histogram: requests that took at most 100 ms, at most 250, … and more than 5000; default 0. The percentiles are read from it |
| `created_at`, `updated_at` | timestamp | yes | |

Unique `(hour, method, route)`: `requests:aggregate` adds to the row (`INSERT … ON DUPLICATE KEY UPDATE count = count + …`). Kept 400 days.

### `request_samples` (L268.2, L270.7, migration `100003`)
| Column | Type | Null | Notes |
|---|---|---|---|
| `id` | bigint unsigned | no | PK |
| `conference_id` | bigint unsigned | yes | FK → `conferences` (null on delete): the account's |
| `at` | timestamp(3) | no | when the request came; default CURRENT_TIMESTAMP(3) |
| `request_id` | char(12) | no | the `X-Request-Id`; index |
| `method` | varchar(8) | no | |
| `route` | varchar(191) | no | the route pattern, as above |
| `status` | smallint unsigned | no | |
| `error_code` | varchar(60) | yes | `error.code` of the error envelope |
| `duration_ms` | int unsigned | no | |
| `memory_mb` | decimal(7,1) | yes | peak memory |
| `user_id` | bigint unsigned | yes | FK → `users` (null on delete) |
| `client` | varchar(10) | yes | `X-App-Client` |
| `app_version` | varchar(20) | yes | `X-App-Version`'s version part |
| `app_build` | varchar(40) | yes | its build part |
| `screen` | varchar(100) | yes | `X-App-Screen` |
| `reason` | varchar(8) | no | why it was kept: `5xx`, `4xx` (other than 401 and 404), `slow` (over 1 second) or `sample` (1 in 20 of the rest) |
| `created_at`, `updated_at` | timestamp | yes | |

Indexes `(at)`, `(user_id, at)`, `(route, at)`, `(status, at)`. Never a body, a header value other than these, an IP address or a token. Kept 30 days.

### `server_samples` (L268.5, migration `100004`)
| Column | Type | Null | Notes |
|---|---|---|---|
| `id` | bigint unsigned | no | PK |
| `at` | timestamp | no | default CURRENT_TIMESTAMP; index |
| `load_1`, `load_5`, `load_15` | decimal(8,2) | yes | `sys_getloadavg()`; null when the host disables it |
| `memory_total_mb`, `memory_available_mb` | int unsigned | yes | from `/proc/meminfo`; null when it cannot be read |
| `disks` | json | yes | `[{name: "storage"\|"temp", free_bytes, total_bytes}]` for each disk the app writes to (by its path, never shown); a value the host hides is null |
| `database_bytes` | bigint unsigned | yes | data and index size, hourly (null in the other samples) |
| `storage_app_bytes` | bigint unsigned | yes | the size of `storage/app`, hourly |
| `created_at`, `updated_at` | timestamp | yes | |

Kept 400 days.

### `device_sync_states` (L270.6, migration `100005`)
| Column | Type | Null | Notes |
|---|---|---|---|
| `id` | bigint unsigned | no | PK |
| `conference_id` | bigint unsigned | yes | FK → `conferences`; the global scope; index `(conference_id, reported_at)` |
| `user_id` | bigint unsigned | no | FK → `users` |
| `token_id` | bigint unsigned | no | FK → `personal_access_tokens` (on delete cascade); unique: one row per session |
| `client` | varchar(10) | no | the session's client |
| `app_version`, `app_build` | varchar(20), varchar(40) | yes | the session's, when it reported |
| `queued` | int unsigned | no | items waiting to send |
| `oldest_queued_at` | timestamp | yes | when the oldest waiting item was queued (the time it arrived minus `oldest_queued_seconds`) |
| `failed` | int unsigned | no | items refused, waiting for the person |
| `last_error_code` | varchar(60) | yes | |
| `last_success_at` | timestamp | yes | the last successful sync |
| `reported_at` | timestamp | no | when the values arrived; default CURRENT_TIMESTAMP |
| `created_at`, `updated_at` | timestamp | yes | |

Never what is queued. A row is replaced at each report and removed with its session.

### `security_findings` (L271.2, migration `100006`)
| Column | Type | Null | Notes |
|---|---|---|---|
| `id` | bigint unsigned | no | PK |
| `conference_id` | bigint unsigned | yes | FK → `conferences` (null on delete) |
| `rule` | varchar(30) | no | `account_failures`, `ip_accounts`, `second_step_locks`, `privileged_new_devices`, `giving_churches` or `reset_pair` (L283.3, no schema change) |
| `user_id` | bigint unsigned | yes | FK → `users` (null on delete): the account concerned |
| `ip_hint` | varchar(45) | yes | the shortened address (`41.210.x.x`) for `ip_accounts` |
| `window_key` | varchar(13) | no | the hour (`2026-12-29T10`, UTC); for `giving_churches` the conference day (`2026-12-29`); for `reset_pair` `a` and the id of the second-step reset's audit entry |
| `dedupe_hash` | char(64) | no | sha256 of rule, account, address and `window_key` (`window` is a reserved word in MySQL 8); unique: a finding is stored once |
| `found_at` | timestamp | no | default CURRENT_TIMESTAMP |
| `details` | json | no | counts only: `{count}`, `{accounts, count}` or `{churches}`; for `reset_pair` `{actor_id, via, hours}` (ids only) |
| `reviewed_at` | timestamp | yes | |
| `reviewed_by` | bigint unsigned | yes | FK → `users` |
| `review_note` | varchar(1000) | yes | the owner's note |
| `created_at`, `updated_at` | timestamp | yes | |

Index `(reviewed_at, found_at)`. The rules only flag; they never lock an account.

### `incidents` and `incident_steps` (D47, L271.3, migration `100007`)
`incidents`:
| Column | Type | Null | Notes |
|---|---|---|---|
| `id` | bigint unsigned | no | PK |
| `found_at` | timestamp | no | when the breach was found; default CURRENT_TIMESTAMP |
| `categories` | json | no | what was affected, keys of a fixed list: `accounts`, `contact_details`, `giving`, `reports`, `backups`, `hosting`, `other`; never the data itself |
| `summary` | varchar(500) | no | a short description, without names or figures (the form warns) |
| `handled_by` | bigint unsigned | yes | FK → `users`: the owner who handles it |
| `status` | varchar(10) | no | `open` (default) or `closed` |
| `closed_at` | timestamp | yes | |
| `closed_by` | bigint unsigned | yes | FK → `users` |
| `created_by` | bigint unsigned | no | FK → `users` |
| `created_at`, `updated_at` | timestamp | yes | |

`incident_steps`, one row per step of `privacy.breach_steps` as it read when the incident was recorded (a later change of the setting does not touch older incidents):
| Column | Type | Null | Notes |
|---|---|---|---|
| `id` | bigint unsigned | no | PK |
| `incident_id` | bigint unsigned | no | FK → `incidents` |
| `position` | tinyint unsigned | no | 1, 2, …; unique with `incident_id` |
| `label` | varchar(300) | no | the step's wording |
| `done_on` | date | yes | the tick: the day it was done |
| `note` | varchar(1000) | yes | |
| `done_by` | bigint unsigned | yes | FK → `users` |
| `created_at`, `updated_at` | timestamp | yes | |

Never deleted.

### `maintenance_windows` (L274.3, migration `100008`)
| Column | Type | Null | Notes |
|---|---|---|---|
| `id` | bigint unsigned | no | PK |
| `message` | json | no | `{en, lg?}`, each up to 500 characters |
| `starts_at` | timestamp | no | default CURRENT_TIMESTAMP |
| `expected_end_at` | timestamp | yes | shown to users; maintenance stays on until an owner turns it off |
| `ended_at` | timestamp | yes | index; on while null |
| `started_by`, `ended_by` | bigint unsigned | yes | FK → `users` |
| `created_at`, `updated_at` | timestamp | yes | |

At most one row has no `ended_at` (the code refuses a second).

### `owner_alerts_sent` (L276.6, migration `100009`)
| Column | Type | Null | Notes |
|---|---|---|---|
| `id` | bigint unsigned | no | PK |
| `kind` | varchar(40) | no | `error_spike`, `disk_nearly_full`, `backup_failed`, `support_escalated`, `account_deletion_requested`, `account_changed_by_owner`, `security_reset_pair` (L283.3, no schema change) |
| `level` | varchar(20) | no | who received it: `owner_alert_emails`, `system_owners`, `it_admins` or `none` |
| `sent_at` | timestamp | no | default CURRENT_TIMESTAMP |
| `created_at`, `updated_at` | timestamp | yes | |

Index `(kind, sent_at)`, also read to send an alert at most once an hour or a day. Never the email's content.

## Columns added in phase 9

Migrations `2026_12_28_900001`, `900003`, `910002`, `2026_12_29_950001` and `960001` (change log above); five new tables under "Tables added in phase 9" below. Migration `910001` redefines four timestamp columns (L257.5).
- `users` (L246.4, migration `950001`): `suspended_until` date null (the last day of the suspension, conference time; `users:lift-suspensions` lifts it the day after), `suspension_reason` varchar(500) null. Set together with `status = suspended`, cleared together when the account is unsuspended, lifted or deactivated. `status` takes `suspended` (varchar(16), unchanged).
- `edit_requests` (L247.2, migration `950001`): `ended_at` timestamp null and `ended_by` bigint unsigned null, FK → `users` (a live grant the IT admin ended early; `grant_ends_at` is set to the same moment).
- `reporting_policies` (L256.15, migration `960001`): `approved_by` varchar(200) null (the body or officer who approved the policy), `approval_reference` varchar(100) null (the minute or letter number), `approved_on` date null (on or before the day it was saved). Written by every route that writes a policy row; null on rows from before phase 9 and on the due rule a form's publication copies from its reviewed definition.
- `departments` (L248.2, migration `960001`): `retired_on` date null, the first day the unit is no longer listed: it then takes no new posting and leaves the pickers; past records keep it. Offices (`kind = office`) never retire.
- `targets` (L249, migration `960001`): `currency` varchar(8) null, an active currency code of the conference (default `money.default_currency`). Rows from before phase 9 were filled with the conference's default currency.
- `users` (L238): `totp_secret` text null (Laravel `encrypted` cast; base32, never logged or returned after enrolment), `totp_confirmed_at` timestamp null (the second step is on when set), `totp_last_step` bigint unsigned null (the last 30-second step used; an earlier or equal step is refused), `totp_pending_secret` text null (encrypted; an authenticator being set up), `totp_pending_until` timestamp null (15 minutes), `totp_pending_attempts` tinyint unsigned default 0 (5 tries), `recovery_codes` json null (a list of HMAC-SHA256 hashes, keyed by the app key, of the unused codes; the count left is its length), `email_fallback_blocked_until` timestamp null (72 hours after someone else changed the email, L238.7).
- `backups` (L242, migration `910002`): `status` varchar(12) default `succeeded` (`running`, `succeeded` or `failed`; a new run starts `running`), `kind` varchar(12) default `manual` (`schedule` or `manual`), `file_name` varchar(255) null (the encrypted file in `storage/app/backups`, `<backups.file_prefix><YYYYMMDD-HHMMSS UTC>.sql.gz.enc`), `encrypted` tinyint(1) default 0, `sha256` char(64) null (of the file as downloaded), `plain_sha256` char(64) null (of the gzip inside, which `backup:decrypt` checks), `error_code` varchar(40) null (`backup_key_missing`, `encryption_unavailable`, `dump_failed`, `disk_full`), `manifest` json null (`{tables, rows, by_table: {table: rows}}`), `started_at`, `finished_at` timestamp null, `duration_ms` int unsigned null; `path` is now nullable. No conference scope: a backup holds every conference; `conference_id` is the person's who ran it (null for the schedule). A removed backup's file is deleted and its row soft-deleted.
- `personal_access_tokens` (L239): `client` varchar(10) null (`web`, `ios` or `android`; null = a token from before phase 9, read as `web`), `session_class` varchar(12) null (`privileged`, `other` or `native`, decided at sign-in; null = the strictest web class), `device_id_hash` char(64) null (sha256 of the app's device id), `label` varchar(100) null ("Chrome on Windows", or the phone's device name), `ip_hint` varchar(45) null (the sign-in address shortened, `41.210.x.x`). `expires_at` (Sanctum's) now holds every new token's absolute end: 12 hours on the web, 30 days on a phone (settings `session.web_max_hours`, `session.native_days`).

## Tables added in phase 9

The first three are read at sign-in, before any conference is in context, and are keyed by the account, like `users` and `personal_access_tokens`: they carry `conference_id` (null for a system owner, or for an unknown sign-in name) but no global scope. Every read is by the user's id or by a hash. **Accepted exception (L257.2):** no global scope and no soft deletes, against the tenant and soft-delete rules, because they are read before the person (and so the conference) is known, they hold only hashes, and pruning must remove spent secrets for good.

### `login_challenges` (L238.3)
| Column | Type | Null | Notes |
|---|---|---|---|
| `id` | bigint unsigned | no | PK |
| `conference_id` | bigint unsigned | yes | FK → `conferences` (the account's) |
| `user_id` | bigint unsigned | no | FK → `users` |
| `token_hash` | char(64) | no | sha256 of the 64-character challenge; unique |
| `client` | varchar(10) | no | the sign-in's `client`; the session follows it |
| `device_id_hash` | char(64) | yes | sha256 of the sign-in's `device_id` |
| `device_name` | varchar(100) | yes | the sign-in's `device_name` |
| `attempts` | tinyint unsigned | no | wrong codes so far, default 0; 5 end the challenge |
| `email_code_hash` | char(64) | yes | HMAC-SHA256 of the email code, when one was sent |
| `email_code_expires_at` | timestamp | yes | 10 minutes after it was sent |
| `expires_at` | timestamp | no | 10 minutes after sign-in, moved to the email code's expiry; index; default CURRENT_TIMESTAMP (always set by the app; an explicit default, as MariaDB without `explicit_defaults_for_timestamp` would otherwise give a zero default) |
| `used_at` | timestamp | yes | set when the second step succeeded or the account's status changed |
| `created_at`, `updated_at` | timestamp | yes | |

No `deleted_at`: pruned by the daily `model:prune` one day after `expires_at`.

### `sign_in_devices` (L239.4)
| Column | Type | Null | Notes |
|---|---|---|---|
| `id` | bigint unsigned | no | PK |
| `conference_id` | bigint unsigned | yes | FK → `conferences` |
| `user_id` | bigint unsigned | no | FK → `users` |
| `device_id_hash` | char(64) | no | sha256 of the app's device id; unique with `user_id` |
| `client` | varchar(10) | no | `web`, `ios` or `android` |
| `label` | varchar(100) | yes | as on the session |
| `first_seen_at`, `last_seen_at` | timestamp | no | default CURRENT_TIMESTAMP, always set by the app (explicit, so MariaDB adds no ON UPDATE and no zero default) |
| `created_at`, `updated_at` | timestamp | yes | |

No `deleted_at`. A sign-in whose device hash is not here, or that sends no device id, is from a new device, except the account's very first sign-in.

### `sign_in_locks` (L240.2)
| Column | Type | Null | Notes |
|---|---|---|---|
| `id` | bigint unsigned | no | PK |
| `conference_id` | bigint unsigned | yes | FK → `conferences`: the account's, else the home conference |
| `user_id` | bigint unsigned | yes | FK → `users`, when the identifier is an account's (always for `second_step`) |
| `scope` | varchar(12) | no | `identifier` (sign-in) or `second_step` |
| `key_hash` | char(64) | no | `identifier`: sha256 of the identifier normalised (email lower-cased, phone in +256 form); `second_step`: sha256 of `second_step:<user id>`; unique with `scope` |
| `level` | tinyint unsigned | no | locks in the current run: 1 = 15 minutes, doubling to 24 hours |
| `locked_until` | timestamp | yes | index; locked while in the future |
| `last_locked_at` | timestamp | yes | when the last lock began |
| `created_at`, `updated_at` | timestamp | yes | |

Index `(user_id, locked_until)` for the IT admin's locked accounts. A lock that starts more than 24 hours after the previous one ended starts again at level 1. No `deleted_at`: an unlock or a password reset deletes the account's rows; the rest are pruned 7 days after their lock ended.

### `backup_restore_tests` (L242.5, migration `910002`)
| Column | Type | Null | Notes |
|---|---|---|---|
| `id` | bigint unsigned | no | PK |
| `conference_id` | bigint unsigned | yes | FK → `conferences`: the recording owner's |
| `backup_id` | bigint unsigned | no | FK → `backups`: the backup restored |
| `tested_on` | date | no | on or before today |
| `result` | varchar(8) | no | `passed` or `failed`; index `(result, tested_on)` |
| `notes` | text | yes | up to 2000 characters, never report content |
| `tested_by` | bigint unsigned | yes | FK → `users`: the system owner |
| `created_at`, `updated_at`, `deleted_at` | timestamp | yes | |

Platform-wide like `backups` (no conference scope). Written by the system owners (`system.portal`), read by the IT admin; the console warns when no passed test is newer than 90 days.

### `account_deletion_requests` (L254.2, migration `960002`)
| Column | Type | Null | Notes |
|---|---|---|---|
| `id` | bigint unsigned | no | PK |
| `conference_id` | bigint unsigned | yes | FK → `conferences`: the account's |
| `user_id` | bigint unsigned | no | FK → `users`: the account to close |
| `reason` | text | no | 5–1000 characters, the person's own words; shown to the IT admin, never logged |
| `status` | varchar(12) | no | `pending` (default), `closed`, `refused` or `withdrawn`; index `(conference_id, status)` |
| `decided_by` | bigint unsigned | yes | FK → `users`: who closed or refused it (null for the console and for a withdrawal) |
| `decided_at` | timestamp | yes | when it was closed, refused or withdrawn |
| `note` | varchar(500) | yes | the IT admin's note (3–500 characters to refuse; optional to close) |
| `created_at`, `updated_at`, `deleted_at` | timestamp | yes | `created_at` is shown as `requested_at` |
| `pending_key` | tinyint unsigned | yes | generated: 1 while `status = pending` and not deleted, else null; unique `(user_id, pending_key)`, so an account has at most one pending request |

A tenant table with the conference scope; the `users:privileged close` command reads it without the scope. A closed request keeps `user_id`: the account row stays (anonymised, "Former user #id"), so reports, sign-offs and church records keep their link.

### `scheduled_task_runs` (L252.1, migration `970001`)
| Column | Type | Null | Notes |
|---|---|---|---|
| `id` | bigint unsigned | no | PK |
| `command` | varchar(191) | no | unique: the scheduled command as the schedule names it, without the PHP and artisan prefix (`backup:run`, `queue:work --stop-when-empty`) |
| `last_started_at` | timestamp | yes | when the last run began |
| `last_finished_at` | timestamp | yes | when the last run ended |
| `last_result` | varchar(10) | yes | `success` or `failure`; null while the first run is still going |
| `last_exit_code` | smallint | yes | the command's exit code |
| `last_duration_ms` | int unsigned | yes | |
| `last_success_at`, `last_failure_at` | timestamp | yes | the last of each |
| `created_at`, `updated_at`, `deleted_at` | timestamp | yes | |

Platform-wide like `backups` (no conference scope): the one cron line runs every conference's schedule. One row per command, updated in place by the scheduler's `before`, `onSuccess` and `onFailure` hooks (`App\Support\ScheduledTasks`), so the table stays as small as the schedule. A hook that cannot write never stops the task. No report content.

### `support_issues` (L253, migration `970002`)
| Column | Type | Null | Notes |
|---|---|---|---|
| `id` | bigint unsigned | no | PK |
| `conference_id` | bigint unsigned | no | FK → `conferences`; index `(conference_id, status)` |
| `title` | varchar(200) | no | 3–200 characters |
| `category` | varchar(20) | no | `sign_in`, `submission`, `upload`, `offline_sync`, `security` or `other` |
| `status` | varchar(16) | no | `open` (default), `in_progress`, `escalated` or `resolved` |
| `description` | text | yes | up to 5000 characters, the IT admin's words; never in the audit log |
| `resolution` | text | yes | up to 5000 characters; required while `resolved`; never in the audit log |
| `reporter_user_id` | bigint unsigned | yes | FK → `users`: the person who reported it, when they have an account |
| `reporter_name` | varchar(120) | yes | the person's name otherwise (null when `reporter_user_id` is set) |
| `account_id` | bigint unsigned | yes | FK → `users`: the account concerned; index |
| `reference_no` | varchar(60) | yes | a report's reference, metadata only (the report is not opened) |
| `created_by` | bigint unsigned | no | FK → `users`: the IT admin who logged it |
| `escalated_at` | timestamp | yes | the last time it was escalated to the system owners |
| `resolved_at` | timestamp | yes | set when it is resolved, cleared when it is reopened |
| `resolved_by` | bigint unsigned | yes | FK → `users` |
| `created_at`, `updated_at`, `deleted_at` | timestamp | yes | there is no delete route |

A tenant table with the conference scope. Read and written with `support.manage` (the IT admin). No report content: the form warns, and the audit entries (`support.create`, `support.update`) hold field names and states, never the description or the resolution.

## Columns added in phase 7

Migrations `2026_12_27_700001` to `700005` (change log above); one new table, `revoked_tokens` (`2026_12_28_700006`), under "Tables added in phase 7" below.
- `announcements`: `attachment_name` varchar(255) null, `attachment_mime` varchar(100) null, `attachment_size` int unsigned null (L200).
- `form_home_stats`: `denominator_key` varchar(191) null, the denominator of a `ratio` statistic (L198).
- `app_notifications`: `announcement_id` bigint unsigned null, FK → `announcements` (on delete set null), index `app_notifications_announcement_index` (G5, L200).
- Data: giving metrics soft-deleted (`700001`, G9); permission `announcements.moderate` granted to `it_admin` (`700004`).
- No schema change (L211.10): the `AppNotification` model now has the conference global scope (`BelongsToConference`), like every tenant table. Every writer already sets `conference_id`; a row with a NULL `conference_id` is not read by any scoped query.

## Tables added in phase 7

### `revoked_tokens` (L207.1)
| Column | Type | Null | Notes |
|---|---|---|---|
| `id` | bigint unsigned | no | PK |
| `conference_id` | bigint unsigned | no | FK → `conferences`; tenant global scope (the unauthenticated lookup reads it without one: a token hash is unique) |
| `user_id` | bigint unsigned | no | FK → `users` |
| `token_hash` | varchar(64) | no | the sha256 Sanctum stored in `personal_access_tokens.token`; index `revoked_tokens_token_hash_index` |
| `reason` | varchar(20) | no | `deactivated` or `rejected` |
| `revoked_at` | timestamp | no | index `revoked_tokens_revoked_at_index` (the prune) |
| `created_at`, `updated_at` | timestamp | yes | |

No `deleted_at`: a log, pruned after 180 days by the daily `model:prune --model=App\Models\RevokedToken` (L207.1). A record counts only while its user's `status` still equals its `reason` (a reactivated account's old tokens are a plain 401).

## Tables added in phase 5

All tenant tables: `conference_id` FK with the global scope; soft deletes.

### `form_requests`
`id, conference_id FK, kind varchar(12) new|change|retire|settings, form_id FK forms null (null for new), unit_id FK departments (the requesting unit: a department or an office; it is or becomes the owner), title varchar(200), details text, requested_by FK users, status varchar(12) default open (open|building|in_review|approved|published|declined|withdrawn), decided_by FK users null, decided_at timestamp null, decision_note varchar(2000) null, timestamps, deleted_at`; index `(unit_id, status)`, index `(form_id, status)`.

### `form_request_files`
`id, conference_id FK, form_request_id FK, name varchar(255) (the uploaded file name), path varchar(500) (private disk), mime varchar(100), size int unsigned (bytes), checksum char(64) (sha256), uploaded_by FK users, timestamps, deleted_at`; index `(form_request_id)`. JPEG, PNG or PDF, at most 5 MB a file and 10 files a request (checked in code).

### `form_version_approvals`
`id, conference_id FK, form_version_id FK, checksum char(64) (the definition approved), decision varchar(20) approved|changes_requested, applies_to_current_period tinyint(1) default 0 (the D45 choice, only the owner sets it), note text null, decided_by FK users, decided_unit_id FK departments, decided_at timestamp, review_round int unsigned default 0 (the review round decided on, migration 000008), current_period_id FK periods null (the current period of the version's cycle at the decision, 000008), timestamps, deleted_at`; index `(form_version_id, decided_at)`. Append-only: never updated or deleted.

### `form_draft_saves`
`id, conference_id FK, form_version_id FK, seq int unsigned (1, 2, … per version), definition json (the definition a save replaced), checksum char(64), saved_by FK users null (who made the save that replaced it), timestamps, deleted_at`; unique `(form_version_id, seq)`. Append-only.

### `form_home_stats`
`id, conference_id FK, form_id FK, field_key varchar(191) (a metric key, `<section>.<field>` or `<section>.<column>`), kind varchar(16) kpi|line|bars_zone|bars_district|donut, label json {en, lg?}, total varchar(8) sum|average|latest, sort smallint unsigned default 0, active tinyint(1) default 1, timestamps, deleted_at`; index `(form_id, active)`.

### Columns added in phase 5
- `form_versions`: `state`, `submitted_at`, `submitted_by`, `request_id`, `staged_settings`, `review_round`, `submitted_checksum`; index `(form_id, state)`. A published version (`published_at` set) is never changed or deleted: the model refuses it (`409 version_immutable`).
- `forms`: `retired_from`, `retired_at`, `retired_by`, `retire_request_id`; `status` may be `retired`.

## Tables added in phase 4

### `reference_counters`
`id, conference_id FK, year smallint unsigned, last_value int unsigned default 0, timestamps, deleted_at`; unique `reference_counters_unique (conference_id, year)`. The last reference sequence number issued in a conference for a period year (L112). Rows are never deleted; a send locks its row (`SELECT … FOR UPDATE`) inside the send's transaction, so the numbers have no gaps and never repeat.

### Columns added in phase 4
- `submission_revisions.verify_token` char(32) null, unique: the verify code printed on that sent version (L112). Never sent in a list or logged.

## Tables added in phase 2B

### `structure_types`
`id, conference_id FK, level varchar(16) church|district, key varchar(16), name varchar(120) (English; Luganda in `translations` term `church_type.<key>` / `district_type.<key>`), sort smallint unsigned default 0, retired_on date null, timestamps, deleted_at, alive_key (generated)`; unique `structure_types_unique (conference_id, level, key, alive_key)`. A retired type stays on the records that have it and cannot be chosen for new ones. Keys are never changed or reused (L65).

### `church_placements`
`id, conference_id FK, church_id FK churches, district_id FK districts, from_date date (inclusive), to_date date null (exclusive; null = open), created_by FK users null (on delete set null), timestamps, deleted_at`; index `(conference_id, church_id, from_date)`, index `(district_id, from_date)`. The church's district on each date. Rows of one church never overlap; a move closes the row containing its date and opens a new one; a cut replaces later rows (soft-deleted); adjacent rows with the same district merge.

### `district_placements`
`id, conference_id FK, district_id FK districts, zone_id FK zones, from_date date, to_date date null, created_by FK users null, timestamps, deleted_at`; index `(conference_id, district_id, from_date)`, index `(zone_id, from_date)`. The district's zone on each date, same rules.

### Columns changed in phase 2B
- `zones.retired_on`; `districts.type`, `districts.retired_on`; `churches.retired_on`, `location`, `contact_name`, `contact_phone`, `contact_email`.
- Removed: `churches.active`, `districts.status` (L64).
- Listed on a date T: a church whose placement valid on T is the district and whose `retired_on` is null or after T; a district likewise for its zone; a zone whose `retired_on` is null or after T. A period lists what is listed on its `starts_on`.

## Tables added in phase 1

All tenant tables: `conference_id` FK with the global scope; soft deletes; `alive_key` where a unique must ignore deleted rows.

### `form_audiences`
`id, conference_id, form_id FK, department_id FK null (unit: department or office), audience varchar(16) unit|zone_leaders, relation varchar(16) recipient|viewer, section_key varchar(64) null, created_by FK users null, timestamps, deleted_at, alive_key`; generated `audience_key`; unique `(form_id, audience_key, alive_key)`. Sent to = `recipient` rows; Seen by = `viewer` rows; a `section_key` limits the row to one section. The owner unit is `forms.department_id`.

### `submission_changes`
`id, conference_id, submission_id FK, revision_id FK submission_revisions null, field_path varchar(255), old_value json null, new_value json null, user_id FK, reason varchar(16) edit_window|edit_grant|correction, created_at, updated_at, deleted_at`; index `(submission_id, created_at)`. One row per changed path: the paths the editor named and every other path whose stored value the edit changed (calculated, defaulted or derived values).

### `edit_requests`
`id, conference_id, submission_id FK, requested_by FK users, reason text, status varchar(12) pending|granted|refused|cancelled|expired, decided_by FK null, decided_at null, decision_note varchar(500) null, grant_hours smallint null, grant_ends_at timestamp null, ended_at timestamp null (p9, L247.2), ended_by FK users null (p9), timestamps, deleted_at`; index `(submission_id, status)`. No code writes `cancelled` or `expired`: a grant past `grant_ends_at` keeps `granted`, and the API reads it as `expired` (p9).

### `submission_signoffs`
`id, conference_id, submission_id FK, side varchar(12) treasurer|pastor, user_id FK, signed_at, cleared_at null, cleared_reason varchar(32) null, timestamps, deleted_at`; index `(submission_id, side)`.

### `interventions`
`id, conference_id, submission_id FK, requested_by FK users, requester_kind varchar(12) it_admin|system_owner, reason text, status varchar(12) pending|approved|refused|cancelled|expired|revoked|withdrawn (p9, L245: `withdrawn` by the requester; `expired` written by the nightly `interventions:expire`; no schema change), decided_by FK null, decided_at null, decision_note varchar(500) null, grant_hours smallint null, expires_at timestamp null, timestamps, deleted_at`; index `(submission_id, status)`.

### `reporting_policies`
`id, conference_id, scope varchar(8) cycle|form, cycle varchar(16) null, form_id FK null, key varchar(48), value json, effective_from date, created_by FK users null, note varchar(255) null, timestamps, deleted_at, alive_key, policy_key (generated)`; unique `(conference_id, policy_key, key, effective_from, alive_key)`.

### `submission_receipts`
`id, conference_id, submission_id FK, department_id FK (receiving unit), received_by FK users null (null = system), received_at, source varchar(8) manual|auto, timestamps, deleted_at, alive_key`; unique `(submission_id, department_id, alive_key)`.

### `translations` (phase 2)
`id, conference_id FK, locale varchar(8), namespace varchar(8) app|term|form, form_key varchar(64) null (namespace form only), key varchar(191), value text, updated_by FK users null (on delete set null), timestamps, deleted_at, alive_key (generated), scope_key varchar(64) (generated, coalesce(form_key, ''))`; unique `translations_unique (conference_id, locale, namespace, scope_key, key, alive_key)`; index `(conference_id, namespace, form_key)`. One override per conference, language, namespace and key (L10): `app` = app label keys of `app/src/i18n/en.json`, `term` = level, role and department names, `form` = label paths of one form (L11). A removed override is soft-deleted.

### Columns added to existing tables
- `departments.kind` (`department`|`office`).
- `postings`: `post_type`, `zone_id`, `department_id`, `handover_from_id`, `ended_by`, `end_reason`, `legacy_source`, `legacy_id`; `district_id` nullable; `active_pastor_district` removed.
- `forms`: `requires_sign_off`, `filler`. `form_versions`: `subject_level`, `cycle`, `applies_from`, `applies_to_current_period`.
- `submissions`: `church_id`, `first_submitted_by`, `first_submitted_at`, `edit_window_ends_at`, `edit_count`, `last_edited_at`, `last_edited_by`, `finalised_at`; `subject_key` covers `church:<id>`.
- `period_waivers`: `subject_type`, `zone_id`, `church_id`, `subject_key`; `district_id` nullable.
- `announcements`: `audience_kind`, `edited_at`, `edited_by`, `hidden_at`, `hidden_by`.
- `draft_field_edits.answers_version`.
- `delegations.requested_by` (FK users, null).
- `users.password_temporary_until` (timestamp, null; D76; filled for accounts flagged before D76 by the D77 migration).


## Baseline tables

### `announcements`

| Column | Type | Null | Key |
|---|---|---|---|
| id | bigint(20) unsigned | NO | PRI |
| conference_id | bigint(20) unsigned | NO | MUL FK→conferences |
| author_id | bigint(20) unsigned | NO | MUL FK→users |
| title | varchar(255) | NO |  |
| body | text | NO |  |
| audience | longtext | YES |  |
| attachment_path | varchar(255) | YES |  |
| published_at | timestamp | YES |  |
| created_at | timestamp | YES |  |
| updated_at | timestamp | YES |  |
| deleted_at | timestamp | YES |  |

### `announcement_reads`

| Column | Type | Null | Key |
|---|---|---|---|
| id | bigint(20) unsigned | NO | PRI |
| conference_id | bigint(20) unsigned | NO | MUL FK→conferences |
| announcement_id | bigint(20) unsigned | NO | MUL FK→announcements |
| user_id | bigint(20) unsigned | NO | MUL FK→users |
| read_at | timestamp | NO |  |
| created_at | timestamp | YES |  |
| updated_at | timestamp | YES |  |

### `app_notifications`

| Column | Type | Null | Key |
|---|---|---|---|
| id | bigint(20) unsigned | NO | PRI |
| conference_id | bigint(20) unsigned | YES | MUL FK→conferences |
| user_id | bigint(20) unsigned | NO | MUL FK→users |
| type | varchar(64) | NO |  |
| title | varchar(255) | NO |  |
| body | text | YES |  |
| data | longtext | YES |  |
| read_at | timestamp | YES |  |
| created_at | timestamp | YES |  |
| updated_at | timestamp | YES |  |
| deleted_at | timestamp | YES |  |

### `attachments`

| Column | Type | Null | Key |
|---|---|---|---|
| id | bigint(20) unsigned | NO | PRI |
| conference_id | bigint(20) unsigned | NO | MUL FK→conferences |
| submission_id | bigint(20) unsigned | NO | MUL FK→submissions |
| field_key | varchar(128) | NO |  |
| path | varchar(255) | NO |  |
| mime | varchar(128) | NO |  |
| size | int(10) unsigned | NO |  |
| checksum | char(64) | NO |  |
| uploaded_by | bigint(20) unsigned | NO | MUL FK→users |
| created_at | timestamp | YES |  |
| updated_at | timestamp | YES |  |
| deleted_at | timestamp | YES |  |

### `audit_logs`

| Column | Type | Null | Key |
|---|---|---|---|
| id | bigint(20) unsigned | NO | PRI |
| conference_id | bigint(20) unsigned | YES | MUL FK→conferences |
| user_id | bigint(20) unsigned | YES | MUL FK→users |
| action | varchar(64) | NO |  |
| subject_type | varchar(64) | YES |  |
| subject_id | varchar(64) | YES |  |
| ip | varchar(45) | YES |  |
| user_agent | varchar(512) | YES |  |
| meta | longtext | YES |  |
| created_at | timestamp | NO |  |

Indexes: `(conference_id, created_at)` (baseline); `audit_logs_read_dedupe_index` `(user_id, action, subject_type, subject_id, created_at)` (p6, L196: the autosave's 30-minute `giving.view` check); `audit_logs_conference_action_index` `(conference_id, action)` (p9, L243: the audit log's action and category filters and its action menu). The `conference_id` foreign key uses the first, the `user_id` foreign key the second (InnoDB dropped the index it had made for that key when the second was added). `audit_logs_subject_index` `(subject_type, subject_id)` (p9, L265.4).

### `backups`

| Column | Type | Null | Key |
|---|---|---|---|
| id | bigint(20) unsigned | NO | PRI |
| conference_id | bigint(20) unsigned | YES | MUL FK→conferences |
| path | varchar(255) | NO |  |
| size | bigint(20) unsigned | NO |  |
| created_by | bigint(20) unsigned | YES | MUL FK→users |
| downloaded_at | timestamp | YES |  |
| created_at | timestamp | YES |  |
| updated_at | timestamp | YES |  |
| deleted_at | timestamp | YES |  |

### `cache`

| Column | Type | Null | Key |
|---|---|---|---|
| key | varchar(255) | NO | PRI |
| value | mediumtext | NO |  |
| expiration | int(11) | NO | MUL |

### `cache_locks`

| Column | Type | Null | Key |
|---|---|---|---|
| key | varchar(255) | NO | PRI |
| owner | varchar(255) | NO |  |
| expiration | int(11) | NO | MUL |

### `churches`

| Column | Type | Null | Key |
|---|---|---|---|
| id | bigint(20) unsigned | NO | PRI |
| conference_id | bigint(20) unsigned | NO | MUL FK→conferences |
| district_id | bigint(20) unsigned | NO | MUL FK→districts |
| name | varchar(255) | NO |  |
| type | varchar(16) | NO |  |
| active | tinyint(1) | NO |  |
| sort | smallint(5) unsigned | NO |  |
| created_at | timestamp | YES |  |
| updated_at | timestamp | YES |  |
| deleted_at | timestamp | YES |  |
| alive_key | tinyint(3) unsigned | YES |  |

### `conferences`

| Column | Type | Null | Key |
|---|---|---|---|
| id | bigint(20) unsigned | NO | PRI |
| name | varchar(255) | NO |  |
| slug | varchar(64) | NO | MUL |
| logo_path | varchar(255) | YES |  |
| theme | longtext | YES |  |
| default_language | varchar(8) | NO |  |
| default_currency | varchar(8) | NO |  |
| structure_labels | longtext | YES |  |
| settings | longtext | YES |  |
| is_demo | tinyint(1) | NO |  |
| status | varchar(16) | NO |  |
| created_at | timestamp | YES |  |
| updated_at | timestamp | YES |  |
| deleted_at | timestamp | YES |  |
| alive_key | tinyint(3) unsigned | YES |  |

### `corrections`

| Column | Type | Null | Key |
|---|---|---|---|
| id | bigint(20) unsigned | NO | PRI |
| conference_id | bigint(20) unsigned | NO | MUL FK→conferences |
| submission_id | bigint(20) unsigned | NO | MUL FK→submissions |
| requested_by | bigint(20) unsigned | NO | MUL FK→users |
| note | text | NO |  |
| requested_at | timestamp | NO |  |
| resolved_at | timestamp | YES |  |
| resolved_by | bigint(20) unsigned | YES | MUL FK→users |
| created_at | timestamp | YES |  |
| updated_at | timestamp | YES |  |
| deleted_at | timestamp | YES |  |

### `currencies`

| Column | Type | Null | Key |
|---|---|---|---|
| id | bigint(20) unsigned | NO | PRI |
| conference_id | bigint(20) unsigned | NO | MUL FK→conferences |
| code | varchar(8) | NO |  |
| name | varchar(255) | NO |  |
| symbol | varchar(16) | NO |  |
| decimals | tinyint(3) unsigned | NO |  |
| is_default | tinyint(1) | NO |  |
| active | tinyint(1) | NO |  |
| created_at | timestamp | YES |  |
| updated_at | timestamp | YES |  |
| deleted_at | timestamp | YES |  |
| alive_key | tinyint(3) unsigned | YES |  |

### `delegations`

| Column | Type | Null | Key |
|---|---|---|---|
| id | bigint(20) unsigned | NO | PRI |
| conference_id | bigint(20) unsigned | NO | MUL FK→conferences |
| user_id | bigint(20) unsigned | NO | MUL FK→users |
| form_id | bigint(20) unsigned | YES | MUL FK→forms |
| scope_type | varchar(16) | NO |  |
| scope_id | bigint(20) unsigned | YES |  |
| expires_on | date | YES |  |
| granted_by | bigint(20) unsigned | NO | MUL FK→users |
| revoked_at | timestamp | YES |  |
| created_at | timestamp | YES |  |
| updated_at | timestamp | YES |  |
| deleted_at | timestamp | YES |  |
| confirmation | varchar(12) | NO | MUL (p9, L265.2; default `pending`) |
| lapses_at | timestamp | YES | (p9, L265.2) |
| decided_at | timestamp | YES | (p9, L265.2) |

(`requested_by`, added in p1, names the officer who asked.) A delegation grants only when `confirmation` is `confirmed` by that officer (L265.2), it is not revoked and `expires_on` has not passed.

### `departments`

| Column | Type | Null | Key |
|---|---|---|---|
| id | bigint(20) unsigned | NO | PRI |
| conference_id | bigint(20) unsigned | NO | MUL FK→conferences |
| key | varchar(64) | NO |  |
| name | varchar(255) | NO |  |
| sort | smallint(5) unsigned | NO |  |
| created_at | timestamp | YES |  |
| updated_at | timestamp | YES |  |
| deleted_at | timestamp | YES |  |
| alive_key | tinyint(3) unsigned | YES |  |

### `department_users`

| Column | Type | Null | Key |
|---|---|---|---|
| id | bigint(20) unsigned | NO | PRI |
| conference_id | bigint(20) unsigned | NO | MUL FK→conferences |
| department_id | bigint(20) unsigned | NO | MUL FK→departments |
| user_id | bigint(20) unsigned | NO | MUL FK→users |
| role | varchar(16) | NO |  |
| created_at | timestamp | YES |  |
| updated_at | timestamp | YES |  |
| deleted_at | timestamp | YES |  |
| alive_key | tinyint(3) unsigned | YES |  |

### `device_tokens`

| Column | Type | Null | Key |
|---|---|---|---|
| id | bigint(20) unsigned | NO | PRI |
| conference_id | bigint(20) unsigned | YES | MUL FK→conferences |
| user_id | bigint(20) unsigned | NO | MUL FK→users |
| platform | varchar(16) | NO |  |
| token | text | NO |  |
| keys | longtext | YES |  |
| token_hash | char(64) | NO | UNI |
| last_seen_at | timestamp | YES |  |
| created_at | timestamp | YES |  |
| updated_at | timestamp | YES |  |
| deleted_at | timestamp | YES |  |

### `districts`

| Column | Type | Null | Key |
|---|---|---|---|
| id | bigint(20) unsigned | NO | PRI |
| conference_id | bigint(20) unsigned | NO | MUL FK→conferences |
| zone_id | bigint(20) unsigned | NO | MUL FK→zones |
| name | varchar(255) | NO |  |
| status | varchar(16) | NO |  |
| created_at | timestamp | YES |  |
| updated_at | timestamp | YES |  |
| deleted_at | timestamp | YES |  |
| alive_key | tinyint(3) unsigned | YES |  |

### `draft_field_edits`

| Column | Type | Null | Key |
|---|---|---|---|
| id | bigint(20) unsigned | NO | PRI |
| conference_id | bigint(20) unsigned | NO | MUL FK→conferences |
| submission_id | bigint(20) unsigned | NO | MUL FK→submissions |
| field_path | varchar(255) | NO |  |
| user_id | bigint(20) unsigned | NO | MUL FK→users |
| edited_at | timestamp | NO |  |
| created_at | timestamp | YES |  |
| updated_at | timestamp | YES |  |
| deleted_at | timestamp | YES |  |

### `failed_jobs`

Rows older than 7 days are pruned daily by the scheduled `queue:prune-failed --hours=168` (`routes/console.php`).

| Column | Type | Null | Key |
|---|---|---|---|
| id | bigint(20) unsigned | NO | PRI |
| uuid | varchar(255) | NO | UNI |
| connection | text | NO |  |
| queue | text | NO |  |
| payload | longtext | NO |  |
| exception | longtext | NO |  |
| failed_at | timestamp | NO |  |

### `forms`

| Column | Type | Null | Key |
|---|---|---|---|
| id | bigint(20) unsigned | NO | PRI |
| conference_id | bigint(20) unsigned | NO | MUL FK→conferences |
| key | varchar(64) | NO |  |
| name | varchar(255) | NO |  |
| display_name | varchar(255) | YES |  |
| department_id | bigint(20) unsigned | YES | MUL FK→departments |
| cycle | varchar(16) | NO |  |
| subject_level | varchar(16) | NO |  |
| due_rule | longtext | YES |  |
| status | varchar(16) | NO |  |
| current_version_id | bigint(20) unsigned | YES | MUL FK→form_versions |
| created_at | timestamp | YES |  |
| updated_at | timestamp | YES |  |
| deleted_at | timestamp | YES |  |
| alive_key | tinyint(3) unsigned | YES |  |

### `form_versions`

| Column | Type | Null | Key |
|---|---|---|---|
| id | bigint(20) unsigned | NO | PRI |
| conference_id | bigint(20) unsigned | NO | MUL FK→conferences |
| form_id | bigint(20) unsigned | NO | MUL FK→forms |
| version | int(10) unsigned | NO |  |
| definition | longtext | NO |  |
| checksum | char(64) | NO |  |
| published_at | timestamp | YES |  |
| created_by | bigint(20) unsigned | YES | MUL FK→users |
| created_at | timestamp | YES |  |
| updated_at | timestamp | YES |  |
| deleted_at | timestamp | YES |  |
| alive_key | tinyint(3) unsigned | YES |  |

`definition` is the form definition JSON as published. It is read as schema v2 through `FormDefinitionCast` (phase 4, L106); the row itself is never rewritten.

### `jobs`

| Column | Type | Null | Key |
|---|---|---|---|
| id | bigint(20) unsigned | NO | PRI |
| queue | varchar(255) | NO | MUL |
| payload | longtext | NO |  |
| attempts | tinyint(3) unsigned | NO |  |
| reserved_at | int(10) unsigned | YES |  |
| available_at | int(10) unsigned | NO |  |
| created_at | int(10) unsigned | NO |  |

### `job_batches`

| Column | Type | Null | Key |
|---|---|---|---|
| id | varchar(255) | NO | PRI |
| name | varchar(255) | NO |  |
| total_jobs | int(11) | NO |  |
| pending_jobs | int(11) | NO |  |
| failed_jobs | int(11) | NO |  |
| failed_job_ids | longtext | NO |  |
| options | mediumtext | YES |  |
| cancelled_at | int(11) | YES |  |
| created_at | int(11) | NO |  |
| finished_at | int(11) | YES |  |

### `metrics`

| Column | Type | Null | Key |
|---|---|---|---|
| id | bigint(20) unsigned | NO | PRI |
| conference_id | bigint(20) unsigned | NO | MUL FK→conferences |
| submission_id | bigint(20) unsigned | NO | MUL FK→submissions |
| form_id | bigint(20) unsigned | NO | MUL FK→forms |
| period_id | bigint(20) unsigned | NO | MUL FK→periods |
| district_id | bigint(20) unsigned | YES | MUL FK→districts |
| zone_id | bigint(20) unsigned | YES | MUL FK→zones |
| church_id | bigint(20) unsigned | YES | MUL FK→churches |
| field_key | varchar(128) | NO |  |
| row_key | varchar(128) | YES |  |
| value_num | decimal(20,4) | YES |  |
| value_text | text | YES |  |
| currency_code | varchar(8) | YES |  |
| created_at | timestamp | YES |  |
| updated_at | timestamp | YES |  |
| deleted_at | timestamp | YES |  |

### `migrations`

| Column | Type | Null | Key |
|---|---|---|---|
| id | int(10) unsigned | NO | PRI |
| migration | varchar(255) | NO |  |
| batch | int(11) | NO |  |

### `model_has_permissions`

| Column | Type | Null | Key |
|---|---|---|---|
| permission_id | bigint(20) unsigned | NO | PRI FK→permissions |
| model_type | varchar(255) | NO | PRI |
| model_id | bigint(20) unsigned | NO | PRI |
| conference_id | bigint(20) unsigned | NO | PRI |

### `model_has_roles`

| Column | Type | Null | Key |
|---|---|---|---|
| role_id | bigint(20) unsigned | NO | PRI FK→roles |
| model_type | varchar(255) | NO | PRI |
| model_id | bigint(20) unsigned | NO | PRI |
| conference_id | bigint(20) unsigned | NO | PRI |

### `officer_assistants`

| Column | Type | Null | Key |
|---|---|---|---|
| id | bigint(20) unsigned | NO | PRI |
| conference_id | bigint(20) unsigned | NO | MUL FK→conferences |
| assistant_user_id | bigint(20) unsigned | NO | MUL FK→users |
| officer_user_id | bigint(20) unsigned | NO | MUL FK→users |
| permissions | longtext | YES |  |
| created_at | timestamp | YES |  |
| updated_at | timestamp | YES |  |
| deleted_at | timestamp | YES |  |
| confirmation | varchar(12) | NO | MUL (p9, L265.2; default `pending`) |
| prepared_by | bigint(20) unsigned | YES | MUL FK→users (p9, L265.2) |
| lapses_at | timestamp | YES | (p9, L265.2) |
| decided_at | timestamp | YES | (p9, L265.2) |

A seat grants only when `confirmation` is `confirmed`: the officer named in `officer_user_id` confirms it (L265.2). A pending one lapses at `lapses_at` (7 days after it was prepared).

### `periods`

| Column | Type | Null | Key |
|---|---|---|---|
| id | bigint(20) unsigned | NO | PRI |
| conference_id | bigint(20) unsigned | NO | MUL FK→conferences |
| cycle | varchar(16) | NO |  |
| year | smallint(5) unsigned | NO |  |
| number | tinyint(3) unsigned | NO |  |
| starts_on | date | NO |  |
| ends_on | date | NO |  |
| due_on | date | NO |  |
| label | varchar(64) | NO |  |
| created_at | timestamp | YES |  |
| updated_at | timestamp | YES |  |
| deleted_at | timestamp | YES |  |
| alive_key | tinyint(3) unsigned | YES |  |

### `period_waivers`

| Column | Type | Null | Key |
|---|---|---|---|
| id | bigint(20) unsigned | NO | PRI |
| conference_id | bigint(20) unsigned | NO | MUL FK→conferences |
| district_id | bigint(20) unsigned | NO | MUL FK→districts |
| form_id | bigint(20) unsigned | NO | MUL FK→forms |
| period_id | bigint(20) unsigned | NO | MUL FK→periods |
| reason | text | NO |  |
| granted_by | bigint(20) unsigned | NO | MUL FK→users |
| granted_at | timestamp | NO |  |
| created_at | timestamp | YES |  |
| updated_at | timestamp | YES |  |
| deleted_at | timestamp | YES |  |
| alive_key | tinyint(3) unsigned | YES |  |

### `permissions`

| Column | Type | Null | Key |
|---|---|---|---|
| id | bigint(20) unsigned | NO | PRI |
| name | varchar(255) | NO | MUL |
| guard_name | varchar(255) | NO |  |
| created_at | timestamp | YES |  |
| updated_at | timestamp | YES |  |

### `personal_access_tokens`

| Column | Type | Null | Key |
|---|---|---|---|
| id | bigint(20) unsigned | NO | PRI |
| tokenable_type | varchar(255) | NO | MUL |
| tokenable_id | bigint(20) unsigned | NO |  |
| name | text | NO |  |
| token | varchar(64) | NO | UNI |
| abilities | text | YES |  |
| last_used_at | timestamp | YES |  |
| expires_at | timestamp | YES | MUL |
| created_at | timestamp | YES |  |
| updated_at | timestamp | YES |  |

### `postings`

| Column | Type | Null | Key |
|---|---|---|---|
| id | bigint(20) unsigned | NO | PRI |
| conference_id | bigint(20) unsigned | NO | MUL FK→conferences |
| user_id | bigint(20) unsigned | NO | MUL FK→users |
| district_id | bigint(20) unsigned | NO | MUL FK→districts |
| church_id | bigint(20) unsigned | YES | MUL FK→churches |
| position | varchar(24) | NO |  |
| claims_zone_leadership | tinyint(1) | NO |  |
| status | varchar(16) | NO |  |
| starts_on | date | YES |  |
| ends_on | date | YES |  |
| created_at | timestamp | YES |  |
| updated_at | timestamp | YES |  |
| deleted_at | timestamp | YES |  |
| active_pastor_district | bigint(20) unsigned | YES | UNI |

### `roles`

| Column | Type | Null | Key |
|---|---|---|---|
| id | bigint(20) unsigned | NO | PRI |
| conference_id | bigint(20) unsigned | YES | MUL |
| name | varchar(255) | NO |  |
| guard_name | varchar(255) | NO |  |
| created_at | timestamp | YES |  |
| updated_at | timestamp | YES |  |

### `role_has_permissions`

| Column | Type | Null | Key |
|---|---|---|---|
| permission_id | bigint(20) unsigned | NO | PRI FK→permissions |
| role_id | bigint(20) unsigned | NO | PRI FK→roles |

### `sessions`

| Column | Type | Null | Key |
|---|---|---|---|
| id | varchar(255) | NO | PRI |
| user_id | bigint(20) unsigned | YES | MUL |
| ip_address | varchar(45) | YES |  |
| user_agent | text | YES |  |
| payload | longtext | NO |  |
| last_activity | int(11) | NO | MUL |

### `settings`

| Column | Type | Null | Key |
|---|---|---|---|
| id | bigint(20) unsigned | NO | PRI |
| conference_id | bigint(20) unsigned | NO | MUL FK→conferences |
| key | varchar(128) | NO |  |
| value | longtext | NO |  |
| created_at | timestamp | YES |  |
| updated_at | timestamp | YES |  |
| deleted_at | timestamp | YES |  |
| alive_key | tinyint(3) unsigned | YES |  |

### `submissions`

| Column | Type | Null | Key |
|---|---|---|---|
| id | bigint(20) unsigned | NO | PRI |
| conference_id | bigint(20) unsigned | NO | MUL FK→conferences |
| form_id | bigint(20) unsigned | NO | MUL FK→forms |
| form_version_id | bigint(20) unsigned | NO | MUL FK→form_versions |
| period_id | bigint(20) unsigned | NO | MUL FK→periods |
| subject_type | varchar(16) | NO |  |
| district_id | bigint(20) unsigned | YES | MUL FK→districts |
| zone_id | bigint(20) unsigned | YES | MUL FK→zones |
| subject_key | varchar(64) | YES |  |
| status | varchar(16) | NO |  |
| answers | longtext | YES |  |
| na_flags | longtext (JSON, p6, L190) | YES |  |
| answers_version | int(10) unsigned | NO |  |
| is_late | tinyint(1) | NO |  |
| completeness_pct | decimal(5,2) | NO |  |
| reference_no | varchar(64) | YES |  |
| submitted_by | bigint(20) unsigned | YES | MUL FK→users |
| submitted_at | timestamp | YES |  |
| received_at | timestamp | YES |  |
| received_by | bigint(20) unsigned | YES | MUL FK→users |
| created_at | timestamp | YES |  |
| updated_at | timestamp | YES |  |
| deleted_at | timestamp | YES |  |
| alive_key | tinyint(3) unsigned | YES |  |

### `submission_revisions`

| Column | Type | Null | Key |
|---|---|---|---|
| id | bigint(20) unsigned | NO | PRI |
| conference_id | bigint(20) unsigned | NO | MUL FK→conferences |
| submission_id | bigint(20) unsigned | NO | MUL FK→submissions |
| version | int(10) unsigned | NO |  |
| snapshot | longtext | NO |  |
| action | varchar(16) | NO |  |
| actor_id | bigint(20) unsigned | YES | MUL FK→users |
| note | text | YES |  |
| verify_token | char(32) | YES | UNI (phase 4) |
| created_at | timestamp | YES |  |
| updated_at | timestamp | YES |  |
| deleted_at | timestamp | YES |  |

### `submission_rows`

| Column | Type | Null | Key |
|---|---|---|---|
| id | bigint(20) unsigned | NO | PRI |
| conference_id | bigint(20) unsigned | NO | MUL FK→conferences |
| submission_id | bigint(20) unsigned | NO | MUL FK→submissions |
| church_id | bigint(20) unsigned | NO | MUL FK→churches |
| status | varchar(16) | NO |  |
| completeness_pct | decimal(5,2) | NO |  |
| updated_by | bigint(20) unsigned | YES | MUL FK→users |
| row_updated_at | timestamp | YES |  |
| created_at | timestamp | YES |  |
| updated_at | timestamp | YES |  |
| deleted_at | timestamp | YES |  |
| alive_key | tinyint(3) unsigned | YES |  |

### `targets`

| Column | Type | Null | Key |
|---|---|---|---|
| id | bigint(20) unsigned | NO | PRI |
| conference_id | bigint(20) unsigned | NO | MUL FK→conferences |
| form_id | bigint(20) unsigned | NO | MUL FK→forms |
| field_key | varchar(128) | NO |  |
| scope_type | varchar(16) | NO |  |
| scope_id | bigint(20) unsigned | YES |  |
| year | smallint(5) unsigned | NO |  |
| quarter | tinyint(3) unsigned | YES |  |
| value | decimal(20,4) | NO |  |
| created_at | timestamp | YES |  |
| updated_at | timestamp | YES |  |
| deleted_at | timestamp | YES |  |

### `users`

| Column | Type | Null | Key |
|---|---|---|---|
| id | bigint(20) unsigned | NO | PRI |
| conference_id | bigint(20) unsigned | YES | MUL FK→conferences |
| name | varchar(255) | NO |  |
| phone | varchar(32) | YES |  |
| email | varchar(255) | NO |  |
| password | varchar(255) | NO |  |
| status | varchar(16) | NO |  |
| language | varchar(8) | NO |  |
| theme | varchar(16) | NO |  |
| lite_look | tinyint(1) | NO |  |
| must_change_password | tinyint(1) | NO |  |
| password_temporary_until | timestamp | YES |  |
| policy_accepted_at | timestamp | YES |  |
| last_login_at | timestamp | YES |  |
| decided_by | bigint(20) unsigned | YES |  |
| decided_at | timestamp | YES |  |
| decision_note | varchar(500) | YES |  |
| remember_token | varchar(100) | YES |  |
| created_at | timestamp | YES |  |
| updated_at | timestamp | YES |  |
| deleted_at | timestamp | YES |  |
| conference_key | bigint(20) unsigned | YES | MUL |
| alive_key | tinyint(3) unsigned | YES |  |

### `zones`

| Column | Type | Null | Key |
|---|---|---|---|
| id | bigint(20) unsigned | NO | PRI |
| conference_id | bigint(20) unsigned | NO | MUL FK→conferences |
| code | varchar(16) | NO |  |
| name | varchar(255) | NO |  |
| type | varchar(16) | NO |  |
| sort | smallint(5) unsigned | NO |  |
| created_at | timestamp | YES |  |
| updated_at | timestamp | YES |  |
| deleted_at | timestamp | YES |  |
| alive_key | tinyint(3) unsigned | YES |  |

### `zone_leaders`

| Column | Type | Null | Key |
|---|---|---|---|
| id | bigint(20) unsigned | NO | PRI |
| conference_id | bigint(20) unsigned | NO | MUL FK→conferences |
| zone_id | bigint(20) unsigned | NO | MUL FK→zones |
| user_id | bigint(20) unsigned | NO | MUL FK→users |
| starts_on | date | YES |  |
| ends_on | date | YES |  |
| created_at | timestamp | YES |  |
| updated_at | timestamp | YES |  |
| deleted_at | timestamp | YES |  |
