# Phase 1 design: data model and permissions

Proposal by the backend engineer for the Lead and the owner to approve **before** any migration or code is written.
Read at `a5898b8` on `p1/data-model`. Every change below is additive (new migrations only; no edit of a migration that has run).
Marks: Q40 answered (D66), Q42 answered (D67), N1 answered (D68, details N1a–N1c open), N6 answered (D69), President's report now quarterly (D70). **N2–N5, N7–N17** await the owner (section 11).

---

## 1. Roles and permissions

### 1.1 Role list

| New role key | Today | Holder comes from | Notes |
|---|---|---|---|
| `system_owner` | `platform_owner` (global, no conference) | Created by another system owner | Above the IT admin (D20, D37, D48). Own portal in p10. |
| `it_admin` | `conference_admin` | Created and approved by a system owner (D37) | No report content, no giving (D2, D62). Cannot also hold an officer, director or pastor role (D19). |
| `president`, `executive_secretary`, `executive_treasurer` | same | An active **office posting** (2.1) | Officers. Lose every user-management and admin right (D19). |
| `officer_assistant` | same | IT admin, narrowed per officer | Kept as today, read + export ceiling (N10). |
| `departmental_director` | same | An active **department posting** (D40) | Acts only on reports sent to the department (D64). |
| `zone_leader` | same | A `zone` posting | **Station director** = `zone_leader` posted to a zone with `type = station` (D38). Label from `zones.type`, not a separate role. |
| `district_pastor`, `associate_pastor` | same | A `district` posting; associate also has `church_id` (D24) | |
| `church_treasurer` | new | A `church` posting, position `church_treasurer` or `assistant_treasurer` (D63) | Same rights for both positions; approved by the district's pastor or associate (D37). |
| `delegated_user` | same | `delegations` rows | Kept (D67); the IT admin grants on an officer's request. |
| `auditor` | none | p11 | Deferred (D51). `ChurchPolicy::viewGiving` has a stub branch returning false. |

Roles follow postings: opening a posting assigns its role, ending the last posting of that kind removes it (in `PostingService`, audited). Code keeps checking permissions, never role names, except for data scope.

### 1.2 Grant table (replaces `Access::grants()`)

Columns: SO system owner · IT it admin · Off officers (all three identical unless noted) · OA officer assistant · DD departmental director · ZL zone leader / station director · Pa district pastor and associate · Tr church treasurer and assistant.
"Rec" = the action is granted by permission but the policy also requires the user to be a **recipient** of that form (section 2).
Last column: who holds it **today**; struck holders are the removals.

| Permission | SO | IT | Off | OA | DD | ZL | Pa | Tr | Today (removed in ~~strike~~) |
|---|---|---|---|---|---|---|---|---|---|
| `reports.fill.district` | | | | | | | ✓ | | Pa, ~~ZL role~~, ~~admin~~ (a ZL fills only through his own pastor posting) |
| `reports.fill.zone` | | | | | | ✓ | | | ZL, ~~admin~~. Only legacy zone-level versions (D65) |
| `reports.fill.church` | | | | | | | ✓ (N13) | ✓ | new |
| `reports.view.district` | | | | | | | ✓ | | Pa, ~~ZL~~, ~~admin~~ |
| `reports.view.zone` | | | | | | ✓ | | | ZL, ~~admin~~ |
| `reports.view.church` | | | | | | | | ✓ | new |
| `reports.view.seen_by` (replaces `view.owned_forms`) | | | | | ✓ | | | | DD, ~~admin~~ |
| `reports.view.all` | | | ✓ | ✓ | | | | | Off, OA, ~~admin~~ |
| `reports.export` | | | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | all viewers, ~~admin~~ |
| `reports.edit_submitted` (window or grant) | | | | | | | ✓ | ✓ | new (D26, D35, D63) |
| `reports.request_edit` | | | | | | | ✓ | ✓ | new (D35) |
| `reports.return` | | | Rec | | Rec | | treasury forms of own district (D3) | | Off (any report), DD (owned), ~~admin~~ |
| `reports.mark_received` | | | Rec | | Rec | | | | ES (any), ~~admin~~ |
| `reports.waive` | | | Rec | | Rec | | | | implicit `view.all`+`return` (officers, ~~admin~~) |
| `reports.sign_off` | | | | | | | ✓ | ✓ | new (D3) |
| `reports.reopen` | | | | | | | | | ~~admin~~: removed, replaced by edit requests (D35) |
| `giving.view` | | | ✓ | | | | ✓ | ✓ | new (D2); scope in `ChurchPolicy::viewGiving` |
| `treasurers.approve` | | | | | | | ✓ | | new (D37) |
| `staff.view` (read-only list) | | ✓ | ✓ | | | | | | new (D19) |
| `structure.rename` (church/district name and type) | | ✓ | ✓ | | | | own district churches (today's rule) | | today via `users.update` (D29) |
| `structure.manage` (add, move, retire zones, districts, churches, types) | | ✓ | | | | | | | `settings.manage` (import), ~~officers via users.update~~ |
| `users.manage` (create, edit, suspend, reset; replaces `users.update`, `users.reset_password`) | | ✓ | | | | | | | ~~Off~~, ~~ES~~, admin |
| `users.approve` (all except treasurers) | | ✓ | | | | | | | ~~Off~~, admin |
| `postings.manage` (incl. transfer tool) | | ✓ | | | | | | | `users.update`: ~~Off~~, admin |
| `departments.manage` (was `departments.create`) | | ✓ | | | | | | | ~~Off~~, admin |
| `it_admins.manage` | ✓ | | | | | | | | new (D37) |
| `forms.design` (was `forms.design.any`) | | ✓ | | | | | | | ~~Off~~, admin |
| `forms.design.own` | | | | | | | | | ~~DD~~, ~~admin~~: removed (D4, N12) |
| `forms.request` (p5 flow) | | | ✓ | | ✓ | | | | new (D4, D27) |
| `form_audiences.manage` (Sent to / Seen by, on owner request) | | ✓ | | | | | | | new (D27) |
| `announcements.send` | | ✓ | ✓ | | ✓ | | | | unchanged |
| `reminders.send` | | ✓ | ✓ | | | | | | unchanged |
| `delegations.manage` | | ✓ | | | | | | | admin, on an officer's request (D67) |
| `targets.manage` | | | ✓ | | | | | | Off, ~~admin~~ (targets are policy; Q43 open) |
| `audit.view` | ✓ | ✓ | | | | | | | ~~Off~~ (N9), admin |
| `edit_requests.decide` | | ✓ | | | | | | | new (D35) |
| `interventions.request` | ✓ | ✓ | | | | | | | new (D62) |
| `interventions.decide` | | | Rec | | Rec | | | | new (D62) |
| `settings.manage`, `reporting_policies.manage`, `currencies.manage`, `backups.manage` | | ✓ | | | | | | | admin (`reporting_policies` new, D33–D35) |
| `data.purge` | | ✓ | | | | | | | admin (N14: hard delete vs D45) |
| `conferences.manage`, `demo.manage`, `system.portal` | ✓ | | | | | | | | platform owner (`system.portal` new, p10) |

`Access::APPROVERS` becomes `[IT_ADMIN]`; treasurer registrations go to `treasurers.approve` holders of the church's district.

### 1.3 Migrating roles and users
- `roles.name` renamed in place (per conference, and the global row): `platform_owner` → `system_owner`, `conference_admin` → `it_admin`. User ↔ role rows are untouched, so every user keeps their role.
- Permissions: new names created; renamed ones (`users.update` → `users.manage`, …) renamed in `permissions.name` so direct grants survive; then **`syncPermissions`** per role to the table above. Today `DatabaseSeeder::seedRoles` uses `givePermissionTo` (additive), so removals never reached production; the seeder switches to `syncPermissions` too.
- Officer assistants' `officer_assistants.permissions` JSON is filtered to the new ceiling (renamed keys mapped, dropped keys removed).
- Users holding `it_admin` together with an officer, director or pastor role are **listed, not changed** (an artisan report command); the owner decides who keeps which account (D19).
- Officers who are officers only through the role get an office posting (2.1) dated from their `decided_at` (or `created_at`).

---

## 2. Recipient model (D27, D64)

### 2.1 Units: departments and officer offices
- `departments.kind` varchar(16) `department` | `office`, default `department`. Three `office` rows per conference: keys `president`, `executive_secretary`, `executive_treasurer` (names editable, rule 10). One FK then covers "a department or an officer's office" everywhere.
- Department lists, dashboards and counts filter `kind = department`.
- `forms.department_id` keeps meaning **owner unit** (exactly one; may now be an office).

### 2.2 `form_audiences` (new, tenant)
`id, conference_id, form_id FK, department_id FK null (unit), audience varchar(16) unit|zone_leaders, relation varchar(16) recipient|viewer, section_key varchar(64) null, created_by FK users, timestamps, deleted_at, alive_key`; unique `(form_id, relation, audience, department_id, section_key, alive_key)`.
- **Sent to** = rows `relation = recipient, section_key null`. **Seen by** = `relation = viewer, section_key null`. **Section ticks** = `viewer` rows with `section_key`; a section with no own rows inherits the form's Seen by.
- Owner and recipients are always viewers (enforced in `FormAudienceService`; cannot be unticked). Officers see everything (D27) regardless of rows. `audience = zone_leaders` is the one non-unit tick, needed to keep today's `monthly_financial` rule for zone leaders viewing their zone.
- Not stored in the definition JSON: D27 says a tick change applies to past reports, so it must not be version-pinned. `visible_to` stays in old definitions but is no longer read once the rows exist (removed from the JSON files in p4/p5 with the Lead's schema approval).
- **Recipient users** of a form = approved users with a current posting in a recipient unit (N11 for non-director members). `RecipientResolver::isRecipient(User, Form)` backs every "Rec" grant, the D62 approval and the submit notifications (replacing `submissionReviewers`, which today notifies every `view.all` user and the admin).

### 2.3 Form-by-form migration

| Form | Owner (today → new) | Sent to (new) | Seen by (new, plus owner/recipients) | Sections |
|---|---|---|---|---|
| church_monthly | none → **President office** (D21). **Cycle monthly → quarterly, every column per quarter (D70, D72)** | President | none | — |
| district_monthly | none → **President office (D68)** | President (D21) | the units named in its sections | From the owner's paper edit (D68): b: ministerial_family, president · c: personal_ministry_amr_men (D73) · d: ministerial_family, president · e: executive_treasurer, president · f: executive_secretary, ministerial_family, personal_ministry_amr_men, youth_chaplaincy_music · g: education_parl · h: ministerial_family, president · i: executive_secretary, president · a: every unit above (header) · j–n: ministerial_family, president (D71) · **every listed unit is a recipient (D74)** |
| secretary_stats_q | none → **Executive Secretary office** (D21, D27) | Executive Secretary | none | — |
| church_tithe_q, development_h, stewardship_q | stewardship_development_pgd | same dept | none | — |
| land_q | stewardship_development_pgd | same dept | executive_treasurer (D68: "Stewardship and Treasury") | — |
| monthly_financial | stewardship_development_pgd | same dept | none | details, remittances: executive_treasurer, stewardship, `zone_leaders` (today: officers, stewardship, zone_leader) |
| digital_media_q | communication_asi | same dept | none | — |
| personal_ministries_q | personal_ministry_amr_men | same dept | none (D73: Men, Sabbath School and Evangelism are this department) | — |
| sabbath_school_q | personal_ministry_amr_men | same dept | none | — |
| womens_ministries_q | women_children | same dept | none | — |
| youth_m, youth_q | youth_chaplaincy_music | same dept | none | — |

Token mapping for `visible_to`: `everyone` and `every_departmental` → all department units; a department key → that unit; `officers`, `executive_secretary`, `executive_treasurer` → office units; `zone_leader` → `audience = zone_leaders`.
**Behaviour change** (D27): today any departmental director reads every department's reports (`ReportScope::submissionsQuery`). After this, a director reads only forms where the department is owner, recipient or viewer. The Lead should confirm the owner wants "none" as the starting Seen by for departmental forms (they can be ticked later on request).

---

## 3. Postings (D24, D31, D38, D40, D63)

### 3.1 One `postings` table for every post
Add to `postings`: `post_type` varchar(16) `district|church|zone|unit` (backfill `district`), `zone_id` FK null, `department_id` FK null (department or office), `handover_from_id` FK postings null, `ended_by` FK users null, `end_reason` varchar(255) null, `legacy_source` varchar(24) null, `legacy_id` bigint null. `district_id` becomes nullable (zone and unit posts have none).

| post_type | positions | required columns |
|---|---|---|
| district | `district_pastor`, `associate_pastor` | district_id; `church_id` for associates (D24, warning if missing) |
| church | `church_treasurer`, `assistant_treasurer` | church_id, and district_id = the church's district on the start date |
| zone | `zone_leader` | zone_id (zone or station) |
| unit | `director`, `member` (department), `holder` (office) | department_id |

- `zone_leaders` and `department_users` rows are **copied** into `postings` (`legacy_source/legacy_id` set; dates kept; `department_users` get `starts_on = created_at`). The old tables stay, frozen (no code writes them after p1), and are dropped only in a later phase after the owner checks the data.
- **Current posting** = `status = active AND starts_on <= today AND (ends_on IS NULL OR ends_on >= today)`. Today the code reads `status` only and ignores dates; `ReportScope`, reminders and notifications switch to the new `current()` scope. A nightly step sets `status = ended` when `ends_on` has passed.
- The generated column `active_pastor_district` and its **unique index are dropped** (D31: no hard block). `ApprovalService` stops throwing `district_pastor_taken` / `zone_leader_taken`; `assignZoneLeader` stops silently ending the current leader.

### 3.2 Soft rules and warnings
Usual pattern (setting `postings.usual_pattern`, defaults from D31/D63): zone post 1 `zone_leader`; district 1 `district_pastor`, any associates; church 1 `church_treasurer`, at most 1 `assistant_treasurer` (N2); office 1 `holder`.
`PostingRules::warningsFor(Posting $draft)` returns codes: `post_vacant`, `post_over_filled`, `associate_without_church`, `station_director_has_district` (D38), `zone_leader_without_pastorate` (D31 allows it, so a warning only), `church_outside_district`.
Saving a posting that breaks the pattern returns **409 `posting_warnings`** with the list; re-sending with `acknowledge_warnings: true` saves it and audits the acknowledged codes.

### 3.3 "Postings to fix"
`GET /admin/postings/to-fix`: for every live zone, station, district, church and office, count current holders per position and list those with 0 or more than the usual number, plus associates without a church and expired-but-active rows. One SQL query per post type grouped by target id (`LEFT JOIN postings … current()`), no N+1.

### 3.4 Transfer tool
`POST /admin/postings/transfer {posting_id, ends_on, to_user_id, starts_on, position?, church_id?, acknowledge_warnings?}` in one transaction: ends the old posting (`ended_by`, `end_reason = transfer`), opens the new one with `handover_from_id`, syncs roles, audits both.
Handover: drafts and pending reports belong to the **subject** (district, church), so the new holder sees them at once. User-bound items move: open `edit_requests` the old holder raised, pending `interventions` awaiting the old holder's approval (re-addressed to the unit), pending treasurer registrations. Past reports keep `submitted_by` and the dated postings show who held the post then.

### 3.5 Treasurer registration (D37, D39, D63)
Self-registration creates a `pending` church posting. `GET /treasurer-registrations` lists pending ones for churches of the caller's current district posting; `POST /treasurer-registrations/{user}/approve|reject`. IT admin can suspend, reset and correct, not approve (D37). Notification `registration_pending` goes to the district's pastor and associates, not to the IT admin.

---

## 4. Subjects and cycles

### 4.1 Church-level subject
- `submissions.church_id` FK null. For a church subject `district_id` and `zone_id` are also stored as they were on the period start, so moving a church (D29) never moves old reports.
- `subject_key` (stored generated) becomes `concat(subject_type, ':', case subject_type when 'church' then church_id when 'district' then district_id else zone_id end)` via `ALTER … MODIFY` in a new migration; `submissions_subject_unique` is dropped and recreated. Existing rows compute the same value as today.
- `period_waivers` gets the same subject columns (6.8). Reference numbers use the church name for church subjects.
- `forms.filler` varchar(16) `pastorate|treasury` (default `pastorate`): who fills a church-level form (N13). `ReportScope::canFillSubmission` adds the church branch: a current church posting for `treasury` forms; a current district posting of the church's district for `pastorate` forms.
- `form_versions.subject_level` and `cycle` (backfilled from `forms`) so a new version can change the subject from a chosen period. This is how D65 works: `womens_ministries_q` v1 stays `zone` (the 10 demo zone reports and the open Q4 2026 zone report stay readable and fillable); v2 `district` applies from Q1 2027. `forms.subject_level` becomes "current version's subject".

### 4.2 Weekly and annual cycles (D59)
- `periods.cycle` gains `weekly` and `annual` (varchar, no schema change).
- **Weekly**: one period per Sabbath; `number` 1–53 = index of the Sabbath in its year; `starts_on` = day after the previous Sabbath, `ends_on` = the Sabbath; label `Sabbath 2 Jan 2027`. Week start is a p2 setting; until then Sunday–Saturday. Reference code `W` + 2 digits.
- **Annual**: `number = 1`, 1 January–31 December (fiscal year start is a p2 setting); reference code `A`.
- Due dates and send gates for both: N8.
- `PeriodService::generate` adds both cycles (about 53 weekly rows a year) and computes `due_on` from the reporting policy (5.2), not from the single `reporting.due_offset_days`.

---

## 5. Settings (D33, D34, D35)

### 5.1 `reporting_policies` (new, tenant), effective-dated
`id, conference_id, scope varchar(8) cycle|form, cycle varchar(16) null, form_id FK null, key varchar(48), value json, effective_from date, created_by FK users, note varchar(255) null, timestamps, deleted_at, alive_key`; unique `(conference_id, scope, cycle, form_id, key, effective_from, alive_key)`.

| key | value | defaults seeded |
|---|---|---|
| `send_gate` | `any_time` \| `after_period_end` \| `after_monthlies` \| `after_period_end_and_monthlies` | monthly `any_time` (today); quarterly `after_monthlies` up to Q4 2026, then `after_period_end` from Q1 2027 (phase 1 brief, never changing an open period); biannual `after_period_end`; weekly, annual: N8 |
| `send_gate_monthly_forms` | list of form keys counted by `after_monthlies` | `["church_monthly"]` (today's rule, including the "grid live" exception) |
| `due_rule` | `{"type":"days_after_end","days":N}` | monthly, quarterly, biannual 5 (today's `reporting.due_offset_days`); per-form rows copied from `forms.due_rule.offset_days`; weekly, annual: N8 |
| `reminders` | `{"start_days_before":7,"every_days":1,"continue_days_after":5,"weekdays":null}` | all cycles as shown (phase 1 brief: daily from 7 before to 5 after); weekly `{"weekdays":["fri","sat"]}` |
| `edit_window_hours` | int ≥ 0 | 48 (D26, D35) |

- **Read**: `ReportingPolicy::value(Form $form, Period $period, string $key)` = the form row, else the cycle row, else the code default, each the latest `effective_from <= period.starts_on`. Memoised per request.
- **Write** (`PUT /admin/reporting-policies`): `effective_from` is always the `starts_on` of the first period of that cycle starting after today, so an open period never changes (D33). `POST /admin/reporting-policies/preview` returns the periods, forms and subject counts affected before saving. Every write audited with before and after.
- Future periods' `periods.due_on` are recomputed when a cycle `due_rule` changes (they are not open). `Form::dueOn` reads the policy.
- Old settings `reporting.due_offset_days`, `reporting.reminder_days_before/after` are copied as rows effective `2000-01-01` and then ignored; `reporting.late_submissions_allowed` stays unused (p0 finding).
- **Behaviour change**: reminders today fire once at exactly 7 days before and 5 after; the brief's default is daily over that window. `NotifyReminders` also starts skipping waived subjects (today a bug: waivers are ignored) and uses current postings.

---

## 6. Submission changes

### 6.1 New columns on `submissions`
`church_id`, `first_submitted_by` FK, `first_submitted_at`, `edit_window_ends_at` timestamp null, `edit_count` int unsigned default 0, `last_edited_at`, `last_edited_by` FK, `finalised_at` timestamp null (treasury sign-off).
Backfill: `first_submitted_*` from the earliest `submit` revision; `edit_window_ends_at = submitted_at + 48h` only for reports submitted in the last 48 hours at migration time, otherwise null (locked).
Status stays `draft|submitted|returned`; "waived" stays a separate record; `is_late` and `received_*` never change on edit (D50).

### 6.2 Edit window and history (D26, D50)
- On submit and on resubmit (N17) `edit_window_ends_at = now + edit_window_hours` (policy value **snapshotted**, so later setting changes never shorten a running window).
- A submitted report is edited through **`POST /submissions/{id}/edits {answers, changed_paths, note?, base_version}`**, not `PUT`. The whole report is re-evaluated like a submit (completeness, errors, acknowledged warnings), so an edit can never leave a sent report incomplete. Allowed when `reports.edit_submitted` + fill rights on the subject + (window open or a live edit grant).
- New table **`submission_changes`** (tenant): `id, conference_id, submission_id FK, revision_id FK submission_revisions, field_path varchar(255), old_value json null, new_value json null, user_id FK, reason varchar(16) edit_window|edit_grant|correction, created_at, deleted_at`. One row per changed path; plus one `submission_revisions` row `action = edit`. Metrics are rewritten in the same transaction. Recipients get `report_edited`.
- "Edited" badge = `edit_count > 0` with `last_edited_at/by`; shown in lists and in the PDF footer (never lateness, D53).
- Old/new values of per-member giving fields in `submission_changes` are masked for anyone failing `viewGiving` (section 7).

### 6.3 Ask to edit (D35)
New table **`edit_requests`** (tenant): `id, conference_id, submission_id FK, requested_by FK, reason text, status varchar(12) pending|granted|refused|cancelled|expired, decided_by FK null, decided_at, decision_note varchar(500) null, grant_hours smallint null, grant_ends_at timestamp null, timestamps, deleted_at`.
- `POST /submissions/{id}/edit-requests {reason}` (only after the window closed, one pending per report).
- `GET /admin/edit-requests` shows form name, subject, period, requester, reason, status — **no answers**. `POST /admin/edit-requests/{id}/grant {hours}` / `…/refuse {note}`.
- While `grant_ends_at` is in the future the report is editable through `/edits` (reason `edit_grant`); recipients are told it was reopened and later that it changed. Request, grant, refusal audited.
- `POST /submissions/{id}/reopen` and `reports.reopen` are removed.

### 6.4 Who filled, sent and edited (D24, D63)
- Filled by: distinct users in `draft_field_edits` (and `submission_changes` after sending), returned as `contributors[]`.
- Sent by: `first_submitted_by/at` and, after a resubmit, `submitted_by/at`.
- **Send lock (D63)**: submit takes a row lock (`lockForUpdate`) and refuses with **409 `already_sent` {sent_by, sent_at}** when the status is already `submitted`, so a queued offline send from the second treasurer or pastor fails clearly instead of being a generic 422. The other person can still edit within the window (6.2). Who may resubmit after a return: N3.
- Shared draft between pastor and associate, and between treasurer and assistant (D66): `draft_field_edits.answers_version` column; on save with `base_version`, a path that another user changed after `base_version` is returned in **409 `draft_conflict` {paths:[{path, theirs, mine, by, at}]}** and not written; the client asks which to keep and re-sends. Paths only one person changed merge silently. After any merge or resolved conflict, a `draft.merged` notification goes to both people, delivered when each next comes online (in-app, and push if subscribed), listing the paths resolved, by whom and when.

### 6.5 Treasury sign-off (D3)
- `forms.requires_sign_off` boolean default false (true for the p11 weekly forms).
- New table **`submission_signoffs`** (tenant): `id, conference_id, submission_id FK, side varchar(12) treasurer|pastor, user_id FK, signed_at, cleared_at null, cleared_reason varchar(32) null, timestamps, deleted_at`.
- The treasurer's (or assistant's) send records the `treasurer` sign-off. The district pastor or an associate of that district confirms with `POST /submissions/{id}/sign-off` or returns it (`reports.return`, own district, treasury forms only). Both present and not cleared → `finalised_at` set. PDFs print who confirmed and when in place of the paper signatures.
- An edit after sign-off: N4. When the Executive Treasurer gets the copy: N5.

### 6.6 Form version pinning (D45)
Already in place: `submissions.form_version_id` is fixed at draft creation by `Form::versionForPeriod`. Additions: `form_versions.applies_from` date (explicit, replacing "published before `starts_on`") and `applies_to_current_period` boolean. A move of open drafts to a new version (p5 builder) writes a `submission_revisions` row `action = version_move` holding the old answers. Saves and offline syncs are always applied against the draft's own version; unknown fields are kept in the revision, never rejected. Tests only in p1 for the existing behaviour plus the new columns.

### 6.7 Return and resubmission
Unchanged: `returned` → corrected → resubmitted under the same `reference_no`; open `corrections` resolved. Return, received and waive now go through `SubmissionPolicy` with the recipient check (2.2).

### 6.8 Waivers (D64)
`period_waivers` gains `subject_type`, `zone_id` null, `church_id` null, generated `subject_key`; `district_id` nullable; unique becomes `(form_id, period_id, subject_key, alive_key)`. `POST /waivers {form_id, period_id, subject_type, subject_id, reason}` for recipients of that form (today: anyone with `view.all` + `return`, and only district months). A waived subject is out of reminders, the roster's "missing" and the send gate.

---

## 7. Per-member giving access (D2)

- Introduce **Laravel Policies** in `app/Policies/` (auto-discovered): `SubmissionPolicy` (view, fill, edit, requestEdit, send, return, markReceived, waive, signOff, export), `ChurchPolicy` (`viewGiving`, rename), `PostingPolicy`, `EditRequestPolicy`, `InterventionPolicy`, `AnnouncementPolicy`. Controllers call `Gate::authorize`; `ReportScope` stays the query builder for lists.
- `ChurchPolicy::viewGiving(User, Church)` true only for: a current church posting at that church (treasurer, assistant); a current district posting of that church's district (pastor, associate); `giving.view` + an officer role; (p11) an auditor assignment. False for directors, zone leaders and station director as such, IT admin, system owner, officer assistants, delegates (an acting pastor under D67 is not in D2, see N2), and anyone holding an intervention grant (N6).
- Which data is "giving": a section-level definition key `personal_data: "giving"` (contract change; needs the Lead's schema approval) plus the p11 givers tables. `SectionVisibility` drops those sections before Seen-by ticks are applied, in JSON, preview, PDF, Excel, revisions and `submission_changes`.
- **Every read audited**: `GivingAccess::authorizeAndRecord(User, Church, context)` writes `audit_logs` action `giving.view` with `{church_id, submission_id?, context: show|export_pdf|export_xlsx|history|givers_list, rows}`; never names or amounts. One entry per request, not per row.
- p1 ships the policy, the audit and tests with a test-only definition carrying a giving section; no giving data exists yet.

---

## 8. Interventions (D62)

New table **`interventions`** (tenant): `id, conference_id, submission_id FK, requested_by FK, requester_kind varchar(12) it_admin|system_owner, reason text, status varchar(12) pending|approved|refused|cancelled|expired|revoked, decided_by FK null, decided_at, decision_note varchar(500) null, grant_hours smallint null, expires_at timestamp null, timestamps, deleted_at`.

| Step | Endpoint | Rule |
|---|---|---|
| Find the report | `GET /admin/report-index?reference=&form=&period=&district=` | Metadata only: id, reference, form, period, subject, status. `interventions.request`. |
| Request | `POST /interventions {submission_id, reason}` | One open request per report and requester. Notifies the recipient users of that form. |
| Decide | `GET /interventions?pending=1`, `POST /interventions/{id}/approve {hours}`, `…/refuse {note}` | Only a recipient of the form (`interventions.decide` + `isRecipient`). Max hours: N7. |
| View | `GET /interventions/{id}/report` (JSON) and `…/report.pdf` | Requester only, while `approved` and `expires_at` in the future; read-only; giving sections masked (N6). Each call audited `intervention.view`. |
| End | `POST /interventions/{id}/revoke` (approver), expiry by the scheduler | Audited. |

Replaces the platform-owner support window: `GET/PUT /admin/support-access` and the `ReportScope` branch reading `platform.support_access_until` are removed (that window today opened **every** report to the platform owner, contrary to D62).

---

## 9. Announcement audiences (D40)

- `announcements` gains `audience_kind` varchar(16) `everyone|departmentals|pastors|officers|legacy`, `edited_at`, `edited_by` FK, `hidden_at`, `hidden_by` FK. Deleting is a soft delete (`deleted_at` exists).
- Audiences resolve from current postings: departmentals = current `unit` postings in `kind = department`; pastors = current `district` postings (N15 for zone leaders without a district); officers = current office postings; everyone = all approved users.
- Existing rows: `{}` → `everyone`; `roles:[officers…]` → `officers` when it matches exactly; anything else → `legacy` (kept with its JSON, resolved the old way).
- **Bug fix**: `GET /announcements` today lists every published announcement to every user, ignoring the audience; it will filter by audience and hide `hidden_at`.
- Endpoints: `PUT /admin/announcements/{id}`, `POST /admin/announcements/{id}/hide`, `…/unhide`, `DELETE /admin/announcements/{id}`; author or N15.

---

## 10. Migrations, API changes, tests, risks

### 10.1 Migrations, in order (all additive; DATABASE_SCHEMA.md updated first)
| # | File (`2026_12_22_…`) | Change and data kept |
|---|---|---|
| 1 | `000001_rename_roles_and_sync_permissions` | Rename two roles and renamed permissions in place; create new permissions; `syncPermissions` per role; filter assistant JSON. Users keep their role rows. |
| 2 | `000002_add_kind_to_departments_and_offices` | `departments.kind`; insert 3 office rows per conference. |
| 3 | `000003_extend_postings_for_all_posts` | New columns (3.1), `district_id` nullable, drop `active_pastor_district` + unique. Backfill `post_type = district`. |
| 4 | `000004_copy_zone_leaders_departments_officers_to_postings` | Copy rows with `legacy_*`; old tables untouched. |
| 5 | `000005_add_routing_columns_to_forms_and_versions` | `forms.requires_sign_off`, `forms.filler`; `form_versions.subject_level`, `cycle`, `applies_from`, `applies_to_current_period` (backfilled). |
| 6 | `000006_create_form_audiences` | Table + section 2.3 backfill; owners for church_monthly, secretary_stats_q (district_monthly after N1). |
| 7 | `000007_add_church_subject_and_edit_columns_to_submissions` | Columns (6.1), `subject_key` expression, unique recreated; backfill. |
| 8 | `000008_create_submission_changes` | New. |
| 9 | `000009_create_edit_requests` | New. |
| 10 | `000010_create_submission_signoffs` | New. |
| 11 | `000011_create_interventions` | New; soft-delete the `platform.support_access_until` setting row. |
| 12 | `000012_generalise_period_waivers_subject` | Columns, generated key, unique replaced; backfill `district`. |
| 13 | `000013_create_reporting_policies` | Table + defaults and copies (5.1). |
| 14 | `000014_add_audience_kind_to_announcements` | Columns + backfill (9). |
| 15 | `000015_add_answers_version_to_draft_field_edits` | D66. |
| — | delegations | No schema change (D67). |

Each data migration has a Pest test on `cuc_v3_testing` that loads today's shapes and checks the result, like `NormaliseAssociatePostingMigrationTest`.

### 10.2 API changes (API_CONTRACT.md first)
- **Removed**: `POST /submissions/{id}/reopen`; `GET/PUT /admin/support-access`; officers' access to `/admin/users*`, `/registrations*`, `/admin/departments*`, `/admin/zone-leaders*`, `/admin/assistants*`, `/admin/delegations*`, `/admin/audit-logs`, `/design/*`; IT admin's access to `/submissions*` content, exports, `/dashboard` report figures.
- **Changed**: `GET /me` (new permission names, `postings[]` with `post_type`, `recipient_forms[]`); submission payload adds `subject.church`, `contributors[]`, `first_sent`, `sent`, `edited {count, at, by}`, `edit_window_ends_at`, `sign_off {treasurer, pastor, finalised_at}`, `can {edit, request_edit, return, receive, waive, sign_off}`; `/return`, `/received`, `/waivers` use the recipient policy; `POST /submit` adds 409 `already_sent` and 422 `send_gate_closed {gate, opens_on?, missing?}`; `POST /admin/announcements` takes `audience_kind`; `GET /announcements` filtered.
- **New**: `POST /submissions/{id}/edits`, `GET /submissions/{id}/changes`, `POST /submissions/{id}/edit-requests`, `GET /admin/edit-requests`, `POST /admin/edit-requests/{id}/grant|refuse`, `POST /submissions/{id}/sign-off`, `GET|POST /admin/postings`, `POST /admin/postings/{id}/end`, `POST /admin/postings/transfer`, `GET /admin/postings/to-fix`, `GET /treasurer-registrations`, `POST /treasurer-registrations/{user}/approve|reject`, `GET /staff`, `GET|PUT /admin/reporting-policies`, `POST /admin/reporting-policies/preview`, `GET|PUT /admin/forms/{key}/audiences`, `GET /admin/report-index`, `/interventions*` (section 8), `PUT|DELETE /admin/announcements/{id}`, `POST /admin/announcements/{id}/hide|unhide`.
- Old `/admin/zone-leaders` and `/admin/departments/{id}/members` become wrappers over postings until p9 replaces the screens.

### 10.3 Tests to add (Pest, `cuc_v3_testing`)
- Grant table: a dataset test asserting every role's exact permission set, and that no officer holds any user-management or admin permission, and the IT admin no `reports.view.*`.
- D2: `viewGiving` true for treasurer, assistant, pastor, associate of the district, officer; false for director, zone leader, station director, IT admin, system owner, officer assistant, delegate, other district's pastor; giving sections absent from JSON, PDF, Excel, history for refused viewers; one `giving.view` audit per allowed read, no figures in `meta`.
- Recipients: each of the 14 forms' migrated audiences; return, mark received and waive allowed for recipients, 403 for an officer or director who is not a recipient; directors no longer read non-ticked forms; section ticks trim `district_monthly`.
- Postings: warnings for each code, 409 then acknowledged save, to-fix list, transfer with handover, dates respected, two active district pastors allowed with a warning, station director never fills.
- Send gate: each option per cycle, per-form override, change applies only from the next period, preview counts; the quarterly Q4 2026 versus Q1 2027 defaults.
- Due dates and reminders: defaults per cycle, daily window, weekly Friday and Saturday, waived subjects skipped, policy change leaves open periods untouched.
- Edit window: edit inside 48 h, refused after, zero hours, snapshot survives a setting change, `submission_changes` rows, `Edited` in PDF footer and no "late" (D53), status and received kept (D50), metrics rewritten, recipients notified.
- Edit requests: request, grant for N hours, edit, expiry, refusal; admin payload has no answers; audits.
- Send lock: second sender gets 409 `already_sent`; the other can still edit in the window.
- Sign-off: final only after both sides; pastor of another district refused; return by pastor.
- Interventions: request, recipient approval, non-recipient refused, read-only view within the time, expiry, every view audited; IT admin 403 on every report endpoint without a grant.
- Church subject and cycles: unique per church, weekly and annual period generation (53-week year), reference codes, `womens_ministries_q` v1 zone / v2 district by period.
- Version pinning and resubmission under the same reference; tenant scoping of every new table.
- Announcements: each audience reaches exactly its users; inbox filters; hide, edit, delete.

### 10.4 Risks and conflicts with today's behaviour
| # | Today | After | Resolved by |
|---|---|---|---|
| R1 | Directors read every report | Only owned, received or ticked forms | D27 (confirm starting ticks, 2.3) |
| R2 | Officers return any report; Executive Secretary marks any received; officers waive | Only for reports sent to their office | D64 |
| R3 | Admin reads all reports, reopens | No content; edit requests and interventions | D35, D62 |
| R4 | Platform owner support window opens all reports | Per-report, recipient-approved interventions | D62 |
| R5 | DB unique index: one active district pastor; zone leader seat refused or silently ended | Warnings and to-fix list | D31 |
| R6 | Permission removals never applied (additive seeder) | `syncPermissions` | Bug fix |
| R7 | Quarterly blocked by three monthlies | Send at period end, from Q1 2027; old rule stays an option | D33, phase 1 brief |
| R8 | Reminders on two single days | Daily window | D34, phase 1 brief |
| R9 | Announcements shown to everyone | Filtered by audience | D40, bug fix |
| R10 | Postings' dates ignored | Dates decide "current" | D31 |
| R11 | Officers approve registrations and see `registration_pending` | IT admin; treasurers by pastors | D19, D37 |
| R12 | Officers design any form, directors their own | IT admin builds; owners request and approve (p5) | D4, D19, N12 |
| R13 | `SubmissionService` is 1520 lines | New logic in `SubmissionEditService`, `SendGate`, `SignOffService`, `RecipientResolver`, `ReportingPolicy`; existing methods moved, not duplicated | D28, D55 |
| R14 | Second sign-in step (D46) required for officers, admin, giving viewers | Not in p1; the role list makes the rule expressible for p9 | — |
| R15 | Shared hosting: migration 7 rebuilds a unique index on `submissions` | Small table today (288 demo rows); run in the deploy window | — |

---

## 11. New questions for the owner (via the Lead)

- **N1.** Answered (D68, then D71–D74 answer N1a–N1d): President's office owns it; sections are routed as the paper edit says.
  - **N1a.** Sections A (general information) and J–N (achievements, challenges, priorities, remarks, declaration) have no brackets. Recommended: everyone who receives any section also sees A and J–N. Also: should the bracketed department names print on the paper view and PDF? Recommended: no, they are routing notes; the app shows each section's audience on screen instead.
  - **N1b.** In the now-quarterly President's report (D70), columns still read "Jan – Sept 2026" / "by Sept 2026". Recommended: money and baptisms for the quarter; returners, small groups and church-locator uploads as at the end of the quarter; lessons and devotions bought for the quarter; reports submitted in the quarter; camp meeting offering and expense for the year so far.
  - **N1c.** "Evangelism", "Men" and "Sabbath School" are not separate departments today; Men sits in Personal Ministry/AMR/Men. Recommended: treat Evangelism and Sabbath School as part of that department too, unless they are separate offices.
  - **N1d.** Who acts on the report (D64: mark received, return, waive) when several units see sections? Recommended: only the owner (President's office); section units view only.
- **N2.** One treasurer and one assistant per church (D63): hard block like a unique seat, or a D31-style warning to allow handovers? Recommended: warning.
- **N3.** After a treasury report is returned, may either treasurer resubmit, or only the one who first sent it? Recommended: either (as D24 for pastors).
- **N4.** If a treasurer edits a report within the window after the pastor confirmed it, is the pastor's confirmation cleared and asked again? Recommended: yes.
- **N5.** Does the Executive Treasurer receive a weekly report when the treasurer sends it, or only once the pastor has confirmed it? Recommended: on send, marked "awaiting pastor".
- **N6.** D62 grants report content to the IT admin; D2 bars the IT admin from giving by name. In an intervention on a treasury report, are names masked? Recommended: masked, amounts and totals visible.
- **N7.** Intervention grant length: who picks it and the maximum? Recommended: the approver picks 1–72 hours, default 24.
- **N8.** Defaults for the new cycles: weekly due date (for example the Sabbath plus N days) and send gate; annual due date and send gate. Recommended to confirm: weekly due 5 days after the Sabbath, send any time; annual due 5 days after year end, send after the period ends.
- **N9.** Officers today read the audit log; D19 puts security with the IT admin. Remove it from officers, keeping each report's own history visible to them? Recommended: yes.
- **N10.** Keep the officer assistant role (not in any decision), managed by the IT admin, read and export only, no recipient actions or giving?
- **N11.** Department members who are not the director (`department_users.role`): do they also waive, mark received and return? Recommended: yes, every current posting in the department.
- **N12.** Directors lose "design own forms" now (D4: the IT admin builds); they request changes through the p5 flow. Confirm.
- **N13.** Church-level forms that are not treasury forms (Health local church report; the Stewardship paper is church-level): filled by the pastor per church, or by the treasurer? Recommended: the pastor or associate.
- **N14.** `data.purge` hard-deletes soft-deleted users, reports and churches, against "nothing is ever deleted" (D45). Keep with the IT admin, move to the system owners, or remove?
- **N15.** Announcements: who may hide or delete someone else's announcement, and is a zone leader or station director without a district in the "pastors" audience?
- **N16.** The first sent reports under the new rules: should reports submitted before the deploy get a 48-hour window (6.1 backfill only covers the last 48 hours), or stay locked?
- **N17.** Does a resubmission after a return open a new edit window? Recommended: yes.


## 12. Additions from D71–D74

- **Section recipients (D74).** `form_audiences` rows with `relation = recipient` may carry a `section_key`. `RecipientResolver::isRecipient(User, Form)` is true for any recipient unit; mark-received is stored per unit in a new `submission_receipts` table (`submission_id, unit (department_id or office), received_by null (system), received_at, source manual|auto`), so one unit's receipt does not hide the report from another's inbox. The submission's own `received` status is set when the owner (or, for single-recipient forms, the recipient) has received it, so existing behaviour is unchanged. Return from any recipient unit returns the whole report (reason required, audited); "ask for review" is a comment to the filler that does not change status. Auto receipt on first open by a member of the unit (D75).
- **President's quarterly report (D70, D72).** New form version: cycle quarterly, column headings without fixed months, header shows the period label and dates. Existing monthly submissions (demo data) stay readable under the old version. Prefill from other reports of the same district and period, and the yearly camp-meeting running total, are form-engine features (p4/p5); p1 only changes the cycle and records the mapping.
- **Tags never print (D71).** Department names are routing data in `form_audiences`, never in titles.
- **N18.** Answered (D75): a unit's copy is received when a member of that unit marks it received, or automatically the first time a member of that unit opens it (source `auto`, audited). No timed auto-receipt. Officers or viewers who are not a recipient unit, and IT admin interventions, never trigger it.
