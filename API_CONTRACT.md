# API contract

The agreed contract between `api/` and `app/`. The backend engineer documents every change here **before** implementing it; the frontend uses only what is written here. Base URL `/api/v1`, Sanctum bearer tokens.

## Change log

| Date | Phase | Endpoint | Change | D-numbers |
|---|---|---|---|---|
| 2026-12-28 | p9 | `POST /auth/login`, `POST /auth/second-step`, `POST /auth/second-step/email`, `GET /me`, `/me/second-step/*`, `/me/sessions*`, `POST /auth/logout`, every other signed-in route, push payloads | Phase 9 part 2, the security core, built (see "Phase 9", "Sign-in"). Settled with the Lead while building: `resend_after` is whole seconds; the second step's errors keep the usual envelope with `attempts_left` and `locked_until` in `details` (exact shapes in "Error shapes of the second step"); a pending account is never asked to enrol; every push payload's `data` names its notification `type`. | D46, L238, L239, L240 |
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
| 2026-12-23 | p2 | `GET /config`, `GET /i18n/{locale}`, `GET/PUT /admin/settings`, `POST/DELETE /admin/settings/logo`, `GET/PUT /admin/translations`, `GET /forms/{key}`, `GET /submissions/{id}`, PDF/Excel exports, `GET /forms/{key}/periods/{period}/assembled.(pdf\|xlsx)`, `GET /dashboard`, `GET /admin/churches/import/template`, backups | Phase 2A (see "Phase 2A: settings, configuration and translations"): new public `GET /config` and `GET /i18n/{locale}`; the settings registry on `GET/PUT /admin/settings` (new `groups`, `PUT {values}`; the old `settings` object and shortcut fields stay); logo PNG/JPEG/WebP only (SVG refused); translations admin; form-label overlays on the form, the report and its prints (`?locale=`); the assembled export follows the `exports.assembled_forms` setting; dashboard money unit is the conference currency and "this year" is the fiscal year; reference prefix, backup file prefix and import template from settings and data. No field removed. | D6, D29, D33, D43, D46, D80, D81, D82, L2–L13, L16 |
| 2026-12-24 | p2 | `GET/PUT /admin/settings`, `POST /admin/settings/logo`, `GET /submissions/{id}/xlsx`, assembled and list `.xlsx`, `GET /districts/{id}/quarter`, weekly periods, `GET /dashboard` | Phase 2A review fixes: `dashboard.figures` and `exports.assembled_forms` options carry the eligible sources (L55); a figure reads a scalar field where the metric has no row and a table column from its totals row, a column without totals is refused; week-start transition weeks (8 or 6 days, no gap or overlap) with `applies_from` = their first day; next-period audit meta `pending_cancelled` / `pending_replaced`; the filled reference prefix is at most 32 characters; logo at most 2000 × 2000 px, SVG logos cleared by data step; Excel cells never become formulas; the quarter tab's missing months follow `send_gate_monthly_forms`. No field removed. | D53, D81, D82, L7, L55 |
| 2026-12-24 | p2 | new `/admin/structure/*`, new `PUT /districts/{id}`; changed `GET/POST/PUT /churches`, `POST /admin/churches/import`, `GET /directory/registration`, `GET /directory/org`, `GET /i18n/en`, `GET/PUT /admin/translations` (`term`), `GET /admin/postings/to-fix`, every list of churches of a district or districts of a zone for a period | Phase 2B (see "Phase 2B: structure"): the IT admin's structure console (zones and stations, districts, churches, types: create, edit, move from a date with a preview, retire, restore, tree, history); dated placements decide which churches and districts a period lists; church and district types are a list (`church_type.<key>`, `district_type.<key>` terms); church `active` and district `status` are now derived from `retired_on` (still sent, same values). No field removed. | D29, D31, D38, D42, L17–L22, L62–L73 |
| 2026-12-24 | p2 | `GET/POST/PUT /churches`, `/admin/structure/*` church objects, move previews, `POST /admin/structure/*/{id}/retire`, `.../restore`, `POST /admin/structure/types`, `POST /admin/churches/import`, `POST /forms/{key}/periods/{period}/draft`, `GET /my/forms`, `GET /me/summary`, `POST /admin/postings` (and transfer, user and org forms), `GET /admin/postings/to-fix`, `structure:apply-moves` | Phase 2B review fixes (see "Phase 2B: structure", decisions L81–L86): church `contact_*` null for people who neither maintain nor oversee the church (L81); previews refuse `church_name_taken` / `district_name_taken`; renames checked against pending moves; a parent retiring later is `parent_retired` for create, move and restore; `already_retired` only when retired on or before the date (an item retired from a later date may be retired earlier); `PUT /churches` all or nothing; import dry run refuses what the commit refuses (`error_codes` per row); church type key `congregations` reserved; `church_count.<type key>` for every church type and `congregations` = every listed church (L82); new drafts, postings and My Forms rows refused or left out for retired structure (`422 subject_retired`, `422 item_retired`, to-fix code `post_retired`, L83); My Forms and the summary find reports by subject; apply-moves hourly in each conference's time (L84); restoring an item whose retirement is still to come cancels it (`<kind>.retire_cancelled`, L86); move targets and parents offered by the app exclude any item with a `retired_on` (L85). No field removed. | D2, D29, D80, L17–L22, L62–L73, L81–L86 |
| 2026-12-24 | p4 | `GET /forms/{key}`, `GET /submissions/{id}`, `POST /submissions/{id}/preview`, submit, `GET/PUT /design/forms/{key}[/draft]`; planned `GET /submissions/{id}/paper`, `GET /verify/{token}` | Phase 4 stage B1 (see "Phase 4"): every definition is returned as schema v2 (`schema_version`, `entry_mode` instead of `scope_switch`, section `letter`, `visible_to`/`assigned_role`/`print.template` removed, `label_source`/`system_count` under `_notes`, `choice` is `single_choice`); new types `month`, `rating`, `checkbox_group`, `static_text`; `visible_if`; new violations `invalid_option`, `invalid_month`, `invalid_rating` (errors) and `zero_not_allowed` (warning) with `code` and `path`; builder issues carry `code`. Planned shapes for the paper model and verification. | D3, D9, D13, D22, D30, D45, D53, D71, L106–L112 |
| 2026-12-24 | p4 | `GET /forms/{key}`, `GET /submissions/{id}`, `GET /forms/{key}/periods/{period}/assembled.(pdf\|xlsx)`, `GET /my/forms`, `GET /districts/{id}/quarter`, `GET /submissions` (roster), `GET /dashboard`, `POST /admin/reminders`, `GET/PUT /admin/settings` (`exports.assembled_forms`) | Phase 4 stage B2 (see "Stage B2"): the 14 definitions republished as schema v2 (no answer key changed); `sign_off` sections on five forms, always shown with the rest of a report; Women's Ministries per district from the first quarter after publishing (L118), its zone quarters unchanged; the assembled export adds up a zone's districts and takes `?zone=` (the zone summary); period lists and counts follow the subject level of the period's version. No field removed. | D3, D36, D44, D45, D65, L108, L113, L114, L118 |
| 2026-12-24 | p4 | new `GET /submissions/{id}/paper`, `GET /verify/{token}`, `GET /submissions/{id}/suggestions`; changed `GET /submissions/{id}/pdf`, `GET /submissions/{id}/xlsx`, `GET /forms/{key}/periods/{period}/assembled.(pdf\|xlsx)`, reference numbers | Phase 4 stage B3 (see "Stage B3"): the paper model is built and is what the PDF and Excel draw (table headers repeat on every page, the paper's own columns, dotted rows, sign-off blocks instead of the generic signature block, A4 in the form's orientation, the verify link in the footer); Excel laid out like the paper (merged group headers, totals, widths, money `#,##0` with the currency code, frozen and repeated header, values only). **Contract changes against the planned shapes:** an `edit` revision is a sent version too (it gets its own verify code and is a valid `revision`); additive keys `locale`, `block` and `caption` on section blocks, `money` on table columns, `num` and `money` on numeric cells and line items; a dotted row of a numbered table may carry its row number in the `_no` cell; the assembled export is the same model with `submission.status = "assembled"`. Reference numbers come from a per-conference, per-year counter (format unchanged). | D3, D9, D13, D30, D53, D72, L109, L111, L112, L113 |
| 2026-12-24 | p4 | `GET /submissions/{id}/paper`, `GET /verify/{token}`, `GET /submissions/{id}/pdf`, `GET /submissions/{id}/xlsx`, `GET /submissions/{id}/suggestions`, `GET /forms/{key}`, `GET /submissions/{id}`, save, preview, submit | Phase 4 review fixes (see "Phase 4 review fixes"): stored versions published before v2 keep running (structural check only); `auto` fields print their `source`; percents print rounded with "%" (`percent`, `decimals` on the cell); a checkbox group prints every box (`ticks`); the form's own instructions and footnote print as `note` blocks with `section: null` and `role`; an unnumbered row's No. cell is an empty `value` cell; a stored `_totals` never prints as a row; `print_as: "row"` sections print as a one-row table; saved titles lose a duplicated section letter; suggestions apply the source's section cut, visible_if and the giving audit; ten definitions republished (D9 spellings, sign-off in place of typed names). | D2, D3, D9, D27, D30, D44, D45, L107, L109, L113 |
| 2026-12-24 | p4 | `GET /submissions/{id}/paper`, `GET /verify/{token}`, `GET /submissions/{id}`, `GET /submissions/{id}/pdf`, `GET /submissions/{id}/xlsx`, save, preview, submit | Lead decisions L120–L132 (see "Phase 4 Lead decisions round"): the paper model gains `qr: {url, svg} \| null` (the D13 QR code, chillerlan/php-qrcode, D86), the PDF draws it in the footer of every page and the printed verify link is `FRONTEND_URL/verify/{token}`; `page.margins_mm.bottom` is at least 18; `GET /submissions/{id}` gains `received_by: {id, name} \| null`; `visible_if` and the formula language read the text "0" as truthy and a list-valued field as its list; hidden items count as blank in calculations; stewardship_q, development_h and womens_ministries_q republished (sign-off and labels). | D3, D13, D45, D86, L121–L125, L127–L129, L132 |
| 2026-12-25 | p4 | `GET /submissions/{id}/paper`, `GET /verify/{token}`, `GET /submissions/{id}/pdf`, `PUT /submissions/{id}` (save), draft creation | Phase 4 review round 2 (see "Phase 4 review round 2"): a table block may carry `font_pt` (it prints smaller, at least 8 pt, when its figures do not fit across the page or its header is taller than a third of the page) and `repeat_header: false` (a header too tall to share a page with its first rows prints once); the room a wrapping header gets is shared by shortfall or evenly, whichever header is shorter; a sign-off `pastor` entry with no recorded confirmation prints the district pastor or associate who sent the version; a read-only field with a `prefill` (the register's church counts) is the server's: a save never takes the client's value, keeps the stored one and fills it again when it is blank. No field removed. | D3, D24, D44, L82, L124, L129 |
| 2026-12-25 | p4 | `GET /submissions/{id}` and every answer that returns the full submission (draft creation, save, submit, return, received, review, edit, sign-off); `GET /submissions/{id}/paper`, `GET /verify/{token}`, `GET /submissions/{id}/pdf` | Phase 4 round 3 (see "Phase 4 round 3"): the submission adds `auto_values` {"<section>.<field>": text}, the server values of the `auto` fields with a `source`, as the print shows them (L135); every block of a church sheet of a `blocks` section (stewardship_q) may carry `font_pt` and `line_pt`, chosen so the church prints on one page (D9, D44); a sign-off never starts a page alone; a grid row label the definition gives no width takes the room the figures leave (fitted column weights). No field removed. | D9, D44, L129, L135 |
| 2026-12-26 | p5 | new `POST /form-reviews/{versionId}/paper-preview`; changed `POST /design/forms/{key}/home-preview`, `GET /form-reviews/{versionId}`, `POST …/submit-review`, `POST …/publish`, `POST /form-requests/{id}/files`, `PUT /submissions/{id}` (offline merge) | Phase 5 review fixes (P5R-01 to P5R-18, see "Phase 5 review fixes" below): the builder's Home preview always draws the sample (the IT admin never reads report figures, D19); the owner's review gets its paper preview and shows the version as last submitted while it is back in draft; an approval counts only in its own review round, and a current-period approval given in an earlier period is stale; a linked request of another unit than the owner is refused; scans are stored with the extension of their type, at most 20 stored copies a request, 20 uploads a minute (`429`); an offline giving answer with no place in the new version is kept in an `offline_merge` revision copy; request status changes are audited as `form_request.status`. No field removed. | D2, D4, D19, D27, D45, L148 |
| 2026-12-25 | p5 | new `/design/forms/{key}/duplicate`, `…/submit-review`, `…/withdraw-review`, `…/impact`, `…/retire`, `…/unretire`, `…/export`, `…/paper-preview`, `…/home-preview`, `…/home-stats`, `POST /design/forms/import`, `/design/requests*`, `/form-requests*`, `/form-reviews*`; changed `GET/POST /design/forms`, `GET /design/forms/{key}`, `PUT …/draft`, `POST …/publish`, `DELETE …/draft`, `PUT /admin/forms/{key}/audiences`, `GET /dashboard`, `GET /forms`, `GET /forms/{key}`, `GET /my/forms`, draft creation, `PUT /submissions/{id}`, the submission payload | Phase 5 contract, planned (see "Phase 5"): version states draft, in review and published, with the owner's approval bound to the checksum before every publish; drafts save on the structural checks and return every issue with `severity` and `meta`; form requests with paper scans; retirement with "open" and "readable" lists (`422 form_retired`); D45 move of open drafts with the owner's choice and the impact counts; ticks only with an owner request or a staged approval; duplicate, export and import with a canonical-JSON checksum; the paper preview; Home statistics and `home_stats` on the department dashboard; audit before and after. Correction: publish takes no body and `applies_from` comes from the draft definition (L152; the Phase 1 note said `{applies_from?}`). No field removed. | D2, D4, D19, D24, D27, D40, D41, D43, D45, D51, L141–L159 |
| 2026-12-27 | p5 | `POST /design/forms/{key}/submit-review`, `POST …/publish`, `PUT …/draft` (`issues`), `POST /design/forms/import` (`issues`), `GET /forms`, `GET /forms/youth_q` and every youth_q report | Phase 5 finish (see "Phase 5 finish"): submit-review and publish refuse a draft that keeps elements of a published giving section in a section without `personal_data: "giving"` (`422 definition_invalid` with `giving_marker_removed` issues at `sections[i].personal_data`, `meta: {keys}`; the save's `issues` show it first; FormSeeder refuses such a file); `GET /forms` rows add `department_key`; youth_q republished for D87: item 3 is the membership matrix (`letter: "3"`), item 4 (`letter: "4"`) asks `a_services.a4a` and `a_services.a4b` (services held) and the matrix `a_persons` (rows `adventurers`, `pathfinders`, `ambassadors`, `mg_syl`, named apart from item 3's rows because matrix row keys are form-wide; columns `invested`, `inducted`, with totals), with six warning checks. Removed: youth_q `a.a4_held` and `a.a4_persons` (reports already filled keep them on their version, D45). | D2, D45, D87, L164 |
| 2026-12-27 | p6 | `GET /districts/{id}/quarter`, `GET /churches`, `GET /me`, `GET /me/summary`, `GET /my/forms`, `GET /dashboard`, `GET /submissions` (list, grouped, roster), `GET /submissions/{id}` and every full payload, new `GET /sign-offs/pending`, `PUT /submissions/{id}`, `POST /submissions/{id}/edits`, submit, `POST /forms/{key}/periods/{period}/draft`, `GET/PUT /admin/settings` (`dashboard.figures`) | Phase 6 contract (see "Phase 6"): the quarter tab and `?district=` on the churches list are scoped to what the caller may see (F1, F3); zones carry `type` on `/me` and the dashboard context; `reports_due` and `submitted_ytd` fixed (F2); My Forms lists the current period and every earlier unsent report up to 4 back and adds `department`, `days_left`, `send_open`, `send_opens_on`, `quarter_end`, `period.ends_on`, `period.cycle` (`include_past` is now 5 periods); the dashboard takes `month`, `range` (and `range_<kpi>`), `trend_range`, renames the KPI keys `baptisms_ytd` → `baptisms` and `tithe_received_quarter` → `tithe`, adds `reports_submitted`, `{range, from, to, as_of, source_cycle, label_key}` on each KPI, `missing` only past due with `not_due` apart and `by_department` in the submission status, the zone view's `tithe_by_district`, `membership_by_district`, `district_status`, and `extra` (L168) with 16 new figure sources; list rows add `edit_window_ends_at`, `can {edit, request_edit}`, `edit_request`, `sent`, `filled_by`, `department.kind`, filters `month` and `department`; full payloads add `edit_request`, `filled_by`, `church_rows`; the sign-off pending list and the `sign_off_waiting` notification; church rows of `row_statuses` forms are derived on save; a station director fills nothing. After the app review (L182–L186): `POST /submissions/{id}/edits` takes `dry_run`; `422 warnings_unacknowledged` details list every warning; list rows add `period.starts_on`, `period.ends_on`; `status` takes a comma list; `?year=` adds `meta.months`; `edit_request.status` is `pending|granted|refused`; My Forms items add `subject`; one church row rule, with tables that have no required column. Then (L190, L191): "not applicable" marks are stored (`submissions.na_flags`, migration `2026_12_27_600002`), returned as `na_flags` on every full payload, counted at save, send, edit and version move, editable on `POST /submissions/{id}/edits` (with `na_flags.<key>` changes) and printed "N/A"; edits take `warning_notes`; `GET /submissions?district=` takes a comma list and answers `403` for a district outside the caller's view (it answered an empty list); a KPI card without `range_<kpi>` follows `range` (confirmed). Removed: nothing (two KPI keys renamed). | D2, D3, D9, D24, D26, D35, D37, D38, D53, D64, D65, D81, D82, L168–L178, L182–L186, L190, L191 |
| 2026-12-27 | p6 | `PUT /submissions/{id}`, `POST /submissions/{id}/edits` (and `dry_run`), submit, `POST /districts/{id}/church-grid/submit`, every action that returns the report, `GET /submissions/{id}/changes`, `GET /submissions` (list, roster, `month`), `GET /submissions/export.xlsx`, `GET /my/forms`, `GET /dashboard` (`district_status`), `GET/PUT /admin/settings`, every `403` | Phase 6 API fixes (L192 to L194, see "Phase 6 API fixes"): N/A marks change only through `na_flags.<key>` paths, and a marked field has no value; edits and the dry run take `base_version` (`409 edit_conflict`); the dry run's `errors`/`warnings` have the Preview violation shape and keep to the sections the editor sees, its derived `changes` carry `derived: true`; `warning_notes` validated on every send and edit; members' giving in an action's answer is audited; every `403` uses the error envelope (`forbidden`); `dashboard.figures` options are one shared field list (changed shape); `can.request_edit` false while a request is pending; `GET /submissions/{id}/changes` rows add `version`; roster `not_due`; My Forms lists every period still owed from the last 12 months; `calendar.fiscal_year_start_month` takes 1, 4, 7 or 10; one church row rule with completeness. Removed: nothing. Changed shapes: `dashboard.figures` options, the dry run's `errors`/`warnings` items, edits with empty `changed_paths`. | D2, D3, D9, D24, D30, D37, D53, D82, L187, L192, L193, L194 |
| 2026-12-27 | p6 | `PUT /submissions/{id}` (`na_flags`, `409 draft_conflict`), `POST /submissions/{id}/edits` (and `dry_run`), submit, `GET /submissions` (list, grouped, `year`), `GET /submissions/export.xlsx` (`year`), `GET /forms/{key}` (periods' `open`), every `403` outside `/api/` | Phase 6 review fixes (L196, see "Phase 6 review fixes"): inside a `blocks` section a mark is only `<section>.<block>.<field>` (a bare key there is ignored); a mark's value must be true or false (`422 validation_failed`, field `na_flags.<key>`); a mark and a typed value on one field are a `409 draft_conflict` (new entry keys `value_path`, `value`); members' giving in a draft conflict is audited for D2 and masked for anyone else; the dry run adds `hidden` (counts in sections the caller may not see) and a hidden warning the latest version already had carries over, a new one refuses the edit (new `422 hidden_problems`); `edit_conflict` paths of older edits are exact; `year` alone filters by the year the period ends; the send drops a marked field's value; a period's `open` uses the conference's today; the `403` envelope applies only under `/api/`. New index `audit_logs_read_dedupe_index` (migration `2026_12_27_600003`). Removed: nothing. Changed shapes: the dry run (adds `hidden`), `draft_conflict` entries (may add `value_path`, `value`). | D2, D9, D24, D51, D55, D66, L187, L193, L196 |
| 2026-12-27 | p7 | `GET /submissions` (list, grouped, `export.xlsx`), new `GET /submissions/roster`, new `GET /forms/{key}/periods/{period}/compiled` (and `.pdf`, `.xlsx`), `GET /forms/{key}/periods/{period}/assembled.(pdf\|xlsx)`, `GET /reports/church-figures`, `GET /dashboard`, `GET/PUT /admin/settings`, `PUT /design/forms/{key}/home-stats`, `POST …/home-preview`, `GET/POST/PUT/DELETE /admin/announcements*`, `GET /announcements`, `GET /notifications`, `GET /my/forms`, every read of one report | Phase 7 contract (see "Phase 7"): viewers never see drafts (a draft only through fill rights, L199); `unit=mine` and `quarter=YYYY-Qn` filters; zone nodes add `type`; the grouped answer adds `meta.truncated` (G8); the one-form roster's districts add `can.church_figures` (G7); the roster across forms (L199); one compiling engine for the zone summary and the Union report on screen, PDF and Excel with a Districts sheet, sent reports only and never a giving section (L197), and `assembled` becomes its alias; church figures need each figure's form (G10); giving never in metrics or figure sources (G9, migration `2026_12_27_700001`); the department Home's `empty`, `latest`, `context.views`, `scope=department` and figures only from visible forms (L198); the Home statistics' `ratio` kind with `denominator_key` and matrix cells, shared vectors `tests/home-stats-vectors.json`, seeded statistics; announcements by policy with permission `announcements.moderate`, own Sent list, `audience_kind` only, attachment details, edit, hide, unhide and delete with notifications that follow (G1 to G5, L200); My Forms' bound for a version with no `applies_from` (L201). Removed: the setting `exports.assembled_forms`; the old `audience` JSON on `POST /admin/announcements`. Changed shapes: `GET /admin/announcements` (`{data, meta}` of `AdminAnnouncement`), the department view's `kpis` (may omit cards), `submission_status` of the department view (owned and received forms), the church figures (`hidden`, null columns), the assembled sheet. | D2, D7, D23, D27, D36, D38, D40, D41, D52, D53, D64, D65, D68, D74, D87, L197–L201 |
| 2026-12-28 | p7 | `GET /reports/districts`, `GET /districts/{id}/overview`, `GET /districts/{id}/quarter`, `GET /districts/{id}/church-grid`, `GET /districts/{id}/churches/{church}/monthly` | A draft the caller may not fill is no report on the district screens: `not_started`, counted as missing, no submission id, raw status, values or row status; a church's row is `403`. Fillers (the district's pastors and associates, a fill delegate) unchanged; sent and returned reports unchanged. | D7, L199, L202 |
| 2026-12-28 | p7 | new `GET /announcements/{id}` | One announcement in the inbox item's shape: its audience while published and not hidden, its author and `announcements.moderate` in any state; anyone else, a deleted one and another conference's id `404`. Marks nothing read, not audited. | D40, L200, L203 |
| 2026-12-28 | p7 | `GET /me` (and the `user` of `POST /auth/login`, `PATCH /me/preferences`), `GET /admin/settings` | `user.views`, the dashboard's `context.views` rule (L204); the empty `exports` settings group is dropped. | L198, L204 |
| 2026-12-28 | p7 | every signed-in route (a failed sign-in by token), `POST /admin/users/{id}/deactivate`, `POST /registrations/{id}/reject`, `POST /treasurer-registrations/{id}/reject` | A token deleted with its account answers `401 account_deactivated` or `account_rejected`; every other `401` unchanged. New table `revoked_tokens` (migration `2026_12_28_700006`), pruned daily after 180 days. | L205, L207 |
| 2026-12-28 | p7 | `PUT /submissions/{id}`, `PATCH /districts/{id}/churches/{church}/monthly` | A save on a sent report answers `422 report_sent` (was a bare `422` with a message); its changes go through `POST /submissions/{id}/edits`, carrying the `base_version` of the report as the person reviewed it. No field removed. | D66, L209 |
| 2026-12-28 | p7 | `GET /forms/{key}/periods/{period}/compiled` (and `.pdf`, `.xlsx`, `assembled.*`), `GET /submissions/{id}/paper` (and its PDF and Excel), `PUT /submissions/{id}`, `PATCH /districts/{id}/churches/{church}/monthly`, `GET /dashboard`, `GET /submissions/roster`, `/admin/announcements/{id}*`, `POST /admin/announcements`, `GET /announcements`, `GET /announcements/{id}/attachment`, `GET /reports/church-figures`, `GET /me` | Phase 7 API review fixes (see "Phase 7 API review fixes"): only active blocks count and print; a save re-checked after the lock (`422 report_sent`); compiled reports drop declaration, signature, sign-off and office-use sections, compute a matrix's missing totals and do not trim the sums again; `empty` only with no owned or received form; one meaning of "open"; `404` for another author's announcement; attachments for the author and moderators in any state; rate limits (`429`) on compiled files and announcement uploads; church figures with no sources answer an empty list; `app_notifications` scoped by conference. No field removed. | D2, D3, D23, D52, L201, L210, L211 |
| 2026-12-28 | p7 | `GET /announcements/{id}` | Adds `state`: `draft`, `published` or `hidden`; its audience only ever gets `published`, the author and `announcements.moderate` the real state (L212.4). Additive. | L203, L212 |
| 2026-12-28 | p7 | `GET /my/forms`, `GET /dashboard`, `GET /submissions/roster` (across forms), `GET /search`, `GET /districts/{id}/quarter`, the structure answers that list reports, `PUT /design/forms/{key}/draft`, `POST /design/forms/{key}/submit-review`, `POST /design/forms/{key}/publish`, `POST /design/forms/{key}/duplicate`, `POST /design/forms/import`, `PUT /admin/announcements/{id}` | After the real-API check (see "Phase 7 after the real-API check"): a form's listing name `display_name` beside every `title` and `form_title` that lists a form (additive); a display name lists one form only (`422 display_name_taken`; a duplicate leaves the copied display name out; an import drops a taken one with a warning, L213.1); the announcement edit answers the full `AdminAnnouncement`, the Sent row's object (L213.6); the Home's server time is kept under a budget, no shape change (L213.5). | D9, L213 |
| 2026-12-28 | p7 | `GET /form-reviews`, `GET /form-reviews/{versionId}`, every builder answer with a `Summary` or a `Request`, `GET /form-requests`, `GET /design/requests`, `GET /admin/report-index`, `GET /interventions` (and the intervention answers), `GET /interventions/{id}/report`, `GET /admin/edit-requests`, the notification texts | A form object carries `display_name` beside `name` (additive); notification titles and bodies name a form by its display name, falling back to its title; the paper, its PDF and Excel and the QR verification keep the paper title (see "Phase 7 closing the L213 round"). | D9, D30, L214 |
| 2026-12-28 | p7 | `GET /my/forms` | After the second real-API check (see "Phase 7 after the second real-API check"): each item adds `answers_version`, null with no report (L220.2). Additive. | L219, L220 |
| 2026-12-28 | p7 | `PUT /design/forms/{key}/draft`, `POST /design/forms/{key}/submit-review`, `POST /design/forms/{key}/publish`, `POST /design/forms/import`, `GET/PUT /admin/settings` (new `reporting.starts_on`), `GET /dashboard`, `GET /submissions/roster` (across forms), `GET /reports/districts`, `GET /districts/{id}/quarter`, `GET /my/forms`, `GET /me/summary`, `GET /admin/overview`, the quarterly send gate, the reminder and overdue runs, `GET /forms/{key}/periods/{period}/compiled`, the backup reminder | After the follow-up API review (see "Phase 7 after the follow-up API review"): `display_name_taken` compares listing names, today's, later and in review, both ways and after NFC (L215.1); a new setting `reporting.starts_on`: a period that ends before it is not expected anywhere a report is owed, counted missing or chased (L215.2); the JSON compile gets its own rate limit, 30 a minute per user (`429`, L218.3); each conference's IT admins get the backup reminder under their own conference (L215.4). No field removed or renamed. | D29, L213, L215 |
| 2026-12-28 | p8 | `GET /dashboard`, new `GET /reports/routed`, `GET /submissions` (list, grouped), `GET /submissions/roster`, new `GET /submissions/roster.xlsx`, `GET /submissions/export.xlsx`, new `GET /districts/{id}`, `PUT /districts/{id}`, `PUT /churches/{id}`, `GET /staff`, `GET /submissions/{id}` and every answer that shows giving | Phase 8 contract (see "Phase 8"): giving answers carry `Cache-Control: no-store` and no ETag, and `GET /submissions/{id}` never answers `304` for them (G1); the dashboard takes `range=year` with `year`, and `district` and `church` on the conference view, checks `zone` (`404`), names the place and lists `years` and `quarters` in `context`, and on the conference view adds `place`, `available` and the tithe `target` to the cards, draws the bars per place level over the window and drops `districts` (L222, L223, L230.4, G5); waived subjects are counted as `waived` and left out of expected and missing everywhere (L230.1); the routed cards (L224); `unit=received`, the roster for officers with neither unit nor department, `waiver`, `can_waive` and `form.id` on entries, and its Excel export with `422 late_not_exportable` (L225); the district page (L226); rename rights in policies (G2); staff filters, paging and named postings (L227, G4); the list export prints the display name (G3). Removed: `districts` on the conference view. | D2, D19, D27, D39, D53, D64, D74, D81, L222–L230, G1–G5 |
| 2026-12-28 | p8 | `GET /dashboard`, `POST /waivers` | After the API review (L234): `range=year` with `month` or `period` answers `422 validation_failed` (field `range`); a second live waiver for one entry answers `409 already_waived` (was a server error), and a waiver's `period_id` of another conference `404`. | L234 |
| 2026-12-28 | p8 | `GET /submissions/roster`, `GET /submissions/roster.xlsx`, `GET /interventions/{id}/report` | Phase 8 follow-up: the roster and its export take `form=<key>`, one readable form, else `404` (L231.8); an intervention's report with a giving section is `no-store` too (G1). Additive. | L231, G1 |
| 2026-12-28 | p8 | `GET /submissions/roster` | After the real-API check (L235.5): `can_waive` is true on an unwaived `not_due` entry too, for a recipient of the form with `reports.waive` (directors too), as on a `not_submitted` one (was false); `POST /waivers` is unchanged. No new field. | D64, L225.5, L235.5 |
| 2026-12-28 | p9 | `POST /auth/login`, new `POST /auth/second-step` and `POST /auth/second-step/email`, `GET /me`, new `/me/second-step*`, `/me/sessions*`, `/me/deletion-request`, `POST /auth/logout`, `/admin/users*` (new form-options, suspend, unsuspend, unlock, sign-out, security, second-step reset), `/registrations/{id}/reject`, new `GET /staff/account-changes`, `/backups*`, `/admin/audit-logs*`, `/interventions*`, `GET /admin/report-index`, `/admin/postings*`, `/admin/edit-requests*`, `PUT /admin/reporting-policies`, `/admin/departments*`, new `GET /admin/settings/history`, `PUT /admin/currencies/{id}`, `/admin/targets*`, `GET /admin/overview`, new `/admin/security/*`, `/admin/roles`, `/admin/system/*`, `/admin/support-issues*`, `/admin/deletion-requests*`, new `GET /privacy`, `GET /config`, the settings registry, notifications | Phase 9 contract (see "Phase 9"): the second step at sign-in, with a challenge and an enrolment-required restricted session (L238); sessions per client with D46's limits, devices and new-device alerts (L239); sign-in audit, growing lockouts, security headers, breached-password check (L240); privileged accounts for system owners only, notices to the holder and the officers' feed (L241); encrypted daily backups with status, alerts and restore tests (L242); audit scope, filters, export and redaction (L243); interventions additions and the paper view (L245); suspend, the security panel and the cascade options (L246); postings and edit requests (L247); policy approval, departments retire, settings history, currency audit (L248); targets fixes (L249); console queues (L250); security page (L251); system status, mail test and releases (L252); support log (L253); privacy notice and account deletion (L254); help contact (L255). Removed: settings `session.idle_timeout_minutes` and `backups.retention`, the backup row's `path`, `submission_id` on new intervention notifications. | D2, D14, D25, D29, D31, D35, D46, D47, D62, D69, D76–D79, L237–L255, G1–G14 |
| 2026-12-29 | p9 | `POST /admin/users`, `PUT /admin/users/{id}`, `POST /admin/users/{id}/posting`, `…/deactivate`, `…/reactivate`, `…/reset-password`, `POST /admin/postings`, `POST /admin/postings/transfer`, `POST /admin/postings/{id}/end`, `POST /admin/departments/{id}/members`, new `GET /staff/account-changes`, new `users:privileged`, `/backups*` (new `GET /backups/{id}`, new `POST /backups/{id}/restore-tests`), new `backup:keypair` and `backup:decrypt`, `GET /admin/audit-logs` (new `…/actions` and `…/export.xlsx`), `GET /submissions/{id}/pdf` and `…/xlsx` (audited), `GET /admin/report-index` | Built (part 3, the no-content rule) as written in the Phase 9 section, with the settled points marked there: `403 privileged_account` (L241.1); notices and the officers' feed (L241.2); `user.update {changed, before, after}` (L256.8); encrypted daily backups with status, alerts, retention and restore tests (L242, L256.12, L256.13); the audit log's scope, filters, export and redaction (L243, L256.14); `role.grant` and `role.revoke` (`via`: `posting`, `admin` or `console`; seeders write none); `submission.export`; `reference` and `action` matched literally. The audit log row shape is changed (was the raw paginator). | G1–G5, G14, L241–L244, L256 |
| 2026-12-29 | p9 | `GET /interventions`, new `GET /interventions/{id}`, new `GET /interventions/{id}/views`, new `POST /interventions/{id}/withdraw`, new `GET /interventions/{id}/paper`, `POST /interventions*` (the object), `GET /interventions/{id}/report` (audit), new `interventions:expire`, `intervention_requested` and `intervention_decided` | Built (part 4) as written in the Phase 9 section, Interventions: `scope` and `status` in SQL with `{data, meta}`; the object adds `submission.period_id`, `subject`, `zone`, `district`, `decided_by`, `decision_note`, `grant_hours`, `views` and `can` (L258.3), `status` adds `withdrawn`; the paper view with names hidden and no verify code or QR (L256.10); `intervention_decided` on revoke too (L256.11); the request notice drops `submission_id` (G9). No field removed from the object. | D62, D69, L245, L256.10, L256.11, L258.3, G9 |
| 2026-12-29 | p9 | `GET /admin/users` (filters, sort, `per_page`, row fields), new `GET /admin/users/form-options`, `POST /admin/users` and `POST /admin/users/{id}/posting` (`acknowledge_warnings`, `409 posting_warnings`), new `…/suspend`, `…/unsuspend`, `…/security`, `…/unlock`, `…/sign-out`, `…/second-step/reset`, `…/deactivate` (from suspended), `POST /auth/login` and `POST /auth/second-step` (`403 account_suspended {until}`), every signed-in route (`401 account_suspended`), `POST /registrations/{id}/reject` (reason required), `GET /admin/postings` (filters, `{data, meta}`), `GET /admin/postings/to-fix` (approved holders, `postings`), `GET /admin/edit-requests` (statuses, `{data, meta}`, row fields), new `POST /admin/edit-requests/{id}/end`, `GET /staff/account-changes` (`posting.target` object), notifications `edit_request_made`, `edit_grant_ended`, `account_changed_by_admin` (`unlocked`, `signed_out`), `users:privileged suspend|unsuspend`, new `users:lift-suspensions` | Phase 9 part 5 built as the sections "Accounts" and "Postings and edit requests" say. `GET /admin/users` keeps the paginator shape. Migration `2026_12_29_950001`. | L246, L247, L256.6, L257.3, L259 |
| 2026-12-29 | p9 | `GET/PUT /admin/reporting-policies` (`approval`), `PUT /admin/settings` and `POST /design/forms` (`approval` with a policy value), `GET/POST/PUT /admin/departments` (`retired_on`, `include_retired`, `{department}`), new `…/retire`, `…/restore`, `…/history`, new `GET /admin/settings/history`, `PUT /admin/currencies/{id}` (audit, `default_currency_required`), `GET/POST/PUT/DELETE /admin/targets`, `GET /admin/overview` (`queues`; `attention.returned_open`, `attention.duplicate_pastor_districts` and `attention.pending_approvals` **removed**; `system.last_backup_days`), new `GET /privacy`, `GET /config` (`help`, `privacy_published`), `GET/PUT /admin/settings` (groups `privacy`, new keys), new `/me/deletion-request`, new `/admin/deletion-requests*`, `users:privileged close`, notifications `account_deletion_requested` and `account_deletion_decided`, every route that opens a posting (`item_retired` for a retired unit) | Phase 9 part 6 built as the sections "Configuration and reference data", "Targets", "`GET /admin/overview`", "Privacy notice and help contact" and "Account deletion" say. Migrations `2026_12_29_960001` and `960002`. | L248, L249, L250, L254, L255, L256.15–L256.17, L261 |
| 2026-12-29 | p9 | `GET /backups`, `GET /backups/{id}`, `GET /backups/{id}/download`, `GET /admin/overview` (`queues.backups`), every signed-in route (`401 session_expired`), `GET /admin/users` (`zone`), `GET /admin/postings` (`can`, `zone`), `GET /admin/postings/to-fix` (`postings[].can`) | After the app review (L262), built: the three backup reads accept `backups.manage` or `system.portal`, so the system owners can open a backup and record its restore test (starting a backup stays `backups.manage`; `queues.backups` shows for either); `401 session_expired` gains `details {reason: idle\|absolute}` (additive); `zone` on the users list takes the accounts posted to the zone, or to a district or a church in it; posting rows, and the postings of each "To fix" row, add `can {end, transfer}`. No field removed. | L262 |
| 2026-12-29 | p9 | `POST /admin/postings`, `POST /admin/postings/{id}/end`, `POST /admin/postings/transfer`, `GET /admin/deletion-requests` | The answers' `posting` carries `can {end, transfer}`, by the list's rule (L263.2). Deletion-request rows add `account_id`, and their `account` and `decided_by` are read with soft-deleted accounts included. Additive. | L263 |
| 2026-12-29 | p9 | new `GET /admin/security/summary`, `GET /admin/security/events`, `GET /admin/roles`, `GET /admin/system/status`, `GET /admin/system/releases`, `POST /admin/system/mail-test`, `GET/POST /admin/support-issues`, `GET/PUT /admin/support-issues/{id}`, `GET /admin/overview` (`queues.support_issues`), new command `release:record` | Phase 9 part 7 (operations) built as the sections "Security page", "System status, mail test and releases" and "Support log" say. New permission `support.manage` (IT admin). Migrations `2026_12_29_970001` to `970003`. | L251, L252, L253, L256.19 |
| 2026-12-29 | p9 | `GET /admin/system/status` (`warnings`), `PUT /admin/support-issues/{id}` and the backup-failure alert (who is emailed when `OWNER_ALERT_EMAILS` is empty) | L264.1: with no valid `OWNER_ALERT_EMAILS`, the owner alerts go to the system owners' own accounts, else to the IT admins; the status answer adds `warnings: ["owner_alert_emails_missing"]`. Additive. | L264 |
| 2026-12-29 | p9 | `GET /design/forms/{key}/impact` (`due_rule_changes`, `due_rule`), `POST /design/forms/{key}/publish` (`approval`, `422 policy_approval_required`), `POST/GET /admin/assistants` and `POST/GET /admin/delegations` (`confirmation`, `lapses_at`, `decided_at`), new `GET /me/confirmations`, new `POST /assistant-seats/{id}/confirm|decline` and `POST /delegations/{id}/confirm|decline`, `GET /staff/account-changes` (two new `change` values), `POST /interventions` (`422 report_not_sent`), `POST/DELETE /me/second-step*` (the lock), new command `confirmations:lapse`, new `users:privileged email` | After the API review (see "After the API review (L265)"): publishing a version that changes the due rule needs the policy approval; a seat or a delegation is pending until the officer named confirms, and lapses after 7 days; the client claim named as a known limit; minor fixes. No field removed or renamed. | L265 |
| 2026-12-29 | p9 | `POST /me/deletion-request` (who is emailed for a privileged account) | After L265 (the Lead's decision): with no valid `OWNER_ALERT_EMAILS`, a privileged account's deletion request emails the system owners' own accounts, as L264.1 does, leaving out a system owner who made the request; never the IT admins. No shape change. | L264.1 |
| 2026-12-29 | p9 | `POST /registrations/{user}/approve` (the officers' feed, the district's pastors told), `GET /staff/account-changes` (`registration_approved`, `confirmed_by`), new notification `registration_approved_in_district`, `POST /design/forms/{key}/publish` (`approval: {}` is a 422; the due rule written only when it changes, never over an existing row), `GET /me/confirmations` (writes nothing), every policy route (`approval` needs all three keys) | After the re-review (see "After the re-review (L265.8, L265.9)"): approving a registration is announced as any account the IT admin opens is (N1); minor fixes. Additive. | L265.8, L265.9 |
| 2026-12-29 | p9 | `POST /registrations/{user}/approve` (the account is not sent `account_changed_by_admin`), every policy write (`PUT /admin/reporting-policies`, the `PUT /admin/settings` shortcuts, `POST /design/forms`, the publish: a row on the same day is superseded, `superseded_id`), `GET /design/forms/{key}/impact` (`effective_from` of a form with no reports) | The Lead's decisions after L265.9: one notice per event; a policy row and its approval are never overwritten (D55); a form with no reports takes a new due rule from the first day of the current period, so it governs today. No field removed. | L265.9, D55 |
| 2026-12-29 | p10 | new `POST /me/sync-health`, new `GET /health`, `GET /config` (`app`, `maintenance`, `signed_in.app_lock_minutes`), every route under `/api/v1` (`503 maintenance`, `426 update_required`, the `X-App-Client`, `X-App-Version` and `X-App-Screen` request headers, the `X-Request-Id` answer header), `POST /auth/login` and `POST /auth/second-step` (the app version on the session; `503 maintenance` for an account that is not exempt), `GET /me` (`session.idle_minutes` of a phone session), `GET/PUT /admin/settings` (new keys and group `app`; system keys refused), new notifications `maintenance_started` and `maintenance_ended`, the owner portal pages | Phase 10 contract (see "Phase 10"): request headers and the request id (L268, L269.3, L270.5); offline queue health per session (L270.6); the uptime route (L276.2); maintenance mode with a message and forced update (L274.3, L274.4); phone sessions end after 14 days without use (L279.5, changed: was no idle limit); the system settings (L278); the owner portal on its own host, as pages (L266, L267, L271–L277). No field removed or renamed. | D2, D46, D47, D48, D49, D90, L266–L279 |
| 2026-12-29 | p10 | `GET /staff/account-changes` (`kind`, `via`, `by.id` null, change `reactivated`), new owner alerts `account_changed_by_owner` and `security_reset_pair`, `security:scan` (a sixth rule `reset_pair`, setting `security.scan.reset_pair_hours`), error reporting, log masking, `requests:aggregate`, `GET /health`, the portal's confirm pages, `/jobs`, `/owner.css`, `POST /app-versions` | After the independent review (see "After the independent review (L283)" in Phase 10): a system owner's change to a content account is listed for the officers and told to the other owners; refusals are not reported as errors; amounts masked; maintenance not counted as errors; the aggregator in batches; minor fixes. No field removed or renamed. | L283 |
| 2026-12-29 | p10 | the portal's `/jobs` and its confirm page | L284.3: a failed job's error shows its exception class only (with the SQLSTATE and driver code for a database error), never any part of its message. | L284.3 |
| 2026-12-30 | p11 | `GET /submissions/{id}` (`attachments[]` slip fields, the `rollups` marker), `PUT /submissions/{id}` and `PATCH /districts/{district}/churches/{church}/monthly` (`rollup_ignored`), `POST /submissions/{id}/edits` (`422 rollup_locked`), `GET /treasury/rollups` (`by=week`; the shape as written), `GET /treasury/ledger` (`by=church`, `label`, `by`), `GET /treasury/weekly` (`exceptions`), `GET /treasury/exceptions` (which checks count as which type; `acknowledged_note`), the shapes of `GET /treasury/trust-local`, `…/remittances`, `…/reconciliation`, `…/trends`, `…/statements[.pdf\|.xlsx]` and `GET /audit/churches/{church}/report.pdf`, `POST /submissions/{id}/findings` (the path grammar, 0-based rows, validated against the version; a correction on any input field), new setting `treasury.declaration_total` | After the app's first pass (the Lead's four gaps): each shape written with an example, and the code follows the contract. Additive, except `GET /treasury/rollups`, whose first build (never released) answered other keys. | L305.2, L307.4, L309, L310.4, L310.6 |
| 2026-12-30 | p11 | `GET /submissions/{id}/pdf?part=declaration` (new query parameter) | B5 as the Lead changed it: the cash declaration alone as a portrait PDF from the same paper model; the whole weekly report stays landscape. | B5, D9, D30 |
| 2026-12-31 | p11 | paper model (`GET /submissions/{id}/paper`, PDF, Excel): `section_title` gains `page_title` and `letterhead`; a repeating table's `totals_label` names its total row; a giver column with `gender_label` prints as two columns; `?part=declaration` takes the declaration's own title; `church_weekly` in the paper's words (INVENTORY §17, §18); the register's columns in the paper's order; the analysis's variance without `%` and blank for a month of 0 | The Lead's review of the proposal against the paper: the cash book and the declaration each print as their own paper under the letterhead (P47, P54); labels as transcribed with corrections 70 to 82; the District Treasurer, Conference Auditor, Stewardship Leader, First Elder and treasury team lines left out (D3, P53, P59); Note 2 as the form note, Note 1 not printed (P60). | D3, D9, D30, D93, P45–P61, items 70–82 |
| 2026-12-31 | p11 | `POST /findings/{id}/confirm` and `POST /submissions/{id}/findings` (`409 period_audited`), `POST /audit/periods` (`409 findings_open`), `GET /audit/churches*` (either auditor permission), `GET /treasury/analysis[.pdf\|.xlsx]` (the title from `org.short_name`), `GET /dashboard` (figures with `source: treasury`), `PUT /admin/settings` (`dashboard.figures`: `tithe_target` is not read from the weekly reports), the definitions of `church_tithe_q`, `stewardship_q`, `church_monthly` and `monthly_financial` (new versions with `rollup`) | L313.3 to L313.7: an audited period is closed (no audit adjustment after the mark, no mark while a finding in it is not settled); the auditor's views open with either auditor permission; the analysis's title takes the conference's short name; a treasury dashboard figure sums the final week totals of the live churches in view; the four shared forms fill from the weekly totals only where a label names one fund, and the rest stays typed. Backend decisions B15 to B17. Changed: the treasury dashboard figure no longer promises the form figure of the churches not live (a figure has one source). | D1, D29, D45, D72, D81, L307, L310.5, L313 |
| 2026-12-31 | p11 | `POST /auditor-assignments/{id}/end` (it only shortens), `PUT /submissions/{id}`, `POST /submissions/{id}/edits` and `PATCH /districts/{district}/churches/{church}/monthly` (`_church_id` and `_church_name` never from the client), the roll-up fill (only the report's own church or the churches of its district), `GET /findings`, `GET /submissions/{id}/findings` and the finding answers (`giving.view`, `no-store`), `POST /submissions/{id}/return`, `…/sign-off`, a draft's create, save and send of a week in an audited period (`409 period_audited`), `POST /audit/periods` (`409 weeks_open`), `GET /churches/{church}/givers/similar` (the treasurer and assistant only), `GET /giver-merges` (audited), `PUT /admin/settings` (lowering `privacy.retention` clears `privacy.retention_confirmed`), `privacy:retention` (revisions and findings too), `GET /me` and the sign-in `user` (new `abilities.treasury_analysis`), the treasury documents' `align` (changed: `left`, `center`, `right`) and their Excel files, `GET /treasury/rollups` (`weeks_final` whatever the `fund`), `money.fund_columns` (`active` defaults to true), definitions (`label_template`; the validator's matrix-row `parts`, the `blocks` rule and server-check `params`), new error code `weeks_open` | L315, after the independent review: ending an assignment only shortens it; the client never names a church in a report; reading corrections on giving is audited; nothing reopens an audited period; the minors (similar names for the treasurers, merge reads audited, retention reaches every copy and a lower period needs a new confirmation, one notice per confirmation, totals only for final weeks, the schema's alignment words, the Excel files as the papers', the version's own percentage in labels, the validator's checks) and the nits. Changed: `align` values (`l`, `r` become `left`, `right`); `POST /auditor-assignments/{id}/end` refuses a later date. Backend decisions B18 to B20. | D2, D30, D47, D51, D55, L310.2, L313.3, L315 |
| 2026-12-31 | p11 | `GET /submissions/{id}` and every full payload (`can.sign_off`; `church_rows[].weekly`), `GET /submissions/{id}/paper`, `/pdf`, `/xlsx` and `?part=declaration` (calculated money grouped as typed money; no deposit-slip block), `GET /my/forms` (a treasury form keeps to 4 earlier periods and none before the church's `treasury_live_from`) | L316, after the real-API check: `can.sign_off` is false once the pastor has confirmed or the report is final; a calculated cell that works out money prints and exports as money; the slip fields are never on the paper, as the weekly report's section table already said; My Forms keeps a treasury form's earlier unsent weeks to 4; a church's figures from its weekly reports say so in `church_rows`. Additive except the paper texts (calculated money now `423,150`, was `423150`) and the shorter treasury list. Backend decision B21. | D9, D30, L194, L305.2, L307.4, L316 |
| 2026-12-31 | p11 | `GET /submissions/{id}` (new query parameter `for`) | L318 (L220.4): the offline store reads a report with `?for=offline`; when the answer shows giving, its `giving.view` entry has `meta.context: offline_store` instead of `submission.show`. The parameter changes only the context: it widens no right, masks nothing less, and any other value is ignored. The answer stays `no-store` with no ETag. New context `offline_store`. | D2, L220.4, L318 |
| 2026-12-31 | p11 | `GET /submissions/{id}?for=offline` (no auto receipt) | L320.3: the offline store's read is not an opening, so it records no `auto` receipt (D75); a plain `GET /submissions/{id}` by a member of a recipient unit still does. | D75, L318, L320.3 |
| 2026-12-31 | p11 | `GET /submissions/{id}` and list rows (`can.edit`, `can.request_edit`), `POST /submissions/{id}/edit-requests` (`409 period_audited`), `GET /my/forms` (new `closed`; an audited period's weeks), `GET /submissions/{id}` (`rollups` and `church_rows[].weekly` from the viewer's sections; `church_rows[].status` counts the weekly figures), definitions (`columns_from.expanded.share_places`; the shares round in the currency's units), the week totals' shares, the paper model (money in the currency's places), `/auditor-assignments*` (new status `cancelled`; `…/end` cancels before the start), `GET /audit/churches/{church}/report.pdf` (`giving.view`), `privacy:retention` (`_meta.removed`), `PUT /admin/settings` (`money.fund_columns[].active` optional) | L319, after the re-check: no edit and no edit request in an audited period; My Forms leaves out an audited period's unsent weeks and marks a started draft closed; roll-ups follow section routing; the 50% shares add up in the currency's own units; an assignment not started can be cancelled; the nits. | D2, D51, D92, L315, L319 |
| 2026-12-31 | p11 | `POST /submissions/{id}/findings` (new optional `correction.old`; `409 correction_stale`), the data migration `2026_12_30_200009_name_finding_rows` (what it converts) | L337.7: a raise may carry the value the auditor saw, `correction.old` (the cell's value on the auditor's screen, `null` for a blank). When it is sent and the cell at the resolved row now holds a different value (compared as at the confirmation: numbers by value, so `6000` equals `6000.0`; a giver cell by its keys), the raise is refused with `409 correction_stale` and nothing is raised. Without it the raise is as before. The app sends `~<id>` paths and this value; index paths stay accepted. The migration (unreleased, corrected in place) converts only what it can be sure of: a correction whose cell still holds its `old`, and a finding without a correction whose report has no `edit`, `audit_adjustment`, `return` or `resubmit` revision from the moment it was raised (a returned report takes draft saves that write no revision, L338.1); anything else keeps its place. Additive. | D2, L310.4, L315.5.9, L336.8, L337.7 |
| 2026-12-31 | p11 | `POST /findings/{id}/confirm` (no longer `409 finding_row_removed`: it closes), every finding answer (new `outcome_reason`), the `finding_closed` notice, `GET /audit/churches/{church}/report.pdf` (the outcome column) | L336.9: the confirmation of an accepted finding whose correction names a row that is no longer in the report closes it as `not_applied` with `outcome_reason: "row_removed"` and answers `200` with the closed finding (`row_removed: true`). Nothing is written to the report (no edit, no version, no `edit_count`). The auditor and the treasurers get `finding_closed`, whose body says the row was removed. So such a finding no longer stays `accepted` for ever and no longer keeps its period from the "Audited" mark (`409 findings_open`). Changed: `409 finding_row_removed` is no longer an answer of the confirmation (L336.8 gave it). The notices `finding_raised`, `finding_answered` and `finding_closed` now fill the report's reference and the person's name in their words (they showed the placeholders). Migration `2026_12_30_200010_add_outcome_reason_to_audit_findings`. | D2, L310.4, L310.5, L313.3, L336.8, L336.9 |
| 2026-12-31 | p11 | `POST /submissions/{id}/findings` (a row also by `~<id>`; stored by id), every finding answer (`path` and `correction.path` as the row's place now; new `row_removed`), `POST /findings/{id}/confirm` (new `409 finding_row_removed`), `GET /audit/churches/{church}/report.pdf` (the cell column) | L336.8: a finding and its correction name a repeating row by its id. The server resolves a raised index path against the report's rows at that moment and stores the `~<id>` path (migration `2026_12_30_200009_name_finding_rows` converts findings stored before); the confirmation applies the correction through the id, so an edit that removed an earlier row cannot move it onto another giver's row; a row that is gone answers `409 finding_row_removed` and nothing is applied. Answers show each path as the row's current place, so the app is unchanged; `row_removed: true` when the named row is gone (its `path` keeps the stored `~<id>` path). | D2, D50, L310.4, L335, L336.8 |
| 2026-12-31 | p11 | `PUT /submissions/{id}` and `POST /submissions/{id}/edits` (`changed_paths`, `resolved_paths`): index paths for repeating-table rows deprecated | L336.2: every stored repeating-table row now holds `_row` (migration `2026_12_30_200008_name_repeating_rows`), so a client names a repeating row only by `~<id>`. A row segment given by place (`cash_book.3.fund_tithe`, `cash_book.3`) is still accepted and applied as before, for compatibility only (older installs of the app, the offline queue's replays of saves made before L335); the app never sends one. Matrices, church tables and scalar paths are unchanged. | D45, D66, L335, L336 |
| 2026-12-31 | p11 | every answer that carries a report's `answers` (new `_row` in each repeating-table row), `PUT /submissions/{id}` and `POST /submissions/{id}/edits` (`changed_paths` and `resolved_paths` take `~<id>` row segments and up to 5 segments; `submission.dropped_rows` lists ids; `409 draft_conflict` adds `reason: "row_removed"` entries and `error.details.removed_rows`), `POST /submissions/{id}/submit` (text trimmed) | L335: every row of a repeating table holds `_row`, a random id of 10 characters `[a-z0-9]`; a save names a row by its id (`cash_book.~k3x9m2p7qa.fund_tithe`), so a co-editor's added, cleared or removed row never shifts another's edit. A draft stores text as typed (trailing spaces included); text is trimmed when the report is sent. Changed: `dropped_rows` values are ids, not row numbers. | D2, D45, D63, D66, L327.2, L330.1, L334, L335 |
| 2026-12-31 | p11 | `PUT /submissions/{id}` (new `submission.dropped_rows` in the answer; the offline queue replays this endpoint) | L334: the draft save says which rows it dropped, so the app never works it out: `dropped_rows` is an object keyed by table path (`<section>`, or `<section>.<block>.<table>` inside blocks, as L330.1 names them), each value the ascending list of the old row numbers (as the client sent them, after its paths were applied) that the save dropped as fully blank; `{}` when none. Always present on a draft save, with or without `changed_paths`, across a version move (`form_version`) too. In a `409 draft_conflict` it is `error.details.dropped_rows`. Not on other answers (`GET /submissions/{id}`, submit, edits, the per-church monthly `PATCH`). | D45, D66, L327.2, L330.1, L334 |
| 2026-12-31 | p11 | `PUT /submissions/{id}` with `changed_paths` (the draft conflict check, `409 draft_conflict`), the same save from an older version (`form_version`, D45) | L330.1 (D66): when a save drops a blank row of a table, the rows from that row to the table's old end count as changed by that save (`<section>.<row>`; inside blocks `<section>.<block>.<table>.<row>`), so a concurrent edit made on the older version that names one of them answers `409 draft_conflict` for its path instead of writing a stray part-row. L330.2: a save with `changed_paths` sent against an older version keeps the client's rows where they are while its paths are carried to the version on now, so clearing a middle row stores [A, C]. L330.4: the `_district` block's tables are cleaned like any block's. L330.5: a one-name reference never reads a table inside a block. | D45, D66, L327.2, L330 |
| 2026-12-31 | p11 | `PUT /submissions/{id}` and `POST /submissions/{id}/edits` with `changed_paths` on a repeating table (and its `dry_run`), the draft conflict check | L327.2: the changed paths are applied to the stored rows first, each path naming the row the client gave that key (a cleared row stays in place while the paths are applied); only then are the table's fully blank rows dropped and the rest renumbered, ignoring `_totals`. A path absent from the payload removes its node; a removed row leaves no gap. Fixed: clearing every cell of the middle row of [A, B, C] stored [A, C, C]; it now stores [A, C], and the rows after a cleared row keep their own figures. A save without `changed_paths` is unchanged. | D66, L193, L327 |
| 2026-12-31 | p11 | every save, send and preview of a report with a repeating table, a matrix or a church table (`PUT /submissions/{id}`, `POST /submissions/{id}/submit`, `…/preview`, `…/edits`), the calculated cells and `_totals` they store and every answer that carries them | L325: inside a table row, a column of that table is read from that row only; a blank, null or missing cell is blank, never another row's, `_totals`' or any other value. A one-name reference (`$x`) outside a row never reads inside a repeating table, a matrix or a church table, whatever its stored shape (a list, or rows keyed with `_totals`). `prev($x)` in a row follows the same rule. Fixed: a saved cash book re-saved took another row's figure for a blank fund cell (a 1,001 row stored 41,001). The shared cases are `tests/row-calc-vectors.json`. Changed: the stored values of reports saved before L325 are recomputed at their next save; the scratch databases were recomputed in place. | D45, L122, L325 |
| 2026-12-31 | p11 | `GET /submissions` rows and `GET /submissions/{id}` (new `closed`), the `participants` figure of `church_weekly` (`countdistinct` over giver cells) | L322: a treasury report whose Sabbath (its period's start for another cycle) falls in a period its church has marked audited says so with `closed: "period_audited"`, by the rule of My Forms (L319.2); History reads it from the list rows. `countdistinct` counts a record such as a giver once (by `id` when both have one, else whole) and a giver cell reads as its giver's id, or as blank for loose cash, in a stored table as in a list, so "Total No. of Participants" counts the named givers. Changed: a saved report's `participants` is recomputed at its next save. | D2, L302.5, L310.5, L319.2, L322 |
| 2026-12-31 | p11 | the week totals behind `GET /treasury/*` and the dashboard's treasury figures (a combined fund's `remitted` and `retained`) | L321.2: a combined group's line is rounded once and its funds' remitted lines are allotted from it by largest remainder, so they add up; local per fund is its total less its remitted line; versions with 4 places unchanged. | D92, L319.4, L321 |
| 2026-12-30 | p11 | `/auditor-assignments*` (changed before build: `status`, `POST …/{id}/confirm`, `…/decline`); error codes `giver_not_in_church`, `not_an_auditor`, `no_receipt_entry`; notifications `giver_rights_request_closed`, `auditor_assignment_waiting`; `PATCH /attachments/{id}` scope | L310.2 (the Lead, 7efb201): an IT admin's auditor assignment is pending until the Executive Treasurer confirms it and lapses after 7 days, as officer seats (L265.2, L265.10); hers applies at once. The codes and notices the build needed, written down. | L310.2, L265.10, D2, D51 |
| 2026-12-30 | p11 | new `/churches/{church}/givers*`, `/givers/*`, `/giver-merges*`, `/admin/giver-rights-requests*`, `/giver-rights-requests*`, `POST /admin/privacy/retention-confirmed`, `/churches/{church}/local-funds`, `/local-funds/*`, `PUT/DELETE /submissions/{id}/conference-receipt`, `PATCH /attachments/{id}`, `/treasury/*`, `/auditor-assignments*`, `/audit/*`, `/submissions/{id}/findings`, `/findings*`; changed `POST /submissions/{id}/submit`, `…/preview`, `…/sign-off`, `…/attachments`, `…/edits`, `GET /submissions/{id}` (`sign_off`, `rollups`), `POST /treasurer-registrations/{user}/approve`, `PUT /admin/structure/churches/{church}`, `GET/PUT /admin/settings` (group `treasury`, `money.fund_columns`), definitions (expansion at publish) | Phase 11 contract (see "Phase 11"): the givers list with notice, consent, merge, rights and retention; the fund list with kinds, groups and the 50% rule; church local funds; the proposed weekly report; the slip before the pastor confirms; the Official Use record; server checks; week totals and roll-ups into downstream forms and dashboard figures; the register (#19) and the analysis (#20); the Executive Treasurer's workspace; church auditors with findings, audit adjustments and audited periods; `treasurer_seat_taken`. Backend decisions B1 to B6 at the end of the section. | D1, D2, D3, D12, D13, D24, D32, D37, D39, D47, D50, D51, D53, D63, D69, D72, D81, D91, D92, D93, L300–L312 |
| 2026-12-30 | final | `church_weekly` (published by `FormSeeder`; `head` removed; `row_numbers: false`; `total_bankings` typed; the check `declaration_vs_cash_book` is Trust + Local = TOTAL CASH; `total_bankings` check removed), `POST /audit/periods` (`awaiting`), new `POST /audit/periods/{id}/approve` and `…/return`, `GET /audit/periods` (`status`, without `church` for the Executive Treasurer, the row's `status`, `approved`, `returned`, `can`), `sign_off.audited` (`status`, `approved`), `GET /audit/churches` (`last_audited.status`), notifications `period_audit_awaiting`, `period_audit_approved`, `period_audit_returned`, new permission `audit.periods.approve`, `GET /treasury/register[.pdf\|.xlsx]` (TOTAL column and grand total; "CHURCH/COMPANY"), `money.fund_columns` (`hope_tv` folded into `hope_channel`), definitions (`rollup.except`, part `calendar_ytd`; new versions of `stewardship_q`, `church_monthly`, `monthly_financial`), `dashboard.figures` (`except`), settings defaults (`treasury.local_columns_max` 5, `privacy.retention` `keep`, the `privacy.giver_notice` placeholder), `privacy:retention` (keep), the system owners' grants and reading routes, `GET /me` (`reading_conference`), `GET /config` (`signed_in` for a system owner) | The final finish (see "Final finish"): the owner's answers built. Changed: `total_bankings` is typed; `GET /audit/periods` answers `meta` and lists only live marks unless `status` says otherwise; the retention default; the giver notice placeholder. Removed: `church_weekly.head.book_no`, the `total_bankings` check, the fund `hope_tv`. Backend decisions B22 to B29. | D2, D53, D69, D97, D98, D99, D100, D101, L341, L342 |
| 2026-12-30 | final | `GET /my/forms` (one item per posted church for a treasury form; `subject.name`), `GET /me/summary` (`reports_due`), `GET /submissions` (new `church` filter, `cuc.errors.church_outside_scope`) | L346 (see "Final finish" 8): a person posted to two or more churches gets each church's treasury reports in My Forms and in "reports due" (they got none: the list asked for a subject without a church); every church subject names its church; the reports list narrows to one church, checked as `district` is. Additive; the list is longer only for such a person. | D63, L83, L194, L316.1.4, L319.2, L346 |
| 2026-12-30 | final | `GET /submissions/{id}`, the draft answer (`POST /forms/{key}/periods/{period}/draft`), every action that returns the report, the rows of `GET /submissions` and `GET /submissions/mine` (new `can.fill`); `GET /my/forms` (new `can.fill`) | Final finish 9 (the app review's finding 7, a G1 gap older than the final finish): whether the caller may change the report on the fill screen now, by the save's own rule, so a reader of a draft or a returned report gets a read-only screen. Additive. | D2, D24, D63, G1, L193, L315.4, L319.1 |
| 2026-12-31 | final | the paper model of every print (`GET /submissions/{id}/paper`, `…/pdf`, `…/xlsx`, the verify page, the builder's paper preview): a repeating table with `print_parts` (new definition key) may print as two or more `table` blocks, each after a `section_title` caption with new `part` and `parts`, the second and later after a `page_break`; part tables carry `part` and `parts`; a giver column's width (`church_weekly`'s cash book; new version of `church_weekly`) | D105 (see "Final finish" 10): the weekly cash book prints in two parts on A4 landscape at 8 pt when the conference's funds do not fit one table: trust funds, then offerings and local funds, the givers in the same order in both. A conference whose funds fit one table keeps one table. Additive: a client that keys tables by `section` sees the last part only, so it should read every table of the section. | D9, D30, D44, D53, D105 |

## Final finish: the owner's answers of 30 December (contract, 2026-12-30)

Design: `docs/final/DESIGN.md` (L342), from D97 to D103 and L341 (`docs/p11/DESIGN.md`). **Status: built on the API and in the app (2026-12-30).** Every change is additive unless it says *changed* or *removed*. The backend's own choices are marked **(B22)** onwards and listed at the end of this section, for the Lead. This section wins where the Phase 11 section below says otherwise.

### 1. The weekly report, answered and published (D97, L342.4)
- `church_weekly` is in `api/database/forms/` and `FormSeeder` publishes it on every database, as every form (*changed*: it was only on scratch databases, through `ProposedFormsSeeder`). `forms/proposed/` is empty; `forms:seed-proposed` stays for a later proposal (**B22**). Its keys are those of the Phase 11 section's table, with these changes:
  - *removed:* the section `head` and its field `book_no` ("B No.", P48). Page 1 starts at `cash_book`.
  - **No row number (P51):** `cash_book`, `cash`, `other_currencies` and `cheques` carry `row_numbers: false`, so the paper model, the PDF and the Excel print no "No." column for them. `printed_rows: 20` on the cash book stays: dotted rows to write on, not a limit (P52).
  - **Five church-named columns (P49):** `local_1` to `local_5` (`treasury.local_columns_max` defaults to 5, below).
  - *changed:* `decl_totals.total_bankings` "TOTAL BANKINGS" is a typed `currency` input, not required: the amount deposited at the bank, as written (P58). It is no longer calculated.
  - *changed:* the check `declaration_vs_cash_book` is "Trust + Local = TOTAL CASH": a warning (L306) when `total_trust` + `total_local` differs from the sum of the `cash` table's `amount` (the notes and coins only; foreign money and cheques keep their own totals). Its `id` is kept, so the exceptions list types it `declaration_mismatch` as before (B9). *Removed:* the check `total_bankings` (cash + foreign + cheques = TOTAL BANKINGS). The other checks are unchanged.
  - No `"proposal"` mark is left; `_notes` cite D97.
- **The header (P55).** DATE, CHURCH and DISTRICT (`decl_date`, `decl_church`, `decl_district`) and the document header (`church_name`, `sabbath_label`) are `auto` fields from the report's own church, district and period, sent in `auto_values` and printed. A treasurer or assistant posted to one church creates the week's draft without naming the church (`POST /forms/church_weekly/periods/{period}/draft` with no `church_id`): the church is the posting's. Posted to two or more, `422 church_required` as today.
- `treasury.declaration_total` keeps its default (`total_bankings`), so the reconciliation's `declaration` is now the typed deposit.

### 2. The Executive Treasurer approves the "Audited" mark (L342.1, L341.7)
New permission `audit.periods.approve`, held by the Executive Treasurer (migration `2026_12_30_300002`).

**States.** A mark is `awaiting` (made by the auditor, waiting for the Executive Treasurer), `approved` (final) or `returned` (lifted, kept for the record).
- The mark locks the period from the moment it is made, as before (L313.3, L315.4): while `awaiting` and once `approved`, every `409 period_audited {by, at}` of the Phase 11 section applies, `sign_off.audited` is set, My Forms and the lists say `closed: "period_audited"`, and the PDF prints "Audited by … on …".
- **Approving** makes the mark final; nothing changes it after that (B6).
- **Returning** lifts the mark and its lock: the period is as it was just before the mark. Weeks that were final stay final, findings stay as they were, nothing that was locked before the mark is opened. The auditor may mark the period again (a new mark, `awaiting`).
- **Prints never show the state (D53):** the PDF, the Excel and the audit report print "Audited by … on …" for an `awaiting` or `approved` mark alike, and nothing for a returned one. Only the app shows the state.

**Routes.**
- `POST /audit/periods` (unchanged input): the mark is made `awaiting`. Its answer `audited_period` has the row shape below. The holders of `audit.periods.approve` are told (`period_audit_awaiting`). The treasurers and pastors are still told `period_audited`, since the lock applies from the mark (**B23**). A period with a live mark (`awaiting` or `approved`) answers `409 period_audited` as before; a returned one may be marked again.
- `POST /audit/periods/{id}/approve {note?}` (new, `audit.periods.approve`): `note` at most 1,000 characters. Only an `awaiting` mark: else `409 not_pending {status}`. `200 {audited_period}`. Audited `audit_period.approve` (subject the church; `{period_id, audited_period_id}`). The auditor who marked it and the church's treasurers are told (`period_audit_approved`).
- `POST /audit/periods/{id}/return {reason}` (new, `audit.periods.approve`): `reason` required, 2 to 1,000 characters (`422 validation_failed`, field `reason`). Only an `awaiting` mark: else `409 not_pending {status}`. `200 {audited_period}` with `status: "returned"`. Audited `audit_period.return` (subject the church; `{period_id, audited_period_id}`; the reason is kept on the mark, not in the audit entry). The auditor who marked it, the church's treasurers and (*changed*, L347 F5) the district's pastors and associates, who were told at the mark (**B23**) and whose lock lifts too, are told (`period_audit_returned`, which says it was returned; the reason is read in the app).
- A mark of another conference, or an unknown id, is `404`. Each step locks the church's row, as the mark does, so a return and a new mark never cross. A mark of a church removed since still answers, and every mark row names its church, removed or not (L347 F6).
- `GET /audit/periods?church=&district=&status=&page=&per_page=` (changed):
  - With `church`: as before (its auditor, its D2 readers, `treasury.workspace`), every mark of the church that the `status` filter keeps, newest period first. Answer `{data, meta {total}}`.
  - Without `church` (new): for holders of `audit.periods.approve` or `treasury.workspace` only (`422 validation_failed`, field `church`, for anyone else, as before). Every church of the conference, or of `district`. Paged (`per_page` default 50, at most 200), the oldest `awaiting` first, then the newest. Answer `{data, meta {page, per_page, total}}`. The Executive Treasurer's queue is `?status=awaiting`.
  - `status`: a comma list of `awaiting`, `approved`, `returned`; default `awaiting,approved` (the live marks, as the list meant before).
- The mark (row shape, changed, additive):
```jsonc
{"id": 12, "church_id": 3, "church": {"id": 3, "name": "Bunga Central"}, "district": {"id": 7, "name": "Bunga"},
 "period": {"id": 41, "label": "January 2027"}, "starts_on": "2027-01-01", "ends_on": "2027-01-31",
 "by": {"id": 88, "name": "…"}, "at": "2027-02-03T10:12:00+03:00", "note": "…",          // the auditor's mark, as before
 "status": "awaiting",                                                                   // "awaiting" | "approved" | "returned"
 "approved": {"by": {"id": 5, "name": "…"}, "at": "…", "note": "…"} | null,
 "returned": {"by": {"id": 5, "name": "…"}, "at": "…", "reason": "…"} | null,
 "can": {"approve": true, "return": true}}                                               // the caller, while awaiting
```
- `sign_off.audited` (every answer that presents a report, changed, additive): `{by, at, period, status: "awaiting"|"approved", approved: {by, at} | null}`. Null with no live mark.
- `GET /audit/churches` (the visit list): `last_audited` adds `status` (`awaiting` or `approved`; a returned mark is not listed there).
- Notifications (new): `period_audit_awaiting` (to the conference's holders of `audit.periods.approve`, the Executive Treasurer today; L347 F4: by the permission, not the role's name), `period_audit_approved` (to the auditor and the church's treasurers) and `period_audit_returned` (to the auditor, the church's treasurers and the district's pastors and associates, L347 F5). Each carries `{church_id, period_id, audited_period_id}` and names the church and period; never a reason, a name of a giver or an amount.
- **B6** (Phase 11) becomes: the auditor never un-marks; the Executive Treasurer may return an `awaiting` mark; an `approved` mark is final.

### 3. The register's totals (#19, D98)
`GET /treasury/register` and its PDF and Excel (changed, additive; one model, D30):
- `head` adds a last column "TOTAL": each row's total is the sum of its fund columns (a total for each giver, P65).
- `foot` (the total row at the bottom) keeps a total per fund column ("for example tithe") and adds the grand total in the "TOTAL" column. `align` adds `right` for it.
- *changed:* the line naming the church reads "CHURCH/COMPANY: <name>" (P62); the name column's head stays "Member's Name" (P63).
```jsonc
{"head": ["#", "Member's Name", "Age", "Sex", "Tithe", "Sabbath School", "…", "TOTAL"],
 "rows": [["1", "Nakato Sarah", "", "F", "50,000", "2,000", "…", "52,000"]],
 "foot": ["", "TOTAL", "", "", "1,250,000", "30,001", "…", "1,280,001"]}
```

### 4. One Hope Channel fund (D100, L342.2)
- The fund `hope_channel` is labelled "Hope Channel TV Uganda". The fund key `hope_tv` is retired: it is no longer in the seeded `money.fund_columns`.
- Migration `2026_12_30_300003` folds what is stored: in each conference's `money.fund_columns`, a `hope_tv` entry is removed and `hope_channel` is kept, `active` when either was (a conference that switched one of the two off keeps the other on), labelled "Hope Channel TV Uganda" where its English label was still the seeded "Hope Channel" (a label the IT admin changed is kept); with only `hope_tv`, it becomes `hope_channel`. The week totals' `hope_tv` lines become `hope_channel` lines (added into one line where a report had both); a `dashboard.figures` treasury source naming `hope_tv` names `hope_channel`. Stored report answers are not rewritten: a report keeps its version's columns (D45).
- `monthly_financial`'s "Hope T.V" field (`remittances.<row>.hope_tv`, its key and label unchanged) reads `hope_channel` (`remitted`, `period`). `PUT /admin/settings` and the dashboard source refuse `hope_tv` as any unknown fund.

### 5. The offering figure, the combined half and the camp meeting year (D99, L341.3, L341.4, L342.5)
- **New selector `except` (roll-ups and treasury dashboard figures).** `rollup: {except: ["tithe"], measure: "total", part | parts}` and `{source: "treasury", except: ["tithe"], measure: "total"}` sum every fund line except the funds named: the trust funds, the combined funds, the local funds and the church-named columns (`local_<n>`). `except` is a list of 1 to 20 fund keys (`^[a-z][a-z0-9_]{0,39}$`), a selector of its own (not with `fund`, `kind` or `group`), and only with `measure: "total"` (else `invalid_rollup` in a definition, `422 validation_failed` on `values.dashboard.figures`). The dashboard refuses a key that is not a fund of the setting.
- **One "offering" figure is every fund except tithe** (L342.5). New versions (published by `FormSeeder`, D45):
  - `stewardship_q`: the row `offering_given` ("Total Offering Given") of `church.<block>.tithes`: `{except: ["tithe"], measure: "total", parts: {m1: "month_1", m2: "month_2", m3: "month_3"}}`.
  - `church_monthly`: `stats.<row>.offering_ytd` ("Offering Performance …"): `{except: ["tithe"], measure: "total", part: "period"}`.
  - A treasury dashboard figure for offering is configured as `{source: "treasury", except: ["tithe"], measure: "total"}`. The dashboard has no "offering" figure today (`Registry::FIGURES`); any money figure may take this source. `GET /reports/church-figures` reads form figures, so it shows the forms' offering, now filled from the weekly reports for a live church.
- **`monthly_financial`'s "Combined offering" is the half sent to the conference (L341.3):** `remittances.<row>.combined_offering`: `{group: "combined_offering", measure: "remitted", part: "period"}` (the group line, rounded as the paper's "Combined Offerings − 50%"). And "KAH" (P29: Kireka Adventist Hospital): `remittances.<row>.kah`: `{fund: "kireka_hospital", measure: "remitted", part: "period"}` (**B24**).
- **The camp meeting year (L341.4):** new part `calendar_ytd`: from 1 January of the year the period ends in to the period's end, whatever `calendar.fiscal_year_start_month` says. `church_monthly`'s `camp_offering_ytd` and `camp_expense_ytd` ("Camp meeting Offering {y}", "… Expense {y}") use it (they used `ytd`, the fiscal year, which is the same while the year starts in January).
- The validator's `part` and `parts` values: `period`, `month_1`, `month_2`, `month_3`, `ytd`, `calendar_ytd`.

### 6. Retention keeps everything (D101, L342.6)
- `privacy.retention` *changed* default: `{giving_rows: {years: 5, action: "keep"}}`. `action` takes `keep` or `anonymise` (`422 validation_failed` otherwise). A stored value is kept as it is.
- While the action is `keep`, `privacy:retention` changes nothing, whatever `privacy.retention_confirmed` says, and says so: its line reads "Conference <id>: Kept: nothing is removed (retention action is keep)." Audited `privacy.retention.run {kept: true, rows: 0, givers: 0}`. With `anonymise`, as before.
- The portal's retention page shows the action "Kept: nothing is removed"; its confirm page says that confirming changes nothing while the action is "keep". The giver notice placeholder (`privacy.giver_notice`, see "Settings" in Phase 11) is *changed* (final finish, after the Lead's review): it names the assistant treasurer, the associate pastors and the system owners among those who see giving (D101, Q33) and says nothing is removed. A conference's saved text is left as it is.
- Lowering `years` still clears `privacy.retention_confirmed` (L315.5.3). So does changing the action from `keep` to `anonymise` while it is confirmed (**B26**): the same `privacy.retention.confirm {confirmed: false, reason: "retention_lowered", years: {old, new}}`, with `action: {old: "keep", new: "anonymise"}` added. A confirmation given while the action was `keep` is a confirmation that nothing is removed.

### 7. System owners read report content (D101, Q33, L342.3, L341.8)
- **Grants (migration `2026_12_30_300004`, `Access`):** the system owner role adds `reports.view.all`, `reports.export` and `giving.view`. Nothing that writes: no fill, edit, request, return, receipt, waiver, sign-off, finding, mark or approval.
- **Which conference.** A system owner has no conference (`users.conference_id` null). On the reading routes below, a system owner reads the home conference (the first active conference that is not the demo, D6), as an officer of it does, read-only. `GET /me` and the sign-in `user` add `reading_conference: {id, name, slug, logo_url} | null` (the home conference for a system owner holding `reports.view.all`; null for everyone else, and in the minimal profile of D76 and L238.4); `conference` stays null for them. The account's stored `conference_id` never changes: the reading lasts the request. `views` is `["conference"]` and `abilities.treasury_analysis` is true. `GET /config` sends `signed_in` (currency, calendar, denominations, fund columns, `app_lock_minutes`) of that conference to a system owner, so the app lock applies (L279.1).
- **The reading routes** (GET only): `/forms`, `/forms/{key}`, `/submissions`, `/submissions/roster`, `/submissions/{id}`, `…/revisions`, `…/changes`, `…/paper`, `…/findings`, `/findings`, `/attachments/{id}`, `/submissions/export.xlsx`, `/submissions/{id}/pdf`, `…/xlsx`, `/forms/{key}/periods/{period}/compiled` (and `.pdf`, `.xlsx`, `assembled.*`), `/submissions/roster.xlsx`, `/reports/church-figures`, `/reports/districts`, `/reports/routed`, `/districts/{id}`, `/districts/{id}/overview`, `…/church-grid`, `…/churches/{church}/monthly`, `…/quarter`, `/churches`, `/dashboard`, `/treasury/register` (and `.pdf`, `.xlsx`), `/treasury/analysis` (and `.pdf`, `.xlsx`); *added* after the app's report: `/directory/org` (the zone and district pickers of the owner screens) and `/churches/{church}/local-funds` (the names of a church's local columns; another conference's church `404`). Neither URI's write routes (`POST /churches/{church}/local-funds`, `/local-funds/*`) reads a conference. Not the workspace (`/treasury/*` with `treasury.workspace`), the givers list, the audit routes or My Forms (**B25**).
- **D2 guard and audit.** `ChurchPolicy::viewGiving` and the giving guard of a report add the system owners to the officers (giving by name of every church of the home conference). Every answer that shows them giving by name writes `giving.view` as for the officers, and is `Cache-Control: no-store, private` with no `ETag` (G1).
- **Every write stays refused:** a write route answers `403` (no permission) or `404` (no conference in context) for a system owner, as before.
- **Team and global checks (L347 F1).** On a reading route the account's `conference_id` answers the conference read; the account's roles are still read in its own team (0), so maintenance (`503 maintenance`) still lets a system owner through on every reading route, and the second step, sessions and the audit log's redaction treat it as the global account it is.
- **`GET /me/summary` (L347 F3):** no `reports_received` tile for a system owner (its Home is the console, L250); the route is not a reading route.
- **Owner accounts on the officers' feed (L347 F2).** A system owner account reads content (D101), so a system owner's change to another owner account (`created`, `password_reset`, `second_step_reset`, `email_changed`, `reactivated`) is listed on the officers' "Account changes" feed of the home conference (`account.changed_by_owner`, in that conference) and told to the other owners, as for any content account (L283.3).
- Unchanged: the IT admin (D69), interventions, and the owner portal, which shows no report content. The audit log (`GET /admin/audit-logs` and the portal's `/audit`) still hides the free-text notes of report actions from a system owner (**B29**).

### 8. A treasurer of several churches (L346)
Older than the final finish (the app's round 4 found it): `GET /my/forms` asked for the subject of a church-level form without a church, so a person posted to two or more churches was answered `church_required` inside the list and got no treasury report at all.
- **`GET /my/forms` (changed).** For a church-level form filled through church postings (a treasury form, `filler: "treasury"`: the churches of the caller's current church postings, treasurer or assistant, as `POST /forms/{key}/periods/{period}/draft` counts them), a person posted to two or more churches gets one item per church and period. Each item is the usual shape, with `subject: {type: "church", id, name}`, its own `submission_id`, `answers_version`, `display_status`, `completeness_pct`, `closed` (that church's audited periods, L319.2) and its own bounds (that church's posting start, L194, and its `treasury_live_from`, L316.1.4). A church no longer listed shows only its started reports, as for one church (L83). Within the list's order (status, then due date, unchanged) the churches of one form and period follow by name. A person posted to one church gets the same items as before.
  - Not fanned out: access by district, zone or conference. A pastor, an associate, an officer or a delegate keeps one subject per form and level as before, and a church-level form filled through a pastorate (none today) still lists nothing when the district has several churches.
  - **`subject.name`** (new, additive): the church's name on every church subject (one church or several). District and zone subjects have no `name`.
  - Cost: the caller's posted churches are read once with their districts (one query, shared with the draft rule's lookups), and the churches' names and `treasury_live_from` in the one query the list already made; no query per church, form or period.
- **`GET /me/summary` (changed).** `reports_due` reads the same list, so it counts each church's unsent weekly reports. It carries no subjects; nothing else changes.
- **`GET /submissions?church=<id>` (new filter, list and `meta.months`).** Narrows the list to the reports of one church (`submissions.church_id`). A positive integer, else `422 validation_failed` (field `church`). As `district`: a caller who sees every report (`reports.view.all`, `reports.view.seen_by`, a conference delegation) may name any id, and an unknown id or another conference's church gives an empty list; anyone else may name only a church of their current church postings or a church whose district (the church's `district_id` today) they see by the `district` filter's rule (L191), else `403 forbidden` ("This church is outside your scope.", `cuc.errors.church_outside_scope`), an unknown id or another conference's church included. Within that, the caller's report scope decides the rows as for every filter. `grouped=1` ignores `church` (its tree and roster are by district).

### 9. Fill rights on a report (the app review's finding 7)
Older than the final finish (a G1 gap): the answer of a report said what its caller may do about a sent report (`can.edit`, `can.request_edit`) but not whether the caller may fill it, so the app opened an editable fill screen for anyone who could read a draft or a returned report, and the save then answered `403`.
- **`can.fill`** (new, boolean, additive) on `GET /submissions/{id}`, on the draft answer (`POST /forms/{key}/periods/{period}/draft`), on every action that answers with the report (`PUT /submissions/{id}`, `POST /submissions/{id}/submit`, `…/return`, `…/received`, `…/review`, `…/edits`, `…/sign-off`) and on the rows of `GET /submissions` and `GET /submissions/mine`: whether this caller may change the report through the fill screen now. It is the save's own rule (`PUT /submissions/{id}`), from one helper with `can.edit` and `can.request_edit`:
  - the report is `draft` or `returned` (a sent report changes only through `POST /submissions/{id}/edits`, `can.edit`);
  - the caller fills its subject (the `fill` policy: a treasury report's church among the caller's current church postings, treasurer or assistant, D63; another church-level report's district among the caller's pastorates; a district report the caller's own pastorate or a delegation, D38; a zone report the caller's zone);
  - its week is in no audited period (L315.4, L319.1).
  A reader (a pastor reading a church's draft week, an officer, a system owner, an auditor) gets `false` and the app shows the report read-only; a save from them is still refused (`403`). The send, the slips and the giving rules are unchanged.
- **`GET /my/forms` items: `can.fill`** (new, additive): the same for the caller's own item: `true` when no report is started yet (`submission_id` null) or the report is a `draft` or `returned`, and its period is not audited (`closed` null); `false` for a sent one or a closed one. My Forms lists only what the caller fills, so nothing else decides it.
- Cost: no query per row. The lists already read the edit requests and the audited marks for the whole page in one query each, and the fill rule reads the caller's postings through the request's posting memo; one report reads the caller's postings once.

### 10. The two-part cash book (D105)
**As built (2026-12-31).** The weekly cash book with the conference's fourteen funds and five local columns needs far more than an A4 landscape page at 8 pt (about 363 to 434 mm against 269 mm), so it prints in two parts, each with the room to keep every name and figure whole.
- **The definition key `print_parts`** (new, on a `repeating_table`; schema in `docs/form-definition-v2.md` 8). `church_weekly`'s cash book carries:
  ```json
  "print_parts": {
    "title_key": "cash_book",
    "figure": 9999999,
    "repeat": ["giver", "receipt_no"],
    "parts": [
      {"label_key": "trust_funds", "columns": ["receipt_total", {"fund_kind": "trust"}]},
      {"label_key": "offerings_local", "columns": [{"fund_kind": ["combined", "local"]}, "combined_lcb"]}
    ]
  }
  ```
  `repeat` lists the table's own columns every part repeats (a giver column brings its gender column, as it prints). A part's `columns` name the table's own columns by key, or the fund columns `columns_from` makes by their fund's kind (`{"fund_kind": "trust"}` or a list of kinds), so a fund the conference adds, or a local column, lands in its part without a new definition. Each part's columns print in the table's own column order, the repeated ones first. `label_key` and `title_key` name words under `cuc.print.parts` in the lang files (`label` and `title`, a `{en, lg?}` label, are the alternative); `figure` is the largest amount a money column must hold on one line. `DefinitionValidator` checks it where a definition is published (`invalid_print_parts`): only on a repeating table; `repeat` a non-empty list of the table's own columns; two or more parts, each with `columns` and one of `label_key` (a word that exists) or `label`; every column printed by exactly one of `repeat` and the parts; with `columns_from`, each fund kind (`trust`, `combined`, `local`) in exactly one part; a fund column chosen by its kind, never by its generated key; `figure` a positive whole number; no other keys.
- **When it splits.** The paper model decides per print: if the whole table's columns fit across the page at 8 pt (every figure and word whole, the header's words whole, the name column its 30 mm, and `figure` whole in every money column), it prints as one table, as before; else in its parts. With `figure` the decision does not depend on the week's amounts, only on the columns: CUC's funds always split; a conference with a few funds keeps one table. A compiled report and a model built with no page (none today) keep one table.
- **The blocks (additive).** For a split table, after the section's own `section_title`: per part, a `section_title` with `caption: true`, `title` "Cash book (1 of 2): Trust funds" / "Cash book (2 of 2): Offerings and local funds" (`cuc.print.parts.heading`, `:title (:n of :count): :part`; `heading_untitled` when there is no title), `part` (1-based) and `parts` (the count); then a `table` block with the same `section` and `block`, and `part` and `parts`. Every part after the first starts with a `page_break`, so line n of part 2 sits on its own sheet as line n of part 1. Each part has its own TOTAL row (`totals_label`, spanning the repeated columns), the same rows in the same order (a row prints in every part when any of the whole table's columns holds a value), and the same dotted rows up to `printed_rows`. **Clients that key the table blocks by `section` must read every table of the section** (keyed, they see the last part only).
- **Columns.** `church_weekly`'s part 1: Name, Gender M/F, Receipt Number, Receipt Total, then the trust funds in `money.fund_columns`' order (today Tithe, Camp Meeting Offering, 13th Sabbath, GC Session, Kireka Adventist Hospital (Eddwaliro), Prime Radio, Hope Channel TV Uganda, CUC Media Centre, ADRA). Part 2: Name, Gender M/F, Receipt Number, then the combined funds (Sabbath School, Birthday Thanks, Divine Offering), Camp Meeting Expense, Local Offering, the church's five local columns, and Combined Offering (LCB). The receipt total is in part 1 only: in part 2 it would need 268.6 mm of the 269 (**B30**). The cash book has no date column: the week's date is in the header (title block), as on the paper (**B31**).
- **Widths (ColumnFit).** Every money column of a part holds 9,999,999 on one line; a giver's name column gets at least 30 mm (`ColumnFit::NAME_MM`) as far as the page allows after every figure and header word, then the room other columns can give without a figure breaking or the header growing taller, so a name wraps at its spaces only, never inside a word. This applies to a giver column wherever it prints. Part widths at 8 pt: about 232 mm (part 1) and 250 mm (part 2) with 7-digit amounts and the name at 30 to 35 mm.
- **PDF, screen and Excel read the same blocks (D30).** The PDF prints each caption as a small heading (`h2.caption`, the table's size + 1 pt) and breaks the page before part 2. The Excel sheet stacks the parts: each heading on its own row (bold), its table with its header and its TOTAL row, and a row page break before part 2; the sheet's column widths follow the widest part. `GET /submissions/{id}/pdf?part=declaration` is unchanged. Nothing prints "late" (D53).
- **Data.** `FormSeeder` publishes the definition with `print_parts` as a new version of `church_weekly` (D45); reports filled in the older version print in one table, as they did. No migration, no new route, no stored data changes.

### Backend decisions while building the final finish (for the Lead, D89)
- **B22.** `ProposedFormsSeeder` and `forms:seed-proposed` stay (they publish nothing while `forms/proposed/` is empty), so a later proposal can use them.
- **B23.** The existing `period_audited` notice to the treasurers and pastors stays at the mark, because their weeks lock from that moment; the approval and the return are the new notices L342.1 names.
- **B24.** With P29 answered (D99), "KAH" names one fund, so it takes the roll-up L313.7's rule gives it (remitted, as the rest of the Remittances table).
- **B25.** System owners read the reports and the documents made from them. The workspace stays the officers' (its permission), the givers list is not a report, and audit work is not reading.
- **B26.** A change of `privacy.retention`'s action from `keep` to `anonymise` clears a confirmation, as a shorter period does: confirming "keep" never agreed to a removal.
- **B27.** Marks made before migration `300001` take `awaiting` from the column's default: they wait for the Executive Treasurer and keep their lock meanwhile. None exists on a production database (no weekly form was published before the final finish).
- **B28.** The Executive Treasurer may approve or return any awaiting mark of their conference, their own assignment's included: L342.1 names no separation, and an auditor's mark is always someone else's act. A returned mark stays in the table, soft-deleted with `status: "returned"`, so `GET /audit/periods?status=returned` lists it.
- **B29.** The audit log's redaction of report notes (L243.3) counts a system owner as a reader who cannot open the report, whatever its new grants: the notes are report content, and the portal's no-content sweep stands.
- **B30.** The receipt total prints in part 1 only (D105 allowed it in part 2 if it fit with room; measured at 268.6 mm of 269, it does not).
- **B31.** D105's "date" column: the cash book has none; the week's date prints once in the header, as on the paper, so the parts repeat the name and the receipt number.
- **B32.** A giver's name column gets its 30 mm in every print, not only in the parts, so the one-table print of a conference with few funds keeps names readable too; the one-table decision counts that room.

## Phase 11: the church treasurer's weekly flow and roll-ups (contract, 2026-12-30)

Design: `docs/p11/DESIGN.md` (L300 to L312). Schema: `docs/form-definition-v2.md` sections 3, 6.2, 6.4, 6.5, 7.3 and 8.7. Requirements: D1, D2, D3, D12, D13, D24, D32, D37, D39, D47, D50, D51, D53, D59, D63, D69, D72, D81, D91, D92, D93. **Status: contract, being built.** Every change is additive unless it says otherwise. The backend's own decisions while writing this contract are marked **(B1)** onwards and listed at the end of this section, for the Lead.

**Members' giving by name (D2, D51).** Every answer below that carries a giver's name, a cash-book row or a register row is shown only to the D2 roles for that church (its treasurer and assistant, the district's pastor and associates, the officers) and to auditors assigned to the church on that day. Anyone else gets `403` (or the masked shape where a route says so). Every such read writes one audit entry (`giving.view` for a report, `givers.view` for the givers list) holding ids and counts, never a name or an amount, and its answer is `Cache-Control: no-store, private` with no `ETag` (G1). The IT admin and the system owners never get these answers outside an approved intervention, where names are masked (D69).

**No payments (D12).** Nothing here moves money. "Remitted", "received" and the Official Use record are records of what happened at the bank and at the conference office.

**No "late" on paper (D53).** No PDF or Excel below prints "late", "on time" or "late banking". The app's lists and the exceptions list may say so.

**The weekly report is a proposal (D1, L300).** *Superseded by the final finish (D97): `church_weekly` is published by `FormSeeder`; see "Final finish" above.* `church_weekly` lives in `api/database/forms/proposed/` and is never published by `FormSeeder`, by a migration or by any route. Until the owner gives its contents, a production database has no weekly form, every weekly route below answers with empty lists, and the roll-up fields stay typed (no church can be live without weekly reports, L307.4).

### Roles and permissions (L310.1, design section 4)

New role `church_auditor` (label "Church Auditor"), per conference. Its accounts are created by the IT admin with `POST /admin/users` (`role: "church_auditor"`, no posting); auditors never self-register (`POST /auth/register` refuses the role). It must use the second sign-in step (it holds `giving.view`, L238.2). It is a content role (`AccountControl::CONTENT_ROLES`): an IT admin's create, reset, email or posting change on an auditor tells the holder and is listed for the officers.

New permissions, in `Access` and migration `2026_12_30_200006`:

| Permission | Held by | Lets |
|---|---|---|
| `givers.view` | treasurer, district pastor, associate, officers, auditor | read a church's givers list, within D2 (L303.3) |
| `givers.manage` | treasurer | add a giver, correct one, propose a merge (L303.2, L303.4) |
| `givers.merge.confirm` | district pastor, associate | confirm or refuse a merge (D93) |
| `givers.rights.log` | IT admin | log a giver's access or correction request (L303.6) |
| `givers.rights.carry_out` | district pastor, associate, officers | carry out a logged request: the export or the correction (L303.6, **B1**) |
| `treasury.workspace` | officers | the Executive Treasurer's workspace, read-only (L309) |
| `treasury.manage` | Executive Treasurer | the Official Use record, the church start dates (L305.4, L307.4, **B2**) |
| `auditors.assign` | IT admin, Executive Treasurer | assign auditors to churches or districts (L310.2) |
| `audit.findings.raise` | auditor, Executive Treasurer | raise a finding (L310.4, L309) |
| `audit.findings.answer` | treasurer | accept or dispute a finding |
| `audit.findings.confirm` | district pastor, associate | confirm a finding's outcome |
| `audit.periods.mark` | auditor | mark a church's month or quarter "Audited" (L310.5) |

The auditor also holds `giving.view` and `reports.export`. **Scope:** an auditor reads only the churches of their live assignments (`auditor_assignments`, an assignment to a district covering its churches as they are on each day) and, of those, only treasury reports (forms with `filler: "treasury"`). `ChurchPolicy::viewGiving` gains the auditor for those churches. The Executive Treasurer raises findings on any church (officers read every report).

### Shared shapes

```jsonc
// Giver (L303.1). Never carries a phone or an age group (D93).
{ "id": 14, "church_id": 3, "name": "Nakato Sarah", "gender": "F",   // "M" | "F"
  "notice_version": 2, "informed_at": "2027-01-09T08:14:00+03:00",
  "added_by": { "id": 51, "name": "…" }, "merged_into": null,          // or { "id", "name" }
  "anonymised": false, "created_at": "…" }

// A giver cell in the cash book (field type `giver`, L302.5)
{ "giver_id": 14, "name": "Nakato Sarah", "gender": "F" }   // or { "loose": true }

// Week totals by fund (roll-ups, L307)
{ "fund": "tithe", "kind": "trust", "group": null, "label": "Tithe",
  "amount": "1250000.0000", "remitted": "1250000.0000", "local": "0.0000", "currency": "UGX" }
```

Money is always a decimal string with four places (`"1250000.0000"`) and a `currency`, never a float. Dates are `YYYY-MM-DD` in the conference's calendar; times are ISO 8601.

### The givers list (L303, D32, D93, D47)

All routes below take a church the caller may read givers of (`givers.view`, and the D2 or auditor scope above); otherwise `403`.

#### `GET /churches/{church}/givers?q=&page=&per_page=&include_merged=0|1`
- Without `q`: the list, by name, 50 a page (`per_page` up to 200). Audited `givers.view` `{church_id, context: "list", rows}`.
- With `q` (2 to 100 characters): the type-ahead, up to 10 matches on the normalised name (case, accents, spaces and punctuation ignored), best first; merged and anonymised givers are left out. Audited once per person, church and hour (`context: "search"`), not once per key.
- Merged givers (`merged_into` set) are listed only with `include_merged=1`.
- `200 {data: [Giver], meta: {page, per_page, total}}`.

#### `GET /churches/{church}/givers/similar?name=`
"New giver" first lists similar names (L303.2): the same normalised name, or a Levenshtein distance of at most 2 on names of 4 characters or more (1 below), up to 10. Only the church's treasurer and assistant, who add givers, may ask (L315.5.1); anyone else `403`. `200 {data: [Giver]}`, `no-store`. Not audited separately (it is part of adding).

#### `GET /givers/notice?locale=`
The notice the treasurer reads to a new giver (D47): `200 {version: 2, text: "…", locale: "lg", placeholder: true}`. `placeholder` is true until the IT admin saves the owner's approved text (Q29). Needs `givers.manage` or `givers.view`.

#### `POST /churches/{church}/givers` (`givers.manage`, the church's treasurer or assistant)
`{name, gender: "M"|"F", notice_version, informed: true, similar_seen?: true}`
- `name`: 2 to 120 characters, one line.
- `informed` must be `true` (`422 consent_required`): the giver was told the notice and agreed.
- `notice_version` must be the current one (`409 notice_outdated {version}`), so the app shows the new text first.
- When similar names exist and `similar_seen` is not `true`: `409 similar_givers` with `details.similar: [Giver]`.
- `201 {giver: Giver}`. Audited `giver.create` `{church_id, giver_id, notice_version}` (no name).

#### `GET /givers/{giver}` · `PUT /givers/{giver}` (`givers.manage` for the PUT)
- GET: `200 {giver: Giver, merges: [MergeProposal]}`; audited `givers.view` (`context: "giver"`).
- PUT `{name?, gender?}`: a correction by the church's treasurer or assistant. Sent reports keep the name they were sent with (L302.5). `200 {giver}`. Audited `giver.update` `{fields: ["name"]}`. A merged or anonymised giver answers `409 giver_merged` or `409 giver_anonymised`.

#### Merges (D93, L303.4)
- `POST /churches/{church}/giver-merges` (`givers.manage`) `{keep_id, merge_id, note?}`: both givers of this church, different, neither merged nor anonymised (`422 validation_failed`); one open proposal per pair (`409 merge_pending`). `201 {merge: MergeProposal}`. The district's pastors and associates are told (`giver_merge_proposed`).
- `GET /giver-merges?status=pending|confirmed|refused|withdrawn&church=`: for a treasurer, their churches' proposals; for a pastor or associate (`givers.merge.confirm`), their districts' churches; for officers and auditors, the churches they read. `200 {data: [MergeProposal]}`, `no-store`. The reader's churches are filtered in the query, before the limit of 200 (L315.5.2). An answer that lists proposals writes `givers.view` (`context: "merges"`, `rows`) once for each church it lists, at most once an hour per reader and church, as the type-ahead does (L315.5.1, **B18**).
- `POST /giver-merges/{id}/confirm` · `/refuse {note}` (`givers.merge.confirm`, a pastor or associate of the church's district; `404` otherwise). Only a `pending` proposal (`409 merge_decided`). On confirm, B's `merged_into_id` becomes A; the list and future picks show A; sent reports keep B's name, and the ledgers and the register count B's rows under A. The proposer is told (`giver_merge_decided`).
- `POST /giver-merges/{id}/withdraw`: the proposer, while pending.
- MergeProposal: `{id, church_id, keep: Giver, merge: Giver, note, status, proposed_by {id, name}, proposed_at, decided_by, decided_at, decision_note}`.
- Every step is audited (`giver.merge.propose|confirm|refuse|withdraw`, ids only).

#### Rights requests (D47, D2 wins, L303.6)
- `POST /admin/giver-rights-requests` (`givers.rights.log`, the IT admin) `{type: "access"|"correction", church_id, giver_name, details?}`. `giver_name` is the name as the requester gives it (2 to 120 characters); `details` (up to 2000) says what to correct. `201 {request}`. The church's district pastors and associates are told (`giver_rights_request`). Audited `giver_rights.log`.
- `GET /admin/giver-rights-requests?status=` (`givers.rights.log`): the requests as logged, with their status and who handled them; never the giver's record, rows or amounts.
- `GET /giver-rights-requests?status=open|done|refused` (`givers.rights.carry_out`): the requests for churches the caller reads giving of.
- `POST /giver-rights-requests/{id}/match {giver_id}`: names the giver on the church's list the request is about (`giver_id` of that church).
- `GET /giver-rights-requests/{id}/export.{pdf|xlsx}` (an `access` request, matched): everything held about that giver: the list entry, merges, and every cash-book row of theirs (and of givers merged into them) with the Sabbath, receipt number and amount per fund. Audited `giving.view` (`context: "rights_export"`) and `giver_rights.export`.
- `POST /giver-rights-requests/{id}/correct {name?, gender?}` (a `correction` request, matched): corrects the list entry as `PUT /givers/{id}` does.
- `POST /giver-rights-requests/{id}/close {outcome: "done"|"refused", note}`: closes it; the IT admin sees the outcome and the note.
- Request: `{id, type, church {id, name}, giver_name, details, status, logged_by {id, name}, logged_at, giver_id, handled_by, handled_at, outcome_note}`. `giver_id` is null on the IT admin's list.

#### Retention (D47, L303.6)
- *changed* (L319.8): the run also anonymises the giver cells kept under `answers._meta.removed` (a version move's removed answers), in the report and its revisions.
- Setting `privacy.retention` (below) and the monthly command `privacy:retention` (schedule: the 1st at 03:30). Without `privacy.retention_confirmed` it only reports what it would anonymise (counts per church and year, in the scheduled-task log); it changes nothing.
- When confirmed, cash-book rows older than the period are anonymised: the giver cell becomes `{anonymised: true}` in the stored answers and revisions, the giver's name becomes empty with `anonymised_at` set when none of their rows is left inside the period; amounts and every total are kept. Audited `privacy.retention.run` `{rows, givers}`.
- The name goes from every copy the report keeps (L315.5.3): the stored answers, each revision's `answers` and `previous_answers`, the change log's old and new values, and the `old` and `new` of a finding's correction of that giver cell.
- `POST /admin/privacy/retention-confirmed {conference_id, confirmed: bool, note}` (`system.portal`, a system owner only): sets `privacy.retention_confirmed`. The IT admin's settings screen shows it read-only. Audited `privacy.retention.confirm`.
- **A shorter period needs a new confirmation (L315.5.3, D47, D55).** A `PUT /admin/settings` that lowers `privacy.retention.giving_rows.years` while `privacy.retention_confirmed` is `true` sets it back to `false` in the same transaction, audited `privacy.retention.confirm` `{confirmed: false, reason: "retention_lowered", years: {old, new}}` with the IT admin as the actor. Until a system owner confirms the new period, the run only counts. Raising the period keeps the confirmation.

### Settings (registry, `GET/PUT /admin/settings`, `settings.manage`)

| Key | Group | Type | Default | Rule |
|---|---|---|---|---|
| `money.fund_columns` | money | `fund_columns` | `[]` in the registry; CUC's 15 funds seeded (L304.1) | Changed: each `{key, label {en, lg?}, kind: "trust"|"local"|"combined", group?: string, order, active}`. `group` (`^[a-z][a-z0-9_]{0,31}$`) is required for `combined` and refused for the other kinds. A fund without `active` counts as active everywhere: the expansion, the analysis and the workspace (L315.6); `PUT /admin/settings` accepts a fund without `active` and stores it as `true` (L319.8). |
| `money.combined_local_pct` | money | integer | 50 | 0 to 100: the share of a combined group that stays in the local church budget (D92). Read at publish (`rows_from`). |
| `treasury.local_columns_max` | treasury | integer | 5 (*changed*, final finish; was 4) | 0 to 8: church-defined local funds (L304.2, P49). Read at publish. |
| `treasury.banking_days` | treasury | integer | 3 | 0 to 14: days after the Sabbath before a week with no slip is on the exceptions list (L305.5). |
| `treasury.declaration_total` | treasury | string | `total_bankings` | `^[a-z][a-z0-9_]{0,63}$`: the key of the weekly report's field that holds the declaration's total, read by the reconciliation (L309). A version with no such field shows `declaration: null`. |
| `treasury.usual_range.lookback` | treasury | integer | 12 | 6 to 52 final weeks. |
| `treasury.usual_range.min_weeks` | treasury | integer | 6 | 3 to 52; below it the check is silent. |
| `treasury.usual_range.mad` | treasury | integer | 4 | 1 to 10: the median ± this many MADs. |
| `treasury.usual_range.ratio` | treasury | integer | 2 | 2 to 10: and more than this times the median, or less than the median divided by it. |
| `privacy.giver_notice` | privacy | `localized_text` | placeholder (below) | `{en, lg?}`, up to 2,000 characters each. Each saved change makes a new version (`privacy.giver_notice_version`, read-only, starting at 1). |
| `privacy.retention` | privacy | `retention` | `{giving_rows: {years: 5, action: "keep"}}` (*changed*, final finish; was 7 years, `anonymise`) | Per record type; `years` 1 to 50; `action` `keep` or `anonymise`. Only `giving_rows` today. |
| `privacy.retention_confirmed` | privacy | read-only here | `false` | Set by a system owner only (above). |

The placeholder notice (English; Luganda left for the translation screen; *changed*, final finish, D101 and Q33: the system owners read giving, and nothing is removed; was "… the church treasurer, the district pastor, the conference officers and the church auditors. They are kept for 7 years after the year of the gift, then your name is removed. …"): "Your name, your gender and what you give are recorded by the church treasurer to keep the church's accounts. They are seen only by the church treasurer and assistant treasurer, the district pastor and associate pastors, the conference officers, the church's auditors and the system's owners. They are kept with the church's records; nothing is removed. (To be replaced by the conference's approved text.)"

New group `treasury` in `GET /admin/settings`, listed before `privacy`, which stays the last group.

### Church local funds (L304.2, P49)

- `GET /churches/{church}/local-funds` (anyone who reads the church's treasury reports; a system owner reads the home conference's, final finish §7): `200 {data: [{id, slot, label, status: "pending"|"approved"|"refused"|"retired", proposed_by, approved_by, approved_at}], max}`.
- `POST /churches/{church}/local-funds {label}` (the church's treasurer or assistant): takes the lowest free slot 1 to `treasury.local_columns_max` (`409 local_columns_full`). `201`. The district's pastors are told (`local_fund_proposed`).
- `POST /local-funds/{id}/approve` · `/refuse {note}` (a pastor or associate of the district, `reports.sign_off`): only `pending` (`409 local_fund_decided`).
- `PUT /local-funds/{id} {label}` (treasurer): a new name goes back to `pending`.
- `POST /local-funds/{id}/retire` (treasurer or pastor): frees the slot from the next week; past reports keep the label they printed with.
- A report shows the label of the slot's approved fund on its Sabbath; a slot with none is blank. Totals of local columns are local, never remitted.

### Form definitions (schema v2 additions, L302.5)

- **Expansion at publish.** `columns_from` and `rows_from` are expanded when a version is published (`FormSeeder`, `POST /design/forms/{key}/publish`, import) and in the builder's paper preview of a draft (`POST /design/forms/{key}/paper-preview`). `GET /forms/{key}` and every answer that sends a version's definition send the expanded document, so the app never reads the fund setting to draw a form. The expanded section keeps `columns_from` / `rows_from` for the builder, and each generated element carries `"generated": true`.
- **Expansion keys (B3).** Besides section 6.4 of the schema:
  - `columns_from.after` (a column key): the fund columns go after that column (default: at the end).
  - A column or table row with `"sum_of_funds": "all"|"trust"|"local"` gets a generated `calc`: in a repeating table, the row's fund cells (`all`: every fund and local column; `trust`: the trust funds plus the remitted share of each combined group; `local`: the local funds, the local columns and the local share); in a `table`, the same over the totals of the table named by `rows_from.of`.
  - `"combined_local": true` (column or row): the local share of each combined group, `sum(group) − round(sum(group) × (100 − pct) / 100, places)`.
  - *changed* (L319.4, D92): `places` is the decimal places of the conference's default currency in the currencies list when the version is published (UGX: 0; 4 before L319), kept in `columns_from.expanded.share_places` and `rows_from.expanded.share_places`. The remitted share (`sum_of_funds: "trust"`, the combined row) rounds half away from zero to `places`; the local share is the total minus it, so the two add up in the currency's own units (1,001 at 50%: 501 remitted, 500 local). The week totals split a combined group with the version's `share_places` (4 for a version without it). *New* (L321.2): the group line is rounded once; its funds' remitted lines are allotted from it by largest remainder (each fund's share rounded down to `share_places`, the units left one each to the funds with the largest fractional part, ties in the fund list's order), so they add up to the group line; a fund's local line is its total less its remitted line (two funds of 1,001 at 50%: group 1,001 remitted, funds 501 and 500). A version with 4 places splits each fund on its own, as before. The formula language is unchanged.
  - `seed_rows_from: {setting: "money.denominations", column: "<key>"}` on a repeating table: expanded into `seed_rows` (one row per note and coin of the conference's currency, largest first, the value in that column, read-only). A new draft starts with those rows (the cash declaration's fixed denominations, D29).
- **`rollup` on a matrix row (B4).** Besides section 6.5, a matrix row may carry `rollup: {fund|kind|group, measure, parts: {<column key>: <part>}}`: each listed cell of that row is filled (stewardship_q's tithe and offering, m1 to m3). Each key of `parts` must be a column of that matrix, and a matrix row's `rollup` is allowed only in a matrix inside `blocks`, whose block names the church it reads; else `invalid_rollup` (L315.5.13).
- **Labels with `{local_pct}` or `{remitted_pct}` (L315.5.12).** The expansion keeps such a label as written in `label_template: {label, pct}` and fills `label` with the version's own percentage (`money.combined_local_pct` when it is published). Publishing again after the setting changed fills `label` again from the template. A label changed in the builder (it no longer equals its template filled with `pct`) becomes the new template; a label without a token keeps no template. A section `title` holding a token is kept the same way in `title_template: {label, pct}`. Every answer that sends a definition sends `label` filled, so the app reads `label` as before (**B19**).
- **Server-check `params` (L315.5.13).** `usual_range` takes only `of` (a section key of the form), `lookback` (6 to 52), `min_weeks` (3 to 52), `mad` (1 to 10) and `ratio` (2 to 10), the numbers integers. Another key or value is `invalid_server_check`.
- **`pages[].orientation` (B5).** Not added: dompdf cannot change orientation inside one PDF. The weekly report prints landscape throughout, the declaration starting on its own page (P45 stays open). **The cash declaration alone, portrait as its paper (the Lead, B5):** `GET /submissions/{id}/pdf?part=declaration` prints, from the same paper model, the blocks from the declaration's page to the end, in portrait: one dompdf document per orientation, no new library. The declaration's page is the first `section_title` with `letterhead: true` (the weekly report's page 2, P54): its title becomes the document's `title` (printed under the letterhead) and the cash book's `title_block` is left out, since the declaration prints its own DATE, CHURCH and DISTRICT. A form without such a page starts at its first section with `page_break_before` (the letterhead page is looked for first, L315.6). `422` when the form has neither. Same permission, scope and audit (`submission.export`) as the whole PDF.
- Validation codes as the schema names them: `invalid_sign_off_requires`, `invalid_giver_column`, `invalid_columns_from`, `invalid_rows_from`, `invalid_rollup`, `invalid_server_check`. The keys of B3 and B4 report `invalid_columns_from`, `invalid_rows_from` and `invalid_rollup`.

### The proposed weekly report, `church_weekly` (L300, L302, design section 3)

Not published anywhere but test and screenshot databases (`ProposedFormsSeeder`, which refuses production, a set `DB_URL`, and any database whose name is not a scratch name, as `tools/e2e-enrol-second-step.php` checks: `cuc_v3_pNshots`, `cuc_v3_e2e…`, `cuc_v3_testing` or `cuc_v3_testing_<suffix>`). Its keys, for the app's screens (all `"proposal"` marks are in `_notes`):

| Section | Layout | Content |
|---|---|---|
| (document) | | `title` "Church Treasurer's Cash Book" (P47); `header`: `church_name` "SDA Church" (`church.name`), `sabbath_label` "Date" (`period.label`; the paper's "Month:" is left out, P46); `notes` "The pastor confirms after the deposit slip is attached." (Note 2, printed after the declaration's signatures; Note 1 is not printed, P60); `pages`: page 1 the cash book (`head` to `official`), page 2 "LOCAL CHURCH TREASURY CASH DECLARATION FORM" (`decl_head` to `sign_decl`, P54) |
| `head` | fields (no title) | `book_no` (text, "B No.", P48) |
| `cash_book` | repeating_table (no title), `personal_data: "giving"`, `columns_from`, `totals_label` "TOTAL" | `giver` (giver, "Name", `gender_label` "Gender M/F"), `receipt_no` (integer, "Receipt Number"), `receipt_total` (calculated, `sum_of_funds: "all"`), then `fund_<key>` per active fund and `local_1`…`local_4`, then `combined_lcb` (calculated, `combined_local`, "Combined Offering (LCB) 50%"); every money column `total: "sum"` |
| `participants` | fields (no title) | `participants` (calculated, `countdistinct($cash_book.giver)`, "Total No. of Participants") |
| `remitted` | table (no title; columns "Trust Funds Remitted", "Shs."), `rows_from` trust and combined, `of: "cash_book"` | `trust_<key>` per trust fund, `trust_<group>` "Combined Offerings - 50%", `total_remitted` ("Total Remitted", `sum_of_funds: "trust"`) |
| `funds_remitted` | table (no title; columns "Funds Remitted", "Shs.") | `cash` "Cash", `bankslips_cash` "Total Bank slips (Cash Deposits)", `bankslips_cheques` "Total Bank slips (Cheques)", `cheques_total` "Total Cheques" (currency), `grand_total` "Grand Total" (calculated, `blank_as_zero`: a blank line counts as 0) |
| `sign_cb` | sign_off (no title) | `treasurer` ("Church Treasurer"), `pastor` ("Church Pastor"); the District Treasurer and Conference Auditor rows are left out (D3, P53) |
| `statement` | table (no title; columns "Statement of Local Church Funds (Church Offering, Building Funds etc)", "Shs.") | `brought_forward` (currency, `default_expr: prev($balance_end)`), `received_week` (`sum_of_funds: "local"`), a blank row, `statement_total` "TOTAL", `less_payment` (currency), `balance_end` (both totals `blank_as_zero`), a heading row "Break Down", `cash_in_hand`, `cash_at_bank` |
| `official` | sign_off (no title) | `conference_receipt` ("For Official Use Only") |
| `decl_head` | fields (no title; starts page 2) | `decl_date` "DATE", `decl_church` "CHURCH", `decl_district` "DISTRICT" (auto: `period.label`, `church.name`, `district.name`; P55), `receipt_from` "Receipt No. From", `receipt_to` "To" (calculated, min and max of the receipt numbers) |
| `cash` | repeating_table (no title), `seed_rows_from`, `totals_label` "TOTAL CASH" | `denomination` (read-only, "DENOMINATION (UGX)"), `qty` (integer, "QTY"), `amount` (calculated, "AMOUNT") |
| `other_currencies` | repeating_table, "OTHER CURRENCIES (e.g. KES, USD)" | `currency` (text, code), `denomination` (text), `qty`, `amount` (decimal, in that currency), `amount_ugx` (currency, what the bank credited, L312) |
| `cheques` | repeating_table, "CHEQUES/EFT/MOMO", `totals_label` "TOTAL CHEQUES/EFT/MOMO" (P57) | `kind` ("TYPE", single_choice `cheque`, `eft`, `momo`), `reference` (text), `amount` (currency) |
| `decl_totals` | fields (no title) | `total_trust` "Total Trust Funds", `total_local` "Total Local Funds", `total_bankings` "TOTAL BANKINGS" (calculated: `sum(sumcol($cash.amount), sumcol($other_currencies.amount_ugx), sumcol($cheques.amount), 0)`, the money counted, 0 when nothing is counted, so `declaration_vs_cash_book` warns on a week with a cash book and no declaration; P58) |
| `slips` | fields (no title) | `deposit_slips` (attachment, several files; not on the paper) |
| `sign_decl` | sign_off, "Declaration of Treasury Team" | `treasurer` ("TREASURER'S NAME"), `pastor` ("PASTOR'S NAME"); the Stewardship Leader, First Elder and treasury team lines are left out (D3, P59) |

**A row reads its own row (L325).** In every table (the cash book, the declaration's cash, other currencies and cheques here; any matrix or church table), a calculated cell such as `receipt_total` (`sum_of_funds`) or `combined_lcb` (`combined_local`) reads each fund of its own row only: a fund the row leaves blank counts as blank (0 where `blank_as_zero`), never another row's or `_totals`' figure. The `rows_from` and `sum_of_funds` table rows read whole columns with `sumcol($cash_book.<column>)`, which already left `_totals` out.

**`participants` (L322.1).** `countdistinct($cash_book.giver)` counts the named givers of the cash book: a giver cell reads as its giver's id and a loose-cash, masked or anonymised cell as blank (L302.5), whether the stored cash book is a list or carries its `_totals` row; a record that reaches `countdistinct` is one entry, never split into its values (docs/formula-spec.md). The value is calculated and stored at each save, so a report saved before L322 shows the corrected count once it is saved again.

`sign_off_requires: ["attachment:deposit_slips"]`. Checks (all warnings, L306): `declaration_vs_cash_book`, `total_bankings`, `receipts_repeated`, `receipts_gap_within`, `receipts_follow_on` (`min = prev(max) + 1`), `statement_brought_forward`, `statement_breakdown`, and the server check `usual_range`.

### Submissions (changed)

#### `POST /submissions/{id}/submit` (changed, D63, L305.1)
- The send lock is built (`409 already_sent {name}`, `details.sent_by {id, name}`, `sent_at`). Unchanged: either treasurer may still edit within the window.
- A weekly report may be sent without a deposit slip. The answer's `sign_off.deposit_slip_missing` is then `true`.
- Server checks run here and at `POST /submissions/{id}/preview`. Their violations look like formula warnings (`{id: "usual_range.<fund key>", code: "usual_range", severity: "warning", message, server: true, meta: {fund, amount, median, low, high, weeks}}`) and are acknowledged by id with a note, as every warning (L306).

#### `GET /submissions/{id}` and every answer that presents a report (changed, additive)
`sign_off` gains, on forms that require sign-off:
```jsonc
"sign_off": {
  "treasurer": {"by": "…", "at": "…"} | null, "pastor": … | null, "finalised_at": "…" | null,
  "requires": [{"condition": "attachment:deposit_slips", "met": false}],
  "deposit_slip_missing": true,
  "conference_receipt": {"received_by": "…", "date": "2027-01-12", "receipt_no": "R-0042",
                         "recorded_by": {"id": 7, "name": "…"}, "recorded_at": "…"} | null,
  "audited": {"by": "…", "at": "…", "period": "January 2027"} | null
}
```
`can.sign_off` (L316.1.1) is true only while the report is sent, its pastor has not confirmed it (`sign_off.pastor` is null) and it is not final (`finalised_at` is null), its period is not audited (L315.4), and the caller is a pastor or associate of its district with `reports.sign_off`. An edit that clears the pastor's confirmation (N4) makes it true again.

`can.edit` and `can.request_edit` (here and on list rows) are false for a week in an audited period (L319.1, L315.4), and `POST /submissions/{id}/edit-requests` answers `409 period_audited` with `details {by, at}`, as an edit does: nothing reopens an audited period.

`closed` (new, L322.2; here and on every `GET /submissions` row): `"period_audited"` when the report is a treasury report and its Sabbath (its period's start for another cycle) falls in a period its church has marked audited (L310.5), else `null`. The rule is My Forms' (L319.2), so the two never disagree. The app's History shows such a week as closed, opens it read-only and does not keep it on the device. It changes nothing a refusal answers: the edits, returns and confirmations of such a week answer `409 period_audited` as above.

`dropped_rows` (new, L334; changed, L335; only in the answer of `PUT /submissions/{id}`, the draft save, including the offline queue's replays and a save across a version move): which rows of each repeating table the save dropped as fully blank (L327.2: no input cell holds a value; `_row`, calculated and read-only cells do not count; seeded rows and derived tables are never dropped). An object keyed by table path, `<section>` or `<section>.<block>.<table>` inside a `blocks` section; each value lists the `_row` ids of the dropped rows, in the order they stood. `{}` when no row was dropped. Example: rows [A, B, C] with B cleared answer `"dropped_rows": {"cash_book": ["k3x9m2p7qa"]}` (B's id) and the stored rows are [A, C]. The rows a drop moved are not listed (they count as changed for the conflict check, L330.1). A `409 draft_conflict` answer carries the same object as `error.details.dropped_rows` (with `paths` and `answers_version`), since what merged is stored with those rows dropped.

**Row ids (`_row`, L335).** Every row of a `repeating_table`, inside a `blocks` section too, holds `_row`: 10 characters of `[a-z0-9]`, random, holding nothing about the row's content or giver. The app makes one when it adds a row; on every save (a draft save, an edit, a version move) the server keeps a valid id the client sends and gives a new one to any row without one, so stored rows gain ids, and two rows of one table never share an id (a repeated id gets a new one). It is not an input: it never counts as a filled cell, is never shown, printed or exported (paper, PDF, Excel, roll-ups, the register, the analysis), and every reader skips it as it skips the other `_` keys. Matrices and church tables keep their fixed row keys and have no `_row`. `GET /submissions/{id}` and every answer with `answers` include it.

**Row paths (L335).** In `changed_paths` and `resolved_paths`, a segment `~<id>` names a repeating-table row by its `_row` at the row's place: `cash_book.~k3x9m2p7qa.fund_tithe` (a cell), `cash_book.~k3x9m2p7qa` (the whole row), and inside blocks `<section>.<block>.<table>.~<id>[.<column>]`. A path has at most 5 segments, each `[A-Za-z0-9_]+` or `~[a-z0-9]{10}`.
- A whole-row path writes the row the client's answers hold under that id; when the table holds no row with that id, the row is added at the end.
- A whole-row path whose row is absent from the client's answers removes that row, and a cell path whose cell is absent removes that cell (as for index paths).
- A cell path to an id the table does not hold, while the client's answers still hold that row, is not written: the row was removed by someone else. The save keeps everything else and answers `409 draft_conflict`; that path is in `error.details.paths` as `{path, reason: "row_removed", theirs: null, mine, by, at}` (`by` and `at` name the removal when it was recorded, else null), and `error.details.removed_rows` is `{"<table path>": [ids]}` (every 409 has `removed_rows`, `{}` when none). The client restores the row by sending it as a whole-row path, or leaves it removed.
- The conflict check (D66) records and compares id paths as they are, with the usual overlap of one path inside another: a row another person added, cleared, removed or moved never conflicts with an edit of another row, and an edit of the same cell does. **Index paths for repeating rows are deprecated (L336.2):** they are still accepted, with L330.1's moved rows, for compatibility only; clients send `~<id>` paths, and every stored row has an id (migration `2026_12_30_200008_name_repeating_rows`).

**Text (L335).** A draft save stores `text` and `long_text` answers as typed, leading and trailing spaces included (still cut to 500 and 5,000 characters); `''` is still empty. Text is trimmed when the report is sent (`POST /submissions/{id}/submit`) and in an edit of a sent report (`POST /submissions/{id}/edits`); a text that is only spaces is then empty. Numbers, dates, months and choices are coerced as before.

`?for=offline` (new, L318): the offline store's read of a report it keeps (L219.2). When the answer shows giving to the caller (D2, D24, D51), the `giving.view` entry it writes has `meta.context: "offline_store"` ("Stored for offline" on the audit screens) instead of `submission.show`; opening the stored copy later writes nothing. The parameter changes only the audit context: who may read, what is masked and the refusals are as without it, an answer that shows no giving writes no entry, and a value other than `offline` is ignored (the read is `submission.show`). It records no `auto` receipt (L320.3): a store read is not an opening (D75). The answer stays `Cache-Control: no-store` with no ETag (G1).

`church_rows[]` (every report with church rows, L316.3.1) adds `weekly`: `{weeks_final, weeks_expected}` when the server fills any of that church's figures in this report from its weekly reports (a key of `rollups` names a row or a block of the church), else `null`. `weeks_final` counts the church's final weeks whose Sabbath falls in the report's period; `weeks_expected` is the number of Sabbaths in the period. The app's Church by church chip reads it: "From weekly reports", "`weeks_final` of `weeks_expected` Sabbaths confirmed". `status` keeps its rule (the cells the church row holds), with the figures the server fills from the weekly reports counted as held (L319.8: a church row the weekly reports fill is "filled" in the app's n of m). **Routing (L319.3):** `rollups` and `weekly` are built only from the sections the viewer is routed (`definition.sections`); a viewer who does not get a section gets none of its `rollups` keys, and a church whose filled figures are all in such a section has `weekly: null`.
```jsonc
"church_rows": [{"church_id": 3, "name": "Bunga Central", "status": "in_progress", "weekly": {"weeks_final": 9, "weeks_expected": 13}},
               {"church_id": 4, "name": "Kansanga", "status": "not_started", "weekly": null}]
```

`attachments` (every report) lists each file as `{id, field_key, mime, size, banking_date, amount, currency}`. The last three are set on a slip (a file of a field named in the version's `sign_off_requires`) and `null` on other files:
```jsonc
"attachments": [
  {"id": 31, "field_key": "deposit_slips", "mime": "image/jpeg", "size": 184220,
   "banking_date": "2027-01-11", "amount": "1250000.0000", "currency": "UGX"},
  {"id": 12, "field_key": "minutes", "mime": "application/pdf", "size": 90211,
   "banking_date": null, "amount": null, "currency": null}
]
```

**The locked marker (L307.4).** `rollups` is present on every report whose version has `rollup` fields (`{}` when none is filled today). It holds one entry for each field the server fills, keyed by the field's answer path. The paths are those of `answers` and of the N/A marks: `section.field`, `section.<row key>.column` in a church table, and `section.<block key>.<sub-section>.<row>.<column>` in a block's matrix.
```jsonc
"rollups": {
  "tithe.church_3.m2_received": {"value": "3500000.0000", "currency": "UGX",
                                 "weeks_final": 3, "weeks_expected": 4, "locked": true}
}
```
- A field is filled, and listed, only for a church whose `treasury_live_from` is on or before the period's start. A district scalar needs every church of the district to be live. The other fields are typed as before and are not listed.
- `locked` is always `true`. The app shows the field read-only, with "from the treasurer's weekly reports: `weeks_final` of `weeks_expected` Sabbaths confirmed". `value` is the exact 4-place sum; `answers` holds the same figure as a number.
- **On a draft,** the server fills these fields on every save, at the dry run and at the send. A value typed into a locked field is **ignored, with a warning**, never replaced silently. `PUT /submissions/{id}` and `PATCH /districts/{district}/churches/{church}/monthly` answer `200` with `rollup_ignored` next to their other keys: `[{path, typed, value}]`, where `typed` is what was sent and `value` is the 4-place figure the server kept. The list is empty when nothing was ignored, and it is present only on forms with `rollup` fields.
```jsonc
{"submission": {…}, "rollup_ignored": [{"path": "tithe.church_3.m2_received", "typed": 3400000, "value": "3500000.0000"}]}
```
- **On a sent report,** `rollups` shows today's sums, and `answers` keep the figures that were sent. An edit (`POST /submissions/{id}/edits`) whose `changed_paths` names a locked path, or a path inside or around one, answers `422 rollup_locked` with `details.paths` (the locked paths named). A finding's correction on a locked path is refused in the same way.
- The paper prints the value, with no note.

#### Church rows and blocks come from the server (L315.2)
`_church_id` and `_church_name` of a church-table row or a block are never taken from the client. `PUT /submissions/{id}`, `POST /submissions/{id}/edits` and `PATCH /districts/{district}/churches/{church}/monthly` keep what the server stored: the rows it made from the register when the draft was opened (the churches listed in the district on the period's first day), and the whole-district block. A row or a block whose key is not in the report's stored structure is dropped from the save, with nothing said. The roll-up fill reads a church row or a block only when its church is the report's own church, or is listed in the report's district on the period's first day; any other row is typed as before and is not listed in `rollups`.

#### `POST /submissions/{id}/sign-off` (changed, L305.2)
`409 deposit_slip_required` with `details.field: "deposit_slips"` while a condition of `sign_off_requires` is not met. Unchanged otherwise. When both sides have confirmed, the week's totals are written (L307.1).

#### Attachments (changed, L305.2)
- `POST /submissions/{id}/attachments` takes `banking_date` (`YYYY-MM-DD`, on or after the Sabbath's week start, not in the future) and `amount` (decimal string, at most 4 places, greater than 0) for a field named in the version's `sign_off_requires`, where both are required. Such a field also accepts files after the report is sent, until it is final (`409 finalised`); adding one never clears a confirmation. `201 {attachment: {id, field_key, mime, size, checksum, uploaded_by, created_at, banking_date, amount, currency}}`.
- `PATCH /attachments/{id} {banking_date?, amount?}`: whoever may fill the report (its treasurers), on a slip field only (`422` otherwise), until final (`409 finalised`) and outside an audited period (`409 period_audited`).
- `DELETE /attachments/{id}`: a slip may be removed until the report is final; an audited period refuses (`409 period_audited`).

#### `PUT /submissions/{id}/conference-receipt` (new, `treasury.manage`, L305.4)
`{received_by, date, receipt_no}` (`received_by` up to 120 characters, the person at the office; `date` not in the future; `receipt_no` up to 40). On a sent treasury report of a form whose definition has a `conference_receipt` sign-off entry. It never re-opens the report, clears a confirmation or makes a revision. `200 {sign_off}`. `DELETE` clears it. Audited `treasury.receipt.record|clear`.

#### Edits and audited periods (L310.5)
`POST /submissions/{id}/edits`, an edit granted by an edit request and `PUT /submissions/{id}` on a sent report answer `409 period_audited {by, at}` when the report's Sabbath (or its period's start) falls in a period its church has marked audited. Nothing changes it after the mark (L313.3): an audit adjustment is refused in the same way (`POST /findings/{id}/confirm` below), and so is a new finding's correction (B15).
- **Nothing reopens an audited period (L315.4).** On a treasury report whose Sabbath falls in a period its church has marked audited, these answer `409 period_audited {by, at}`: `POST /submissions/{id}/return` (its `can.return` is `false`), `POST /submissions/{id}/sign-off` and every other path that would clear a confirmation, `POST /forms/{key}/periods/{period}/draft`, `PUT /submissions/{id}` on a draft or a returned report, and `POST /submissions/{id}/submit`. A pastor may still return a final week of a period that is not audited (N4); the return clears the confirmations and the week stops counting until it is final again.

#### `PUT /admin/structure/churches/{church}` (changed) and `PUT /treasury/churches/{church}/live-from` (new)
`treasury_live_from` (`YYYY-MM-DD` or null) per church (L307.4): the IT admin sets it through the structure route (`structure.manage`), the Executive Treasurer through the new route (`treasury.manage`). Churches carry `treasury_live_from` in `GET /admin/structure/tree` and `GET /districts/{id}`. Audited `church.treasury_live_from`.

### Roll-ups (L307)

- **Written on finalising.** When a weekly report is final (both confirmations), one row per fund (and one per combined group) of its sent version is written to `treasury_week_totals`. An edit or a return that clears a confirmation marks them `is_final = false`; a new confirmation writes them again. An audit adjustment writes them again (L310.4).
- **Read by sums.** A month, quarter or year is the sum of the final rows whose Sabbath falls in it (a Sabbath counts in the month it falls in; the fiscal year by `calendar.fiscal_year_start_month`), in one query, in `DECIMAL(20,4)`, per currency.
- **`rollup` fields.** A field with `rollup` is filled from those sums for the subject church (or the church row's `_church_id`, or every church of a district for a district scalar), only for a church whose `treasury_live_from` is on or before the period's start (`rollups` above). Before that date the field is typed as today.
- **New versions of the four shared forms (L313.7).** `rollup` is added only to a field whose label names exactly one fund, kind or group of the fund list; nothing else changes (labels, layout, checks, order). They are published by `FormSeeder` as a new version applying from the next period (D45); their owner units approve them in the builder as any change (L162). A church is affected only from its `treasury_live_from`. The measure follows the label: "Remitted" and the Remittances table read `remitted`, which for a trust fund equals `total` (B17).

  | Form | Field (answer path) | `rollup` |
  |---|---|---|
  | `church_tithe_q` | `tithe.<row>.m1_received`, `m2_received`, `m3_received` | `tithe`, `total`, `month_1` to `month_3` |
  | `church_tithe_q` | `tithe.<row>.m1_remitted`, `m2_remitted`, `m3_remitted` | `tithe`, `remitted`, `month_1` to `month_3` |
  | `stewardship_q` | the row `tithe_returned` of `church.<block>.tithes` ("Total Tithe Returned") | `tithe`, `total`, `parts` `m1`, `m2`, `m3`: `month_1` to `month_3` |
  | `church_monthly` | `stats.<row>.tithe_ytd` ("Tithe performance of the quarter") | `tithe`, `total`, `period` (the quarter, D72) |
  | `church_monthly` | `stats.<row>.kireka_ytd` ("Kireka Adventist Hospital {qs} – {qe} {y}") | `kireka_hospital`, `total`, `period` |
  | `church_monthly` | `stats.<row>.camp_offering_ytd`, `camp_expense_ytd` ("Camp meeting Offering {y}", "… Expense {y}") | `camp_meeting_offering`, `camp_meeting_expense`; `total`, `ytd` (their running total for the year, D72) |
  | `monthly_financial` | `remittances.<row>.tithe`, `camp_off`, `sabbath_13`, `prime`, `hope_tv`, `adra` | `tithe`, `camp_meeting_offering`, `thirteenth_sabbath`, `prime_radio`, `hope_channel` (final finish §4: `hope_tv` folded into `hope_channel`), `adra`; `remitted`, `period` |

  Left typed, for the owner: `stewardship_q` "Total Offering Given" and `church_monthly` "Offering Performance" (an offering is not one fund or group of the list); `monthly_financial` "Combined offering" (whether it is the whole offering or the half remitted is not written down) and "KAH" (its expansion is P29); `church_tithe_q` "Quarterly Target" (targets stay with the officers, L313.8).
- **Dashboard figures (D81, L313.6).** A money figure of `dashboard.figures` may be `{source: "treasury", fund?|kind?|group?, measure}` instead of a form field, except `tithe_target` (targets stay with the officers, L313.8: `422 validation_failed`, field `values.dashboard.figures`, "tithe_target: a target is not read from the weekly reports."). `GET /dashboard` (every view, and the Homes built from it) sums such a figure from the final week totals of the churches in view, in the conference's default currency, exact to 4 places:
  - **Month by month.** A Sabbath counts in the month it falls in. A church counts for a month when its `treasury_live_from` is on or before the month's first day (L307.4, as a roll-up field's period start). A church that is not live adds nothing: a figure has one source, so the form figure of a church not yet live is not mixed in, and a conference points a figure at the weekly reports once its churches are live.
  - **Windows.** A treasury figure is `source_cycle: "monthly"` in every range: `month` is the month, `quarter`, `ytd` and `year` the months inside the window. `tithe_received_m1` to `_m3` (and `tithe_remitted_m…`) from the weekly totals read the first, second or third month of a quarter. The charted quarters (`spark`) sum each quarter's months; a target's progress counts the months inside the target's quarter.
  - **Who sees it.** On the department view such a figure shows when the caller's units may see a weekly treasury form (owned by, sent to or ticked for one of them, L198's rule, B16).
  - `GET /reports/church-figures` and the district quarter tab read form figures only: a treasury figure there has no source (null, as a figure missing from the setting).

#### `GET /treasury/rollups?church=|district=&from=&to=&by=week|month|quarter|year&fund=` (new; `treasury.workspace`, or the D2 and auditor scope of the church or district)
`from` and `to` are required (`YYYY-MM-DD`); `by` defaults to `month`. A bucket is a calendar month, a calendar quarter, a calendar year or, for `week`, one Sabbath (its `from` is six days before it, clipped to `from`); the first and last buckets are clipped to the range. With neither `church` nor `district` the sums cover every church the reader may see. `403` when the reader sees none of them.
```jsonc
{"data": [
   {"period": "2027-01", "from": "2027-01-01", "to": "2027-01-31", "church_id": 3,   // null unless `church=`
    "totals": [
      {"line": "fund", "fund": "tithe", "kind": "trust", "group": null, "label": "Tithe",
       "amount": "1250000.0000", "remitted": "1250000.0000", "local": "0.0000", "currency": "UGX"},
      {"line": "fund", "fund": "sabbath_school", "kind": "combined", "group": "combined_offering", "label": "Sabbath School",
       "amount": "30001.0000", "remitted": "15000.5000", "local": "15000.5000", "currency": "UGX"},
      {"line": "group", "fund": "combined_offering", "kind": "combined", "group": "combined_offering", "label": "Combined Offerings",
       "amount": "30001.0000", "remitted": "15000.5000", "local": "15000.5000", "currency": "UGX"}
    ],
    "weeks_final": 3, "weeks_expected": 4}
 ],
 "currency_totals": {"UGX": "1280001.0000"}}
```
`weeks_final` counts the bucket's final weeks whatever the `fund` filter (L315.6): a week with nothing for that fund still counts as confirmed.
`totals` is the WeekTotal shape with `line`: one `fund` line per fund with final weeks in the bucket (in the setting's order; `fund=` keeps that fund only), then one `group` line per combined group, which repeats its funds with the shares rounded as the paper's "Combined Offerings − 50%" row. Sum the `fund` lines for an amount; take a group's shares from its `group` line. A church's own local fund columns are `fund: "local_<n>"`, `kind: "local"`, labelled "Local fund <n>". `currency_totals` sums the `fund` lines' amounts of the whole range per currency. `weeks_expected` is the Sabbaths of the bucket times the churches counted. No names.

### Derived reports (L308)

#### `GET /treasury/register?church=&period=` · `…/register.pdf` · `…/register.xlsx` (new)
The tithe and offering register (#19) for a month or quarter period (`period` a monthly or quarterly period id; P61). D2 and auditor scope of the church only; audited `giving.view` (`context: "register"`). One row per giver (merged givers counted under the one kept; loose cash on one row "Loose cash"), with the giver's gender in "Sex", "Age" blank (D93), and the totals per fund from the final weeks. JSON: `{document: {organisation, title, lines, tables: [{caption, head, align, rows, foot}], orientation}, meta {church, district, period, weeks_final, weeks_expected, givers}}`; the PDF and the Excel print that same document (one model, D30). Columns in the paper's order: `#`, Member's Name, Age (blank), Sex, then each fund column of the cash books, totals in the footer. `lines` carry the heading "Total Members Involved in Tithes and Offerings: <givers>" (correction 79). Only final weeks count.

#### `GET /treasury/analysis?district=&year=` · `…/analysis.pdf` · `…/analysis.xlsx` (new)
The Sabbath collections analysis (#20) of a district for a fiscal year: one block per church, month columns and a total, an amount row and a variance row "<fund> Variance" (month-on-month change in percent, two places with no `%` sign as the printout shows it; blank where a month has no figure or a figure of 0, or the month before has none or 0, never -100.00: corrections 81, 82) per fund of the setting with `active` (P67, P68, D91), and a total row. No names. JSON: `{document, meta {district, year, from, to, churches}}` as the register; `year` is the calendar year the fiscal year starts in. Open to `treasury.workspace`, the district's pastors and associates, auditors of its churches, and members of the unit that owns a weekly treasury form (a unit posting live today; never an IT admin or system owner, D37). Else `403`. Not audited as giving. The document's title is "<short name> Sabbath Collections District Analysis": the message's token `{org_short_name}` is the setting `org.short_name` (L313.5, rule 10); with no short name the title starts at "Sabbath".

### The Executive Treasurer's workspace (L309, `treasury.workspace`, read-only)

Every route takes `district`, `church` (ids) and `from`, `to` (dates; default the current fiscal year to today). The lists marked **paged** also take `page` and `per_page` (default 50, at most 200) and answer `meta {page, per_page, total}`; the others are not paged. Money is a 4-place string; `currency` is the conference's default currency. Fund labels come from `money.fund_columns` in the reader's language (English when it has none); a church's own local fund columns are `local_<n>`, labelled "Local fund <n>" (their names differ by church). Only final weeks (L305.3) are summed, unless a route says otherwise. No route below carries a giver's name.

**The documents (register, analysis, statements, rights export, audit report).** Each `document.tables[].align` lists one value per column: `left`, `center` or `right`, the schema's words (changed from `l`, `c`, `r`, L315.5.6). The Excel file of a document (`register.xlsx`, `analysis.xlsx`, `statements.xlsx`, the rights export) is laid out as the paper exports are (D30, L315.5.11): A4 in the document's orientation, fitted to the page width; the organisation and title on top; every figure of a right-aligned column written as a number, with a number format that prints it as the PDF does (thousands separators and two places for money, as `1,250,000.00`; a whole number as it is); column widths from the longest text of each column; the first table's header frozen and repeated on every printed page. No cell is a formula.

#### `GET /treasury/weekly?status=draft|sent|final|returned|not_sent` (paged)
Each church's weekly reports, one row per church and Sabbath, newest first:
```jsonc
{"data": [{"church": {"id": 3, "name": "Kireka"}, "district": {"id": 1, "name": "Makerere"},
           "sabbath": "2027-01-09", "submission_id": 41, "status": "final",
           "sent_by": {"id": 51, "name": "…"}, "sent_at": "…", "finalised_at": "…",
           "deposit_slip_missing": false, "total": "1280001.0000", "currency": "UGX", "exceptions": 1}],
 "meta": {"page": 1, "per_page": 50, "total": 1}}
```
Drafts are listed as `draft` with no figures and no sender (L199). `total` is the week's total of the fund lines once final, else `null` (a sent week that is not final has no total, L315.5.5; the same in `GET /audit/churches/{church}/weekly`). `exceptions` counts the week's rows in `/treasury/exceptions` (0 for a draft). `status=not_sent` lists instead the Sabbaths of the exceptions' `not_sent` rows, with `submission_id: null` and the figures `null`; the unfiltered list never holds them. The report opens with `GET /submissions/{id}` and its paper view (officers already read every report).

#### `GET /treasury/ledger?by=fund|church`
`by` defaults to `fund`. Per fund (rows) by month (columns):
```jsonc
{"by": "fund", "months": ["2026-10", "2026-11"],
 "rows": [{"fund": "tithe", "kind": "trust", "label": "Tithe",
           "months": {"2026-10": "0.0000", "2026-11": "1250000.0000"}, "total": "1250000.0000"}],
 "totals": {"months": {"2026-10": "0.0000", "2026-11": "1250000.0000"}, "total": "1250000.0000"},
 "currency": "UGX"}
```
`by=church`: per church (rows) by fund (columns), for the churches with a final week in the range, by district and name:
```jsonc
{"by": "church", "funds": [{"fund": "tithe", "kind": "trust", "label": "Tithe"}],
 "rows": [{"church": {"id": 3, "name": "Kireka"}, "district": {"id": 1, "name": "Makerere"},
           "funds": {"tithe": "1250000.0000"}, "total": "1250000.0000"}],
 "totals": {"funds": {"tithe": "1250000.0000"}, "total": "1250000.0000"},
 "currency": "UGX"}
```
Funds are in the setting's order, then the local columns; a fund appears when it is not zero in the range (`by=fund`: its row; `by=church`: its column).

#### `GET /treasury/trust-local`
Per month of the range (every month, zeros where there is nothing):
```jsonc
{"data": [{"month": "2026-11", "from": "2026-11-01", "to": "2026-11-30",
           "trust": "1250000.0000", "combined_remitted": "15000.5000", "combined_local": "15000.5000",
           "local": "40000.0000", "remitted": "1265000.5000", "retained": "55000.5000", "total": "1320001.0000"}],
 "totals": {"trust": "…", "combined_remitted": "…", "combined_local": "…", "local": "…",
            "remitted": "…", "retained": "…", "total": "…"},
 "currency": "UGX"}
```
`trust`: the trust funds; `combined_remitted` and `combined_local`: the two shares of the combined groups (their `group` lines); `local`: the local funds and local columns. `remitted` = `trust` + `combined_remitted`; `retained` = `combined_local` + `local`; `total` = `remitted` + `retained`.

#### `GET /treasury/remittances` (paged)
Per church and month with a final week, newest month first, then by church:
```jsonc
{"data": [{"church": {"id": 3, "name": "Kireka"}, "district": {"id": 1, "name": "Makerere"}, "month": "2026-11",
           "weeks_final": 4, "due": "5060002.0000", "received_weeks": 3, "received": "3795001.5000",
           "outstanding": "1265000.5000", "receipts": ["R-0042", "R-0043", "R-0051"]}],
 "totals": {"due": "…", "received": "…", "outstanding": "…"},
 "meta": {"page": 1, "per_page": 50, "total": 1}, "currency": "UGX"}
```
`due` is the remitted measure of the final weeks (trust funds plus the remitted shares). `received` is the `due` of those weeks whose report has an Official Use record (L305.4), whose receipt numbers are `receipts`. Nothing is paid or moved (D12): these are records. `totals` covers every row, not only the page.

#### `GET /treasury/reconciliation?church=` (paged; `church` required, `422` without it)
Per sent or final week of the church, newest first:
```jsonc
{"data": [{"sabbath": "2026-11-14", "submission_id": 41, "status": "final",
           "cash_book": "1280001.0000", "declaration": "1280001.0000", "slips": "1250000.0000", "slips_count": 2,
           "cash_book_less_declaration": "0.0000", "declaration_less_slips": "30001.0000", "cash_book_less_slips": "30001.0000"}],
 "meta": {"page": 1, "per_page": 50, "total": 1}, "currency": "UGX"}
```
`cash_book` is the sum of the report's fund columns (the week total, from its answers, so sent weeks count too); `declaration` is the report's field named by `treasury.declaration_total` (`null`, with its differences, when the version has none); `slips` is the sum of the slips' `amount`. Each difference is the first minus the second.

#### `GET /treasury/exceptions?type=&sort=sabbath|church|type&dir=asc|desc` (paged)
`type` is one type or a comma list of `receipts_gap`, `receipts_repeated`, `declaration_mismatch`, `slip_missing`, `late_banking`, `unusual_amount`, `not_sent`, `check_warning` (`422` for another). Each row is `{type, church, district, sabbath, submission_id, detail: {…}, acknowledged_note}`:
```jsonc
{"data": [{"type": "receipts_gap", "church": {"id": 3, "name": "Kireka"}, "district": {"id": 1, "name": "Makerere"},
           "sabbath": "2026-11-14", "submission_id": 41, "detail": {"check": "receipts_follow_on"}, "acknowledged_note": "new book"}],
 "meta": {"page": 1, "per_page": 50, "total": 1}}
```
- The warnings a sent week carries (those of its latest send or edit) count as: `receipts_repeated` (check `receipts_repeated`), `receipts_gap` (`receipts_gap_within`, `receipts_follow_on`), `declaration_mismatch` (`declaration_vs_cash_book`), `unusual_amount` (`usual_range.<fund>`, `detail.fund`), and `check_warning` for any other warning. `detail.check` is the check's id; `acknowledged_note` is the note the treasurer gave for it.
- `slip_missing`: no slip, more than `treasury.banking_days` days after the Sabbath (`detail.banking_days`). `late_banking`: no slip, or the first slip's banking date, more than `treasury.banking_days` days after the Sabbath (`detail.banking_date`, `detail.banking_days`). `acknowledged_note` is `null` for these.
- `not_sent`: a weekly period whose due date has passed with no sent report, from the church's `treasury_live_from` on, or, for a church with none, from its first sent weekly report. `submission_id: null`, `detail: {}`.

#### `GET /treasury/trends?by=month|quarter`
`by` defaults to `month`. Per bucket of the range (calendar months or quarters, clipped to the range) and fund, against the same dates a year before:
```jsonc
{"by": "month",
 "data": [{"period": "2026-11", "from": "2026-11-01", "to": "2026-11-30",
           "fund": "tithe", "kind": "trust", "label": "Tithe",
           "amount": "1250000.0000", "previous": "1100000.0000", "change": "150000.0000", "change_pct": "13.64"}],
 "currency": "UGX"}
```
A fund is listed for a bucket when either year's figure is not zero. `change` = `amount` − `previous`; `change_pct` is that over `previous`, in percent, two places half up, `null` when `previous` is 0.

#### `GET /treasury/statements?church=&period=` · `/treasury/statements.pdf` · `/treasury/statements.xlsx`
A church's statement for a monthly, quarterly or annual period (`period` a period id, both required; `422` for another cycle). Its final weeks, oldest first:
```jsonc
{"weeks": [{"sabbath": "2026-11-07", "submission_id": 40, "funds": {"tithe": "1250000.0000", "sabbath_school": "30001.0000"},
            "total": "1280001.0000", "remitted": "1265000.5000", "retained": "15000.5000", "receipt_no": "R-0042"}],
 "funds": [{"fund": "tithe", "kind": "trust", "label": "Tithe"}, {"fund": "sabbath_school", "kind": "combined", "label": "Sabbath School"}],
 "totals": {"funds": {"tithe": "…", "sabbath_school": "…"}, "total": "…", "remitted": "…", "retained": "…", "received": "…"},
 "document": {"organisation": "…", "title": "Church Treasury Statement", "lines": ["…"], "tables": [{"caption": null, "head": ["…"], "align": ["…"], "rows": [["…"]], "foot": ["…"]}], "orientation": "landscape"},
 "meta": {"church": {"id": 3, "name": "Kireka"}, "district": {"id": 1, "name": "Makerere"}, "period": {"id": 88, "label": "November 2026"},
          "from": "2026-11-01", "to": "2026-11-30", "weeks_final": 4, "weeks_expected": 4},
 "currency": "UGX"}
```
A fund column appears when it is not zero in the period. `remitted` is the week's remitted measure, `retained` its local measure; `receipt_no` is its Official Use record's number (`null` when none), and `totals.received` sums the `remitted` of the weeks with one. `document` is the paper model the PDF and the Excel print (one model, D30): Sabbath, one column per fund, Total, Remitted, Retained, Receipt No., with the totals in the footer. The files are named `statement-<church>-<period>.pdf|xlsx`.
- Targets: the screen uses `GET/POST/PUT/DELETE /admin/targets` (`targets.manage`, the officers) as built (L249).

The Executive Treasurer never edits a church's record: a correction goes to the treasurer as a finding (below).

### Church auditors (L310, D51)

#### Assignments (`auditors.assign`)
- `GET /auditor-assignments?user=&church=&district=&status=pending|confirmed|declined|lapsed|cancelled&active=1`: `{data: [{id, auditor {id, name}, church {id, name} | null, district {id, name} | null, starts_on, ends_on, status, assigned_by, confirmed_by, confirmed_at, lapses_at, declined_at, lapsed_at, ended_by}]}`. Names of people and places only: the IT admin sees no giving here. `active=1`: confirmed and live today.
- `POST /auditor-assignments {user_id, church_id | district_id, starts_on, ends_on?}`: the user must hold `church_auditor` and be approved (`422 not_an_auditor`). An assignment overlapping a pending or confirmed one of the same auditor to the same place is refused (`409 assignment_overlaps`).
  - **Made by the IT admin (L310.2, L265.10, as L265.2's officer seats):** `status: "pending"`, `lapses_at` 7 days on. It grants nothing (no church read, no giving) until the Executive Treasurer confirms it. The holders of the `executive_treasurer` role are told (`auditor_assignment_waiting`).
  - **Made by the Executive Treasurer:** `status: "confirmed"` at once; the auditor is told (`auditor_assigned`).
- `POST /auditor-assignments/{id}/confirm` · `/decline` (the `executive_treasurer` role only, `403` otherwise): under a row lock; only a `pending` one (`409 not_pending` with `details.status`). A lapsed one is lapsed first (as `confirmations:lapse`). On confirm the auditor is told once (`auditor_assigned`; the feed entry sends them nothing more, L315.5.4) and the officers' feed lists it (`account.changed_by_admin`, `change: "auditor_assigned"`, the IT admin as the one who made the change, `confirmed_by` the Executive Treasurer). On decline the IT admin who made it is told (`confirmation_declined`, kind "auditor assignment").
- Lapsing: hourly in `confirmations:lapse`; the IT admin is told (`confirmation_lapsed`). Audited `auditor.lapse` with no person.
- `POST /auditor-assignments/{id}/end {ends_on}` (L315.1, D2): it only shortens an assignment. `ends_on` is no later than the current end (any date when it has none) and no earlier than today or the start, whichever is later; else `422 validation_failed` (`field: "ends_on"`). A declined, lapsed or cancelled assignment answers `409 assignment_closed {status}`. **Cancelling (L319.5, D2):** before its start (today earlier than `starts_on`), `ends_on` = `starts_on` − 1 cancels it: `status: "cancelled"`, it never grants anything, it no longer counts as an overlap, it does not lapse, and confirm or decline answers `409 not_pending {status: "cancelled"}`. The IT admin who made a pending assignment may withdraw it the same way whatever the date (it never took effect). Audited `auditor.cancel {auditor_assignment_id, from, to, pending}`. The app shows "Cancel" before the start and "End" after it. A longer assignment is a new one (`POST /auditor-assignments`), which waits for the Executive Treasurer when the IT admin makes it. Audited `auditor.end {auditor_assignment_id, from, to}` (the end before and after).
- Audited `auditor.assign|confirm|decline|lapse|end|cancel`.

#### The auditor's views (`audit.findings.raise` or `audit.periods.mark`)
Either permission opens these routes (L313.4); the assignment decides which churches answer: a church not assigned to the caller today is `403`, and `GET /audit/churches` lists only the caller's assigned churches (none for an Executive Treasurer, who works in the workspace).
- `GET /audit/churches`: the visit list (L310.6): the assigned churches today with `{church, district, open_exceptions, open_findings, last_audited {period, at} | null}`, most open exceptions first.
- `GET /audit/churches/{church}/weekly?from=&to=`: as `/treasury/weekly`, for an assigned church.
- `GET /audit/churches/{church}/exceptions`: as `/treasury/exceptions`, for an assigned church.
- The reports, their history (`GET /submissions/{id}/revisions`, `…/changes`), slips and givers open with the routes above; each read is audited as for the D2 roles.

#### Findings (L310.4)
- `POST /submissions/{id}/findings` (`audit.findings.raise`; an assigned auditor, or the Executive Treasurer) `{note, path?, correction?: {path, value, old?}}`. `201 {finding}`. The church's treasurers are told (`finding_raised`).
  - **Paths** are the answer paths of the report's own version, as in `answers` and the N/A marks. A row of a repeating table is its **0-based** index in the JSON array (`cash_book.0` is the first row; `cash_book.3.fund_tithe` the fourth row's tithe), or its id (`cash_book.~k3x9m2p7qa.fund_tithe`, L336.8). **Stored by id (L336.8):** the server resolves the index against the report's rows when the finding is raised and keeps `~<id>` in `path` and `correction.path`, so a later edit that adds or removes a row never moves the finding; answers show the row's place at the time of the answer (below).

    | Layout | Cell | Also allowed for `path` alone |
    |---|---|---|
    | `fields` (and `items`) | `section.field` | `section` |
    | `table` | `section.row` | `section` |
    | `repeating_table` | `section.<index>.column` (a row that exists) | `section`, `section.<index>` |
    | `matrix` | `section.row.column` | `section`, `section.row` |
    | `church_table` | `section.<row key>.column` (a row that exists, e.g. `church_3`) | `section`, `section.<row key>` |
    | `blocks` | `section.<block key>.<sub>.field`, `section.<block key>.<sub>.row.column` | `section`, `section.<block key>` |

    A `path` that names nothing in the version is `422 validation_failed` (`field: "path"`). Without a `path`, the finding takes the correction's.
  - **A correction (L310.4)** may name any input field of the report, not only cash-book cells: a cell as above whose field or column is not calculated, read-only, automatic, an attachment, a sign-off or a heading, and is not a seeded cell (the denomination of a seeded declaration row). Else `422 validation_failed` (`field: "correction.path"`); a locked roll-up field is `422 rollup_locked`. `value` must suit the type: a number for `integer`, `decimal`, `currency` and `percent` (an integer for `integer`), a string of at most 1,000 characters for text types, one of the options for a choice, `{giver_id}` of a giver of the church or `{loose: true}` for a `giver` cell (`422 giver_not_in_church`), or `null` to clear it. Else `422 validation_failed` (`field: "correction.value"`). The server records the old value. **The value the auditor saw (L337.7):** `old` is optional; when sent (any JSON value, `null` for a blank cell), it is compared with the cell at the resolved row as the confirmation compares (numbers by value, a giver cell by its keys), and a different value answers `409 correction_stale` with nothing raised, so a report edited after the auditor's screen loaded never takes a correction meant for another row. On a report whose Sabbath falls in an audited period a correction is refused, `409 period_audited {by, at}`; a finding without one may still be raised (B6, B15).
- `GET /submissions/{id}/findings` and `GET /findings?status=&church=&district=`: for whoever reads the report.
- **Reading corrections on giving is audited (L315.3, D2).** An answer that shows the reader an unmasked correction of a cell in a giving section (a giver cell or any cell of a giver's row) writes `giving.view` (`context: "findings"`, `rows`: the corrections shown) for that report, at most once an hour per reader and report, as the type-ahead does, and is sent `Cache-Control: no-store, private` with no `ETag`. This covers `GET /findings`, `GET /submissions/{id}/findings` and the answers of `POST /submissions/{id}/findings`, `POST /findings/{id}/answer` and `POST /findings/{id}/confirm`.
- `POST /findings/{id}/answer {response: "accept"|"dispute", note}` (`audit.findings.answer`, a treasurer of the church): only `open` (`409 finding_answered`). The district's pastors are told (`finding_answered`).
- `POST /findings/{id}/confirm {note?}` (`audit.findings.confirm`, a pastor or associate of the district): only `accepted` or `disputed`. An accepted correction is applied as an **audit adjustment**: a new revision under the same reference (`action: "audit_adjustment"`, with the auditor, the finding, the reason, and the old and new values in `submission_changes`), the "Edited" badge (D50), the week's totals written again. The status and the confirmations are not changed. The correction is applied through the row's id (L336.8): if the row it names is no longer in the report, nothing is applied and the finding closes as `not_applied` with `outcome_reason: "row_removed"` (L336.9): `200` with the closed finding (`row_removed: true`), no edit, no new version and no change to `edit_count`; the `finding_closed` notice says the row was removed, so the auditor can raise a new finding on the report as it stands. The audit log's `finding.confirm` carries `reason: "row_removed"`. If the cell no longer holds the old value: `409 correction_stale` (compared exactly once both are normalised, so a typed 0 is never taken for a blank, L315.5.9). On a report whose Sabbath falls in an audited period an accepted correction is not applied: `409 period_audited {by, at}`, and the finding stays `accepted` (L313.3, even for a finding accepted before the mark). A disputed finding, or one with no correction, still closes (`not_applied`). The auditor and the treasurers are told (`finding_closed`).
- Finding: `{id, submission_id, church {id, name}, path, row_removed, note, correction: {path, old, new} | null, status: "open"|"accepted"|"disputed"|"closed", outcome: "applied"|"not_applied"|null, outcome_reason: "row_removed"|null, raised_by, raised_at, answer {by, at, response, note} | null, confirmed {by, at, note} | null, revision}`. The `correction` values of a giving cell are shown only within D2 and the auditor scope (else masked). `path` and `correction.path` (L336.8) are the paths as the report's rows stand now (`cash_book.3.fund_tithe`), never an id while the row exists; `row_removed` (new, L336.8) is `true` when a row they name by id is no longer in the report, and then the stored `~<id>` path is shown as it is. The audit report PDF prints the same place, or "(removed row)" for such a row. `outcome_reason` (new, L336.9) is `"row_removed"` when the finding closed `not_applied` because its correction's row was gone, else null; the PDF's outcome column then reads "no change, the row it named was removed from the report".

#### Audited periods (L310.5)
- `POST /audit/periods {church_id, period_id, note?}` (`audit.periods.mark`, an assigned auditor): a monthly or quarterly period that has ended. `201`. While a finding on a report of the church whose Sabbath falls in the period is not settled (`open`, `disputed`, or `accepted` and not yet applied), the mark is refused: `409 findings_open {count, finding_ids}` (L313.3), so the auditor settles the findings first. While a week of the period is sent but not yet final (waiting for the pastor, or returned and not sent again), the mark is refused: `409 weeks_open {count, submission_ids}` (L315.4). An auditor marks a complete period. Once a period is audited it is not un-marked (B6). The treasurers and pastors are told (`period_audited`).
- `GET /audit/periods?church=`.
- The reports of that church whose Sabbath falls in the period show `sign_off.audited` and print "Audited by … on …" in the sign-off area of their PDF. Edits, audit adjustments and new corrections answer `409 period_audited`.

#### The audit report (L310.6)
`GET /audit/churches/{church}/report.pdf?period=` (an assigned auditor, or `treasury.workspace`; `period` a monthly or quarterly period id, required, `422` otherwise): the church's period, its exceptions, the findings and their outcomes. One PDF from the shared document model (portrait): a header (organisation, "Church Audit Report", the church, district and period, the final weeks of the expected ones, and "Audited by … on …" when the period is marked), a table of the exceptions of the period's Sabbaths (Sabbath, type, detail), and a table of the findings on the church's reports of the period (Sabbath, reference, cell, note, proposed correction, status, outcome, answer). No names of givers: findings name cells, and a correction of a giver cell prints "(giver)" for its values. No exception is worded "late" (D53): `late_banking` prints "Slip banked more than N days after the Sabbath". Audited `audit.report` (church and period ids). File `audit-<church>-<period>.pdf`. *New* (L319.8, D2, L315.3): for each report whose giver-row corrections it prints (a correction on a giving section), the PDF writes one `giving.view` (`context: "audit_report"`, `rows`: the corrections printed) for the reader; the answer is `no-store`.

### Treasurer registrations (D63, L301.3)
`POST /treasurer-registrations/{user}/approve` answers `409 treasurer_seat_taken` with `details.holder {id, name}` when the church already has an approved holder of the same seat (treasurer or assistant) whose posting is live today. Refusing is unchanged.

### Notifications (new types)
`giver_merge_proposed`, `giver_merge_decided`, `giver_rights_request`, `giver_rights_request_closed` (to the IT admin who logged it, with the outcome), `auditor_assignment_waiting` (to the Executive Treasurer, L310.2), `local_fund_proposed`, `local_fund_decided`, `finding_raised`, `finding_answered`, `finding_closed` (its body gives the outcome; for a correction whose row was removed it says so, L336.9), `period_audited`, `auditor_assigned`. Each names the church and the report or giver by id, never a giver's name or an amount.

### Commands and schedule (new)
- `privacy:retention [--conference=]`: monthly, the 1st at 03:30 (above).
- `forms:seed-proposed`: runs `ProposedFormsSeeder` (refuses production and live database names).

### Error codes (new in phase 11)
`consent_required` (422), `rollup_locked` (422: an edit or a correction naming a field the server fills from the weekly totals, `details.paths`), `giver_not_in_church` (422: a cash-book giver cell, a merge or a rights match naming a giver of another church, or an unknown one; `field` is the path), `not_an_auditor` (422), `no_receipt_entry` (422: the Official Use record on a report whose form has no `conference_receipt` entry, or not sent), `not_pending` (409, existing, L310.2), `notice_outdated` (409), `similar_givers` (409), `giver_merged` (409), `giver_anonymised` (409), `merge_pending` (409), `merge_decided` (409), `local_columns_full` (409), `local_fund_decided` (409), `deposit_slip_required` (409), `finalised` (409), `period_audited` (409), `findings_open` (409: marking a period while a finding in it is not settled, `details {count, finding_ids}`), `weeks_open` (409: marking a period while a week of it is sent and not final, `details {count, submission_ids}`, L315.4), `assignment_closed` (409: ending a declined or lapsed auditor assignment, `details.status`, L315.1), `finding_answered` (409), `finding_not_answered` (409), `correction_stale` (409: at the confirmation, the cell no longer holds the old value; at a raise, it no longer holds the sent `correction.old`, L337.7), `finding_row_removed` (409: the row an audit adjustment names is no longer in the report, L336.8; the confirmation closes such a finding instead and never answers it, L336.9), `assignment_overlaps` (409), `treasurer_seat_taken` (409), `not_a_treasury_form` (422, existing), `rights_request_closed` (409).

### Backend decisions while writing this contract (for the Lead, D89)
- **B1.** D47 names the IT admin for rights requests and D2 forbids it giving by name, so a new permission `givers.rights.carry_out` gives the carrying out to the pastors, associates and officers (L303.6); the IT admin only logs (`givers.rights.log`).
- **B2.** One permission, `treasury.manage`, for the Executive Treasurer's two writes (the Official Use record and the church start date), so neither the other officers nor the IT admin records a conference receipt. The IT admin sets the start date with the church register (`structure.manage`).
- **B3.** `columns_from.after`, `sum_of_funds`, `combined_local` on columns and `seed_rows_from` are needed to lay the cash book and the declaration out as the papers do; they are expansion keys only, so the engine and the app see ordinary columns, calcs and rows.
- **B4.** stewardship_q holds its tithe and offering in a matrix (rows by measure, columns by month), so `rollup` also goes on a matrix row with `parts` per column.
- **B5.** No per-page orientation (dompdf): the weekly report prints landscape throughout; the declaration is also offered alone in portrait (`?part=declaration`, the Lead's change).
- **B6.** "Audited" is final: a mistaken mark is a new finding, as for any audited figure. Unmarking would need the owner's word (Q45).
- **B7.** A typed value in a locked roll-up field of a draft is ignored with a warning (`rollup_ignored`) rather than refused: the app's autosave and an offline save resend the whole document, often holding the figure the server filled a moment before, and a refusal there would lose the treasurer's other changes. An edit after the send names its paths, so there a locked path is refused (`422 rollup_locked`).
- **B8.** The reconciliation reads the declaration's total from the field named by a setting (`treasury.declaration_total`), so no field key of a proposed form is written in code; the cash book total is the fund columns' sum, as the week totals.
- **B9.** The exceptions list types a week's warnings by their check ids (`receipts_repeated`, `receipts_gap_within`, `receipts_follow_on`, `declaration_vs_cash_book`, `usual_range.*`); any other warning is `check_warning`. If the owner's weekly form renames those checks, this list follows it.
- **B15.** After L313.3, a new finding's correction on a report of an audited period is refused when it is raised (`409 period_audited`), not at the confirmation, so no finding waits for a change that can never be made; a finding without a correction is still raised (B6). The mark, a finding's raise and its confirmation lock the church's row, so no finding slips in while the mark is checked.
- **B16.** Treasury dashboard figures (L313.6) are read month by month: a month counts for a church live on its first day, as a roll-up field counts from its period's start (L307.4); only the default currency is summed (the dashboard shows one currency); `tithe_target` may not be a treasury source (L313.8); the department view shows one when a weekly treasury form is visible to the caller's units. The church-figures report and the quarter tab keep reading form figures (no source there): the Lead decides whether they follow.
- **B17.** The shared forms' mapping (L313.7): a measure follows the label ("Remitted", and the Remittances table of `monthly_financial`, read `remitted`; for a trust fund it equals `total`). A shortened label is read as the one fund whose label it shortens ("Camp Off", "Prime", "Hope T.V"); "KAH" stays typed because its expansion is an open question (P29). `church_tithe_q`'s paper has no column headings (P26), so its six month columns are mapped from the definition's own labels, which the print shows.
- **B18.** L315.5.1 asks that reading the merge proposals be audited as giving. A proposal holds two givers' names and no amount, as the givers list does, so it writes `givers.view` (the givers list's action, in the `giving_views` audit category with `giving.view`), with `context: "merges"`, once per church listed and at most once an hour per reader and church, as the type-ahead.
- **B19.** The `{local_pct}` label keeps its token in `label_template` beside the filled `label`, rather than leaving the token in `label`, so the app, the paper, the PDF and the Excel files read `label` as they do today, and a builder that round-trips the definition keeps the template.
- **B20.** L315.4 refuses a draft's save in an audited period; the draft's create and the send are refused in the same way, since a week that was not sent at the mark would otherwise add figures to an audited period. A pastor's sign-off there is refused too: it would clear and write the week's totals again.
- **B21.** On `GET /my/forms`, the bound of a church's `treasury_live_from` leaves out only an earlier treasury period with no report: a draft or a returned report of one of the 4 periods is listed whatever its date, as every started report is (L194), so no work in progress is hidden.

## Phase 10: system owner portal (contract, 2026-12-29)

Design: `docs/p10/DESIGN.md` (Lead decisions L266 to L279). Requirements: D2, D20, D46, D47, D48, D49, D53, D55, D90. **Status: contract, being built.** Every addition is additive unless it says "changed", "removed" or "renamed". Times are ISO 8601; dates `YYYY-MM-DD` in the conference timezone (D82). Errors use the baseline envelope `{error: {code, message, details}}`.

Two halves:
- **The app's API** (`/api/v1`, Sanctum, JSON): request and answer headers, `POST /me/sync-health`, `GET /health`, the additions to `GET /config`, the `503 maintenance` and `426 update_required` answers, the phone idle limit and the settings. The frontend builds against these.
- **The owner portal**: server-rendered pages on the owner host, listed as pages (they are not JSON and the app never calls them).

**No report content and no member's giving anywhere in this section (D2, L277).** No answer, page, log line, request line, sample, alert or Sentry event carries a report's answers, a figure, a member's name, a request or answer body, a token, a password, a code or a query string.

### Request and answer headers (L268.1, L269.3, L270.5)
The app sends three request headers on every API request. Each is optional: a request without them is treated as before, and a value that breaks its rule is ignored as if absent (never an error).

| Header | Value | Rule |
|---|---|---|
| `X-App-Client` | `web`, `ios` or `android` | the platform the app runs on, as sign-in's `client` |
| `X-App-Version` | `<version>` or `<version>+<build>` | `version`: 1 to 4 dot-separated numbers of up to 5 digits (`1.2.0`); `build`: 1–40 of `A–Z a–z 0–9 . _ -`. Phones send `nativeApplicationVersion+nativeBuildVersion` from `expo-application` (`1.2.0+42`); the web sends its release, `<version>+<commit>` (`1.0.0+6fbc9d0`) |
| `X-App-Screen` | the route pattern of the screen that made the request | the expo-router path with its brackets (`/reports/[id]`), never an id, a name or a query; at most 100 of `A–Z a–z 0–9 / _ - [ ] ( ) .` |

Every answer under `/api` carries **`X-Request-Id`**: 12 characters of `0–9 A–Z` without `I`, `L`, `O` and `U` (`K7Q2M9XD4TWP`).
- The server makes it for each request; a value sent by the client is never used.
- Every log line and request line of that request holds it, so support can find the request from it.
- The app shows it as "Reference" on an error message (L274.1), for the user to quote.
- Browsers may read it: `Access-Control-Expose-Headers: X-Request-Id`.
- The portal's pages carry it too.

### The app version on the session (L270.5)
- A sign-in that issues a token (`POST /auth/login` answer A, `POST /auth/second-step`) stores the `X-App-Version` it was sent with on the new session: `app_version` (the version part) and `app_build` (the build part, or null).
- A later request with the same token updates them only when they differ, so there is no write per request for this.
- A request without the header changes nothing.
- No answer of the app's API changes shape.

### `POST /me/sync-health` (new, L270.6)
The state of the phone's or browser's offline queue, so the portal can see a device whose reports are stuck. Signed in, a full session (`password.changed`, `second.step`, `approved`), any role.

**Body.** These five fields only; any other field is ignored and never stored. The app never sends what is queued.
```json
{ "queued": 3, "oldest_queued_seconds": 93600, "failed": 1, "last_error_code": "edit_window_closed",
  "last_success_at": "2026-12-29T08:10:00+03:00" }
```
- `queued`: whole number 0–100000, the items waiting to send.
- `oldest_queued_seconds`: whole number 0–31536000, or null when nothing is queued: how long the oldest item has waited.
- `failed`: whole number 0–100000, items the server refused that wait for the person.
- `last_error_code`: the `error.code` of the last refusal (`^[a-z0-9_]{1,60}$`), or null.
- `last_success_at`: the last successful sync, or null; not more than 5 minutes in the future.

**Answer.** `200 {ok: true}`.
- The values are stored for the current session (one row per token, replaced each time) with the time they arrived. Ending the session removes them.
- `422 validation_failed` (field named) for a value that breaks its rule.
- Throttle `sync-health`: 30 an hour per session, then `429 too_many_requests`.
- Not audited: it carries no content and arrives often.
- **When the app posts it:** at start-up and whenever one of the values changes, at most once an hour.

### `GET /health` (new, public, L276.2)
For the owners' external uptime check.
- `200 {"status": "ok"}`, or `503 {"status": "unavailable"}` when the database cannot be reached or the scheduler's last tick (the newest start or end of a scheduled task, as on the system status page) is more than 10 minutes old, or there has never been one.
- The body never holds anything else. `Cache-Control: no-store`.
- It is never refused for maintenance or an old app version. Throttle `health`: 60 a minute per address (`429`).
- *changed* (L283.14): the database is checked before the throttle, so a database that is down answers `503 unavailable` (it could answer `500` when the throttle's store was down too).
- It writes no request line, so an uptime check every minute does not crowd the request log.

### `GET /config` (changed, additive, L274.3, L274.4)
Two blocks, before sign-in as well as after:
```json
"app": { "min_version": { "android": "1.2.0", "ios": null },
         "store_url": { "android": "https://play.google.com/store/apps/details?id=…", "ios": null },
         "release": { "version": "1.0.0", "commit": "6fbc9d0" } },
"maintenance": { "message": { "en": "We are updating the system.", "lg": null },
                 "started_at": "2026-12-29T18:00:00+03:00", "expected_end_at": "2026-12-29T19:00:00+03:00" }
```
- `app.min_version.<client>`: the setting `app.min_version.android` or `.ios`, or null when it is not set (no minimum).
- `app.store_url.<client>`: the setting `app.store_url.android` or `.ios`, or null when it is not set.
- `app.release`: the deployed release from `release.json` (`version`, `commit`), or null when there is none. The web app compares its own `<version>+<commit>` with it and reloads once when they differ (L274.4).
- `maintenance`: null when maintenance mode is off. `message.lg` is null when no Luganda text was written; the app then shows the English text. `expected_end_at` may be null.
- `signed_in` adds `app_lock_minutes` (the setting `security.app_lock_minutes`, default 5): how long the app may sit in the background before it locks (L279.1).
- The maintenance state is read through a 30-second cache, so a change reaches every caller within 30 seconds.

### Maintenance mode: `503 maintenance` (L274.3)
While a maintenance window is on (`GET /config` → `maintenance` not null), a request under `/api/v1` answers:
```json
{ "error": { "code": "maintenance", "message": "We are updating the system.",
    "details": { "message": { "en": "We are updating the system.", "lg": null },
                 "started_at": "…", "expected_end_at": "…" } } }
```
with status `503` and `Retry-After: 60`. `message` is the window's English text; the app shows `details.message` in the person's language.

**Not refused:**
- `GET /config`, `GET /health`, `GET /i18n/{locale}`, `GET /privacy` and `POST /auth/logout`;
- every request whose bearer token belongs to an IT admin or a system owner. They work as usual, so they can check a fix before turning maintenance off;
- sign-in (`POST /auth/login`, `/auth/second-step`, `/auth/second-step/email`) runs as usual until the account is known. A wrong password still answers `401 invalid_credentials`. After the right password, an account that is neither an IT admin nor a system owner gets `503 maintenance` instead of a challenge or a token.

The app shows a maintenance screen with the message and asks `GET /config` again every minute. Offline drafts stay queued on the device and are sent once maintenance is off.

### Forced update: `426 update_required` (L274.4)
A request with `X-App-Client: ios` or `android` whose `X-App-Version` version is below the setting `app.min_version.<client>` answers:
```json
{ "error": { "code": "update_required", "message": "Please update the app to continue.",
    "details": { "min_version": "1.2.0", "store_url": "https://play.google.com/…" } } }
```
with status `426`.
- Versions are compared number by number (`1.10.0` is above `1.9.0`). The build part is not compared.
- Not refused: `GET /config`, `GET /health`, `GET /i18n/{locale}`, `GET /privacy` and `POST /auth/logout`.
- Never for the web, for a request without `X-App-Version`, or when the minimum is not set. The web reloads instead (above).
- Maintenance is checked first: during maintenance an old app gets `503 maintenance`.
- `store_url` is null when the setting is not set.

### Phone sessions get an idle limit (changed, L279.5)
The app lock (L279) is in place, so `native` sessions now end after `session.phone_idle_days` (default 14) days without use.
- `401 session_expired {reason: "idle"}`, as for the web.
- `GET /me` → `session.idle_minutes` of a native session is that number of days × 1440 (was null).
- The absolute limit `session.native_days` (30) is unchanged.
- **Known limit (L265.3, narrowed):** `client` is still taken on trust, so a browser that claims to be a phone gets the phone's class. It can no longer stay signed in for 30 days without use, only 14. Proving the claim needs the stores' device attestation, which needs a further library.

### Settings added (L278, L279)
"System" settings are stored once for the deployment (with the home conference, D6) and are edited in the owner portal only. `GET /admin/settings` does not list them, and `PUT /admin/settings` with one answers `422 validation_failed` (field `values.<key>`) "This setting is changed in the owner portal." The exceptions are `app.store_url.*`, which the IT admin may edit too, and the two last rows, which are the IT admin's.

| Key | Group | Type and rule | Default | Edited by |
|---|---|---|---|---|
| *new* `portal.ip_allowlist` | portal | type `ip_list`: up to 50 IPv4 or IPv6 addresses or CIDR ranges (`41.210.0.0/16`) | `[]` (any address) | portal |
| *new* `portal.sentry_url` | portal | `https` URL or `""` | `""` | portal |
| *new* `portal.uptime_url` | portal | `https` URL or `""` | `""` | portal |
| *new* `health.slow_query_ms` | health | integer 100–60000 | 500 | portal |
| *new* `alerts.error_spike_count` | alerts | integer 1–100000 | 20 | portal |
| *new* `alerts.error_spike_pct` | alerts | integer 1–100 | 5 | portal |
| *new* `alerts.disk_used_pct` | alerts | integer 50–99 | 90 | portal |
| *new* `alerts.disk_quota_mb` | alerts | integer 0–10000000; 0 = not set | 0 | portal |
| *new* `security.scan.account_failures` | security | integer 0–1000; 0 turns the rule off | 10 | portal |
| *new* `security.scan.ip_accounts` | security | integer 0–1000 | 5 | portal |
| *new* `security.scan.second_step_locks` | security | integer 0–1000 | 1 | portal |
| *new* `security.scan.privileged_new_devices` | security | integer 0–1000 | 1 | portal |
| *new* `security.scan.giving_churches` | security | integer 0–100000 | 30 | portal |
| *new* `security.scan.reset_pair_hours` (L283.3) | security | integer 0–168; 0 turns the rule off | 24 | portal |
| *new* `app.min_version.android` | app | `""` or a version (`1.2.0`, as `X-App-Version`'s version part) | `""` | portal |
| *new* `app.min_version.ios` | app | the same | `""` | portal |
| *new* `app.store_url.android` | app | `https` URL or `""` | `""` | portal and IT admin |
| *new* `app.store_url.ios` | app | `https` URL or `""` | `""` | portal and IT admin |
| *new* `privacy.breach_steps` | privacy | type `lines`: 1–12 steps, each 3–300 characters | the five steps of L271.3 | portal |
| *new* `session.phone_idle_days` | session | integer 1–90 | 14 | IT admin |
| *new* `security.app_lock_minutes` | security | integer 1–60 | 5 | IT admin |

- Groups (changed), in order: `organisation`, `calendar`, `money`, `languages`, `dashboard`, `session`, `security`, `backups`, *new* `app`, `privacy`, *new* `portal`, `health`, `alerts`. `GET /admin/settings` lists a group only when it has a key the IT admin may edit, so phase 10 adds `app` (the two store links) and no other group; `privacy` stays its last group (L254.1). With phase 11 the order is `… backups, treasury, app, privacy, portal, health, alerts` (L339.1).
- Every change, in the portal or the console, writes `settings.update {key, old, new}`.
- The five default breach steps: "Contain the breach", "Assess the risk to the people affected", "Notify the Personal Data Protection Office", "Tell the people affected, if the risk calls for it", "Review what happened and what will change".
- The settings screen of the app renders the new keys it lists as it renders `integer` and `url` settings today. `ip_list` and `lines` appear only in the portal.

### Notifications (new)
| Type | To | Params | `data` | Email |
|---|---|---|---|---|
| *new* `maintenance_started` | every IT admin | `message` (English), `until` (the expected end in the conference's time, `YYYY-MM-DD HH:MM`, or "not set" when no end was given; as built) | `{}` | no |
| *new* `maintenance_ended` | every IT admin | (none) | `{}` | no |

### Owner alerts (L276)
Every alert goes through `OwnerAlerts` (L264.1): `OWNER_ALERT_EMAILS`, else the system owners' accounts, else the IT admins. Each alert sent is recorded (kind and time, never the email's content) and listed on the portal's Alerts page.

| Kind | When | At most |
|---|---|---|
| *new* `error_spike` | `requests:aggregate` finds `alerts.error_spike_count` (20) or more `5xx` answers in the last 15 minutes that are also `alerts.error_spike_pct` (5) % or more of the requests in that time. The email names the top routes (patterns) and error codes with their counts. | once an hour |
| *new* `disk_nearly_full` | `server:sample`, hourly: a disk the app writes to is `alerts.disk_used_pct` (90) % full or more; or, when `alerts.disk_quota_mb` is set, `storage/app` plus the database size reach that share of the quota. The email names the disk (`storage` or `temp`) and the percentage. | once a day |
| *new* `account_changed_by_owner` (L283.3) | a system owner changed a content account in the portal or at the console (see "After the independent review"). Sent to OWNER_ALERT_EMAILS as they are, else to the other system owners, never to the owner who made the change and never to the IT admins. The email names the change, the account's id and roles, and who made it (the owner's name, or the console with its operator). | every time |
| *new* `security_reset_pair` (L283.3) | `security:scan` stored a new `reset_pair` finding. Sent as `account_changed_by_owner` is (the person who made the changes left out when they are a system owner). The email names the account's id, the person's id (or the console) and the hours. | every time |
| `backup_failed`, `support_escalated`, `account_deletion_requested` | as in phase 9 | as in phase 9 |

An outage is caught by the external uptime check on `GET /health` (L276.2), set up by the owners (`docs/deployment.md`).
- *changed* (L283.14): an alert that reaches the IT admins (the last level) has no owner portal link they cannot open: its button leads to the app's admin pages, and its text names no portal page.

### Commands and schedule (new)
| Command | When | What |
|---|---|---|
| `requests:aggregate` | every 5 minutes | reads the new request lines into the hourly statistics and the samples (L268.2), at most 20,000 lines or 8 MB a run (L283.6); checks the error spike (L276.3) |
| `server:sample` | every 5 minutes | load, memory and disks; the database size and `storage/app` hourly; the disk alert hourly (L268.5, L276.4) |
| `security:scan` | hourly | the six suspicious-activity rules (L271.2, L283.3) |
| `health:prune` | daily 03:20 | request and slow-query files after 14 days, request samples after 30 days, hourly statistics and server samples after 400 days (L268.3) |
| `owner:allowlist --clear` | by hand, at the server's console | empties `portal.ip_allowlist` if the owners are locked out (L267.4); audited `settings.update` with `{via: console}` |

### Error codes (new in phase 10)
- **`426`:** `update_required {min_version, store_url}`.
- **`503`:** `maintenance {message, started_at, expected_end_at}`.
- **`429`:** `too_many_requests` on `POST /me/sync-health` and `GET /health` (existing code).
- **In the portal only** (shown on the page, never JSON): `would_lock_out`, `owner_enrolment_required`, `not_owner`, and the phase 9 codes `self_action`, `last_system_owner`, `email_taken`, `invalid_status`, `second_step_not_enabled`.

### The owner portal (L266, L267)
**Where.** The same Laravel application, on its own host `OWNER_PORTAL_HOST` (env; for example `owner.cucreports.org`).
- Routes in `api/routes/owner.php`, bound to that host. Every portal path on any other host answers `404`, and so does every path when `OWNER_PORTAL_HOST` is empty.
- On cPanel the owner subdomain's document root is `api/public` (`docs/deployment.md`). Tests use `owner.localhost`.
- Server-rendered HTML (Blade), English only (texts in `api/lang/en/owner.php`), no JavaScript. Filters are GET forms; every action is a POST form with a CSRF token, behind a confirm page where it changes an account, a job, maintenance or the retention of givers' names (L340.6). One stylesheet, `GET /owner.css`, with the app's colour and type tokens, light and dark by `prefers-color-scheme`. Charts are SVG drawn by the server.

**Who.** A new session guard `owner` over the `users` provider. Middleware `EnsureSystemOwner` lets in only an account that is approved (not suspended, deactivated, rejected or pending), holds `system.portal` and has a confirmed authenticator. Anyone else is signed out and sent to the sign-in page.
- Sanctum tokens are never accepted on the portal, and the portal's cookie is never accepted under `/api` (`401`).
- No portal page is reachable without the owner guard's session, except the sign-in pages and `/owner.css`.

**Sign-in.** A password, then the second step, every time.
1. `GET /sign-in` → form (email or phone, password). `POST /sign-in` checks them through the app's sign-in protection: the same identifier and address locks, growing lockouts and audit entries as `POST /auth/login` (`auth.login_failed`, `auth.lockout`), and the same account status checks.
   - An account without `system.portal`: "This account cannot sign in here." (`not_owner`), audited `auth.login_failed {reason: "not_owner", context: "portal"}`. It counts as a failure towards the lock.
   - A system owner without a confirmed authenticator: "Set up an authenticator app in the app first." (`owner_enrolment_required`). The portal has no enrolment of its own; the email code is never offered.
   - A temporary password (D76): "Sign in to the app first and choose your own password."
2. `GET /sign-in/code` → form (a 6-digit authenticator code, or a recovery code). `POST /sign-in/code` checks it. The challenge lives 10 minutes in the server-side session, with 5 tries. Every wrong code counts towards the account's second-step lock, as in the app (`auth.second_step.failed {method, attempts_left, context: "portal"}`, `auth.second_step.locked`). A used TOTP step is refused. A recovery code is spent.
3. Success: `portal.sign_in {method: totp|recovery}`; the session id is regenerated at the password step and again here.
4. `POST /sign-out` ends the session at once: `portal.sign_out`.

**The session.**
- Cookie `cuc_owner_session`: host-only (no `Domain`), `Secure`, `HttpOnly`, `SameSite=Strict`, kept in the server's `sessions` table.
- 15 minutes idle and 8 hours at most from sign-in. Either ends it: "Your session ended. Please sign in again."
- A password change, a suspension, a deactivation, a second-step reset or a change of authenticator of the account ends every portal session of that account at its next request.

**The IP allow-list** (`portal.ip_allowlist`): when it is not empty, a request from an address outside it answers `403` with a plain page, before the sign-in pages too. An empty list lets any address in. Only the portal's Settings page changes it, and a change that would shut out the address in use is refused with `would_lock_out`. `php artisan owner:allowlist --clear` empties it at the console.

**Headers on every portal page:** the security headers of L240.3 (`nosniff`, `X-Frame-Options: DENY`, `Referrer-Policy: no-referrer`, HSTS over HTTPS), `Cache-Control: no-store, private`, `X-Request-Id`, and `Content-Security-Policy: default-src 'self'; script-src 'none'; style-src 'self'; img-src 'self' data:; font-src 'self'; connect-src 'none'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'; object-src 'none'`.

**Audit (L267.5).**
- Every page read writes `portal.view {page, filters}`: the page's name and the filters given (each value at most 200 characters), never what the page found. The sign-in pages and `/owner.css` write nothing.
- *changed* (L281): `filters` never holds free text, which can be a member's name, an email or a phone. A text search box (`q` on `/logs`) is recorded only as `q_length`, the length of what was typed. On `/users` the search is recorded as `found`: the ids of the accounts it found (at most 20, `[]` when none), never `q`. Other filters (dates, levels, routes, ids, codes) are recorded as typed.
- Every action writes its own entry, listed with each page below, by the owner (`user_id`), with `conference_id` null unless the action is about an account of a conference.

### The portal's pages (L268 to L278)
Every page is `GET` unless it says `POST`. "Confirm" means a `GET …/confirm` page that names the account, job or change and holds the `POST` form. A time typed in a portal form (`found_at`, `expected_end_at`) is the conference's local time (`calendar.timezone`, as the pages show times) and is stored in UTC; `found_at` may be at most 5 minutes ahead of now.

| Page | Shows | Actions (audit) |
|---|---|---|
| `/` Health (L268) | up or down (`GET /health`'s checks); response times (50th and 95th percentile from the histogram), error rate, busiest and slowest routes for `?range=hour\|day\|month`, each with an SVG line; server load, memory and each disk; database size; `storage/app` size; queue length; failed jobs; scheduled tasks with last run, result and duration; the last slow queries; the last backup; the last alerts. A value the host does not give reads "not available on this server". | none |
| `/logs` (L269.4) | the daily application logs, newest first, 100 lines a page, each opening (HTML `details`) to its masked context and stack trace. Filters: `from`, `to`, `level`, `user_id`, `route`, `request_id`, `screen`, `q` (text). Paging: `before` (a position, from the "Older" link). | none |
| `/requests` (L268.2) | request samples: time, method, route pattern, status, error code, duration, user id, client, app version, screen, request id. Filters: `status` (`5xx`, `4xx`, `slow`, `sample`), `route`, `user_id`, `request_id`, `client`, `from`, `to`; 100 a page. And the slow queries of the last 14 days (SQL with `?` placeholders, time, route, request id). | none |
| `/app-health` (L270) | the Sentry link (`portal.sentry_url`); devices whose oldest queued item has waited more than 24 hours or that have failed items (account id, client, app version, queued, oldest, failed, last error code, last success, reported); failed sends: submission and attachment routes that answered `4xx` or `5xx`, from the samples (route, status, error code, app version, user id, request id, time). | none |
| `/app-versions` (L270.5, L274.4) | the app versions in use: for each client, version and build, the number of people whose sessions used it in the last 30 days; the minimum versions and store links. | `POST /app-versions` sets `app.min_version.*` and `app.store_url.*` (`settings.update`, one entry per key changed) |
| `/audit` (L271.1) | the audit log of every conference, through `AuditReader` with the phase 9 redaction and filters (`conference_id`, `user_id`, `action`, `category`, `subject_type`, `subject_id`, `ip`, `from`, `to`); presets: sign-ins, failed sign-ins, locked accounts, interventions, giving views (who and when, never the giving). 50 a page. | none |
| `/security` (L271.2) | the findings of `security:scan`: rule, account (id and name), shortened address, counts, when found; open first, then reviewed with who, when and the note. Filter `state=open\|reviewed`. | `POST /security/{id}/review {note}` (note 3–1000 characters): `portal.finding_reviewed {finding_id, rule}` (the note is not in the entry) |
| `/incidents` (L271.3) | every incident, newest first, with its summary (at most 80 characters), the hours since it was found and the steps done. Never deleted. | `GET /incidents/new`, `POST /incidents {found_at, categories[], summary, handled_by}`: `portal.incident_created {incident_id, categories}`; `GET /incidents/{id}`; `POST /incidents/{id}/steps/{step} {done_on, note}`: `portal.incident_step {incident_id, step}`; `POST /incidents/{id}/close`: `portal.incident_closed {incident_id}` |
| `/platform` (L272) | versions (PHP, Laravel, MariaDB, the release, the Expo SDK of the build, the app builds in use); every migration with its batch or "pending" (read only); the environment (the listed keys with their values; every other key of the template only "set" or "not set"); drivers; the release and deployment history. | `POST /platform/checks/{mail\|pdf\|excel}`: runs one check and shows the result and time taken: `portal.service_check {service, ok, ms}`. Mail goes to the owner's own address. |
| `/backups` (L273) | every backup (size, result, checksum, encrypted, error code) and its last restore test; `/backups/{id}` with its restore tests. | `POST /backups/{id}/restore-tests {tested_on, result, notes}`: `backup.restore_test`, as the API's (L242.5); `GET /backups/{id}/download`: the sealed file, `backup.download` (a plaintext backup is refused, as in the API) |
| `/users` (L274.1) | lookup by `q` (email, phone or account id); `/users/{id}`: status, roles, postings (place names), second step on or off, devices (label, client, app version, last seen), sync health, the last 20 failed requests (route, status, error code, request id, time). Never a report or a figure. | the list's `portal.view` records `filters.found` (the ids found), never `q` (L281); each `/users/{id}` read is `portal.user_lookup {account_id}` (instead of `portal.view`) |
| `/jobs` (L274.2) | failed jobs: id, queue, job name, time and the error's exception class (*changed* L284.3: never any of its message; a database error adds its SQLSTATE and driver code). Never the payload. | confirm, then `POST /jobs/{uuid}/retry`: `portal.job_retry {job}`; `POST /jobs/{uuid}/forget`: `portal.job_forget {job}` |
| `/maintenance` (L274.3) | whether it is on, its message, start and expected end, and the past windows. | confirm, then `POST /maintenance {message_en, message_lg?, expected_end_at?}`: `portal.maintenance_on {window_id}`; `POST /maintenance/off`: `portal.maintenance_off {window_id}`. The IT admins are told (`maintenance_started`, `maintenance_ended`). |
| `/accounts` (L275) | the privileged accounts (the three officers, IT admins, system owners) of every conference, with their state; `/accounts/{id}` with roles, postings and second step; `/accounts/new`. | below |
| `/settings` (L278) | every system setting of the table above, with its value and default. | `POST /settings {values}`: `settings.update`, one entry per key changed; refused as a whole on any error (`would_lock_out` for an allow-list that leaves out the address in use) |
| *new* `/retention` (L340.4, D47) | each conference's retention of givers' names as the IT admin set it (`privacy.retention`: record type, years, action), whether it is confirmed (`privacy.retention_confirmed`) and its last change (when; confirmed, withdrawn, or cleared because the period was shortened). No name and no giving figure. | confirm (*changed* L340.6: `GET /retention/confirm?conference_id=&action=confirm\|withdraw`, naming the conference and, to confirm, what the next run removes, from which year and when: the date of the next run (`Retention::RUN_DAY` at `RUN_TIME`, the schedule's own values) and the rows of the year before the cutoff that run works out (*changed* L340.8: at the run's time, not today's); read as `portal.view {confirm, conference_id}`), then `POST /retention {conference_id, confirmed, note}`: the rules and the audit of `POST /admin/privacy/retention-confirmed` (the same service), so `privacy.retention.confirm {confirmed, note, via: "portal"}`; an unknown conference answers `404`, a refusal goes back to the confirm page |
| `/alerts` (L276.6) | the alerts sent, newest first: kind, time, who received it (`owner_alert_emails`, `system_owners`, `it_admins` or `none`). Never the email. | none |
| `/owner.css` | the stylesheet (no audit, no session and no cookie; *changed* L283.14: `Cache-Control: public, max-age=3600`) | none |

**Privileged accounts (L275).** The same rules and services as `users:privileged`, which stays for recovery at the console. Each action has a confirm page naming the account and the change, and is audited as the API's action is, with `via: "portal"` in its meta, plus one `portal.account.<action> {account_id}` entry:

| Action | `POST` | Rules |
|---|---|---|
| create | `/accounts {role, name, email, phone?, conference_id}` | `role`: an officer's role or `it_admin` only; creating a system owner stays at the console (L275.4). A temporary password (D76) is shown once on the result page (`no-store`) and never logged. `email_taken`. |
| reset the password | `/accounts/{id}/reset-password` | a temporary password, shown once; every session ends (D76) |
| reset the second step | `/accounts/{id}/reset-second-step {reason}` | reason 5–500 characters; `second_step_not_enabled` |
| suspend | `/accounts/{id}/suspend {until, reason}` | as the API; never the last system owner who can sign in (`last_system_owner`) |
| unsuspend | `/accounts/{id}/unsuspend` | |
| deactivate | `/accounts/{id}/deactivate` | `last_system_owner`, `invalid_status` |
| reactivate | `/accounts/{id}/reactivate` | only from `deactivated` (`invalid_status`) |
| post | `/accounts/{id}/post {office, starts_on?}` | an office posting (D27, D31) |
| end a posting | `/accounts/{id}/postings/{posting}/end {ends_on?}` | |
| change the email | `/accounts/{id}/email {email}` | `email_taken`; then the 72-hour email-code block and the old address told (L238.7) |
| close after a deletion request | `/accounts/{id}/close` | the account's pending request; `last_system_owner` |

- Never one's own account (`self_action`), except reading it.
- One owner can reset another owner's password and second step (D48, L275.3).
- The holder is emailed as `users:privileged` does today.
- *changed* (L283.3): a change to a content account is listed on the officers' "Account changes" feed as `account_changed_by_owner` and told to the other system owners; see "After the independent review (L283)". The same holds for `users:privileged` at the console.
- *changed* (L283.7): every action checks `accounts.privileged.manage` (in the system owners' team) and answers a 403 page without it.
- There is no IT admin self-registration today, so there is no "approve" action; an IT admin account is made here, approved, with a temporary password. (L283.11: the design's line "approve a pending IT admin registration" is struck out; this contract stands.)

### After the independent review (L283)
Built as written here. Additive unless it says "changed".

**A system owner's change to a content account (L283.3; changed L275.2).**
- When a system owner changes an account that reads content, in the portal or at the console (`users:privileged`), the officers' feed lists it. An account reads content when it holds an officer's role or an active or coming office posting, the officer assistant's role, or any other role that reads reports or giving (pastors, associates, zone leaders, directors, treasurers, delegated users). An IT admin account alone does not. *changed* (final finish, L347 F2): a system owner account does, since system owners read reports and giving by name (D101); its changes are listed in the home conference.
- The changes listed, by `change`: `email_changed`, `password_reset` (a temporary password), `second_step_reset`, `posting_changed` (an office posting, with `posting`), `created` (a new officer account, which opens its office posting) and *new* `reactivated`.
- Audit entry `account.changed_by_owner {change, posting?, via: "portal"|"console", operator?}`: by the owner (`user_id`; null at the console, where `operator` is the name given with `--by`), on the account, in the account's conference (a system owner account: the home conference, L347 F2).
- The holder is emailed as today; there is no new notice to the holder.
- The other system owners are told with the owner alert `account_changed_by_owner` (see "Owner alerts"). One owner alone cannot quietly take over an officer's account (the rule phase 9 set for the IT admin, L241).
- *changed* **`GET /staff/account-changes`** (`account_changes.view`, the three officers): the rows of `account.changed_by_admin` and `account.changed_by_owner`, newest first. Each row adds:
  - `kind`: `account_changed_by_admin` (an IT admin) or *new* `account_changed_by_owner` (a system owner);
  - `via`: `app` (the IT admin's changes), `portal` or `console`;
  - `by`: `{id, name}` of the person; at the console `{id: null, name}` with the operator's name.

```json
{ "id": 9123, "at": "2026-12-29T10:15:00+03:00", "kind": "account_changed_by_owner", "via": "portal",
  "change": "email_changed", "account": { "id": 41, "name": "…", "roles": ["executive_treasurer"] },
  "by": { "id": 7, "name": "…" }, "posting": null }
```

**security:scan's sixth rule, `reset_pair` (L283.3).** One person (an account, or the console's operator) changed an account's email (`user.update` with `email` in `changed`) or reset its password (`user.reset_password`), and also reset its second step (`auth.second_step.reset`), within `security.scan.reset_pair_hours` (24) hours.
- The finding is stored once per second-step reset (`window_key` `a<audit id>`), on the account (`user_id`), with `details {actor_id, via, hours}`. `actor_id` is null at the console, and `via` is `app`, `portal` or `console`.
- It never locks the account. The owners are told with the owner alert `security_reset_pair`.

**Refusals are not reported as errors (L283.2).** An `AppException` below 500 (every refusal with a code, `401`, `403`, `404`, `409`, `422`, `426`, `429`) and the `503 maintenance` answer are never reported: not logged at error level and not sent to Sentry. Every other `5xx`, `AppException` or not, is reported as before.

**Masking (L283.4).**
- Free text also hides numbers with thousands separators (`250,000`, `1,250`) and decimals with 2 to 4 places (`45000.0000`, `12.50`). Times and IP addresses are left as they are.
- A request line is written by the server field by field and keeps its own fields (status, duration, ids).
- *changed:* a logged exception's driver code is `driver_code` (it was `code`, a key hidden for sign-in codes).
- A failed backup's log entry carries the exception itself, so a database error shows only its codes and SQL with placeholders.

**Maintenance answers are not server errors (L283.5).** Request lines with `error_code: "maintenance"` are left out of the error spike (L276.3) and of the request samples. The hourly statistics still count them as `5xx`.

**`requests:aggregate` in batches (L283.6).** At most 20,000 lines or 8 MB a run, read in batches of 2,000 lines. The offset is saved after each batch, so a long cron outage is caught up over several runs.

**The portal (L283.1, L283.7, L283.8, L283.12, L283.14).**
- `/jobs` and its confirm page summarise an error line without its values. *Changed* (L284.3): no part of the message is shown, quoted or not:
  - a line holding `SQLSTATE[` reads as the exception's class, its SQLSTATE and its driver code (`Illuminate\Database\QueryException: SQLSTATE[23000] driver code 1062`);
  - any other line reads as the exception's class only (`RuntimeException`);
  - a line with no class reads as `(unknown)`.
- The account actions check `accounts.privileged.manage` (in the system owners' team); without it, a 403 page.
- Confirm pages write `portal.view`. They record no free text: `accounts {confirm: <action>, account_id}`, `jobs {confirm: "retry"|"forget"}` and `maintenance {confirm: "on"|"off"}`; never the maintenance message.
- `POST /app-versions` saves only the fields sent; a field left out keeps its value.
- The IP allow-list: only a missing settings table means "no list". Any other error reading it answers a 500 page: it fails closed.

**The portal after the screenshots (L283.16).** Pages only; no answer's shape moves.
- `/accounts/{id}` offers only the actions that apply to the account as it is: Suspend for an approved account, Lift the suspension for a suspended one, Deactivate unless it is deactivated, and for a deactivated account only Reactivate; Reset the second step only when it has one; Post to an office only for a conference account that is not an IT admin or a system owner (D19); Close only with a pending deletion request. One's own account offers none and says so.
- Roles and statuses read as labels (the app's role labels, `Approved`, `Suspended`, `Deactivated`), on `/accounts`, `/accounts/{id}`, `/users` and `/users/{id}`.
- A refused maintenance form names its fields in words ("The message in English field is required."), never a field's key.
- The incident form's checkboxes are a row each: the box, then its label, left-aligned.

## Phase 9: IT admin console (contract, 2026-12-28)

Design: `docs/p9/DESIGN.md` (faults G1 to G14, Lead decisions L237 to L260). Requirements: D2, D14, D19, D24, D25, D29, D31, D35, D42, D46, D47, D51, D62, D69, D76–D79, D82. **Status: contract, being built.** Every addition is additive unless it says "changed", "removed" or "renamed". Dates are `YYYY-MM-DD` in the conference timezone (D82); times are ISO 8601. Errors use the baseline envelope `{error: {code, message, details}}`; every `403` is `forbidden` unless a more specific code is named; a `422` names its `field` in `details` as before. Every new read is scoped to the caller's conference: an id of another conference answers `404 not_found`, as an unknown one. Points that went beyond or narrowed the design are marked "settled" with the Lead's decision (L256 to L260).

**No report content for the IT admin (D2, D62, L244).** No answer in this section carries a report's answers, a member's name or a giving amount, except `GET /interventions/{id}/report` and `GET /interventions/{id}/paper` while an approved intervention is live (names hidden, D69). Free text people wrote about a report (return notes, edit reasons) is hidden from readers who do not receive that report (L243.3).

**Secrets never leave their answer.** No password, code, TOTP secret, QR, recovery code, email code, challenge or device id is ever written to the log or the audit log. Every answer that carries one is `Cache-Control: no-store, private` with no `ETag`.

### Permissions and account kinds (L241, L253)
| Permission | Granted to | For |
|---|---|---|
| *new* `accounts.privileged.manage` | `system_owner` | creating, resetting, suspending, deactivating, reactivating, re-posting and second-step-resetting privileged accounts (L241.1) |
| *new* `support.manage` | `it_admin` | the support log (L253) |
| *new* `account_changes.view` | `president`, `executive_secretary`, `executive_treasurer` | "Account changes by the IT admin" on Staff (L241.2). Settled (L256.4). |

Unchanged: the officers keep `targets.manage` (L249); `users.manage`, `users.approve`, `postings.manage`, `edit_requests.decide`, `backups.manage`, `audit.view`, `settings.manage` and `departments.manage` stay with the IT admin. `RBAC_MATRIX.md` is updated with the build.

- **Privileged account:** an account holding `president`, `executive_secretary`, `executive_treasurer`, `it_admin` or `system_owner`, or the posting asked for would give one of them (a `holder` posting in an office).
- **Content account:** any other account that can read report content: district and associate pastors, zone leaders, departmental directors, church treasurers and assistants, auditors (phase 11), officer assistants and delegated users (settled, L256.5).

### Sign-in (L238, L239, L240)

#### `POST /auth/login` (changed)
**Request.** `identifier`, `password` and `device_name?` as before, plus:
- *new* `client`: `web` | `ios` | `android` (`422 validation_failed` otherwise). Optional, default `web`, the strictest limits (settled, L256.1): optional keeps older clients and the test suite working; the app always sends it (G13).
- *new* `device_id`: the random id the app keeps on the device (web: local storage; phones: the secure store), 16–128 characters of `A–Z a–z 0–9 _ -`. Only its sha256 is stored. Without it the sign-in counts as from a new device every time.

**Checks, in order** (the first four as before): the IP and identifier lockouts (`429 too_many_attempts {minutes}`, now growing, below); the password (`401 invalid_credentials`); the status (`403 account_rejected`, `403 account_deactivated`, *new* `403 account_suspended {until}`); an expired temporary password (`401 temporary_password_expired`). Then one of two answers.

**Answer A, a token.** `200 {token, user}` as before, when:
- the account has no second step (not required and not turned on); or
- the second step is required but not enrolled yet. The token is then a restricted session (below) and `user` is the minimal profile with `second_step.enrolment_required: true`.

**Answer B, a challenge.** When the account is enrolled (required or turned on):
```json
{ "second_step": { "challenge": "Zx…64 characters…", "expires_at": "2026-12-28T10:10:00+03:00",
    "methods": ["totp", "recovery", "email"], "email_hint": "j•••@g•••.com", "attempts_left": 5 } }
```
- No `token` and no `user`: no bearer token exists before the second step (L238.3).
- `challenge`: 64 random characters, valid 10 minutes, 5 tries over all methods, stored hashed.
- `methods`: `totp` and `recovery` always; `email` only when the account has an email and the fallback is not blocked (L238.7). `email_hint` masks the address; `null` without one, and `null` while `email` is not offered. (`users.email` is required, so "without one" means a blanked address.)
- A temporary password still counts: it is checked before the challenge, and after the second step the token is in the D76 state (L238.5). So an IT admin who sets a temporary password cannot pass the user's authenticator.

**Audit (L240.1).**
- `auth.login {method: password|totp|recovery|email, client, temporary_password?, new_device, session_id}` when a token is issued (answer A, or after the second step). A challenge alone writes nothing. *(as built: `session_id` added, the token's id, so the entry matches `auth.logout` and `auth.session_revoked`.)*
- `auth.login_failed {reason, identifier_hash?}` on every failure. `reason` is `invalid_credentials`, `account_rejected`, `account_deactivated`, `account_suspended` or `temporary_password_expired`. The entry names the user when the account is known; otherwise `identifier_hash` is the sha256 of what was typed, trimmed and lower-cased.
- `auth.lockout {scope: identifier|ip, level, minutes, identifier_hash?}` on every lock. *(as built: `scope` added; an IP lock is always level 1, 15 minutes, as the address budget does not grow.)*

#### `POST /auth/second-step` (new, public)
`{challenge, method: totp|recovery|email, code, device_name?}`.
- `code` for `totp` and `email`: 6 digits (spaces ignored). For `recovery`: `XXXXX-XXXXX`; case, spaces and the dash are ignored.
- `200 {token, user}`: the answer of sign-in. The session follows the challenge's `client`.
- `401 second_step_challenge_expired`: unknown, expired, used, or out of tries. The app goes back to the password step.
- `422 second_step_code_invalid` (field `code`), `details {attempts_left}`. A TOTP step already used is invalid (no replay).
- `422 second_step_method_unavailable` (field `method`), `details {reason: no_email|email_recently_changed|no_email_code|no_recovery_codes, until?}`.
- `429 second_step_locked {minutes}` with `Retry-After`: 10 failed codes in 15 minutes lock the account's second step; locks grow as sign-in lockouts do.
- `429 too_many_attempts {minutes}`: the IP budget, shared with sign-in.
- `403 account_suspended {until}`, `403 account_deactivated` or `403 account_rejected` when the status changed during the challenge.
- Audit: `auth.second_step.success {method}`, `auth.second_step.failed {method, attempts_left}`, `auth.second_step.locked {level, minutes}`, `auth.recovery_code.used {remaining}`, and the token's `auth.login`.

#### `POST /auth/second-step/email` (new, public)
`{challenge}` → `202 {sent: true, expires_at, resend_after}`, `no-store`.
- `resend_after`: a whole number of seconds before another code may be asked for (`60` just after a send). **Settled by the Lead (2026-12-28).**
- A 6-digit code valid 10 minutes goes to the account's email. It is sent at once, not queued: the queue drains only once a minute (settled, L256.18).
- A new code replaces the previous one, and the challenge's `expires_at` moves to the code's expiry. Tries are the challenge's 5.
- At most one email a minute and 5 an hour per account: `429 too_many_requests` with `Retry-After`.
- `401 second_step_challenge_expired`; `422 second_step_method_unavailable {reason: no_email|email_recently_changed, until?}`; `503 mail_unavailable` when the mail transport fails.
- **The 72-hour block (L238.7).** After anyone other than the user changes the account's email (`PUT /admin/users/{id}`, `users:privileged`), the email fallback is off for 72 hours and the old address is told. Audit `auth.email_fallback_blocked {until, old_address_told}` (as built), by the person who changed it.
- Audit `auth.email_code.sent`.
- The IP budget of sign-in applies here too (`429 too_many_attempts {minutes}`).

#### Error shapes of the second step (settled by the Lead, 2026-12-28)
The usual envelope `{error: {code, message, details}}`; the extra data are named fields of `details`, as every `422` names its `field` there.
```json
{ "error": { "code": "second_step_code_invalid", "message": "The code is not correct.",
    "details": { "field": "code", "attempts_left": 4 } } }
```
- `second_step_code_invalid` (`422`): `details {field: "code", attempts_left?, locked_until?}`.
  - `attempts_left`: the challenge's tries left (sign-in), or the pending secret's (`POST /me/second-step/totp/confirm`). Absent where no count applies (`/me/second-step/totp`, `recovery-codes`, `DELETE /me/second-step`).
  - `locked_until` (ISO 8601): only on the failure that has just locked the account's second step; the next code answers `429 second_step_locked`.
- `second_step_method_unavailable` (`422`): `details {field: "method", reason, until?}`; `until` (ISO 8601) only with `email_recently_changed`.
- `second_step_locked` (`429`, `Retry-After` in seconds): `details {minutes, locked_until}`.
- `too_many_attempts` (`429`, `Retry-After`): `details {minutes}` (as built; the message names the minutes too).
- `too_many_requests` (`429`, `Retry-After`): `details null`, as for every route throttle.

#### The restricted session: enrolment required (L238.4)
- **Who:** an **approved** account whose `second_step.required` is true and that has no confirmed authenticator. This includes a signed-in user who becomes required later (a new role, or the extra-roles setting).
- **A pending account is never asked to enrol** (settled by the Lead, 2026-12-28). It gets the pending answer as today (`GET /me` with `status: "pending"`, every app route `403 forbidden` from `approved`); `second_step.enrolment_required` is `false` for it, and `403 second_step_enrolment_required` never applies. Enrolment starts at the first request after approval.
- **Open routes:** `GET /me` (minimal profile), `POST /auth/logout`, `POST /auth/password`, `GET /me/second-step`, `POST /me/second-step/totp` and `POST /me/second-step/totp/confirm`. Public routes stay public; `GET /config` adds `signed_in` as it does under D76.
- **Every other signed-in route** answers `403 second_step_enrolment_required` before any model is looked up, like D76's `password_change_required`.
- **With a temporary password too:** `403 password_change_required` comes first, also on the three `me/second-step` routes. A new account changes its password, then enrols (L238.5).
- **Middleware:** a new `second.step` sits on every signed-in route except those above. A test sweeps the route list, as for D76.

#### `GET /me` and the sign-in `user` (changed, additive)
- *new* `second_step: {required: bool, enabled: bool, enrolment_required: bool}`.
- *new* `session: {id, client, class: privileged|other|native, idle_minutes: int|null, expires_at}`: the current token. A token made before phase 9 (no class) reads as `client: "web"`, `class: "privileged"` (the strictest limits), its `expires_at` its creation plus `session.web_max_hours`.
- The minimal profile (D76, or enrolment required) carries both blocks too; its lists stay empty.
- *new* (p11, L315.5.10) `abilities: {treasury_analysis: bool}`: whether `GET /treasury/analysis` answers the account for at least one district (the workspace, a pastor or associate of a district, an auditor of one of its churches, or a member of the unit that owns a weekly treasury form; never an IT admin or a system owner). The app's guard of the analysis reads it. The minimal profile sends `false`.

#### Who must use the second step (L238.2, L238.6)
`second_step.required` is true for:
- system owners, IT admins and the three officers;
- every account holding `giving.view`: district and associate pastors, church treasurers and assistants, and auditors in phase 11;
- the roles listed in the setting `security.second_step_extra_roles`.

Everyone else may turn it on. There is no grace period.

#### `/me/second-step` (new; signed in, `password.changed`)
- **`GET /me/second-step`** → `{required, enabled, method: "totp"|null, confirmed_at, recovery_codes_left, email_fallback: {available, blocked_until}, pending: {expires_at}|null}`. `recovery_codes_left` is `0` when not enabled.
- **`POST /me/second-step/totp {current_password, code?}`** starts an authenticator, or replaces one. Answer `200 {secret, otpauth_uri, qr_svg, expires_at}`, `no-store`:
  - `secret`: base32 (RFC 4648, no padding, 32 characters), for typing by hand.
  - `otpauth_uri`: `otpauth://totp/{issuer}:{account}?secret=…&issuer=…&algorithm=SHA1&digits=6&period=30`. `issuer` is the setting `org.app_name`; `account` is the email, else the phone.
  - `qr_svg`: that URI as an SVG (chillerlan, D86). The app draws it with `react-native-svg`.
  - The pending secret lasts 15 minutes; a new start replaces it.
  - When already enrolled, `code` is required: a current TOTP or a recovery code (`422 second_step_code_invalid`). Someone who lost the phone and the codes goes through the IT admin's reset.
  - Errors: `422 current_password_wrong` (field `current_password`); `429 too_many_requests` (6 a minute per account, the password-change budget).
- **`POST /me/second-step/totp/confirm {code}`** → `200 {recovery_codes: ["ABCDE-FGHJK", …], confirmed_at}`, `no-store`.
  - The secret becomes active.
  - Ten new recovery codes replace any old ones. Each is 10 characters from `ABCDEFGHJKLMNPQRSTUVWXYZ23456789`, shown as `XXXXX-XXXXX`, shown once and stored hashed.
  - Every other token of the account is revoked (L238.4), and the current token leaves the enrolment state.
  - "I have saved them" is a step in the app; the server does not wait for it.
  - Errors: `409 second_step_no_pending` when nothing was started or it expired; `422 second_step_code_invalid {attempts_left}`. A pending secret takes 5 tries, then `409 second_step_no_pending`.
  - Audit `auth.second_step.enrolled {method: "totp", replaced: bool, tokens_revoked}`; the user is told by `security_second_step_changed`.
- **`POST /me/second-step/recovery-codes {current_password, code}`** (`code`: a current TOTP) → `200 {recovery_codes}`. The old codes stop working. Audit `auth.recovery_codes.regenerated`; notice `security_second_step_changed`.
- **`DELETE /me/second-step {current_password, code}`** turns the second step off, only when it is not required (`403 second_step_required`). Audit `auth.second_step.disabled`; notice `security_second_step_changed`.
- The last two need a full session; in the enrolment state they answer `403 second_step_enrolment_required`.

#### Sessions (L239)
Every token is one session. Its class and limits come from sign-in's `client`:

| `client` | Class | Idle limit | Absolute limit |
|---|---|---|---|
| `web` | `privileged`: system owners, IT admins, the three officers (decided at sign-in) | `session.web_idle_minutes_privileged` (15) | `session.web_max_hours` (12) from sign-in |
| `web` | `other`: everyone else | `session.web_idle_minutes_other` (30) | `session.web_max_hours` (12) |
| `ios`, `android` | `native` | `session.phone_idle_days` (14 days; changed in phase 10, L279.5: was none) | `session.native_days` (30) from sign-in |

- Phones had no idle limit (L256.2) until the app lock existed (L237.2); since phase 10 (L279.5) they end after `session.phone_idle_days` without use, see "Phone sessions get an idle limit".
- **Known limit (L265.3):** `client` is taken on trust, so a browser that says `ios` gets the native class. See "After the API review (L265)".
- Idle limits are read on every request, so a changed setting applies at once. The absolute limit is fixed when the token is made, so it applies to new sign-ins.
- An idle or an absolute expiry answers `401 session_expired` (changed: the absolute one was the plain `401 unauthenticated`).
- *new* (L262.3, additive): `401 session_expired` carries `details: {reason}`, `idle` (unused longer than the class's idle limit) or `absolute` (past the token's end; checked first, so a token past both reads `absolute`). The app says "after a time without use" only for `idle`; for `absolute`, or with no reason, "Your session ended. Please sign in again." Every other `401` keeps `details: null`. **Built (L262).**
- *removed:* the setting `session.idle_timeout_minutes`. Its stored rows stay, unread.

#### `/me/sessions` (new; any full session)
- **`GET /me/sessions`** → `{data: [{id, client, label, ip_hint, created_at, last_used_at, expires_at, current}]}`, last used first.
  - `label`: for web, the browser and system read from the user agent ("Chrome on Windows"); for phones, the `device_name` sent at sign-in.
  - `ip_hint`: the first two parts of the address (`41.210.x.x`; IPv6: the first four groups).
  - L239.3's "rough place" is this label and hint (settled, L256.3). A place from the IP address needs a GeoIP database, which is not planned.
- **`DELETE /me/sessions/{id}`** → `200 {ok: true}`. Own sessions only, else `404`; removing the current one signs out. Audit `auth.session_revoked {session_id}`.
- **`POST /me/sessions/sign-out-others`** → `200 {revoked: n}`. Audit `auth.sessions_revoked {count}`.
- **`POST /auth/logout`** (answer unchanged) now writes `auth.logout {session_id}`.

**New devices (L239.4).** Once sign-in issues a token, the device is new when its `device_id` hash is one the account has not used before, or when no `device_id` was sent. The account's very first device is the exception. A new device:
- writes `auth.new_device {client, label}`;
- tells the user with `security_new_device`, in the app and by email;
- is remembered from then on.

There is no "remember this device" skip: the second step is asked at every password sign-in (L239.5).

#### Lockouts (L240.2)
- **Sign-in:** 5 failures in 15 minutes lock the identifier for 15 minutes. Each further lock within 24 hours of the last one doubles: 15 minutes, 30, 60, up to 24 hours. The IP budget (40 failures in 15 minutes) stays. Both answer `429 too_many_attempts {minutes}` with `Retry-After`, the same for unknown accounts.
- **Second step:** the same growth on its own counter (`429 second_step_locked`).
- The IT admin's password reset and `POST /admin/users/{id}/unlock` clear both.

#### Security headers (L240.3)
- Every API answer: `X-Content-Type-Options: nosniff`, `X-Frame-Options: DENY`, `Referrer-Policy: no-referrer`.
- Over HTTPS: `Strict-Transport-Security: max-age=31536000; includeSubDomains`.
- The web app's `.htaccess` (from `deploy/build-package.sh`) sends the same, plus a content security policy fitted to the Expo web export, listed in `docs/deployment.md`.

#### Breached passwords (L240.4)
- Every password that is **set** is also checked with Laravel's `Password::uncompromised()`: registration, `POST /auth/reset-password`, `POST /auth/password` and the IT admin's chosen password. Passwords the API generates are not checked.
- Only the first 5 characters of the password's SHA-1 hash leave the server.
- A breached password answers `422 validation_failed` (field `password`) with "This password has appeared in a data breach. Choose another."
- When the check cannot be reached, the password is accepted and the miss is logged, never the password.
- D79's 8 to 12 characters still apply.

### Accounts (L241, L246)

#### Privileged accounts (L241.1, G2, G3)
For a caller without `accounts.privileged.manage`, these answer `403 privileged_account` when the account, the role or the posting is privileged:
- `POST /admin/users` with `role` `president`, `executive_secretary` or `executive_treasurer` (changed: was allowed);
- `PUT /admin/users/{id}` and, under `/admin/users/{id}`: `posting`, `deactivate`, `reactivate`, `reset-password`, `suspend`, `unsuspend`, `second-step/reset`;
- `POST /admin/postings`, `POST /admin/postings/transfer`, `POST /admin/postings/{id}/end`, and `POST /admin/departments/{id}/members`, for an office `holder` posting or a privileged account's posting;
- `POST /admin/deletion-requests/{id}/close` of a privileged account.

So an IT admin can no longer reset or deactivate another IT admin (G3). The IT admin may still open these accounts (`GET /admin/users/{id}`), sign them out and unlock them (settled, L256.6: both protect the account and open nothing; audited, and the holder is told).

**Built (parts 3, 5 and 6).** A transfer checks both postings.

**`php artisan users:privileged`** (new; used until the owner portal exists):
- Actions: `create --role= --name= --email= [--phone=]`, `reset-password {user}`, `reset-second-step {user} --reason=`, `suspend {user} --until= --reason=`, `unsuspend {user}`, `deactivate {user}`, `reactivate {user}`, `post {user} --office= [--starts-on=]`, `end-posting {posting} [--ends-on=]`, `close {deletion-request}`, *new* (L265.6) `email {user} --to=<address>`.
  - **Built (parts 3, 5 and 6).** `close` takes the request's id and closes a pending request of a privileged account as the API closes any other ("Account deletion" below); a request of an account that is not privileged answers `not_privileged`. `suspend` and `unsuspend` keep the API's rules ("Suspend" below); suspending the last system owner who can sign in is refused as `last_system_owner`, as deactivating is.
  - `{user}` is the account's id or email, in the conference or a system owner. `--role` is `president`, `executive_secretary`, `executive_treasurer`, `it_admin` or `system_owner`; a system owner gets no conference (team 0), an officer also gets the office's `holder` posting. `--office` is one of the three offices.
- Every action needs `--by="<owner's name>"` (2–120 characters) and `--conference=<slug>`.
- Same rules, audit actions and notices as the API, with `user_id` null and `meta {via: "console", operator}` added to every entry the action writes (an entry's own `via`, such as `role.grant {via: posting}`, is kept). A temporary password is printed once, to the terminal only.
- It manages privileged accounts only: any other target answers `not_privileged` (except `post`, whose posting makes the account privileged), as does `end-posting` of a posting that is not an office's and whose holder is not privileged. Other refusals: `last_system_owner` (deactivating the last system owner who can sign in), `email_taken`, `ambiguous_target` (use the id), `second_step_not_enabled`, `invalid_status {status}` (reactivate only from `deactivated`, G4; deactivate an account already deactivated), validation messages. A refusal prints its code and message and exits 1.
- Where it runs (settled, L256.7): where a shell exists (cPanel Terminal), or a one-off cron line; `docs/deployment.md` explains both. Phase 10's portal replaces it.

#### Notices on content accounts (L241.2)
Each of these, done by an IT admin on a content account:
- create;
- password reset;
- second-step reset;
- email change;
- posting change (open, end, transfer, `POST /admin/users/{id}/posting`);
- *new* (L265.8) a registration approved (`POST /registrations/{user}/approve`): `registration_approved`, with the district posting, on the officers' feed only; the account is not sent `account_changed_by_admin` for it (it asked to register and gets `account_approved`, one notice per event). A zone-leadership claim's zone posting adds `posting_changed`, told as any posting is.

Each one:
- tells the holder with `account_changed_by_admin`, in the app and by email when there is one. An email change also emails the old address.
- is listed for the officers by `GET /staff/account-changes` (from the audit entry `account.changed_by_admin {change, posting?}`, by the IT admin, on the account).

Only a change by an account holding `it_admin`, to another account that is a content account, does this: a system owner's change and the console's are not "the IT admin's". A new account gets one `created` notice, not one per posting; `POST /admin/users/{id}/posting` gives one `posting_changed`. **Built (parts 3 and 5).**

**`GET /staff/account-changes?days=30&page=`** (new, `account_changes.view`) → `{data: [{id, at, change, account: {id, name, roles}, by: {id, name}, confirmed_by: {id, name}|null, posting: {post_type, position, target: {type, id, name}}|null}], meta: {current_page, last_page, per_page, total}}`, newest first. *changed* (L265.9): `confirmed_by` is the officer who confirmed a seat or a delegation (`assistant_seated`, `delegation_granted`), else null.
- `change` is `created`, `password_reset`, `second_step_reset`, `email_changed` or `posting_changed`; *new* (L265.2) `assistant_seated` and `delegation_granted`, when the officer confirms a seat or a delegation an IT admin prepared; *new* (L265.8) `registration_approved`, with the posting.
- `days` is 1–90 (default 30).
- Only changes made by IT admins, on content accounts.
- `posting.target` is always an object (settled, L259.3): `type` is `zone`, `district`, `church` or `department` (a unit posting), `id` the place's id and `name` its current name (`null` only if the place is gone). Entries written before part 5 read the same way. **Built (part 5).**

#### `GET /admin/users` (changed, `users.manage`)
- *new* filters:
  - `status` adds `suspended`;
  - `church=<id>` and `department=<id>`;
  - `second_step=enabled|missing` (`missing`: required, not enrolled);
  - `locked=1`;
  - `sort=name|last_login|last_activity` (default `name`);
  - `per_page` 10–100 (default 25).
- The answer keeps the Laravel paginator shape (`data`, `current_page`, `last_page`, `per_page`, `total`, …). It was always paged; G8 is the app's missing pager.
- Rows add `last_activity_at` (the newest use of any of the account's tokens), `suspended_until`, `second_step: {required, enabled}`, `locked: bool`, `privileged: bool` and `can: {manage: bool}`.
- `GET /admin/users/{id}` adds the same, plus `suspension_reason`.
- **Built (part 5).** The answer keeps the paginator shape, which the app reads. What the new fields mean:
  - `last_activity_at`: the newest `last_used_at` of the account's tokens (a token never used counts from its `created_at`), else `last_login_at`; null for an account that never signed in.
  - `sort=last_login` and `sort=last_activity` put the newest first and accounts with none last; ties are ordered by name.
  - `locked`: a live sign-in lock or second-step lock. `locked=1` lists those accounts.
  - `second_step.required`: the account holds a role that must use the second step (the fixed ones and `security.second_step_extra_roles`). `second_step=missing` lists accounts that hold one and have not set it up; `enabled` lists those that have.
  - `church=<id>`: a current posting at that church (treasurers, assistants, associates). `department=<id>`: a current posting in that unit. `district` works as before. An id of another conference finds no one.
  - `zone=<id>` (changed, L262.4): a current posting (active, dated today) to that zone or station, to a district in it, or to a church in it (by the church's district today). It was active district postings only. As before, `zone` is ignored when `district` is sent.
  - `privileged` is L241.1's privileged account; `can.manage` is false when it is privileged and the caller lacks `accounts.privileged.manage`.

#### `GET /admin/users/form-options` (new, `users.manage`)
The steps of D25's cascade per role, so one picker serves new account, change posting, Teams, the transfer tool and registration (L246.2).
```json
{ "roles": [
  { "role": "district_pastor", "label": "District Pastor", "steps": ["zone", "district"], "optional": ["church", "zone_leader"],
    "positions": ["district_pastor"], "privileged": false, "can_create": true },
  { "role": "associate_pastor", "label": "Associate Pastor", "steps": ["zone", "district"], "optional": ["church"],
    "positions": ["associate_pastor"], "privileged": false, "can_create": true },
  { "role": "church_treasurer", "label": "Church Treasurer", "steps": ["zone", "district", "church"], "optional": [],
    "positions": ["church_treasurer", "assistant_treasurer"], "privileged": false, "can_create": true },
  { "role": "zone_leader", "label": "Zone Leader", "steps": ["zone"], "optional": ["district"],
    "positions": ["zone_leader"], "privileged": false, "can_create": true },
  { "role": "departmental_director", "label": "Departmental Director", "steps": ["department"], "optional": [],
    "positions": ["director"], "privileged": false, "can_create": true },
  { "role": "president", "label": "President", "steps": [], "optional": [], "positions": ["holder"], "privileged": true, "can_create": false } ] }
```
- `steps` come in order. `zone` means a zone or the station. `optional` steps may be skipped. `zone_leader` is the "also leads the zone" tick.
- The choices come from existing reads: `GET /directory/org` (zones › districts; the app leaves out retired ones), `GET /churches?district=` and `GET /admin/departments`.
- `can_create` is false for privileged roles unless the caller holds `accounts.privileged.manage`. Roles that `POST /admin/users` never takes (`it_admin`, `system_owner`, `officer_assistant`, `delegated_user`) are not listed.
- **Built (part 5)**, in this order: `district_pastor`, `associate_pastor`, `church_treasurer`, `zone_leader`, `departmental_director`, `president`, `executive_secretary`, `executive_treasurer`. `label` is the role's English name; the app words roles through its own terms.

#### `POST /admin/users` (changed)
- Church treasurers and assistants (D63, G8) are created with `role: church_treasurer`, `position: church_treasurer|assistant_treasurer` and `church_id` (the API took them already; the app now offers them).
- New checks:
  - `district_id` inside `zone_id`, else `422 district_not_in_zone`;
  - `church_id` inside `district_id`, else `422 church_not_in_district` (as before);
  - every id in the caller's conference, else `422 validation_failed`;
  - no retired item, else `422 item_retired`;
  - a privileged role, else `403 privileged_account`.
- Sends the L241.2 notices. The D31 `warnings` are as before.
- *new* `acknowledge_warnings` (boolean, settled, L259.1). Without it, a post that breaks the usual pattern answers `409 posting_warnings {warnings}`, the warnings of all the account's postings in one list, and nothing is saved. With it, the account is saved and the answer's `warnings` lists them, as before.
- **Built (parts 3 and 5).**

#### `POST /admin/users/{id}/posting` (changed, L259.1)
- *new* `acknowledge_warnings`, as on `POST /admin/users`: without it, `409 posting_warnings {warnings}` and nothing changes (the old pastorate is not ended).
- `district_id` and `church_id` must be in the caller's conference, else `422 validation_failed`; a retired one is `422 item_retired`.
- **Built (part 5).**

#### `PUT /admin/users/{id}` (changed, G14)
- The audit is `user.update {changed: [field], before: {field: value}, after: {field: value}}` (settled, L256.8). `changed` lists every field that changed. `name`, `email` and `phone` are listed there only, never their values, because the audit log outlives an account closed under L254; other fields (`language`) keep their old and new values in `before` and `after`. The email is stored in lower case.
- An email change:
  - emails the old address;
  - tells the holder with `account_changed_by_admin {change: email_changed}`;
  - blocks the email fallback for 72 hours (L238.7);
  - is listed on the officers' feed.
- **Built (part 3).**

#### Suspend (new, L246.4, `users.manage`)
- **`POST /admin/users/{id}/suspend {until, reason}`** → `200 {user}` (the list row).
  - `until`: a date after today, at most 366 days ahead. It is the last day of the suspension.
  - `reason`: 3–500 characters.
  - Only an `approved` account: otherwise `409 invalid_status {status}`. Yourself: `422 self_action`.
  - Every token is revoked with reason `suspended`. A device still bearing one gets `401 account_suspended` and wipes that person's local data, as L207 does for deactivation. The app warns before suspending that reports not yet sent from that phone are lost.
  - Sign-in answers `403 account_suspended {until}`, never the reason.
  - Audit `user.suspend {until, reason}`.
- **`POST /admin/users/{id}/unsuspend`** → `200 {user}`, back to `approved`. `409 invalid_status` unless suspended. Audit `user.unsuspend`.
- **`users:lift-suspensions`** (hourly) lifts a suspension on the day after `until`, in conference time. Audit `user.unsuspend {automatic: true}` with `user_id` null.
- **`POST /admin/users/{id}/reactivate`** (changed, G4, L259.5): only from `deactivated`; otherwise `409 invalid_status {status}`. A suspended account leaves only through unsuspend. Before, it approved any status. **Built (part 3).**
- **Built (part 5).** Also:
  - a sign-in after `until` lifts the suspension at once, with the same `user.unsuspend {automatic: true}` entry, instead of waiting for the hourly task;
  - a second-step challenge still waiting when the account is suspended ends with it (`403 account_suspended` at the code step, and when an email code is asked for);
  - `POST /admin/users/{id}/deactivate` also takes a suspended account and clears the suspension;
  - the old devices' `401 account_suspended` holds while the account stays suspended; after unsuspend or the lift they get the plain `401`.

#### The person's security panel (new, L246.6, `users.manage`)
**`GET /admin/users/{id}/security`:**
```json
{ "status": "approved", "suspended_until": null, "last_login_at": "…", "last_activity_at": "…",
  "lockout": { "locked": false, "until": null, "level": 0, "second_step_locked_until": null },
  "second_step": { "required": true, "enabled": true, "confirmed_at": "…", "recovery_codes_left": 8, "email_fallback_blocked_until": null },
  "sessions": [ { "id": 51, "client": "android", "label": "Samsung SM-A515F", "ip_hint": "41.210.x.x",
                  "created_at": "…", "last_used_at": "…", "expires_at": "…" } ],
  "recent_sign_ins": [ { "at": "…", "result": "success", "method": "totp", "client": "web",
                         "label": "Chrome on Windows", "ip_hint": "…", "new_device": false } ] }
```
- `recent_sign_ins`: the last 20 sign-in events from the audit log. `result` is `success`, `failed` or `locked`; `method` is `password`, `totp`, `recovery`, `email` or `null`.

The panel's actions:
- **`POST /admin/users/{id}/unlock`** → `200 {ok: true}`. Clears the sign-in and second-step locks. Audit `user.unlock`.
- **`POST /admin/users/{id}/sign-out`** → `200 {revoked: n}`. Revokes every token; the devices get the plain `401`, with no wipe. Audit `user.sign_out_all {count}`.
- **`POST /admin/users/{id}/second-step/reset {reason}`** (`reason`: 5–500 characters) → `200 {user}`.
  - Clears the authenticator and the recovery codes and revokes every token. The holder enrols again at the next sign-in.
  - Errors: `409 second_step_not_enabled`; `403 privileged_account`.
  - Audit `auth.second_step.reset {reason}`; notice `account_changed_by_admin {change: second_step_reset}`; listed on the officers' feed.
  - It also clears the sign-in and second-step locks (L257.3: the IT admin's reset clears both).

**Built (part 5).** Details:
- The panel is open on every account of the conference, privileged ones included (L256.6); it carries no report content.
- `sessions` are the live sessions, as `/me/sessions` lists them, without `current`.
- `recent_sign_ins`, newest first, come from `auth.login` (`success`), `auth.login_failed` and `auth.second_step.failed` (`failed`), and `auth.lockout` and `auth.second_step.locked` (`locked`). `method` is the sign-in's method for a success, `password` for a failed password step, the code's method for a failed code, and `null` for a lock. `client` and `new_device` are known for a success only (`null` and `false` otherwise). `label` is the session's when it still exists, else the browser read from the entry's user agent. `ip_hint` is the entry's address, shortened.
- Unlock and sign-out work on privileged accounts too (L256.6). Each tells the holder with `account_changed_by_admin {change: unlocked}` or `{change: signed_out}`, in the app and by email, but neither is listed on the officers' feed: they protect the account and open nothing.
- `user.unlock {sign_in, second_step}` records which locks were live (booleans).
- Sign-out also ends the account's waiting second-step challenges. On one's own account it answers `422 self_action` (Profile › Devices signs out one's own sessions).

#### Registrations (changed, L246.7)
`POST /registrations/{id}/reject`: `reason` is required, 3–500 characters (it was optional). `POST /treasurer-registrations/{id}/reject` (the pastors' approvals) is unchanged. **Built (part 5).**

#### Account deletion (new, L254.2)
**The person's side:**
- **`POST /me/deletion-request {password, reason}`** → `201 {deletion_request: {id, status: "pending", requested_at}}`.
  - `reason`: 5–1000 characters.
  - Errors: `422 current_password_wrong` (field `password`); `409 deletion_request_pending`.
  - Audit `account.deletion_requested`.
  - Tells the IT admins with `account_deletion_requested`. For a privileged account, the system owners are emailed instead (`OWNER_ALERT_EMAILS`; *changed* after L265: else the system owners' own accounts, but not the one who asked).
- **`GET /me/deletion-request`** → `{deletion_request}`, or `{deletion_request: null}`.
- **`DELETE /me/deletion-request`** withdraws a pending request. Audit `account.deletion_withdrawn`.
- **Built (part 6).** Details:
  - The three routes are open to any signed-in account past the second step (as `/me/sessions`), pending accounts included. `POST` is throttled as the password change (6 a minute per account).
  - `POST` checks the fields, then the password, then the pending request. `reason` is trimmed. The wrong password is `422 current_password_wrong` with `details {field: "password"}`, the shape of the other current-password checks.
  - The person's `deletion_request` is `{id, status, requested_at, decided_at, note}`: `GET` gives the account's newest request, whatever its status (`note` is the IT admin's note on a refusal or a close).
  - `DELETE` answers `{ok: true}`; with no pending request, `409 not_pending`.
  - A privileged account's request emails the addresses of `OWNER_ALERT_EMAILS` (the name and a link only, never the reason); no IT admin is told. *changed* after L265: with no valid address there, it emails the system owners' own accounts instead (levels 1 and 2 of "Owner alerts", never level 3), leaving out the system owner who made the request (they know; the others act). The addresses of `OWNER_ALERT_EMAILS` are sent as they are, with no filtering. With no other owner, nobody is emailed and the request stays pending. Any other request tells the conference's holders of `users.manage`.
  - Audit `account.deletion_requested {deletion_request_id}` and `account.deletion_withdrawn {deletion_request_id}`; the reason is never logged.

**The IT admin's side (`users.manage`):**
- **`GET /admin/deletion-requests?status=pending|closed|refused|withdrawn&page=`** → `{data: [{id, status, account_id, account: {id, name, roles}, reason, requested_at, decided_at, decided_by: {id, name}|null, note}], meta}`.
  - *changed* (L263, additive): rows add `account_id`, the account's id beside `account`, so the app can name a request "Former user #id" whatever happens to the account. `account` (and `decided_by`) are now read with soft-deleted accounts included, so `account` is not null in practice: an account cannot be purged while a request names it (the foreign key), and after a close it reads "Former user #id". `decided_by` is null only for the console and for a withdrawal. **Built (L263).**
- **`POST /admin/deletion-requests/{id}/close {note?}`:**
  - ends the account's current postings today;
  - deactivates it, revoking its tokens with reason `deactivated` (the L207 wipe);
  - replaces the name with `Former user #<id>`, the email with `former-user-<id>@invalid` and the phone with null;
  - clears the second step and the devices.
  - Reports, sign-offs and church records keep the id and show "Former user #<id>".
  - Errors: `409 not_pending`; `403 privileged_account`.
  - Audit `account.closed`, with no old name, email or phone. The person is told by email first when they have one.
- **`POST /admin/deletion-requests/{id}/refuse {note}`** (`note`: 3–500 characters): for a request that cannot be closed yet, for example a post not yet handed over. The person is told with `account_deletion_decided` (settled, L256.9).
- **Built (part 6).** Details:
  - The list: `status` defaults to `pending`; 25 a page, newest first; `meta {current_page, last_page, per_page, total}`. Every request of the conference, privileged accounts' included (the IT admin sees them but cannot close them). `account.roles` are the account's role keys; a closed account shows its new name.
  - `close` and `refuse` answer `{ok: true}`. Another conference's request is `404 not_found`; the IT admin's own request is `422 self_action`.
  - `close` ends every posting of the account that is active or waiting (current or later) on the day, with `end_reason: "account_closed"`, without the "posting changed" notice. The closing email goes to the address the account had (read before it is replaced); the account gets no in-app notice (it can no longer sign in).
  - Audit `account.closed {deletion_request_id}` (the console adds `via` and `operator`), and `account.deletion_refused {deletion_request_id}`. Neither holds the note, the reason or the old name, email or phone.
  - `refuse` emails the person too when they have an email.

### Postings and edit requests (L247)
**`GET /admin/postings`** (changed):
- New filters: `zone`, `district`, `church`, `department`, `position`, `status=active|pending|ended` and `search` (the holder's name, matched literally).
- Paged with `page` and `per_page` (default 50, at most 200). The answer is `{data, meta: {current_page, last_page, per_page, total}}`; it was at most 500 rows with no meta.
- The row shape is unchanged (settled, L259.3), and written down here: `{id, user: {id, name}|null, post_type, position, district: {id, name}|null, church: {id, name}|null, zone: {id, name}|null, unit: {id, key, name, kind}|null, status, starts_on, ends_on, handover_from_id, end_reason}`.
- **Built (part 5).** `zone` lists the zone's own postings and the district and church postings of its districts. `status` is the posting's own state. The older filters `user_id`, `post_type` and `current=1` stay. An id of another conference finds nothing. Newest start first.
- *new* (L262.5): rows add `can: {end, transfer}`, what the caller may do with the posting as `POST /admin/postings/{id}/end` and `POST /admin/postings/transfer` decide. Both are false when the posting is in an office, or its holder holds a privileged account, and the caller lacks `accounts.privileged.manage` (those routes answer `403 privileged_account`); otherwise both are true. They say nothing about the dates; a transfer to a privileged new holder is still checked when it is sent. `zone` also takes a church posting by its church's district today. The `postings` of every `GET /admin/postings/to-fix` row carry the same `can` (the app's transfer tool reads it there too). **Built (L262).**
- *changed* (L263.2): the answers of `POST /admin/postings` (create, which the "To fix" Assign button uses to fill a vacant post), `POST /admin/postings/{id}/end` and `POST /admin/postings/transfer` carry `can {end, transfer}` on their `posting`, by the same rule as the list, so the app can update a row from the answer without reading the list again. `POST /admin/zone-leaders` is unchanged. **Built (L263).**

**`GET /admin/postings/to-fix`** (changed, G10):
- `holders` counts approved accounts only, so a deactivated or suspended holder leaves the post `post_vacant`, or keeps it from counting as over-filled.
- Rows add `postings: [{id, user: {id, name, status}, starts_on}]`: every current posting of the post, inactive holders included, for the transfer tool.
- **Built (part 5).** `postings` is on every row, `[]` when there is none (settled, L259.3). A row about one posting (`associate_without_church`, `church_outside_district`, `post_retired`, `expired_but_active`) carries that posting. `user` is null when the account is gone.
- *new* (L262.5): each entry of a row's `postings` adds `can: {end, transfer}`, by the same rule as `GET /admin/postings` (false on an office posting or a privileged holder's posting for a caller without `accounts.privileged.manage`). End and Transfer are offered per posting there, so `can` sits on each entry, not on the row: a vacant or over-filled row can hold several postings, each with its own answer. **Built (L262).**

Posting changes by the IT admin send the L241.2 notices.

**`GET /admin/edit-requests`** (changed):
- `status` is `pending`, `granted` (a live grant), `refused` or `expired` (a grant whose end has passed, early or not).
- Paged with `page` and `per_page` (default 25). The answer is `{data, meta}`; it was at most 200 rows with no meta.
- Rows add `decided_by: {id, name}|null`, `decision_note`, `grant_hours` and `ended_early: bool`.
- Granting (1–168 hours, default 24) and refusing with a note are unchanged. Metadata only (D35).
- **Built (part 5).** A row's `status` is the filter's word: a grant whose end has passed reads `expired`. With no `status`, every request is listed, newest first. `per_page` is 10–100.

**`POST /admin/edit-requests/{id}/end`** (new, `edit_requests.decide`): ends a live grant now.
- Error: `409 grant_not_live`.
- Audit `edit_request.end`.
- The requester is told with `edit_grant_ended {submission_id}`.
- **Built (part 5).** `grant_ends_at` becomes the moment it ended, so every reader of a live grant sees it end; the row reads `expired` with `ended_early: true`. Audit `edit_request.end {submission_id}`.

**A new edit request** tells the IT admins (holders of `edit_requests.decide`) with `edit_request_made {edit_request_id}`, naming the form, subject and period. It carries no `submission_id`, because the IT admin cannot open the report. **Built (part 5).**

### Interventions (L245, D62, D69)
**Built (part 4)**, as below.

**`GET /interventions`** (changed):
- `scope=to_decide|mine`. Without it, both, as before. `mine`: the caller's own requests. `to_decide`: requests on reports of forms the caller receives, for a holder of `interventions.decide`, never the caller's own.
- `status=pending|approved|refused|revoked|withdrawn|expired`. `pending=1` is kept and means `status=pending`. `approved` lists live grants only; `expired` also lists approved grants whose end has passed before the nightly task marked them (each row already shows them `expired`). Another `scope` or `status` is `422 validation_failed`.
- Paged with `page` and `per_page` (default 25, at most 100), filtered in SQL, newest first. Before, the newest 200 were filtered afterwards, so older pending requests could be missed. The answer is `{data, meta: {current_page, last_page, per_page, total}}`.

**The intervention object adds:**
- `submission.period_id`, `submission.subject: {type, id, name}`, `submission.zone: {id, name}|null` and `submission.district: {id, name}|null`;
- `decided_by: {id, name}|null`, `decision_note` and `grant_hours`;
- `views: {count, last_at}`;
- `can: {approve, refuse, revoke, withdraw, open}`, for the caller: `approve` and `refuse` while pending, `revoke` while the grant is live, for a recipient who may decide and did not ask; `withdraw` while pending and `open` while live, for the requester.

The object, in order: `{id, status, submission: {id, reference_no, form, form_display_name, period, period_id, subject: {type, id, name}, zone, district}, requester, requester_kind, reason, decided_by, decided_at, decision_note, grant_hours, expires_at, requested_at, views, can}`. `submission.form` and `period` stay strings (the form's name and the period's label), as the screens read them. `subject.type` is `district`, `church` or `zone`.

`status` adds `withdrawn`. `expired` is now stored by the nightly task; before, it was read from the time.

**New endpoints:**
- **`GET /interventions/{id}`** → `{intervention}`. For the requester, or a member of a recipient unit with `interventions.decide`; anyone else `404`.
- **`GET /interventions/{id}/views`** → `{data: [{at, by: {id, name}, format: report|paper}]}`, for the same readers, newest first. Views written before phase 9 are `report`.
- **`POST /interventions/{id}/withdraw`** (`interventions.request`) → `200 {intervention}`: the requester, while the request is pending; anyone else `403`. Error `409 not_pending`. Audit `intervention.withdraw {submission_id}`.
- **`GET /interventions/{id}/paper?locale=`** (`interventions.request`, L245.3): the paper model of `GET /submissions/{id}/paper`, for the requester while the grant is live.
  - Members' names are `"•••"` (D69); the answer adds `read_only: true` and `expires_at`, and is `no-store`.
  - It has no verification code (`footer.verify: null`), no QR (`qr: null`) and no print or export link (settled, L256.10).
  - It is built from a copy of the report that is never saved, with no section cut and no giving read: the look is an intervention view. The answer is `{paper}`, `Cache-Control: no-store, private`, with no ETag.
  - Errors: `403` for anyone but the requester; then `422 intervention_not_live`.
  - Audit `intervention.view {intervention_id, reference_no, format: "paper"}` on the report. The JSON view, `GET /interventions/{id}/report`, now writes `format: "report"`.

**Task and fix:**
- **`interventions:expire`** (new, nightly at 00:30 conference time): approved grants whose end has passed become `expired`. Audit `intervention.expire {submission_id, expired_at}` on the intervention, with `user_id` null.
- **`GET /admin/report-index`:** `reference` is now matched literally (`%`, `_` and `\` escaped). **Built (part 3).**

**Notifications (G9, changed):**
- `intervention_requested` (to the recipients) carries `data {intervention_id}` and no longer `submission_id`, so it opens the decision, not the report. Its text now fills `subject` and `reason` too (they were left as placeholders).
- `intervention_decided` (to the requester) carries `{intervention_id, decision: approved|refused|revoked}` and is also sent on revoke (settled, L256.11). Its text fills `subject`.
- Notifications already written keep their data; the app maps these two types before it looks at `submission_id`.

**For the recipients' "Access requests"** (`/access-requests`): the list reads `GET /interventions?scope=to_decide`. The card on My Reports reads `meta.total` of `GET /interventions?scope=to_decide&status=pending&per_page=1`.

### Backups (L242, G1)
Permission `backups.manage` as before, except restore tests. **Built (part 3).**

*changed* (L262.1): `GET /backups`, `GET /backups/{id}` and `GET /backups/{id}/download` accept `backups.manage` **or** `system.portal`, so the system owners, who hold the key, can open a backup and record its restore test. Downloading is safe for both: the file is sealed and only the owners hold the key; every download is audited (`backup.download`) as before. `POST /backups` (starting one) stays `backups.manage`; `POST /backups/{id}/restore-tests` stays `system.portal`, so the IT admin still records none (`403`). **Built (L262).**

**Encryption.**
- Each backup is the gzip of the dump, encrypted with libsodium `crypto_secretstream_xchacha20poly1305` under a new random key. The key is sealed (`crypto_box_seal`) to `BACKUP_PUBLIC_KEY` (env: the system owners' base64 X25519 public key).
- The file is named `<backups.file_prefix><YYYYMMDD-HHMMSS, UTC>.sql.gz.enc`. No plaintext copy is ever written.
- Production refuses to run without the key (`backup_key_missing`) or without `ext-sodium` (`encryption_unavailable`). A key that is set but is not a valid public key is `backup_key_missing` everywhere. Local runs with no key use a development key pair, generated once into `storage/app/backup-dev-keypair.txt` (never in production); the tests use their own.
- Format: `CUCBKP` and a version byte, the sealed key (2-byte length first), the secretstream header, then records of 256 KiB each with a 4-byte length. A file cut short, changed, or with data after the final record does not decrypt.

**Schedule.**
- `backup:run` daily at 02:00 conference time (was weekly).
- `backup:remind` reminds when no backup has succeeded in the last 26 hours (was 7 days).

**The row** (`GET /backups`, `POST /backups`, *new* `GET /backups/{id}`):
```json
{ "id": 40, "status": "succeeded", "trigger": "schedule", "file_name": "cuc-backup-20261228-230000.sql.gz.enc",
  "started_at": "…", "finished_at": "…", "duration_ms": 41200, "size": 18311022, "sha256": "…", "encrypted": true,
  "error_code": null, "manifest": { "tables": 61, "rows": 120400 }, "created_by": null, "downloaded_at": null,
  "last_restore_test": { "id": 3, "tested_on": "2026-12-20", "result": "passed" } }
```
- `status`: `running`, `succeeded` or `failed`. `trigger`: `schedule` or `manual`. `created_by`: `{id, name}` or null.
- `sha256`: of the file as downloaded. `error_code`: `backup_key_missing`, `encryption_unavailable`, `dump_failed` or `disk_full`. A run still `running` after 6 hours is closed as `failed` with `dump_failed`.
- Backups made before phase 9 show `encrypted: false`, `trigger` from who made them, and `started_at` = `finished_at` = when they were made.
- `GET /backups/{id}` adds `manifest.by_table: {table: rows}`, `plain_sha256` (of the gzip before encryption, which `backup:decrypt` checks) and `restore_tests: [...]`.
- *removed:* `path` (replaced by `file_name`).

**The endpoints:**
- **`GET /backups`** → `{data: [row], summary: {last_success_at, last_failure_at, overdue, restore_test_due, last_restore_test}, meta: {total, current_page, last_page, per_page}}`. `overdue`: no success in 26 hours. `restore_test_due`: no passed test in 90 days.
- **`POST /backups`** (changed): `201 {backup}` on success. A failed run is recorded and answers `503 backup_key_missing {backup_id}`, `503 encryption_unavailable {backup_id}` or `500 backup_failed {backup_id, error_code}`. `409 backup_running` while another run is in progress.
- **`GET /backups/{id}/download`** streams the encrypted file (`application/octet-stream`, `no-store`). A backup made before phase 9 is plaintext and answers `409 backup_not_encrypted` (L256.12). A failed run, or a file that is gone, answers `404`. No code deletes the plaintext files: the retention sweep skips every row with `encrypted: false` (see Retention).
- **`POST /backups/{id}/restore-tests {tested_on, result, notes}`** (new) → `201 {restore_test: {id, backup_id, tested_on, result, notes, by: {id, name}}}`.
  - `tested_on`: a date on or before today. `result`: `passed` or `failed`. `notes`: up to 2000 characters.
  - Permission `system.portal`: the system owners record restore tests (L242.5, settled L256.13); the IT admin reads them (`403` on this route).
  - A backup that did not succeed: `409 invalid_status {status}`.
  - Audit `backup.restore_test {restore_test_id, result, tested_on}`.

**Retention** (changed): settings `backups.keep_daily` (14) and `backups.keep_monthly` (12).
- It keeps the newest `keep_daily` succeeded backups, plus the newest of each of the last `keep_monthly` months (conference time). It runs after each successful run.
- Failed rows are kept 90 days.
- A removed backup's file is deleted and its row soft-deleted.
- Plaintext backups (`encrypted: false`, made before phase 9) are never touched by the sweep, so no code deletes them; removing them is the owners' choice (settled, L260.2, which replaces L256.12's "the sweep removes them in time").
- *removed:* `backups.retention`.
- Deletions are audited `backup.retention_delete {ids}`.

**Alerts.** A failed run tells the IT admins with `backup_failed {backup_id}` (param `error`), in the app and by email. It also emails `OWNER_ALERT_EMAILS` (env, comma-separated; invalid addresses are skipped).
- *changed* (L264.1): when `OWNER_ALERT_EMAILS` holds no valid address, the system owners' own accounts are emailed instead (see "Owner alerts" under the support log). With none, nobody more is emailed, since the IT admins have their email already. **Built (L264).**

**Audit.** `backup.run {trigger, status, error_code}` (changed: scheduled runs write it too, with `user_id` null) and `backup.download` as before.

**Commands** (the runbook is `docs/backup-restore.md`):
- `php artisan backup:keypair` prints a new key pair: the public key for `.env`, and the secret key for the owners to keep offline. Nothing is written to disk.
- `php artisan backup:decrypt {file} --secret-key-file= [--out=] [--sha256=]` decrypts offline to `.sql.gz` (by default the file name without `.enc`), and checks the plaintext hash when `--sha256` is given; on a mismatch, a wrong key or a damaged file it removes the output and exits 1. The secret key file holds the base64 secret key (32 bytes) or the key pair (64 bytes) that `backup:keypair` printed.

### Audit log (L243, G5)
**Built (part 3).**

**`GET /admin/audit-logs`** (changed, `audit.view`):
- **Scope:** the caller's conference. System owners see every conference, with an optional `conference_id`; anyone else naming another conference gets `403`.
- **Filters:** `user_id`; `action` (a prefix, matched literally: `%`, `_` and `\` are escaped); `category` (below, else `422`); `subject_type`; `subject_id`; `ip` (exact); `from` and `to` (`YYYY-MM-DD`, conference calendar days, both included, `to` not before `from`); `page`; `per_page` (default 50, at most 200). Newest first.
- **Answer (changed):** `{data: [{id, at, action, category, user: {id, name}|null, subject: {type, id}, ip, user_agent, meta, redacted: [key]}], meta: {current_page, last_page, per_page, total}}`. Before, it was the raw paginator with `user_id` and `created_at`.
- **Redaction (L243.3, settled L256.14):** for a reader who does not receive the report concerned, `meta.note` and `meta.reason` of `submission.return`, `submission.review_requested`, `submission.edit` and `edit_request.create` are `null`, and their keys are listed in `redacted`. The app shows "(note hidden)" in the user's language. "Receives" is the rule for opening the report (`GET /submissions/{id}`); the report is the entry's subject, or `meta.submission_id` for `edit_request.create`. A system owner with no conference opens no report, so sees the notes hidden.

**Categories** (by action):

| Category | Actions |
|---|---|
| `sign_in` | `auth.*` |
| `accounts` | `user.*`, `account.*`, `posting.*`, `zone_leader.*`, `assistant.*`, `delegation.*`, `department.member_*` |
| `roles` | `role.*` |
| `configuration` | `settings.*`, `reporting_policy.*`, `currency.*`, `translations.*`, `target.*`, `department.create\|update\|retire\|restore`, `zone.*`, `district.*`, `church.*`, `structure_type.*`, `churches.import`, `form_audiences.*` |
| `forms` | `form.*`, `form_request.*` |
| `reports` | `submission.*`, `edit_request.*`, `waiver.*`, `reminder.*` |
| `giving_views` | `giving.view` |
| `interventions` | `intervention.*` |
| `backups` | `backup.*` |
| `other` | everything else (`announcement.*`, `audit.export`, `data.purge`, `support.*`, `system.*`) |

**New endpoints:**
- **`GET /admin/audit-logs/actions?conference_id=`** → `{categories: [key], actions: [{action, category}]}`, for the filter menus: the categories in the order above, and every action written in the caller's scope, sorted (cached for 10 minutes). The plain-language names are the app's own translations (L243.4).
- **`GET /admin/audit-logs/export.xlsx`**: the same filters.
  - At most 10,000 rows, else `422 export_too_large {total, max}`. Rate limit `compiled-files`.
  - Its only other `422` is `validation_failed`, for a filter that breaks the list's rules (a `category` not listed, a date not `YYYY-MM-DD`, `to` before `from`, a `user_id` or `per_page` that is not a whole number, `per_page` above 200), with the field named as every `422`. Another conference's `conference_id` (for anyone but a system owner) is `403 forbidden`.
  - Columns: Time (conference time), Action, Category, Person, Subject, IP, Details (`meta` as JSON, redacted; a hidden key is null there and named after it, `(hidden: note)`). No cell is ever a formula.
  - Newest first. `403` without `audit.view`.
  - Audit `audit.export {filters, rows}`; `filters` holds the filters given, without `page` and `per_page`.

**New actions (L243.2):**
- `role.grant` and `role.revoke {role, via: posting|admin|console, posting_id?}` on every role change, by the person who caused it (null for a scheduled task or the console), only when the account's roles really change. Seeders write none (`seeder` is dropped). A posting that gives a role the account already holds writes nothing;
- `submission.export {format: pdf|xlsx, reference_no}`, by whoever downloads the file;
- the sign-in actions above, and the others named in this section.

### Configuration and reference data (L248)
**Reporting policies.** `PUT /admin/reporting-policies` (changed) requires `approval: {by, reference, on}`:
- `by`: 2–200 characters, the body or officer who approved the policy;
- `reference`: 1–100 characters, the minute or letter number;
- `on`: a date on or before today.

A missing or invalid value is `422 validation_failed` (fields `approval.by`, …). The approval is kept in the `reporting_policy.update` audit entry, under `meta.approval`. `POST /admin/reporting-policies/preview` needs none.

Two extensions (settled, L256.15):
- also keep the approval on the policy row (three columns), so the rows of `GET /admin/reporting-policies` carry `approval` without reading the log;
- require it on the other routes that write policies: the `PUT /admin/settings` shortcuts (`due_offset_days`, `reminder_days_*`) and `POST /design/forms {due_offset_days}`.

**Every route that writes a policy, and its field (L261.1, L261.2).** The field is `approval: {by, reference, on}` on each, the same object, with the same rules and errors:
| Route | When `approval` is required |
|---|---|
| `PUT /admin/reporting-policies` | always, every key (`send_gate_monthly_forms` included: it is a policy, L261.2) |
| `PUT /admin/settings` | when the body has `due_offset_days`, `reminder_days_before` or `reminder_days_after`; a save of other settings needs none, and an `approval` sent with none of the three is ignored |
| `POST /design/forms` | when the body has `due_offset_days` |

**Built (part 6).** Details:
- `by` and `reference` are trimmed; `on` is `Y-m-d`, on or before today in conference time.
- Every row the route writes keeps the approval (`approved_by`, `approval_reference`, `approved_on`), and each `reporting_policy.update` entry has `meta.approval {by, reference, on}`. A settings save that sets the due offset and the reminders writes up to six rows (three cycles), each with the approval.
- *changed* (after L265.9, D55): no write changes a row in place. When a row of the same policy (scope, cycle or form, and key) is already on the same `effective_from`, it is withdrawn (soft-deleted, its value and approval kept) and a new row holds the new value and approval; the `reporting_policy.update` entry adds `superseded_id`. This applies to every route above and to the publish. `GET /admin/reporting-policies` lists the rows in force, as before; a written row's `id` is therefore new on each write.
- The rows of `GET /admin/reporting-policies` add `approval: {by, reference, on} | null`; null on rows written before phase 9.
- `POST /design/forms/{key}/publish` copies the reviewed definition's `due_rule` into the form's policy without an `approval`: the owner's approval of the version (L148) is its record, and that row's `approval` is null. *changed* (L265.1): when the version changes the due rule in force, the publish needs `approval` too; see "After the API review (L265)".

**Departments.**
- **`POST /admin/departments/{id}/retire {on?}`** and **`POST /admin/departments/{id}/restore`** (new, `departments.manage`). `on` is a date on or after today, default today.
  - A unit with current members, or that owns or receives a readable form: `409 department_in_use {members, forms: [key]}`.
  - An office (`kind: office`): `422 office_not_retirable`.
  - A retired department takes no new posting (`422 item_retired`) and leaves the pickers; past records keep it.
  - This in-use rule is settled (L256.16).
- `GET /admin/departments` rows add `retired_on`; `include_retired=1` lists retired ones too.
- **`GET /admin/departments/{id}/history`** (new) → `{data: [{id, action, at, by: {id, name}|null, before, after}]}`, newest first.
- `PUT /admin/departments/{id}` now audits `before` and `after` (changed).
- Actions: `department.update`, `department.retire`, `department.restore`.
- **Built (part 6).** Details:
  - A row is `{id, key, name, kind, sort, members, retired_on}` (`members`: its current postings). `POST`, `PUT`, `retire` and `restore` answer `{department: <row>}`; `POST` and `PUT` answered `{id, key, name}` before (changed, additive).
  - Without `include_retired`, a unit is listed until its `retired_on` (a unit retired from a later date is listed until then).
  - `retire`: `on` is `Y-m-d`. A unit already retired on or before today is `422 already_retired`; one retired from a later date takes the new date. In the refusal, `members` counts the unit's postings that are current or start later, and `forms` lists the keys of readable forms (published or retired, L145) the unit owns or is a recipient of, sorted. The in-use check runs before the date is saved.
  - `restore` clears `retired_on`; a unit that is not retired is `422 not_retired`.
  - A posting to a unit retired on its first day (or today, when that is later) is `422 item_retired` (field `department_id`), on every route that opens a posting.
  - The history lists the unit's `department.create`, `department.update`, `department.retire` and `department.restore` entries, newest first, at most 100. `before` and `after` hold the changed fields only (`{name}`, `{retired_on}`); `department.create` has `before: null`. An entry from before part 6 has `before: null` and `after` set to what it recorded.
  - `PUT` with the same name writes no entry.

**Settings history.** **`GET /admin/settings/history?key=&page=`** (new, `settings.manage`) → `{data: [{key, at, by: {id, name}|null, old, new, applies_from}], meta}`, newest first, read from the `settings.update` entries. For the logo, `old` and `new` are file names.
- **Built (part 6).** `key` is a key of the registry (else `422 validation_failed`); without it every key is listed. 25 a page; `meta {current_page, last_page, per_page, total}`. `applies_from` is the date a next-period key's change applies from, else null. The entries the policy shortcuts of `PUT /admin/settings` write (`{fields}`, no key) are not listed: those changes are in the reporting policies' history. `by` is null for the console and the scheduler.

**Currencies.** `PUT /admin/currencies/{id}` takes the same fields (`name`, `symbol`, `decimals` 0–4, `is_default`, `active`).
- Changed: the `currency.update` audit records `before` and `after` (it recorded field names).
- Changed: unsetting the only default without naming another answers `422 default_currency_required` (it was ignored silently; settled, L256.17).
- **Built (part 6).** `before` and `after` hold the changed fields only; a save that changes nothing writes no entry. `default_currency_required` answers whenever `is_default: false` is sent for the default currency (there is always exactly one default). Naming another currency the default (`is_default: true` on it) still moves the default. The answer is `{currency}`.

Report categories, financial setup and reporting periods get no new endpoint (L248.5–L248.7).

### Targets (L249, G7; `targets.manage`: officers)
**`POST /admin/targets`** (changed): `{form_key, field_key, scope_type, scope_id, year, quarter?, value, currency?}`.
- `scope_type`: `church`, `district`, `zone` or `conference` (adds `church`).
- `field_key`: a column marked `"prefill": "target"` in the form's version for that year, else `422 target_field_unknown`. A church-table column needs `scope_type: church`, else `422 target_scope_mismatch`.
- `scope_id`: an item of that type in the conference, else `422 target_scope_unknown`. Required except for `conference`.
- `year`: 2000–2100. `quarter`: 1–4.
- `value`: 0 or more, stored `DECIMAL(20,4)`.
- `currency`: an active currency code of the conference, default `money.default_currency`, else `422 currency_unknown`.
- One live target per form, field, place, year and quarter: `409 target_exists {id}`.

**Other changes:**
- `PUT /admin/targets/{id} {value?, currency?}` (changed): the key fields no longer change.
- Rows add `currency` and `scope_name`.
- Audit `target.create`, `target.update` and `target.delete`, with `before` and `after`.
- The church tithe form's draft prefills its quarterly target from these rows (the reader is unchanged).
- **Built (part 6).** Details:
  - `field_key` is checked against the church-table columns marked `"prefill": "target"` in every published version of the form that is in force on some day of `year`. Such a column needs `scope_type: church`. No other kind of field takes a target today.
  - For `conference`, `scope_id` is not needed and is stored null.
  - `value` is a number from 0 to 9999999999999999.9999 with at most 4 decimals.
  - A target with no `quarter` is the year's; it and the quarters' are different targets. `target_exists` compares the form, field, scope type, place, year and quarter of live (not deleted) targets.
  - `POST` and `PUT` answer `{target: {id, field_key, scope_type, scope_id, scope_name, year, quarter, value, currency}}`; the rows of `GET` (the paginator shape, as before) add `scope_name` and `currency`. `scope_name` is the church's, district's, zone's or conference's name (null if the place has gone).
  - `PUT` refuses the key fields (`422 validation_failed`, the field named): `form_key`, `field_key`, `scope_type`, `scope_id`, `year`, `quarter`.
  - `before` and `after` are `{form, field_key, scope_type, scope_id, year, quarter, value, currency}` (`after: null` on delete, `before: null` on create; an update holds the changed fields only).
- There is no IT admin screen; the officers' screen comes in phase 11.

### `GET /admin/overview` (changed, L250.1)
Adds `queues`. Each key is present only when the caller holds its permission:
```json
"queues": { "registrations": 3, "edit_requests": 1, "postings_to_fix": 4, "form_requests": 2,
  "interventions": { "pending": 1, "live": 0 }, "backups": { "failed": false, "overdue": false, "restore_test_due": true },
  "support_issues": 2, "locked_accounts": 1, "deletion_requests": 0 }
```

| Key | Permission | Counts |
|---|---|---|
| `registrations` | `users.approve` | pending pastor claims |
| `edit_requests` | `edit_requests.decide` | pending requests |
| `postings_to_fix` | `postings.manage` | posts to fix |
| `form_requests` | `forms.design` | open form requests |
| `interventions` | `interventions.request` | the caller's pending and live requests |
| `backups` | `backups.manage` or `system.portal` (L262.1) | `failed` (the last run failed), `overdue`, `restore_test_due` |
| `support_issues` | `support.manage` | open, in progress or escalated |
| `locked_accounts` | `users.manage` | accounts locked now |
| `deletion_requests` | `users.manage` | pending |

The overview carries no report content (L250.4).

**Removed (L261.4):** `attention.returned_open`, `attention.duplicate_pastor_districts` and `attention.pending_approvals`. `attention` keeps the backup items (`backup_never_downloaded`, `backup_days_since_download`) and is left out when the caller has none. The queues replace the pending approvals (`registrations`).

**Changed:** `system.last_backup_days` counts from the newest successful backup (it counted any run, failed ones too); null when none has succeeded.

**Built (part 6)**; `support_issues` built with the support log (part 7). What each key counts, in the caller's conference:
- `registrations`: the pending accounts with a pending district claim, as `GET /registrations` lists them (no cap);
- `edit_requests`: pending edit requests;
- `postings_to_fix`: the rows of `GET /admin/postings/to-fix`;
- `form_requests`: requests that are `open`, `building`, `in_review` or `approved`;
- `interventions`: the caller's own requests, `pending`, and `live` (approved, with time left);
- `backups`: `failed` is true when the newest finished run failed; `overdue` and `restore_test_due` are those of `GET /backups`;
- `locked_accounts`: accounts with a live sign-in or second-step lock;
- `deletion_requests`: pending deletion requests;
- `support_issues`: issues `open`, `in_progress` or `escalated`.

### Security page (L251, `audit.view`)
- **`GET /admin/security/summary?days=7`** (`days` 1–90) → `{counts: {failed_sign_ins, lockouts, new_devices, second_step_failures}, warnings: [...]}`. There are two kinds of warning:
  - `{kind: "address_failures", ip, count, from, to}`: 20 or more failed sign-ins from one address within an hour.
  - `{kind: "new_devices", user: {id, name}, count, day}`: one account signing in from more than 3 new devices in a day.
- **`GET /admin/security/events?type=failed_sign_in|lockout|new_device|second_step_failed&user_id=&ip=&from=&to=&page=`**: audit rows, in the audit-log shape.
- **`GET /admin/roles`** (new) → `{roles: [{role, label, permissions: [key], second_step_required: bool}]}`. Read-only, from `App\Support\Access`.
- The session and second-step settings are edited through `GET/PUT /admin/settings` (groups `session` and `security`).
- Investigations are support issues of category `security` (L251.5).
- **Built (part 7).** As built:
  - **Scope**, for all three routes' data: as `GET /admin/audit-logs`. The caller's conference; system owners see every conference, or one with `conference_id`; anyone else naming another conference gets `403`. Failed sign-ins of unknown names are written to the home conference, so they show there.
  - **`days`** is the last `days` × 24 hours up to now (default 7).
  - **Counts:** `failed_sign_ins` counts `auth.login_failed`; `lockouts` counts `auth.lockout` and `auth.second_step.locked`; `new_devices` counts `auth.new_device`; `second_step_failures` counts `auth.second_step.failed`.
  - **`address_failures`:** one warning per address, for its busiest hour in the period: `count` is the failed sign-ins in that hour (20 or more), `from` and `to` the first and last of them. At most 50 addresses, the most failures first.
  - **`new_devices`:** one warning per account and conference day (D82) with more than 3 `auth.new_device` entries; `day` is `YYYY-MM-DD`; `user` is null when the account is gone. Newest day first.
  - The address warnings come first, then the device warnings.
  - **`GET /admin/security/events`:** `type` `failed_sign_in` is `auth.login_failed`, `lockout` is `auth.lockout` and `auth.second_step.locked`, `new_device` is `auth.new_device`, `second_step_failed` is `auth.second_step.failed`; without `type`, all five. `user_id`, `ip` (exact), `from` and `to` (conference days, both included, `to` not before `from`), `page`, `per_page` (default 50, at most 200) and, for system owners, `conference_id`. Any other `type` is `422 validation_failed`. The answer is `{data, meta}` with the audit log's rows, newest first.
  - **`GET /admin/roles`:** the roles in `Access` order; `permissions` sorted; `second_step_required` is true for the fixed roles that must use the second step and for those in the conference's `security.second_step_extra_roles`.
  - All three need `audit.view`.

### System status, mail test and releases (L252, `settings.manage`)
**`GET /admin/system/status`**, from the `SystemHealth` service that phase 10 reuses:
```json
{ "checked_at": "…",
  "versions": { "app": "1.0.0", "php": "8.3.x", "laravel": "12.x", "database": "10.x-MariaDB" },
  "database": { "size_bytes": 52428800, "pending_migrations": 0 },
  "storage": { "free_bytes": 0, "total_bytes": 0, "used_pct": 63 },
  "queue": { "pending": 0, "oldest_pending_at": null, "failed": 1, "last_failed_at": "…" },
  "scheduler": { "last_tick_at": "…", "ok": true },
  "tasks": [ { "command": "backup:run", "schedule": "daily 02:00", "last_started_at": "…", "last_finished_at": "…",
               "last_result": "success", "last_duration_ms": 41200 } ],
  "backup": { "last_status": "succeeded", "last_success_at": "…", "overdue": false },
  "integrations": { "mail": { "configured": true, "mailer": "smtp" }, "push": { "native": true, "web": false },
                    "pdf": { "ok": true }, "excel": { "ok": true }, "storage": { "writable": true }, "sms": { "status": "future" } },
  "release": { "version": "1.0.0", "commit": "6fbc9d0", "built_at": "…", "deployed_at": "…" },
  "environment": { "name": "production", "debug": false },
  "warnings": ["owner_alert_emails_missing"] }
```
- `tasks`: every scheduled command, from `scheduled_task_runs`, filled by the scheduler's success and failure hooks. `last_result` is `success`, `failure`, or `null` when the task has never run.
- `scheduler.ok` is false when there has been no tick in 5 minutes.
- No secret, host name, user name or password is ever shown; `mailer` is only the driver's name.
- `release` is null when no release file exists.
- `sms` is listed as future work (D14).
- The permission is `settings.manage` (settled, L256.19); phase 10's portal has its own.

**`GET /admin/system/releases`** → `{data: [{version, commit, built_at, deployed_at}]}`, newest first, read from `storage/app/releases.json`. The build writes the release file and `deploy/post-deploy.sh` appends it.

**`POST /admin/system/mail-test`** → `202 {sent_to: "j•••@g•••.com"}`, sent at once to the caller's own email.
- Errors: `422 no_email`; `503 mail_failed`; `429 too_many_requests` (3 an hour per user).
- Audit `system.mail_test {ok}`.

Staging (L252.4) is documentation only.

**Built (part 7).** As built:
- **`SystemHealth`** (`App\Services\SystemHealth`) gives each block on its own; a block whose probe fails reads null (or `false`) instead of failing the page. Phase 10 reads the same service.
- **`versions`:** `app` is the release file's version; without the file, the configured `CUC_APP_VERSION` (default `1.0.0`). `database` is the server's version string.
- **`database`:** `size_bytes` is the data and index size of the app's database (null when it cannot be read); `pending_migrations` counts migration files not yet run.
- **`storage`:** the disk that holds `storage/`; nulls when the host does not tell.
- **`queue`:** the database queue's `jobs` (`pending`, `oldest_pending_at`); with another driver, `pending` is 0 and `oldest_pending_at` null. `failed` and `last_failed_at` come from `failed_jobs`.
- **`tasks`:** every command in the schedule, never-run ones included, in schedule order. `command` is the command as scheduled, without the PHP and artisan prefix. `schedule` reads `every minute`, `hourly`, `daily HH:MM` (conference time), `monthly`, or the cron expression otherwise. The run fields come from `scheduled_task_runs`, one row per command holding its last run, written by the scheduler's `before`, `onSuccess` and `onFailure` hooks. `last_result` is null until a first run ends.
- **`scheduler`:** `last_tick_at` is the newest start or end of any task. `queue:work` is scheduled every minute, so a working cron line ticks every minute; `ok` is false when there is no tick in the last 5 minutes.
- **`backup`:** `last_status` is that of the newest finished run (`succeeded` or `failed`), null when none; `last_success_at` and `overdue` as `GET /backups`.
- **`integrations`:**
  - `mail.configured` is false for the `log` and `array` mailers and for `smtp` with no host; `mailer` is only the driver's name;
  - `push.native`: the Expo endpoint is set; `push.web`: the VAPID keys are set and `ext-gmp` is loaded;
  - `pdf.ok`: the PDF library is installed; `excel.ok`: the Excel library and `ext-zip` are;
  - `storage.writable`: `storage/app` is writable.
- **`release`:** read from `release.json` at the API's root, which the build writes; `deployed_at` comes from the history entry with the same commit and build time (null when it was not recorded). `release` is null without the file.
- **`environment`:** `name` is `APP_ENV`; `debug` is `APP_DEBUG`.
- **`warnings`** (L264.1): a list of codes, `[]` when there is nothing to set, the app words each. The one code so far is `owner_alert_emails_missing`: `OWNER_ALERT_EMAILS` holds no valid address, so the owner alerts go to the system owners' accounts, or the IT admins (see "Owner alerts").
- Nothing in the answer is a secret, a host name, a user name, a password, a path or a database name.

**Releases, as built:**
- `deploy/build-package.sh` writes `api/release.json`: `{version, commit, built_at}`. `version` is `app/package.json`'s, `commit` the short hash of `HEAD`, `built_at` the build's time in UTC.
- `deploy/post-deploy.sh` runs the new command `php artisan release:record` after the migrations. It appends `{version, commit, built_at, deployed_at}` to `storage/app/releases.json`, written atomically, keeping the newest 200. Running it again for the same release adds nothing. Without `release.json` it says so and changes nothing (exit code 0).
- `GET /admin/system/releases` reads that file, newest first; `{data: []}` when there is none.

**Mail test, as built:** sent at once, not queued, through the default mailer. `sent_to` is masked as `email_hint` is. A blank address is `422 no_email`. A mailer that throws is `503 mail_failed`; nothing of the error is shown or logged with a secret. The limit is `throttle:mail-test` (3 an hour per account), so the fourth is `429 too_many_requests`. Each try, sent or failed, writes `system.mail_test {ok}`. All three routes need `settings.manage`.

### Support log (L253, `support.manage`)
**`GET /admin/support-issues?status=&category=&account_id=&search=&page=&per_page=`** → `{data: [issue], meta}`, newest first. `status` may be a comma list.

**`POST /admin/support-issues`** → `201 {issue}`:
- `title`: 3–200 characters.
- `category`: `sign_in`, `submission`, `upload`, `offline_sync`, `security` or `other`.
- `description`: up to 5000 characters.
- `reporter_user_id?`, or `reporter_name?` (up to 120 characters) for someone without an account.
- `account_id?`: the account concerned.
- `reference_no?`: a report's reference, up to 60 characters. Metadata only.

**`GET /admin/support-issues/{id}`** → `{issue}`. **`PUT /admin/support-issues/{id}`** → `{issue}`:
- takes any of the fields above, plus `status` (`open`, `in_progress`, `escalated` or `resolved`) and `resolution` (up to 5000 characters);
- resolving needs a resolution, else `422 resolution_required`;
- `null` for an optional field (`description`, `reporter_user_id`, `reporter_name`, `account_id`, `reference_no`, `resolution`) clears it; `title`, `category` and `status` cannot be `null` (`422 validation_failed`). Clearing the resolution of a resolved issue is `422 resolution_required`. A field left out is unchanged;
- there is no delete.

**The issue:** `{id, title, category, status, description, resolution, reporter: {user: {id, name}|null, name}, account: {id, name}|null, reference_no, created_by: {id, name}, created_at, updated_at, escalated_at, resolved_at, resolved_by: {id, name}|null}`.

**Escalation** emails `OWNER_ALERT_EMAILS` with the title, category and a link only. *changed* (L264.1): with no `OWNER_ALERT_EMAILS`, the system owners' accounts, else the IT admins; see "Owner alerts" below.

**Audit:** `support.create` and `support.update {changed: [field], status: {from, to}?}`. Neither the description nor the resolution text goes into the log.

The form's warning ("Do not copy report figures or members' names here.") is the app's (L253.2).

**Built (part 7).** As built:
- **Permission:** the new `support.manage`, granted to the IT admin (migration `970003` and `Access`). The issues are the caller's conference's: another conference's id is `404`; a `reporter_user_id` or `account_id` of another conference is `422 validation_failed`.
- **List:** `per_page` 1–100 (default 25). `status` is one state or a comma list of them; any other value is `422 validation_failed`. `search` matches the title, the description, the reporter's name and the reference, literally.
- **Create:** an issue starts `open`. At most one of `reporter_user_id` and `reporter_name` (both is `422 validation_failed`); on `PUT`, setting one clears the other.
- **States:** any state may follow any other.
  - Entering `escalated` sets `escalated_at` and emails the owners as "Owner alerts" below says (after the change is saved). The email holds the title, the category and a link to `/admin/support/{id}`, nothing else.
  - Entering `resolved` sets `resolved_at` and `resolved_by`; moving out of `resolved` clears both, and the resolution text stays.
- **`422 resolution_required`** (field `resolution`) when the issue would be `resolved` with an empty resolution.
- **Audit:** `support.create {category}`; `support.update {changed: [field], status: {from, to}?}` only when something changed; a `PUT` that changes nothing writes nothing. Neither holds the title, the description, the resolution, the reporter's name or the reference.
- **`queues.support_issues`** on `GET /admin/overview` (with `support.manage`) counts the issues `open`, `in_progress` or `escalated`.

**Owner alerts (L264.1, built).** A support escalation and a failed backup go to the first of these that has someone:
1. the valid addresses of `OWNER_ALERT_EMAILS` (an on-demand email);
2. else the system owners' own accounts: `approved`, not deleted, holding `system_owner`, with an email address;
3. else, for an escalation, the IT admins of the issue's conference (`approved`, with an email address). For a failed backup this level adds nothing: the IT admins are emailed anyway.

With nobody at any level, nothing is sent and the issue is still `escalated`. A privileged account's deletion request (above) uses levels 1 and 2 only (*changed* after L265), and level 2 leaves out the owner who made the request: the IT admins may not close such an account, so they are never its fallback.

### Privacy notice and help contact (L254.1, L255)
- **`GET /privacy`** (new, public, throttle `config`) → `{text: {en: "…", lg: "…"}|null, updated_at}`. It is `null` until the owner's approved text is set, and the app then shows "The privacy notice will be published here."
- **`GET /config`** (changed, public): `organisation` adds `help: {name, phone, email}` (empty strings when not set) and `privacy_published: bool`.
- **Built (part 6).** `text` is `{en, lg}`, `lg` null when it has not been written; `text` is null while the English text is empty. `updated_at` is when the text was last saved (null when it never was). `privacy_published` is true when `text` is not null. Both answer for the home conference before sign-in, and for the caller's own conference with a token, as `GET /config` does.

### Settings added and removed
| Key | Group | Type and rule | Default | Public |
|---|---|---|---|---|
| *new* `session.web_idle_minutes_privileged` | session | integer 5–240 | 15 | no |
| *new* `session.web_idle_minutes_other` | session | integer 5–240 | 30 | no |
| *new* `session.web_max_hours` | session | integer 1–72 | 12 | no |
| *new* `session.native_days` | session | integer 1–90 | 30 | no |
| *removed* `session.idle_timeout_minutes` | session | | | |
| *new* `security.second_step_extra_roles` | security | type `roles`: a list of role keys outside the required ones (`officer_assistant`, `departmental_director`, `zone_leader`, `delegated_user`); `options` lists them | `[]` | no |
| *new* `backups.keep_daily` | backups | integer 1–60 | 14 | no |
| *new* `backups.keep_monthly` | backups | integer 0–36 | 12 | no |
| *removed* `backups.retention` | backups | | | |
| *new* `privacy.policy` | privacy | type `localized_text`: `{en, lg?}`, each 0–20,000 characters | `{}` | via `GET /privacy` |
| *new* `help.contact_name` | organisation | string 0–120 | `""` | yes |
| *new* `help.contact_phone` | organisation | string 0–40 | `""` | yes |
| *new* `help.contact_email` | organisation | email or `""` | `""` | yes |

- Groups (changed), in order: `organisation`, `calendar`, `money`, `languages`, `dashboard`, `session`, `security`, `backups`, `privacy`. Every change is audited `settings.update {key, old, new}`.
- **Built (part 6)** for `privacy.policy` and `help.*`. A `localized_text` value is an object with `en` and optionally `lg`, each a string (trimmed; line breaks allowed, other control characters refused); any other key, or a list, is `422 validation_failed` (field `values.privacy.policy`). An empty `lg` is dropped. The value and the default are shown as an object (`{}` when empty). `help.*` are trimmed as the other one-line settings.
- The rows of removed keys stay, unread.
- New environment values (never settings, never shown): `BACKUP_PUBLIC_KEY` and `OWNER_ALERT_EMAILS`.

### After the API review (L265)
Planned here first, then built; each item says **Built (L265)** once it is. All three parts are built; the tests are `Phase1ReviewFixesTest` (publishing), `Phase9ConfirmationsTest` (seats and delegations) and `Phase9ReviewFixesTest` (the rest).

#### Publishing asks for the policy approval when the due rule changes (L265.1): **Built (L265)**
- **`GET /design/forms/{key}/impact?version=`** (changed, additive) adds:
  - `due_rule_changes: bool`: true when publishing this version would change the due rule in force;
  - `due_rule: {in_force: {type, days}, version: {type, days}, effective_from: "Y-m-d"} | null`: null when the version's definition has no `due_rule.offset_days`.
  - "In force" is the rule that would govern the periods the change reaches: for a form with reports, on the first day of the next period of the version's cycle (the date the change takes effect, D33); for a form with none, the first day of the current period of that cycle (today when there is no current period). It is the form's own policy row on that day, else the cycle's, else the default. `effective_from` is the day the new rule would apply from: that same day. *changed* (after L265.9): a form with no reports took it from `2000-01-01`, so an own row of the form already in force kept governing today; now the new rule governs the current period and after.
- **`POST /design/forms/{key}/publish`** (changed) takes an optional body `{approval?: {by, reference, on}}`, with the same rules as the other policy routes ("Every route that writes a policy"). Any other field is still ignored.
  - When `due_rule_changes` is true and no `approval` is sent: `422 policy_approval_required` (details `{field: "approval"}`); nothing is published.
  - The check runs after the version's own gate (`409 not_approved`, `409 approval_stale`) and the definition checks.
  - The approval, when sent, is kept on the policy row the publish writes and in its `reporting_policy.update` entry (`meta.approval`). When the publish writes no row, an approval is ignored.
  - *changed* (L265.9): a publish that does not change the rule in force writes no row (it wrote a form row with a null `approval` when the form had none and the version's rule equalled the cycle's).

#### An officer confirms a seat or a delegation (L265.2): **Built (L265)**
The IT admin prepares an officer assistant's seat or a delegation. It is `pending` and grants nothing until the officer named in it confirms. A pending one lapses after 7 days.

- **States** (`confirmation`): `pending` → `confirmed`, `declined` or `lapsed`. Only `confirmed` grants anything. Seats and delegations made before L265 are `confirmed`. Revoking (`DELETE /admin/assistants/{id}`, `POST /admin/delegations/{id}/revoke`) works in any state; on a pending one it withdraws the request.
- **`POST /admin/assistants`** (changed):
  - the account must be approved (`422 user_not_approved`), and the officer approved and holding an officer's role (`422`, as before);
  - the row starts `pending`, with `lapses_at` 7 days on; the assistant gets no role and no seat yet;
  - the officer is told in the app: `assistant_seat_requested` `{assistant_seat_id}`;
  - audit `assistant.add {permissions, officer_user_id, confirmation: "pending", notified: [officer id]}`;
  - the answer `201 {assistant: {id, user_id, permissions, confirmation: "pending", lapses_at}}`.
- **`POST /admin/delegations`** (changed): the row starts `pending` with `lapses_at`; the officer in `requested_by` is told `delegation_requested` `{delegation_id}` (it was `delegation_granted`, sent as if granted); `delegation.create` adds `confirmation: "pending"`; the answer adds `confirmation` and `lapses_at`. The delegate gets no role and no access yet.
- **`GET /admin/assistants`** and **`GET /admin/delegations`** rows add `confirmation`, `lapses_at` and `decided_at`. A delegation's `live` is true only when it is `confirmed`, not revoked and not past `expires_on`.
- **`GET /me/confirmations`** (new, any signed-in account) → `{data: [Confirmation]}`: what waits for the caller's answer, `pending` and not lapsed, newest first. Empty for anyone not named.
- **`POST /assistant-seats/{id}/confirm`**, **`POST /assistant-seats/{id}/decline`**, **`POST /delegations/{id}/confirm`**, **`POST /delegations/{id}/decline`** (new) → `200 {confirmation: Confirmation}`, no body.
  - Only the officer named in it (the seat's officer, the delegation's `requested_by`): anyone else, another conference's row or a revoked one is `404 not_found`.
  - The officer must still hold an officer's role: else `403 forbidden`.
  - `409 not_pending {status}` when it is no longer pending. One whose `lapses_at` has passed is marked `lapsed` then and answers this too; so does a delegation whose `expires_on` has passed.
  - Confirming checks the holder again: an account no longer approved is `422 user_not_approved`; one now holding an admin role is `422 it_admin_role_conflict`.
- **`Confirmation`**: `{kind: "assistant_seat"|"delegation", id, status: "pending"|"confirmed"|"declined"|"lapsed", holder: {id, name}, prepared_by: {id, name}|null, requested_at, lapses_at, decided_at, seat: {permissions: [key]}|null, delegation: {district: {id, name}, form: {key, display_name}|null, expires_on}|null}`. `seat` is set for a seat and `delegation` for a delegation; a delegation's `form` null means every form.
- **On confirmation:**
  - the seat or delegation is live, and the holder gets the role (`role.grant {via: "confirmation"}`, by the officer);
  - audit `assistant.confirm` or `delegation.confirm`, by the officer, on the holder (`meta {assistant_seat_id}` or `{delegation_id}`);
  - when an IT admin prepared it and the holder is a content account (L241.2): the holder is told with `account_changed_by_admin {change: "assistant_seated"|"delegation_granted"}`, in the app and by email, and the officers' feed lists it (`account.changed_by_admin {change, confirmed_by}`, by the IT admin who prepared it).
- **On decline:** audit `assistant.decline` or `delegation.decline`, by the officer; whoever prepared it is told `confirmation_declined {kind, name}` `{kind, id}`. Nothing is granted.
- **Lapse:** the new hourly `confirmations:lapse` marks every pending one past `lapses_at`, and every pending delegation past its `expires_on`, as `lapsed` (audit `assistant.lapse` or `delegation.lapse`, no person) and tells whoever prepared it `confirmation_lapsed {kind, name}` `{kind, id}`.
- **`GET /staff/account-changes`**: `change` adds `assistant_seated` and `delegation_granted` (with `posting: null`).

#### The other fixes (L265.3 to L265.6): **Built (L265)**
- **A session's `client` is taken on trust (L265.3, known limit).** Sign-in's `client` is what the caller says: a browser that sends `client: "ios"` or `"android"` gets the `native` class (30 days, no idle limit). The second step still guards every sign-in. The app lock (L237.2) closes this; until then it is a known limit, pinned by a test.
- **The development backup key (L265.4)** is used only when `APP_ENV` is `local` or `testing`. Anywhere else (production, staging) a backup without `BACKUP_PUBLIC_KEY` is refused with `backup_key_missing`.
- **`POST /interventions`** on a draft (a report never sent) is `422 report_not_sent` (field `submission_id`). A returned report may still be asked for.
- **Code checks inside a session count towards the second-step lock.** `POST /me/second-step/totp` (replacing an authenticator), `POST /me/second-step/recovery-codes` and `DELETE /me/second-step`: a wrong code counts as a sign-in's does (10 in the window lock the second step), and is audited `auth.second_step.failed {context: "session", action: "replace"|"recovery_codes"|"disable"}` (the tenth also `auth.second_step.locked`, as a sign-in's lock is, with `context: "session"`; its answer carries `locked_until`). A blank code is refused (`second_step_code_invalid`) without counting. While the second step is locked, these three answer `429 second_step_locked {minutes, locked_until}` before the code is read. A right code clears the count.
- **The account-close cascade** names who closed the account: its `posting.end` and `role.revoke` entries carry the closer as `user_id` (null at the console, with `via: console`), and each ended posting's `ended_by`.
- **`users:privileged email {user} --to=<address>`** (new action): changes a privileged account's email. `email_taken` when another account of the conference (or another system owner) has it. Audit `user.update {changed: ["email"]}`; then, as `PUT /admin/users/{id}` does, the email fallback is off for 72 hours and the old address is told (`auth.email_fallback_blocked`).
- No shape changes: every reader of `audit_logs` filters by conference; the users list, the posting rights and the account-changes feed read the roles in one query per page; deciding an intervention locks the row, so two decisions cannot both pass; a recovery code is spent only once the sign-in challenge is claimed; the `mysqldump` options file is made private before anything is written to it, with the user and password quoted; a new index on `audit_logs (subject_type, subject_id)`.

#### After the re-review (L265.8, L265.9): **Built (L265)**
- **Approving a registration is announced (L265.8, N1).** `POST /registrations/{user}/approve` (the IT admin, `users.approve`, D37; the answer is unchanged):
  - it is one of the IT admin's changes on a content account (L241.2): the officers' feed lists it as `registration_approved`, by the approver, with the district posting (`account.changed_by_admin {change: "registration_approved", posting}`), and the account is not sent `account_changed_by_admin` for it (*changed* after L265.9: one notice per event; it gets `account_approved`, as before);
  - a zone-leadership claim's zone posting is announced as any posting is: `posting_changed`, with the zone posting;
  - the district pastor and the associate pastors of the claim's district (current postings, approved accounts, not the new account) are told in the app: *new* `registration_approved_in_district`, params `name`, `role` (worded: district pastor or associate pastor), `district`, `church` (worded, empty when the claim names none), data `{user_id, district_id}`. No email.
  - A treasurer's approval (`POST /treasurer-registrations/{user}/approve`) is made by the district's pastors (D37): unchanged.
- **`GET /staff/account-changes`:** `change` adds `registration_approved`; each row adds `confirmed_by` (above).
- **`approval: {}`** on `POST /design/forms/{key}/publish` is `422 validation_failed` (the field `approval`), not a `500`. Every policy route checks the same: `approval`, when sent, has all of `by`, `reference` and `on`.
- **Publishing writes the form's due rule only when it changes** (`due_rule_changes`, the same reckoning as the impact), at the impact's `effective_from`. It never writes over a row: when the form already has a due-rule row on that day, that row is withdrawn (soft-deleted, its value and approval kept) and a new row holds the new rule and its approval; the `reporting_policy.update` entry adds `superseded_id`.
- **`GET /me/confirmations` writes nothing.** A pending row past `lapses_at`, or a delegation past `expires_on`, is left out. The hourly `confirmations:lapse` and the four answer routes still lapse them.
- **A delegation's last day** (`expires_on`) is compared with the conference's date, not UTC's, when it lapses and when it is listed.

### Notifications (new and changed types)
In-app rows as before (`{id, type, title, body, data, read_at, created_at}`); the push carries `data`. "Email" means the user also gets an email when they have one.

**Push payloads name their type (changed, every type; settled by the Lead, 2026-12-28).** Every push, Expo and Web Push alike, carries `data: {type, …the row's data}`: `type` is the notification type, as the in-app row's `type` (for example `{type: "security_new_device", session_id: 41}`, `{type: "security_second_step_changed", change: "enrolled"}`). The in-app row's `data` is unchanged. One shared place (`NotificationService`), so it applies to the types of earlier phases too.

| Type | To | Params | `data` | Email |
|---|---|---|---|---|
| *new* `security_new_device` | the account | `client`, `label`, `at` | `{session_id}` (opens Profile › Devices) | yes |
| *new* `security_second_step_changed` | the account | `change`: `enrolled`, `disabled`, `recovery_codes_regenerated` or `reset` (someone else reset it: the console now, the IT admin with part 5) | `{change}` | yes |
| *new* `account_changed_by_admin` | the account | `change`: `created`, `password_reset`, `second_step_reset`, `email_changed` or `posting_changed`; also `unlocked` and `signed_out` (part 5, L256.6: notice only, not on the officers' feed) | `{change}` | yes (an email change: the old address too) |
| *new* `account_deletion_requested` | IT admins | `name` | `{deletion_request_id}` | no |
| *new* `account_deletion_decided` | the account | `decision`: `refused` (L256.9), `note` | `{deletion_request_id}` | yes |
| *new* `backup_failed` | IT admins (owners by email: `OWNER_ALERT_EMAILS`, else their accounts, L264.1) | `error` | `{backup_id}` | yes |
| *new* `edit_request_made` | IT admins (`edit_requests.decide`) | `form`, `subject`, `period`, `name` | `{edit_request_id}` | no |
| *new* `edit_grant_ended` | the requester | `form`, `subject`, `period` | `{submission_id}` | no |
| *changed* `intervention_requested` | the recipients | as before | `{intervention_id}` (no longer `submission_id`) | no |
| *changed* `intervention_decided` | the requester | `decision` adds `revoked` | `{intervention_id, decision}` | no |
| *new* `assistant_seat_requested` (L265.2) | the officer named | `name` (the assistant) | `{assistant_seat_id}` | no |
| *new* `delegation_requested` (L265.2) | the officer in `requested_by` | `name`, `form`, `district`, `until` | `{delegation_id}` | no |
| *new* `confirmation_declined` (L265.2) | who prepared it | `kind` (worded), `name` (the holder), `officer` | `{kind, id}` | no |
| *new* `confirmation_lapsed` (L265.2) | who prepared it | `kind` (worded), `name` (the holder) | `{kind, id}` | no |
| *changed* `account_changed_by_admin` (L265.2) | the account | `change` adds `assistant_seated` and `delegation_granted` | `{change}` | yes |
| *new* `registration_approved_in_district` (L265.8) | the district pastor and associates of the district | `name`, `role` (worded), `district`, `church` (worded, may be empty) | `{user_id, district_id}` | no |

### Commands and schedule (new or changed)
| Command | When |
|---|---|
| `backup:run` | daily 02:00 conference time (was weekly) |
| `backup:remind` | daily 08:00; when no success in 26 hours (was 7 days) |
| *new* `users:lift-suspensions` | hourly |
| *new* `interventions:expire` | daily 00:30 conference time |
| *new* `model:prune` of sign-in challenges (a day after they end) and sign-in locks (a week after they end) | daily, beside the revoked-token prune |
| *new* `users:privileged` | by hand (system owners) |
| *new* `backup:keypair`, `backup:decrypt` | by hand (system owners, offline) |
| *new* `release:record` | by `deploy/post-deploy.sh` after each deploy (part 7, L252.3) |
| *new* `confirmations:lapse` | hourly: pending seats and delegations past `lapses_at` lapse (L265.2) |

Every scheduled command's last run is recorded in `scheduled_task_runs` by the scheduler's hooks (part 7, L252.1).

`backup:run` exits 1 when the run failed (the row, the audit entry and the alerts are written first).

### Error codes (new in phase 9)
- **`401`:** `second_step_challenge_expired`; `account_suspended` (a token revoked with a suspension).
- **`403`:**
  - `second_step_enrolment_required`, `second_step_required`, `privileged_account`;
  - `account_suspended` (sign-in, `details {until}`).
- **`409`:**
  - `second_step_no_pending`, `second_step_not_enabled`, `invalid_status {status}`;
  - `deletion_request_pending`, `not_pending` (deletion requests and withdrawals; seat and delegation confirmations with `{status}`, L265.2), `grant_not_live`;
  - `backup_running`, `backup_not_encrypted`;
  - `department_in_use {members, forms}`, `target_exists {id}`.
- **`422`:**
  - `second_step_code_invalid {attempts_left?, locked_until?}`, `second_step_method_unavailable {reason, until?}` (shapes: "Error shapes of the second step");
  - `self_action`, `office_not_retirable`, `default_currency_required`;
  - `target_field_unknown`, `target_scope_mismatch`, `target_scope_unknown`, `currency_unknown`;
  - `export_too_large {total, max}`, `resolution_required`, `no_email`;
  - `policy_approval_required` (L265.1), `report_not_sent` (L265.5), `user_not_approved` on `POST /admin/assistants` too (L265.2).
- **`429`:** `second_step_locked {minutes, locked_until}`.
- **`500`:** `backup_failed {backup_id, error_code}`.
- **`503`:** `backup_key_missing`, `encryption_unavailable`, `mail_unavailable`, `mail_failed`.
- **At the console only** (`users:privileged`, printed with exit code 1): `not_privileged`, `last_system_owner`, `email_taken`, `ambiguous_target`, `target_required`, `office_not_found`.
- Codes already in use that phase 9 also uses: `current_password_wrong`, `district_not_in_zone`, `church_not_in_district`, `item_retired`, `already_retired` and `not_retired` (departments, part 6), `intervention_not_live`, `too_many_attempts`, `too_many_requests`.

## Phase 8: officer screens, including Churches (contract, 2026-12-28)

Design: `docs/p8/DESIGN.md` (gap fixes G1 to G5, Lead decisions L222 to L230). Requirements: D2, D19, D21, D27, D29, D39, D53, D64, D74, D75, D81. **Status: contract, being built.** Every addition is additive unless it says "changed", "removed" or "renamed". Dates are `YYYY-MM-DD` in the conference timezone (D82); times are ISO 8601. Errors use the baseline envelope `{error: {code, message, details}}`; every `403` is `forbidden` unless a more specific code is named. Every new read is scoped to the caller's conference: an id of another conference answers `404 not_found`, as an unknown one.

**D2 everywhere in this phase.** No card, chart, roster, export or staff row carries a value of a section with `personal_data: "giving"`. Figures come from the metrics table, which never holds one (G9 of phase 7).

### Giving answers are never cached (G1, changed)
- **The rule.** Every response that shows members' giving by name to the caller carries `Cache-Control: no-store, private` and **no `ETag`**. "Shows" means the answer holds a giving section's values for this caller (D2: the church's treasurers, the district's pastorate, the officers; never an officer assistant, a director or the IT admin, for whom the section is cut).
- **Where.** `GET /submissions/{id}`, `POST /submissions/{id}/preview`, `GET /submissions/{id}/paper`, `GET /submissions/{id}/pdf`, `GET /submissions/{id}/xlsx`, `GET /verify/{token}`, `GET /attachments/{id}` of a file in a giving section, `GET /submissions/{id}/changes`, `GET /submissions/{id}/suggestions`, `POST /submissions/{id}/edits` (and its dry run), a `409 draft_conflict` that lists giving fields, and every action answer that returns the report with its answers (draft creation, save, submit, return, received, review, sign-off). Also `GET /interventions/{id}/report` of a report with a giving section: its figures show with the names masked (D69).
- **No `304` for giving.** `GET /submissions/{id}` of a report whose giving the caller sees ignores `If-None-Match`: it always answers `200`, so every opening writes its `giving.view` audit row (context `submission.show`). Before, a matching ETag answered `304` before the audit was written.
- An autosave (`PUT /submissions/{id}`) keeps its 30-minute dedupe of the audit row (L193), but its answer is `no-store` all the same.
- **Unchanged:** reports without a giving section, and callers who do not see it, keep the ETag and the `304` of `GET /submissions/{id}`.

### `GET /dashboard` (changed, L222, L223, L230, G5)
**The window (L222.2, L230.4).** One window for the page: `range=year|quarter|month`. The district and department Homes keep `ytd` and the per-card `range_<kpi>` (L169), which accept `year` too.
- *new* `range=year` with *new* `year=YYYY`: the conference's **fiscal year** (setting `calendar.fiscal_year_start_month`, which allows only 1, 4, 7 and 10), named by the year of its first month. `422 validation_failed` (field `year`) outside 2000 to 2100. Without `year`: the current fiscal year, the one holding the current month.
  - A fiscal year that has ended counts whole. The current one counts **so far**: from its first day to the end of the current month.
  - `previous` is the same span of the fiscal year before.
  - The anchor month is the current month for the current fiscal year, else the year's last month. The dashboard quarter is the quarter holding it.
  - *changed (L234.8):* `range=year` with `month` or `period` answers `422 validation_failed` (field `range`) on every view: the year window has no anchor of the caller's choosing. The per-card `range_<kpi>=year` keeps taking `month`.
  - Membership is the latest figure at or before the end of the anchor month's quarter. Baptisms and tithe are summed over the window (tithe by the year-so-far rule of L169: whole quarters, then the months of the anchor's quarter from the monthly columns).
- `range=quarter` with `period=<id>` (a quarterly period, as today; another cycle: `422`): the window is that quarter.
- `range=month` with `month=YYYY-MM` (as today): the window is that month. Membership and baptisms show the quarter holding it, as quarterly figures (L169, L222.3).
- The default `range` stays `ytd` on every view. The officer Home sends `range=year`.

**The place (L222.1, L222.4, G5).**
- `zone=<id>` (changed, G5): checked on every view. An id that is not a zone or station of the caller's conference: `404 not_found` (before: read as 0, an empty Home). Not an integer: `422 validation_failed` (field `zone`). It narrows the conference and department views, as before.
- *new* `district=<id>` and `church=<id>`: the place of the conference view (`reports.view.all`). On the other views they are checked (`404` for an unknown id, `422` for a non-integer) and ignored.
  - The place follows today's structure (L17), like the pickers: a church sets its district and zone, a district its zone.
  - Ids that disagree: `422 district_not_in_zone` (field `district`; also when a church's district is not in the given zone) or `422 church_not_in_district` (field `church`).
- **Level:** the deepest one given: `church`, else `district`, else `zone`, else `conference`.

**Conference view answer (changed).**
- **`context`** adds:
  - `level` (`conference` | `zone` | `district` | `church`), `district: {id, name} | null` and `church: {id, name} | null`. `context.zone` (`{id, code, name, type}`) is also set when the zone comes from the district or the church.
  - `year`: the fiscal year of the window (named by its first month's year).
  - `years: [{year, label, starts_on, ends_on}]`, newest first: the fiscal years with a sent report in the conference, and the current fiscal year always. `label` is the year (`"2026"`) when the fiscal year starts in January, else its span (`"Jul 2026 – Jun 2027"`, L222.5).
  - `quarters: [{id, label, starts_on, ends_on}]`, oldest first: the quarterly periods of `year` that have started. Each fiscal quarter is one quarterly period.
  - These three are given on every view.
- **`kpis`:** the same four cards over the place and the window (L223.1). On the conference view each card adds:
  - `place: {type, id, name}`: what the figure covers. `type` is `conference` (`id` and `name` null), `zone`, `district` or `church`.
  - `available: bool`.
    - At the church level, membership, baptisms and tithe come from **the church's own rows** in their source forms' church tables (setting `dashboard.figures`, D81).
    - A figure whose source field is not a church-table column has no church rows: `available: false`, with `value`, `previous` and `target` null and `spark: []`. The app says "Not available for one church". It never shows a district total as the church's.
    - Everywhere else `available` is `true`.
  - At the church level, `reports_submitted` counts the reports of the church's district, because reports belong to a district before phase 11. Its `place` is `{type: "district", id, name}`.
  - **Tithe target (L223.4).** The tithe card adds `target: {amount, received, pct} | null`.
    - `amount`: the summed `tithe_target` figure (the church tithe form's quarterly target, L168) of the window's quarters that have a target above 0, for the place's districts (church level: the church's row). A month counts its quarter.
    - `received`: tithe received in those same quarters and places.
    - `pct`: `received ÷ amount × 100`, one decimal.
    - `null` when no target above 0 is set in the window. It is the rule of the district Home's `extra.tithe_ratios` (L168).
- **Bars follow the place and the window** (changed: before, the dashboard quarter):
  - conference: `tithe_by_zone` and `membership_by_zone` (shapes unchanged);
  - zone: `tithe_by_district` and `membership_by_district` (the zone view's shapes), every district of the zone listed on the dashboard quarter's start (L17);
  - district: `tithe_by_church` and `membership_by_church` (the district view's shapes), the district's churches listed on the dashboard quarter's start;
  - church: no bars; the church's own `trend` (below).
  - `received` and `remitted` follow the tithe card's rule for the window (a month: its monthly column, L169). `membership` is the latest figure at or before the membership day of the window (the end of the anchor month's quarter), with `share_pct` where the shape has it.
  - The keys of the other levels are absent.
- **`trend`** and **`membership_trend`** follow the place. At the church level they come from the church's rows; a figure not available for one church is `null` in each point.
- **`submission_status`** (the donut: the statistics report by zone) keeps the dashboard quarter and counts the place's districts (a district or a church: the one district).
- **`period_summaries`** count the place's districts.
- *removed:* **`districts`** (the per-district breakdown) on the conference view (L223.5). The zone view keeps it.
- The department, zone and district views are otherwise unchanged, apart from the waiver rule below and the `zone` check.

**Waived reports in every count (L230.1).** A subject with a waiver (`POST /waivers`, D64) for a form's period and no sent report is **waived**. Waived subjects are left out of `expected`, `missing` (or `overdue`) and `not_due`, and counted in *new* `waived`:
- `submission_status` (every view), with its `by_zone`, `by_form` and `by_department` rows;
- `period_summaries` (`waived`; `overdue` leaves them out);
- the zone view's `districts` rows (`waived`) and `district_status` (each district's `waived`; a waived form's entry keeps its status `missing` or `not_due` and adds `waived: true`).
A sent report always counts as sent, waiver or not.

### `GET /reports/routed` (new, L224)
The routed cards of My Reports: one card per form each of the caller's units receives. Any signed-in, approved caller; a caller with no current unit posting gets `{"offices": []}`.

```json
{ "offices": [ {
    "unit": { "id": 14, "key": "president", "name": "President's Office", "kind": "office" },
    "owns_published_form": true,
    "cards": [ {
      "form": { "key": "church_monthly", "title": "QUARTERLY REPORT TO THE OFFICE CUC PRESIDENT", "display_name": "Quarterly Church Statistics (President's Office)", "cycle": "quarterly" },
      "sections": null,
      "period": { "id": 12, "label": "Q4 2026", "due_on": "2027-01-05", "ends_on": "2026-12-31" },
      "counts": { "expected": 41, "sent": 20, "late": 3, "not_submitted": 0, "not_due": 18, "waived": 0, "returned": 1 },
      "latest": [ { "id": 812, "reference_no": "CUC-2026-Q4-MAKERERE-0042",
                    "period": { "id": 12, "label": "Q4 2026", "ends_on": "2026-12-31" },
                    "subject": { "type": "district", "id": 7, "name": "Makerere" },
                    "zone": { "id": 3, "name": "Central Kampala Zone", "type": "zone" },
                    "submitted_at": "2026-12-20T09:00:00+03:00", "display_status": "submitted" } ] } ] } ] }
```
- **`offices`:** the caller's current unit postings (offices and departments, D40), by the unit's sort, then name. `kind` is `office` or `department`.
- **`owns_published_form`:** whether the unit owns a published form (status `published`). False for the Executive Treasurer's office until phase 11; the app then shows the "not ready yet" card (L224.2). Nothing about it is fixed in code.
- **`cards`:** one per readable form (published or retired, L145) that the unit receives (D27 recipient rows; a form without recipient rows goes to its owner). Sorted by display name.
  - `sections`: `null` when the unit receives the whole report, else the section keys routed to it (D74), for example `["a", "e"]`.
  - `period`: the latest started period of the form's cycle; `null` when none has started.
  - `counts`: the roster's counts (below) for that one period, over every subject the caller may see.
    - `sent` counts the on-time reports, `late` the late ones, `not_submitted` the unsent ones past due and `not_due` the unsent ones not yet due, so `expected = sent + late + not_submitted + not_due`.
    - `waived` counts the waived subjects, which are in none of the others (L230.1).
    - `returned` counts the unwaived subjects whose report is back with the filler; they are inside `not_submitted` or `not_due`.
    - A period before the reporting start date (L215.2), or one the form is not open for, counts only the subjects with a report.
  - `latest`: the five latest sent reports of the form (any period) the caller may open, newest `submitted_at` first, in the dashboard `latest` item shape without `form`.
  - Lateness (`late`, `display_status: "late"`) is shown in the app only, never printed or exported (D53).

### `GET /submissions`, `GET /submissions/roster` and the exports: `unit=received` (new, L225.1)
- `unit` adds `received`: only the forms the caller's units **receive** (Sent to, whole report or any section; a form without recipient rows goes to its owner). Not the Seen-by forms, which `unit=mine` includes. It is the officer's "My office". Same rules as `unit=mine` otherwise: within the caller's view, no rows without a unit posting, combines with `department`.
- Accepted by `GET /submissions` (list and `grouped=1`), `GET /submissions/roster`, `GET /submissions/export.xlsx` and `GET /submissions/roster.xlsx`.

### `GET /submissions/roster` (changed, L225)
- **Officers without a unit or a department.** A caller with `reports.view.all` may give neither `unit` nor `department`: the roster then covers every readable form they may see ("All departments"). Anyone else still gets `422 validation_failed` (field `unit`).
- **Waived entries (L230.1, D64).** A waiver (`POST /waivers`) says the subject need not send that report, so a waived entry is not missing.
  - A subject with a waiver for the form and period and no sent report keeps its `status` (`not_submitted` or `not_due`) and carries its `waiver`. A sent report is `sent` or `late`, waiver or not, and carries no waiver.
  - Every `counts` (the totals, each zone's and each district's) leaves waived entries out of `expected`, `not_submitted` and `not_due`, and adds *new* `waived` and *new* `returned` (the unsent, unwaived entries whose report is back with the filler). So `expected = sent + late + not_submitted + not_due`.
  - The `status` filter works on the entry's status, so `status=not_submitted` keeps the waived entries past due.
- **Each entry adds** `form.id` (the `forms` list too), which `POST /waivers` takes, and:
  - `waiver: {id, reason, by: {id, name} | null, at} | null` (L230.3): the waiver of a waived entry, else `null`. `by` is null when the granting account is gone. `at` is ISO 8601 in the conference's timezone, like every time the app shows.
  - `can_waive: bool`: whether the caller may waive the form (`reports.waive` and a recipient of the form, D64; directors too, L225.5).
    - On an unwaived `not_submitted` or `not_due` entry it is the right to waive it: `POST /waivers` with `form_id`, `period_id`, `subject_type`, `subject_id` and `reason`. *changed (L235.5)*: a `not_due` entry may be waived too, as `POST /waivers` already accepts; a waiver known in advance stops the reminders and the overdue notice before they are sent. The entry then counts as `waived`, no longer as `not_due`.
    - On a waived entry it is the right to undo the waiver: `DELETE /waivers/{id}` (L230.2).
    - Otherwise it is `false`.
- *new* `form=<key>` (L231.8): one form. It must be a readable form (published or retired, L145) of the caller's conference, else `404 not_found`; a key that is not `[a-z0-9_]` is `422`. It narrows the entries, the `forms` list and every `counts`, and combines with `unit` and `department`: a form outside them leaves the roster empty.
- The window default (the calendar quarter holding today), `month`, `quarter`, `year`, `zone` and `status` are unchanged. The app sends `unit=received` for "My office" (L225.1).

### `GET /submissions/roster.xlsx` (new, L225.3)
The roster as an Excel file: the same query as `GET /submissions/roster`, `form=` included (a chosen form narrows the file, L231.8), and the same rules (`422`, `404`). Needs `reports.export`. Rate limit `compiled-files`, shared with the compiled PDF and Excel: 10 a minute per user (`429 too_many_requests`).
- **One sheet, "Reports", one row per entry, in the roster's order** (zone by sort, district by name, form by title, period by start; a zone's own reports first under its zone).
- **Columns:** Zone, District (empty for a zone's own report), Form (its display name, L213.1), Period, Due on, Status, Reference, Submitted at, Received at.
- **Status:**
  - `Submitted` for a sent report, on time or late. No column or word ever shows lateness (D53).
  - `Waived` for a waived entry (L230.1). It says nothing about lateness (D53).
  - `Returned` for an unsent, unwaived entry whose report is back with the filler.
  - `Not submitted` and `Not due` for the other unsent entries.
- **Dates and times:** `Submitted at` and `Received at` are `YYYY-MM-DD HH:MM` in the conference timezone, empty when there is none.
- **Lateness and the status filter.** In the export, `sent` and `late` are one status, Submitted: `status=sent` keeps every sent report. A `status` that names `late` without `sent` is refused, `422 late_not_exportable` (field `status`), because the selection itself would show lateness. The app hides the export button while that filter is on and says why.
- The file is `roster-<label>.xlsx`, where `<label>` is the window's label.

### `GET /districts/{id}` (new, L226)
The district page of Churches.
```json
{ "district": { "id": 7, "zone_id": 2, "zone": "Central Kampala Zone", "name": "Makerere", "type": null, "type_name": null,
                "retired_on": null, "status": "active", "pending_move": null, "church_count": 6 },
  "zone": { "id": 2, "code": "CKZ", "name": "Central Kampala Zone", "type": "zone" },
  "heading_pastor": { "user_id": 31, "name": "Pr. John Ssali", "phone": "+256…", "email": "…", "since": "2025-01-01" },
  "pastors": [ { "user_id": 31, "name": "Pr. John Ssali", "position": "district_pastor", "phone": "+256…", "email": "…",
                 "church": null, "since": "2025-01-01" },
               { "user_id": 44, "name": "Pr. Ann Nambi", "position": "associate_pastor", "phone": "…", "email": "…",
                 "church": { "id": 90, "name": "Kikoni" }, "since": "2026-02-01" } ],
  "churches": [ { "id": 90, "name": "Kikoni", "type": "organised", "type_name": "Organized church", "…": "the GET /churches row" } ],
  "meta": { "types": { "church": [ { "key": "organised", "name": "Organized church", "retired_on": null } ], "district": [] } },
  "can": { "rename": true, "rename_churches": true } }
```
- `district` is the structure object of Phase 2B plus `church_count`. `zone` is the district's zone today.
- **`heading_pastor`:** the current `district_pastor` posting of an approved account, the earliest started when there are several; `null` when the post is empty (the app says "No district pastor").
- **`pastors`:** every current pastorate posting (district pastor and associates, D24) of an approved account, district pastors first, then by start date. An associate's `church` is the church on the posting.
- **`churches`:** the churches listed in the district today, in the `GET /churches` row shape (sort, then name).
- **`can`:**
  - `rename`: `DistrictPolicy::rename` (officers with `structure.rename`, the IT admin).
  - `rename_churches`: `ChurchPolicy::rename` for the district's churches (officers, the IT admin, the district's own pastors).
- **Who:** officers and officer assistants (`reports.view.all`), the IT admin (`structure.manage`) and the district's own pastors (a current pastorate posting there). Anyone else `403`. An unknown id or another conference's `404`.

### `PUT /districts/{id}` and `PUT /churches/{id}` (G2, no change in behaviour)
The rights are checked by `DistrictPolicy::rename` and `ChurchPolicy::rename` (rename and type only) and `ChurchPolicy::maintain` (the other register fields), with the same results and messages as before. An officer may change the name and type of a district or church anywhere; `active`, `sort`, `location`, the contacts, `district_id` and adding a church stay with the IT admin, or with the district's own pastors for their register (D19, D29). Audited as before: `district.update` and `church.update`, with `before`, `after` and `via: "officer"`.

### `GET /staff` (changed, L227, G4)
**Query.**
- `search` as before (name, email or phone).
- *new* `zone=<id>`: accounts with a current posting in the zone today: the zone itself, one of its districts, or a church of one of them. `404` when the zone is unknown.
- *new* `district=<id>`: accounts with a current posting at the district or at one of its churches today. `404` when unknown. With `zone` too, a district outside it: `422 district_not_in_zone` (field `district`).
- *new* `role=<key>`: a role key of `App\Support\Access` (`president`, `executive_secretary`, `executive_treasurer`, `officer_assistant`, `it_admin`, `departmental_director`, `zone_leader`, `district_pastor`, `associate_pastor`, `church_treasurer`, `delegated_user`). Another value: `422 validation_failed` (field `role`).
- *new* `page` (from 1) and `per_page` (default 50, at most 200; `422` outside).

**Who is listed.** Every approved account of the caller's conference (system owners have none), church treasurers included (D39), by name. No status, last sign-in, device or audit detail (D19).

**Answer (changed).** `{data: [...], meta: {current_page, last_page, per_page, total}}`. A row is `{id, name, roles: [role_key], postings: [...], phone, email}`.
- Each posting keeps `post_type`, `position` and `target` (the name of what it is posted to).
- It adds `zone`, `district` and `church` as `{id, name} | null`, and `unit` as `{id, key, name} | null`:
  - a church posting names the church, its district and that district's zone;
  - a district posting names the district, its zone and an associate's church;
  - a zone posting names the zone;
  - a unit posting names the unit.
- The list is never cut silently (before: at 500 rows with no word of it).

### `GET /submissions/export.xlsx` (G3, fixed)
The Form column prints the form's display name (L213.1). Before, it printed the form key.

### `POST /waivers` (changed, L234.4)
- A second live waiver for the same form, period and subject: `409 already_waived` (before: a server error). Two recipients may waive one entry (the President and the Executive Secretary both receive `district_monthly`), so a second click is expected; the app reloads the roster and shows the waiver already there.
- `period_id` is read in the caller's conference: another conference's period answers `404 not_found`, as every other id. An id that is no period at all stays `422 validation_failed` (field `period_id`).

### Error codes (new in phase 8)
- `late_not_exportable` (`422`, field `status`): an export filtered to late reports only.
- `already_waived` (`409`): `POST /waivers` for a form, period and subject that already have a live waiver.
- `district_not_in_zone` and `church_not_in_district` already exist. Phase 8 also uses them on `GET /dashboard` and `GET /staff`.

## Phase 7: departmental screens, Union reports and announcements (contract, 2026-12-27)

Design: `docs/p7/DESIGN.md` (gap fixes G1 to G11, Lead decisions L197 to L201). Requirements: D2, D7, D23, D27, D36, D38, D40, D41, D52, D53, D64, D65, D68, D74, D87. **Status: contract, being built.** Every addition is additive unless it says "changed", "removed" or "renamed". Dates are `YYYY-MM-DD` in the conference timezone (D82); times are ISO 8601. Errors use the baseline envelope `{error: {code, message, details}}`; every `403` is `forbidden` unless a more specific code is named.

**D2 everywhere in this phase.** No aggregate carries a members' giving section: the compiled report, the Districts sheet, the roster, the Home figures, the Home statistics and the metrics table never hold a value of a section with `personal_data: "giving"`, for any caller. Report lists only carry the report's status and identity, never answers.

### Viewers never see drafts (L199, changed)
A draft is the filler's working copy, not a report yet. From phase 7 a `draft` report is visible **only through fill rights on its subject**; every other way of seeing reports (officers' `reports.view.all`, a unit's Seen-by forms with `reports.view.seen_by`, `reports.view.zone`, a pastor reading a treasury church report, a treasurer reading a church report the pastor fills) shows `submitted` and `returned` reports only.
- **Fill rights on a draft** (the `canFillSubmission` rule, as SQL): a district report: the caller's current pastorate of that district with `reports.fill.district`, or a live delegation for the form (or every form) of that district or the whole conference; a zone report: the caller leads that zone (type `zone`, L177) with `reports.fill.zone`, or such a delegation of that zone or the conference; a church report: `reports.fill.church` and, for a treasury form (`filler: treasury`), a current church posting at that church, else a current pastorate of the church's district.
- **Where it applies:** every read built on the report scope: `GET /submissions` (list, `grouped=1`, the roster, `meta.months`), `GET /submissions/roster` (new, below), `GET /submissions/export.xlsx`, `GET /search`, `GET /submissions/{id}` and every read of one report (`/paper`, `/pdf`, `/xlsx`, `/revisions`, `/changes`, attachments, `/verify/{token}`), `GET /dashboard` (`district_status[].forms[].submission_id`, `latest`), fill suggestions and the compiled report. A viewer asking for a draft by id gets `403 forbidden`, as for any report outside their view.
- **The district screens (L202).** `GET /reports/districts`, `GET /districts/{id}/overview`, `GET /districts/{id}/quarter`, `GET /districts/{id}/church-grid` and `GET /districts/{id}/churches/{church}/monthly` follow the same rule: to a caller who may not fill it (the fill rights above), a draft is **no report**. Its period shows `status`/`display_status: not_started` and counts in `summary.missing`; `submitted_at` is null, `is_late` false; the overview's `submission` is null and `filled_churches` 0; the quarter item's `submission_id` is null and `completeness_pct` 0; the Churches tab has `submission: null`, every church's values null with `status: not_started`, and totals over nothing; a church's row answers `403 forbidden`, as with no report. The district's pastors and associates and a fill delegate keep `draft`, `due_soon` and `overdue`; sent and returned reports are unchanged for everyone.
- `status=draft` on the list then matches only the caller's own drafts (those they fill).
- Fillers are unchanged: they keep seeing and editing their drafts.

### `GET /submissions` (changed: `unit`, `quarter`; list, `grouped=1`, `GET /submissions/export.xlsx`)
- *new* `unit=mine`: only the forms the caller's own units (current unit postings, D40) own, receive (Sent to, a whole form or any section, D68) or are ticked on (Seen by): the forms of `RecipientResolver::visibleFormIdsQuery`. Still within the caller's view. A caller with no unit posting gets no rows. Any other value is `422 validation_failed` (field `unit`).
- `department=<key>` keeps its meaning (forms that department owns, `officers` for an office's or no unit's forms) and combines with `unit=mine` (both must hold).
- *new* `quarter=YYYY-Qn` (`n` 1 to 4): reports whose period **ends** in that calendar quarter (Q1 = January to March), the rule of `month=` (L193). `month` and `quarter` together: `422 validation_failed` (field `quarter`). With `quarter`, `year` no longer filters the rows (the quarter carries its year), as with `month`. `meta.months` (with `year`) counts every filter except `month`, `quarter` and `sort`.
- `GET /submissions/export.xlsx` takes the same `unit`, `department`, `month` and `quarter` filters.
- **Grouped tree (changed):** zone nodes (`key: "zone:<id>"`) add `type: "zone" | "station"` (D38), on the tree and on the one-form roster. The answer adds *new* `meta: {truncated: bool, limit: 5000}` (G8): `truncated` is true when more than 5000 reports matched and only the first 5000 (by the list's order) are in the tree; the app then asks to narrow the filters. `total` counts the reports in the tree.
- **One-form roster (G7, changed):** each district node adds `can: {church_figures: bool}`: true when the caller may see the form of at least one figure of `GET /reports/church-figures` for that district and period (below). The app shows the church table only when it is true.

### `GET /submissions/roster` (new, L199)
The department's reports across its forms, grouped zone or station › district › form, for one window. Read-only; the scope and the draft rule above apply.

**Query.**
- `unit=mine` or `department=<key>` (the same meanings as on the list; at least one; both may be given). Without either: `422 validation_failed` (field `unit`).
- The window: `month=YYYY-MM`, else `quarter=YYYY-Qn`, else `year=YYYY` (the calendar year), else the calendar quarter holding today. `month` with `quarter`: `422`.
- `zone=<id>` (optional): only that zone's or station's districts (and its own zone-level reports). An id that is not a zone of the conference: `404 not_found`.
- `status` (optional, a comma list of `sent`, `late`, `not_submitted`, `not_due`): keeps the form entries with one of those statuses (and drops districts and zones left with none). Counts are taken before it applies.

**Which forms and periods.** The readable forms (published or retired, L145) matching `unit`/`department` that the caller may see somewhere. For each, every period of its cycles (D70) whose `ends_on` is inside the window, at the subject level of the version governing it (D65, L118): district-level periods list under each district, zone-level ones under the zone. A period the form is not open for (L145), or that ended before the form's first version applies (L201: never, for a version with no `applies_from`), is listed only for a subject that has a report for it. Periods not yet started are included (`not_due`). Church-level forms are left out.

**Which districts.** For each form, the districts the caller may see that form's reports for (the one-form roster's rule, `ReportScope::rosterDistrictsQuery`), listed on the period's start, in the zone they were in then (L17).

**Answer.**
```json
{ "window": { "kind": "quarter", "from": "2026-07-01", "to": "2026-09-30", "label": "2026-Q3" },
  "forms": [ { "key": "youth_q", "title": "Youth Quarterly Report", "cycle": "quarterly",
               "department": { "key": "youth_chaplaincy_music", "name": "Youth/Chaplaincy/Music" } } ],
  "zones": [ { "id": 3, "code": "KLA", "name": "Kampala Zone", "type": "zone",
               "counts": { "expected": 8, "sent": 5, "late": 1, "not_submitted": 1, "not_due": 1 },
               "forms": [],
               "districts": [ { "id": 7, "name": "Makerere",
                                "counts": { "expected": 2, "sent": 1, "late": 1, "not_submitted": 0, "not_due": 0 },
                                "forms": [ { "form": { "key": "youth_q", "title": "Youth Quarterly Report" },
                                             "period": { "id": 5, "label": "Q3 2026", "due_on": "2026-10-05", "ends_on": "2026-09-30" },
                                             "status": "sent", "returned": false, "submission_id": 12 } ] } ] } ],
  "totals": { "expected": 140, "sent": 90, "late": 12, "not_submitted": 30, "not_due": 8 } }
```
- `window.kind` is `month`, `quarter` or `year`; `label` is `YYYY-MM`, `YYYY-Qn` or `YYYY`.
- `forms` (top level): every form counted, by department sort then title; `department` null for an officer's form.
- `zones`: by sort; `type` is `zone` or `station` (D38). A zone's `forms` holds its zone-level reports (the old Women's zone quarters, D65); `districts` by name; each district's `forms` by form title, then period start.
- **Entry `status`** (the zone view's district status, L177, under the names of this endpoint): `sent` (sent on time), `late` (sent after the due day), `not_submitted` (no sent report and the due day has passed, conference time, L187), `not_due` (no sent report, due day not passed). A returned report is not sent: its entry is `not_submitted` or `not_due` with `returned: true`. A draft is never a report here.
- `submission_id`: the entry's report when the caller may open it (`GET /submissions/{id}`), else null: the sent or returned report for viewers, the caller's own draft for a filler.
- `counts` count the entries (`expected` = all of them; `sent` counts on-time reports only, so `expected = sent + late + not_submitted + not_due`).
- Lateness is shown in the app only; no print or export carries it (D53).
- Query count: a fixed number of queries, not one per form, district or period (QueryBudgetTest).

### `GET /forms/{key}/periods/{period}/compiled` and `…/compiled.pdf`, `…/compiled.xlsx` (new, L197)
One compiling engine (`App\Services\Export\Compiler`) for the zone summary (D36) and the Union report (D7): the form's own paper layout with the figures summed over the scope's **sent** reports of that period.

**Query.** `zone=<id>` (optional): the zone summary of that zone or station; without it, the whole conference. Not an integer: `422 validation_failed`; not a zone of the conference: `404 not_found`. `locale` (an enabled language, default English) as for the paper.

**Access.** `reports.export`, and the caller must see this form's reports for every district of the scope (the one-form roster's rule, `ReportScope::rosterDistrictsQuery` on the period's start): the department's directors and members for their forms, the officers, a zone leader for their own zone. Otherwise `403 forbidden`. No new permission.

**What is compiled.**
- **One period of the form's own cycle** (the `{period}` of the path, which must be a period of a cycle of the form's versions: else `422 validation_failed`, field `period`). Several periods are never added up (L197).
- The version governing the period gives the layout (its definition, its print settings, label overlays L11 and label tokens). A church-level version: `422 not_compilable`.
- **Subjects:** the districts listed on the period's start (L17), in the scope (`zone`); for a zone-level period (the Women's zone quarters, D65) the zones listed then.
- **Only sent reports count** (`status = submitted`). Drafts and returned reports do not. A subject without a sent report counts in `expected`, not in `sent`.
- **Each report is trimmed first:** `visible_if` hides items of that report (L107; a hidden item adds nothing), and the caller's section cut applies (D27, D68: officers and owner-unit members see every section, other units the sections routed to them). **Giving sections are never compiled**, for any caller (D2). Sign-off sections are left out (a compiled report has no signers), and so are declaration and signature sections and office-use review panels (L210.2, L211.6, see "Phase 7 API review fixes").
- **Summed:** numbers (integer, decimal, currency and calculated numbers) in `fields`, `items` and `table` sections by field key; `matrix` cells by row key and column; `church_table` sections to **one row per subject** (the district's stored `_totals` row, else the sum of its church rows), labelled with the district's name, and one totals row; `repeating_table` sections print no rows, only their totals row (each `total: "sum"` column summed over every row of every report). Money is added as decimals, never floats.
- **Not summed:** text, long text, choice, yes/no, date, month, attachment and `auto` values, percentages and ratings print `—` (a percentage or a rating does not add up). When any such item is printed, the note "Text answers are in the district reports." (`cuc.compile.text_note`) follows the heading.
- Header items print the period's own sources (`period.label`, `period.year`); `zone.name` prints the zone on a zone summary; every other header value prints `—`.
- Never a late or on-time mark (D53).

**`GET …/compiled` answers `200`:**
```json
{ "paper": { "model": 1, "locale": "en",
             "form": { "key": "youth_q", "version": 4, "entry_mode": "district" },
             "submission": { "id": null, "status": "compiled", "revision": null, "latest_revision": null },
             "compiled": { "sent": 12, "expected": 15, "subject_level": "district",
                           "scope": { "type": "zone", "id": 3, "name": "Kampala Zone" } },
             "page": { "…": "as for a report" }, "letterhead": { "…": "as for a report" },
             "title": "YOUTH QUARTERLY REPORT", "subtitle": null,
             "title_block": [ { "label": "QUARTER", "value": "Q3 2026" }, { "label": "DISTRICT", "value": "—" } ],
             "meta": { "period": "Q3 2026", "subject": "Kampala Zone", "subject_level": "zone",
                       "submitted_by": null, "submitted_at": null, "received_at": null },
             "blocks": [ { "kind": "note", "section": null, "block": null, "role": "compiled",
                           "text": "Compiled from 12 of 15 district reports — Kampala Zone — Q3 2026" },
                         { "kind": "note", "section": null, "block": null, "role": "compiled_text",
                           "text": "Text answers are in the district reports." },
                         { "kind": "section_title", "…": "the form's own blocks, filled with the sums" } ],
             "footer": { "reference_no": null, "version": null, "verify": null, "edited": null, "text": "…" },
             "qr": null, "warnings": [] },
  "sent": 12, "expected": 15, "subject_level": "district",
  "scope": { "type": "zone", "id": 3, "name": "Kampala Zone" },
  "districts": [ { "zone": { "id": 3, "name": "Kampala Zone", "type": "zone" },
                   "district": { "id": 7, "name": "Makerere" },
                   "status": "sent", "submission_id": 812 } ] }
```
- `scope.type` is `conference` (no `zone`; `id` null, `name` the conference's name), or the zone's `type`, `zone` or `station` (D38).
- `paper.compiled` repeats `sent`, `expected`, `subject_level` and `scope` (additive key of the paper model; the PDF and Excel read it). `paper.meta.subject_level` is `conference` or `zone`.
- The heading note (`role: "compiled"`, the first block) reads `cuc.compile.heading`: "Compiled from :sent of :expected :level reports — :scope — :period", with the level name from the settings (`level.district.one` or `level.zone.one`, lower case). The `compiled_text` note is present only when an item printed `—`.
- `districts`: one entry per subject of the scope, by zone sort, then name. `district` is null for a zone-level period (the entry is the zone's own report). `status`: `sent`, `not_submitted` (no sent report, past the due day) or `not_due`. `submission_id`: the sent report when the caller may open it, else null.
- `subject_level` is `district` or `zone` (the governing version's).

**`.pdf`:** the paper model drawn as for a report (A4, the form's orientation), the heading note first.

**`.xlsx`:** two sheets, values only (L75):
1. the paper layout with the totals (the paper model, as `GET /submissions/{id}/xlsx` draws a report);
2. **"Districts"** (`cuc.compile.districts_sheet`): the header row `Zone or station | District | Status | <each compiled number>`, one row per subject (by zone sort, then name), a subtotal row per zone (`cuc.compile.zone_total`, ":zone total") and, for the conference, a last row (`cuc.compile.conference_total`, ":conference total"); a zone summary ends with its zone's total row. `Status` is "sent" or "not submitted" (`cuc.compile.status_sent`, `cuc.compile.status_not_submitted`; a report not yet due is "not submitted" too, never late or on time, D53); a district not sent leaves its numbers blank. The number columns are, in paper order: each summed field (`<no>. <label>`), each table row, each matrix cell (`<row label> — <column label>`), each church-table and repeating-table total column; money columns are formatted `#,##0` with the currency code in the header. A zone-level period lists the zones (the District column is empty).

File names: `<form key>-<period label>[-<zone code>].pdf|.xlsx`.

**The old route (changed).** `GET /forms/{key}/periods/{period}/assembled.(pdf|xlsx)?zone=` is now an alias of `compiled.(pdf|xlsx)`, for every form, with the same access rule (`reports.export` plus the scope rule above). Its sheet is the compiled one (it used to be one row per zone of the Women's fields and counted returned reports, G6). **Removed:** the setting `exports.assembled_forms` leaves the registry: `GET /admin/settings` no longer lists it, `PUT /admin/settings` refuses it as an unknown key, nothing reads it; stored values stay in the database untouched.

### `GET /reports/church-figures` (G10, changed)
Each figure needs the caller to see the form it comes from: a column (`members`, `baptisms`, `seventh_sabbath`, `tithe_received`, `tithe_remitted`) whose source form (`dashboard.figures`) the caller may not see for that district and period (the one-form roster's rule) is `null` in every row and in `totals`, and is named in *new* `hidden: ["tithe_received", "tithe_remitted"]` (empty when none is hidden). Only sent reports count (unchanged). A caller who may see none of the figures' forms gets `403 forbidden` (before: the statistics form alone decided). With no figure source configured at all, see L211.9 in "Phase 7 API review fixes".

### Metrics and figure sources (G9, changed)
- `MetricsFlattener` never writes a value of a giving section (`personal_data: "giving"`), nor of a giving section inside `blocks`, so no aggregate (dashboard, Home statistics, compile, church figures) can read members' giving (D2).
- Giving metrics already stored are soft-deleted by data migration `2026_12_27_700001_soft_delete_giving_metrics.php` (no schema change; `DATABASE_SCHEMA.md`).
- `GET /admin/settings` `dashboard.figures` options never list a field of a giving section; `PUT /admin/settings` refuses one (`422 validation_failed`, field `values.dashboard.figures`, "<figure>: <field> is in a members' giving section."). Home statistics already refuse them (`giving_not_allowed`).

### `GET /dashboard` (changed, L198)
**Department view.** `role_view: "department"` for a caller whose view is the department's (a departmental director or member), and *new* `scope=department` for a dual-role director (a departmental posting plus a pastorate or a zone leadership): `scope` takes `district`, `zone` or `department` (`422` otherwise). A `scope` the caller cannot take is ignored (the default view answers), as before.
- *new* `context.views`: the views the caller may switch between, in order, from `district`, `zone`, `department`, `conference`, `delegated` (the app's scope switch: "My department" appears when `department` is in it beside another view).
- *new* `empty` (department view only): `true` when none of the caller's units owns **or receives** a readable form (D23, D52, changed L211.3: a department that only receives forms is not empty; Ministerial until `pastoral_evaluation_q` is published). The app shows "No forms are set up for your department yet" and the request button. With `empty: true` the figures below are absent or empty.
- `submission_status` (changed): the forms the caller's units **own or receive** (Sent to, any section, D68), each period of the dashboard quarter (as before), counted over the conference (or `zone=`). Before: owned forms only.
- `home_stats`: unchanged rule (the active statistics of the forms the units own), now with the `ratio` kind (below).
- *new* `latest`: the five latest **sent** reports (`status = submitted`) of the forms of `unit=mine`, within the caller's view, newest `submitted_at` first:
  ```json
  "latest": [ { "id": 812, "reference_no": "CUC-2026-Q3-MAKERERE-0042",
                "form": { "key": "youth_q", "title": "Youth Quarterly Report" },
                "period": { "id": 5, "label": "Q3 2026", "ends_on": "2026-09-30" },
                "subject": { "type": "district", "id": 7, "name": "Makerere" },
                "zone": { "id": 3, "name": "Kampala Zone", "type": "zone" },
                "submitted_at": "2026-10-02T09:00:00+03:00", "display_status": "submitted" } ]
  ```
  `subject.type` is `district`, `zone` or `church`; `display_status` is `submitted` or `late` (app only, D53).
- **Conference figures only from forms the caller may see (changed).** On the department view the `membership`, `baptisms` and `tithe` KPI cards, `trend`, `membership_trend`, `tithe_by_zone` and `membership_by_zone` come only when the caller may see the form their figure comes from (its `dashboard.figures` source form is owned by, sent to or ticked for one of the caller's units, D27): a card whose form is not visible is left out of `kpis` (so the department view may send fewer than four cards; `reports_submitted` is always sent, counting the sent reports of the same forms as `submission_status`: owned or received); `trend` keeps `membership` or `baptisms` only for a visible form (the other is `null`) and is absent when neither is; `membership_trend` and `membership_by_zone` need the membership form, `tithe_by_zone` the tithe form. The other views are unchanged.

### Home statistics: the `ratio` kind (L198, changed)
- `kind` adds `ratio`. HomeStat adds `denominator_key: string | null` (null for every other kind). New column `form_home_stats.denominator_key` (migration `2026_12_27_700003`). In an export file (`settings.home_stats`) and in `staged_settings.home_stats` a row carries `denominator_key` only when it is a `ratio`; `PUT …/home-stats` takes it on any row (it must be absent or null except on a `ratio`).
- For a `ratio`: `field_key` is the **numerator** and `denominator_key` the **denominator**, two number fields of the same form, each a metric key the other kinds take (`<section>.<field>`, or a table column with a totals row `<section>.<column>`), **or a matrix cell** `<section>.<row>.<column>` (a row the definition lists on a `matrix` section and a number column). `total` must be `sum`. Each is summed over the scope's sent reports of the period, and the card's value is `numerator ÷ denominator × 100`, a percentage rounded to one place.
- **Checks** (`PUT /design/forms/{key}/home-stats`, `POST …/home-preview`, staged rows and import), in this order, `details: {index, field_key}` naming the key at fault:
  - a `ratio` without `denominator_key`, with a `total` other than `sum`, or a `denominator_key` on another kind: `422 validation_failed`;
  - a cell key on a kind other than `ratio`: `422 unknown_field`;
  - the numerator, then the denominator: `unknown_field` (no version has it, or it is not a number; a cell whose section is not a matrix, row not listed or column not a number), `giving_not_allowed` (D2), `no_total_row` (a table column without `"total": "sum"`; never for a cell);
  - the same `(field_key, kind, denominator_key)` twice: `validation_failed`.
- The rules and cases are shared with the app in `tests/home-stats-vectors.json` (both suites run them).
- **HomeCard of a `ratio`:**
  ```json
  { "id": 41, "form_key": "youth_q", "field_key": "a_persons.adventurers.invested",
    "denominator_key": "a_membership.adventurer.total", "kind": "ratio",
    "label": "Adventurer investiture rate", "total": "sum",
    "value": 42.9, "previous": 38.1, "unit": "%",
    "numerator": 30, "denominator": 70, "previous_numerator": 24, "previous_denominator": 63,
    "period": { "id": 5, "label": "Q3 2026" }, "series": [], "by": [], "sample": false }
  ```
  `value` and `previous` are null when the denominator is 0 or no report has it. Other cards add `denominator_key: null` and no `numerator`/`denominator` keys.

### Seeded Home statistics (L198, D41)
`HomeStatsProposalSeeder` (run by `DatabaseSeeder`) writes the statistics of `docs/p5/HOME_STATS_PROPOSAL.md` (and the youth investiture rates by club, L167, as `ratio` cards) for each form that **has never had any** (no row, soft-deleted ones included), so a builder change, a removal included, is never overwritten. The owner changes them in the builder. Each seeded form is audited `form.home_stats.seed` with `meta: {before: [], after: [HomeStat], seeded: true}` (no user: the seeder); `form.home_stats.update` stays the builder's.

### Announcements (G1 to G5, L200, changed)
**Who (G2, G3).** An `AnnouncementPolicy` decides on permissions, never on role names: `announcements.send` to list one's own and create; editing, publishing, hiding, unhiding and deleting need the **author**, or *new* permission `announcements.moderate` (the IT admin only; migration `2026_12_27_700004`). Anyone else gets `403 forbidden`. Zone leaders do not hold `announcements.send` (G11).

**Admin rows (`AdminAnnouncement`).** The raw `audience` JSON and `attachment_path` are never sent (G1):
```json
{ "id": 9, "title": "Camp meeting", "body": "…", "audience_kind": "everyone|departmentals|pastors|officers|legacy",
  "status": "draft|published|hidden", "published_at": "…|null", "edited_at": "…|null", "hidden_at": "…|null",
  "created_at": "…", "author": { "id": 4, "name": "Y. Director" },
  "attachment": { "name": "programme.pdf", "mime": "application/pdf", "size": 182044 } ,
  "reads_count": 12, "can": { "edit": true, "publish": false, "hide": true, "unhide": false, "delete": true } }
```
`status`: `hidden` when `hidden_at` is set, else `published` or `draft`. `attachment` is null without one; `name`, `mime` and `size` are null for a file stored before phase 7. `can` is the caller's rights on that row.

- `GET /admin/announcements?page=` (changed, G1): a sender sees **only their own** announcements; a holder of `announcements.moderate` sees every author's. Newest first, 25 a page: `{data: [AdminAnnouncement], meta: {current_page, last_page, per_page, total}}` (changed: before, Laravel's whole paginator object).
- `POST /admin/announcements` (multipart or JSON) `{title, body, audience_kind, publish?, attachment?}` (changed): `audience_kind` is required (`everyone`, `departmentals`, `pastors`, `officers`); the old `audience` JSON is no longer accepted (`422 validation_failed`; old rows stay readable as `legacy`). `publish` defaults to true; `false` saves a draft. `attachment`: one PDF, JPEG or PNG of at most 5 MB. `201 {announcement: AdminAnnouncement}`.
- `PUT /admin/announcements/{id}` (changed) `{title?, body?, audience_kind?, attachment?, remove_attachment?}`; with a file, send it as `POST` with `_method=PUT` (multipart). `audience_kind` may change only on a draft (`422 audience_locked` once published). `remove_attachment: true` drops the attachment (the file stays on disk). On a published announcement any change sets `edited_at` (and `edited_by`); a draft is never marked edited. `200 {announcement}`.
- `POST /admin/announcements/{id}/publish` (changed, G2): author or moderator. A published one: `422 already_published`; a hidden draft: `422 announcement_hidden`. `200 {announcement}`.
- `POST …/hide`, `POST …/unhide` (changed): author or moderator; `200 {ok: true, announcement}`. Hide means for every recipient; a recipient cannot hide one for themselves.
- `DELETE /admin/announcements/{id}`: author or moderator; soft delete, `200 {ok: true}`.
- Every action is audited (`announcement.create`, `.update` with `fields`, `.publish`, `.hide`, `.unhide`, `.delete`); the audit never holds the body.

**Notifications follow the announcement (G5, L200).** Each `announcement` notification carries `data.announcement_id` (the app opens that announcement) and the new column `app_notifications.announcement_id` (migration `2026_12_27_700005`, backfilled from `data`).
- **hide** and **delete** withdraw the announcement's notifications for every recipient (soft-deleted: they leave `GET /notifications` and the unread count);
- **unhide** brings back the ones hide withdrew (read marks kept);
- **edit** rewrites their `title` and `body` (withdrawn ones too, so an unhide shows the new text); `read_at` is kept.

**Inbox `GET /announcements` (G4, changed).** The announcements addressed to the caller are found in SQL before paginating, so every page holds 25 rows and `total`/`last_page` are right (before, legacy rows were dropped from the page after it was cut). Legacy rows are matched to the caller first (no new legacy row is written from phase 7, so they are a closed set). Rows add `audience_kind` and `attachment: {name, mime, size} | null` (`has_attachment` stays). Hidden, deleted and unpublished ones are never listed (unchanged).

**One announcement `GET /announcements/{id}` (new, L203.5).** `200` with one inbox item, not wrapped: the same object as a row of `GET /announcements`, `{id, title, body, author, audience_kind, published_at, read, has_attachment, attachment, edited_at}`. Who may read it: its audience while it is published and not hidden (the inbox's own rule, legacy audiences included); its author and holders of `announcements.moderate` in any state (a draft, a hidden one). Anyone else, a deleted announcement and another conference's id get `404 not_found`, never `403`, so a hidden announcement is not confirmed to exist. Reading it does not mark it read (`POST /announcements/{id}/read` still does) and is not audited. *New* (L212.4): the object adds `state` after the inbox item's fields, `draft`, `published` or `hidden` (`hidden` wins over `published`). Its audience only ever gets `published`; its author and holders of `announcements.moderate` get the real state. The app marks an announcement read only when its `state` is `published`. The inbox rows of `GET /announcements` are unchanged.

**Audiences (unchanged, D40), tested in delivery and in the inbox:** `everyone`: every approved user of the conference; `departmentals`: current unit postings in a department (`kind: department`); `pastors`: current district pastorates (pastor or associate); `officers`: current office postings or an officer role.

### `GET /my/forms` (L201, changed)
A form version with no `applies_from` has always applied. The earlier-period bound of L194 ("it ended before the day the form's first version applies from") then does not apply: when any published version of the form has no `applies_from`, an earlier unsent period is bounded by the caller's posting start alone. A version with `applies_from` keeps it as the bound.

### `GET /me` (L204, changed, additive)
- `user.views: string[]`: the views the user may switch between, the same list, built by the same server function, as the dashboard's `context.views` (L198): in order `district`, `zone`, `department`; `["conference"]` for officers; `["delegated"]` for a delegate with none of these. The app shell reads it from `/me` (no `GET /dashboard` just to learn it); the Home keeps reading `context.views`.
- The same `user` object answers `POST /auth/login` and `PATCH /me/preferences`, so they carry `views` too; the minimal profile of a temporary password (D76) has `views: []`.
- Cost: the user's current postings read once (one query); no query per posting or form.

### Settings groups (L204, changed)
`GET /admin/settings` no longer sends the `exports` group: L197 removed its only item (`exports.assembled_forms`). Groups, in order: `organisation`, `calendar`, `money`, `languages`, `dashboard`, `session`, `backups`. Stored values of the removed key stay in the database, unread; no migration.

### A token revoked with its account (L207.1, changed)
- Deactivating an account (`POST /admin/users/{id}/deactivate`) and rejecting a registration (`POST /registrations/{id}/reject`, `POST /treasurer-registrations/{id}/reject`) still delete the account's tokens, and keep each one's sha256 hash (table `revoked_tokens`, kept 180 days).
- A request whose bearer token is such a token answers `401` with the error envelope and code **`account_deactivated`** or **`account_rejected`** (messages `cuc.errors.account_deactivated`, `cuc.errors.account_rejected`, the ones sign-in already uses for its `403`). It counts only while the account is still deactivated or rejected; a reactivated account's old tokens get the plain `401`.
- Every other unauthenticated request keeps the plain `401 unauthenticated` (or `session_expired`) exactly as before: no token, a random or never-issued token, a token ended by a password reset, an IT admin's reset or a sign-out (L205).
- The app, on either code, wipes that person's local data (the queue included), ends the session and says "This account is no longer active" (L207.1).
- Read only when authentication has failed: no extra query on a signed-in request.

### `PUT /submissions/{id}` on a sent report (L209.6, changed)
- A save (`PUT /submissions/{id}`, and a church row of the monthly grid, `PATCH /districts/{id}/churches/{church}/monthly`) on a report that has been sent (`status: submitted`) answers `422` with the error envelope and code **`report_sent`** (message `cuc.errors.report_sent`). Before, it was a bare `422` with an English message and no code. Nothing is written.
- Changes to a sent report go through `POST /submissions/{id}/edits` (its dry run and its edit window, unchanged). That request carries the `base_version` of the report as the person reviewed it, not a version saved earlier in the offline queue. A returned report (`status: returned`) still saves with `PUT`.
- The body is validated first, as before: a malformed body on a sent report is still `422 validation_failed`.
- A queue held against a sent report goes only through "Review and send" (L209.1), the normal edit mode, which sends that `POST /submissions/{id}/edits`; an edit that changes nothing answers `422 no_changes` and clears that queue (L209.2).

### Phase 7 API review fixes (L210.2, L211, changed)
- **Only a report's active blocks count and print (L211.1).** In a `blocks` section the blocks that count are the active ones under the report's stored scope (`_meta.scope`), the rule the metrics and the completeness check already use (`Blocks::activeKeys`): a report sent as `district` counts only its `_district` block, a `per_church` one only its church blocks. Values left in the other mode's blocks add nothing to the compiled report (`…/compiled`, its PDF and both Excel sheets) and no longer print on the report's own paper (`GET /submissions/{id}/paper`, `…/pdf`, `…/xlsx`, `GET /verify/{token}`). The builder's sample preview is unchanged.
- **A save is checked again once the report is locked (L211.2).** When a report was sent while a save waited for it, the save answers `422 report_sent` and writes nothing (no answer, no `answers_version`, no draft edit). This covers `PUT /submissions/{id}`, the church row `PATCH /districts/{id}/churches/{church}/monthly` and a queued save, which all save through the same path.
- **A compiled report leaves out every section meant for one report's own handling (L210.2, L211.6):** sign-off sections (as before); declaration and signature sections, that is a section whose only answers are a `declaration` tick with names or other text beside it (for example "N. CERTIFICATION" with its "I declare that the information above is correct." wording, district_monthly's "DECLARATION AND APPROVAL", development_h's "SIGNATORIES"); and office-use review panels (`review_panel: true`, such as land_q's "FOR CUC OFFICE USE"). The same applies inside `blocks`. A `declaration` field in a section that also holds numbers is dropped on its own and the numbers stay. The compiled note "Compiled from N of M district reports" stays at the top.
- **Matrix totals in the compile:** a report's matrix with no stored `_totals` counts, for each column, the sum of its rows, as a church table already did.
- **Compiled sums are not trimmed again:** `visible_if` is decided on each report before it is summed (unchanged); the summed block of a `blocks` section is no longer trimmed a second time on the sums.
- **`GET /dashboard`, department view, `empty` (L211.3):** `true` only when the caller's units neither own nor receive (Sent to, any section) a readable form.
- **One meaning of "open" (L211.4):** `GET /submissions/roster` and the dashboard's submission status use one rule. A period counts for a subject that has no report for it only when the form is open for the period (L145) and the period does not end before the day the form's first version applies (L201: never, when a published version has no `applies_from`). Before, the dashboard compared the period with the day the form was first published.
- **Admin announcement routes (L211.5):** `POST /admin/announcements/{id}/publish`, `PUT /admin/announcements/{id}`, `POST …/hide`, `POST …/unhide` and `DELETE /admin/announcements/{id}` answer `404 not_found` (was `403`) to a sender without `announcements.moderate` for another author's announcement, as for an id that does not exist (like L203.5).
- **Attachments in any state (L211.8):** `GET /announcements/{id}/attachment` also serves the announcement's author and holders of `announcements.moderate` in any state (draft, hidden), as `GET /announcements/{id}` does. Its audience still gets it while it is published and not hidden; anyone else, and an announcement without a file, `404`.
- **Rate limits (L211.7):** `GET /forms/{key}/periods/{period}/compiled.pdf`, `…/compiled.xlsx` and their `assembled.*` aliases, 10 a minute per user, one count shared by them. The JSON `GET /forms/{key}/periods/{period}/compiled` (L218.3): 30 a minute per user, a count of its own (the zone summary screen loads it whenever a director opens a zone or form). `POST /admin/announcements` and `PUT /admin/announcements/{id}` that carry an `attachment`: 10 a minute per user (the same requests without a file are not counted). Over the limit: `429 too_many_requests` with `Retry-After`, the standard envelope. The counts live in the application cache (database or file cache on shared hosting; no daemon).
- **`GET /reports/church-figures` with no figure source (L211.9):** when `dashboard.figures` names no source for any of the columns, a caller who may see the district (the reports list's district rule, `ReportScope::seesDistricts`) gets `200 {data: [], totals: {<every column>: null}, hidden: []}`, not `403`. A caller who may not see the district still gets `403`. With at least one source configured, the G10 rule above is unchanged.
- **Notifications (L211.10):** `app_notifications` gets the conference global scope like every tenant table. No endpoint changes; the scheduled sweeps already run inside each conference, and the backup reminder's once-a-day check reads across conferences on purpose.
- **No shape change, fewer queries:** `GET /announcements` reads the read marks of the page's rows only; `GET /me` reads the user's postings once for the postings, the received forms and `views`.

### Phase 7 after the real-API check (L213, changed)
- **Lists name a form by its display name (L213.1, additive).** Where an answer lists a form by its paper title, it now also carries `display_name`: the form's `display_name`, else its title (`Form::displayName()`, the value `GET /forms` and `GET /submissions` already send). `title` and `form_title` keep the paper title, unchanged. The paper, its PDF and its Excel keep their own title.
  - `GET /my/forms`: `form.display_name`.
  - `GET /dashboard`: `display_name` beside `form_title` in `period_summaries[]`, in `submission_status` (the conference view's one-form row; on the department, district and zone views the top row, whose `form_title` is the status title, carries the same title) and in `submission_status.by_form[]`; `district_status[].forms[].display_name`; `latest[].form.display_name`.
  - `GET /submissions/roster` across a department's forms: `forms[].display_name` and each entry's `form.display_name`.
  - `GET /search`: `form_display_name` beside `form` (a string there); a search term also matches the display name.
  - `GET /districts/{id}/quarter` items and the structure answers that list blocking reports (`form: {key, title}`, whose `title` is already the display name): `form.display_name` as well.
  - Already there: `GET /forms`, `GET /submissions` and every report object built like it (`form.display_name`), so the sign-off pending list too.
- **A display name lists one form only (L213.1).** The form builder refuses a definition whose `display_name` is already the listing name of another form of the conference: `422 display_name_taken`, `details: {field: "display_name", form_key: "<the other form's key>"}`. A form's listing name is its `display_name`, else its title (`name`); every form counts (draft, published or retired), a soft-deleted one does not. The names are compared with surrounding spaces trimmed, inner runs of spaces read as one and case ignored. A `display_name` that is null, absent or blank is never refused (the form lists under its title). **Changed by L215.1** (see "Phase 7 after the follow-up API review"): the names compared, the both-ways rule and NFC. Where:
  - `PUT /design/forms/{key}/draft`, after the structural checks (the form's own name never counts against it);
  - `POST /design/forms/{key}/submit-review` and `POST /design/forms/{key}/publish`, on the version's definition, so a name another form took after the draft was saved is caught before the owner approves and before it lists;
  - `POST /design/forms/{key}/duplicate` (changed): the copy leaves out the source's `display_name`, so it lists under the new `title` until the builder gives it one (before: copied as it is);
  - `POST /design/forms/import` (changed, both modes): a taken `display_name` in the file is left out of the draft with the warning `{code: "display_name_taken", key: "<the other form's key>"}`, like an unknown unit; the import is not refused.
  - The seeded forms' display names are unique (checked: the 14 forms of `api/database/forms/`; monthly_financial lists under its title).
- **The announcement edit answers the full row (L213.6).** `PUT /admin/announcements/{id}` (JSON or multipart `_method=PUT`) answers `200 {announcement: AdminAnnouncement}`, the same object, key for key, as that announcement's row in `GET /admin/announcements`: `edited_at` set once a published announcement changed (null on a draft), `reads_count`, `author`, `attachment` and the caller's `can`. Publish answers the same object; hide and unhide answer it beside `ok: true`.
- **The Home's server time (L213.5).** `GET /dashboard` keeps its shape and its figures; only its cost changes. A Pest test times it on the test seed for the department, officer, zone and pastor views and fails above a budget (`Phase7HomeSpeedTest`: 2 s of server time per view, the faster of two requests after one per view).

### Phase 7 closing the L213 round (L214.3, changed)
- **The remaining lists name a form by its display name too (additive).** Beside `name` (the paper title, unchanged), a form object now carries `display_name`: the form's `display_name`, else its title (`Form::displayName()`). Where:
  - `GET /form-reviews`: `data[].form` is `{key, name, display_name}`;
  - `Summary`: `display_name` beside `name`. That is `form` in `GET /form-reviews/{versionId}` and in every builder answer that returns a Summary (`GET /design/forms`, `POST /design/forms`, `GET /design/forms/{key}`, duplicate, import);
  - `Request`: `form` is `{key, name, display_name} | null`. That is `GET /form-requests`, `GET /design/requests`, the builder detail's `requests`, `request` in `GET /form-reviews/{versionId}` and every answer that returns one request;
  - `GET /admin/report-index`: `data[].form` is `{key, name, display_name}`;
  - `GET /interventions/{id}/report`: `submission.form` is `{id, key, name, display_name}`;
  - the intervention object (`GET /interventions`, `POST /interventions`, approve, refuse, revoke): `submission.form_display_name` beside `submission.form` (the title);
  - `GET /admin/edit-requests`: `form_display_name` beside `form` (the title).
- **Notification texts name a form by its display name (L214.3).** The in-app notification's `title` and `body`, and the push text, fill the `:form` placeholder with the form's display name, else its title (before: always the title). The lang keys and placeholders do not change. Every type that names a form: `report_submitted`, `report_resubmitted`, `report_returned`, `report_review_requested`, `report_edited`, `report_reopened`, `report_overdue`, `report_reminder` (the daily one and the manual one), `draft.merged`, `sign_off_waiting`, `edit_request_decided`, `intervention_requested`, `delegation_granted`, `form_review_requested`, `form_review_decided`, `form_version_moved`. Notifications already written keep their text. Reason: a message must say which report it means; youth_m and youth_q share one paper title.
- **Unchanged (D9, D30):** the paper (`GET /submissions/{id}/paper`, the compiled report), its PDF and Excel, and the QR verification answer (`verify.form.name`) keep the paper title. `GET /forms/{key}` keeps `form.name`, the paper title the fill screen heads with.

### Phase 7 after the follow-up API review (L215, changed)
- **A display name lists one form only, today and later (L215.1; changes L213.1).** Same routes, same answer (`422 display_name_taken`, `details: {field, form_key}`), a wider check:
  - The name checked is the definition's **listing name**: its `display_name` when it is not blank, else its title (`title.en`). So a definition with no display name whose title equals another form's listing name is refused too (`field: "title"`); with a display name, `field: "display_name"` as before. It must then set a display name of its own.
  - It is compared with every listing name each other form of the conference has or will have: the form's own (`display_name`, else `name`) once it has a published version; the version that governs today; every published version that applies after today (`applies_from`, else the day after it was published); and its version in review. A form that only has a draft (never published, not in review) holds no name yet; it is checked when it is saved, sent for review and published.
  - Names are compared after Unicode NFC normalisation, with surrounding spaces trimmed, inner runs of spaces read as one and case ignored. A soft-deleted form does not count; the form's own versions never count against it.
  - Example: church_monthly's version 2 applies from 2027-01-01 and lists as "Quarterly Church Statistics (President's Office)". Today another form may not take that name, nor version 1's "Monthly Church Statistics (President's Office)".
  - `POST /design/forms/{key}/duplicate`: unchanged (the copy leaves out the display name; its draft is checked on its first save). `POST /design/forms/import`: a taken `display_name` is left out with the warning `{code: "display_name_taken", key}` as before; a file whose title (with no display name left) is another form's listing name is imported with the same warning, and its draft must get a display name before it saves.
  - The seeded forms pass (checked by a test over every published version of the 14 forms; youth_m and youth_q share one paper title and differ by display name).
- **Reporting has a start date (L215.2).** New setting `reporting.starts_on` (group `calendar`, type `date`, `YYYY-MM-DD` or null, default null; rules `nullable`, `date_format:Y-m-d`; applies at once, no `next`). `GET /admin/settings` lists it like every other key; `PUT /admin/settings` takes `{"values": {"reporting.starts_on": "2027-01-01"}}` or `null` to clear. A period whose `ends_on` is before the date is **not expected**:
  - `GET /dashboard`, every view: such a period counts only the reports sent for it (each counts as expected and sent); nothing of it is `missing` or `not_due`. That is `submission_status` (its counts, `by_zone`, `by_form`, `by_department`), `period_summaries[]` (`expected` = `submitted`, `overdue` 0), `district_status[]` (the form is left out for a district that sent nothing) and `districts[]` (`expected` and `overdue` count only the periods expected, plus the reports sent for the others).
  - `GET /submissions/roster` across forms: like a period the form is not open for (L211.4); a subject with no report for it is not listed.
  - `GET /districts/{id}/quarter`: a form with no report for a quarter that is not expected is left out (`total` follows); `missing_months` and each item's `blocked` leave out months that are not expected. `GET /reports/districts`: the rows are unchanged; `summary.missing` is 0 for a month that is not expected.
  - `GET /my/forms` (and `GET /me/summary`'s `reports_due`, read from it): an earlier unsent period is owed only when it ends on or after the later of the caller's posting start (L194) and this date. The current period is listed as before. `include_past` lists are unchanged.
  - The quarterly send gate (`send_gate_monthly_forms`, `422 missing_monthly_reports`): a month that is not expected is not missing.
  - The daily reminders and the overdue run send nothing for such a period; `GET /admin/overview`'s `next_reminder_on` skips it.
  - A report sent for such a period still shows everywhere and counts as expected and sent.
  - Unchanged: the one-form roster `GET /submissions/roster?form=` (it lists every subject of the period, open or not) and `POST /admin/reminders` (an officer's explicit reminder).
  - Null (the default and the demo) keeps every answer as it was. The rule lives in one helper (`App\Support\ReportingStart`).
- **Small changes (L215.4).**
  - `GET /forms/{key}/periods/{period}/compiled` (JSON) is rate limited on its own count (L218.3): `429 too_many_requests` with `Retry-After` past 30 a minute per user. The PDF and Excel keep their 10 a minute between them; a JSON request does not count there, nor a file request here.
  - The backup reminder (`backup_reminder`, daily) notifies each conference's IT admins under their own conference, once a day per conference (before: every IT admin under the first one's conference, once a day overall).
  - `GET /my/forms`: no change in answers; the first-applies rule is read from the form model (`Form::firstAppliesOn()`).

### Phase 7 after the second real-API check (L219, L220, changed)
- **`GET /my/forms` items carry `answers_version` (L220.2, additive).** The report's `answers_version` when the item has a report (`submission_id` set), else `null`. The app's offline store (L219.2) skips a copy it already holds at that version. `include_past=1` items carry it too; nothing else changes.

### Error codes (new in phase 7)
`422 not_compilable` (a church-level period on the compile), `422 display_name_taken` (L213.1), `422 audience_locked`, `422 already_published` (was a bare `422`), `422 announcement_hidden`, `401 account_deactivated` and `401 account_rejected` (a revoked token, L207.1). `422 report_sent` (a save on a sent report: `PUT /submissions/{id}` or a church row `PATCH`, L209.6). Validation failures of the new query values are `422 validation_failed`.

## Phase 6: pastor, associate, zone leader and station director screens (contract, 2026-12-27)

Design: `docs/p6/DESIGN.md` (fixes F1 to F5, Lead decisions L168 to L181). Requirements: D2, D3, D24, D26, D35, D37, D38, D53, D65, D81, D82. **Status: contract, being built.** Every addition below is additive unless it says "changed" or "renamed". Dates are `YYYY-MM-DD` in the conference timezone (D82); times are ISO 8601. Errors use the baseline envelope.

### Rights and scope fixes (F1, F3, F4, L177, L178)
- **F1.** `GET /districts/{id}/quarter` answers `403` unless the district is in the caller's roster for at least one readable district-level quarterly form, on the quarter's start or today (the rule `GET /districts/{id}/overview` already follows: own pastorate, a zone or station the caller leads, `reports.view.all`, a unit that owns, receives or sees the form, or a delegation). Its `forms[]` lists only forms whose roster holds the district. The other district and church routes were checked and already refuse another district: `overview`, `church-grid`, `churches/{church}/monthly` (GET: roster; PATCH: own district only), `church-grid/submit` (own district only), `PUT /districts/{id}` (officers and the IT admin only), `PUT /churches/{id}` (own district, officers, the IT admin), `GET /reports/church-figures` (the report's own view rule).
- **F3.** `GET /churches?district={id}`: with `structure.manage` or `reports.view.all`, any district (unchanged). Anyone else gets `403` for a district they neither pastor (current pastorate), lead (a zone or station they lead holds it today) nor hold a church posting in. Without `district=` the list is unchanged (the caller's pastorate districts).
- **F4 (tests only, no change):** a pastor or associate gets `403` on `POST /backups`, `GET /backups/{id}/download`, `POST /registrations/{user}/approve` and `/reject`; `POST /treasurer-registrations/{user}/approve` and `/reject` refuse a registration that is not a treasurer of their own district's churches (L178).
- **Zone fill rights (L177, D38).** `reports.fill.zone` takes effect only through a current posting to a zone whose `type` is `zone`. A station director (a zone-leader posting to a `station`) fills nothing: no zone-level form in `GET /my/forms`, `403` on `POST /forms/{key}/periods/{period}/draft` for a zone-level form, and no save or send on a station's report. A zone leader of a `zone` keeps filling zone-level forms that are still open for the period (today only the Women's Ministries zone quarters up to Q4 2026, D65, L118). District fill rights still come only from a pastorate posting (D38). A station that still needs a zone-level report gets a delegation from the IT admin (delegations are fill grants).

### `GET /me` (changed, additive)
- `zone_leaderships[]` entries: `{zone: {id, code, name, type}, type}`; `type` is `zone` or `station` (D38), the same value at both places.
- `all_postings[].zone` and `postings[].zone` add `type`.

### `GET /me/summary` (F2, changed)
- `reports_due` counts the reports of the caller's default My Forms list (below) that are not sent: a report sent late is no longer counted as due; a returned report is.
- `submitted_ytd` counts the reports sent this calendar year (conference time) **for the subjects the caller reports for** (their district, the zone they lead, their church), whoever sent them (D24: the district pastor or an associate). Before, it counted only the caller's own sends.

### `GET /my/forms` (changed, L173)
**Default list (changed, L194).** For every form and subject level the caller fills: the current period (the latest started period of the form's cycle) and every earlier period of that cycle **that ended in the last 12 months** (its `ends_on` on or after today, conference time, less 12 months) whose report is **not sent** (no report, a draft or a returned report). A sent report of an earlier period drops out. So the report that may be sent once a period ends is never hidden, whether or not a draft was started. An earlier period is left out when:
- it is waived for the subject (D64);
- it has no report and it ended before the day the form's first version applies from (`applies_from`, else the day after it was published: the form did not exist then);
- it has no report and it ended before the caller's current posting for that subject started (the earliest such posting: a church's treasurer posting or the district's pastorate for a church, the district's pastorate for a district, the zone's leadership for a zone; no bound for a posting with no start, nor for a delegation);
- it has no report and the form is not open for it (L145), or the subject was not listed on its start (L83), as before.

- *changed* (L316.1.4): for a treasury form (`filler: treasury`, the weekly report) the window is the current period and the **4 before it** (not 12 months), and an earlier period with no report is left out when it ended before the church's `treasury_live_from` (no bound while that date is not set). A started report of those 4 periods is still listed whatever the dates (**B21**).
- *new* (L319.2): a treasury form's period of a church whose Sabbath (the period's start for another cycle) falls in an audited period of that church (L310.5) is left out when it has no report: nothing is owed for a closed period. A report already started there stays listed with `closed: "period_audited"`; every other item has `closed: null`. The app shows it as closed, opens it read-only, and counts it in no reminder. `GET /me/summary`'s `reports_due` follows, as it reads this list.

A started report (draft or returned) of a period in the window is listed whatever the posting and version dates. No send rule makes an ended period unsendable (the send gates only delay a send), so none is left out for that. `display_status` stays `overdue` for a draft past its due day and `not_started` for a period with no report; `days_left` is negative once the due day has passed (the app shows such periods red).

`include_past=1` returns the current period and the 4 before it, every status (before: 4 periods in all).

Each item, new keys marked *new*:
```json
{ "form": {"key": "sabbath_school_q", "title": "…", "cycle": "quarterly", "goes_to": "Personal Ministries…"},
  "department": {"key": "personal_ministry_amr_men", "name": "Personal Ministries…"},
  "subject": {"type": "district", "id": 3},
  "period": {"id": 5, "label": "Q3 2026", "due_on": "2026-10-05", "ends_on": "2026-09-30", "cycle": "quarterly"},
  "submission_id": 12, "answers_version": 7, "display_status": "overdue", "completeness_pct": 61.5,
  "submitted_at": null, "is_late": false,
  "days_left": -41, "send_open": true, "send_opens_on": null, "quarter_end": true }
```
- *new* (L220.2) `answers_version`: the report's `answers_version` (the value `GET /submissions/{id}` and the draft save send) when the item has a report; `null` when `submission_id` is null.
- *new* `department`: the form's owning department `{key, name}`; `null` for a form owned by an officer's office (or none): the app shows those under "Officers". `goes_to` is unchanged.
- *new* `subject` (L185): what the report is about, `type` `district`, `church` or `zone`, and that district's, church's or zone's `id`. The app lists the district and church reports in the district view and only the zone-level ones in the zone view.
- *new* `period.ends_on`, `period.cycle`.
- *new* `days_left`: whole days from today to `due_on`, both in the conference timezone (D82); 0 on the due day, negative once overdue. Sent for every item (the app ignores it for a sent report). `display_status` keeps its 3-day `due_soon` for notifications; the colour rule (L173) reads `days_left`.
- *new* `send_open`: may the report be sent today under the send gate of the period's reporting policy (D33): `false` before the period ends where the gate waits for the end, or while monthly reports it waits for are missing. A sent report gives `false`. `send_opens_on`: the first day it may be sent when only the period end holds it, else `null`.
- *new* `quarter_end`: the period ends on the last day of a quarterly period of the conference (every quarterly period, and the monthly period of a quarter's last month). The app shows monthly forms with `quarter_end` under Quarterly too and the Quarterly marker while one of them is not sent.
- Sorting and `meta` unchanged.

### `GET /dashboard` (changed, L169 to L171, L177, L168)
**Query.**
- `period` (a quarterly period id): the **dashboard quarter**, as before. Default: the quarter holding `month`.
- `month=YYYY-MM` (new): the **anchor month**. Default: the current month when `period` is absent or is the current quarter, else the last month of `period`. `422` when malformed.
- `range=month|quarter|ytd` (new, default `ytd`): the window of the KPIs, the submission donut (district and zone views) and `extra`. `range_membership`, `range_baptisms`, `range_tithe`, `range_reports_submitted` (new) override it for one KPI card each. `422` on another value. A card without its own `range_<kpi>` follows `range`; with neither it is `ytd` (L191, confirmed and tested). Each card says the range it used in its `range`.
- `trend_range=4q|8q|year:YYYY` (new, default `4q`): the quarters `trend` draws. `422` on another value.
- `scope`, `zone`, `locale` unchanged.

**Windows.** M is the anchor month and Q the quarterly period holding M's first day. The fiscal year is the one holding M (setting `calendar.fiscal_year_start_month`).
- `month`: M.
- `quarter`: Q.
- `ytd`: the fiscal year's first day to M's last day.

`as_of` is the window's last day, or today when that is earlier. A figure collected only quarterly (membership, baptisms) shows Q for `month` and is marked `source_cycle: "quarterly"` (L169).

**`context`** adds `range`, `month` (`YYYY-MM`), `window {from, to}` (of `range`), `trend_range`, `trend_years` (the years, newest first, with membership or baptisms figures in the view's scope; the trend menu offers them) and `zone.type`. On the zone view `context.zone` is the zone or station the caller leads `{id, code, name, type}` (the first by sort when they lead several); on the conference and department views it is the `zone=` filter as before. `context.zones[]` entries add `type`.

**`kpis` (changed: keys renamed, a fourth card).** Every view sends the four cards in this order:
```json
{ "key": "membership|baptisms|tithe|reports_submitted",
  "label": "Church membership", "label_key": "dashboard.kpi_membership",
  "value": 432, "previous": 410, "unit": "UGX|null", "spark": [400, 405, 410, 420, 425, 432],
  "range": "ytd", "from": "2026-01-01", "to": "2026-11-30", "as_of": "2026-11-15",
  "source_cycle": "quarterly|monthly|null" }
```
- Renamed: `baptisms_ytd` → `baptisms`, `tithe_received_quarter` → `tithe`. Both now follow the range, so the old names would mislead. `label` is English; `label_key` is the app's catalogue key (`dashboard.kpi_membership`, `dashboard.kpi_baptisms`, `dashboard.kpi_tithe`, `dashboard.reports_submitted`; the Officers chip of `by_department` uses `forms.officers_card`); with `locale` other than `en` a saved app translation of `label_key` (namespace `app`) replaces `label`.
- `membership`: for each district in scope, its latest `membership` figure at or before Q, added up (L169: the latest reported figure up to the end of the range). `source_cycle: "quarterly"`.
- `baptisms`: the `baptisms` figure summed over the window's quarterly periods (`month` and `quarter`: Q; `ytd`: every quarterly period starting inside the window). `source_cycle: "quarterly"`.
- `tithe`: tithe received. `quarter`: the `tithe_received` figure of Q. `month`: the monthly detail of M (`tithe_received_m1`, `_m2` or `_m3` by M's place in Q), `source_cycle: "monthly"`; with no monthly figure configured, Q's total and `"quarterly"`. `ytd`: the quarters of the fiscal year before Q in full, plus Q's months up to M (monthly detail; Q in full and `"quarterly"` without it). `unit` is the conference currency.
- `reports_submitted` (new): sent reports (status `submitted`) whose period **ends inside the window**, for the view's subjects: the district-level reports of the districts in scope and, on every view but the district view, the zone-level reports of the zones in scope (the zone view: its zone). Only the forms of the view count (the department view: its unit's forms). `source_cycle: null`, `unit: null`.
- `previous`: the same figure for the window before: the previous month (`month`), the previous quarter (`quarter`), the same span of the previous fiscal year (`ytd`). For `membership` with `ytd`: at the end of the previous fiscal year.
- `spark`: unchanged (the six quarters ending at the dashboard quarter).
- Figures read only sent reports' metrics, as before; per-member giving is never read (D2).

**`trend` (changed, L170).** `[{period_id, label, year, number, membership, baptisms}]`, oldest first, for `trend_range`: `4q` and `8q` the 4 or 8 quarterly periods ending at the dashboard quarter, `year:YYYY` the quarterly periods of that year. Values as before (each quarter's reported sums). `membership_trend` is unchanged.

**`submission_status` (changed, L171).**
- District and zone views: every readable district-level form, and on the zone view also the zone-level forms of the zone; each of its periods (its own cycle) **ending inside the `range` window**. Conference and department views keep the dashboard quarter as before.
- A report counts as sent when its status is `submitted` (`on_time` or `late` by `is_late`). **`missing` now counts only reports past their due date and not sent; `not_due` (new) counts the reports not sent whose due date has not passed** (periods not yet started included). `expected = on_time + late + missing + not_due`. This applies to every view (the conference view's statistics-report status too).
- Adds `range`, `from`, `to` (the window counted). `period_label` stays the dashboard quarter's label.
- `by_form[]` rows add `not_due` and `department {key, name} | null` (null: an officer's form).
- `by_zone[]` rows add `not_due`.
- *new* `by_department[]`: `{key, name, expected, on_time, late, missing, not_due}`, one per department with a counted form, by the departments' sort, then `{key: "officers", name: "Officers"}` for officers' forms last. `name` is translated through `locale` (term `department.<key>`). The key `officers` is reserved.
- No progress bars are implied: the app draws the donut and the chips from these counts.

**District view** (unchanged keys): `tithe_by_church`, `membership_by_church` for the dashboard quarter.

**Zone view (L177), new keys** (also for a station director, `context.zone.type: "station"`):
- `tithe_by_district`: `[{district_id, name, received, remitted}]`, the dashboard quarter, every district of the zone (by name).
- `membership_by_district`: `[{district_id, name, membership, share_pct}]`, each district's latest membership at or before the dashboard quarter.
- `district_status`: one entry per district of the zone, by name:
  ```json
  { "district": {"id": 7, "name": "Makerere"},
    "sent": 3, "missing": 1, "not_due": 2,
    "forms": [{"key": "sabbath_school_q", "title": "Sabbath School…", "department": {"key", "name"} | null,
               "period": {"id": 5, "label": "Q3 2026", "due_on": "2026-10-05"},
               "status": "on_time|late|missing|not_due", "submission_id": 12 | null}] }
  ```
  For each readable district-level form, the **latest period of its cycle that has started and ends inside the `range` window**; a form not open for that period with no report is left out. `status` is `on_time` or `late` for a sent report, `missing` once past due, else `not_due` (drafts and returned reports are not sent). `submission_id` is null when the caller may not open it.
- The zone view keeps `districts`, `tithe_by_zone`, `membership_by_zone`. Nothing on the zone view offers filling.

**`extra` (new, L168), district and zone views only**, over the `range` window:
```json
"extra": {
  "range": "ytd", "from": "2026-01-01", "to": "2026-11-30", "as_of": "2026-11-15",
  "membership_growth": {
    "opening": 410, "closing": 432, "net": 22, "source_cycle": "quarterly",
    "gains":  {"baptism": 12, "profession_of_faith": 3, "letters_in": 6, "adjustments": 1, "total": 22},
    "losses": {"letters_out": 2, "deaths": 1, "apostasy": 0, "missing": 0, "adjustments": 0, "total": 3} },
  "tithe_per_member": {
    "level": "church|district", "unit": "UGX", "source_cycle": "monthly|quarterly",
    "by": [{"id": 31, "name": "Kikoni", "tithe": 1250000, "membership": 120, "per_member": 10416.67}],
    "average": 9800.5 },
  "tithe_ratios": {
    "unit": "UGX", "source_cycle": "monthly|quarterly",
    "received": 5200000, "remitted": 4900000, "remitted_pct": 94.2,
    "target": 6000000, "target_received": 5200000, "target_pct": 86.7 } }
```
- `membership_growth`: `opening` adds up each district's `membership_opening` figure of its first quarter with a report inside the window; `closing` its `membership` figure of its last such quarter; `net = closing − opening`. `gains` and `losses` sum the window's quarters (`month`: Q). `gains.baptism` is the `baptisms` figure (`stats.4a`); departmental baptism figures are never added to it (no double counting). Adjustments are listed apart so that the parts add up to the net.
- `tithe_per_member`: district view one bar per church of the district (`level: "church"`), zone view one per district (`level: "district"`). `tithe` is tithe received in the window (the KPI's rule, read from the church rows or district totals); `membership` the latest membership at or before Q; `per_member = tithe ÷ membership`, rounded to 2 places, null when the membership is 0 or missing. `average` is the scope's total tithe ÷ total membership (null when the membership is 0). Church totals only: no member's giving is read (D2).
- `tithe_ratios`: `received` and `remitted` over the window (the KPI's rule; `tithe_remitted_m1` to `_m3` for monthly detail); `remitted_pct = remitted ÷ received × 100` (1 place, null when received is 0). `target` adds the `tithe_target` figure of each district's quarters inside the window that have a target above 0 (`month`: Q); `target_received` is tithe received in those same quarters; `target_pct = target_received ÷ target × 100`; all three null where no target is set.
- Attendance figures are left out (L168).

**New figure sources (`dashboard.figures`, D81).** The extra cards and the monthly tithe read these, so another conference can point them elsewhere. Each label was checked against `docs/paper-forms/INVENTORY.md`: the `secretary_stats_q` columns match the paper's (#7); the `church_tithe_q` columns are the definition's, because the paper's 14 columns are unheaded (#9, P26 still open).

| Figure | Kind | Read by | CUC source |
|---|---|---|---|
| `membership_opening` | number | extra membership growth | `secretary_stats_q` · `stats.3c` (At Beginning Of Quarter) |
| `gain_profession` | number | extra | `stats.4b` (Profession Of Faith) |
| `gain_letters` | number | extra | `stats.4c` (Letters Received) |
| `gain_adjustments` | number | extra | `stats.4d` (Adjustments, members added) |
| `loss_letters` | number | extra | `stats.5a` (Letters Granted) |
| `loss_deaths` | number | extra | `stats.5b` (Death) |
| `loss_apostasy` | number | extra | `stats.5c` (Apostasies) |
| `loss_missing` | number | extra | `stats.5d` (Missing) |
| `loss_adjustments` | number | extra | `stats.5e` (Adjustments, members dropped) |
| `tithe_received_m1`, `tithe_received_m2`, `tithe_received_m3` | money | KPI tithe and extra, monthly detail | `church_tithe_q` · `tithe.m1_received`, `tithe.m2_received`, `tithe.m3_received` |
| `tithe_remitted_m1`, `tithe_remitted_m2`, `tithe_remitted_m3` | money | extra, monthly detail | `church_tithe_q` · `tithe.m1_remitted`, `tithe.m2_remitted`, `tithe.m3_remitted` |
| `tithe_target` | money | extra | `church_tithe_q` · `tithe.quarterly_target` |

Written for existing databases by data migration `2026_12_27_600001_add_phase6_dashboard_figures.php` (only keys missing from the stored value are added) and by the seeder for new ones. `GET/PUT /admin/settings` offer and validate them like the others.

### `GET /submissions` (changed, L176, L183, L184)
- `district` (changed, L191) takes one district id or a comma list, such as `district=12,15` (`422` when it is not ids separated by commas). Every id must be a district the caller sees: those who see every district (`reports.view.all`, a unit's Seen-by forms with `reports.view.seen_by`, a live conference-wide delegation) may name any; everyone else only their pastorate districts (`reports.view.district`), the districts of their zones (`reports.view.zone`), the districts of their churches (`reports.view.church`) and their delegations' districts and zones. One id outside that answers **`403 forbidden`** for the whole request (as F3 on `GET /churches`), on the list, the grouped tree and the roster; before, it answered an empty list. The roster lists only the named districts.
- New filters: `month=YYYY-MM` (reports whose period **ends** in that month, so a quarter sits under its last month); `department=<unit key>` (forms owned by that department) or `department=officers` (forms owned by an officer's office or by none). `422` when malformed. Every filter combines with the others (`district`, `zone`, `year`, `status`, …).
- `status` (changed, L183) takes one status or a comma list, such as `status=submitted,returned`; each item must be `draft`, `submitted`, `returned`, or, on the roster only, `missing`, `not_due` (new, L194), `on_time`, `late` (`422` otherwise, and `422` for a roster status outside the roster, as before). A report or roster node passes when it matches any item.
- `?year=YYYY` (changed, L183) adds `meta.months` to the paged list: `{"1": n, …, "12": n}`, the reports matching every filter except `month` (and `sort`), over all pages, counted by the month their period **ends**, within the calendar year `year` (changed, L193: the year the period ends, as `month=` filters; before, the period's `year`). With `month`, `year` no longer filters the rows (the month carries its year), so the rows of a month and its `meta.months` count agree. `year` alone (changed, L196) keeps the reports whose period **ends** in that calendar year, on the list, the grouped tree and `GET /submissions/export.xlsx` (before, the period's `year`), so the rows and `meta.months` agree there too: a quarter from November to January is listed under the year it ends. Without `year` there is no `meta.months`. The grouped tree is unchanged.
- Rows add `period.starts_on` and `period.ends_on` (`YYYY-MM-DD`, L183); the app never parses a label.
- Every row (list, grouped tree, roster) adds:
  ```json
  { "edit_window_ends_at": "2026-11-17T09:00:00+03:00",
    "can": {"edit": true, "request_edit": false},
    "edit_request": {"status": "pending|granted|refused", "requested_at": "…", "grant_ends_at": "…|null"} ,
    "sent": {"by": {"id": 4, "name": "J. Pastor"}, "at": "…"},
    "filled_by": [{"id": 4, "name": "J. Pastor"}, {"id": 9, "name": "A. Associate"}] }
  ```
  - `can.edit`: the caller may edit the sent report now (inside the edit window or a live edit grant, D26, D35); it stays true while a grant is live after `edit_window_ends_at` has passed (L184). `can.request_edit`: the window is over, no grant is live and the caller may ask (`POST /submissions/{id}/edit-requests`). Both false for viewers who do not fill the subject.
  - `edit_request`: the report's latest edit request, or null (L184). `status` is `pending`, `granted` or `refused` as stored; a `granted` request whose `grant_ends_at` has passed no longer opens editing (`can.edit` says so). "Edit asked on …" is `status: "pending"` with `requested_at`.
  - `sent`: who sent it last and when (null for drafts). `filled_by`: the people who saved its answers (D24), by name.
  - `department` adds `kind` (`department` or `office`).
- `GET /submissions/{id}` and every full payload add the same `edit_request` and `filled_by` (`contributors` stays), and *new* `church_rows` for forms with church rows (`church_table` or `blocks` sections): `[{church_id, name, status: not_started|in_progress|filled}]` in the report's church order. A church's status follows the rule of "church_monthly row status" below (L174, L186); a church in more than one such section is `filled` when all its rows and blocks are. Only the sections the viewer may see count. The app shows `church_rows` after each save.

### `POST /submissions/{id}/edits` (changed, L182)
- *new* body key `dry_run: true`: the same merge, recalculation, completeness and checks as a real edit, with **nothing saved**: no revision, no change row, no Edited badge, no sign-off cleared, nobody told, no `submission.edit` audit row. The permission and window checks are the same (`403 forbidden`; `422 edit_window_closed` once the window is over and no grant is live). `acknowledged_warnings` is ignored. Answers `200`:
  ```json
  { "missing": ["stats.church_12.4a"],
    "errors": [{"id": "c3", "severity": "error", "message": "…", "code": null, "path": null, "row": null}],
    "warnings": [{"id": "ss-b-total", "severity": "warning", "message": "…", "code": null, "path": null, "row": null},
                 {"id": "zero_not_allowed.stats.church_12.4a", "severity": "warning", "message": "…", "code": "zero_not_allowed", "path": "stats.church_12.4a", "row": "church_12"}],
    "changes": [{"path": "stats.church_12.4a", "old": 3, "new": 4}, {"path": "stats.church_12.6", "old": 104, "new": 105, "derived": true}] }
  ```
  `missing`: the required inputs still empty (the keys an `incomplete_submission` would name), in the sections the caller may see (changed, L193). `errors` and `warnings` (changed, L194): every finding of the checks in the shape of `POST /submissions/{id}/preview` violations, **every key present**: `{id, severity, message, code, path, row}` (`code`, `path` and `row` null where the check names none; `row` as in "Violations: `row` and `path`" below); only findings about the sections the caller may see (L193). `changes`: the named paths whose value differs, then the marks set or lifted, then, when there is one, the values the server derived from them (totals, defaults, `_totals` rows, calculated fields), as the real edit would record them; only in the sections the caller may see. Each derived item carries `derived: true` (new, L194); a typed item has no `derived` key. A value a newly set mark clears is a typed change, not a derived one. A dry run whose changes show members' giving is a read of it and writes one `giving.view` audit entry (context `edit_preview`, D2). *New* (L196) `hidden: {missing, errors, warnings}`: what blocks the edit in sections the caller may not see, as counts; see "Phase 6 review fixes".
- Without `dry_run` the edit is unchanged, except that an error now wins over an unacknowledged warning (as on a send) and the `422 warnings_unacknowledged` details list every such warning (below).

**`422 warnings_unacknowledged` (changed, L182)**, on `POST /submissions/{id}/submit` and on `POST /submissions/{id}/edits`: `details` add `warnings: [{id, message}]`, every warning not in `acknowledged_warnings`, and `warning` (the first one's message). The `message` is unchanged (it names the first warning), for older clients.
```json
{ "error": { "code": "warnings_unacknowledged", "message": "A warning must be acknowledged before you submit: …",
             "details": {"field": "answers", "warning": "…", "warnings": [{"id": "w1", "message": "…"}, {"id": "w2", "message": "…"}]} } }
```

**`POST /submissions/{id}/edits` (changed, L190, L191)**
- *new* `na_flags` (object, optional) with marks **by path** (changed, L193), exactly as on a save (below): a mark changes only where `changed_paths` names `na_flags.<key>`; `na_flags[<key>]` true sets it, false (or absent) lifts it; every other key is ignored and the stored marks stay. A mark set or lifted is a change of its own: it shows in the dry run's `changes` and is recorded as a field change (`GET /submissions/{id}/changes`, the `submission.edit` audit `paths`) with `path` (`field_path`) `na_flags.<key>` and `old`/`new` booleans, in the section of the marked field. A mark set clears the field's value (recorded as a typed change of that field). Completeness at the edit counts the marks after the edit, so lifting the mark of an empty required field answers `422 incomplete_submission` (and the dry run lists it under `missing`).
- `answers` must be present (it may be `{}`); `changed_paths` is required with at least one path (changed, L193; before, `[]` was allowed with `na_flags`): an edit that only sets or lifts marks sends `{"answers": {}, "changed_paths": ["na_flags.a4"], "na_flags": {"a4": true}}`. Marks that equal the stored ones and no differing path is `422 no_changes`, as before.
- *new* `base_version` is checked (L193): see "Phase 6 API fixes", `409 edit_conflict`.
- *new* `warning_notes` (object `{<warning id>: "note"}`, optional, each null or a string of at most 2000 characters, `422 validation_failed` with `details[].field = "warning_notes.<warning id>"` otherwise; warning ids may hold dots), as on `POST /submissions/{id}/submit`: kept with the edit's revision together with the warnings the edit raised (`snapshot.warnings: [{id, message, severity}]`, `snapshot.warning_notes`, only notes for a warning the edit raised, trimmed). The dry run validates and ignores it. The revision snapshot also keeps `na_flags`, `previous_na_flags` and (new, L193) `answers_version`, the version the edit made.

### Not applicable marks (`na_flags`, L190, new column `submissions.na_flags`)
- A field whose definition has `na: true` (docs/form-definition-v2.md) may be marked "not applicable"; a marked field counts as filled. A mark is keyed by the field's key, or inside a `blocks` section by `<section>.<block>.<field>` (that block only; changed, L196: a bare field key for a field inside blocks is ignored and marks no block). On a save and an edit every value of `na_flags` must be `true` or `false` (L196: anything else is `422 validation_failed`, field `na_flags.<key>`). Only `true` marks are kept, only for fields that allow them; a key the definition does not allow is dropped silently (and never recorded as a draft edit), and the stored marks are sorted by key.
- `PUT /submissions/{id}` (changed, L193): a mark is the path `na_flags.<key>`. A mark changes **only** where `changed_paths` names `na_flags.<key>`: `na_flags[<key>]` true sets it, false (or absent) lifts it. Every other key of `na_flags` is ignored, so a stale `{}` or an object from another tab lifts nothing. A save with no `na_flags.<key>` path (and a save with no `changed_paths` at all, an older client's whole document) keeps the stored marks. A mark path counts in the draft conflict check like an answer path (D66): when someone else changed `na_flags.<key>` after `base_version`, the save keeps that mark, writes the rest and answers `409 draft_conflict` with `{path: "na_flags.<key>", theirs: <bool, the stored mark>, mine: <bool, the mark sent>, by, at}`. A mark against a typed value of the same field is a conflict too (L196, "Phase 6 review fixes"). The per-church monthly `PATCH` keeps the marks. Example: `{"answers": {}, "changed_paths": ["na_flags.a4"], "na_flags": {"a4": true}}` marks `a4`; `{"answers": {}, "changed_paths": ["na_flags.a4"], "na_flags": {"a4": false}}` lifts it. `answers` must be present; it may be `{}` when `changed_paths` names at least one path (a save of marks only). A save with no `changed_paths` (the whole document) still needs a non-empty `answers` (`422 validation_failed`, field `answers`), so an empty document never replaces a draft.
- **A marked field has no value (L193).** When a field is marked (on a save or an edit), the server drops its stored value before the recalculation, so totals, checks, metrics, Home figures and the paper never read it. A block-path mark clears the field in that block only (L196: a bare key inside blocks clears nothing). The send also drops a marked field's value (L196).
- Every full payload (`GET /submissions/{id}`, the save, submit and edit responses) adds `na_flags: {"<key>": true}` (`{}` when none), for the sections the caller may see.
- They count wherever completeness is measured: the save's `completeness_pct`, `POST …/preview`, the send (`422 incomplete_submission` no longer names a marked field), the edit and its dry run, a version move (marks the new version does not allow are dropped), and the church statuses of `blocks` sections (`church_rows`).
- Each send's revision keeps the marks (`snapshot.na_flags`), so `GET /submissions/{id}/paper?revision=` prints the marks of that version.
- **Print (D9).** On the paper, PDF and Excel a marked field prints `N/A` where its value would go (the mark wins over a value left in the field). The word is `cuc.print.na`.

### `GET /sign-offs/pending` (new, L175, D3)
Permission `reports.sign_off`. The sent reports (`submitted`) of churches of the caller's current pastorate districts (district pastor or associate, D24) whose form `requires_sign_off`, with no live pastor confirmation (a return clears it and the report leaves the list until it is sent again; an edit clears the confirmation and the report comes back). Oldest first, at most 200.
```json
{ "data": [{ "…list row of GET /submissions…": "…",
             "sign_off": {"treasurer": {"by": "T. Treasurer", "at": "…"}, "pastor": null, "finalised_at": null} }] }
```
A treasurer, or anyone with no pastorate, gets `{"data": []}`. Confirm with `POST /submissions/{id}/sign-off`; return with `POST /submissions/{id}/return {note}` (D3; unchanged).

**Notification `sign_off_waiting`** (new type): when such a report is sent, sent again after a return, or edited after it was sent, the subject district's current pastor and associates (not the sender) get `{type: "sign_off_waiting", data: {submission_id}}`, title ":form waiting for your confirmation", body ":name sent :reference for :subject."

### church_monthly row status (L174, L179)
- **The rule (L174, L186; changed L193).** The cells that count are exactly the ones completeness requires of the row: the **required** columns that are not calculated, **read-only ones included** (before L193 read-only columns did not count) and carry-forward ones included, and not hidden by `visible_if`. `filled` when all of them hold a value (0 allowed), `in_progress` when some do, `not_started` when none do. A table with **no** such required column: the row is `filled` once any writable (non-calculated, non-read-only) cell holds a value, else `not_started`. A block (`blocks` section) counts its required inputs the same way. A stored `needs_correction` status is kept when the statuses are derived on a save or a send (only a church's own row save through `PATCH …/churches/{church}/monthly` recomputes it), and `church_rows` shows it.
- **`church_rows` (changed, L193)** lists the churches of the subject district on the period's start (the same churches the save derives and the send checks); a row in the answers for a church not listed then is left out.
- `PUT /submissions/{id}` on a form with `row_statuses` (CUC: `church_monthly`) records each church row's status by that rule after every save. No "mark filled" step is needed. The per-church `PATCH /districts/{id}/churches/{church}/monthly` records the same status.
- `POST /submissions/{id}/submit` derives the statuses again before it checks them, so `422 rows_unfilled` names only churches with a required cell still empty (message: "Every church needs its figures first …").
- The old church-grid endpoints (`/districts/{id}/church-grid`, `…/church-grid/submit`, `…/churches/{church}/monthly`) stay, so the monthly reports before D70 can still be read; `mark_filled` on the PATCH is still accepted (it checks the row as before) but is no longer needed.

### Phase 6 API fixes (L192, L193, L194, built 2026-12-27)
Design: `docs/p6/DESIGN.md` section 9. Every item is built; the subsections above carry the details where they changed.

**N/A marks by path (L193).** See "Not applicable marks" and `POST /submissions/{id}/edits` above: a mark is the path `na_flags.<key>` in `changed_paths`, `na_flags[<key>]` true sets it and false lifts it, nothing else changes the stored marks, and a marked field has no value. `<key>` is the field key, or `<section>.<block>.<field>` inside a `blocks` section (only that, L196); a mark the definition does not allow is dropped silently.

**`409 edit_conflict` (new, L193).** `POST /submissions/{id}/edits` (real and `dry_run`) with a `base_version` that is not the report's `answers_version` (every full payload carries it) is refused before anything is evaluated:
```json
{ "error": { "code": "edit_conflict", "message": "This report was changed after you opened it. Reload it to see the latest figures, then make your edit again.",
             "details": { "paths": [{"path": "b.b1", "by": {"id": 4, "name": "J. Pastor"}, "at": "2026-11-15T10:00:00+03:00"}],
                          "answers_version": 7, "base_version": 5 } } }
```
`details.paths`: the paths changed after `base_version` (draft saves and earlier edits, mark paths `na_flags.<key>` included), one entry per path with its latest change, sorted by path, only in the sections the caller sees; it may be empty (a change in a section the caller does not see). No values are given: the app reloads the report and the editor makes the edit again. Without `base_version` the edit is not checked (older clients).

**`warning_notes` (changed, L193).** On `POST /submissions/{id}/submit`, `POST /districts/{id}/church-grid/submit` (before: not validated) and `POST /submissions/{id}/edits`: an object `{<warning id>: note}`; each note null or a string of at most 2000 characters. Anything else answers `422 validation_failed` with `details: [{field: "warning_notes.<warning id>", message}]` (`field: "warning_notes"` when the value is not an object). The church-grid send also validates `acknowledged_warnings` (a list of strings). The send and the edit keep only the notes of warnings they raised, trimmed, non-empty (`snapshot.warning_notes`). The paper reads a note only when it is text (an older snapshot with a malformed note prints the warning without it).

**The paper's warnings (L192).** The paper, PDF and Excel print the acknowledged warnings and notes of the version shown: of its latest edit when there is one (an edit that raised no warning prints none), else of its send. `?revision=` shows that revision's. Never late or on time (D53).

**Every `403` uses the error envelope (L193).** Under `/api/` only (L196, as the `404` envelope): any refusal with status 403 (a policy, `abort(403)`, a scope check) answers `{"error": {"code": "forbidden", "message": "<the refusal's message, else the standard one>", "details": null}}`. A more specific code keeps its own (for example `not_a_zone_reporter`, `not_a_recipient`, `not_owner`). For example `GET /districts/{id}/quarter` outside the caller's view (F1), `GET /submissions?district=` outside it, `GET /churches?district=` (F3).

**Giving in an action's answer is audited (L193, D2).** The actions that answer the whole report (`POST /forms/{key}/periods/{period}/draft`, `PUT /submissions/{id}`, submit, `POST …/edits`, `…/sign-off`, `…/return`, `…/received`, `…/review`) write one `giving.view` audit entry (`meta.context`: `draft`, `save`, `submit`, `edit`, `sign_off`, `return`, `received`, `review`) when the report has a giving section the caller may read (D2, D24, D51), as `GET /submissions/{id}` does (`submission.show`, or `offline_store` for the offline store's read with `?for=offline`, L318). An autosave (`save`) writes at most one such entry per user and report in 30 minutes. Reads (`GET /submissions/{id}`, paper, PDF, Excel, history, Preview) still write one entry per request.

**`can.request_edit` (changed, L193).** False while the report has a pending edit request (list rows and full payloads; both come from one rule): true only after the edit window, with no live grant and no pending request, for a caller who fills the subject with `reports.request_edit`.

**`district_status[].forms[].submission_id` (L193).** Null unless the caller may open that report (the `GET /submissions/{id}` view rule), as written above; it was the sent report's id for anyone.

**Roster `not_due` (L194, L171).** `GET /submissions?grouped=1&form=&period=` (roster): a district with no sent report is `missing` only once the form's due day for that period has passed (conference time, L187), else `not_due`. District nodes: `status: "not_due"` and `missing: false` before the due day. Zone nodes and the summary add `not_due` (the districts expected and not sent before the due day); `missing` is 0 before it. `status=not_due` filters the roster like the other roster statuses. "Past due" everywhere (zone status, dashboard `missing`/`not_due`, the roster, reminders, `is_late` at a send, `display_status` `overdue`) means the due day is before the conference's today.

**Violations: `row` and `path` (L194).** The same in `POST /submissions/{id}/preview` (`violations`), the send's and the edit's `422` details and the dry run's `errors`/`warnings`:
- `row` is the **answers key of the row**, never a list position of the app's: on a church table (`church_table`) the row key is `church_<church id>` (for example `"church_12"`; the church's id is the part after `church_`, its name the row's `_church_name` and `church_rows[].name`); on a `matrix` the definition's row key (for example `"adults"`); on a `repeating_table` the row's index in the stored list as a string (`"0"` is the first row; no church). A block check of a `blocks` section gives the block key: `church_<church id>` for a church's block, `_district` for the whole-district block. A finding inside a block's own table gives `<block key>.<row key>` (for example `"church_12.adults"` or `"church_12.0"`). `row` is null for a form-level check and for `<section>-no-churches`.
- `path` (when present) is the answer path of the value: `section.field`, `section.<row key>.column`, prefixed `section.<block key>.` inside blocks. *New* (L193): range violations (`range-min`, `range-max`) now carry `path` too. Form checks, row checks, block checks, `<section>-no-churches` and `<section>-row-incomplete` carry no `path` (the dry run gives null).
- **For the app:** for a church table, `row` (or the first part of a block finding's `row`) is already `church_<id>`, so the lookup `church_<row>` finds nothing and the second lookup, `row` itself, finds it; a `repeating_table` index and a `matrix` row key match no church.

**Smaller fixes.** `calendar.fiscal_year_start_month` takes only 1, 4, 7 or 10 (`422 validation_failed`, field `values.calendar.fiscal_year_start_month`, otherwise); the year-to-date tithe never adds a month before the fiscal year's first day (a value stored before this rule that starts inside a quarter takes only that quarter's months from it). `GET /submissions/export.xlsx` takes `district=` as the list does. `church_rows` and the row rule as in "church_monthly row status" above.

### Phase 6 review fixes (L196, built 2026-12-27)
Design: `docs/p6/DESIGN.md`, "Decisions after the review of the fixes". The subsections above carry the short form.

**Marks inside blocks (L196.3).** Inside a `blocks` section a mark is only `<section>.<block>.<field>` and covers that block alone. A bare field key for a field inside blocks is ignored on a save, an edit, a send, a version move and the paper: it changes nothing, clears no value and is never recorded as a draft edit. A bare key stays valid for a field outside blocks. On `PUT /submissions/{id}` and `POST /submissions/{id}/edits` every value of `na_flags` must be `true` or `false`; anything else (`"yes"`, `1`, `null`) answers `422 validation_failed` with `details: [{field: "na_flags.<key>", message}]`. A `na_flags.<key>` path the definition does not allow is dropped before the conflict check: no draft edit row, no conflict, no change.

**A mark and a typed value on one field are a conflict (L196.5, D66).** With `base_version` on `PUT /submissions/{id}`:
- a save that **sets** a mark (`na_flags.<key>` true) on a field someone else typed into after `base_version`, or
- a save that **types** into a field someone else marked after `base_version` while that mark still stands,

writes nothing of that pair (the stored mark and value stay as they are), writes the rest and answers `409 draft_conflict`. The entry is named by the mark:
```json
{ "error": { "code": "draft_conflict", "message": "Someone else changed the same fields while you were editing. Choose which values to keep.",
             "details": { "answers_version": 9, "paths": [
               { "path": "na_flags.halls", "theirs": true, "mine": false,
                 "value_path": "main.halls", "value": 3,
                 "by": {"id": 4, "name": "J. Pastor"}, "at": "2026-11-15T10:00:00+03:00" } ] } } }
```
- `theirs`, `mine`: the mark (boolean) on each side: `theirs` the stored mark, `mine` the mark this save sent (false when it sent none).
- `value_path`: the answer path of the marked field (`section.field`, or `section.<block>.<inner section>.<field>` inside blocks). `value`: the typed value, from whichever side typed it (the stored value when they typed, the value this save sent when they marked).
- `by`, `at`: who made the other change, and when.
- Entries without `value_path` are unchanged: two values, or two marks, on the same path.

The client re-sends with `base_version` = `details.answers_version` and `resolved_paths`:
- **keep the mark:** `changed_paths: ["na_flags.<key>"]`, `na_flags: {"<key>": true}`; the value is dropped (a marked field has no value);
- **keep the value:** `changed_paths: ["na_flags.<key>", "<value_path>"]`, `na_flags: {"<key>": false}` and the value in `answers`; the mark is lifted and the value written.

**Members' giving in a draft conflict follows D2 (L196.6).** A conflict entry shows giving when its `value_path` (a mark against a value) or its `path` (two values) is in a section with `personal_data: "giving"`. For a caller who may read the report's giving (D2, D24, D51) the entries are shown and one `giving.view` audit entry is written (`meta.context: "draft_conflict"`, `meta.rows`: the number of such entries). For anyone else (a delegate, for example) those values are masked as `"•••"` (`value`, or `theirs` and `mine` for two values) and nothing is audited. A mark's own `true`/`false` is never masked.

**Hidden sections and the edit (L196.8).** `POST /submissions/{id}/edits` with `dry_run: true` adds:
```json
{ "missing": [], "errors": [], "warnings": [], "changes": [{"path": "main.members", "old": 12, "new": 13}],
  "hidden": { "missing": 0, "errors": 0, "warnings": 1 } }
```
- `hidden.missing`: required inputs still empty in sections the caller may not see; `hidden.errors`: errors about such a section; `hidden.warnings`: **new** warnings about such a section. The items themselves stay out of `missing`, `errors` and `warnings` (as since L193). A finding is hidden when any section it is about is one the caller may not see.
- **Carry-over.** A hidden warning whose id the report's latest version already had (the warnings kept by its latest send or edit, `snapshot.warnings`) carries over: it needs no tick from this caller, is not counted in `hidden.warnings`, and the edit keeps its note (`snapshot.warning_notes`). A note the caller sends for a hidden warning is ignored. When the latest send or edit kept no warnings on record (an edit saved before L191), none carries over.
- **The real edit** follows the same rule. Hidden missing inputs and hidden errors refuse as before (`422 incomplete_submission`, `422 check_failed`). Then a new hidden warning refuses the edit, whatever is ticked:
  ```json
  { "error": { "code": "hidden_problems", "message": "This edit would raise problems in parts of the report you cannot see. Someone who can see those parts must make it.",
               "details": { "field": "answers", "hidden": { "missing": 0, "errors": 0, "warnings": 1 } } } }
  ```
  Then the visible warnings need their ticks as before (`422 warnings_unacknowledged`, listing visible warnings only). A caller who sees every section is unaffected. The edit's revision keeps every warning it raised, carried ones included, with their notes.

**`edit_conflict` paths (L196.9).** The edits after `base_version` are found from the revision rows, not from the snapshots: on a sent report only an edit moves `answers_version`, by one, so the edits since the latest send made the latest versions one by one. Edits saved before their snapshot kept the version are now compared correctly (before, they were always listed). An edit from before a return and a new send counts only when `base_version` is older than that send; it is judged by the version its snapshot keeps, and listed when it keeps none.

**Smaller fixes (L196.10).**
- `GET /submissions?year=` alone filters by the year the period ends (list, grouped tree, export), as `meta.months` counts.
- `POST /submissions/{id}/submit` drops a marked field's value before the recalculation and checks, as a save and an edit do, and keeps only the marks the definition allows (`na_flags` and `snapshot.na_flags`).
- `GET /forms/{key}`: each period's `open` (and the started-periods cut) uses the conference's today (L187), never the server's clock.
- The `403` envelope applies only under `/api/`; a web route's `403` keeps Laravel's own answer (as the `404` envelope).

**Index (L196.7).** `audit_logs` gains `audit_logs_read_dedupe_index` on `(user_id, action, subject_type, subject_id, created_at)` for the autosave's 30-minute `giving.view` check (migration `2026_12_27_600003_add_read_dedupe_index_to_audit_logs.php`, `DATABASE_SCHEMA.md`). No change to any answer.

### Error codes (new in phase 6)
`409 edit_conflict {paths, answers_version, base_version}` (L193, above). `422 hidden_problems {field, hidden: {missing, errors, warnings}}` (L196, above). Every 403 is `forbidden` in the envelope unless a more specific code applies. Validation failures of the new query values are `422 validation_failed`.

## Phase 5: form builder, owner requests and approval, retirement, Home statistics (built, 2026-12-26)

Design: `docs/p5/DESIGN.md` (Lead decisions L141 to L165). **Status: built (2026-12-26). B1 to B9 built (2026-12-25): version states and the immutability guard, the P5 validation codes, draft saves on the structural checks with `form_draft_saves` and the keyed diff, submit, withdraw, approve, request changes, the publish gate and `impact`; form requests with their scans, accept and decline (B5); retirement and unretirement with the open and readable lists (B6); the D45 move of open drafts with the offline merge (B7); ticks with an owner request or staged for the owner's approval (B8); duplicate, export and import (B9); the paper preview (B10); Home statistics, their cards, the Home preview and the department dashboard's `home_stats` (B11). Staged `home_stats` apply at the owner's approval, and the review's `home_cards` draws them. Review fixes P5R-01 to P5R-18 built (2026-12-26): see "Phase 5 review fixes". L164 (`giving_marker_removed`) and `department_key` on `GET /forms` built (2026-12-27): see "Phase 5 finish".** Every subsection describes what is built; where the build refined the plan, its "As built (Bn)" note gives the details and wins over the text above it. Each subsection names its build step (B1 to B11, design section 9). Requirements: D2, D4, D19, D24, D27, D41, D43, D45, D51. The definition format is `docs/form-definition-v2.md`; its section 10 lists the new validation codes. Shared test files: `tests/definition-vectors.json` (cases named `p5 …`), `tests/definition-keys.json`, `tests/form-export-vectors.json`.

Errors use the baseline envelope `{error: {code, message, details}}`. Times are ISO 8601 in conference time. A unit is a row of `departments`: a department (`kind: department`) or an officer's office (`kind: office`). `unit_key` is its `key`.

### Who may do what (L141, L142, L147, L155, D19, D27)
- **IT admin** (`forms.design`): every `/design/*` endpoint. Everyone else gets `403 forbidden` there. The IT admin never approves anything.
- **Owner member:** a user who holds `forms.request` and has a current posting to the owning unit (`forms.department_id`, `User::currentUnitIds()`). Today that is the departmental director of the owning department, or the officer of the owning office.
  - Owner members make requests for their unit, see versions of their unit's forms from "in review" on, and approve or ask for changes.
  - Any owner member may approve; there is no second approver (L141).
  - Nobody approves a version they submitted for review (`403 forbidden`).
- **`/form-requests*` and `/form-reviews*`** need `forms.request` (else `403 forbidden`) and membership of the unit concerned (else `403 forbidden`). A request about an existing form from a unit that is not its owner is `403 not_owner` (L155).
- **Settings ticks** (`form_audiences.manage`, the IT admin) change only with an owner request or an owner approval (L147, below).

### Version states (B1, B4)

- A version's `state` is `draft`, `in_review` or `published`.
- A form's `status` is `draft` (never published), `published` or `retired` (B6).
- A form has at most one unpublished version (`draft` or `in_review`).

| From → to | Endpoint | Who | Refused with |
|---|---|---|---|
| (none) → draft | `POST /design/forms`, `…/duplicate`, `/design/forms/import`, `PUT …/draft` on a form with no unpublished version | IT admin | `422 key_taken`, `409 draft_exists` |
| draft → draft | `PUT /design/forms/{key}/draft` | IT admin | `409 draft_in_review`, `422 definition_invalid` (structural only, L143) |
| draft → in_review | `POST /design/forms/{key}/submit-review` | IT admin | `422 no_draft`, `409 draft_in_review`, `422 definition_invalid`, `422 owner_request_required` |
| in_review → draft | `POST /design/forms/{key}/withdraw-review` | IT admin | `422 no_draft`, `409 not_in_review` |
| in_review → draft | `POST /form-reviews/{versionId}/request-changes` | owner member | `409 not_in_review` |
| in_review, approved | `POST /form-reviews/{versionId}/approve` | owner member | `409 not_in_review`, `409 approval_stale` |
| in_review → published | `POST /design/forms/{key}/publish` | IT admin | `409 not_approved`, `409 approval_stale`, `422 definition_invalid`, `422 invalid_applies_from` |

- An approval binds the version's `checksum` (L148). Any later change gives a new checksum, so the version needs a new approval (`409 approval_stale` on publish). A save is refused while the version is in review anyway (`409 draft_in_review`).
- An approval also binds its review round: each submit for review starts a new round, so a version withdrawn (by the IT admin, or with its request by the unit) and sent again unchanged needs a fresh approval (`409 not_approved` on publish). An approval with the current-period choice binds the period that was current when it was given: once another period of the version's cycle has begun, publish is `409 approval_stale` (the owner approves again, seeing the new period's impact).
- Every step on a form's unpublished version (save, submit, withdraw, approve, request changes, publish, discard) locks the form row and checks the version again on the locked row, so two steps at once never both pass (a double click on publish: the second answers `422 no_draft`).
- A published version is never changed or deleted. Any attempt is `409 version_immutable` (D45, L106).
- `DELETE /design/forms/{key}/draft` (existing) also answers `409 draft_in_review` while the version is in review. It stays a soft delete.

### Shared shapes

- **Issue** (every list of definition issues): `{path, code, message, severity, meta?}`.
  - `path` is a JSON-ish path (`sections[2].fields[0].label`) or null.
  - `code` is from `docs/form-definition-v2.md` section 10.
  - `severity` is `error` (blocks review and publish) or `warning` (never blocks; today only `missing_translation`, L154).
  - `meta` is present for `unknown_reference` (`{ref}`), `circular_formula` (`{cycle: [node, …]}`), `missing_translation` (`{locale}`) and `giving_marker_removed` (`{keys: [key, …]}`).
  - The `422 definition_invalid` details list errors only. Clients that read only `{path, code, message}` keep working.
- **Unit:** `{key, name, kind}`. **User:** `{id, name}`.
- **Summary** (`GET /design/forms` rows, and `form` in the answers below): the existing keys (`key, name, display_name` (L214.3), `cycle, subject_level, department, department_key, status, published_version, published_at, draft_version, can_publish`) plus:
  - `status`: now also `retired`;
  - `state`: the builder's badge. `retired` when the form is retired; else `in_review` when its unpublished version is in review; else `draft` when it has an unpublished version; else `published`;
  - `draft_state`: `draft | in_review | null`, the state of the unpublished version;
  - `retired_from`: `YYYY-MM-DD | null`;
  - `open_request_id`: the newest request about this form with status `open`, `building`, `in_review` or `approved`, or null;
  - `approval`: the latest approval of the unpublished version, `{decision, at, by_unit: Unit, current}`, or null. `current` is true when its checksum equals the version's checksum;
  - `can_publish`: now true only when the unpublished version is in review with a current `approved` approval.
- **Version row:** `{version, state, checksum, published_at, applies_from, cycle, subject_level, created_by: User | null, submitted_at, submitted_by: User | null, request_id}`.
- **Approval:** `{id, version, checksum, decision: "approved" | "changes_requested", applies_to_current_period, note, decided_by: User, unit: Unit, decided_at, current}`. Approvals are append-only (B1, M5).
- **Request:** `{id, kind: "new" | "change" | "retire" | "settings", status, unit: Unit, form: {key, name, display_name} | null, title, details, requested_by: User, created_at, decided_by: User | null, decided_at, decision_note, files: [RequestFile], version: {version, state} | null}`.
  - **Status flow:**
    - `open`: made by the owner unit;
    - `building`: accepted by the IT admin;
    - `in_review`: a version linked to it is submitted for review;
    - `approved`: the owner approved that version;
    - `published`: the version is published, or the retirement, unretirement or ticks change it asked for is applied.
  - **Side exits:** `declined` (by the IT admin, with a note) and `withdrawn` (by the owner unit).
  - A request in `declined`, `withdrawn` or `published` is closed: any further action is `409 request_closed`.
  - Changes requested on a linked version, or a withdrawn review, move the request back to `building`.
- **RequestFile:** `{id, name, mime, size, uploaded_by: User, uploaded_at}`. `name` is the uploaded file's name.
- **Impact** (D45, B4): `{first_version, current_period: {id, label, starts_on} | null, next_period: {id, label, starts_on} | null, choices: {next_period: {drafts_moved: 0, drafts_stay, reports_unchanged}, current_period: {drafts_moved, returned_stay, reports_unchanged}}}`.
  - Periods are of the version's own cycle, not the form row's (fixes `appliesTo()`).
  - `first_version` is true when the form has no published version. The version then applies from the start (L159), and both choices give the same result.
  - `drafts_stay` and `drafts_moved` count the open drafts of the current period. `returned_stay` counts its returned reports and `reports_unchanged` its sent reports; neither ever moves (L146).
- **Diff entry** (reviews and audit, B3): `{path, kind: "added" | "removed" | "changed" | "moved", before, after}`.
  - Paths address keyed lists by key, not by position: `sections[b].fields[b2].label.en`, `sections[g].columns[c1].width`, `checks[k1].expr`, `sections[c].fields[c1].options[yes].label`.
  - Lists without keys are addressed by index: `pages[0]`, `sections[n].entries[1]`.
  - `before` and `after` are the JSON values at that path (null for added or removed). For `moved` they are the old and new positions.
- **Audiences:** the existing `GET /admin/forms/{key}/audiences` payload `{owner, recipients, viewers}`.
- **HomeStat** (D41, B11): `{id, field_key, kind: "kpi" | "line" | "bars_zone" | "bars_district" | "donut", label: {en, lg?}, total: "sum" | "average" | "latest", sort, active}`. `field_key` is a metric key, `<section>.<field>` or `<section>.<column>`.
- **HomeCard:** `{id, form_key, field_key, kind, label, total, value, previous, period: {id, label} | null, unit, series: [{label, value}], by: [{name, value}], sample}`.
  - `label` is text in the caller's language.
  - `unit` is the conference currency code for a `currency` figure, else null.
  - `sample` is true only in a builder preview without real data.

### Builder (`forms.design`; B1, B3, B4, B6, B9, B10, B11)

**`GET /design/forms`** → `{data: [Summary]}`.

**`POST /design/forms`** `{key, title, title_lg?, cycle, subject_level, owner_department?, due_offset_days?, template?, request_id?}` → `201` with the detail below.
- `key` must be free in the conference, soft-deleted forms included: `422 key_taken` (before: an unscoped `unique` rule). A key that is not `[a-z0-9_]{1,64}` is `422 validation_failed`.
- `request_id`: a `new` request with status `open` or `building`. The form's owner becomes the request's unit, and the request moves to `building`. Another kind, a closed request or one of another conference is `422 owner_request_required`.

**`GET /design/forms/{key}`** → the existing detail (`Summary` plus `published`, `draft`, `applies_to`), plus:
- `draft` adds `state`, `checksum`, `submitted_at`, `submitted_by`, `request_id` and `staged_settings: {audiences?, home_stats?} | null`. Staged settings come from an imported file or from ticks staged for the owner's approval (L147); they apply when the owner approves the version;
- `versions: [Version row]`, newest first;
- `approvals: [Approval]`, newest first, every version;
- `retired: {from, at, by: User, request_id} | null`;
- `home_stats: [HomeStat]`;
- `audiences: Audiences`;
- `requests: [Request]`: the requests about this form, newest first.

**`PUT /design/forms/{key}/draft`** `{definition}` → `{version, state: "draft", checksum, saved_at, issues: [Issue]}`.
- The document is upgraded to v2 and saved when it passes the **structural** checks (L143); otherwise `422 definition_invalid`.
- `issues` lists everything the strict, review and warning checks find, so a half-built draft can be saved. The review checks include `giving_marker_removed` (L164, under submit-review).
- `409 draft_in_review` while the version is in review.
- Each save first appends the definition it replaces to `form_draft_saves` (M6). It writes `form.draft.save` with the changed paths (audit below).

**`POST /design/forms/{key}/duplicate`** `{key, title, title_lg?, from_version?, owner_unit_key?}` → `201 {form: Summary}`.
- Copies one version's definition into a new form, as version 1 in `draft`. `from_version` defaults to the version that governs today, else the newest.
- `definition.key`, `title` and `owner_department` are rewritten. The owner defaults to the source's (L150).
- Ticks and Home statistics are not copied (L150).
- Errors: `422 key_taken`; `404 not_found` (unknown `from_version`); `422 validation_failed` (unknown `owner_unit_key`).

**`POST /design/forms/{key}/submit-review`** `{note?, request_id?}` → `{version, state: "in_review", checksum, submitted_at}`.
- Runs the strict and the review checks (`missing_owner`, `unknown_owner`, `giving_marker_removed`). Any error is `422 definition_invalid`, with the issues in `details`.
- **`giving_marker_removed` (L164, D2; built 2026-12-27).** The draft is compared with every published version of the form. A top-level section of the draft without `personal_data: "giving"` is refused when it keeps the key of a section that had the marker in a published version, or the key of a field, item or table row of such a section (inner block sections included; field keys are form-wide). A table's rows and columns belong to its section, so they follow the section key.
  - One issue per refused section: `{path: "sections[i].personal_data", code: "giving_marker_removed", message, severity: "error", meta: {keys: [the kept keys, the section key first]}}`, where `i` is the section's index in the draft.
  - Removing those elements, or the whole section, is allowed, and so is moving a field into another section with the marker.
  - The same issue comes back in the save's `issues` and in the issues of an import `mode=draft_of`. Publish refuses it too (below), and FormSeeder refuses such a file.
- `request_id` (optional) links a request of the form's owner unit, of kind `new` or `change` and status `open` or `building`; the request moves to `in_review`. Any other request is `422 owner_request_required`.
- The first version of a new form (no published version) needs a linked `new` request, on the form or given here (L142). Otherwise `422 owner_request_required`.
- The linked request, given here or already on the version, must be of the form's owner unit (D4). The owner of a form never published follows its draft's `owner_department`, so a requested form whose draft names another unit is `422 owner_request_required` (the requesting unit's request no longer carries it; nothing changes).
- Errors: `422 no_draft`; `409 draft_in_review` when the version is already in review.
- The owner members get the in-app notification `form_review_requested` `{form_key, version_id}`.

**`POST /design/forms/{key}/withdraw-review`** → `{version, state: "draft"}`.
- Errors: `422 no_draft`, `409 not_in_review`.
- A linked request moves back to `building`.

**`GET /design/forms/{key}/impact?version=`** → `Impact`.
- `version` defaults to the unpublished version.
- Errors: `422 no_draft` when there is none; `404 not_found` for an unknown version.

**`POST /design/forms/{key}/publish`** (no body; *changed* in phase 9, L265.1: `{approval?}` when the due rule changes) → `{version, applies_from, applies_to: {id, label, starts_on} | null, applies_to_current_period, moved_drafts}`.
- **Gate:** the version must be in review, with a latest approval `approved` given in the current review round whose checksum equals the version's. Otherwise `409 not_approved` (no approval, changes requested, or an approval of an earlier round on the same checksum) or `409 approval_stale` (approved, then changed: checked before the round; or approved with the current-period choice while another period was current).
- **`applies_from` comes from the draft definition (L152), never from the request.** The request has no body, and a body is ignored. A definition `applies_from` earlier than the current period's start is `422 invalid_applies_from`.
- **When the version applies:**
  - the first version of a form applies from the start (L159);
  - for a later version the approval's `applies_to_current_period` decides (D45; only the owner sets it):
    - false (the default): from the first period of the version's cycle that starts after today, or from the definition's `applies_from` when that is later;
    - true: from the current period, and the open drafts of the current period move to the new version (B7, counted in `moved_drafts`).
- `applies_to` is the first period the version governs (null when that period is not generated yet).
- The strict and review checks run again (`422 definition_invalid`), `giving_marker_removed` included: a version sent for review before that check existed is refused at publish, approval or not, and stays in review.
- A linked request moves to `published`. Staged settings were already applied at approval.

**`POST /design/forms/{key}/retire`** `{request_id, from_period_id?}` → `{status: "retired", retired_from}` (B6, L145).
- `request_id` must name a `retire` request of the form's owner unit with status `open`, `building` or `approved`; otherwise `422 owner_request_required`. The request moves to `published`.
- `from_period_id` is a period of the form's cycle that has not ended. It defaults to the next period's start. An earlier or unknown period is `422 invalid_period`.
- Errors: `409 not_published` (never published), `409 already_retired`.

**`POST /design/forms/{key}/unretire`** `{request_id}` → `{status: "published", retired_from: null}`.
- The request must be of kind `retire` or `change`, from the owner unit, with status `open`, `building` or `approved`; otherwise `422 owner_request_required`.
- Error: `409 not_retired`.

**`GET /design/forms/{key}/export?version=`** → the file `<key>.v<n>.cucform.json`, as `application/json` with `Content-Disposition: attachment`.
- `version` defaults to the newest version (the unpublished one when there is one).
- The format is below. Error: `404 not_found` for an unknown version.

**`POST /design/forms/import`** multipart `{file, mode: "new" | "draft_of", key?}` → `201 {form: Summary, issues: [Issue], warnings: [{code, key?, field_key?}]}`. The checks are below. An import never publishes.

**`POST /design/forms/{key}/paper-preview`** `{definition?, answers?, locale?}` → `{paper}` (B10, L151).
- `paper` is the paper model of `GET /submissions/{id}/paper`. It is drawn from `definition` (default: the unpublished version, else the current one) and `answers` (default `{}`).
- It carries `sample: true` at the top level, `submission: {id: null, status: "sample", revision: null, latest_revision: null}`, null `footer.reference_no`, `footer.version` and `footer.verify`, `qr: null` and `warnings: []`. The app draws a "Sample" mark.
- `definition` must pass the structural checks (`422 definition_invalid`). `locale` is an enabled language (default English). The body is at most 1 MB.
- Nothing is stored and nothing is audited: the answers are typed sample figures, never a report.
- **As built (B10):**
  - `form.version` is the version the default definition comes from (the unpublished one, else the current one; `422 no_draft` when the form has neither), also when `definition` is sent. `definition.key` is set to the form's key before the checks.
  - The answers are recalculated with the definition's formulas (as a save does); answers the engine cannot read are drawn as they are, never a 500. The L11 overlay of the form applies.
  - Label tokens (`{m}`, `{y}`, `{qs}` …) and the title block's period are those of the current period of the definition's cycle (the form's cycle when the definition has none). The subject, `meta.submitted_by`, `submitted_at` and `received_at` are empty, and every `sign_off` entry has `name: null`, `at: null` (the lines print dotted).
  - The body over 1 MB is `422 validation_failed`, as is a `locale` that is not an enabled language.

**`POST /design/forms/{key}/home-preview`** `{stats: [HomeStat without id]}` → `{cards: [HomeCard]}`.
- The checks are those of the PUT below. Nothing is stored.
- Cards always draw the sample series with `sample: true` (review fix P5R-01): the IT admin never reads report figures outside an audited intervention (D19, RBAC_MATRIX). The real metrics are drawn only for the owner unit: `GET /form-reviews/{versionId}` `home_cards` and `GET /dashboard` `home_stats`.

**`PUT /design/forms/{key}/home-stats`** `{stats: [{field_key, kind, label: {en, lg?}, total, sort?, active?}]}` (at most 20) → `{stats: [HomeStat]}` (B11, L149).
- The list replaces the form's Home statistics. Rows left out are soft-deleted; kept rows (matched by `field_key` and `kind`) keep their `id`.
- **Checks:**
  - each `field_key` must be a metric key of the unpublished version or of any published version: `422 unknown_field`;
  - a field in a section with `personal_data: "giving"`: `422 giving_not_allowed` (D2);
  - a table column without `"total": "sum"`: `422 no_total_row`;
  - `details: {index, field_key}` names the first refused row; other shape errors are `422 validation_failed`.
- Audited as `form.home_stats.update` with before and after.
- **As built (B11):**
  - Both endpoints take the same rows; `home-preview` also takes `locale` (an enabled language, default English) for the cards' labels.
  - A row: `label.en` required, `label.lg` optional, each at most 120 characters (`lg` empty is dropped); `sort` 0 to 65535, default its place in the list (1, 2, …); `active` default true. The same `field_key` with the same `kind` twice is `422 validation_failed` with `details: {index, field_key}`; the same field with another kind is allowed.
  - A field is known when the unpublished version or any published version has it; it is a giving field when it sits in a giving section in any of them. A metric key of a field that is not a number is `unknown_field`.
  - `{stats: []}` removes every statistic. The answer lists every statistic, inactive ones too, by `sort`. The audit's `before` and `after` are such lists.
  - Saving is allowed whatever the version's state (the statistics are outside the version).

**`GET /design/requests?status=&kind=`** → `{data: [Request]}`: every request of the conference, newest first.

**`POST /design/requests/{id}/accept`** → `{request}`: `open` → `building`. From any other status: `409 request_closed`.

**`POST /design/requests/{id}/decline`** `{note}` (required, at most 2000 characters) → `{request}`.
- `open` or `building` → `declined`; from any other status: `409 request_closed`.
- The requesting unit's members get `form_request_decided`.

Unchanged: `GET /design/templates`, `POST /design/formula/test`.

### Requests (`forms.request`; B5, D4, L155)

**`GET /form-requests`** → `{data: [Request]}`: the requests of the caller's current units, newest first.

**`POST /form-requests`** `{kind, unit_key, form_key?, title, details}` → `201 {request}`.
- `unit_key` must be one of the caller's current units, else `403 forbidden`.
- `kind: new`: `form_key` must be absent.
- `change`, `retire`, `settings`: `form_key` is required (`422 validation_failed`) and must be a form of the conference (`422 unknown_form`). `unit_key` must be its owner (`403 not_owner`, L155).
- `title` (at most 200 characters) and `details` (at most 5000) are required.
- The IT admins get `form_request_made` `{request_id}`.

**`POST /form-requests/{id}/files`** multipart `file` → `201 {file: RequestFile}`.
- JPEG, PNG or PDF, at most 5 MB (the attachment limit): else `422 validation_failed`.
- At most 10 files a request: `422 too_many_files`. Removed files stay on disk, so a request stores at most 20 copies, removed ones included: the 21st upload is `422 too_many_files` too.
- The stored copy's extension comes from the checked content type (`jpg`, `png`, `pdf`), never from the uploaded name; `name` stays as uploaded.
- At most 20 uploads a minute per user, whatever their outcome: then `429`.
- Stored privately, with its SHA-256 checksum.
- Only members of the request's unit, while the request is `open` or `building`: else `403 forbidden` or `409 request_closed`.

**`GET /form-requests/{id}/files/{file}`** → the file stream.
- Allowed for members of the request's unit and for `forms.design`; others get `403 forbidden`.
- Unknown file: `404 not_found`.

**`DELETE /form-requests/{id}/files/{file}`** → `{ok: true}`.
- A soft delete, only while the request is `open` (else `409 request_closed`), by members of the request's unit.

**`POST /form-requests/{id}/withdraw`** → `{request}`.
- `open`, `building`, `in_review` or `approved` → `withdrawn`. A linked version in review goes back to `draft` (audited as `form.review.withdraw` with `request_id`).
- From any other status: `409 request_closed`.
- A withdrawn or declined request no longer carries its version: a first version then needs another `new` request to be submitted (`422 owner_request_required`).

**As built (B5):**
- Order of the refusals: `404 not_found` (unknown request or file), `403 forbidden` (not a member of the request's unit), `409 request_closed`, `422 validation_failed`, `422 too_many_files`.
- A "member of the unit" holds `forms.request`, is no IT admin or system owner, and has a current unit posting there (the owner-member rule of L141, applied to the requesting unit).
- `name` is the uploaded file name without its path or control characters, at most 255 characters. A removed file is soft-deleted; its stored copy is kept (nothing is deleted).
- `accept` and `decline` set `decided_by` and `decided_at`; only `decline` sets `decision_note` and tells the unit (`form_request_decided`, to every current member of the unit).
- Audit `meta`: `form_request.create` adds `kind`, `unit` and `form` (keys); `form_request.decline` adds `note`.

### Reviews (`forms.request` plus owner membership; B4, L141, L148)

**`GET /form-reviews`** → `{data: [{version_id, form: {key, name, display_name}, version, state, checksum, submitted_at, submitted_by: User, request: {id, kind, title} | null, approval: Approval | null}]}`: the versions in review of forms the caller's units own, oldest first.

**`GET /form-reviews/{versionId}`** → `{form: Summary, version: Version row, definition, previous_definition, diff: [Diff entry], impact: Impact, audiences: Audiences, staged_settings, home_stats: [HomeStat], home_cards: [HomeCard], request: Request | null, approvals: [Approval]}`.
- The owner sees a version from "in review" on (L148). A version never submitted for review is `404 not_found`. A version of a form the caller's units do not own is `403 forbidden`.
- Back in draft (changes requested, or withdrawn), `definition` and `diff` are the version as it was last submitted for review, never the one the IT admin is rebuilding; `version.state` is `draft`. A version back in draft whose submitted definition is not kept (sent back before this change) is `404 not_found`.

**`POST /form-reviews/{versionId}/paper-preview`** `{answers?, locale?}` → `{paper}` (design section 4.3; review fix P5R-07).
- The paper model of the definition the review shows (above), with the sample answers of the test-fill, exactly as the builder's `paper-preview` draws it (`sample: true`, no reference, no verify code, no QR code; the answers recalculated). A `definition` in the body is ignored: the owner previews the version, never a client's copy.
- The refusals of `GET /form-reviews/{versionId}` (`403 forbidden`, `404 not_found`), then a body over 1 MB or a `locale` that is not an enabled language: `422 validation_failed`.
- Nothing is stored and nothing is audited.
- `previous_definition` is the version that governs today. It is null for a new form, whose `diff` is `[]`.

**`POST /form-reviews/{versionId}/approve`** `{checksum, applies_to_current_period, note?}` → `201 {approval}`.
- `checksum` must equal the version's current checksum: else `409 approval_stale`.
- `applies_to_current_period` is a required boolean: the D45 choice (off by default in the app).
- Refused with `403 forbidden` for the IT admin, for the user who submitted the version, and for anyone who is not an owner member. `409 not_in_review`.
- **Effects:**
  - the version stays `in_review`, now with a current approval;
  - a linked request moves to `approved`;
  - staged settings are applied, audited as `form_audiences.update` / `form.home_stats.update` with `approval_id`;
  - the IT admins get `form_review_decided`.

**`POST /form-reviews/{versionId}/request-changes`** `{note}` (required) → `201 {approval}` with `decision: "changes_requested"`.
- The version goes back to `draft`, and a linked request moves to `building`.
- The refusals are those of approve, without the checksum check.
- The IT admins get `form_review_decided`.

### Ticks: `PUT /admin/forms/{key}/audiences` (changed; B8, D27, L147)
- **The body adds `request_id` or `stage`.** Exactly one is needed, else `422 owner_request_required`.
  - `request_id`: a request of the form's owner unit, of kind `settings` or `change`, with status `open`, `building` or `approved`. The change applies at once; a `settings` request moves to `published`.
  - `stage: true`: the change is kept on the form's unpublished version (`staged_settings.audiences`), shown in the review, and applied when the owner approves that version. With no unpublished version: `422 no_draft`.
- The server always adds the owner and the recipients as viewers, so leaving them out cannot untick them.
- `section_key` is checked against the sections of the current version and of the unpublished version, so a new form can take section ticks.
- The answer and `GET` are unchanged, plus `staged: {recipients, viewers} | null`.
- Audited as `form_audiences.update` with before, after and `request_id` (or `staged: true`).
- Ticks never give anyone giving by name (D2): sections with `personal_data: "giving"` stay cut for everyone outside D2, whatever is ticked.

**As built (B8):**
- **Error order:** the row shapes (`422 validation_failed`); exactly one of `request_id` and `stage` (`422 owner_request_required`); with `stage`, `422 no_draft` and `409 draft_in_review` (the owner reviews what is staged, so staged ticks cannot change while the version is in review; withdraw the review first); an unknown `unit_key` or `section_key`, or a `zone_leaders` row in `recipients` (`422 validation_failed`, field `unit_key`, `section_key` or `audience`); with `request_id`, a request that is unknown, of another form (`form_id`) or unit, of another kind or closed (`422 owner_request_required`).
- **Stored rows:** the owner unit (whole form) and every recipient row are stored as viewer rows, so `GET` lists them under `viewers`.
- **`staged`** has the shape of the live lists, `{recipients: [Row], viewers: [Row]}` with `Row = {unit_key, unit, audience, section_key}`, owner and recipients already added. Staging again replaces the staged ticks; other staged settings (`home_stats`) are kept. `GET /design/forms/{key}` (`draft.staged_settings.audiences`), `GET /form-reviews/{versionId}` (`staged_settings.audiences`, `audiences.staged`) show the same.
- **At approval** (not at publish), the staged ticks replace the live ones; units or sections that no longer exist are dropped then. The staged copy stays on the version.
- **Requests:** a `settings` request moves to `published` with the change (audited as `form_request.status` with `cause: "form_audiences.update"`; `form_audiences.update` carries `request_id`). A `change` request keeps its status: it goes on to a version.
- **Audit `form_audiences.update`:** with a request `{before, after, request_id}`, where before and after are the `GET` payload; when staging `{before, after: <staged>, staged: true, version}`; at approval `{before, after, approval_id}`, the actor being the owner member who approved.
- **What a ticked unit receives:** section ticks cut the submission payload, the paper model, the PDF, the Excel export, the preview and the attachments alike (`SectionVisibility`). A newly ticked unit opens the reports already sent; an unticked unit gets `403`.

### Retired forms on other endpoints (B6, L145)
- **Open for a period** (published, or retired with the period starting before `retired_from`): `GET /forms` (the fillable lists), `GET /my/forms`, the reminder and overdue runs, and `POST /admin/reminders`.
- **Readable** (published or retired): `GET /forms/{key}` (adds `status` and `retired_from`), every report read and export, `GET /dashboard`, recipient lists, `GET /admin/overview`, reporting policies and district reports.
- `POST /forms/{key}/periods/{period}/draft`: a new draft for a period the form is not open for is `422 form_retired`. An existing draft can still be saved, synced offline and sent (D45).
- Nothing is deleted.

**As built (B6):**
- `GET /forms` lists the forms open today (published, or retired from a later date). `?include_retired=1` lists every readable form instead, for lists of old reports (the Reports filters and the request form should pass it). Each row adds `status` and `retired_from`, and `department_key` (built 2026-12-27): the key of the owning unit (`departments.key`, as in `unit_key`), or null when the form has no owner, beside the existing `department` name. `?grouped=1` rows carry the same keys.
- `GET /my/forms`, the district quarter page (`GET /districts/{id}/quarter`) and the "reports due" tile of `GET /me/summary` read the readable forms, then offer a period only when the form is open for it or a report of it was already started (so a draft started before the retirement can be finished, D45).
- `POST /admin/reminders` for a period the form is not open for: `422 form_retired`. The admin overview's `next_reminder_on` skips such periods; its `forms.published` counts readable forms.
- `retire` and `unretire` move the request to `published` (audited in `form.retire` / `form.unretire` with `request_id`). The request must be about this form (`form_id`). `unretire` clears `retired_from`, `retired_at`, `retired_by` and `retire_request_id`; the audit keeps the old values.
- `from_period_id` default: the next period of the form's cycle; when it is not generated yet, the day after the current period ends.
- Error order: `409 not_published` (never published), `409 already_retired`, `422 owner_request_required`, `422 invalid_period`.
- A structure move that re-homes a draft (StructureDrafts) is not a new report and is not refused.

### Moving open drafts to a new version (B7, D45, L146)
- When a publish applies to the current period, every open draft of that period moves to the new version.
  - Answers are copied by key.
  - The old answers are kept in a revision of kind `version_move`, listed by `GET /submissions/{id}/revisions`. Answers to removed fields also stay in the stored answers, unread.
- The submission payload adds:
  - `form_version`: the number of the version the report is on;
  - `version_moved: {from_version, to_version, new_fields: [path], at} | null`. `answers._meta.new_fields` holds the same paths for the fill screen's highlight.
- The fillers get `form_version_moved` `{submission_id, from_version, to_version}`.
- `PUT /submissions/{id}` adds an optional `form_version`. A save made against the old version (offline) is merged by key into the moved draft. It is never refused because the form changed.
- Returned and sent reports never move.

**As built (B7):**
- **Which drafts move:** status `draft`, in the current period of the new version's cycle, on another version of the same subject level, and only when the version governs that period (a definition `applies_from` after the period's start moves nothing). `impact.choices.current_period.drafts_moved` counts exactly these, so it equals `moved_drafts`.
- **Copy by key:** a scalar field by its key wherever its section now is (field keys are form-wide); a matrix row by row key, a church-table row by its church row key (with `_church_id` and `_church_name`), a repeating-table row by position, each cell by column key; a `blocks` section block by block by the same rules. Totals are recalculated. A section whose layout family changes (table, list, blocks, fields) starts empty.
- **Removed answers:** kept in the stored answers under `answers._meta.removed["<from_version>"]` as `{"<old path>": value}` (paths such as `a.a3`, `m.r2`, `m.r1.y`, `rt.0.amt`, `church.church_7.inner.f`). No read returns them: the submission payload, the preview and every export strip `_meta.removed`. Later saves keep them.
- **The revision copy:** a revision with `action: "version_move"` (listed by `GET /submissions/{id}/revisions`; it is not a sent version, so it has no verify token and no `?revision=` paper). Its snapshot holds the whole report as it was (`answers`, `status: "draft"`, `form_version_id`, `form_version`, `to_version`, `removed: [path]`, `removed_giving: [path]`).
- **D2:** an answer of a section with `personal_data: "giving"` is never copied into a section that is not one, and the removed answers of a giving section are kept in the revision copy only (`removed_giving`), never in `_meta.removed`.
- **The payload:** `form_version` and `version_moved` are on the submission detail (with answers). `version_moved.new_fields` and `answers._meta.new_fields` list `section` for a new table or blocks section, `section.field` for a new field, `section.column` for a new column and `section.row` for a new matrix row; inside a blocks section `section.<inner path>`. `answers._meta.version_moved = {from_version, to_version, at}` is server-owned. `answers_version` goes up by one at the move.
- **The fillers:** the subject's reporters (as for a returned report) and everyone who edited the shared draft get `form_version_moved` `{submission_id, from_version, to_version}`; the text names the form, subject and period, never a figure.
- **The offline merge** (`form_version` is a published version other than the draft's): the client's answers are cleaned against that version, re-keyed as above, and saved against the current one.
  - With `changed_paths`: each path is re-keyed (`b.b1` becomes `c.b1` when row `b1` moved to section `c`); a path of a removed field is dropped from the save, and the client's value for it goes to `_meta.removed["<that version>"]`. The conflict rules of `base_version` apply as before.
  - Without `changed_paths`: the document is merged leaf by leaf (a repeating table counts as one leaf), so the fields the new version added keep what is stored.
  - An unknown `form_version`, or the draft's own, is a normal save.
  - **Giving (D2, D45; review fix P5R-02):** a giving answer the save sends (a changed path, or any for a save without `changed_paths`) that the version on now has no giving place for (the field was removed, or moved out of a giving section) is never written to the answers, not even `_meta.removed`. It is kept in a revision with `action: "offline_merge"`, written before the merge: the snapshot holds the client's answers as the old version keeps them (`answers`, `status: "draft"`, `form_version_id`, `form_version`, `to_version`, `removed: [path]`, `removed_giving: [path]`). Like `version_move`, it is not a sent version (no verify token, no paper). Audited `submission.offline_merge` `{from_version, to_version, kept_copy_revision_id, removed_giving}` (paths only, never a value), the actor being the filler.
- Audit `submission.version_move` meta is exactly `{from_version, to_version, kept_copy_revision_id, new_fields}`; the actor is the IT admin who published. `form.publish` carries `moved_drafts`.

### Dashboard (B11, D41)
`GET /dashboard` adds `home_stats: [HomeCard]` when `role_view` is `department`: the active Home statistics of the forms owned by the caller's units, in `sort` order. The key is absent for other views.
- **Kinds:**
  - `kpi`: `value` is the current period's figure and `previous` the previous period's;
  - `line`: `series`, one point per period of the current fiscal year up to now;
  - `bars_zone`, `bars_district`, `donut`: `by`, one entry per zone (bars_zone, donut) or per district (bars_district), for the latest period with reports.
- **Totals:**
  - `sum` adds the figure over the submitted reports;
  - `average` is their mean;
  - `latest` takes each subject's most recent submitted figure at or before the period and adds them up (a stock, such as membership).
- Only submitted reports count, read from the `metrics` table across the conference.
- Giving fields can never be chosen, so no card shows giving (D2).
- **As built (B11):**
  - `GET /dashboard?locale=` (an enabled language, default English; else `422`) gives the cards' labels.
  - The cards are as of the end of the dashboard's quarter, or today when that is earlier. The scope is the view's: the listed districts (and their zones) of the conference, or of one zone with `zone=`. A district's figures count in its zone on the quarter's start.
  - `kpi` and `line` use the periods of the form's own cycle (monthly, quarterly, biannual…): `value` is the current period's figure, `previous` the one before. `bars_*` and `donut` use the latest period with reports of that figure; `previous` is the period before it.
  - A figure is a scalar field's metric with no row, or a table column's `_totals` row. Sums are worked out as decimals; `average` has four places. `value` and `previous` are null when no report has the figure; `series` points and `by` entries are 0 then. `by` lists every zone (by sort) or district (by name) of the scope.
  - `latest` counts each district's (or zone's) last figure up to that period, from earlier fiscal years too.
  - A statistic whose field the checks now refuse (for example a field removed from every version) is left out. A department with no statistics gets `home_stats: []`.
  - The same cards come from `GET /form-reviews/{versionId}` `home_cards` (with `id` as stored, null for a staged row): the conference's real metrics when the form has a submitted report, else a sample (`sample: true`) drawn over the real periods, zones and districts with made-up figures that are the same at every call. `POST /design/forms/{key}/home-preview` (with `id: null`) always draws that sample, also when the form has submitted reports (P5R-01). The review draws the active rows of the staged statistics when the version has some, else the live ones; it takes `?locale=` too.

### Export and import (B9, design section 6)

The file is UTF-8 JSON of at most 1 MB:
```json
{ "format": "cuc-form", "format_version": 1, "exported_at": "2026-12-25T10:00:00+03:00", "app_version": "1.0.0",
  "form": { "key": "youth_m", "display_name": null },
  "version": { "version": 3, "state": "published", "applies_from": null },
  "definition": { "schema_version": 2, "key": "youth_m", "...": "..." },
  "checksum": "<sha256 of the canonical JSON of definition>",
  "settings": { "owner_unit_key": "youth_chaplaincy_music",
                "audiences": [{ "relation": "recipient", "audience": "unit", "unit_key": "youth_chaplaincy_music", "section_key": null }],
                "home_stats": [{ "field_key": "a.a1", "kind": "kpi", "label": { "en": "Societies" }, "total": "sum", "sort": 1, "active": true }],
                "translations": { "lg": { "sections[1].title": "ENKUNGAANA" } } } }
```
- **Content:** no user ids, names, conference ids or answers (D40). Units are referenced by key. `translations` holds the L11 overlay texts for the version's label paths.
- **Checksum:** the lowercase hex SHA-256 of the UTF-8 bytes of the canonical JSON of `definition` only. So export, import and export again give the same checksum.
- **Canonical JSON:**
  - no whitespace;
  - object keys sorted by Unicode code point at every depth (PHP `ksort(SORT_STRING)`), lists in their order;
  - an empty object is written `[]`;
  - strings as `json_encode` with `JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES` writes them (U+2028 and U+2029 are escaped);
  - whole numbers without a fraction, and `-0` as `0`.
  - The cases and their scope are in `tests/form-export-vectors.json`, run by Pest and Vitest.
- **Import checks, in order:**
  1. Size and type: `422 file_too_large` (over 1 MB); `422 invalid_file` (not `application/json` or `text/plain`).
  2. Parse: not JSON, not an object, or nested deeper than 64 levels: `422 invalid_file`.
  3. `format` must be `cuc-form` and `format_version` 1, else `422 unsupported_format`.
  4. Checksum: `422 checksum_mismatch`.
  5. Upgrade with `toV2` (v1 definitions are accepted).
  6. The structural checks block (`422 definition_invalid`). Strict, review and warning issues come back in `issues`.
  7. Key:
     - `mode=new` needs a free key (`422 key_taken`). `key` overrides it and rewrites `definition.key`.
     - `mode=draft_of` needs `key`, an existing form of the conference (`404 not_found`) with no unpublished version (`409 draft_exists`). The definition's key becomes that form's.
  8. Units: unknown unit keys are dropped with `warnings: [{code: "unknown_unit", key}]`. The owner is `settings.owner_unit_key`, else the definition's `owner_department`, when known.
  9. Home statistics are checked as in the PUT. Refused rows are dropped with `warnings: [{code, field_key}]` (`unknown_field`, `giving_not_allowed`, `no_total_row`).
- The import creates a draft only: version 1 of a new form, or the next version of the form. Audiences and Home statistics from the file are staged on it (`staged_settings`) and apply only when the owner approves it.

**As built (B9):**
- **Duplicate:** the answer is `201 {form: Summary}`. The new form row takes the copied definition's cycle and subject level. `title` becomes `{en: title, lg: title_lg | null}` and `owner_department` the owner's key; every other key of the definition (`applies_from`, `due_rule`, …) is copied as it is, except `display_name`, which the copy leaves out (L213.1: a display name lists one form). The default owner is the source form's owner, else the source definition's `owner_department` when it names a unit. Audited `form.duplicate` `{after: {key, owner, version: 1, checksum}, from: {form, version}}`.
- **Export:** the settings of the unpublished version are what is staged on it when something is (`staged_settings.audiences` / `.home_stats`), else the form's live ticks and Home statistics (inactive rows included). `translations` is `{}` when there is none; its keys are the label paths of the L11 overlay (`sections.<key>.fields.<key>.label`, as `GET/PUT /admin/translations` names them). `form.export` `meta.checksum` is the file's checksum (the canonical one), not the version's `checksum` column.
- **Import:**
  - The type is read from the file's content (`application/json` or `text/plain`), never from its name. A UTF-8 byte order mark is allowed. The text must start with `{` (a list is `invalid_file`), and `definition` must be an object (`invalid_file`).
  - The key the draft gets (`key`, or the definition's for `mode=new`) must match `[a-z0-9_]{1,64}`, else `422 validation_failed`; `mode=draft_of` without `key` is `422 validation_failed`. The structural checks run on the definition with that key written in.
  - `mode=new` with a definition `cycle` that is not a known cycle: `422 definition_invalid` with `{path: "cycle", code: "unknown_cycle"}` (a form row needs a cycle).
  - `mode=draft_of` keeps the form's owner: the definition's `owner_department` applies at publish, as for any draft.
  - Ticks and Home statistics are staged only when the file has some. A tick row that is not a tick (unknown relation or audience) is dropped with `{code: "validation_failed"}`; a malformed or repeated statistic, or one after the 20th, with `{code: "validation_failed", field_key}`.
  - The file's `translations` are not imported: they are the other installation's overlay (L11). Labels inline in the definition come along.
  - Audited `form.import` `{after: {key, owner, version, checksum}, from: {form, version}, file_checksum}`; `from` is the file's `form.key` and `version.version`, `file_checksum` the verified checksum.

### Audit (B3 and each step; design section 7)
- Every row keeps `meta = {before, after, …}` in `audit_logs.meta` (no schema change).
- `GET /admin/audit-logs` rows already carry `meta`; the app shows it in the detail drawer (F10).
- Definitions hold no answers, so no figure and no giving reaches the audit log.

| Action | `meta` |
|---|---|
| `form.create`, `form.duplicate`, `form.import` | `{after: {key, owner, version, checksum}, from?: {form, version}, file_checksum?, request_id?}` |
| `form.draft.save` | `{version, seq, changes: [Diff entry], truncated?}`: at most 200 entries or 32 KB (then `truncated: true`); the full text stays in `form_draft_saves` |
| `form.draft.discard` | `{version}` (existing) |
| `form.review.submit`, `form.review.withdraw` | `{version, checksum, before: {state}, after: {state}, request_id?}` |
| `form.review.approve`, `form.review.request_changes` | `{version, checksum, applies_to_current_period, note}` |
| `form.publish` | `{version, before: {current_version, status}, after: {current_version, status}, changes: [Diff entry], moved_drafts}` |
| `form.retire`, `form.unretire` | `{before: {status, retired_from}, after: {status, retired_from}, request_id}` |
| `form_audiences.update` | `{before, after, request_id?, staged?, approval_id?}` |
| `form.home_stats.update` | `{before: [HomeStat], after: [HomeStat], approval_id?}` |
| `form_request.create`, `.accept`, `.decline`, `.withdraw`, `.file_add`, `.file_remove` | `{before: {status}, after: {status}, file?: {name, checksum}}` |
| `form_request.status` | `{before: {status}, after: {status}, cause}`: a status change a form step makes on its linked request; `cause` is the step's audit action (`form.create`, `form.review.submit`, `form.review.withdraw`, `form.review.approve`, `form.review.request_changes`, `form.publish`, `form.retire`, `form.unretire`, `form_audiences.update`). Subject `form_request`, the request's id |
| `submission.offline_merge` | `{from_version, to_version, kept_copy_revision_id, removed_giving: [path]}` |
| `form.export` | `{version, checksum}` |
| `submission.version_move` | `{from_version, to_version, kept_copy_revision_id, new_fields}` |

### Notifications (new types)
- `form_request_made`: to the IT admins.
- `form_request_decided`: to the requesting unit.
- `form_review_requested`: to the owner members.
- `form_review_decided`: to the IT admins.
- `form_version_moved`: to the report's fillers.

### Error codes (new in phase 5)

| Code | Status | Where |
|---|---|---|
| `definition_invalid` | 422 | save (structural checks), submit-review, publish, import, paper-preview. `details: [Issue]`, errors only. At submit-review and publish the issues may be `giving_marker_removed` (L164) |
| `draft_in_review` | 409 | save or discard while the version is in review; submit-review twice |
| `not_in_review` | 409 | withdraw-review, approve or request-changes on a version not in review |
| `no_draft` | 422 | submit-review, withdraw-review, publish, impact, staged ticks, with no unpublished version (existing code) |
| `not_approved` | 409 | publish without a current approval (none, changes requested, or an approval of an earlier review round) |
| `approval_stale` | 409 | approve with an old checksum; publish after a change, or with a current-period approval given while another period was current |
| `version_immutable` | 409 | any change to a published version |
| `invalid_applies_from` | 422 | publish (existing code) |
| `owner_request_required` | 422 | create with an unusable `request_id`; submit-review of a first version without a `new` request, or with a linked request of another unit than the owner; retire; unretire; ticks without a request or `stage` |
| `not_owner` | 403 | a request about an existing form from a unit that is not its owner |
| `key_taken` | 422 | create, duplicate, import `mode=new` |
| `draft_exists` | 409 | import `mode=draft_of` on a form with an unpublished version |
| `form_retired` | 422 | a new draft for a period the form is not open for |
| `not_published`, `already_retired`, `not_retired` | 409 | retire, unretire |
| `invalid_period` | 422 | retire `from_period_id` |
| `request_closed` | 409 | any action on a declined, withdrawn or published request; deleting a file once the request is no longer `open` |
| `too_many_files` | 422 | the 11th file of a request, or the 21st stored copy (removed files included) |
| `unknown_form` | 422 | a request naming no form of the conference (existing code) |
| `file_too_large`, `invalid_file`, `unsupported_format`, `checksum_mismatch` | 422 | import |
| `unknown_field`, `giving_not_allowed`, `no_total_row` | 422 | home-stats and home-preview (warnings on import) |
| `unknown_unit` | warning | import |

### Phase 5 review fixes (2026-12-26, built)
The review of phase 5 (P5R-01 to P5R-18) changed these points; each is written into its subsection above.
- **P5R-01 (D19):** `POST /design/forms/{key}/home-preview` always draws the sample (`sample: true`). Real figures: `GET /form-reviews/{versionId}` `home_cards` (owner members) and `GET /dashboard` `home_stats` only.
- **P5R-02 (D2, D45):** the offline merge keeps a giving answer with no giving place in the new version in an `offline_merge` revision copy, never in the answers.
- **P5R-03 (D45, L146), for the app:** the offline merge runs only when the client sends `form_version` (the version number of the draft payload it filled against) on `PUT /submissions/{id}`, online and from the offline queue, and the fill screen highlights `version_moved.new_fields`. Without it a queued save is cleaned against the new version.
- **P5R-04 (D4):** submit-review refuses a linked request of another unit than the owner (`422 owner_request_required`).
- **P5R-05 (L148, D45):** approvals count in their own review round; a current-period approval given in an earlier period is `409 approval_stale`.
- **P5R-06:** every step on an unpublished version locks the form row and checks again on the locked rows; the unit's withdrawal locks the linked version and the request too.
- **P5R-07:** `POST /form-reviews/{versionId}/paper-preview` (new).
- **P5R-12:** every status change of a request is audited (`form_request.status` with `cause`).
- **P5R-13:** scans are stored with the extension of their type; at most 20 stored copies a request; 20 uploads a minute (`429`).
- **P5R-14:** the lists (`GET /design/forms`, `GET /form-reviews`, `GET /design/requests`, `GET /form-requests`, the builder detail's `requests`) read in a fixed number of queries; the answers do not change.
- **P5R-16 (L148):** a version back in draft shows the owner the definition as last submitted.

### Phase 5 finish (2026-12-27, built)
- **`GET /forms` (R8):** each row adds `department_key`, the owning unit's key (or null), so the request form matches a retired form to the caller's unit by key, not by its display name (see "Retired forms on other endpoints").
- **L164 (D2, R4):** submit-review and publish refuse a draft that keeps elements of a published giving section in a section without `personal_data: "giving"`: `422 definition_invalid` with `giving_marker_removed` issues at `sections[i].personal_data` (see submit-review). The save's `issues` show it beforehand. FormSeeder refuses such a file.
- **youth_q republished (D87), through FormSeeder:** item 3 is the membership matrix `a_membership` (`letter: "3"`, keys unchanged). Item 4 is the section `a_services` (`letter: "4"`, the paper's heading "Investitures and Inductions held including the number") with the rows `a4a` "Investiture services held" (No. 4a) and `a4b` "Induction services held" (4b), then the matrix `a_persons` "Persons invested and inducted, by club" with the rows `adventurers`, `pathfinders`, `ambassadors` and `mg_syl` ("Master Guide and Senior Youth Leader") and the columns `invested` and `inducted` (`total: "sum"`, so a `_totals` row). All are integers, required, zero allowed. Matrix row keys are form-wide field keys (`duplicate_field_key`), so the persons rows cannot reuse item 3's `adventurer`, `pathfinder` and `ambassador`. Six warning checks (`yq-4-…`, never errors): persons without a service of their kind, more persons in a club than its members in item 3, more Master Guides and Senior Youth Leaders than item 2. The counting rule prints as the two sections' `instructions`. Removed: `a.a4_held`, `a.a4_persons`. Reports already filled stay on their version (D45). Metric keys for Home statistics: `a_services.a4a`, `a_services.a4b`, `a_persons.invested`, `a_persons.inducted` (the totals row).

## Phase 4: form definition v2, paper model and verification (2026-12-24)

Design: `docs/p4/DESIGN.md` (L106 to L119). The format is in `docs/form-definition-v2.md`. Stages B1, B2 and B3 are built: `GET /submissions/{id}/paper`, `GET /verify/{token}` and `GET /submissions/{id}/suggestions` exist as described below (B3 notes in "Stage B3").

### Definitions are schema v2 on every read (built)
- **Where:** `GET /forms/{key}`, `GET /submissions/{id}`, `POST /submissions/{id}/preview`, intervention reads, `GET /design/forms` and `GET /design/forms/{key}` all return the definition upgraded to v2 (`schema_version: 2`). The stored version is never rewritten (D45).
- **What changes for the app** (diff in `docs/form-definition-v2.md` section 13):
  - **Entry mode:** `entry_mode` (`district` | `per_church` | `both`) replaces `scope_switch`. The builder's scope toggle must write `entry_mode` ("both" or "district").
  - **Section titles:** a section may carry `letter` ("A"); `title` no longer starts with "A. ". Draw `letter + ". " + title`, but not when a saved translation of the title already starts with the letter.
  - **Removed keys:** `visible_to`, `assigned_role` and `print.template` are gone. `label_source` and `system_count` are under `_notes`, so the district grid's columns now carry `_notes.label_source` instead of `label_source`.
  - **Choices:**
    - The client-only `choice` type becomes `single_choice`.
    - `options` are `[{value, label}]`.
    - `single_choice` is stored as text; `multi_choice` and `checkbox_group` are stored as a list of distinct texts.
  - **New types:**
    - `month` (`YYYY-MM`);
    - `rating`: `min`, `max` and `step` default to 1, 5 and 1, and `labels` is `{min?, max?}` (end labels). The key is `labels`, not `end_labels`;
    - `checkbox_group`;
    - `static_text`: its text is in `text`, falling back to `label`. It has no answer, and anything sent for it is dropped.
  - **`visible_if`:** on sections, fields, rows, items, columns and matrix rows. The item is visible while the condition is truthy; blank, false, 0, '' and an empty list hide it. An evaluation error shows the item. A column's condition is evaluated once per table, and a block's per block. A hidden item is not required, not checked and not printed, and its value is kept and saved as usual.
  - **New paper keys** (rendered by the paper model, B3):
    - `print` {`paper`, `orientation`, `font_pt`, `margins_mm`};
    - section `page_break_before` and `keep_together`;
    - column `width` and `align`;
    - document `pages`;
    - layout `sign_off` with `entries`.
- **New violations** in `POST /submissions/{id}/preview`, submit and edits. Each carries `code` and `path` besides `id`, `severity`, `message` and `row`:
  - `invalid_option.<path>` (error);
  - `invalid_month.<path>` (error);
  - `invalid_rating.<path>` (error);
  - `zero_not_allowed.<path>` (**warning**). Acknowledge it by its `id` in `acknowledged_warnings` like any warning.
  - Paths: `section.field`, `section.row.column`, `section.<index>.column`, and `section.block.…` inside blocks.
  - A draft save never refuses a value. An unknown option typed offline is kept (D45), and the send refuses it with `422 check_failed`.
- **`PUT /design/forms/{key}/draft`:**
  - A v1 document is upgraded before it is stored.
  - `422 definition_invalid` details are now `[{path, code, message}]`. Every issue is listed, with codes from `docs/form-definition-v2.md` section 10. `path` may be null.
  - New drafts from `POST /design/forms` are stored as v2.
- **Shared test cases:** `tests/definition-vectors.json`. The TypeScript upgrader and validator must pass them.

### Stage B2: the definitions as v2, Women's per district (built; L108, L113, L114, L118)
- **The 14 definitions** in `api/database/forms/` are schema v2 files. `FormSeeder` publishes each as a new version, as for any changed file; old versions, the reports and the open drafts on them stay on their version (D45). No field, row or column key changed, so every stored answer keeps its place; `tests/Unit/FormsV2MigrationTest.php` proves it against the files as they were (`api/tests/Fixtures/forms-v1/`).
- **What the app sees in each definition:**
  - `entry_mode` per L114: `both` for `church_monthly`, `church_tithe_q`, `monthly_financial`, `stewardship_q` and `secretary_stats_q`; `district` for the others.
  - `print`: `{paper: "A4", orientation, font_pt}` (and `margins_mm: 10` on the widest grids). Landscape: `church_monthly`, `church_tithe_q`, `digital_media_q`, `land_q`, `monthly_financial`, `secretary_stats_q`, `womens_ministries_q` (D44).
  - Column `width` (relative weights taken from the paper's table grid) on table, grid and repeating-table columns, and on `row_label_column` of church tables; `align: "center"` on the "No." column of the No. | Item | Value tables.
  - Section `letter` split from the title where the paper prints "A. TITLE" (District Leader, Youth).
  - New sections with `layout: "sign_off"` where the paper has its signature lines (D3): `district_monthly.n_sign_off` and `sabbath_school_q.l_sign_off` (submitter, "DISTRICT LEADER (PASTOR)" / "DISTRICT LEADER"), `development_h.sign_off` and `stewardship_q.sign_off` (submitter), `land_q.g_sign_off` (receiver, office use, `review_panel: true`). They hold no answers and nothing is saved for them.
  - The certification statements of District Leader N and Sabbath School L are `static_text` (`text`), no longer `heading` rows. Development's "Churches" sub-heading is a `heading` row, and its items carry the paper's letters in `no` (a, b, c …). Church land F rows have no `no` (the paper has no No. column).
  - Digital Media `column_groups` follow the paper's merged headers: watch hours and the two views columns stand alone; the organisation column has no group.
  - L113 starting values (editable, filled while blank): `sabbath_school_q` G2 `monthly_sum('c.c5')` and G4 `monthly_sum('c.c9')`, beside the five that existed.
- **Sign-off sections and routing:** a viewer who sees any section of a report also sees its `sign_off` sections (they hold only who confirmed and when), whatever the form's section routing names. Until the paper model (B3) draws them, the PDF and Excel leave them out.
- **Women's Ministries (`womens_ministries_q`), per district (L118, D36, D65):**
  - A new version with `subject_level: "district"` and `entry_mode: "district"`; its `report.entity` names the district (`source: "district.name"`). It has no `applies_from`, so it governs from the first quarter that starts after the day it is published. The quarter open at publishing, and every earlier one, stays a zone quarter.
  - The zone version is kept in `api/database/forms/history/womens_ministries_q.v1.json`, so a fresh database gets the same chain (zone v1, district v2).
  - `POST /forms/womens_ministries_q/periods/{period}/draft`: the period's version decides the subject. A zone quarter is drafted by the zone leader as before; a district quarter by the district pastor or associate. Anyone else gets `403` as for any form.
  - `GET /forms/womens_ministries_q` returns the version governing today and the form row's `subject_level` (zone until the district version governs). A report's own payload carries its own version's definition.
- **`GET /forms/{key}/periods/{period}/assembled.(pdf|xlsx)?zone=`** (changed):
  - The period's version decides the sheet. A zone-level quarter: one row per zone, its zone report, as before (`?zone=` keeps only that zone's row). A district-level quarter: one row per zone adding up the sent reports of that zone's districts, labelled "<zone> (k of n districts)" while some are missing and "<zone> (not submitted)" when none is in; then the totals row.
  - `zone` (optional, a zone id of the conference; not an integer: `422 validation_failed`; unknown: `404 not_found`): the zone summary (D36). For a district-level quarter it lists the zone's districts listed on the period's start, by name, each with its report or "(not submitted)", then the zone's total. The first column is headed with the district level name; `subject` is the zone's name. The file name gains `-<zone code>`.
  - Never a late or on-time mark (D53). Permissions unchanged.
- **Lists and counts about a period follow the subject level of the version governing that period** (not the form row, which follows today's): `GET /my/forms` (a form whose subject changed is listed under each level the caller fills, each period under its own level, so a zone leader still finds an open zone quarter and a pastor is never offered one), `GET /districts/{id}/quarter`, the grouped `GET /submissions` roster (district-level in that period), `GET /dashboard` (period summaries, submission status, district breakdown), `POST /admin/reminders`. The overdue sweep and reminders already did.
- **`exports.assembled_forms`:** accepts a form that has, or had, a zone-level published version (the Women's report stays eligible after it moved to districts); the options list the same forms.

### `GET /submissions/{id}/paper?locale=&revision=` (built, B3; L109, L110)
- **What it is:** the one paper model that the PDF, Excel and the app's paper view all render (D9, D30). The app draws it on a fixed page and never reflows it.
- **Access:** the same as `GET /submissions/{id}`.
  - The viewer's section cut applies (routing and the D2 giving cut).
  - A model that carries a giving section writes one `giving.view` audit row (context `paper`).
  - Draft previews are allowed for the report's fillers ("Open full preview" before sending).
  - Errors as for show: `403 forbidden`, `404 not_found`.
- **`locale`:** an enabled language; English is the default, as on the paper.
- **`revision`:** a sent version number (from `GET /submissions/{id}/revisions`): the `version` of a `submit`, `resubmit` or `edit` revision. The default is the current answers; for a submitted report they are its latest sent version, so `submission.revision` and the footer's verify code are those of the latest sent version (a draft or a returned report has none).
  - Old revisions render with their own form version, so an edited report still shows what was sent.
  - An unknown revision is `404 not_found`.
- **Content rules:**
  - Hidden items (`visible_if`) are left out.
  - Label overlays (L11) and label tokens apply.
  - Text is already formatted: money as `#,##0`, dates as `d/m/Y`, months as "October 2026", yes/no as "Yes"/"No", choices as option labels in the print language, ratings as "4 / 5", attachments as "Attached: <file name>".
  - There is never a "late" or "on time" mark (D53).

```json
{ "paper": {
    "model": 1,
    "form": { "key": "district_monthly", "version": 3, "entry_mode": "district" },
    "submission": { "id": 812, "status": "submitted", "revision": 2, "latest_revision": 2 },
    "page": { "size": "A4", "orientation": "portrait", "font_pt": 10,
              "margins_mm": { "top": 18, "right": 14, "bottom": 18, "left": 14 },
              "width_mm": 210, "height_mm": 297 },
    "letterhead": { "conference": "Central Uganda Conference", "lines": ["P.O. Box 22, Kampala", "info@example.org"],
                    "logo_url": "https://…/storage/brand/1/logo.png", "office_use_label": "FOR CUC OFFICE USE" },
    "title": "MONTHLY DISTRICT LEADER'S REPORT",
    "subtitle": null,
    "title_block": [ { "label": "DISTRICT", "value": "Makerere" },
                     { "label": "MONTH / YEAR", "value": "November 2026" },
                     { "label": "DISTRICT LEADER", "value": null } ],
    "meta": { "period": "November 2026", "subject": "Makerere", "subject_level": "district",
              "submitted_by": "Pastor Example", "submitted_at": "2026-11-30T14:05:00+03:00", "received_at": null },
    "blocks": [
      { "kind": "section_title", "section": "a", "letter": "A", "title": "GENERAL INFORMATION",
        "instructions": null, "page_break_before": false, "keep_together": true, "review_panel": false },
      { "kind": "lines", "section": "a", "items": [
          { "no": "1", "label": "Number of organised churches", "value": "12" },
          { "no": "2", "label": "Membership at the end of the month", "value": null },
          { "no": null, "label": "OTHER", "value": null, "heading": true } ] },
      { "kind": "section_title", "section": "b", "letter": "B", "title": "PASTORAL MINISTRY AND CHURCH VISITATION",
        "instructions": null, "page_break_before": false, "keep_together": false, "review_panel": false },
      { "kind": "table", "section": "b", "repeat_header": true,
        "columns": [ { "key": "_no", "label": "No.", "width": 0.5, "align": "center" },
                     { "key": "_label", "label": "Reporting Indicator", "width": 4, "align": "left" },
                     { "key": "value", "label": "Number", "width": 1, "align": "right" } ],
        "header_rows": [ [ { "text": "No.", "colspan": 1, "rowspan": 1 },
                           { "text": "Reporting Indicator", "colspan": 1, "rowspan": 1 },
                           { "text": "Number", "colspan": 1, "rowspan": 1 } ] ],
        "rows": [ { "kind": "data", "cells": [ { "kind": "value", "text": "1" },
                                               { "kind": "value", "text": "Homes visited" },
                                               { "kind": "value", "text": "34" } ] },
                  { "kind": "heading", "cells": [ { "kind": "heading", "text": "Hospital visits", "colspan": 3 } ] },
                  { "kind": "data", "cells": [ { "kind": "value", "text": "2" },
                                               { "kind": "value", "text": "Patients prayed for" },
                                               { "kind": "dotted", "text": null } ] },
                  { "kind": "dotted", "cells": [ { "kind": "dotted", "text": null }, { "kind": "dotted", "text": null },
                                                 { "kind": "dotted", "text": null } ] } ],
        "totals": { "cells": [ { "kind": "heading", "text": "TOTAL", "colspan": 2 },
                               { "kind": "calc", "text": "34" } ] } },
      { "kind": "narrative", "section": "j", "label": "Key achievements during the month",
        "text": "Two baptisms at Kasubi.", "lines": 6 },
      { "kind": "note", "section": "n", "text": "I declare that the information above is correct." },
      { "kind": "sign_off", "section": "n", "entries": [
          { "role": "submitter", "label": "District leader", "name": "Pastor Example", "at": "2026-11-30T14:05:00+03:00" },
          { "role": "receiver", "label": "Received by", "name": null, "at": null } ] },
      { "kind": "page_break" }
    ],
    "footer": { "reference_no": "CUC/DM/2026/00042", "version": 2,
                "verify": { "code": "q8Zt3kLm0aB7xYc2Vd9eWf4gHi5jKl6M", "path": "/v/q8Zt3kLm0aB7xYc2Vd9eWf4gHi5jKl6M" },
                "edited": { "count": 1, "at": "2026-12-02T09:10:00+03:00", "by": "Pastor Example" },
                "text": "Central Uganda Conference — reporting system" },
    "qr": { "url": "https://reports.example.org/verify/q8Zt3kLm0aB7xYc2Vd9eWf4gHi5jKl6M",
            "svg": "<svg xmlns=\"http://www.w3.org/2000/svg\" class=\"qr-svg qrcode\" viewBox=\"0 0 41 41\" preserveAspectRatio=\"xMidYMid\">…</svg>" },
    "warnings": [ { "id": "zero_not_allowed.a.a_members", "message": "Members is 0. Check the figure; acknowledge it if 0 is right.", "note": "New district" } ]
} }
```

The fields of the model:

| Field | Shape and rules |
|---|---|
| `model` | `1`, the version of this JSON shape. |
| `form` | `{key, version, entry_mode}`: the form version the report is on. |
| `submission` | `{id, status, revision, latest_revision}`. `revision` is the shown sent version, null for a draft or for the current answers of a report never sent. `latest_revision` is the newest sent version, or null. |
| `page` | `{size: "A4", orientation, font_pt, margins_mm {top, right, bottom, left}, width_mm, height_mm}`. Defaults are filled from the definition's `print` (`docs/form-definition-v2.md` 8.1). `width_mm`/`height_mm` already follow the orientation (297 × 210 landscape). At CSS 96 dpi the page is 794 × 1123 px (L110). |
| `letterhead` | `{conference, lines[], logo_url, office_use_label}`. `logo_url` is the same as `GET /config` (null: draw the bundled logo). Unset lines are left out. |
| `title`, `subtitle` | Text in the print language; `subtitle` may be null. |
| `title_block` | The definition's `header` items in order, `[{label, value}]`. A null `value` prints as a dotted line. |
| `meta` | `{period, subject, subject_level: district\|zone\|church, submitted_by, submitted_at, received_at}`. Times are ISO 8601 in conference time, or null. Never a late mark. |
| `blocks` | The print blocks in paper order; table below. |
| `footer` | `{reference_no, version, verify, edited, text}`. `reference_no` is null on a draft. `version` is the shown sent version, or null. `verify` is `{code, path}` for a sent version: `code` is the 32-character token and `path` is `/v/<token>` (the app prefixes its own URL). It is null on a draft. `edited` is `{count, at, by}` after edits (D50), else null. `text` is the configured footer wording, or null. |
| `qr` | `{url, svg}` or null (L132, D13, D86). `url` is `FRONTEND_URL/verify/<footer.verify.code>` (config `app.frontend_url`), the address the printed QR code and the printed verify link open. `svg` is a complete SVG document that encodes `url`: no XML prolog, no script, no event attribute, no link; a `viewBox` and no `width`/`height` (size it with the container); one white `rect` under black modules, quiet zone 2 modules, error correction M. Null when the shown version has no verify token (a draft, a returned report, current answers never sent, the assembled export). |
| `warnings` | The warnings acknowledged at the shown send, `[{id, message, note}]`. `note` is the sender's note, or null. The list is empty when there are none. |

Block kinds. Every block has `kind`; section blocks also carry `section`, the section key.

| `kind` | Fields |
|---|---|
| `section_title` | `letter` (string or null), `title`, `instructions` (or null), `page_break_before`, `keep_together`, `review_panel` (bool; print `letterhead.office_use_label` beside it). **Phase 11 (P54):** a page title of `pages` has `section: null` and `page_title: true`; on a page after the first it also has `letterhead: true`: that page is a paper of its own, so draw the letterhead (`letterhead`, the logo) again and the block's `title` as that page's title, as the top of the document does. |
| `table` | `columns`, `header_rows`, `rows`, `totals`, `repeat_header` (true: the header rows repeat on every page; false only when the header and the first three rows cannot fit on one page, then the header prints once and the rows flow, R1), optional `font_pt` (the size the whole table prints in when it is smaller than `page.font_pt`, R1, D44). See the lists below. |
| `lines` | `items: [{no, label, value, heading?}]`. A field section that does not number its items: one line per answer, label and value. A null `value` prints as a dotted line, and `heading: true` is a sub-heading line. A field section that numbers its items is a `table` block with the columns `_no`, `_label`, `value` instead. |
| `narrative` | `label`, `text` (or null), `lines`: how many ruled lines the paper gives (empty space is dotted up to that count). |
| `note` | `text`: a `static_text` element, a declaration's wording or the section instructions that the paper prints as a paragraph. |
| `sign_off` | `entries: [{role, label, name, at}]` from the section's `entries`. `name` and `at` are the digital confirmation (D3), or null when it is still missing, which prints as a dotted line. The generic signature block no longer exists. |
| `page_break` | No fields: the next block starts a new page (`page_break_before`, or a new page of `pages`). |

Table block fields:
- `columns: [{key, label, width, align}]`:
  - `key` is the column key, plus `_no` for the item number and `_label` for the row label;
  - `width` is a relative weight (the definition's `width`, default 1);
  - `align` is `left`, `center` or `right`.
- `header_rows: [[{text, colspan, rowspan}]]`: one or two rows. Column groups become a first row with `colspan`.
- `rows: [{kind, cells}]`, where row `kind` is one of:
  - `data`: one cell per column;
  - `heading`: one heading cell spanning the table;
  - `dotted`: an empty paper row, up to `printed_rows`, after the filled ones.
- `cells: [{kind, text, colspan?}]`, where cell `kind` is one of:
  - `value`: typed or stored text;
  - `calc`: calculated;
  - `dotted`: empty, prints a dotted line (`text` null);
  - `heading`.
- `totals`: `{cells}` or null. A repeating table with `totals_label` (Phase 11, P57) starts the row with one heading cell holding that label, spanning the No. column and the leading columns that have no total ("TOTAL CASH" over No., DENOMINATION and QTY); without it the row is unchanged.
- Phase 11 (L302.5): a giver column with `gender_label` prints as two columns, the name (`<key>`) and the gender (`<key>__gender`, headed by `gender_label`), as the cash book's "Name | Gender M/F".

### `GET /verify/{token}` (built, B3; L112, D13)
- **Sign-in:** required. Throttle `verify`: 30 a minute per user.
- **The token:** 32 characters from `[A-Za-z0-9]`, one per sent version (each submit, resubmit or **edit** revision: an edit after sending is a new version of what was sent, D50, so the print made after it carries its own code). It is printed in the footer of that version. Optional `?locale=` as for the paper.
- **Allowed** (the same scope, section visibility and giving audit as the paper view): `200`.

```json
{ "verify": { "submission_id": 812, "reference_no": "CUC/DM/2026/00042", "form": { "key": "district_monthly", "name": "Monthly District Leader's Report" },
              "period": "November 2026", "subject": "Makerere",
              "revision": 1, "latest_revision": 2, "is_latest": false, "sent_at": "2026-11-30T14:05:00+03:00" },
  "paper": { "...": "the paper model of that revision, exactly as GET /submissions/{id}/paper?revision=1" } }
```

When `is_latest` is false, the app says: "This print is version 1; the latest is version 2."

- **Anyone else**, and any unknown or malformed token: `404 {"error": {"code": "not_available", "message": "This report is not available to you."}}`. The same answer is given in both cases, with no details, so a token never reveals whether a report exists.
- **Audit:** every successful verify is audited (`submission.verify`, the token is never logged).

### Stage B3: the paper model, PDF, Excel, references, verification, fill from other reports (built; L109, L111, L112, L113, D72)
- **One model:** `App\Services\Export\PaperData` builds the JSON above. `GET /submissions/{id}/pdf` (Blade and dompdf) and `GET /submissions/{id}/xlsx` draw it, and so does the app's paper view. `GET /submissions/{id}/paper` returns `{"paper": <model>}` with no other key.
- **Additive keys** (the planned shapes are unchanged; the app may ignore these):
  - `locale` at the top: the print language used.
  - Section blocks carry `block`: the block key inside a `blocks` section (`_district` or a church row key), else null. A `blocks` section prints, per block, a `section_title` with `caption: true` and the church's name as `title`, then that block's inner sections (their blocks carry the same `block`); a `page_break` separates the blocks (the paper is one sheet per church). Every `section_title` has `caption` (false unless it is such a caption).
  - Table `columns` carry `money` (bool): the column holds money (the definition's `currency`).
  - Numeric `value` and `calc` cells, and numeric `lines` items, carry `num` (the number) and `money` (bool), for Excel number formats. `text` is still the printed text.
  - *changed* (L316.1.2): a calculated cell is money when it works out money: its formula reads a money field (a `currency` field, or another calculated field that is money), or it sums fund columns (`sum_of_funds`, `combined_local`, a fund's row). Such a cell prints as typed money does (`423,150`, was `423150`) and carries `money: true`, so Excel writes it as a number in the money format. A table column of such cells carries `money: true`. A count, a receipt number or any other calculated cell prints as before.
  - *changed* (L319.4): money, typed or calculated, prints with the decimal places of the conference's default currency in the currencies list (UGX: none, as before; a currency with 2 places prints `1,250,000.50`), not a fixed 0.
  - *changed* (L316.1.3): an attachment field named in the version's `sign_off_requires` (the deposit slips) is never on the paper, in the paper model, the PDF, the Excel file or `?part=declaration`; a section left with no field is left out with its title. The slips stay with the report (`attachments`).
  - A `dotted` row of a numbered table (`_no` column) carries its row number in the `_no` cell (`{kind: "value", text: "3"}`), as the paper numbers its empty rows.
- **What each layout prints** (docs/form-definition-v2.md section 8):
  - `fields`: numbered items (any item with `no`) are a `table` block `_no | _label | value` headed "No. | Item | Value"; otherwise `lines`. `static_text` is a `note`; `heading` an item with `heading: true` (or a heading row); `long_text` a `narrative` (3 ruled lines; 6 in a `narrative` section).
  - `table`: the definition's own columns (3 columns: `_no`, `_label`, `value`; 2: `_label`, `value`), their labels, widths and alignment.
  - `two_column_items`: one table, the left and right items side by side (`_no`, `_label`, `value`, `_no_r`, `_label_r`, `value_r`), no header row.
  - `matrix`, `church_table`: the row label column (`row_label_column`), the typed columns, `column_groups` as a first header row (ungrouped columns span both rows), a `totals` row when a column has `total: "sum"` or `_totals` is stored. A church table numbers its rows (`_no`) when the section has `row_numbers: true`.
  - `repeating_table`: a `_no` column (unless `row_numbers: false`), the filled rows, then dotted rows up to `printed_rows`; a `totals` row summing the columns with `total: "sum"`.
  - `sign_off`: `entries` with the submitter (who sent the shown version, when), the treasurer and pastor confirmations (`SignOffService`, D3) and the receiver (`received_by`, `received_at`).
  - Header items: `source` values `period.label`, `period.year`, `district.name`, `zone.name`, `church.name`, `pastor.name` (the sender), `submission.date`, `submission.received_date` (d/m/Y), else the stored answer.
- **PDF:** A4 from `page.size`, the form's orientation, margins and `font_pt`; the table header (`<thead>`) repeats on every page; a fixed footer on every page: the configured footer wording, "— reference <no>, version <n>.", "Verify at <frontend url>/v/<token>." and the Edited badge; the QR image beside the letterhead once the QR library is in (D86; until then the link is text only; superseded by "Phase 4 Lead decisions round": the QR code is in the footer and the link is `/verify/<token>`). No generic signature or stamp block; never a late mark.
- **Excel (`GET /submissions/{id}/xlsx` and the assembled `.xlsx`):** one sheet laid out like the paper from the same model: letterhead lines, title, title block and meta line merged across the sheet; each table in its columns with header rows (column groups as merged cells), heading, dotted and totals rows; column widths from the widest table's weights; money cells are numbers formatted `#,##0` and a money column's header gains the currency code (`money.default_currency`) unless it already names it; the widest table's header rows are frozen and repeated on every printed page when it is the first table; A4, the form's orientation, fit to one page wide, the form's margins. Values only: no formulas (L75, `TextSafeValueBinder`).
- **Reference numbers (L112):** the format is unchanged (`PREFIX-YEAR-CYCLE-SUBJECT-SEQ`); `SEQ` comes from a counter per conference and per period year (`reference_counters`), taken under a row lock inside the send, so two reports sent at the same moment get different numbers. A year's counter starts after the highest number already printed for that year. Numbers already issued never change.
- **`GET /verify/{token}`:** `verify.period` is the period label, `verify.subject` the subject line ("Church (District)", the district or the zone), `verify.sent_at` the time the shown version was made (conference time). A viewer routed to no section of the report (sign-off aside) gets `not_available` too.

### `GET /submissions/{id}/suggestions` (built, B3; D72, L113)
"Fill from other reports" for the President's report (`church_monthly`) and any form whose definition maps a column or field to another form's figure (`suggest_from`, docs/form-definition-v2.md 6.3).
- **Access:** the report's fillers (`fill` rights, as for saving): else `403 forbidden`.
- **Response:** `{"cells": [{"path": "stats.c12.memberships", "value": 55, "source": {"form_key": "secretary_stats_q", "reference_no": "CUC-2027-Q1-MAKERERE-0042"}}]}`.
  - `path`: `section.row.column` for a church-table cell, `section.field` for a scalar.
  - Only cells that are **blank now** are listed (null, `''` or an empty list; `0` is a value). Nothing is written: the app fills a suggested cell only while it is still blank, and the filler may change it (D72).
  - The source is the named form's **submitted** report for the **same period** and the same district; a church-table column reads the source row of the same church (`_church_id`). Reports the caller may not see, drafts, returned reports, other districts and calculated target cells are never used. `cells` is empty when nothing applies.
- **Mapped today** (`church_monthly`, from its next version, Q1 2027): `memberships` ← `secretary_stats_q` `stats.3c` (membership at the beginning of the quarter), `baptisms_ytd` ← `secretary_stats_q` `stats.4a`, `tithe_ytd` ← `church_tithe_q` `tithe.total_received`.

### Phase 4 review fixes (built)
- **Stored versions keep running (D45).** The engine checks a stored version on its structure only (docs/form-definition-v2.md section 1); publishing (the builder, `FormSeeder`) still runs every v2 rule. A version published before v2 with a choice that has no `options` saves, previews, sends and prints; its choice values are not checked against options.
- **Paper model, additive keys** (the model stays `model: 1`):
  - `note` blocks with `section: null` and `role`: `"instructions"` (the form's `instructions`/`instruction`, first block, under the title block) or `"footnote"` (the form's `notes`, last block). Section notes keep no `role`.
  - Numeric `value`/`calc` cells and line items of a `percent` carry `percent: true` and `decimals` (int). `text` is rounded to `decimals` (default 1) with "%" ("85.7%"); other non-whole numbers print rounded to the element's `decimals` (default 2), trailing zeros dropped. `num` stays the stored number.
  - A `checkbox_group` cell or line item carries `ticks: [{label, ticked}]`, every option in order; `text` is "☐ A   ☑ B   ☐ C". An unanswered group still prints its boxes (all ☐).
  - The `_no` cell of a row without a number is `{kind: "value", text: ""}` (blank, not dotted).
  - A `fields` section with `print_as: "row"` is one `table` block: a column per answer headed by its label, one `data` row (Women's per district).
  - `auto` fields in sections print their server `source` (header `source` values), else the stored answer.
  - Repeating tables never print a stored `_totals` (or any `_` key) as a row.
  - Table `columns[].width` are the print weights **after fitting** (`App\Services\Export\ColumnFit`): a column whose share of the page is narrower than its longest word (a header word, or a figure such as "493,827,120", measured with the PDF's font) gets that width, taken from the columns with room to spare; when header words and figures together are wider than the page, the figures keep their width and the header words share what is left (they wrap); only when the figures alone are wider than the page do the columns share it by need. The app draws the weights as given, so its paper view keeps the PDF's proportions.
  - A saved title translation that still starts with the section letter ("A. …") loses that prefix, in the paper model and in every definition sent to the app.
- **PDF:** tables use a fixed layout (the column weights decide widths, long words and numbers wrap), so no column falls off the page (D44); a section title, a table header and its first three rows stay together, a totals row stays with the last row; line labels get one colon (none added after ':' or '.'); `@page` reads `page.size`.
- **Excel:** a percent cell is the number with the format `0.0"%"` (its `decimals`).
- **`GET /submissions/{id}/suggestions`:** the source is read as its paper view shows it to the caller: items hidden by the source's `visible_if` read as blank, and the caller's section cut applies (routing, D27, and the D2 giving cut). A mapping into a section the caller may not see suggests nothing. A suggestion taken from a giving section writes one `giving.view` audit row per source report (context `suggestions`).
- **Definitions republished** (new versions through `FormSeeder`; reports on older versions keep theirs):
  - D9 spellings from `docs/paper-forms/INVENTORY.md` #3 to #47 in `secretary_stats_q`, `church_tithe_q`, `stewardship_q`, `digital_media_q`, `church_monthly`, `personal_ministries_q`, `development_h`, `youth_q`, `womens_ministries_q` (the paper's wording stays in `_notes.label_source` / `_notes.title_source`).
  - D3 sign-off in place of typed names: removed `district_monthly` `n.n_leader_name`, `sabbath_school_q` `l.l_leader_name`, `land_q` `g.signature`, `development_h` `sign.district_leader`, `stewardship_q` `church.*.sign.coordinator_name` and `church.*.sign.district_leader_name`. The declaration ticks of District Leader N and Sabbath School L are labelled "Confirmed" (the certification prints once, as `static_text`). Stewardship prints a sign-off (`submitter`, "District Leader") at the end of every church sheet, inside the `church` block (`church.*` inner section `sign_off`); the report-level `sign_off` section is gone.
  - `district_monthly` A: `a_leader_name`, `a_district`, `a_zone`, `a_submission_date` read `pastor.name`, `district.name`, `zone.name`, `submission.date`.
  - `youth_q` A numbered 1, 2, 3 (the second investitures row unnumbered).
  - `womens_ministries_q`: `report` has `print_as: "row"`.

### Phase 4 Lead decisions round (built; L120–L132)
- **QR code (L132, D13, D86).** The paper model has a top-level `qr: {url, svg} | null` (field table above), in `GET /submissions/{id}/paper` and in `paper` of `GET /verify/{token}`. The app draws `svg` as it is (it is safe markup, black on white, sized by its container).
  - **PDF:** the footer of every page is the QR code (14 mm square) beside the footer line (reference, version, "Verify at FRONTEND_URL/verify/<code>", Edited badge). The QR code is no longer drawn in the letterhead. To hold it, `page.margins_mm.bottom` is at least 18 mm (a form asking less, such as 10 mm, prints with 18 mm at the foot); the model carries the effective margin.
  - **Excel:** no image; the footer note adds the line "QR code of this version: <url>".
  - `footer.verify.path` stays `/v/<code>` (the app's verify page; `/verify/<code>` opens the same page).
  - `FRONTEND_URL` is required in production (`docs/deployment.md`).
- **`GET /submissions/{id}`** adds `received_by: {id, name} | null`: who marked the report received (the paper's "Date received"), null until then (L123).
- **Truthiness (L121).** In formulas and `visible_if` the text `"0"` is truthy (a non-empty string), and `$key` of a list-valued field (`checkbox_group`, `multi_choice`) is its list: `[]` falsy, a non-empty list truthy. Shared cases: `tests/visibility-vectors.json` (root) and `tests/formula-vectors.json`.
- **Hidden items in calculations (L122).** A calculated field, a calculated column and a table's `_totals` read hidden items (section, field, matrix row, column) as blank. Stored inputs keep their values (D45); the totals change back when the item shows.
- **Definitions republished** (new versions through `FormSeeder`; keys unchanged, older reports keep their versions):
  - `stewardship_q` (L124, D3): `church.*.sign.treasurer_name` removed; the inner `sign_off` after "Signatures and Rubber Stamp" has the entries `pastor` ("District Leader") and `treasurer` ("Local church Treasurer") in place of `submitter`.
  - `development_h` (L125, L127): `projects.p_q` reads "fundraisers"; the Development Director and Treasurer stay typed names, the District Leader the only `sign_off` entry.
  - `womens_ministries_q` (L127): "Reclaimed Members" and "Training Seminars" (keys `reclaimed`, `training_seminars`).
- **Print rules (L129)** are written down for the app in `docs/form-definition-v2.md` 8.3a (page box, footer band, font and sizes, row heights, page-break rules).

### Phase 4 review round 2 (built; R1, R3, R11)
- **Table size and header height (R1, D44 "choose the smallest readable font").** `App\Services\Export\ColumnFit` measures each table with the PDF's font metrics. When the figures (the widest word of every cell and totals cell) do not fit across the body width at `page.font_pt`, or the header rows would be taller than a third of the body height, the table prints one point smaller, down to 8 pt; the table block then carries `font_pt` (header and cells alike). Absent `font_pt` means `page.font_pt`.
  - When even at that size the header rows and the first three data rows are taller than the body height, the block has `repeat_header: false`: the header prints once, above the first rows, and the rows flow onto the next pages without it. Otherwise `repeat_header` is true and the header repeats on every page as before.
  - When the header words and the figures together are wider than the page, the figures keep their width and the room left goes to the columns whose header must wrap either by each header's shortfall (as before) or evenly (each such column the same width, or its figures' width if wider), whichever gives the shorter header.
  - Line pitch in the PDF: dompdf sets lines `line-height` (1.25) times the font's own height apart; DejaVu Sans is 1.28 em high, so a line is 1.6 x the size (16 pt at 10 pt, 12.8 pt at 8 pt). The estimate of a header's height uses this pitch.
  - Effect on the 2026 `church_monthly` v1 reports (16 columns, landscape): the grid prints at 8 pt with its header and first churches on page 1 and the header on every page (report #5 of the acceptance data: the 40 churches on pages 1 to 4, each page with the header and rows, then the declaration and warnings on page 5; before: 6 pages, page 1 the title only, page 2 blank, a header taller than the page running over the footer on page 3, the churches from page 4).
- **Sign-off `pastor` entry (R3, L124, D3, D24).** When no pastor confirmation is recorded (`SignOffService::summary`), the entry prints the person who sent the shown version, and when, if they held a district pastor or associate pastor posting of the report's district on the day they sent it. A recorded confirmation always wins. Today this fills the "District Leader" line of every church sheet of `stewardship_q` (a district report, which records no confirmation). The `treasurer` entry still prints only a recorded treasurer confirmation, so on `stewardship_q` it stays dotted (open question to the Lead).
- **Read-only prefilled fields (R11, L82).** A field with `read_only: true` and a `prefill` (`district_monthly` A `a_organised_churches`, `a_companies`, `a_congregations`; `personal_ministries_q` `i15`) is a server value like a read-only `auto` field: `PUT /submissions/{id}` ignores a client value for it and keeps the stored one in every save mode (a full replace that leaves it out no longer drops it); when the stored value is blank (a draft an earlier save left without it), the save fills it again from the register for the period's start. Sent reports are never changed.


### Phase 4 round 3 (built; L135, D9, D44)
- **`auto_values` (L135).** `GET /submissions/{id}`, and every answer that returns the full submission (`submission` with `answers` and `definition`), adds `auto_values: {"<section key>.<field key>": string}`: for each `auto` field with a `source` in the fields, items or rows of a section the viewer sees (the definition as returned), the text the print shows for it (`App\Services\Export\PaperData::autoValues`, the same `source` values as the paper model): `pastor.name`/`submitter.name` (the sender of the latest sent version), `district.name`, `zone.name`, `church.name`, `period.label`, `period.year`, `submission.date` and `submission.received_date` (d/m/Y, conference time), `submission.reference`. A value the print leaves dotted is left out: a draft has no sender or send date yet, so on a draft `district_monthly` gives only `a.a_district` and `a.a_zone`. A form with no such field gives `{}` (an object, never a list). Header items (`definition.header`) are not included; they are the paper model's `title_block`.
  - Example (a sent `district_monthly`): `"auto_values": {"a.a_leader_name": "Pr. John Ssali", "a.a_district": "Makerere", "a.a_zone": "Kampala North", "a.a_submission_date": "15/11/2026"}`.
- **One sheet per church (D9, D44, L119 images defect 4).** The blocks of one entry of a `blocks` section (the same `block` key; one church of `stewardship_q`) form a sheet. `App\Services\Export\SheetFit` estimates its height with the PDF metrics (docs/form-definition-v2.md 8.3a). When it does not fit the room left on the page it starts on at `page.font_pt`, the sheet prints at the largest size from `page.font_pt - 1` down to 8 pt that fits, else at 8 pt with tighter lines (CSS line-height 1.0 instead of 1.25, a pitch of 1.28 x 8 = 10.24 pt). A sheet that fits at none of these prints at `page.font_pt`.
  - Every block of a fitted sheet carries `font_pt` (number; a table keeps a smaller `font_pt` of its own) and `line_pt` (number, the line pitch in points: 1.6 x `font_pt` normally, 1.28 x `font_pt` with tighter lines). A section title prints at `font_pt + 1` (h2) or `font_pt` (h3), small text at max(6, `font_pt` - 2), the ruled lines of a narrative at round(0.6 x `font_pt`, 1) mm. Absent `font_pt` means `page.font_pt`; absent `line_pt` means 1.6 x the block's size.
  - Effect: a stewardship report of 4 churches prints on 4 pages (before: 2 pages a church, the sign-off alone on the second). With the test data of `PaperPagingTest` (the demo answers) the first church, under the letterhead, prints at 8 pt with tighter lines and the others at 9 pt.
- **A sign-off never starts a page alone.** The PDF moves a `sign_off` block to the next page with at least the last row or item before it (and, by the existing rules, that block's heading); a sign-off never splits. A sign-off section with its own title stays with the section before it.
- **Grid row labels (ColumnFit).** In a `matrix` or `church_table` whose `row_label_column` has no `width`, the row-label column takes the room the other columns do not use (no other cell or header wraps more than before), up to its widest label, so labels such as "Stewardship Sabbath conducted" print on one line. The fitted widths are in the columns' `width` weights as before. A row label with a definition `width` (the paper's) is not widened.


## Phase 2B: structure (2026-12-24)

Design: `docs/p2/DESIGN.md` section 10 (L17–L22). Lead decisions proposed while building it (D84): L62–L73 below, for the owner's review. Permission `structure.manage` (IT admin) for every `/admin/structure/*` route; officers keep `structure.rename`, pastors their own district's church register (phase 1 rules, unchanged).

### Placements, retirement and "the structure on a date"
- Every church has dated **placements** (`church_placements`: district, `from_date` inclusive, `to_date` exclusive or null) and every district has dated **zone placements** (`district_placements`). Existing churches and districts start with one open placement from the conference's earliest period start (the "epoch"). `churches.district_id` and `districts.zone_id` stay as the placement in force **today** (fast reads).
- **Listed on a date T**: a church belongs to district D on T when its placement valid on T is D and it is not retired on T (`retired_on` null or after T); a district belongs to zone Z on T the same way; a zone is listed when not retired on T. **A period lists what is listed on its start date** (L17). Every reader that lists the churches of a district or the districts of a zone for a period follows this rule: the district church grid (`/districts/{id}/overview`, `/church-grid`, `/churches/{church}/monthly`), the rows a new draft starts with ("rows from data"), church counts by type (`church_count.*` prefills, formula counts), `districts_in_zone`, the "every church filled" rule, church-level subjects (which churches a pastor may fill for that period, and the district and zone stored on the draft), `GET /reports/church-figures`, `GET /dashboard` (district, zone and church breakdowns at the selected quarter's start), `GET /reports/districts`, the grouped `GET /submissions` roster, reminders, the overdue sweep, `POST /admin/reminders` and the assembled zone export. Lists with no period (pickers, the registration directory, "Postings to fix", `GET /churches`) use today.
- When nothing moves or retires, every answer is the same as in phase 1 (tests prove it).
- **Sent reports are never rewritten.** A report keeps the district and zone it was made under. Reading the previous report of the same subject (carry-forward, statistics, monthly sums) follows the subject (`district:<id>`, `zone:<id>`, `church:<id>`), so a moved church or district keeps its history.
- **`active` and `status` (L64).** `retired_on` is the only stored state. `churches.active` and `districts.status` are removed from the database; every payload that sent them still sends them, derived: church `active` = not retired today; district `status` = `active` | `retired`.

### The date rule for moves, retirements and restores (L18, L63)
`min_date` = the latest of: the start of the item's placement in force today, and the day after the start of the latest period that has a **sent report** (submitted or returned, `first_submitted_at` set) of anything the change touches:

| Change | Reports that set `min_date` |
|---|---|
| Church moves district A → B | the church's own reports; district reports of A and of B |
| District moves zone A → B | the district's reports; its churches' own reports; zone reports of A and of B |
| Church retires or is restored | the church's own reports; its district's reports |
| District retires or is restored | the district's reports; its churches' own reports; its zone's reports |
| Zone (or station) retires or is restored | the zone's reports |

A date earlier than `min_date` answers `422 date_too_early {min_date, blocked_by: [{submission_id, form: {key, title}, period: {id, label}, subject: {type, id, name}, status}]}` (at most 10 rows; no report content). `suggested_date` (previews) = the later of `min_date` and the first day of the current month (conference timezone).

**What follows the change.** For every period starting on or after the date:
- **Drafts** (`status = draft`) follow: a moved church's own drafts take the new district and its zone; a moved district's drafts and its churches' own drafts take the new zone. A moved church's row leaves the old district's drafts (church tables and blocks, with its row status) and joins the new district's draft of the same form and period with its values; when the new district has no draft yet and the row holds any value, that draft is started for it (no prefilled user name). A restored church's empty row is added to its district's drafts; a retired church's row is removed from them. A new church's empty row is added to its district's open drafts.
- **Sent and returned reports stay** where they were sent (the rule above guarantees none of them is for such a period).
- A move dated today or earlier changes the current placement at once; a later date is applied by the scheduler (`structure:apply-moves`, **hourly**: for each conference it applies the moves whose `from_date` is on or before that conference's today in its own timezone, so a move takes effect within the hour after the conference's midnight; idempotent; L84), audited `church.move_applied` / `district.move_applied` with user null and `from_date` = the first day of the placement now in force (not the day the run happened). Each item is applied in its own transaction: one that fails is logged (ids and error class only, no report content) and tried again on the next run, the others still apply.
- A move cuts the timeline at its date: later placements (a pending move) are replaced; adjacent placements with the same parent merge. Moving back to the current parent with the pending date therefore cancels a pending move.

### Types (L20, L65)
`structure_types`: `level` `church` | `district`, `key` (`/^[a-z][a-z0-9_]{0,15}$/`, unique per level and conference, never reused, never changed), English `name`, `sort`, `retired_on`. Seeded church types: `organised` "Organized church", `company` "Company", `branch` "Sabbath School branch"; no district types (districts have an optional `type`). A retired type stays on the records that have it (and may be kept on them when they are edited) but cannot be chosen for a new church or district or a type change (`422 type_retired`); an unknown key is `422 validation_failed` on `type`. Luganda names: `term` translations `church_type.<key>` and `district_type.<key>` on `PUT /admin/translations` (English names are changed on the types endpoints, so `church_type.*` and `district_type.*` in `en` are refused there, like `department.*`). `GET /i18n/en` `term` adds `church_type.<key>` and `district_type.<key>` for every type (retired included); the translations version changes when a type is added, renamed, retired or restored.

### Objects
- **zone** `{id, code, name, type: zone|station, sort, retired_on, status: active|retired}`
- **district** `{id, zone_id, zone, name, type, type_name, retired_on, status: active|retired, pending_move: {zone_id, zone, from_date}|null}` (`type` a district type key or null; `zone` the name)
- **church** `{id, district_id, district, zone_id, zone, name, type, type_name, sort, location, contact_name, contact_phone, contact_email, retired_on, active, pending_move: {district_id, district, from_date}|null}`. `contact_name`, `contact_phone` and `contact_email` are filled only for people who maintain or oversee the church (L81): holders of `structure.manage`, officers (`reports.view.all`), the pastors (district and associate) posted to the church's current district and the church's own treasurers; for everyone else these three keys are null (the keys stay). `location` is sent to every signed-in reader of the object.
- **type** `{id, level, key, name, sort, retired_on, in_use}` (`in_use` = records of that type, retired records included)

`retired_on` is a date or null; `status`/`active` are today's state.

### `GET /admin/structure/tree?on=&include_retired=0|1&search=`
Zones (and stations) → districts → churches as listed on `on` (`Y-m-d`, default today): `{on, zones: [zone + {districts: [district + {churches: [church…]}]}], unplaced: {districts: [...], churches: [...]}, warnings: [code], counts: {zones, stations, districts, churches}}`. Retired items are left out unless `include_retired=1` (then shown with `retired_on`, under the parent they were in). `unplaced` holds items with no placement on `on` (created from a later date, or in a gap). `search` (case-insensitive, literal) keeps the zones, districts and churches whose name or code matches, with their parents. Order: zones by `sort`, then `id`; districts and churches by name. `warnings`: `multiple_stations` when more than one station is listed (L22).

### Zones (and the station)
- `POST /admin/structure/zones {code, name, type: zone|station, sort?, acknowledge_warnings?}` → `201 {zone, warnings}`. `code` `/^[A-Z0-9]{1,16}$/` (upper-cased on save), unique among the conference's zones (retired included): `422 zone_code_taken`. `name` 1–200.
- `PUT /admin/structure/zones/{id} {code?, name?, type?, sort?, acknowledge_warnings?}` → `{zone, warnings}`.
- A zone saved as a station while another station is listed answers `409 structure_warnings {warnings: ["multiple_stations"]}` until `acknowledge_warnings: true` (then saved; `warnings` repeats the code) (L22, D31 style).
- `POST /admin/structure/zones/{id}/retire/preview {retired_on}` and `POST /admin/structure/zones/{id}/retire {retired_on}`; `POST /admin/structure/zones/{id}/restore {from_date?}`. See "Retire and restore".

### Districts
- `POST /admin/structure/districts {zone_id, name, type?, from_date?}` → `201 {district}`. `name` 1–200, unique in the zone among districts placed there today or later (retired included): `422 district_name_taken`. `zone_id` a zone that is not retired and has no retirement date (`422 parent_retired` for a retired zone or one retiring later, L83). `from_date` (default the epoch): the first day the district is listed.
- `PUT /admin/structure/districts/{id} {name?, type?}` (`type` null clears it). A new name must be free in every zone the district is placed in from today on: its zone and the zone of a pending move (`422 district_name_taken`).
- `POST /admin/structure/districts/{id}/move/preview {zone_id, from_date}` → the move preview; `POST /admin/structure/districts/{id}/move {zone_id, from_date}` → `{district, applied: true|false (false = waits for its date), preview}`. Refused: `422 same_parent` (the district is already in that zone on that date), `422 parent_retired` (the zone is retired or retires later), `422 item_retired`, `422 date_too_early`, `422 district_name_taken`.
- Retire / restore as below.

### Churches
- `POST /admin/structure/churches {district_id, name, type, sort?, location?, contact_name?, contact_phone?, contact_email?, from_date?}` → `201 {church}`. `name` 1–200, unique in the district (the district's churches today plus any moving in): `422 church_name_taken`. `district_id` a district listed from `from_date` on for good: retired, or retiring later, is `422 parent_retired` (L83). `type` an active church type. `location` ≤ 200, `contact_name` ≤ 120, `contact_phone` (normalised like account phones, else `422 invalid_phone`), `contact_email` an email ≤ 191; all optional, `""` clears. `from_date` default the epoch.
- `PUT /admin/structure/churches/{id} {name?, type?, sort?, location?, contact_name?, contact_phone?, contact_email?}` → `{church}`. A new name must be free in every district the church is placed in from today on: its district and the district of a pending move (`422 church_name_taken`).
- `POST /admin/structure/churches/{id}/move/preview {district_id, from_date}`; `POST /admin/structure/churches/{id}/move {district_id, from_date}` → `{church, applied, preview}`. Same refusals as districts (`church_name_taken` instead of `district_name_taken`).

**Move preview** (200, no change saved):
```json
{ "item": {"kind": "church", "id": 41, "name": "Kasubi Church"},
  "from": {"id": 2, "name": "Makerere"}, "to": {"id": 7, "name": "Masaka"},
  "from_date": "2026-12-01", "min_date": "2026-10-02", "suggested_date": "2026-12-01",
  "allowed": true, "refusal": null, "applies": "now",
  "moves":  {"drafts": {"count": 2, "items": [{"submission_id": 90, "form": {"key": "church_monthly", "title": "…"}, "period": {"id": 12, "label": "Q4 2026"}, "subject": {"type": "district", "id": 2, "name": "Makerere"}, "status": "draft", "how": "row"}]}},
  "stays":  {"sent": {"count": 14, "items": [ …same shape, at most 10… ]}, "earlier_drafts": {"count": 0, "items": []}},
  "blocked_by": [],
  "postings": [{"posting_id": 5, "user": "J. Pastor", "position": "associate_pastor", "code": "church_outside_district"}],
  "children": {"churches": 12} }
```
`refusal`: the error code the move would answer (`date_too_early`, `same_parent`, `parent_retired`, `item_retired`, `church_name_taken` (church moves), `district_name_taken` (district moves), `validation_failed`), null when `allowed`; the preview and the move run the same checks in the same order. `applies`: `now` (date today or earlier) or `on_date`. `how`: `subject` (the draft's own district or zone changes) or `row` (a church row moves between district drafts). `stays.sent`: sent reports of the item and of the old parent (for a church: the church's own and the old district's reports) that stay; `earlier_drafts`: drafts of periods that started before the date (they stay). `blocked_by`: sent reports for periods starting on or after the date (non-empty → `allowed: false`, and the move would answer `422 date_too_early`). `postings`: current postings that will point at a church outside its district after the move (D31; fixed with the transfer tool, never changed by the move). `children` (district moves): churches that move with the district. Lists carry form titles, period labels, subjects and statuses only, never report content.

### Retire and restore (L19)
- `POST /admin/structure/{zones|districts|churches}/{id}/retire/preview {retired_on}` → `{item, retired_on, min_date, suggested_date, allowed, refusal, blocked_by, active_children: {count, items: [{kind, id, name}]}, drafts: {count, items}}` (`drafts`: draft rows or drafts that leave lists from that date).
- `POST /admin/structure/{zones|districts|churches}/{id}/retire {retired_on}` → `{zone|district|church}`. `retired_on` (`Y-m-d`, required) is the first day the item is no longer listed. Refused: `422 already_retired` (already retired on or before `retired_on`; an item retired from a later date may be retired from an earlier one, the audit `before` then holds the old date), `422 date_too_early`, `422 has_active_children {count, items}` (a zone or district with children still listed on or after that date: districts of the zone, churches of the district; move or retire them first). A retired church's row is removed from its district's drafts of periods starting on or after the date; its own drafts stay.
- `POST /admin/structure/{zones|districts|churches}/{id}/restore {from_date?}` → the item. When `retired_on` is still in the future (today, conference time, is before it) the restore **cancels the scheduled retirement** instead (L86): `retired_on` becomes null, `from_date` is ignored, no date rule, audit `<kind>.retire_cancelled`, a church's draft rows come back. `from_date` (default `min_date`) is the first day it is listed again; the periods between `retired_on` and `from_date` keep not listing it (for churches and districts the placement gets a gap; a zone has no placements, so a restored zone is listed again on every date). Refused: `422 not_retired`, `422 date_too_early`, `422 parent_retired` (the district or zone it comes back under must be listed on every day from `from_date` on: a retired parent, or one retiring later, is refused; restore the parent or cancel its retirement first, L83).
- Retired items stay on past reports, in filters for past periods and in history. Rows are never deleted.
- Types: `POST /admin/structure/types/{id}/retire` (retired from today) and `POST /admin/structure/types/{id}/restore`; no date rule (types do not change which churches a period lists).

### Types
- `GET /admin/structure/types?level=church|district&include_retired=1` → `{data: [type]}` ordered by `sort`, then `name`.
- `POST /admin/structure/types {level, key, name, sort?}` → `201 {type}`; `422 type_key_taken` (also for a retired type's key). The church type key `congregations` is reserved (it names the count of every church, L82): `422 validation_failed` on `key`.
- `PUT /admin/structure/types/{id} {name?, sort?}` → `{type}` (the key never changes).

### History (L21)
`GET /admin/structure/{zones|districts|churches|types}/{id}/history` → `{item, placements: [{parent: {id, name}, from_date, to_date}], data: [{id, action, at, by: {id, name}|null, before, after, from_date|null, retired_on|null}]}` newest first, from the audit log of that item (phase 1 `church.create` / `church.update` entries included; `before`/`after` null on entries written before phase 2B). `placements` only for churches (districts) and districts (zones). Every create, edit (including officers' renames and pastors' register edits), type change, move, scheduled move, retire and restore of a zone, district, church or type writes one audit entry with `before` and `after` (the changed fields only: `code`, `name`, `type`, `sort`, `location`, `contact_*`, `district_id`/`zone_id` with names, `retired_on`, `from_date`). In the history response each `before`/`after` keeps the ids and adds the names beside them: `district_id` → `district`, `zone_id` → `zone`, `type` → `type_name` (for example `{"district_id": 2, "district": "Makerere"}`, `{"type": "company", "type_name": "Company"}`); a name is null only when the row is gone. Actions: `zone.create|update|retire|restore`, `district.create|update|move|move_applied|retire|restore`, `church.create|update|move|move_applied|retire|restore`, `structure_type.create|update|retire|restore`, and `zone|district|church.retire_cancelled` (L86). (The import's `churches.import` summary is an audit entry of its own, not part of any item's history.)

### Officers and pastors (phase 1 rights, now audited with before and after)
- `GET /churches?district=&active=`: unchanged, today's register; rows add `zone_id`, `type_name`, `retired_on`, `location`, `contact_*`, `pending_move`. `active` is derived (filter `active=1` keeps churches not retired today). The response adds `meta: {types: {church: [{key, name, retired_on}], district: [{key, name, retired_on}]}}`, every type of the conference by sort, for anyone who may pick a type (pastors, officers); a type with `retired_on` set (today or earlier) is shown on records that have it but not offered for new choices. The admin types endpoint stays `structure.manage`.
- `POST /churches {district_id, name, type, active?, sort?, location?, contact_*?}`: pastors for their own district, the IT admin anywhere (unchanged). `type` must be an active church type. `active: false` creates it retired from the epoch (never listed, as in phase 1).
- `PUT /churches/{id} {name?, type?, active?, sort?, location?, contact_*?, district_id?, from_date?}`: officers name and type anywhere; pastors their own district's churches (all fields but `district_id`); `district_id` (IT admin only, as before) is a move from `from_date` (default `suggested_date`: the first day of the current month, or `min_date` when that is later). `active: false` retires the church from `suggested_date` (it leaves the current month's grid as in phase 1 unless that month was sent; earlier months keep it); a church already retired from a later date has that date moved to `suggested_date`; one already retired on or before `suggested_date` is left as it is (the answer's `active` is its real state today: still `true` until its `retired_on` when that is in the future). `active: true` restores it from `min_date`. The whole update is one transaction: when any part is refused (a name, the move, the retirement), nothing is saved. Audit `church.update` (or `church.retire` / `church.restore`), meta adds `before`, `after`; a move keeps the phase 1 keys `from_district_id`, `to_district_id` and adds `from_date`.
- `PUT /districts/{id} {name?, type?}` (new): officers (`structure.rename` with `reports.view.all`) and the IT admin rename a district or change its type (D29). Same rules and audit as `PUT /admin/structure/districts/{id}`. Others `403`.
- `POST /admin/churches/import`: `type` must be a church type key (retired types only for rows that already have it); an existing church's `active` column `0` retires it from `suggested_date` (as `PUT /churches` `active: false`), `1` restores it from `min_date`; new rows with `0` are created retired from the epoch. One audit entry per changed church (before and after) besides the `churches.import` summary (which adds `drafts`: the district drafts that got the new churches' empty rows). The dry run makes the same changes as the commit and rolls them back, so it refuses exactly the rows the commit refuses; each row is applied on its own, and a row the structure rules refuse (for example `parent_retired` for a retired district, `church_name_taken`) is `ok: false` with the message in `errors` and the code in the new `error_codes` list (`validation_failed` for the file checks), and is skipped by the commit (`stats.skipped`).

### Directory and postings
- `GET /directory/registration`: zones (and stations) and districts listed today; each district adds `churches: [{id, name}]` (listed today, by name), for the D25 cascade (associate pastors and treasurers pick a church). Only items listed today appear (retired zones, districts and churches, and churches moved away, are left out). `POST /auth/register` church step: `church_id` is required for `church_treasurer` / `assistant_treasurer` (D37, D39; else `422 church_required`) and optional for `associate_pastor` (D24, D25; stored on the district posting, as the IT admin's account form does; a church not listed in the chosen district today answers `422 church_not_in_district`); it is ignored for `district_pastor`. A retired district answers `422 district_not_in_zone`; a treasurer's retired church `422 church_required`.
- `GET /directory/org`: unchanged shape, every zone and district (retired included); zones add `retired_on`, `status`; districts add `retired_on`, `type`; district `status` is derived (`active` | `retired`).
- `GET /admin/postings/to-fix`: retired zones, districts and churches are left out of the vacancy rows; adds code `church_outside_district` for current postings whose church is not in the posting's district today (after a church move), and code `post_retired` (`expected: 0`, with `posting_id`, `user`, `target` the retired church, district or zone) for current postings whose post is retired today (L83).
- `POST /admin/postings` (and the transfer tool, the user form and the org screens, all through the same service): a new posting to a district, church or zone retired on the posting's first day (or today, when later) is `422 item_retired {field}` (L83).

### Reports and retired structure (L83)
- `POST /forms/{key}/periods/{period}/draft`: an existing report of the subject for that period is returned as before (found by subject, whatever zone or district it was stored under). A **new** one is refused with `422 subject_retired` when the subject (church, district or zone) is not listed on the period's start date; reports of periods before the retirement still start and existing drafts still open and save. A treasurer with several churches gets the church listed on the period's start as the default.
- `GET /my/forms` and `GET /me/summary` (`reports_due`): a period with no report of the subject is left out when the subject is not listed on its start (nothing can be started); reports are matched by subject (`subject_key`), so a district that moved zone still sees its report of a period that started before the move.
- Church counts (`church_count.<key>` prefills and `church_count('<key>')` in formulas, L82): one count per church type of the conference (seeded `organised`, `company`, `branch`; new types too; 0 when none is listed) and `congregations` = every church listed in the district on the period's start.

### Errors (new)
`422 date_too_early {min_date, blocked_by}`, `422 same_parent`, `422 parent_retired`, `422 item_retired`, `422 already_retired`, `422 not_retired`, `422 has_active_children {count, items}`, `422 type_retired`, `422 type_key_taken`, `422 zone_code_taken`, `422 district_name_taken`, `422 subject_retired` (new draft for retired structure), `409 structure_warnings {warnings}`. Field errors use `422 validation_failed` as usual. The data in braces is in `error.details` of the usual envelope `{error: {code, message, details}}`, for example `{"error": {"code": "date_too_early", "message": "That date is too early: a report already sent would change. The earliest date is 2026-11-02.", "details": {"min_date": "2026-11-02", "blocked_by": [ … ]}}}`, `{"error": {"code": "has_active_children", "details": {"count": 3, "items": [{"kind": "church", "id": 9, "name": "…"}]}}}`, `{"error": {"code": "structure_warnings", "details": {"warnings": ["multiple_stations"]}}}`. The other codes carry `details: {field}` when a field is at fault (for example `{"field": "district_id"}`), else `null`.

### Lead decisions taken while designing 2B (D84, for the owner's review)
- **L62. The date rule.** "Earliest open period" (L18) is made exact: a change may not be dated on or before the start of a period that already has a sent report of anything the change touches (table above). Reason: sent reports are never rewritten, and every list of a period reads the structure on its start date, so a period with a sent report must keep seeing the old structure.
- **L63. Dates are chosen; phase 1 routes take the earliest allowed date.** The structure console requires the date (the preview suggests one). `PUT /churches` `district_id` / `active` and the import's `active` column, which had no date in phase 1, use `suggested_date` (the first day of the current month, or `min_date` when later): the change reaches the current month as in phase 1, and earlier months keep the church where it was (phase 1 rewrote them; dated placements need not). A restore without a date uses `min_date`, which undoes the retirement without a gap.
- **L64. `retired_on` is the only stored state.** `churches.active` and `districts.status` are dropped (data moved: inactive rows are retired from the epoch, so they stay out of every list as before); payloads still carry them, derived.
- **L65. Type keys never change and are never reused.** Records store the key; renaming changes the name only.
- **L66. Drafts follow, rows too.** A moved church's row goes with it into the new district's draft (started for it when the row holds values), so nothing typed is lost; a retired church's row leaves the drafts from its date.
- **L67. A move cuts the timeline.** A later pending move is replaced; moving back with the same date cancels it. No separate cancel route.
- **L68. Restore leaves a gap.** Periods between retirement and restoration keep not listing a church or district. Zones have no placements: a restored zone is listed on every date again.
- **L69. Church location and contacts** (D29): optional `location`, `contact_name`, `contact_phone`, `contact_email` on churches.
- **L70. Officers rename districts** with the new `PUT /districts/{id}` (D29); zones are renamed by the IT admin only.
- **L71. Registration lists churches** per district (`GET /directory/registration`) for the D25 cascade.
- **L72. Zone leaders' report access is unchanged.** Who may read a report still follows the stored zone of the report and today's districts of the zone (phase 1); only lists and counts for a period follow the dated placements.
- **L81. Church contacts are for those who maintain or oversee the church.** `contact_name`, `contact_phone`, `contact_email` are sent only to `structure.manage`, officers (`reports.view.all`), the pastors posted to the church's current district and the church's treasurers; others get null. `location` stays visible to signed-in readers.
- **L82. Church counts by type are data** (D80, rule 10): a `church_count.<key>` for every church type key and `church_count.congregations` = every listed church; existing prefills (`organised`, `company`, `branch`, `congregations`) keep working.
- **L83. No new work on retired structure.** A new draft for a church, district or zone not listed on the period's start is `422 subject_retired` (existing drafts and earlier periods still work); new postings to retired structure are `422 item_retired`; a treasurer's default church for new work is one listed on the date; current postings on retired posts are listed to fix (`post_retired`). A listed church or district may only be placed (created, moved, restored) under a parent listed for good from that date.
- **L84. Scheduled moves apply hourly in each conference's time** (`structure:apply-moves` hourly; moves with `from_date` ≤ the conference's today; idempotent). Still one cron line on shared hosting.
- **L85. Move targets and "add child" offer only items with no retirement date** (app side): a district, zone or station with any `retired_on`, even a future one, is not offered as a move target or as the parent of a new church or district, consistent with L83's `parent_retired`.
- **L86. Restoring an item whose retirement is still to come cancels it.** `POST /admin/structure/{zones|districts|churches}/{id}/restore` when today (conference time) is before `retired_on`: `retired_on` is cleared, no date rule (no period has stopped listing it yet), audited `<kind>.retire_cancelled` with `before: {retired_on}` and `after: {retired_on: null}`; the church's rows come back into the drafts the retirement had removed them from (periods starting on or after that date). The parent must still be listed for good from that date (`422 parent_retired`, L83). `422 not_retired` stays for items with no `retired_on`.
- **L73. Giving by name for a moved church** keeps the phase 1 rule (the church's current district's pastors, its treasurers, the officers); reports sent before the move are read by the new district's pastors too. Open for the owner.

## Phase 2A: settings, configuration and translations (2026-12-23)

Design: `docs/p2/DESIGN.md` (L2–L16). Everything CUC-specific is data: the registry in code holds neutral defaults only; CUC's values are written by migration `2026_12_23_300002` and by `DatabaseSeeder`.

### Settings registry (`App\Support\Settings\Registry`)
One list of keys. `stored` = where the value lives: `row` (a `settings` row, JSON) or a `conferences` column. `next` = a change applies from the next period of that cycle (D33-style), never to a period already open.

| Key | Group | Type and rule | Neutral default | Public | Stored | Next |
|---|---|---|---|---|---|---|
| `org.name` | organisation | string 1–200 | (required) | yes | `conferences.name` | |
| `org.short_name` | organisation | string 0–32 | `""` | yes | row | |
| `org.app_name` | organisation | string 1–60 | `"Reporting"` | yes | row | |
| `org.logo` | organisation | read-only URL or null (set with `POST /admin/settings/logo`) | null | yes | `conferences.logo_path` | |
| `org.reference_prefix` | organisation | string 0–32, tokens `{short_name}` `{name}`; the result keeps only `A–Z 0–9 -` (upper-cased) and at most 32 characters: PUT refuses a prefix longer once filled (with the name and short name of the same save), and a later rename that makes it longer cuts it to 32 | `""` = the conference slug upper-cased | no | row | |
| `org.letterhead.address` · `.phone` · `.email` · `.website` | organisation | strings 0–200 · 0–40 · email or `""` · `http(s)` URL or `""` | `""` | yes | row | |
| `pdf.office_use_label` | organisation | string 0–120, tokens | `"— for office use"` | no | row | |
| `pdf.footer_text` | organisation | string 0–200, tokens; the PDF adds ` — reference <no>.` | `"Generated from the reporting system"` | no | row | |
| `calendar.timezone` | calendar | IANA zone name | `config('app.timezone')` (UTC) | no | row | |
| `calendar.week_start` | calendar | `sunday` (Sunday–Sabbath) \| `monday` (Monday–Sunday) | `sunday` | no | row | weekly |
| `calendar.fiscal_year_start_month` | calendar | 1, 4, 7 or 10 (changed, L193: a fiscal year starts on a quarter; `options: [1, 4, 7, 10]`) | 1 | no | row | annual |
| `calendar.cycles` | calendar | non-empty subset of `weekly, monthly, quarterly, biannual, annual` (read by the form builder, phase 5) | all five | no | row | |
| `reporting.starts_on` | calendar | type `date`: `YYYY-MM-DD` or null (rules `nullable`, `date_format:Y-m-d`); a period that ends before it is not expected (L215.2) | null (every period counts) | no | row | (applies at once) |
| `money.default_currency` | money | an active currency code of the conference | — | no | `conferences.default_currency` | |
| `money.denominations` | money | `{CODE: [number…]}`; CODE a currency of the conference; ≤ 30 positive values each, no repeats, stored highest first | `{}` | no | row | |
| `money.fund_columns` | money | ≤ 40 × `{key: /^[a-z][a-z0-9_]{0,31}$/ unique, label: {en (required), lg?}, kind: trust\|local, order: int, active: bool}`; nothing reads it yet (L4) | `[]` | no | row | |
| `languages.enabled` | languages | non-empty subset of `en, lg`, must hold the default | `["en"]` | yes | row | |
| `languages.default` | languages | one of the enabled languages | — | yes | `conferences.default_language` | |
| `dashboard.figures` | dashboard | figure sources, below | `{}` | no | row | |
| `exports.assembled_forms` | exports | list of form keys with a published version that is, or was, zone-subject (p4 B2) | `[]` | no | row | |
| `session.idle_timeout_minutes` | session | integer 5–1440 | 120 | no | row | |
| `backups.file_prefix` | backups | `/^[a-z0-9][a-z0-9-]{0,39}$/` | `"backup-"` | no | row | |
| `backups.retention` | backups | integer 1–100 | 10 | no | row | |

CUC's values (migration and seeder): short name `CUC`, app name `CUC Reporting`, reference prefix `{short_name}`, office-use label `— for {short_name} office use`, footer `Generated from the {short_name} reporting system`, timezone `Africa/Kampala`, languages `en, lg`, UGX denominations `50000, 20000, 10000, 5000, 2000, 1000, 500, 200, 100, 50` (L5), backup prefix `cuc-backup-`, assembled forms `womens_ministries_q`, the figure sources below. Letterhead lines and fund columns stay empty until the owner fills them.

**Figure sources (`dashboard.figures`, D81, L9).** An object `{<figure>: {form_key, field_key?, row_key?}}`; the code names figures, never forms or fields. A figure missing from the object reads as "no data" (zeros and empty lists, as when a form does not exist).

| Figure | Kind | Needs | Read by | CUC source |
|---|---|---|---|---|
| `membership` | number | form + numeric field | dashboard KPI, trends, by zone / church; church figures `members` | `secretary_stats_q` · `stats.6` |
| `baptisms` | number | form + numeric field | dashboard KPI (fiscal year to date), trend; church figures | `secretary_stats_q` · `stats.4a` |
| `seventh_sabbath` | number | form + numeric field | church figures | `secretary_stats_q` · `stats.16b` |
| `tithe_received` | money | form + currency field | dashboard KPI, by zone / church; church figures | `church_tithe_q` · `tithe.total_received` |
| `tithe_remitted` | money | form + currency field | by zone / church; church figures | `church_tithe_q` · `tithe.total_remitted` |
| `statistics_report` | report | form | headline submission status; church-figures access; what `stats_metric()` and the President's report counts read | `secretary_stats_q` |
| `church_grid` | report | form with a `church_table` section | district reports page (`/districts/*`, `/reports/districts`) | `church_monthly` |
| `presidents_report` | report | form | the form whose system-counted columns are computed | `church_monthly` |
| `district_monthly_report` | report | form | what `monthly_sum()` reads | `district_monthly` |

**Where a total is read (L55).** A metric field is either `scalar` (a field of a scalar layout: its total reads the metric with no row, `row_key IS NULL`) or `total` (a column of a matrix, church or repeating table with `"total": "sum"`: its total reads the `_totals` row). A table column without a totals row would always read zero, so it is not offered and is refused. `row_key` (optional, `total` fields only, `/^[A-Za-z0-9_\/.-]{1,128}$/`) reads another row of the table instead of `_totals`; it is refused on a `scalar` field. Per-church figures read the church rows as before. Validation on PUT: the figure must be in the list; the form must exist in the conference with a published version; `field_key` must be one of the figure's offered `fields` (below), i.e. a `scalar` or `total` metric field (`<section>.<field or column>`) of that form's governing (else latest) published version; `number` needs `integer`, `decimal`, `percent`, `currency` or a calculated field; `money` needs `currency`; `church_grid` needs a `church_table` section. Errors name the key `values.dashboard.figures`.

**Options of `dashboard.figures` and `exports.assembled_forms` (L55).** `GET /admin/settings` carries the eligible sources with the setting, so the screen needs no form-builder access and offers exactly what PUT accepts. Only forms of the conference with a published version count; each form is read from its governing (else latest) published version; lists are ordered by form name, then by the field's place in the definition. `form_name` is the form's display name (else its name). `label` is the field's label object from the definition (`{en, lg?}`, saved form translations applied), the same object `GET /forms/{key}` carries; `section_label` is its section's title object (or null).
**Changed shape (L193).** `options` of `dashboard.figures` is an object with one shared list of eligible fields, instead of a list of figures that each repeated every eligible field:
```json
"options": {
  "fields": [
    {"form_key": "secretary_stats_q", "form_name": "Secretary's Quarterly Statistical Report", "field_key": "stats.6",
     "label": {"en": "At End Of Quarter"}, "section_label": {"en": "Membership"}, "kind": "total", "fits": ["number"]},
    {"form_key": "church_tithe_q", "form_name": "…", "field_key": "tithe.total_received",
     "label": {"en": "Total Tithe Received"}, "section_label": {"en": "…"}, "kind": "total", "fits": ["number", "money"]}, … ],
  "figures": [
    {"figure": "membership", "kind": "number"},
    {"figure": "tithe_received", "kind": "money"},
    {"figure": "statistics_report", "kind": "report", "forms": [{"form_key": "secretary_stats_q", "form_name": "…"}, …]},
    {"figure": "church_grid", "kind": "report", "forms": [ … only forms with a `church_table` section … ]}, … ] }
```
- `fields`: every eligible metric field once (form name, then the field's place in the definition), with the keys it had before (`form_key`, `form_name`, `field_key`, `label`, `section_label`, `kind` = `scalar` or `total`) and *new* `fits`: the figure kinds it may feed, a non-empty subset of `["number", "money"]` in that order (`money` needs a `currency` field; `number` any numeric or calculated field).
- `figures`: every figure of the table above once, in that order, each `{figure, kind}`. A `number` or `money` figure offers **exactly the shared fields whose `fits` holds its `kind`** (what PUT accepts); it no longer carries `fields`. A `report` figure carries its own `forms` (unchanged) and never `fields`.
- What changed for the app: read `options.figures` (was `options`), and for a field figure filter `options.fields` by `fits` (was `options[i].fields`). `exports.assembled_forms` carries `options: {"forms": [{"form_key", "form_name"}]}`: the zone-subject forms with a published version (what PUT accepts).

**Applies from the next period.** `calendar.week_start` takes effect from the first weekly period that starts after today, `calendar.fiscal_year_start_month` from the first annual period that starts after today (the start of the next fiscal year). Already generated periods of that cycle starting on or after that date are re-dated (soft-deleted and generated again); when one of them already has a report the change is refused with `422 period_in_use`. A changed fiscal year start leaves one short transition year (from the old year's end to the first start month after it). Weekly periods stay one per Sabbath (`number` and label unchanged); `monday` dates them Monday to Sunday. A week ends on its Sabbath (`sunday`) or the day after (`monday`), by the rule in force on that Sabbath, and starts the day after the previous week ends, so no day is in two weeks or in none. The week a change takes effect is a transition week: **8 days, Sunday to Sunday** (`sunday` → `monday`) or **6 days, Monday to Sabbath** (`monday` → `sunday`). For `calendar.week_start`, `applies_from` (in `pending` and in the audit) is the first day of that transition week, the day after the last week of the old rule ends.

### `GET /config` (public, throttle `config`: 60 a minute per IP)
No sign-in needed. With a valid Sanctum bearer token of an approved account, the `signed_in` block is always added, also while the account is on a temporary password (D76: it holds no report data, only currency and calendar); an invalid, expired or missing token, or a token of an account that is not approved, only omits it (never 401). Conference: the caller's, else the first active non-demo conference (404 `not_found` when there is none).
```json
{ "organisation": {"name": "Central Uganda Conference", "short_name": "CUC", "app_name": "CUC Reporting", "logo_url": "https://…/storage/brand/1/x.png",
                   "letterhead": {"address": "", "phone": "", "email": "", "website": ""}},
  "languages": {"enabled": ["en", "lg"], "default": "en"},
  "translations_version": "3f1c…",
  "signed_in": { "currency": {"code": "UGX", "symbol": "USh", "decimals": 0},
                 "calendar": {"timezone": "Africa/Kampala", "week_start": "sunday", "fiscal_year_start_month": 1, "cycles": ["weekly", "monthly", "quarterly", "biannual", "annual"]},
                 "denominations": {"UGX": [50000, 20000, 10000, 5000, 2000, 1000, 500, 200, 100, 50]},
                 "fund_columns": [] } }
```
`logo_url` is always an absolute URL (built from `APP_URL`), or null when no logo is uploaded (the app shows its bundled logo) and for an SVG uploaded before phase 2. `translations_version` changes whenever an `app` or `term` translation or a department name changes. Never secrets, never report figures.

### `GET /i18n/{locale}` (public, throttle `config`)
`locale` must be an enabled language of the conference (same resolution as `/config`), else `404 not_found`. `ETag: "<version>"` (the same value as `translations_version`); `If-None-Match` with it answers `304` with no body. `Cache-Control: no-cache`.
```json
{ "locale": "lg", "version": "3f1c…",
  "app": {"home.title": "…"},
  "term": {"level.zone.one": "…", "level.zone.other": "…", "level.station.one": "…", "level.station.other": "…", "level.district.one": "…", "level.district.other": "…",
           "level.church.one": "…", "level.church.other": "…", "role.district_pastor": "…", "department.health_ministries": "…"} }
```
`app` holds only overrides the IT admin saved for that locale. `term` is complete for `en` (code defaults `Zone/Zones`, `Station/Stations`, `District/Districts`, `Church/Churches`, the role labels, department names from `departments.name`, each replaced by an `en` override where one exists) and holds only saved values for other locales (missing Luganda falls back to English in the app). Form labels are not here; they come with the form.

### `GET /admin/settings` · `PUT /admin/settings` (`settings.manage`)
```json
{ "settings": {"name", "logo_url", "default_language", "default_currency", "due_offset_days", "reminder_days_before", "reminder_days_after"},
  "groups": [ {"key": "organisation", "items": [
      {"key": "org.short_name", "type": "string", "value": "CUC", "default": "", "public": true, "applies": "now", "pending": null, "options": null} ]},
    {"key": "calendar", "items": [
      {"key": "calendar.week_start", "type": "enum", "value": "sunday", "default": "sunday", "public": false, "applies": "next_period",
       "pending": {"value": "monday", "applies_from": "2026-12-27"}, "options": ["sunday", "monday"]} ]},
    {"key": "dashboard", "items": [
      {"key": "dashboard.figures", "type": "figures", "value": {"membership": {"form_key": "secretary_stats_q", "field_key": "stats.6"}},
       "options": [{"figure": "membership", "kind": "number", "fields": [{"form_key": "secretary_stats_q", "form_name": "…", "field_key": "stats.6", "label": {"en": "At End Of Quarter"}, "section_label": {"en": "STATISTICAL REPORT"}, "kind": "total"}, …]}, …], …} ]} ] }
```
`settings` is the phase 1 object, unchanged. Groups, in order: `organisation`, `calendar`, `money`, `languages`, `dashboard`, `exports`, `session`, `backups`. `type`: `string`, `text`, `email`, `url`, `timezone`, `enum`, `integer`, `list`, `currencies` (denominations), `fund_columns`, `figures`, `form_keys`, `read_only`. `value` is what is in force today; `pending` is a saved change that applies later (next-period keys only).

`PUT /admin/settings {values?: {"<key>": value, …}, name?, default_language?, default_currency?, due_offset_days?, reminder_days_before?, reminder_days_after?}`: keys are validated one by one by the registry; a key not in the registry, a read-only key or a bad value answers `422 validation_failed` with `details[].field = "values.<key>"`, and nothing is saved (all or nothing). The old shortcut fields keep their phase 1 meaning. Unchanged values are skipped. Every changed key writes one `settings.update` audit entry `meta {key, old, new, applies_from?}` (`applies_from` for next-period keys). For a next-period key: saving the value already pending changes nothing (no entry); saving a third value while a change is pending adds `pending_replaced: <the pending value>`; saving the value in force while a change is pending cancels it and the entry reads `{key, old: <the pending value>, new: <the value in force>, applies_from: <the cancelled date>, pending_cancelled: true}` (never `old == new`). `422 period_in_use {cycle, period}` as above. Answers like `GET`. Values of type `string`, `email`, `url` and `timezone` are one line: a control character (line break included) is refused; `text` (the letterhead address) may hold line breaks.

### `POST /admin/settings/logo` · `DELETE /admin/settings/logo` (`settings.manage`)
`POST` multipart `logo`: PNG, JPEG or WebP, ≤ 1 MB and ≤ 2000 × 2000 pixels (`422 validation_failed` otherwise; **SVG is refused**, stored-XSS risk). Stored on the public disk under `brand/{conference_id}/`; the old file is deleted once the conference points at the new one (a failed save deletes the new file instead). An SVG logo uploaded before phase 2 is cleared and its file deleted by data step `2026_12_24_300003`. `200 {logo_url}`. `DELETE` removes the uploaded logo (prints and the app fall back to the bundled logo): `200 {logo_url: null}`. Both audited `settings.update {key: "org.logo", old, new}`.

### Translations (`settings.manage`)
- `GET /admin/translations?namespace=app|term|form&form_key=&search=&missing=1` → `{data: [{key, default: {en, lg}, override: {en, lg}, missing, updated_at, updated_by: {id, name}|null}], meta: {namespace, form_key, locales}}`.
  - `app`: only saved overrides (`default` is null on both sides: the bundled `en.json`/`lg.json` are the app's; the screen compares against them, so `missing` is null).
  - `term`: every term key of `/i18n/en`; `default.en` is the code default or the department name; `missing` is true when there is no Luganda override.
  - `form` (`form_key` required, `422 validation_failed` otherwise; `404` for an unknown form): every label of the form's governing published version, `key` = label path (below); `default` = the definition's own `{en, lg}`; `missing` is true when there is no Luganda override and the definition's Luganda is empty or the same as the English (L13).
  - `search` matches key, defaults and overrides (case-insensitive); `missing=1` keeps missing rows only.
- `PUT /admin/translations {namespace, form_key?, locale, entries: [{key, value}]}` (≤ 500 entries; `value` ≤ 2000 characters; null or `""` removes the override): `locale` must be an enabled language; `term` keys must be term keys (English department names are changed on the departments screen, so `department.*` in `en` is refused); `form` keys must be label paths of a published version of the form; `app` keys `/^[A-Za-z0-9_.-]{1,191}$/`. All or nothing; `422 validation_failed` with `details[].field = "entries.<i>.key"`. `200 {saved, removed}`. One `translations.update` audit entry per batch `meta {namespace, form_key, locale, changes: [{key, old, new}]}` (labels only, never report figures).

**Form label paths (L11).** Walk the definition: an object property adds its name; a list element adds its `key` (else its `value`, else its `id`, else its index); a node that is a label object (`{en, lg?}`) ends the path. Examples: `title`, `sections.report.title`, `sections.report.fields.retreats.label`, `sections.stats.columns.6.label`, `header.year.label`. The overlay sets `label[locale] = value` on read; published versions never change and no version is created.

### Form overlays on reads
- `GET /forms/{key}`, `GET /submissions/{id}` and `GET /interventions/{id}/report` return the definition with every saved form translation applied (each locale written into its label object; the app picks the user's language as before).
- `GET /submissions/{id}/pdf`, `GET /submissions/{id}/xlsx` and the assembled export take `?locale=en|lg` (an enabled language, else `422 validation_failed`; default `en`, so prints stay as the paper originals unless asked). Labels print in that locale, falling back to English; level names (`Zone/Station`, `District`, `Church`) come from the `term` translations of that locale (English fallback).
- Prints show the letterhead lines (when set) under the conference name, the `pdf.office_use_label` after review panels and the `pdf.footer_text` in the footer, tokens filled. Unset lines print nothing, so CUC's prints are unchanged until the owner fills them.

### Smaller changes
- `GET /submissions/{id}`, `GET /submissions` rows and every other payload that carries `submission.department`: the object is `{id, key, name}` (adds `key`, so the app can show the `department.<key>` term).
- `GET /dashboard`: `kpis[].unit` for money is the conference's default currency code (was the literal `UGX`). "Baptisms this year" is the fiscal year containing the selected quarter and the one before (January start: unchanged). Every figure follows `dashboard.figures`; with CUC's sources every answer is byte-identical to phase 1.
- `GET /forms/{key}/periods/{period}/assembled.(pdf|xlsx)`: any form key listed in `exports.assembled_forms` (else `404 not_found`); `/forms/womens_ministries_q/…` keeps working. Same permission rule. File name `<form key>-<period label>`.
- Reference numbers: `<prefix>-<year>-<cycle>-<subject>-<seq>` with the prefix from `org.reference_prefix` (tokens filled, upper-cased, `A–Z 0–9 -` kept; empty = the slug). Numbers already issued never change.
- Backups: file name `<backups.file_prefix>YYYYmmdd-His.sql.gz` (time in UTC); retention from `backups.retention`. The PHP dumper's first line names `org.app_name`.
- Excel exports (`/submissions/{id}/xlsx`, the assembled `.xlsx`, `/submissions/export.xlsx`): no cell is ever a formula. Text (answers, letterhead lines, labels, level names) is stored as text, also when it starts with `=`, `+`, `-` or `@` (with Excel's quote prefix for those). Numbers stay numbers: counts printed as a plain unsigned decimal (`120`, `45.5`); formatted amounts (`1,250,000`) and values with a sign or a leading zero (`-1`, `0772…`) are text, as amounts were before.
- `GET /districts/{id}/quarter`: `missing_months` lists the months of the monthly forms the quarterly cycle's `send_gate_monthly_forms` policy names (the send gate's own rule; was always the church grid's form), and each form's `blocked` follows that form's policy (a form override included; a form never waits for itself), so the page and the send gate always agree.
- Temporary-password email: names `org.app_name` and the conference timezone (`calendar.timezone`).
- `GET /admin/churches/import/template`: the sample row uses the conference's first zone (by sort) and that zone's first district (by name), `"<district> Church"`, `organised`, `1`; without zones, neutral placeholders `ZONE,District name,Church name,organised,1`.
- Session idle timeout: `session.idle_timeout_minutes` of the token owner's conference (default 120) instead of a constant. `401 session_expired` as before.
- Dates: "today" for postings, form versions, due dates, send gates, reminders, the IT admin's dates and the temporary-password email come from the conference timezone (`calendar.timezone`) instead of an inline zone name; the scheduler runs at the first active conference's timezone. Stored times stay UTC.
- The quarterly `send_gate_monthly_forms` rule is now a stored reporting policy (`church_monthly` for CUC, from 2000-01-01); the code default is an empty list.

## Phase 1: data model and permissions (2026-12-22)

Permission names changed (see `RBAC_MATRIX.md`): `users.update` and `users.reset_password` → `users.manage`; `departments.create` → `departments.manage`; `forms.design.any` → `forms.design` (`forms.design.own` removed); `reports.view.owned_forms` → `reports.view.seen_by`; `reports.reopen` removed. Role keys: `platform_owner` → `system_owner`, `conference_admin` → `it_admin`; new `church_treasurer`. Every route guard below uses the new names.

New error codes: `409 already_sent {sent_by, sent_at}`, `409 draft_conflict {paths:[{path, theirs, mine, by, at}]}`, `409 posting_warnings {warnings:[code]}`, `422 send_gate_closed {gate, opens_on?, missing?}`, `422 edit_window_closed`, `409 edit_request_pending`, `409 intervention_pending`.

### `GET /me` (changed)
`postings[]` keeps its old meaning and shape (current district postings: pastor or associate, plus `id` and `post_type`), so existing clients that read `postings[0].district` keep working. New `all_postings[]` lists every current posting: `{id, post_type: district|church|zone|unit, position, district?, zone?, church?, unit?: {id, key, name, kind}, starts_on, ends_on}` (unit postings replace department memberships; zone postings replace `zone_leaderships`, which stays as a mirror of zone postings for one release). Adds `recipient_forms[]` (form keys the caller receives).

### Submissions (changed)
- Payload adds: `subject: {type, district?, zone?, church?}`, `contributors[] {id, name}`, `first_sent {by, at} | null`, `sent {by, at} | null`, `edited {count, at, by} | null`, `edit_window_ends_at`, `sign_off {treasurer, pastor, finalised_at}` (each side `{by, at} | null`), `receipts[] {unit, source, at}`, `received_by {id, name} | null` (who marked it received, L123, added in phase 4), `can {edit, request_edit, return, receive, waive, sign_off, review}`.
- Visibility: officers and officer assistants see every report; a departmental director sees a form's reports only when their unit is the form's owner, a recipient or a viewer (Seen by); section routing trims the sections they see. The IT admin and system owners see no report content (only `GET /admin/report-index` metadata and approved interventions). Per-member giving sections (`personal_data: "giving"`) are dropped for everyone outside D2 and every allowed read writes one `giving.view` audit entry.
- `POST /forms/{key}/periods/{period}/draft` accepts `church_id` for church-level forms (required when the caller may fill more than one church: `422 church_required`). A period whose governing form version has another cycle is refused (422) (D70).
- `PUT /submissions/{id}` accepts `resolved_paths[]` (paths the client re-sends after choosing in a conflict; they are written and reported in `draft.merged`). With `base_version`: paths another user changed after `base_version` are not written and come back as `409 draft_conflict`; the client re-sends the paths it wants to keep (with a newer `base_version`). Paths only one person changed merge silently. After a merge with another person's changes, or a resolved conflict, both people get `draft.merged` (`data.paths[] {path, by, at}`).
- `POST /submissions/{id}/submit`: row-locked; `409 already_sent` when it is already submitted; `422 send_gate_closed` when the reporting policy's send gate is closed (`gate` = `after_period_end` | `after_monthlies` | `after_period_end_and_monthlies`; `missing_monthly_reports` is still returned for the monthlies gate). Sets the edit window (`edit_window_ends_at = now + edit_window_hours`, snapshotted) on submit and resubmit.
- `POST /submissions/{id}/return {note}`: a recipient of the form (any recipient unit, D74), or for treasury forms the district's pastor/associate. Returns the whole report.
- `POST /submissions/{id}/received`: a recipient; records a `submission_receipts` row for the caller's unit (`source = manual`). The submission's own `received_at` is set when the owner unit (or the only recipient unit) receives it. A member of a recipient unit opening the report (`GET /submissions/{id}`) records an `auto` receipt for that unit (D75; config `cuc.auto_receipt_on_open`, env `CUC_AUTO_RECEIPT_ON_OPEN`, default true). Officers and viewers outside a recipient unit and interventions never trigger it. Nor does the offline store's read, `GET /submissions/{id}?for=offline` (L320.3): it is not an opening.
- `POST /submissions/{id}/review {note}` (new): a recipient asks the filler to review; adds a revision `review` and notifies the filler; no status change.
- `POST /submissions/{id}/reopen`: **removed** (replaced by edit requests).
- `POST /submissions/{id}/edits {answers, changed_paths, note?, base_version?, acknowledged_warnings?}` (new): edit a submitted report inside the edit window or a live edit grant (`reports.edit_submitted` + fill rights). Re-evaluated like a submit; keeps status, lateness and receipt (D50); writes `submission_changes`, a revision `edit`, rewrites metrics, notifies recipients (`report_edited`). `422 edit_window_closed` otherwise.
- `GET /submissions/{id}/changes` (new): `{data: [{version, field_path, old_value, new_value, user {id, name}, reason, at}]}`; giving paths masked for viewers outside D2. *new* `version` (L194): the `version` of the edit revision the change was made in, the same number `GET /submissions/{id}/revisions` gives that edit (null only for a change with no revision).
- `POST /submissions/{id}/edit-requests {reason}` (new): only after the window closed; one pending per report (`409 edit_request_pending`).
- `POST /submissions/{id}/sign-off` (new): pastor or associate of the subject's district confirms a treasury report (`forms.requires_sign_off`). `finalised_at` is set when the treasurer and pastor sides are both present.

### Waivers (changed)
`POST /waivers {form_id, period_id, subject_type: district|zone|church, subject_id, reason}` (old body `{district_id, form_id, period_id, reason}` still accepted): recipients of the form only. `DELETE /waivers/{id}`: same rule. Waived subjects are skipped by reminders, the overdue sweep and the send gate.

### Edit requests (`edit_requests.decide`, IT admin)
`GET /admin/edit-requests?status=` → `{data: [{id, status, form, form_display_name, period, subject, requester {id, name}, reason, requested_at, decided_at, grant_ends_at}]}` (no answers). `POST /admin/edit-requests/{id}/grant {hours 1–168}`, `POST /admin/edit-requests/{id}/refuse {note}`. All audited; recipients are told when a report is reopened.

### Interventions (D62, D69)
- `GET /admin/report-index?reference=&form=&period=&district=` (`interventions.request`): `{data: [{id, reference_no, form: {key, name, display_name}, period, subject, status}]}`, metadata only.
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
`GET /staff?search=` → `{data: [{id, name, roles: [role_key], postings: [{post_type, position, target}], phone, email}]}`, read-only (L105).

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
- `POST /design/forms/{key}/publish` (no body; corrected in phase 5, L152): `applies_from` is read from the draft definition, never from the request. It must be `Y-m-d` and not earlier than the start of the current period of the form's cycle (`422 invalid_applies_from`). `requires_sign_off` and `filler` are taken from the published definition.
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
The paper model (Phase 4, "Stage B3") drawn as the paper: A4 in the definition's `print` orientation, font and margins; letterhead, title block, the paper's own columns with headers repeated on every page, sign-off blocks, acknowledged warnings with notes; footer with reference, version, verify link and the Edited badge. Optional `?locale=`. `Content-Type: application/pdf`.

### `GET /submissions/{id}/xlsx`
The same paper model as one sheet laid out like the paper (Phase 4, "Stage B3", L111): merged group headers, totals rows, widths, money `#,##0` with the currency code, frozen and repeated header, A4 and orientation; values only. Optional `?locale=`.

### `GET /submissions/export.xlsx?<same filters as GET /submissions>`
Filtered list export (rows: reference, form, period, district, zone, status, completeness, submitted/received dates). Chunked query. `district` (changed, L192) takes one id or a comma list and answers `403 forbidden` for a district outside the caller's view, exactly as on `GET /submissions`. `status` is `draft` | `submitted` | `returned` | `received`; never late or on time (D53), though the `late` filter still selects rows.

### `GET /forms/womens_ministries_q/periods/{period}/assembled.(pdf|xlsx)?zone=`
Department print/export with one row per zone (zone sort order) plus a totals row; missing zones appear as "(not submitted)". From the Women's district version, a zone row adds up its districts and `?zone=` gives the zone summary with a row per district (see Phase 4, "Stage B2"). Requires `view.all` or `view.owned_forms` scope over the form.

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
Everything the caller can fill now: per fillable form and subject the current period and every
earlier unsent report up to 4 periods back; `include_past=1` the current period and the 4 before,
every status (phase 6, L173: see "Phase 6", `GET /my/forms`, for the full rule and the item keys),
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
  "kpis": [{"key": "membership|baptisms|tithe|reports_submitted",
    "label": "…", "value": 170, "previous": 150, "unit": "UGX|null"}],
  "districts": [{"id", "name", "submitted", "expected", "overdue"}] }
```
`districts` on zone/conference views. There is no `peers` key: a district pastor sees only their
own district and its churches. KPI sources are the `dashboard.figures` settings (D81), read from
the metrics table's totals rows of sent reports. Ranges, windows, `previous` and every later key:
see "Phase 6", `GET /dashboard` (the keys `baptisms_ytd` and `tithe_received_quarter` were renamed
there).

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
| `PUT /design/forms/{key}/draft` `{definition}` | Upgrades to schema v2, validates and upserts the single draft version; 422 `{error.details:[{path,code,message}]}` with JSON paths like `sections[2].rows[4].calc` (codes: `docs/form-definition-v2.md` section 10). Phase 5: saved on the structural checks, with every other issue returned (see "Phase 5") |
| `POST /design/forms/{key}/publish` (no body) | Draft → published; applies to periods whose `starts_on` is after today (drafts in open periods keep the version current when the period opened). `applies_from` comes from the draft definition (L152). Phase 5 adds the owner's approval gate and the D45 choice: see "Phase 5" |
| `DELETE /design/forms/{key}/draft` | Discard the unpublished draft |
| `GET /design/templates` | Starter templates (`database/forms/templates/*.json`) |
| `POST /design/formula/test` `{expr,answers?,prev?,church_counts?}` | `{value}` or `{error}` via the PHP evaluator |

Section visibility: `GET /submissions/{id}` (definition + answers), `POST …/preview` and the
PDF/XLSX exports drop the sections not routed to the viewer (`form_audiences`, D27; fillers and
`reports.view.all` see all). The v1 `visible_to` key is no longer read and is removed by the v2
upgrader (Phase 4).
