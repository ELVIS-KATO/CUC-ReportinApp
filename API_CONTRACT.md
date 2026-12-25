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
| 2026-12-25 | p5 | new `/design/forms/{key}/duplicate`, `…/submit-review`, `…/withdraw-review`, `…/impact`, `…/retire`, `…/unretire`, `…/export`, `…/paper-preview`, `…/home-preview`, `…/home-stats`, `POST /design/forms/import`, `/design/requests*`, `/form-requests*`, `/form-reviews*`; changed `GET/POST /design/forms`, `GET /design/forms/{key}`, `PUT …/draft`, `POST …/publish`, `DELETE …/draft`, `PUT /admin/forms/{key}/audiences`, `GET /dashboard`, `GET /forms`, `GET /forms/{key}`, `GET /my/forms`, draft creation, `PUT /submissions/{id}`, the submission payload | Phase 5 contract, planned (see "Phase 5"): version states draft, in review and published, with the owner's approval bound to the checksum before every publish; drafts save on the structural checks and return every issue with `severity` and `meta`; form requests with paper scans; retirement with "open" and "readable" lists (`422 form_retired`); D45 move of open drafts with the owner's choice and the impact counts; ticks only with an owner request or a staged approval; duplicate, export and import with a canonical-JSON checksum; the paper preview; Home statistics and `home_stats` on the department dashboard; audit before and after. Correction: publish takes no body and `applies_from` comes from the draft definition (L152; the Phase 1 note said `{applies_from?}`). No field removed. | D2, D4, D19, D24, D27, D40, D41, D43, D45, D51, L141–L159 |

## Phase 5: form builder, owner requests and approval, retirement, Home statistics (planned, 2026-12-25)

Design: `docs/p5/DESIGN.md` (Lead decisions L141 to L159). **Status: B1 to B8 built (2026-12-25): version states and the immutability guard, the P5 validation codes, draft saves on the structural checks with `form_draft_saves` and the keyed diff, submit, withdraw, approve, request changes, the publish gate and `impact`; form requests with their scans, accept and decline (B5); retirement and unretirement with the open and readable lists (B6); the D45 move of open drafts with the offline merge (B7); ticks with an owner request or staged for the owner's approval (B8). Not built yet: B9 to B11 (duplicate, export and import, paper and Home previews, Home statistics). Until B11, staged `home_stats` are shown in the review but not applied at approval, and `home_cards` is `[]`.** Each other subsection is still the plan. Each subsection names its build step (B1 to B11, design section 9). Requirements: D2, D4, D19, D24, D27, D41, D43, D45, D51. The definition format is `docs/form-definition-v2.md`; its section 10 lists the new validation codes. Shared test files: `tests/definition-vectors.json` (cases named `p5 …`), `tests/definition-keys.json`, `tests/form-export-vectors.json`.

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
- A published version is never changed or deleted. Any attempt is `409 version_immutable` (D45, L106).
- `DELETE /design/forms/{key}/draft` (existing) also answers `409 draft_in_review` while the version is in review. It stays a soft delete.

### Shared shapes

- **Issue** (every list of definition issues): `{path, code, message, severity, meta?}`.
  - `path` is a JSON-ish path (`sections[2].fields[0].label`) or null.
  - `code` is from `docs/form-definition-v2.md` section 10.
  - `severity` is `error` (blocks review and publish) or `warning` (never blocks; today only `missing_translation`, L154).
  - `meta` is present for `unknown_reference` (`{ref}`), `circular_formula` (`{cycle: [node, …]}`) and `missing_translation` (`{locale}`).
  - The `422 definition_invalid` details list errors only. Clients that read only `{path, code, message}` keep working.
- **Unit:** `{key, name, kind}`. **User:** `{id, name}`.
- **Summary** (`GET /design/forms` rows, and `form` in the answers below): the existing keys (`key, name, cycle, subject_level, department, department_key, status, published_version, published_at, draft_version, can_publish`) plus:
  - `status`: now also `retired`;
  - `state`: the builder's badge. `retired` when the form is retired; else `in_review` when its unpublished version is in review; else `draft` when it has an unpublished version; else `published`;
  - `draft_state`: `draft | in_review | null`, the state of the unpublished version;
  - `retired_from`: `YYYY-MM-DD | null`;
  - `open_request_id`: the newest request about this form with status `open`, `building`, `in_review` or `approved`, or null;
  - `approval`: the latest approval of the unpublished version, `{decision, at, by_unit: Unit, current}`, or null. `current` is true when its checksum equals the version's checksum;
  - `can_publish`: now true only when the unpublished version is in review with a current `approved` approval.
- **Version row:** `{version, state, checksum, published_at, applies_from, cycle, subject_level, created_by: User | null, submitted_at, submitted_by: User | null, request_id}`.
- **Approval:** `{id, version, checksum, decision: "approved" | "changes_requested", applies_to_current_period, note, decided_by: User, unit: Unit, decided_at, current}`. Approvals are append-only (B1, M5).
- **Request:** `{id, kind: "new" | "change" | "retire" | "settings", status, unit: Unit, form: {key, name} | null, title, details, requested_by: User, created_at, decided_by: User | null, decided_at, decision_note, files: [RequestFile], version: {version, state} | null}`.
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
- `issues` lists everything the strict, review and warning checks find, so a half-built draft can be saved.
- `409 draft_in_review` while the version is in review.
- Each save first appends the definition it replaces to `form_draft_saves` (M6). It writes `form.draft.save` with the changed paths (audit below).

**`POST /design/forms/{key}/duplicate`** `{key, title, title_lg?, from_version?, owner_unit_key?}` → `201 {form: Summary}`.
- Copies one version's definition into a new form, as version 1 in `draft`. `from_version` defaults to the version that governs today, else the newest.
- `definition.key`, `title` and `owner_department` are rewritten. The owner defaults to the source's (L150).
- Ticks and Home statistics are not copied (L150).
- Errors: `422 key_taken`; `404 not_found` (unknown `from_version`); `422 validation_failed` (unknown `owner_unit_key`).

**`POST /design/forms/{key}/submit-review`** `{note?, request_id?}` → `{version, state: "in_review", checksum, submitted_at}`.
- Runs the strict and the review checks (`missing_owner`, `unknown_owner`). Any error is `422 definition_invalid`, with the issues in `details`.
- `request_id` (optional) links a request of the form's owner unit, of kind `new` or `change` and status `open` or `building`; the request moves to `in_review`. Any other request is `422 owner_request_required`.
- The first version of a new form (no published version) needs a linked `new` request, on the form or given here (L142). Otherwise `422 owner_request_required`.
- Errors: `422 no_draft`; `409 draft_in_review` when the version is already in review.
- The owner members get the in-app notification `form_review_requested` `{form_key, version_id}`.

**`POST /design/forms/{key}/withdraw-review`** → `{version, state: "draft"}`.
- Errors: `422 no_draft`, `409 not_in_review`.
- A linked request moves back to `building`.

**`GET /design/forms/{key}/impact?version=`** → `Impact`.
- `version` defaults to the unpublished version.
- Errors: `422 no_draft` when there is none; `404 not_found` for an unknown version.

**`POST /design/forms/{key}/publish`** (no body) → `{version, applies_from, applies_to: {id, label, starts_on} | null, applies_to_current_period, moved_drafts}`.
- **Gate:** the version must be in review, with a latest approval `approved` whose checksum equals the version's. Otherwise `409 not_approved` (no approval, or changes requested) or `409 approval_stale` (approved, then changed).
- **`applies_from` comes from the draft definition (L152), never from the request.** The request has no body, and a body is ignored. A definition `applies_from` earlier than the current period's start is `422 invalid_applies_from`.
- **When the version applies:**
  - the first version of a form applies from the start (L159);
  - for a later version the approval's `applies_to_current_period` decides (D45; only the owner sets it):
    - false (the default): from the first period of the version's cycle that starts after today, or from the definition's `applies_from` when that is later;
    - true: from the current period, and the open drafts of the current period move to the new version (B7, counted in `moved_drafts`).
- `applies_to` is the first period the version governs (null when that period is not generated yet).
- The strict and review checks run again (`422 definition_invalid`).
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

**`POST /design/forms/{key}/home-preview`** `{stats: [HomeStat without id]}` → `{cards: [HomeCard]}`.
- The checks are those of the PUT below. Nothing is stored.
- Cards use the conference's real metrics when the form has submitted reports, else a sample series with `sample: true`.

**`PUT /design/forms/{key}/home-stats`** `{stats: [{field_key, kind, label: {en, lg?}, total, sort?, active?}]}` (at most 20) → `{stats: [HomeStat]}` (B11, L149).
- The list replaces the form's Home statistics. Rows left out are soft-deleted; kept rows (matched by `field_key` and `kind`) keep their `id`.
- **Checks:**
  - each `field_key` must be a metric key of the unpublished version or of any published version: `422 unknown_field`;
  - a field in a section with `personal_data: "giving"`: `422 giving_not_allowed` (D2);
  - a table column without `"total": "sum"`: `422 no_total_row`;
  - `details: {index, field_key}` names the first refused row; other shape errors are `422 validation_failed`.
- Audited as `form.home_stats.update` with before and after.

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
- At most 10 files a request: `422 too_many_files`.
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

**`GET /form-reviews`** → `{data: [{version_id, form: {key, name}, version, state, checksum, submitted_at, submitted_by: User, request: {id, kind, title} | null, approval: Approval | null}]}`: the versions in review of forms the caller's units own, oldest first.

**`GET /form-reviews/{versionId}`** → `{form: Summary, version: Version row, definition, previous_definition, diff: [Diff entry], impact: Impact, audiences: Audiences, staged_settings, home_stats: [HomeStat], home_cards: [HomeCard], request: Request | null, approvals: [Approval]}`.
- The owner sees a version from "in review" on (L148). A version never submitted for review is `404 not_found`. A version of a form the caller's units do not own is `403 forbidden`.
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
- **Requests:** a `settings` request moves to `published` with the change (no separate request audit; `form_audiences.update` carries `request_id`). A `change` request keeps its status: it goes on to a version.
- **Audit `form_audiences.update`:** with a request `{before, after, request_id}`, where before and after are the `GET` payload; when staging `{before, after: <staged>, staged: true, version}`; at approval `{before, after, approval_id}`, the actor being the owner member who approved.
- **What a ticked unit receives:** section ticks cut the submission payload, the paper model, the PDF, the Excel export, the preview and the attachments alike (`SectionVisibility`). A newly ticked unit opens the reports already sent; an unticked unit gets `403`.

### Retired forms on other endpoints (B6, L145)
- **Open for a period** (published, or retired with the period starting before `retired_from`): `GET /forms` (the fillable lists), `GET /my/forms`, the reminder and overdue runs, and `POST /admin/reminders`.
- **Readable** (published or retired): `GET /forms/{key}` (adds `status` and `retired_from`), every report read and export, `GET /dashboard`, recipient lists, `GET /admin/overview`, reporting policies and district reports.
- `POST /forms/{key}/periods/{period}/draft`: a new draft for a period the form is not open for is `422 form_retired`. An existing draft can still be saved, synced offline and sent (D45).
- Nothing is deleted.

**As built (B6):**
- `GET /forms` lists the forms open today (published, or retired from a later date). `?include_retired=1` lists every readable form instead, for lists of old reports (the Reports filters and the request form should pass it). Each row adds `status` and `retired_from`.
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
| `definition_invalid` | 422 | save (structural checks), submit-review, publish, import, paper-preview. `details: [Issue]`, errors only |
| `draft_in_review` | 409 | save or discard while the version is in review; submit-review twice |
| `not_in_review` | 409 | withdraw-review, approve or request-changes on a version not in review |
| `no_draft` | 422 | submit-review, withdraw-review, publish, impact, staged ticks, with no unpublished version (existing code) |
| `not_approved` | 409 | publish without a current approval |
| `approval_stale` | 409 | approve with an old checksum; publish after a change |
| `version_immutable` | 409 | any change to a published version |
| `invalid_applies_from` | 422 | publish (existing code) |
| `owner_request_required` | 422 | create with an unusable `request_id`; submit-review of a first version without a `new` request; retire; unretire; ticks without a request or `stage` |
| `not_owner` | 403 | a request about an existing form from a unit that is not its owner |
| `key_taken` | 422 | create, duplicate, import `mode=new` |
| `draft_exists` | 409 | import `mode=draft_of` on a form with an unpublished version |
| `form_retired` | 422 | a new draft for a period the form is not open for |
| `not_published`, `already_retired`, `not_retired` | 409 | retire, unretire |
| `invalid_period` | 422 | retire `from_period_id` |
| `request_closed` | 409 | any action on a declined, withdrawn or published request; deleting a file once the request is no longer `open` |
| `too_many_files` | 422 | the 11th file of a request |
| `unknown_form` | 422 | a request naming no form of the conference (existing code) |
| `file_too_large`, `invalid_file`, `unsupported_format`, `checksum_mismatch` | 422 | import |
| `unknown_field`, `giving_not_allowed`, `no_total_row` | 422 | home-stats and home-preview (warnings on import) |
| `unknown_unit` | warning | import |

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
| `section_title` | `letter` (string or null), `title`, `instructions` (or null), `page_break_before`, `keep_together`, `review_panel` (bool; print `letterhead.office_use_label` beside it). |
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
- `totals`: `{cells}` or null.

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
| `calendar.fiscal_year_start_month` | calendar | 1–12 | 1 | no | row | annual |
| `calendar.cycles` | calendar | non-empty subset of `weekly, monthly, quarterly, biannual, annual` (read by the form builder, phase 5) | all five | no | row | |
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
```json
"options": [
  {"figure": "membership", "kind": "number", "fields": [
     {"form_key": "secretary_stats_q", "form_name": "Secretary's Quarterly Statistical Report", "field_key": "stats.6",
      "label": {"en": "At End Of Quarter"}, "section_label": {"en": "Membership"}, "kind": "total"}, …]},
  {"figure": "tithe_received", "kind": "money", "fields": [ … only `currency` fields … ]},
  {"figure": "statistics_report", "kind": "report", "forms": [{"form_key": "secretary_stats_q", "form_name": "…"}, …]},
  {"figure": "church_grid", "kind": "report", "forms": [ … only forms with a `church_table` section … ]}, … ]
```
Every figure of the table above appears once, in that order: `number` and `money` figures carry `fields` (never `forms`), `report` figures carry `forms` (never `fields`). `exports.assembled_forms` carries `options: {"forms": [{"form_key", "form_name"}]}`: the zone-subject forms with a published version (what PUT accepts).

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
Filtered list export (rows: reference, form, period, district, zone, status, completeness, submitted/received dates). Chunked query. `status` is `draft` | `submitted` | `returned` | `received`; never late or on time (D53), though the `late` filter still selects rows.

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
| `PUT /design/forms/{key}/draft` `{definition}` | Upgrades to schema v2, validates and upserts the single draft version; 422 `{error.details:[{path,code,message}]}` with JSON paths like `sections[2].rows[4].calc` (codes: `docs/form-definition-v2.md` section 10). Phase 5: saved on the structural checks, with every other issue returned (see "Phase 5") |
| `POST /design/forms/{key}/publish` (no body) | Draft → published; applies to periods whose `starts_on` is after today (drafts in open periods keep the version current when the period opened). `applies_from` comes from the draft definition (L152). Phase 5 adds the owner's approval gate and the D45 choice: see "Phase 5" |
| `DELETE /design/forms/{key}/draft` | Discard the unpublished draft |
| `GET /design/templates` | Starter templates (`database/forms/templates/*.json`) |
| `POST /design/formula/test` `{expr,answers?,prev?,church_counts?}` | `{value}` or `{error}` via the PHP evaluator |

Section visibility: `GET /submissions/{id}` (definition + answers), `POST …/preview` and the
PDF/XLSX exports drop the sections not routed to the viewer (`form_audiences`, D27; fillers and
`reports.view.all` see all). The v1 `visible_to` key is no longer read and is removed by the v2
upgrader (Phase 4).
