# Integration status

What is done, in progress and open. Every agent updates this at the end of its work. Newest first.

## Branch `p2/settings` (PR 2A): CUC settings without code, API part — ready for review

### Done
- **Settings registry** (`App\Support\Settings\Registry`, L2): 27 typed keys in 8 groups (organisation, calendar, money, languages, dashboard, exports, session, backups), neutral defaults only; values in `settings` rows (plus the existing `conferences` columns for name, logo, language and currency). `Settings` reads each conference's rows once per request; every write goes through `SettingsService` (all or nothing, one `settings.update` audit entry per changed key with `key`, `old`, `new`, and `applies_from` for next-period keys). CUC's values: data migration `2026_12_23_300002_write_conference_settings.php` (existing databases) and `ConferenceSettingsSeeder` (fresh installs, demo).
- **Endpoints** (all in `API_CONTRACT.md` "Phase 2A"): public `GET /config` (signed-in block with a valid approved token, also on a temporary password) and `GET /i18n/{locale}` (ETag, 304), throttle `config` 60/min/IP; `GET/PUT /admin/settings` (adds `groups` and `PUT {values}`; the phase 1 `settings` object and shortcut fields kept); `POST/DELETE /admin/settings/logo`; `GET/PUT /admin/translations`.
- **Calendar**: `ConferenceClock` (timezone `calendar.timezone`, CUC `Africa/Kampala`) replaces every inline zone name in `app/` (13 files) and the scheduler; `config('app.timezone')` stays UTC. `calendar.week_start` and `calendar.fiscal_year_start_month` apply from the next weekly / annual period: later generated periods are re-dated, or `422 period_in_use` when one has a report or waiver; a fiscal change leaves one short transition year. Annual periods follow the fiscal year; "Baptisms this year" on the dashboard is the fiscal year (January: unchanged). Idle timeout from `session.idle_timeout_minutes`.
- **Money**: dashboard unit is the conference currency; `GET /config` gives code, symbol, decimals from `currencies`; UGX denominations from the paper (L5); `money.fund_columns` validated, empty, read by nothing yet (L4).
- **Figure sources (D81, L9)**: `dashboard.figures` names the form and field of `membership`, `baptisms`, `seventh_sabbath`, `tithe_received`, `tithe_remitted` and the report forms `statistics_report`, `church_grid`, `presidents_report`, `district_monthly_report`; `DashboardService`, `ChurchFiguresController`, `DistrictReportsController` and `SubmissionService` read them. `exports.assembled_forms` drives `GET /forms/{key}/periods/{period}/assembled.*`. The quarterly `send_gate_monthly_forms` is a stored policy row (code default now `[]`). **Identity proven**: 93 responses (`/dashboard` for every period and zone, `/reports/districts`, district overview, church grid, quarter, church figures, `/my/forms`) for the president, a zone leader, a district pastor and a departmental director on `cuc_v3_demo` are byte-identical before and after (new migrations run there with `--path`; not on `cuc_v3`).
- **Translations (L10–L13)**: tenant table `translations` (migration `2026_12_23_300001`, generated `scope_key`, unique with `alive_key`); `term` namespace complete in English (code defaults, department names), other languages saved values only; form labels by label path as an overlay on `GET /forms/{key}`, `GET /submissions/{id}`, the intervention view, PDF, Excel and the assembled export (`?locale=en|lg`, default `en`); published versions never change.
- **D80 moves**: conference name, letterhead lines, logo (uploaded file now really printed; bundled logo as fallback), office-use label and footer with `{short_name}`/`{name}` tokens, level names in prints from terms, reference prefix `org.reference_prefix` (issued references unchanged), backup file prefix and retention, church-import sample row from the conference's first zone and district. Logo upload accepts PNG, JPEG, WebP only (SVG refused; an old SVG logo is ignored). `submission.department` adds `key`.
- **Grep test** `tests/Unit/NoHardCodedConferenceValuesTest.php`: no D80 string or form-key literal in `api/app`, `api/resources/views`, `api/routes` (allow-list empty).

### For the app (app/)
- `GET /config` and `GET /i18n/{locale}` as documented; `logo_url` is absolute or null; `organisation.letterhead` added; `signed_in` adds `calendar.cycles`, `denominations`, `fund_columns`.
- Settings screen: read `groups[].items[]` (`type`, `value`, `default`, `applies`, `pending`, `options`); save with `PUT /admin/settings {values: {key: value}}`; errors come as `details[].field = "values.<key>"`; show `pending.applies_from` for week start and fiscal year; handle `422 period_in_use`.
- Translations screen: `GET /admin/translations?namespace=app|term|form&form_key=&search=&missing=1`; `PUT {namespace, form_key?, locale, entries}`; for `app` the server only knows overrides, so "missing" is computed against the bundles (L13).
- Prints: pass `?locale=lg` to PDF/Excel/assembled when the user wants Luganda.

### Tests
`tests/Feature/Phase2SettingsTest.php` (new, 20 tests): `GET /config` public, signed-in, bad token and temporary password; `GET /i18n` complete English terms, ETag/304, unknown locale; registry list, all-or-nothing saves, audit with old and new, officers refused; letterhead and wording in `/config`, the PDF and the Excel view; unchanged default prints; a level name in `/i18n` and prints, Luganda falling back to English; form-label overlay on the form, the report and the print with no new version; a figure source moving the dashboard figure and bad sources refused; currency unit; assembled-export setting; fund columns and denominations; logo SVG refused, PNG absolute URL; idle timeout; conference clock; reference prefix; import template; department key; week start and fiscal year from the next period (and refused when a later period has a report). `tests/Unit/NoHardCodedConferenceValuesTest.php` (new, D80 grep). Full suite **459 passed** (3721 assertions, 1710 s) on `cuc_v3_testing` (run with `timeout 3000`: the suite takes longer than 1500 s); Pint clean on touched files; `composer audit`: one advisory (Open). Identity diff on `cuc_v3_demo`: 93 of 93 responses byte-identical.

### Review fixes (2026-12-24, API side)
- **B1**: the PHP backup dumper's header and the temporary-password email name `org.app_name` (one-line settings now refuse control characters, and the dumper strips them too, so an app name can never end the SQL comment line); the email gives the conference timezone (`:timezone`, from `ConferenceClock`) instead of "(Kampala time)". The D80 grep now also scans `api/lang` and `api/config` and refuses `Central Uganda`, `CUC Reporting`, `'CUC'`, `"CUC"`, `Kampala Central`, `Kampala time` (allow-list still empty).
- **B2 (L55)**: `MetricFields::of()` records for each metric field its type, its label and where its total is read: `scalar` (read with `row_key IS NULL`), `total` (a table column with a totals row, read from `_totals`) or none (a column without totals: refused on PUT and never offered). `FigureSources::row()` returns null for a scalar field; every `DashboardService` total read uses `whereNull` for it. `GET /admin/settings` sends the eligible `fields` / `forms` with `dashboard.figures` and the zone forms with `exports.assembled_forms` (contract committed first, `p2: contract: figure field options`).
- **S1**: weeks are continuous by construction (`FiscalCalendar::week`: a week starts the day after the previous one ends; the rule is the one in force on its Sabbath). The week a change takes effect is 8 days (Sunday → Monday rule) or 6 days (Monday → Sunday rule); `applies_from` is that week's first day (`FiscalCalendar::nextWeekStart`).
- **S3**: `App\Exports\TextSafeValueBinder` is the Maatwebsite `value_binder.default` (new `config/excel.php` with only that key): text stays text (quote prefix for `= + - @`), no cell is ever a formula, plain unsigned counts stay numbers.
- **S4 (D82)**: every calendar "today" in `api/app` comes from `ConferenceClock` (form periods, My Forms, `Period::latestStartedByCycle`, dashboard, form builder, profile summary incl. "submitted this year" and "last sign-in", overdue sweep, admin overview, delegations in scope, due-soon status, period generation year, reminder and backup-reminder keys). A second grep test refuses `now()->toDateString()`, `now()->year`, `today()`, `Carbon::today()` and the like in `api/app` (allow-list empty). Stored times stay UTC.
- **S6**: the filled reference prefix is at most 32 characters (PUT refuses a longer one; a later rename cuts it).
- **S7**: the district quarter tab reads `send_gate_monthly_forms` (cycle policy for `missing_months`, each form's own policy for `blocked`), the same rule as the send gate.
- **S9**: logo `dimensions:max_width=2000,max_height=2000`; the old file is deleted after the DB update (the new file is deleted if the update fails); DELETE updates and audits in a transaction, then deletes the file. Data step `2026_12_24_300003_clear_svg_logos.php` clears SVG logos and deletes their files (update only, `down()` no-op).
- **S10**: `DATABASE_SCHEMA.md` documents that `300002`'s `down()` also removes values the IT admin saved later for those keys.
- **Nits**: removed `Registry::has()`, `Registry::publicKeys()`, `Registry::TOKENS`, `Settings::stored()`; `PaperData::build()` uses `inLocale()`; `Registry::all()` and the timezone list are memoised; the assembled export's "All zones" comes from `cuc.print.all_of`; cancelling a pending next-period change audits `{old: <pending>, new: <in force>, pending_cancelled: true}` (never old == new), replacing one adds `pending_replaced`, saving the pending value again writes nothing.
- **Tests added**: figure reads through real submissions (`Calculator` + `SubmissionService::writeMetrics`, no hand-made `_totals`): a table total and a scalar field, refused column without totals and row on a scalar; the offered options equal what PUT accepts; both week-start directions with no gap or overlap; fiscal year changed twice and back to January (audits); `/config` for pending and suspended accounts and a demo-conference token; `/i18n/lg` 404 when Luganda is off; `translations_version` after a department rename; reference prefix length; logo dimension limit, old-file removal, DELETE audit; SVG data step; Excel cells `=1+1`, `+1`, `-1`, `@x` and a form label stay text, `7` a number; email app name and timezone; quarter tab following the policy (`DistrictReportsTest`); clock grep.
- **Proof**: full suite **475 passed** (4025 assertions, 3666 s; run with `timeout 6000` because the 2B suite shared the database server, the 3000 s run timed out at test 336 with no failure), then `Phase2SettingsTest`, `BackupTest`, `AdminTest`, `Phase1ReviewFixesTest` and `tests/Unit` again after the last change (control characters): **177 passed** (973 assertions, 2675 s). Pint clean on every touched file; `composer audit` clean. Dashboard identity on `cuc_v3_demo`: the 93 responses of the four demo roles taken with the code before these fixes and after, at the same hour (02:00–02:20 EAT, inside the midnight–03:00 window), are 92 byte-identical; the 93rd is the departmental director's `403` on `/reports/districts`, whose debug trace differs only in line numbers and the script path. No migration was run on `cuc_v3` or `cuc_v3_demo`.

### Open
- Proposed Lead decisions (D84) taken in this work: see the PR description and the backend report (print language defaults to English; translations use `settings.manage`; English department names stay on the departments screen; demo conference short name `DEMO`; week start choices `sunday`/`monday` with a one-day gap or overlap at the change; fiscal transition year).
- `composer audit`: the `spomky-labs/pki-framework` advisory (PKSA-5fcg-ymjr-sx1z) was fixed by the patch update to 1.6.5 (commit `e854e95`, L54); audit clean.
- `RBAC_MATRIX.md` (Lead's file): translations admin uses `settings.manage`; no new permission.
- Per-church figures (`GET /reports/church-figures`, the dashboard's per-church lists) read church rows only, as before: a figure pointed at a scalar field of a district form has a conference/zone total but no per-church values (there are none to read). Fine for CUC's sources (all table totals).
- Test runs: `BackupTest` and `Phase1ReviewFixesTest` restore into fixed scratch databases (`cuc_v3_restore_test`, `cuc_v3_restore_rf`); two suites on the same server at once (main and 2B) can wait on each other there (one test took 756 s). A per-run name would remove the wait; not changed here. Those two tests (and any test running DDL on the test connection) also end the test transaction, so Laravel's `RefreshDatabase` migrates the whole database again before the next test (about 5 minutes each on this machine); that is most of why the suite now takes about an hour. Moving the scratch restore to a second connection would avoid it.

## Branch `p1/data-model`: dashboard and list performance — ready for review

### Done
- **No query per form, period, district or zone** on `GET /dashboard`, `GET /my/forms`, `GET /me/summary` and `GET /submissions` (responses unchanged: every response for the four demo roles is byte-identical before and after on `cuc_v3_demo`). `DashboardService` reads the conference's forms, districts, zones and quarterly periods once per request and answers every count and sum with one grouped query; `Period::latestStartedByCycle()` finds the current period of every cycle in one query; My Forms and the profile summary read all the caller's reports in one query.
- **Reporting policies**: `ReportingRules` reads each policy key once per request (all rows of the key, newest first) instead of two queries per form and period; a policy row saved, deleted or restored through the model clears the memo.
- **Postings memo**: `User::withPostingMemo()` reads the user's current postings, delegations and seats once while a read-only endpoint runs (dashboard, My Forms, profile summary); outside it every call reads the database as before.
- **Index**: migration `2026_12_23_200001_add_aggregate_index_to_metrics.php`, `metrics_aggregate_index (conference_id, form_id, field_key, row_key, period_id, district_id, deleted_at, value_num)`; the dashboard sums are answered from the index alone (EXPLAIN: `Using index`). Reversible. Run on `cuc_v3_demo` only (with `--path`); not on `cuc_v3`.
- Queries per request on `cuc_v3_demo` (before → after): dashboard president 138 → 21, district pastor 165 → 24, departmental director 77 → 23, zone leader 139 → 22; reports list 24–44 → 17–19; My Forms 22–117 → 9–16; profile summary 23–88 → 10–12. Rows read by InnoDB per dashboard: about 23,000–25,000 → 750–2,900. DB time per dashboard with a warm cache: 45 ms president, 36 ms district pastor, 90–290 ms zone leader (the old code took 4.2 s for the president with the index in place); with a cold cache on this machine the times are disk reads (see Open).

### Tests
`tests/Feature/QueryBudgetTest.php` (new): the dashboard for the four roles stays within 25 queries and does not grow when forms (with their own due rules), districts, reports and figures are added; My Forms, the profile summary and the reports list likewise (20); figures, counts and due dates of the batched code checked. Pest **438 passed** (3533 assertions, 1695 s) on `cuc_v3_testing`; Pint clean on touched files; `composer audit`: no advisories.

### Open
- The local MariaDB has the XAMPP default `innodb_buffer_pool_size` of 16 MB, smaller than `metrics` and its indexes (about 23 MB on the demo copy), and the test suite rebuilds share the same server, so query times on this machine are mostly disk reads. Worth checking the production host's buffer pool size.
- `GET /me/summary` "reports due" looks up the caller's report without the church (`church_id`) filter that My Forms uses, so for a church-level form with several churches it may pick another church's report. Unchanged here (results kept identical); a fix would change the count.

## Branch `p1/data-model`: password rule and temporary-password follow-ups (D77, D78, D79) — ready for review

### Done
- **D79 password rule** (`App\Support\Rules\PasswordRule`): 8 to 12 characters (characters, not bytes; 72-byte bcrypt ceiling kept), at least one letter and one number, on every endpoint that sets a password (`POST /auth/register`, `POST /auth/reset-password`, `POST /auth/password`, `POST /admin/users`, `POST /admin/users/{id}/reset-password`). Limits in config `auth.password_min_length` / `auth.password_max_length` (env `AUTH_PASSWORD_MIN_LENGTH` / `AUTH_PASSWORD_MAX_LENGTH`, defaults 8 / 12). Each `422 validation_failed` message states the whole rule (exact texts in `API_CONTRACT.md` "Password rule (D79)"). Sign-in applies no rule: longer passwords set before D79 keep working.
- **Generated temporary passwords**: 12 characters from letters and digits without `0 O o 1 l I`, at least one of each, from PHP's `Random\Randomizer` (CSPRNG); no more `Tmp-` prefix.
- **D77**: data migration `2026_12_23_100002_expire_pre_d76_temporary_passwords.php` sets `password_temporary_until = now + auth.temporary_password_hours` for flagged accounts with no expiry (soft-deleted included; `down()` no-op).
- **D78**: already the behaviour (expiry fixed when the IT admin sets the password); now asserted by a test.
- **Review nits**: `API_CONTRACT.md` admin table row for `POST /admin/delegations` matches the detailed section; `POST /admin/delegations` refuses a `requested_by` officer whose account is not approved (`422 requested_by_not_active`, field `requested_by`); the "all forms" wording in the `delegation_granted` notification is the lang key `cuc.delegation.all_forms`.

### For the app (app/)
- Client-side checks should follow 8 to 12 characters with a letter and a number (register, reset, change, admin create/reset); show the server `error.message` as is. Sign-in must not check length.
- Handle `422 requested_by_not_active` on the delegation form (field `requested_by`).

### Tests
`tests/Feature/Auth/PasswordRuleTest.php` (new), `TemporaryPasswordTest.php` (D77, D78), `Phase1ReviewFixesTest.php` (delegation officer status, all-forms wording), updated passwords in `AdminTest.php`, `PasswordResetTest.php`, `RegistrationTest.php`.

### Open
- The seeders' throwaway passwords (`Phase1-Throwaway1`, 17 characters) are set directly, not through the rule; they still sign in, but a user cannot choose such a password again. Left as they are; the Lead may want them shortened (the seeder prints the password it sets).

## Branch `p1/temp-passwords` (stacked on `p1/data-model`) — ready for review

### Done (D76)
- **API**: migration `2026_12_23_100001_add_password_temporary_until_to_users.php` (`users.password_temporary_until`, reversible). Every password the IT admin sets (`POST /admin/users`, `POST /admin/users/{id}/reset-password`, which now accepts an optional chosen `password`) is temporary for 72 h (config `auth.temporary_password_hours`), audited `auth.temporary_password_set` (by whom, reason, expiry; never the password) and emailed to the user, queued after commit, without the password (`TemporaryPasswordNotification`). Sign-in with it is audited (`auth.login` `meta.temporary_password`); after expiry `401 temporary_password_expired` (audited, only after the right password). While it is in force, middleware `password.changed` (prioritised before route-model binding) lets through only `GET /me` (minimal profile, empty lists), `POST /auth/password` and `POST /auth/logout`; everything else, `GET /me/summary` and `PATCH /me/preferences` included, is `403 password_change_required`. `POST /auth/password` (`PasswordChangeService`) clears the flag and expiry, revokes the other tokens, clears the sign-in lockout, refuses the same password (`422 password_unchanged`), is throttled (6/min per account) and audits `was_temporary`. Self-service reset clears the expiry too and never sets one.
- **App**: `lib/session.ts` (`homeFor`, the `password_change_required` signal); the API client signals any `403 password_change_required` and the auth provider flags the session, so the shell routes to "Choose a new password" from any screen; the screen (`app/change-password.tsx`) cannot be skipped (no back gesture, guard redirects, only "Sign out"), shows who is signed in and when the temporary password expires, words the known errors in i18n, matches the sign-in screen (logo, language and theme toggles, glass card, light/dark). Sign-in words `temporary_password_expired`. Push registration waits until the password is changed. Strings in `en.json`/`lg.json` (Luganda: English placeholders listed in `docs/luganda-review.md`).

### Tests
See the branch report: `tests/Feature/Auth/TemporaryPasswordTest.php` (Pest) and `app/tests/session.test.ts` (Vitest).

### Open
- ~~Accounts flagged with `must_change_password` before D76 have no expiry~~: resolved by D77 (migration `2026_12_23_100002`).
- ~~The expiry runs from when the temporary password was set~~: confirmed by D78.
- The admin app screens (`features/admin`) do not yet show `temporary_password_expires_at` or offer a chosen password on reset; the API accepts both.

## Branch `p1/data-model` (phase 1: data model and permissions) — ready for review

### Done
- **Roles and grants** (D19, D37, D62): `system_owner`, `it_admin`, new `church_treasurer`; grant table in `api/app/Support/Access.php`, synced so removed grants are revoked. Officers lose user management, admin screens and the audit log (N9 toggle `Access::OFFICERS_READ_AUDIT_LOG`); the IT admin sees no report content (metadata index + audited, time-limited interventions only, names masked, D69).
- **Postings for every post** (D24, D31, D38, D40, D63): district, church (treasurers), zone, unit (departments and officer offices); warnings to acknowledge instead of hard limits, "postings to fix", transfer tool, `postings:expire`.
- **Recipients** (D27, D64, D74): `form_audiences` with section routing; only recipients return, receive, review, waive and approve interventions; per-unit receipts with auto receipt on first open (D75, `CUC_AUTO_RECEIPT_ON_OPEN`, default on).
- **Reports**: church-level subject, D66 draft merge (`409 draft_conflict`, `draft.merged`), one sender (`409 already_sent`), send gate and due/reminder rules from effective-dated `reporting_policies` (D33–D35), edit window and edit requests (D26, D35, D50), treasury sign-off (D3), giving visible only per D2 with one audit per read.
- **Reminders**: every day of the policy window (or every N days / listed weekdays), waived subjects skipped.
- **Announcements**: audience kinds, inbox filtering, edit/hide/delete.
- **President's report** (D70, D72): `church_monthly` v2 quarterly from 2027-01-01 (quarter-neutral headings); v1 in `api/database/forms/history/` governs 2026; key unchanged.
- Docs: `DATABASE_SCHEMA.md`, `API_CONTRACT.md`, `RBAC_MATRIX.md` change logs; D75 in `DECISIONS.md`.

### Review fixes (2026-12-23)
- **Security**: the IT admin and system owners can no longer reach report content or giving through a delegation, an officer-assistant seat or a posting (`422 it_admin_role_conflict`, `posting_self`, `assistant_self`, `delegation_to_self`); delegations held by an admin give nothing. Delegations name the officer who asked (`requested_by`, migration `000017`), are district-only and dated. Staff list scoped to the conference. Change history and attachments follow section routing; giving reads in history, preview and attachments are audited. Treasurer claims are refused only by the pastorate. Unpublished announcements stay private. The assembled Women's Ministries export follows Seen by.
- **Rules**: office postings take `holder` only, departments `director`/`member`; overlap warnings use the posting's own dates; ending the last holder warns `post_vacant`; users and moves return their warnings and moves go through the postings rules. Weekly (per Sabbath) and annual periods; every `due_on` from the cycle `due_rule` policy. The settings screen writes policies (no silent no-op); an emptied reminder list switches reminders off (also in migration `000013`). `forms.due_rule` no longer read; builder publish syncs `filler`/`requires_sign_off`, validates `applies_from` and stores the due rule as a policy. Label tokens filled in PDF/Excel. The President's report counts only departmental reports, and in the quarterly version only the quarter's. `draft.merged` text renders. Legacy announcements to renamed roles reach them. A no-op edit is `422 no_changes`.
- **Data/performance**: memoised policy lookup (no N+1), one reminder dedupe query per sweep, eager loads for `mine()` and lists, receipt row lock, PHP backup dumper skips generated columns (dumps restore), unique keys on `form_audiences`/`reporting_policies` use generated non-null keys, phase 1 migrations no longer read app code (frozen constants and `database/data/p1/form_routing.2026-12-22.json`), dead relations and support-window comments removed.
- `league/commonmark` 2.11.1 (`composer audit` clean).
- Tests after the review fixes: Pest **346 passed** (1852 assertions, 1469 s) on `cuc_v3_testing`; new `tests/Feature/Phase1ReviewFixesTest.php` (26) and `Phase1CoverageTest.php` (18, the DESIGN 10.3 gaps of review F15: grant table for every role, district_monthly section routing, Edited footer, zero-hour window and snapshot, the other sender after `already_sent`, station director). `composer audit`: no advisories.

### Lead follow-ups (2026-12-23)
- **Security**: `POST /admin/users` no longer assigns `officer_assistant` or `delegated_user` (seats only through `/admin/assistants` and `/admin/delegations`; update and posting take no role). The `officer_assistant` role fails closed: with no live `officer_assistants` row (never seated, or revoked) it grants nothing; grants from the user's other roles are unaffected.
- Edit history (DESIGN 6.2): an edit also writes one `submission_changes` row per recalculated, defaulted or derived path whose value changed, in the same revision; section and giving rules apply to them.
- `%`, `_` and `\` in `/staff` and `/admin/users` search are literal (escaped). The automatic receipt on open is skipped quietly when the report is returned under the lock (the GET still answers). The PHP dumper skips only real generated columns (`STORED|VIRTUAL|PERSISTENT GENERATED`, not `DEFAULT_GENERATED`). A granted delegation notifies the officer in `requested_by` (`delegation_granted`, audited in `delegation.create` `notified`, D67). Overview and profile user counts are the caller's conference only.
- **Approved by the Lead** (2026-12-23): (a) `weekly` and `annual` cycles in the definition schema, `POST /design/forms` and the builder validation (D59, D32/D39); `GET /forms?grouped=1` adds weekly/annual groups only when used. (b) F10 split: the quarter window for the quarterly `church_monthly` version only; v1 2026 keeps the calendar-year window (test added). (c) D31 warnings on users/create and users/posting stay returned for information (no 409).
- App follow-ups (owned by the frontend): drop `officer_assistant` from the create-user role picker in `app/src/app/(app)/admin/users.tsx` (keep it as a list filter); `weekly`/`annual` in `app/src/app/(app)/forms/index.tsx` `CYCLES` and in `periodShort`/`periodLabelKey` of `app/src/app/(app)/reports/index.tsx`; the `delegation_granted` notification type; `submission_changes` rows for derived paths in the history view. The TS form engine does not validate `cycle`, so no engine change is needed.
- Tests: Pest **361 passed** (1932 assertions, 1519 s) on `cuc_v3_testing`; new `tests/Feature/Phase1LeadFixesTest.php` (15); `Phase1Test` edit test now expects the named path and its total (`a.a1`, `a.a4`); `TestCase::makeUser("officer_assistant")` seats the assistant like `/admin/assistants`. Pint clean on touched files; `composer audit`: no advisories.

### Tests
Pest **302 passed** (1626 assertions, 1016 s) on `cuc_v3_testing` with `php artisan test --compact`; new `tests/Feature/Phase1Test.php` (25) and `Phase1RulesTest.php` (7); older tests updated to the phase 1 rules (IT admin instead of officers for admin routes, recipients only for return/receive, policy reminder window, Q4 2026 vs Q1 2027 send rule). `phpunit.xml` sets `memory_limit` 512M (the full run passed 128M late in the Excel exports). Pint clean on touched files; `tools/verify_forms.py`: 657 checked, 51 excepted, 0 problems. `composer audit`: 1 new medium advisory, `league/commonmark` < 2.11.1 (published 2026-12-22, not from this branch); fix with `composer update league/commonmark` in its own commit.

### Open
- Review follow-ups for the Lead: (1), (2) and (4) approved and done (see Lead follow-ups). (3) SEC-2: an officer confirming an assistant seat (DESIGN 1.3) is not built; the IT admin can no longer take the seat.
- App follow-ups from the review fixes: `POST /admin/delegations` now needs `requested_by` (an officer), `scope_type: district` and `expires_on`; the settings screen's reminder lists hold one value each and edit the monthly/quarterly/biannual policies from the next period; `warnings` on users, user posting and posting end; `422 no_changes` on edits.
- Not run on `cuc_v3`: migration 1 deletes permission rows and migration 7 drops a unique index; run `php artisan migrate` on deploy after a backup.
- Frontend (`app/`) follow-ups: renamed permissions and roles, removed support-access and reopen, officers lose admin screens, new endpoints (edits, edit requests, sign-off, interventions, postings, policies, audiences, treasurer registrations, staff).
- `womens_ministries_q` v2 (district level) definition; prefill from other reports and camp-meeting running totals (p4/p5).
- Luganda for the new strings.
- Lead approvals: church_monthly v2 JSON and history file, `tools/verify_forms_exceptions.json` edit, new definition keys (`personal_data`, `member_name`, `applies_from`, `filler`, `requires_sign_off`, tokens `{qs}`/`{qe}`).

### Frontend adaptation to phase 1 (app/)
- Permission names, `it_admin`/`system_owner`/`church_treasurer` roles, removed `reports.reopen`, `/admin/support-access` and reopen action; Admin nav and screens guarded by the IT admin permissions (officers keep `targets.manage`, announcements and reminders through their own screens).
- Report detail uses `submission.can.{return,receive}` (falls back to permissions) and lists per-unit `receipts`.
- `409 draft_conflict` on draft save: a per-field "theirs or mine" dialog (`features/forms/ConflictModal.tsx`); the choice is re-sent with `resolved_paths` and a fresh `base_version`.
- `409 posting_warnings` on zone-leader assignment: warnings dialog, then re-sent with `acknowledge_warnings`.
- Gaps (later phases): screens for edits, edit requests, sign-off, interventions, postings, policies, audiences, treasurer registrations, staff list; the `review` action; creating a `church_treasurer` in the user form; `all_postings` and `recipient_forms` are not read yet; `draft.merged` notifications show as plain notifications; posting_warnings is not handled on the registration approve or users/posting screens (approve no longer refuses). Offline queue replay does not handle `draft_conflict` (the conflict dialog appears on the next online save). Luganda for new strings is English placeholder (see `docs/luganda-review.md`).

## Branch `p1/exports-and-defects` (stacked on PR #4) — ready for review

### Done
- **D53**: LATE removed from the PDF, single-report Excel and list Excel; list "Status" column shows draft/submitted/returned/received only. Test guards it. In-app status unchanged.
- **D25/D61**: posting position `associate_pastor` everywhere; legacy `associate` input normalised; migration `2026_12_21_000001` converts existing rows (runs on deploy via `post-deploy.sh`).
- **D61**: submit confirmation text and `notifySubmitted` docblock corrected; user guide no longer says officers reopen; **forgot/reset password by email** (API + screens), no SMS, no account enumeration (1 s timebox), throttled, tokens revoked on reset, audited.
- **Fill rights**: only an active `district_pastor`/`associate_pastor` posting (or a delegation) fills a district report; zone-level forms unchanged (D38).
- **Security (D55)**: Laravel 12.77, Guzzle 7.19, Symfony 7.4.27 and others updated; `composer audit` clean (27 advisories before). dompdf, excel and web-push pinned to caret ranges. Optional `TRUSTED_PROXIES` setting. Scheduled `auth:clear-resets` and failed-job pruning.
- Independent review: approve with nits; all nits fixed.

### Tests
Pest 270 passed (1394 assertions); `tsc` clean; Vitest 98 passed; lint 0 errors (2 old warnings); `composer audit` clean; `npm audit --omit=dev`: 6 moderate in `minimatch` via Expo's build tooling (`@expo/fingerprint`), fix needs a breaking Expo change — waiting for an Expo patch release.

### Open
- After deploying, check whether the host is behind a proxy (see `deploy/.env.production.example`, `TRUSTED_PROXIES`).
- Luganda for the new strings (`docs/luganda-review.md`, "Needs translation").
- 11 older API files fail Pint formatting at HEAD; format them in a separate tidy-up commit.

## Setup + phase 0 (branch `setup/team-and-p0`) — waiting for the owner's review

### Done
- **Team setup**: `.claude/agents/frontend-engineer.md` (Sonnet), `backend-engineer.md` (Opus), `technical-reviewer.md` (Opus, read-only); `.claude/settings.json` sets the main session to Opus. `CLAUDE.md`, `DEVELOPMENT_RULES.md` (ownership map), `PROJECT_REQUIREMENTS.md`, `SYSTEM_ARCHITECTURE.md`, `DATABASE_SCHEMA.md`, `API_CONTRACT.md` (moved from `docs/api.md`), `RBAC_MATRIX.md`.
- **Decisions**: `DECISIONS.md` with D1–D51 from the brief and D52–D56 from the owner's message (Pastoral evaluation form, no "late" on prints/exports, PRs in the owner's name, quality bar, Health forms arrived).
- **Phase 0 orientation**: `docs/p0/FINDINGS.md` (facts confirmed/changed/wrong, hard-coded CUC values, technical debt, where "LATE" appears in exports).
- **Paper forms**: originals moved from `source-docs/` to `docs/paper-forms/` (Health set in `health/`, treasury photos in `treasury/`); the Pastoral Performance Evaluation form added; `docs/paper-forms/INVENTORY.md` transcribes 21 sources with mapping, D44 page-layout table, 82 D9 corrections and 70 open questions (P1–P70).
- **Design references**: `docs/design-references/` (two dashboards, one form builder) with notes.
- **Clean-up**: removed tracked `tmp-shots/` (13 MB of probe screenshots); emptied `BUILD_REPORT.md` removed and its earlier content kept in `docs/history/`.

### Baseline test results (21 December 2026, before any feature change)
| Suite | Result |
|---|---|
| `npx tsc --noEmit` (app) | Pass, 0 errors |
| `npx vitest run` (app) | 5 files, 98 tests passed |
| `npx expo lint` (app) | 0 errors, 2 warnings (`app/src/i18n/index.ts:16,29`, `import/no-named-as-default-member`) |
| Pest (api) | 249 passed, **3 failed** (1210 assertions, 1367 s). Pre-existing: this branch changes no `api/` code. Identified: `Forms/FormSeederTest.php:8` expects 13 definitions, 14 exist (`monthly_financial` added later, stale test); `WorkflowScopeTest.php:292` a zone leader may save another district's report (expected 403, got 200: a real fill-rights bug or a stale expectation, to settle in phase 1). The third failure's name was cut from the captured log; it is re-run in the first phase 1 task. |

### Next (after the owner approves the setup)
1. D53: remove LATE from PDF, Excel and list exports; add a regression test. Keep in-app status.
2. Known defects (Q16): `associate` → `associate_pastor` (D25), user-guide reopen claim, submit notification text, forgot-password route.
3. Phase 1 (data model and permissions) once its questions are answered.
4. Pastoral Performance Evaluation and Health forms as definitions once P1–P6 and P37–P44, P69–P70 are answered (phase 4 schema v2 needed for paper layout).

### Open questions waiting for the owner
P1–P70 in `docs/paper-forms/INVENTORY.md`; Q-numbers in `docs/AGENT_PROMPT.md` ("Open questions"); the phase 0 "Ask first" items (Q14 library, Q15 annual, Q16 defects).
