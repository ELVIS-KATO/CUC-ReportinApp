# API contract

The agreed contract between `api/` and `app/`. The backend engineer documents every change here **before** implementing it; the frontend uses only what is written here. Base URL `/api/v1`, Sanctum bearer tokens.

## Change log

| Date | Phase | Endpoint | Change | D-numbers |
|---|---|---|---|---|
| 2026-12-21 | p0 | (none) | Baseline: the endpoints below, moved from `docs/api.md` | |
| 2026-12-21 | p1 | `GET /submissions/{id}/pdf`, `GET /submissions/{id}/xlsx`, `GET /submissions/export.xlsx`, `GET /forms/womens_ministries_q/periods/{period}/assembled.(pdf\|xlsx)` | No late or on-time mark on paper: the PDF `(LATE)` mark, the single-report Excel `LATE` cell and the list Excel "Late" column are removed. The list Excel "Status" column is neutral: `draft`, `submitted`, `returned` or `received` (submitted and stamped received). The `late` query filter still filters rows. In-app `display_status` / `is_late` on JSON endpoints are unchanged. | D53 |
| 2026-12-21 | p1 | `POST /auth/register` | `position` accepts `district_pastor` or `associate_pastor`; the legacy `associate` is still accepted and stored as `associate_pastor`. Any other value is 422. | D25, D61 |
| 2026-12-21 | p1 | `POST /auth/forgot-password`, `POST /auth/reset-password` | New, public: self-service password reset by email (no SMS). See "Authentication". | D46, D61 |
| 2026-12-21 | p1 | all throttled routes | A 429 from a route throttle now uses the standard error envelope, code `too_many_requests`, with a `Retry-After` header (before: Laravel's bare `{"message"}`). | D46 |
| 2026-12-21 | p1 | `POST /auth/forgot-password`, `POST /auth/reset-password` | Timing: every answer takes at least 1 s (outer timebox around the whole request work, audit write included), so response time does not reveal whether an account exists or a token is valid; only a completed reset may answer sooner. No change to bodies or codes. | D46, D61 |
| 2026-12-22 | p1 | many (see "Phase 1: data model and permissions") | New permission and role names; recipient-based return/received/waive/review with per-unit receipts and auto-receipt on open; edits, changes, edit requests, sign-off, interventions, postings, treasurer registrations, staff list, reporting policies, form audiences; announcement audiences and hide/edit/delete; `already_sent`, `draft_conflict`, `send_gate_closed`, `posting_warnings`; removed `POST /submissions/{id}/reopen` and `/admin/support-access`. | D2, D3, D19, D24, D26, D27, D31, D33–D40, D50, D62–D75 |
| 2026-12-23 | p1 | delegations, assistants, postings, users, staff, changes, edits, attachments, settings, my/forms, reporting policies, registrations, announcements, assembled export, periods, publish | Phase 1 review fixes (see "Phase 1 review fixes"): stricter delegation and posting rules, giving and attachment trimming, settings as policy shortcuts, weekly and annual periods, `422 no_changes`, `422 invalid_applies_from`. | D2, D24, D31, D50, D51, D62, D70 |
| 2026-12-23 | p1 | `POST /auth/login`, `GET /me`, `POST /auth/password`, `POST /admin/users`, `POST /admin/users/{id}/reset-password`, every other signed-in route | Temporary passwords (see "Temporary passwords (D76)"): passwords the IT admin sets expire after 72 h unused (`401 temporary_password_expired`); while one is in force only `GET /me` (minimal), `POST /auth/password` and `POST /auth/logout` answer, everything else is `403 password_change_required` (now also `GET /me/summary` and `PATCH /me/preferences`); `me`/login add `password_temporary_until`; `POST /auth/password` adds `422 password_unchanged` and a throttle; reset-password accepts an optional `password` and both admin routes return `temporary_password_expires_at`; the user is emailed (no password). | D46, D76 |
| 2026-12-23 | p1 | `POST /auth/register`, `POST /auth/reset-password`, `POST /auth/password`, `POST /admin/users`, `POST /admin/users/{id}/reset-password`, `POST /auth/login`, `POST /admin/delegations` | Password rule is now 8 to 12 characters with at least one letter and one number (see "Password rule (D79)"; before: 8 to 72 bytes); limits are config `auth.password_min_length` / `auth.password_max_length`; the `422 validation_failed` message states the rule. Sign-in applies no rule (longer existing passwords keep working). Generated temporary passwords are 12 letters and digits without look-alike characters (no `Tmp-` prefix). Temporary passwords flagged before D76 (no expiry) now expire 72 h after the D77 migration runs. `POST /admin/delegations`: `422 requested_by_not_active` when the officer named in `requested_by` is not approved. | D77, D78, D79 |

## Phase 1: data model and permissions (2026-12-22)

Permission names changed (see `RBAC_MATRIX.md`): `users.update` and `users.reset_password` → `users.manage`; `departments.create` → `departments.manage`; `forms.design.any` → `forms.design` (`forms.design.own` removed); `reports.view.owned_forms` → `reports.view.seen_by`; `reports.reopen` removed. Role keys: `platform_owner` → `system_owner`, `conference_admin` → `it_admin`; new `church_treasurer`. Every route guard below uses the new names.

New error codes: `409 already_sent {sent_by, sent_at}`, `409 draft_conflict {paths:[{path, theirs, mine, by, at}]}`, `409 posting_warnings {warnings:[code]}`, `422 send_gate_closed {gate, opens_on?, missing?}`, `422 edit_window_closed`, `409 edit_request_pending`, `409 intervention_pending`.

### `GET /me` (changed)
`postings[]` keeps its old meaning and shape (current district postings: pastor or associate, plus `id` and `post_type`), so existing clients that read `postings[0].district` keep working. New `all_postings[]` lists every current posting: `{id, post_type: district|church|zone|unit, position, district?, zone?, church?, unit?: {id, key, name, kind}, starts_on, ends_on}` (unit postings replace department memberships; zone postings replace `zone_leaderships`, which stays as a mirror of zone postings for one release). Adds `recipient_forms[]` (form keys the caller receives).

### Submissions (changed)
- Payload adds: `subject: {type, district?, zone?, church?}`, `contributors[] {id, name}`, `first_sent {by, at} | null`, `sent {by, at} | null`, `edited {count, at, by} | null`, `edit_window_ends_at`, `sign_off {treasurer, pastor, finalised_at}` (each side `{by, at} | null`), `receipts[] {unit, source, at}`, `can {edit, request_edit, return, receive, waive, sign_off, review}`.
- Visibility: officers and officer assistants see every report; a departmental director sees a form's reports only when their unit is the form's owner, a recipient or a viewer (Seen by); section routing trims the sections they see. The IT admin and system owners see no report content (only `GET /admin/report-index` metadata and approved interventions). Per-member giving sections (`personal_data: "giving"`) are dropped for everyone outside D2 and every allowed read writes one `giving.view` audit entry.
- `POST /forms/{key}/periods/{period}/draft` accepts `church_id` for church-level forms (required when the caller may fill more than one church: `422 church_required`). A period whose governing form version has another cycle is refused (422) (D70).
- `PUT /submissions/{id}` accepts `resolved_paths[]` (paths the client re-sends after choosing in a conflict; they are written and reported in `draft.merged`). With `base_version`: paths another user changed after `base_version` are not written and come back as `409 draft_conflict`; the client re-sends the paths it wants to keep (with a newer `base_version`). Paths only one person changed merge silently. After a merge with another person's changes, or a resolved conflict, both people get `draft.merged` (`data.paths[] {path, by, at}`).
- `POST /submissions/{id}/submit`: row-locked; `409 already_sent` when it is already submitted; `422 send_gate_closed` when the reporting policy's send gate is closed (`gate` = `after_period_end` | `after_monthlies` | `after_period_end_and_monthlies`; `missing_monthly_reports` is still returned for the monthlies gate). Sets the edit window (`edit_window_ends_at = now + edit_window_hours`, snapshotted) on submit and resubmit.
- `POST /submissions/{id}/return {note}`: a recipient of the form (any recipient unit, D74), or for treasury forms the district's pastor/associate. Returns the whole report.
- `POST /submissions/{id}/received`: a recipient; records a `submission_receipts` row for the caller's unit (`source = manual`). The submission's own `received_at` is set when the owner unit (or the only recipient unit) receives it. A member of a recipient unit opening the report (`GET /submissions/{id}`) records an `auto` receipt for that unit (D75; config `cuc.auto_receipt_on_open`, env `CUC_AUTO_RECEIPT_ON_OPEN`, default true). Officers and viewers outside a recipient unit and interventions never trigger it.
- `POST /submissions/{id}/review {note}` (new): a recipient asks the filler to review; adds a revision `review` and notifies the filler; no status change.
- `POST /submissions/{id}/reopen`: **removed** (replaced by edit requests).
- `POST /submissions/{id}/edits {answers, changed_paths, note?, base_version?, acknowledged_warnings?}` (new): edit a submitted report inside the edit window or a live edit grant (`reports.edit_submitted` + fill rights). Re-evaluated like a submit; keeps status, lateness and receipt (D50); writes `submission_changes`, a revision `edit`, rewrites metrics, notifies recipients (`report_edited`). `422 edit_window_closed` otherwise.
- `GET /submissions/{id}/changes` (new): `{data: [{field_path, old_value, new_value, user {id, name}, reason, at}]}`; giving paths masked for viewers outside D2.
- `POST /submissions/{id}/edit-requests {reason}` (new): only after the window closed; one pending per report (`409 edit_request_pending`).
- `POST /submissions/{id}/sign-off` (new): pastor or associate of the subject's district confirms a treasury report (`forms.requires_sign_off`). `finalised_at` is set when the treasurer and pastor sides are both present.

### Waivers (changed)
`POST /waivers {form_id, period_id, subject_type: district|zone|church, subject_id, reason}` (old body `{district_id, form_id, period_id, reason}` still accepted): recipients of the form only. `DELETE /waivers/{id}`: same rule. Waived subjects are skipped by reminders, the overdue sweep and the send gate.

### Edit requests (`edit_requests.decide`, IT admin)
`GET /admin/edit-requests?status=` → `{data: [{id, status, form, period, subject, requester {id, name}, reason, requested_at, decided_at, grant_ends_at}]}` (no answers). `POST /admin/edit-requests/{id}/grant {hours 1–168}`, `POST /admin/edit-requests/{id}/refuse {note}`. All audited; recipients are told when a report is reopened.

### Interventions (D62, D69)
- `GET /admin/report-index?reference=&form=&period=&district=` (`interventions.request`): `{data: [{id, reference_no, form, period, subject, status}]}`, metadata only.
- `POST /interventions {submission_id, reason}` (`interventions.request`): one open request per report and requester (`409 intervention_pending`); notifies the form's recipients.
- `GET /interventions?pending=1`: the caller's own requests, or those awaiting the caller's decision.
- `POST /interventions/{id}/approve {hours 1–72, default 24}`, `POST /interventions/{id}/refuse {note}`, `POST /interventions/{id}/revoke`: a recipient of the form (`interventions.decide`).
- `GET /interventions/{id}/report`: the requester only, while approved and not expired; read-only `{submission}`; member names in giving sections replaced by `"•••"`. Every call audited `intervention.view`.
- `GET/PUT /admin/support-access`: **removed**.

### Postings (`postings.manage`, IT admin)
- `GET /admin/postings?user_id=&post_type=&current=1`.
- `POST /admin/postings {user_id, post_type, position, district_id?, church_id?, zone_id?, department_id?, starts_on?, ends_on?, acknowledge_warnings?}` → 201 `{posting, warnings}`; `409 posting_warnings` when the post breaks the usual pattern and `acknowledge_warnings` is not true.
- `POST /admin/postings/{id}/end {ends_on?, reason?}`.
- `POST /admin/postings/transfer {posting_id, ends_on, to_user_id, starts_on, position?, church_id?, acknowledge_warnings?}`: ends one posting, opens the new one with `handover_from_id`, moves the old holder's open edit requests.
- `GET /admin/postings/to-fix` → `{data: [{post_type, target {id, name}, position, holders, expected, code}]}`, codes `post_vacant`, `post_over_filled`, `associate_without_church`, `expired_but_active`.
- Warning codes: `post_vacant`, `post_over_filled`, `associate_without_church`, `station_director_has_district`, `zone_leader_without_pastorate`, `church_outside_district`.
- `/admin/zone-leaders*` and `/admin/departments/{id}/members*` stay, as wrappers over postings; assigning a zone leader no longer ends the current one (warning instead).

### Treasurer registrations (D37, `treasurers.approve`)
`GET /treasurer-registrations` (pending treasurer postings of the caller's district churches), `POST /treasurer-registrations/{user}/approve`, `POST /treasurer-registrations/{user}/reject {reason?}`. `POST /auth/register` accepts `position: church_treasurer|assistant_treasurer` with `church_id`.

### Staff list (`staff.view`)
`GET /staff?search=` → `{data: [{id, name, roles, postings, phone, email}]}`, read-only.

### Reporting policies (`reporting_policies.manage`)
`GET /admin/reporting-policies` → `{data: [{id, scope, cycle, form, key, value, effective_from}]}`; `PUT /admin/reporting-policies {scope, cycle?, form_key?, key, value, note?}` (effective from the first period of the cycle that starts after today; audited before/after); `POST /admin/reporting-policies/preview {same}` → `{effective_from, periods: [{id, label}], forms: [key], subjects}`. Keys: `send_gate`, `send_gate_monthly_forms`, `due_rule`, `reminders`, `edit_window_hours`.

### Form audiences (`form_audiences.manage`)
`GET /admin/forms/{key}/audiences` → `{owner, recipients: [...], viewers: [...]}`; `PUT /admin/forms/{key}/audiences {recipients: [{unit_key?, audience?, section_key?}], viewers: [...]}` (owner and recipients are always viewers; audited).

### Announcements (changed)
`POST /admin/announcements` takes `audience_kind: everyone|departmentals|pastors|officers` (the old `audience` JSON stays accepted as `legacy`). `GET /announcements` lists only announcements addressed to the caller and not hidden. New: `PUT /admin/announcements/{id} {title?, body?}`, `POST /admin/announcements/{id}/hide`, `POST /admin/announcements/{id}/unhide`, `DELETE /admin/announcements/{id}` (author, or the IT admin).

### Admin routes moved to the IT admin only
`/admin/users*`, `/registrations*`, `/admin/departments*`, `/admin/zone-leaders*`, `/admin/assistants*`, `/admin/delegations*` and `/design/*` require the IT admin permissions (`users.manage`, `users.approve`, `departments.manage`, `postings.manage`, `delegations.manage`, `forms.design`); officers get 403. `/admin/audit-logs` requires `audit.view` (no longer held by officers, N9).

### Wrappers and smaller changes
- `POST /registrations/{user}/approve`: a post that is already held no longer refuses (`district_pastor_taken`, `zone_leader_taken` are gone, D31); the approval goes through, the pending list keeps `conflict` / `zone_leadership_conflict` as warnings, and the audit entry records the warning codes. A zone-leadership claim opens a zone posting. `GET /registrations` lists pastor claims only (treasurer claims are in `/treasurer-registrations`).
- `POST /admin/zone-leaders {zone_id, user_id, starts_on?, district_id?, acknowledge_warnings?}`: opens a zone posting (and the district posting when `district_id` is given); no longer ends the current leader; `409 posting_warnings` until acknowledged; 201 adds `warnings`. `POST /admin/zone-leaders/{id}/end` takes a **posting** id (the `id` returned by `GET /admin/zone-leaders`, which now lists zone postings).
- `/admin/departments/{id}/members*`: members are the unit's current postings (`id` is the posting id; `role` = position `director|member|holder`); removing ends the posting (history kept). `GET /admin/departments` adds `kind` (`department|office`).
- `POST /admin/assistants` accepts `officer_user_id` (the officer the assistant works for; defaults to the caller when the caller is an officer).
- `POST /admin/users`: `role` may not be `it_admin` or `system_owner` (that is `it_admins.manage`); `church_treasurer` needs `church_id`; officer roles get a posting in their office; every posting is opened through the postings rules (overlaps are acknowledged automatically and show on the to-fix list). `POST /admin/users/{id}/posting` ends only the current district pastorate.
- Churches: pastors create and edit their own district's churches (`structure.rename`); officers rename or retype any church (`structure.rename`, name and type only); moving a church to another district or editing other fields elsewhere needs `structure.manage` (IT admin).
- `GET /forms/{key}` returns the version that governs today (a newly published version may apply only from a later period, D70). The form's listing `name` and `display_name` follow that version too (church_monthly stays "Monthly ..." until 2027).
- `report_submitted` goes to the members of the form's recipient units only (D64); officers and viewers outside a recipient unit are no longer notified (they still see the report in their lists).
- `GET /admin/overview` and `GET /me/summary`: report-status figures (`attention.returned_open`, the `reports_received` tile) need `reports.view.all`, so the IT admin no longer gets them (D62).

### Phase 1 review fixes (2026-12-23)
- `POST /admin/delegations {user_id, requested_by, form_key?, scope_type: district, scope_id, expires_on}`: `requested_by` (required) is the officer of the caller's conference who asked for the delegation (DESIGN 1.3); `scope_type` is `district` only and `scope_id` must be a district of the conference (`422 district_required`); `expires_on` is required and after today; `form_key`, when given, must be a form of the conference (`422 unknown_form`). Refused: delegating to oneself (`422 delegation_to_self`), a user who is not approved (`422 user_not_approved`), a `requested_by` who is not an officer (`422 requested_by_not_officer`) or whose account is not approved (pending, rejected or deactivated: `422 requested_by_not_active`), and a user who holds `it_admin` or `system_owner` in any conference (`422 it_admin_role_conflict`). 201 `{delegation: {id, user_id, requested_by, scope_type, scope_id, expires_on}}`; the audit entry records `requested_by`. `GET /admin/delegations` rows add `requested_by {id, name} | null` (null for delegations made before this change). Delegations held by a user who also holds an admin role give no fill or view rights (D62). Existing zone and conference delegations keep working.
- `POST /admin/assistants`: `422 assistant_self` when the assistant is the caller or the officer; `422 it_admin_role_conflict` when the assistant holds an admin role.
- `POST /admin/postings`, `/admin/postings/transfer`, `/admin/zone-leaders`, `/admin/departments/{id}/members`, `POST /admin/users*`: `422 posting_self` when the IT admin posts themselves; `422 it_admin_role_conflict` when the target holds an admin role and the posting would give a role that may not sit with it (officers, departmental, officer assistant, delegated user, pastor, treasurer). Unit postings check the position against the unit kind: an office takes `holder`, a department `director` or `member` (422 `invalid_position`). Overlap warnings now count only postings whose dates overlap the new one.
- `POST /admin/postings/{id}/end` → `{posting, warnings}`; `warnings` is `["post_vacant"]` when ending leaves the post empty (information only, never a 409); `POST /admin/zone-leaders/{id}/end` → `{ok, warnings}` the same way.
- `POST /admin/users` adds `warnings: [code]` (the warnings acknowledged automatically). `POST /admin/users/{id}/posting` → `{user, warnings}`; it ends the current pastorate and opens the new one through the postings rules.
- `GET /staff`: the caller's conference only; `%` and `_` in `search` are literal.
- `GET /submissions/{id}/changes`: rows for sections the caller does not see are left out (not masked); giving rows shown to a D2 viewer write one `giving.view` audit entry (`context: history`).
- `POST /submissions/{id}/edits`: `422 no_changes` when no named path changes value (numbers compared by value).
- Attachments: `GET /submissions/{id}` lists only attachments of sections the caller sees (a report-level attachment needs full view); `GET /attachments/{id}` answers 403 otherwise and audits `giving.view` (`context: attachment`) for a giving section's file. `POST /submissions/{id}/preview` audits `giving.view` (`context: preview`) when giving is shown.
- `GET/PUT /admin/settings` and `GET /my/forms` `meta`: `due_offset_days`, `reminder_days_before`, `reminder_days_after` are now a shortcut over the monthly cycle's `due_rule` and `reminders` policies. `PUT` writes those policies for every cycle (effective from each cycle's next period, audited `reporting_policy.update`); no `settings` row is written. Reminder lists hold at most one value each (the window ends); an empty list means none on that side; both empty switch reminders off.
- `reminders` policy value accepts optional `enabled: bool` (default true); `start_days_before` and `continue_days_after` must be ≥ 0.
- Forms' due date comes only from the reporting policies (form scope, else cycle); the old `forms.due_rule` column is no longer read. `POST /design/forms {due_offset_days?}` writes a form-scope `due_rule` policy.
- `POST /design/forms/{key}/publish {applies_from?}`: `applies_from` must be `Y-m-d` and not earlier than the start of the current period of the form's cycle (`422 invalid_applies_from`). `requires_sign_off` and `filler` are taken from the published definition.
- `POST /registrations/{user}/reject`: 404 when the user has a pending church (treasurer) claim; those are rejected in `/treasurer-registrations`.
- `POST /announcements/{id}/read` and `GET /announcements/{id}/attachment`: 404 unless the announcement is addressed to the caller, not hidden, and published (or the caller's own draft). Legacy role audiences written with the old role keys (`conference_admin`, `platform_owner`) are matched to the new keys.
- `GET /forms/womens_ministries_q/periods/{period}/assembled.(pdf|xlsx)`: needs `reports.view.all`, or `reports.view.seen_by` with the caller's unit among the form's viewers. Label tokens (`{qs}`, `{qe}`, `{m}`, `{y}`, `{nq}` ...) are filled in single-report and assembled exports as on screen.
- Periods: weekly periods are generated one per Sabbath (`starts_on` = Sunday, `ends_on` = Sabbath, label `Sabbath 7 Mar 2026`), annual periods one per year (`Year 2026`). Every period's `due_on` follows the cycle's `due_rule` policy in force at its start; changing a cycle `due_rule` recomputes `due_on` for the periods it governs.
- `church_monthly` formula counts for a quarterly version count the quarter's monthly reports (the annual window stays for the v1 2026 version).

### Phase 1 Lead follow-ups (2026-12-23)
- `POST /admin/users`: `role` may not be `officer_assistant` or `delegated_user` either (422 validation error on `role`); assistant seats are given only through `POST /admin/assistants` and delegations only through `POST /admin/delegations`. `PUT /admin/users/{id}` and `POST /admin/users/{id}/posting` take no role.
- Officer assistants fail closed: the `officer_assistant` role grants nothing without a live `officer_assistants` row (never seated, or revoked); permissions from the user's other roles are unaffected. `GET /me` `permissions` follows.
- `GET /admin/users?search=` and `GET /staff?search=`: `%`, `_` and `\` in `search` are literal (escaped, not stripped).
- `POST /submissions/{id}/edits`: besides the named paths, one `submission_changes` row is written for every other path whose stored value changed (recalculated totals, defaults, derived rows), in the same revision and with the same `reason`; the audit `paths` lists them all. `GET /submissions/{id}/changes` applies the section and giving rules to those rows as to named ones.
- `GET /submissions/{id}`: when the report is returned or reopened between the open and the receipt lock, the automatic receipt is skipped quietly and the report is shown (no 422). `POST /submissions/{id}/received` still answers `422 not_submitted`.
- `POST /admin/delegations`: the officer named in `requested_by` gets an in-app `delegation_granted` notification `{delegation_id}`; the `delegation.create` audit entry adds `notified: [officer id]`.
- Form definitions and `POST /design/forms`: `cycle` is `weekly|monthly|quarterly|biannual|annual` (D59, D32/D39); the builder's validation issues list accepts the same. `GET /forms?grouped=1` always returns the monthly, quarterly and biannual groups, and a weekly or annual group only when a form uses that cycle.
- `GET /admin/overview` (`attention.pending_approvals`, `users.active`, `users.pending`) and `GET /me/summary` (`pending_approvals`) count users of the caller's conference only.
- Confirmed by the Lead: `church_monthly` formula counts use the quarter for the quarterly version and the calendar year for the v1 2026 version; D31 warnings on `POST /admin/users` and `POST /admin/users/{id}/posting` stay in the response for information (no 409).

### Temporary passwords (D76)
A password set by the IT admin (`POST /admin/users`, `POST /admin/users/{id}/reset-password`) is **temporary**: the account gets `must_change_password = true` and `password_temporary_until = now + 72 h` (config `auth.temporary_password_hours`, env `AUTH_TEMPORARY_PASSWORD_HOURS`). Passwords people choose themselves (registration, `POST /auth/password`, `POST /auth/reset-password`) are never temporary.

- **Setting it.** `POST /admin/users {…, password?}` and `POST /admin/users/{id}/reset-password {password?}`: `password` is optional (the same rule as registration, `PasswordRule`); when it is left out the API generates one. Both answer with `temporary_password` (shown once; the IT admin tells the user) and `temporary_password_expires_at` (ISO 8601). Reset also revokes every token of the account and clears its sign-in lockout. An `auth.temporary_password_set` audit entry is written (`user_id` = the IT admin, subject = the account, `meta {reason: create|reset, expires_at, emailed}`; never the password), next to the existing `user.create` / `user.reset_password`. When the account has an email, a queued email tells the user that the IT admin set a temporary password, that they must choose their own at the first sign-in, and when it expires. The email never contains the password.
- **Signing in.** `POST /auth/login` with a temporary password that has not expired: `200 {token, user}` as usual, with the minimal `user` below; the `auth.login` audit entry has `meta {temporary_password: true}`. After `password_temporary_until`: `401 temporary_password_expired` (only when the password itself is right, so it reveals nothing a wrong password would not; a wrong password is still `401 invalid_credentials`), no token, an `auth.temporary_password_expired` audit entry. The user asks the IT admin for a new one or uses "Forgot password". The 72 hours run from when the IT admin set the password, not from the first sign-in (D78). Accounts flagged before D76 got `password_temporary_until = migration time + 72 h` from the D77 migration; a row with a null expiry and the flag set (none are written by the API) does not expire.
- **While it is in force** only these routes answer: `GET /me`, `POST /auth/password`, `POST /auth/logout`. Every other signed-in route (including `GET /me/summary`, `PATCH /me/preferences` and every route that also needs a permission) is `403 password_change_required`. `GET /me` and the login `user` are minimal: `{id, name, email, phone, status, language, theme, lite_look, must_change_password: true, password_temporary_until, conference, roles: [], permissions: [], postings: [], all_postings: [], zone_leaderships: [], recipient_forms: []}`.
- **Changing it.** `POST /auth/password {current_password, password, password_confirmation}` (the temporary password is the current one). Same password rule as reset (`PasswordRule`, confirmed). `200 {ok: true}`; clears `must_change_password` and `password_temporary_until`, revokes every other token of the account (this one stays signed in), clears the sign-in lockout, and writes `auth.password_changed` with `meta {was_temporary, tokens_revoked}` (never the password). Errors: `422 validation_failed`, `422 current_password_wrong` (field `current_password`), `422 password_unchanged` (field `password`: the new password equals the current one), `429 too_many_requests` after 6 attempts a minute per account. The endpoint is the same for a voluntary change from the profile screen.
- `GET /admin/users/{id}` adds `password_temporary_until`.

### Password rule (D79)
Every password that is **set** (`POST /auth/register`, `POST /auth/reset-password`, `POST /auth/password` field `password`, `POST /admin/users` and `POST /admin/users/{id}/reset-password` field `password` when given) must be **8 to 12 characters** (counted as characters, not bytes) with **at least one letter (A–Z or a–z) and one number (0–9)**. The limits are config `auth.password_min_length` (env `AUTH_PASSWORD_MIN_LENGTH`, default 8) and `auth.password_max_length` (env `AUTH_PASSWORD_MAX_LENGTH`, default 12); the messages below follow them. A breach answers `422 validation_failed` with `details: [{field: "password", message}]` and the same `message` at the top level, one of:
- too short: "The password is too short. Use 8 to 12 characters, with at least one letter and one number."
- too long: "The password is too long. Use 8 to 12 characters, with at least one letter and one number."
- no letter or no number: "The password needs at least one letter and one number. Use 8 to 12 characters."

Signing in (`POST /auth/login`, and `current_password` on `POST /auth/password`) applies no rule beyond `max:200`: passwords set before D79, longer than 12 characters, keep working until changed. A password the API generates for the IT admin is 12 characters from `ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz23456789` (no `0 O o 1 l I`), with at least one letter and one number, drawn with a cryptographically secure generator.

### Notifications (new types)
`draft.merged`, `report_edited`, `report_reopened`, `report_review_requested`, `edit_request_decided`, `intervention_requested`, `intervention_decided`, `delegation_granted`.

## Baseline (phase 0)

Base URL `/api/v1`. Auth: Sanctum bearer token. Errors: `{ "error": { "code", "message", "details" } }`.
Submission `status` is `draft` | `submitted` | `returned`. `display_status` is the viewer-facing state:
`returned` | `submitted` | `late` (submitted after the due date) | `overdue` (not submitted, past due) |
`due_soon` (not submitted, due within 3 days) | `draft` | `not_started` (no row exists).

## Authentication (public, no token)

### `POST /auth/forgot-password` — `{email}`
Always `200 {"message": "If an account with that email exists, a link to reset the password has been sent."}`
for any well-formed email, whether or not an account exists (no account enumeration). An email is sent only when
exactly one approved (not pending, rejected or deactivated) account has that email. The email links to
`{FRONTEND_URL}/reset-password?token=<token>&email=<email>` (config `app.frontend_url`, env `FRONTEND_URL`, default
`APP_URL`); the link expires after 60 minutes and a new one can be requested once a minute per account (Laravel's
password broker). Mail is queued (drained by the scheduler each minute). Errors: `422 validation_failed` when `email`
is missing or not an email; `429 too_many_requests` after 5 requests a minute from one IP (shared with reset-password).
Every answer past validation takes at least 1 s, account or not (timing does not enumerate accounts).

### `POST /auth/reset-password` — `{email, token, password, password_confirmation}`
`200 {"message": "Your password has been reset. Please sign in with the new password."}` on success. The password
follows the same rule as registration (`PasswordRule`). On success every Sanctum token of the account is revoked
(all devices signed out; the user signs in again), `must_change_password` is cleared, the sign-in lockout for that
email is cleared, the token is consumed, and an `auth.password_reset` audit entry is written (never the password or
token). Errors, in the standard envelope: `422 validation_failed` (missing fields, password rule, confirmation
mismatch; `details` lists the fields); `422 invalid_reset_token` when the token is wrong, expired or used, or the
account is no longer approved; `429 too_many_requests` (5 a minute per IP, shared with forgot-password). Every answer
past validation except a completed reset takes at least 1 s, whether or not the email or token is real.

## Submissions

### `GET /submissions`
Scoped list (data scope per role, build prompt 11.2). Query filters: `form` (key), `period` (id),
`year`, `zone` (id), `district` (id), `status`, `late` (bool). Paginated 25.

```json
{ "data": [{ "id": 12, "reference_no": "CUC-2026-Q1-DISTRICT-0001",
  "form": {"key": "sabbath_school_q", "title": "Sabbath School Quarterly Report"},
  "period": {"id": 5, "label": "Q1 2026", "due_on": "2026-04-15"},
  "district": "Makerere", "zone": "Central Kampala Zone", "status": "submitted",
  "display_status": "late", "is_late": true, "completeness_pct": 100,
  "submitted_at": "2026-04-20T09:00:00+00:00", "received_at": null,
  "pastors": [{"name": "J. Pastor", "phone": "+2567…", "email": "p@cuc.org"}] }],
  "meta": {"current_page": 1, "last_page": 1, "per_page": 25, "total": 1} }
```
`pastors` appears only for viewers with `reports.view.all` or `reports.view.owned_forms`.

### `GET /submissions/{id}` · `PUT /submissions/{id}` · `POST /submissions/{id}/submit`
Show (with `answers` + `definition`), autosave draft, submit
`{acknowledged_warnings?, warning_notes?}`. Save/submit require fill rights on the subject
(own district posting or live delegation), not just view.

Save body: `{answers, na_flags?, changed_paths?, base_version?}`.
- Without `changed_paths`: full-replace (the payload is the whole answers document).
- With `changed_paths` (dot paths like `a.a1`, `stats.church_12.4a`, `media.0.organisation`):
  only those paths are taken from `answers` and written onto the stored answers — the basis
  of the shared district draft (two authors editing different fields don't clobber each
  other) and of R4 offline sync. One `draft_field_edits` row is recorded per path.
  A listed path **absent** from `answers` removes that node — that is how a repeating_table
  row is deleted (paths address the stored positional row index, `media.0` = first row).
- `base_version`: the `answers_version` the editor started from (echoed back; reserved for
  the R4 conflict UI — the server does not reject on mismatch, last write wins per path).
Response: `{submission}` with full `answers` and `answers_version` — the server's
recalculated values are authoritative.

Show also returns `last_edit {user_name, at} | null` (latest `draft_field_edits` row) and
sets an `ETag` keyed on `answers_version` + last edit + status. Send `If-None-Match` with
the returned ETag to get `304` when nothing changed — this is the 15s shared-draft poll.

### `POST /submissions/{id}/preview`
No state change. Returns what submit checks:
```json
{ "answers": {…}, "completeness": {"pct": 96.5, "missing": ["a.a4"]},
  "violations": [{"id": "ss-j4", "severity": "error", "message": "…", "row": null}] }
```

### `POST /submissions/{id}/return` — `{note}` (required)
Permission `reports.return`; departmental directors only for forms their department owns.
submitted → returned, opens a `corrections` row, lifts carry-forward locks, notifies the
submitter and the subject's reporters.

### `POST /submissions/{id}/received`
Permission `reports.mark_received`. Only when submitted; sets `received_at`/`received_by`.

### `POST /submissions/{id}/reopen` — `{note?}`
Permission `reports.reopen` (admin). submitted → draft, clears `received_*`, audit-logged.

### `GET /submissions/{id}/revisions`
```json
{ "data": [{"version": 2, "action": "return", "actor": {"id": 4, "name": "E. Secretary"},
  "note": "Fix section b.", "created_at": "…"}] }
```
Actions: `submit`, `resubmit`, `return`, `received`, `reopen`.

### `GET /submissions/mine`
The caller's own submissions (legacy list for the My Data screen), newest first.

## Exports

All export endpoints require permission `reports.export` plus `ReportScope::canView` (or `view.all`) on the subject.

### `GET /submissions/{id}/pdf`
A4 (orientation from the form definition's `print` key), paper-identical layout rendered from the definition — logo, reference number, submitted by/at, received date, acknowledged warnings with notes. `Content-Type: application/pdf`. `church_table` forms render landscape at small font.

### `GET /submissions/{id}/xlsx`
Same structure as an `.xlsx` workbook (one sheet per section; `_totals` rows appended where the definition calculates them).

### `GET /submissions/export.xlsx?<same filters as GET /submissions>`
Filtered list export (rows: reference, form, period, district, zone, status, completeness, submitted/received dates). Chunked query. `status` is `draft` | `submitted` | `returned` | `received`; never late or on time (D53), though the `late` filter still selects rows.

### `GET /forms/womens_ministries_q/periods/{period}/assembled.(pdf|xlsx)`
Department print/export assembling the five zone rows (zone sort order: KMZ, CKZ, SKZ, EKZ, SBS) plus a totals row; missing zones appear as "(not submitted)". Requires `view.all` or `view.owned_forms` scope over the form.

## Attachments

`POST /submissions/{id}/attachments` — multipart `{file, field_key}`; jpeg/png/pdf, ≤5MB;
sha256 checksum recorded; stored under `storage/app/private/attachments/` (not public).
Fill rights + draft/returned status required. `GET /attachments/{id}` streams the file to
anyone who can view the submission. `DELETE /attachments/{id}` while draft/returned.
The submission show payload lists `attachments: [{id, field_key, mime, size}]`.

## Backups (perm `backups.manage`)

`GET /backups` (paginated), `POST /backups` (runs synchronously, returns the row),
`GET /backups/{id}/download` (streams `.sql.gz`, sets `downloaded_at`, audit-logged).
Restore is manual — `docs/backup-restore.md`. Retention keeps the last 10.

## `GET /my/forms`
Everything the caller can fill now: per fillable form the started periods (newest first, max 4),
sorted returned → overdue → due_soon → draft → not_started → submitted.
```json
{ "data": [{"form": {"key": "sabbath_school_q", "title": "…"},
  "period": {"id": 5, "label": "Q1 2026", "due_on": "2026-04-15"},
  "submission_id": 12, "display_status": "returned", "completeness_pct": 61.5}] }
```

## `GET /dashboard`
```json
{ "role_view": "district|zone|conference|department|delegated",
  "period_summaries": [{"form_key", "form_title", "period_label", "due_on",
    "expected", "submitted", "late", "overdue"}],
  "kpis": [{"key": "membership|baptisms_ytd|tithe_received_quarter",
    "label": "…", "value": 170, "previous": 150, "unit": "UGX|null"}],
  "districts": [{"id", "name", "submitted", "expected", "overdue"}],
  "peers": [{"district": "Wakiso", "membership": 210}] }
```
`districts` on zone/conference views; `peers` on the district view. KPI sources (metrics table
`_totals` rows): membership `stats.6`, baptisms `stats.4a` (calendar year), tithe
`tithe.total_received` on church_tithe_q's current quarter. `previous` is the previous period
of the same cadence.

## Notifications (own inbox only)
- `GET /notifications?unread_only=1` — paginated, newest first.
- `GET /notifications/unread-count` → `{"unread": 3}`
- `POST /notifications/{id}/read`, `POST /notifications/read-all`

Types: `registration_pending`, `posting_conflict`, `account_approved`, `account_rejected`,
`report_submitted`, `report_returned`, `report_resubmitted`, `report_overdue`.
`data` carries `submission_id` and, for `report_overdue`, a dedupe `key` plus `pastors`
contacts on officer/department copies.

## Churches
- `GET /churches?district=&active=` — pastors see their district by default;
  `users.update`/`reports.view.all` may filter by district.
- `POST /churches` `{district_id, name, type: organised|company|branch, active?, sort?}` → 201.
- `PUT /churches/{id}` `{name?, type?, active?, sort?}`.

Writers: pastors only for their posted district; `users.update` for any district (register
correction). `church_name_taken` (422) when the name repeats in one district.

## Push devices

### `POST /devices`
Register a push token. Body `{token, platform: ios|android|web, endpoint?, keys?}`.
For `platform: web` the subscription `endpoint` is the unique token and `keys` is
`{p256dh, auth}` from `PushSubscription.toJSON()`. Response 201 `{device:{id,platform}}`.

### `DELETE /devices/{id}`
Removes the device (own devices only; others → 404).

### `GET /push/config`
`{web_push: {enabled, vapid_public_key}}`. `enabled` is false when the gmp
extension or the VAPID keys are missing — the client then skips Web Push
registration and relies on the in-app inbox.

## Directory

### `GET /directory/org`
Signed-in conference structure for pickers: `{ "zones": [{ "id", "code", "name", "type", "districts": [{ "id", "name", "status" }] }] }`.

## Announcements (every user)

`GET /announcements` (paginated, `{id,title,body,author,published_at,read,has_attachment}`) ·
`POST /announcements/{id}/read` · `GET /announcements/{id}/attachment`.

## Admin (all writes audited)

| Endpoint | Permission |
|---|---|
| `GET/POST /admin/users`, `GET/PUT /admin/users/{id}`, `POST /admin/users/{id}/posting`, `…/deactivate`, `…/reactivate` | `users.update` |
| `POST /admin/users/{id}/reset-password` `{password?}` → `{temporary_password, temporary_password_expires_at}` (shown once; temporary, D76) | `users.reset_password` |
| `GET/POST/PUT /admin/departments`, `GET/POST/DELETE /admin/departments/{id}/members` | `departments.create` |
| `GET/POST /admin/zone-leaders`, `POST /admin/zone-leaders/{id}/end` | `users.update` |
| `GET/POST/DELETE /admin/assistants` — `{user_id, permissions[]}` narrowed to the `officer_assistant` role ceiling | `users.update` |
| `GET/POST /admin/delegations`, `POST /admin/delegations/{id}/revoke` — `{user_id, requested_by, form_key?, scope_type: district, scope_id, expires_on}` (`requested_by`, `scope_id` and `expires_on` required; see "Phase 1 review fixes") | `delegations.manage` |
| `GET/POST/PUT /admin/currencies` — one default; `active:false` instead of delete | `currencies.manage` |
| `GET/PUT /admin/settings` (`name, default_language, default_currency, due_offset_days`), `POST /admin/settings/logo` (png/svg ≤1MB) | `settings.manage` |
| `GET/PUT /admin/support-access` — `{until}` platform-owner support window | `settings.manage` |
| `GET/POST/PUT/DELETE /admin/targets` — `{form_key, field_key, scope_type, scope_id?, year, quarter?, value}` | `targets.manage` |
| `GET/POST /admin/announcements`, `POST /admin/announcements/{id}/publish` — `{title, body, audience: {roles?|zone_ids?|district_ids?|{}=all}, publish?}` | `announcements.send` |
| `POST /admin/reminders` `{form_key, period_id}` → notifies unsubmitted subjects, deduped per day | `reminders.send` |
| `GET /admin/audit-logs?user_id&action&from&to` | `audit.view` |
| `POST /admin/purge` `{type: users|submissions|churches, id, confirm:"PERMANENTLY DELETE"}` — soft-deleted rows only | `data.purge` |
| `GET /admin/churches/import/template`, `POST /admin/churches/import` (multipart `file`, `dry_run` 0/1; CSV `zone_code,district,church_name,type[,active]`; dry-run returns per-row `{line,ok,errors,action}`, commit upserts by district+name) | `settings.manage` |

## Form builder (`forms.design.any` for all forms, `forms.design.own` for department-owned forms only)

| Endpoint | Purpose |
|---|---|
| `GET /design/forms` | Forms the caller may design: `{key,name,cycle,subject_level,department,status,published_version,draft_version,can_publish}` |
| `POST /design/forms` `{key,title,title_lg?,cycle,subject_level,owner_department?,due_offset_days?,template?}` | Creates form (status `draft`) + draft version 1 from `GET /design/templates` or a blank shell |
| `GET /design/forms/{key}` | `{published:{version,published_at,definition}, draft:{version,definition,updated_at}, applies_to:{id,label,starts_on}}` |
| `PUT /design/forms/{key}/draft` `{definition}` | Validates and upserts the single draft version; 422 `{error.details:[{path,message}]}` with JSON paths like `sections[2].rows[4].calc` |
| `POST /design/forms/{key}/publish` | Draft → published; applies to periods whose `starts_on` is after today (drafts in open periods keep the version current when the period opened) |
| `DELETE /design/forms/{key}/draft` | Discard the unpublished draft |
| `GET /design/templates` | Starter templates (`database/forms/templates/*.json`) |
| `POST /design/formula/test` `{expr,answers?,prev?,church_counts?}` | `{value}` or `{error}` via the PHP evaluator |

Section visibility: `GET /submissions/{id}` (definition + answers), `POST …/preview` and the
PDF/XLSX exports drop sections whose `visible_to` doesn't match the viewer (fillers and
`reports.view.all` see all).
