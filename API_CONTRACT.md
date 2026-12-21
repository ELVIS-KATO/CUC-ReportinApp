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
| `POST /admin/users/{id}/reset-password` → `{temporary_password}` (shown once) | `users.reset_password` |
| `GET/POST/PUT /admin/departments`, `GET/POST/DELETE /admin/departments/{id}/members` | `departments.create` |
| `GET/POST /admin/zone-leaders`, `POST /admin/zone-leaders/{id}/end` | `users.update` |
| `GET/POST/DELETE /admin/assistants` — `{user_id, permissions[]}` narrowed to the `officer_assistant` role ceiling | `users.update` |
| `GET/POST /admin/delegations`, `POST /admin/delegations/{id}/revoke` — `{user_id, form_key?, scope_type, scope_id?, expires_on?}` | `delegations.manage` |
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
