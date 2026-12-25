# Database schema

MariaDB, database `cuc_v3` (tests: `cuc_v3_testing`). 15 migration files in `api/database/migrations/`, 44 tables. Generated from `information_schema` on 21 December 2026 (phase 0 baseline); the migrations are the source of truth.

Conventions: money `DECIMAL(20,4)` with a currency code; every tenant table carries `conference_id` with a global scope; soft deletes (`deleted_at`) everywhere except `audit_logs`.

## Change log

Every new migration is described here **before** it is written: date, phase, file name, tables and columns added or changed, reason and D-numbers, and how existing data is kept.

| Date | Phase | Migration | Change | Why |
|---|---|---|---|---|
| 2026-12-26 | p5 | `2026_12_26_000001_create_form_requests.php` | New tenant table `form_requests` (below, M3): a unit's request for a new form, a change, a retirement or a ticks change (D4, L142, L155). No existing data changes. `down()` drops the table. | D4, D27, L142, L155 |
| 2026-12-26 | p5 | `2026_12_26_000002_add_review_state_to_form_versions.php` | `form_versions` (M1): `state` varchar(12) default `draft` (`draft`, `in_review`, `published`), `submitted_at` timestamp null, `submitted_by` FK users null, `request_id` FK form_requests null, `staged_settings` json null (ticks and Home statistics staged on an unpublished version, applied when the owner approves it, L147; not in the design's M1, needed by the contract's `draft.staged_settings`), index `(form_id, state)`. Backfill: every row with `published_at` set (soft-deleted included) gets `state = published`; the others keep `draft`. `published_at` stays the source of truth for the existing reads (`draftVersion()` is still `published_at IS NULL`). No definition, checksum or other column changes. `down()` drops the index, the foreign keys and the columns. | D45, L141, L142, L147, L148 |
| 2026-12-26 | p5 | `2026_12_26_000003_add_retirement_to_forms.php` | `forms` (M2): `retired_from` date null (the first period start for which the form is no longer offered), `retired_at` timestamp null, `retired_by` FK users null, `retire_request_id` FK form_requests null. `forms.status` may now also be `retired` (a value, no column change). Existing rows keep null. `down()` drops them. | D27, D45, L145 |
| 2026-12-26 | p5 | `2026_12_26_000004_create_form_request_files.php` | New tenant table `form_request_files` (below, M4): the paper scans attached to a request (`attachments.submission_id` is NOT NULL, so they cannot live there). Adds `name` (the uploaded file name; the design's M4 had no column for it, the contract's RequestFile needs it). `down()` drops the table (the files on disk are left). | D4 |
| 2026-12-26 | p5 | `2026_12_26_000005_create_form_version_approvals.php` | New tenant table `form_version_approvals` (below, M5): the owner's decisions on a version in review, bound to the checksum approved. Append-only (the model refuses update and delete); `deleted_at` is kept for the house rule only. `conference_id`, timestamps and `deleted_at` added to the design's M5 (tenant rule). `down()` drops the table. | D27, D45, L141, L148 |
| 2026-12-26 | p5 | `2026_12_26_000006_create_form_draft_saves.php` | New tenant table `form_draft_saves` (below, M6): every builder save of an unpublished version first appends the definition it replaces, so a draft's full history is kept (D45 "nothing is ever deleted") and the audit can stay small. `conference_id`, `updated_at` and `deleted_at` added to the design's M6 (tenant rule). Append-only. `down()` drops the table. | D45, L143 |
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


## Tables added in phase 5

All tenant tables: `conference_id` FK with the global scope; soft deletes.

### `form_requests`
`id, conference_id FK, kind varchar(12) new|change|retire|settings, form_id FK forms null (null for new), unit_id FK departments (the requesting unit: a department or an office; it is or becomes the owner), title varchar(200), details text, requested_by FK users, status varchar(12) default open (open|building|in_review|approved|published|declined|withdrawn), decided_by FK users null, decided_at timestamp null, decision_note varchar(2000) null, timestamps, deleted_at`; index `(unit_id, status)`, index `(form_id, status)`.

### `form_request_files`
`id, conference_id FK, form_request_id FK, name varchar(255) (the uploaded file name), path varchar(500) (private disk), mime varchar(100), size int unsigned (bytes), checksum char(64) (sha256), uploaded_by FK users, timestamps, deleted_at`; index `(form_request_id)`. JPEG, PNG or PDF, at most 5 MB a file and 10 files a request (checked in code).

### `form_version_approvals`
`id, conference_id FK, form_version_id FK, checksum char(64) (the definition approved), decision varchar(20) approved|changes_requested, applies_to_current_period tinyint(1) default 0 (the D45 choice, only the owner sets it), note text null, decided_by FK users, decided_unit_id FK departments, decided_at timestamp, timestamps, deleted_at`; index `(form_version_id, decided_at)`. Append-only: never updated or deleted.

### `form_draft_saves`
`id, conference_id FK, form_version_id FK, seq int unsigned (1, 2, … per version), definition json (the definition a save replaced), checksum char(64), saved_by FK users null (who made the save that replaced it), timestamps, deleted_at`; unique `(form_version_id, seq)`. Append-only.

### `form_home_stats`
`id, conference_id FK, form_id FK, field_key varchar(191) (a metric key, `<section>.<field>` or `<section>.<column>`), kind varchar(16) kpi|line|bars_zone|bars_district|donut, label json {en, lg?}, total varchar(8) sum|average|latest, sort smallint unsigned default 0, active tinyint(1) default 1, timestamps, deleted_at`; index `(form_id, active)`.

### Columns added in phase 5
- `form_versions`: `state`, `submitted_at`, `submitted_by`, `request_id`, `staged_settings`; index `(form_id, state)`. A published version (`published_at` set) is never changed or deleted: the model refuses it (`409 version_immutable`).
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
`id, conference_id, submission_id FK, requested_by FK users, reason text, status varchar(12) pending|granted|refused|cancelled|expired, decided_by FK null, decided_at null, decision_note varchar(500) null, grant_hours smallint null, grant_ends_at timestamp null, timestamps, deleted_at`; index `(submission_id, status)`.

### `submission_signoffs`
`id, conference_id, submission_id FK, side varchar(12) treasurer|pastor, user_id FK, signed_at, cleared_at null, cleared_reason varchar(32) null, timestamps, deleted_at`; index `(submission_id, side)`.

### `interventions`
`id, conference_id, submission_id FK, requested_by FK users, requester_kind varchar(12) it_admin|system_owner, reason text, status varchar(12) pending|approved|refused|cancelled|expired|revoked, decided_by FK null, decided_at null, decision_note varchar(500) null, grant_hours smallint null, expires_at timestamp null, timestamps, deleted_at`; index `(submission_id, status)`.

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
