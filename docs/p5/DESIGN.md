# Phase 5: form builder for the IT admin (`p5:`)

Sources: docs/AGENT_PROMPT.md:309-322, DECISIONS.md D4 (:12), D27 (:86-91), D41 (:54), D45 (:58-63), plus D2, D19, D40, D43, D81. Also docs/p4/DESIGN.md (L106, L107, L109, L120) and docs/form-definition-v2.md §3, §6, §10. Phase 4 used L106–L140, so the proposals below (P5-x) would be numbered from L141.

Ground rules taken from the decisions:
- Only the IT admin builds (D19, N12).
- The owning unit (a department or an officer's office) decides content and approves (D4, D27).
- A version applies from the next period by default. Only the owner can move open drafts. Nothing is ever deleted or rejected (D45).
- Stored definitions are never rewritten (L106).
- Ticks never expose per-member giving (D2).

---

## 1. Data model

### 1.1 Migrations (new files, `2026_12_26_*`)

**M1 `add_review_state_to_form_versions`**
- `state` string(12), default `draft`. Values: `draft | in_review | published`.
  - Backfill: `published_at IS NOT NULL` becomes `published`.
  - `published_at` stays the source of truth for existing code, so `draftVersion()` still means `published_at IS NULL` and covers both `draft` and `in_review`.
- `submitted_at`, `submitted_by` (FK users, nullable).
- `request_id` (FK form_requests, nullable).
- Index `(form_id, state)`.

**M2 `add_retirement_to_forms`**
- `retired_from` date, nullable: the first period start for which the form is no longer offered.
- `retired_at`, `retired_by`, `retire_request_id`.
- `forms.status` values become `draft | published | retired`. `retired` is a form-level state; versions are never retired one by one.

**M3 `create_form_requests`** (copies the edit_requests pattern)
- `id`, `conference_id`.
- `kind`: `new | change | retire | settings`.
- `form_id`: nullable for `new`.
- `unit_id`: FK departments. This is the requesting unit, which becomes or must be the owner.
- `title`, `details` text, `requested_by`.
- `status` string(12): `open | building | in_review | approved | published | declined | withdrawn`.
- `decided_by`, `decided_at`, `decision_note`, timestamps, softDeletes.
- Index `(unit_id, status)`.

**M4 `create_form_request_files`**
- Columns: `form_request_id`, `conference_id`, `path`, `mime`, `size`, `checksum` (sha256), `uploaded_by`, timestamps, softDeletes.
- This is a separate table because `attachments.submission_id` is NOT NULL.
- Allowed: jpeg, png or pdf, at most 5 MB per file (the AttachmentController MAX_KB), at most 10 files per request.

**M5 `create_form_version_approvals`**
- Columns: `form_version_id`, `checksum` (the exact definition that was approved), `decision` (`approved | changes_requested`), `applies_to_current_period` bool, `note`, `decided_by`, `decided_unit_id`, `decided_at`.
- Rows are append-only, with no update and no delete.

**M6 `create_form_draft_saves`**
- Columns: `form_version_id`, `seq`, `definition` json, `checksum`, `saved_by`, `created_at`.
- Each draft save first appends the definition it replaces. Drafts are mutable, so this is the only way to keep their full before/after for the audit (§7) and to meet D45 "nothing is ever deleted".

**M7 `create_form_home_stats`** (D41; kept outside the version, like `form_audiences`; see P5-9)
- Columns: `conference_id`, `form_id`, `field_key` (a MetricFields key, `<section>.<field|column>`), `kind`, `label` json `{en, lg}`, `total`, `sort`, `active` bool, timestamps, softDeletes.
- `kind` values: `kpi | line | bars_zone | bars_district | donut`.
- `total` values: `sum | average | latest`.

**M8 `fix_forms_key_unique`**
- Replace `unique:forms,key` (DesignController:46) with a check scoped to the conference that includes soft-deleted rows. This matches the existing `(conference_id, key, alive_key)` index, so the error becomes `key_taken` instead of a 500.

### 1.2 States and who moves a version

| From → to | Who | Guard |
|---|---|---|
| (none) → draft | IT admin (`forms.design`): create, duplicate, import, or "new draft" on a published form | at most one unpublished version per form (existing rule) |
| draft → draft (save) | IT admin | structural() must pass. Strict issues come back as warnings (P5-3). |
| draft → in_review | IT admin | strict + publish checks pass (§3). Form has an owner (`missing_owner`). |
| in_review → draft (withdraw) | IT admin | none |
| in_review → draft (changes requested) | owner approver | appends an approval row with decision `changes_requested` |
| in_review: approved | owner approver | appends an `approved` row with the current checksum and the `applies_to_current_period` choice (D45 says only the owner marks this) |
| in_review → published | IT admin | latest approval is `approved` and its checksum equals the version checksum. Otherwise `not_approved` / `approval_stale`. |
| form published → retired | IT admin | an owner `retire` request in status `approved`, or an owner approval on it (D27 "on the owner's request or approval") |
| retired → published (unretire) | IT admin | same rule as retire, audited |

An "owner approver" is a user who holds `forms.request` and has a current unit posting to `forms.department_id` (`User::currentUnitIds()`). Today that means the departmental director of the owning department, or the officer of the owning office (Access.php:120, :144). The IT admin can never approve: the IT admin does not hold `forms.request`, and the policy also refuses `submitted_by`. This is written as a new `app/Policies/FormPolicy.php` with `design`, `approve`, `request` and `viewReview`.

**Brand-new forms.** The first version of a form with no published version applies from the start (the same as `FROM_START` for due rules). There is no older version to protect, so the pastor can fill it in the current period. This is what the e2e test relies on.

### 1.3 Immutability

**Model guard.** `FormVersion::booted()`:
- `updating`: if `getOriginal('published_at') !== null` and any of `definition`, `checksum`, `version`, `form_id`, `cycle`, `subject_level`, `applies_from` or `published_at` is dirty, throw `ImmutableVersionException` (rendered as 409 `version_immutable`).
- `deleting`: refused for published versions.
- In `in_review`, the definition is frozen in the controller (409 `draft_in_review`). The approval checksum binds it anyway.

**No bulk bypass.**
- Grep in CI (a Pest arch test) that no `FormVersion::query()->update(` or raw `update form_versions` appears in app/.
- FormSeeder already only creates new versions. It must now set `state = published`.

---

## 2. API (all under /api/v1; error envelope as today)

### 2.1 Builder (`forms.design`; route group api.php:247)

| Method / path | Request | Response | Notes |
|---|---|---|---|
| GET `design/forms` | – | `{data: [Summary]}`. Summary adds `state` (draft/in_review/published/retired), `retired_from`, `open_request_id`, `approval` (`{decision, at, by_unit}` or null). | existing |
| POST `design/forms` | as today, plus `request_id?` | `{form: Summary}` | Owner = the request's unit when `request_id` is given. |
| GET `design/forms/{key}` | – | adds `versions: [{version, state, published_at, applies_from, created_by}]`, `approvals: […]`, `retired`, `home_stats`, `audiences` | |
| PUT `design/forms/{key}/draft` | `{definition}` | `{version, checksum, issues: [Issue]}` | structural() blocks the save; strict issues are only returned (P5-3). 409 when in_review. |
| POST `design/forms/{key}/duplicate` | `{key, title, title_lg?, from_version?}` | `{form: Summary}` | Copies the governing version by default. It does not copy audiences or home stats (P5-10). |
| POST `design/forms/{key}/submit-review` | `{note?, request_id?}` | `{version, state: "in_review"}` | 422 `definition_invalid` with details |
| POST `design/forms/{key}/withdraw-review` | – | `{state: "draft"}` | |
| GET `design/forms/{key}/impact` | `?version=` | `Impact` (below) | D45 counts |
| POST `design/forms/{key}/publish` | (no body) | `{version, applies_to: {next_period, moved_drafts}}` | applies_from comes from the definition. Fix API_CONTRACT.md:679 (P5-12). |
| POST `design/forms/{key}/retire` | `{request_id, from_period_id?}` | `{retired_from}` | Default is the next period start. 422 `owner_request_required`. |
| POST `design/forms/{key}/unretire` | `{request_id}` | `{status}` | |
| GET `design/forms/{key}/export` | `?version=` | file `<key>.v<n>.cucform.json` | §6 |
| POST `design/forms/import` | multipart `file`, `mode: new|draft_of`, `key?` | `{form, issues, warnings}` | §6. It never publishes. |
| POST `design/forms/{key}/paper-preview` | `{definition?, answers, locale?}` | `{paper: PaperModel}` with `sample: true`, `qr: null`, `reference: null` | New `PaperData::fromDefinition(def, answers, ctx)` wrapping the existing private `blocks()`. Nothing is stored and nothing is audited. |
| POST `design/forms/{key}/home-preview` | `{stats: [HomeStat]}` | `{cards: [HomeCard]}` | §5 |
| PUT `design/forms/{key}/home-stats` | `{stats: [HomeStat]}` | `{stats}` | audited before/after |
| GET `design/requests` | `?status=` | `{data: [Request]}` | all requests |
| POST `design/requests/{id}/accept` | – | `{request}` | status becomes building |
| POST `design/requests/{id}/decline` | `{note}` | `{request}` | |
| existing `design/templates`, `design/formula/test` | | | |

### 2.2 Requests and approval (`forms.request` plus owner-unit membership)

| Method / path | Request | Response |
|---|---|---|
| GET `form-requests` | – | requests of my units |
| POST `form-requests` | `{kind, unit_key, form_key?, title, details}` | `{request}`. For change/retire/settings, `unit_key` must be the form's owner, else 403 `not_owner`. |
| POST `form-requests/{id}/files` | multipart `file` | `{file: {id, name, mime, size}}`, 201 |
| GET `form-requests/{id}/files/{file}` | – | stream. Allowed for the requester's unit and `forms.design`. |
| DELETE `form-requests/{id}/files/{file}` | – | soft delete, only while open |
| POST `form-requests/{id}/withdraw` | – | `{request}` |
| GET `form-reviews` | – | versions in_review of forms my units own |
| GET `form-reviews/{versionId}` | – | `{form, version, definition, previous_definition, diff: [{path, before, after}], impact: Impact, audiences, home_stats, request}` |
| POST `form-reviews/{versionId}/approve` | `{checksum, applies_to_current_period: bool, note?}` | `{approval}`. 409 `approval_stale` if the checksum differs. |
| POST `form-reviews/{versionId}/request-changes` | `{note}` | `{approval}`; the version goes back to draft |

`Impact` = `{current_period: {id, label} | null, next_period: {id, label}, choices: {next_period: {drafts_moved: 0, drafts_stay: n, reports_unchanged: m}, current_period: {drafts_moved: n, returned_stay: r, reports_unchanged: m}}}`. This fixes appliesTo() (DesignController:302-311), which uses `$form->cycle` instead of the draft's cycle.

### 2.3 Audiences (D27; existing `admin/forms/{key}/audiences`)
- PUT adds a required `request_id`. It must be an owner request of kind `settings` or `change` with status open, building or approved. Otherwise 422 `owner_request_required`.
- The owner and the recipients are always added on the server, so they cannot be unticked.
- `section_key` is validated against the sections of the current version together with the draft's sections. Today it checks the current version only (FormAudienceController:33, :48), which blocks a new form.
- Audit `form_audiences.update` with full before/after (already exists).

### 2.4 Retire effects
- Add `Form::scopeReadable()` (status in published or retired) and `Form::scopeOpenFor(Period $p)` (published, or retired with `p.starts_on < retired_from`).
- Reclassify each existing `status = 'published'` filter:
  - **open:** FormController:20, MyFormsController:64, NotifyOverdue:57, NotifyReminders:77.
  - **readable:** DashboardService:235, RecipientResolver:125, AdminOverviewController:95/118, ReportingPolicyController:46, DistrictReportsController:435/554.
- SubmissionService::draft (:128-132) refuses to *create* a new draft for a closed period with 422 `form_retired`.
- An existing draft can still be saved, synced and submitted (D45 offline rule).

---

## 3. Validation that blocks review and publish

These checks run in `DefinitionValidator::issues()` (strict). They are mirrored in `validate.ts` and added to `tests/definition-vectors.json`, so Pest and Vitest stay in step (L106). None is added to `structural()`, so stored versions still load (L120). The publish response stays 422 `definition_invalid` with `details: [{code, path, message, meta?}]`.

| Spec item | Codes | Status |
|---|---|---|
| duplicate keys | `duplicate_section_key`, `duplicate_field_key`, `duplicate_column_key`, `duplicate_page_no`, `missing_*_key` | exists |
| broken formulas | `invalid_formula`, `invalid_visible_if` | exists |
| broken formulas | **`unknown_reference`** | new. Path is the formula's path; `meta.ref`. A `$key` or column reference in calc, expr, default_expr or visible_if that names no field or column of the form. Host and cross-form functions are not checked. |
| circular computed fields | **`circular_formula`** | new. Path is the first element in the cycle; `meta.cycle: [keys…]`. Graph nodes are field keys and `section.column`. Edges come from calc, default_expr and visible_if: per L122, visibility feeds calculations. DFS reports each cycle once and includes self-reference. |
| missing labels | **`missing_label`** | new. Path is `….label` or `sections[i].title` or `title.en`. Empty English text on the document title, a section title, or any element other than `blank` (static_text: text or label). The existing option, rating, page and sign-off label checks stay. |
| owner (D27) | **`missing_owner`**, **`unknown_owner`** | new, publish and review only. `owner_department` must be exactly one existing department or office key. |
| workflow | `not_approved`, `approval_stale`, `draft_in_review` (409), `no_draft`, `invalid_applies_from`, `form_retired`, `owner_request_required`, `not_owner`, `key_taken`, `version_immutable` (409) | |
| warning only | **`missing_translation`** | Labels without `lg`. Shown as a count; never blocks (English falls back). |

**Risk.** FormSeeder throws on the first issue (FormSeeder:56-60). Before merging, run the new checks over every file in `database/forms` (14 published, 2 in history, 4 in drafts). Fix the current files. Seed history files with `structural()` so frozen v1 files are never edited (P5-4).

The publish button is also blocked on the client by local `definitionIssues`. Today it is blocked only while `dirty` ([key].tsx:145).

---

## 4. App screens

Routes (expo-router):
- `admin/forms/index.tsx`: list with state badges, filters, request inbox.
- `admin/forms/[key].tsx`: the builder.
- `requests/forms/index.tsx` and `new.tsx`: the department or office request flow.
- `reviews/forms/[version].tsx`: owner preview and approval.
- `admin/system.tsx`: audit tab with before/after (§7).

### 4.1 Builder (PC, width of at least 1024 = `sizeClass` desktop)

**Three-pane layout.**
- Left, about 260 px: a palette of section layouts and element types, and an outline tree of sections and elements.
- Centre: the canvas. Real `FormRenderer` blocks in edit mode, each with a select outline, drag handle and drop zones.
- Right, about 360 px: the property panel for the selection.

**Top bar.**
- State badge.
- Save draft, Submit for review, Withdraw, Publish (enabled only when approved and unchanged), and More (Duplicate, Export, Import, Retire).

**Tabs:** Build | Preview | Settings (owner, sent to, seen by) | Home (D41) | Translations | Checks | History (versions, approvals, draft saves) | JSON.

**Property panel.**
- Driven by a registry `features/builder/properties.ts` that maps each level (document, section per layout, element per type, column) to property descriptors. Each descriptor has a control kind: label `{en, lg}`, text, number, bool (NeuToggle), enum (SegmentedControl or NeuSelect), formula (with FormulaHelp and server test), options editor (value plus en/lg), key reference picker, and list editors (entries, column_groups, pages, header, row_checks, block_checks, printed_rows, rating labels, suggest_from).
- Every v2 key in §3, §5 and §6.1 of the spec gets an entry. This closes the gaps listed in the app map, among them display_name, subtitle, instructions, notes, applies_from, requires_sign_off, filler, row_statuses, header, pages, print.font_pt and margins_mm, the section keys, and the element keys.
- A shared `tests/definition-keys.json` lists the keys per level. Pest checks it against the validator; Vitest checks that the registry covers it.

**Fixes to existing code.**
- `CONTAINERS`: matrix uses `rows` and `columns`; repeating_table uses `columns`; table header `columns` become editable; blocks use `block_sections`.
- Add `sign_off` to LAYOUTS.
- `sampleAnswers`: `yes_no` gives a boolean; matrix and church_table samples use the real row shapes.
- Replace the custom Toggle and the fixed colours.

**Preview tab.** Three panes side by side at 1440 px, all driven by the same sample answers. The answers are never saved; a "Regenerate sample" button makes new ones.
- **Phone:** a 390 px frame showing the fill stepper. Extract the stepper from `forms/[id]/index.tsx:383-523` into `features/forms/FillStepper.tsx` and use it in both places, so the preview is the real fill screen.
- **PC:** FormRenderer at full width.
- **Paper:** `PaperPages` from `POST design/forms/{key}/paper-preview`, with a "Sample" watermark. Same L109 model as the PDF.
- Test-fill: the sample answers are editable inside the preview, with recalc and visible_if live. A "Run checks" button shows completeness and the check results. Nothing is sent to submissions.

**Translations tab.** A table of every label path in the draft (labels, options, static_text, check messages, rating labels, page titles, sign-off labels), with English and Luganda side by side, edited inline in the definition (D43). A filter shows the missing ones. Published forms show a note where the L11 overlay differs from the inline text, with a link to admin/translations.

**Settings tab (D27).**
- Owner: a Combobox over departments and offices (kind office). It writes `owner_department`.
- Sent to and Seen by: SelectPane tick lists for the whole form and per section. The owner and recipients are shown ticked and locked. Saving asks for the linked owner request.
- Due offset, cycle, subject level and entry mode.

**Phone and tablet (below 1024).** Read-only: the outline, the three previews stacked, and the History tab. A banner reads "Open on a computer to edit". No edit controls are rendered; the e2e phone project checks this.

### 4.2 Drag and drop
- **Recommended: no new library.** Use react-native-gesture-handler ~3.3 (Pan on a drag handle) and Reanimated 4.7, both installed and both working on web through react-native-web; the PaperViewer already uses them this way.
  - Drop targets are measured with `onLayout` / `measure` into a slot list, with auto-scroll near the edges.
  - The pure reorder functions (`moveSection`, `moveElement`, `insertFromPalette`) live in `features/builder/dnd/ops.ts` and are unit-tested.
- **Keyboard and click alternative** (WCAG 2.5.7): keep the ↑/↓ buttons, add "Move to section…", and let click-to-add from the palette insert after the selection.
- **Owner question, only if the prototype fails:** `@dnd-kit/core` plus `@dnd-kit/sortable`. These are web/DOM only, which is acceptable because editing is PC-only. My rough estimate is about 12 kB plus about 4 kB min+gz. Check the current size on bundlephobia before asking. The owner must say yes before any library is added.

### 4.3 Request and approval screens (these work on phone; directors use phones)
- **Request form:** kind, title, details, and paper scans attached with the camera or a file (reuse `features/admin/upload.ts` / `pickFileWeb`). Then a status timeline: open → building → in review → approved → published.
- **Review screen:**
  - the request and its scans;
  - phone, PC and paper previews (on a phone they stack as tabs);
  - a plain-language change list from `diff`;
  - the impact counts with the D45 choice "applies to the current period" (off by default; when on, it shows how many drafts move);
  - the Home cards preview;
  - Approve (sends the checksum) and Request changes (needs a note).

---

## 5. D41 "Show on the department's Home"

**In the builder.** In the property panel of any numeric element (from MetricFields NUMERIC: integer, decimal, percent, currency, calculated, rating):
- a toggle "Show on the department's Home";
- kind: KPI card, line over time, bars by zone, bars by district, or donut by zone;
- label `{en, lg}`, default the field label;
- total: sum, average or latest.

The settings are saved through `PUT design/forms/{key}/home-stats` (table M7).

**Rules.**
- A field must be a MetricFields key of the draft or of any published version. Otherwise `unknown_field`.
- Fields in sections with `personal_data: "giving"` cannot be chosen (`giving_not_allowed`), so D2 holds by construction.
- Table columns need `"total": "sum"`. Otherwise `no_total_row`, the same rule as `read` null in MetricFields.

**Data.** Read from the `metrics` table (MetricsFlattener) and aggregated across the conference for the owner's Home:
- kpi: this period against the previous one;
- line: per period, year to date by default;
- bars and donut: by zone or district for the latest period.

This builds on D81 (FigureSources) without replacing the fixed figures.

**API.**
- `GET dashboard` adds `home_stats: [HomeCard]` when `role_view === 'department'`, for forms the user's units own.
- `HomeCard = {id, form_key, field_key, kind, label, total, value, previous, series: [{label, value}], by: [{name, value}], sample?: bool}`.

**Live preview.** `POST design/forms/{key}/home-preview` returns the same cards. It uses real metrics when the form has data, and otherwise a sample series flagged `sample: true`.

**One component.** A shared `ui/HomeStatCard.tsx` maps kind to KpiCard or ChartCard (line, bar, donut). Both dashboard.tsx (the department branch at :74-75, :297) and the builder Home tab render it, so the preview matches the real Home.

**Existing forms.** D41 says the agent proposes fields per department and the owner confirms. Ship a proposal table and seed it only after the owner says yes (owner item O3).

---

## 6. Export and import

**File:** `<key>.v<n>.cucform.json`, UTF-8, at most 1 MB.

```json
{ "format": "cuc-form", "format_version": 1, "exported_at": "...", "app_version": "...",
  "form": {"key": "...", "display_name": null},
  "version": {"version": 3, "state": "published", "applies_from": null},
  "definition": { "schema_version": 2, "...": "..." },
  "checksum": "sha256 of canonical JSON (sorted keys, JSON_UNESCAPED_UNICODE|SLASHES)",
  "settings": { "owner_unit_key": "...", "audiences": [{"relation","audience","unit_key","section_key"}],
                "home_stats": [ ... ], "translations": {"lg": {"path": "text"}} } }
```

- No user ids, names, conference ids or answers are included (D40).
- Units are referenced by key.

**Import checks, in order:**
1. Size and MIME (`file_too_large`, `invalid_file`).
2. JSON parse and maximum depth (`invalid_file`).
3. `format` and `format_version` (`unsupported_format`).
4. Checksum (`checksum_mismatch`).
5. Upgrade with `toV2` (v1 files are accepted).
6. `structural()` blocks; strict issues come back as `issues`.
7. Key: `mode=new` needs a free key (`key_taken`), with an optional `key` override that rewrites `definition.key`. `mode=draft_of` needs an existing form with no unpublished version (`draft_exists`).
8. Units: unknown keys are dropped with `warnings: [{code: "unknown_unit", key}]`.
9. Home-stat fields are revalidated.

Import only ever creates a draft. Audiences and home stats from the file are staged on the draft and applied only through the normal owner approval. Export and import are both audited.

Round-trip test: exporting, importing and exporting again gives the same checksum.

---

## 7. Audit with before and after

There is one shape, kept in the existing `audit_logs.meta` (no schema change): `meta = {before, after, …}`.

| Action | meta |
|---|---|
| `form.create`, `form.duplicate`, `form.import` | `{after: {key, owner, version, checksum}, from?: {form, version}, file_checksum?}` |
| `form.draft.save` | `{version, seq, changes: [{path, before, after}], truncated?}`. This is a new `DefinitionDiff::paths()`, generalising diffSummary (:387-423). It is capped at 200 paths or 32 KB; the full text stays in `form_draft_saves`. |
| `form.review.submit` / `withdraw` | `{version, checksum, before: {state}, after: {state}}` |
| `form.review.approve` / `request_changes` | `{version, checksum, applies_to_current_period, note}` |
| `form.publish` | `{version, before: {current_version, status}, after: {...}, changes, moved_drafts}` |
| `form.retire` / `unretire` | `{before: {status, retired_from}, after: {...}, request_id}` |
| `form_audiences.update` | before/after (exists), plus `request_id` |
| `form.home_stats.update` | `{before: [...], after: [...]}` |
| `form_request.*` (create, file add or remove, accept, decline, withdraw) | `{before: {status}, after: {status}, file?: {name, checksum}}` |
| `form.export` | `{version, checksum}` |
| `submission.version_move` (D45) | `{from_version, to_version, kept_copy_revision_id, new_fields}` |

**Viewer.**
- `GET admin/audit-logs` gains `meta` (or a new `GET admin/audit-logs/{id}`).
- `admin/system.tsx` gets a detail drawer with a two-column before/after table.
- Giving data is never in meta, because definitions hold no answers.

---

## 8. Tests the acceptance needs

### Pest (api/tests/Feature/Forms/P5/)

1. **VersionLifecycleTest**
   - draft → in_review → approved → published;
   - changes requested goes back to draft;
   - withdraw;
   - publish without approval gives `not_approved`;
   - an edit after approval gives `approval_stale`;
   - save while in_review gives 409;
   - the first version of a new form applies from the start; a later version applies from the next period.
2. **PublishedVersionImmutableTest**
   - updating the definition, checksum or applies_from throws;
   - delete throws;
   - the API offers no path that changes a published row;
   - the checksum is still the same after publish, approve and retire;
   - an arch test that app/ has no bulk FormVersion update.
3. **RetireTest**
   - a retired form leaves MyForms, reminders, overdue and the list of fillable forms;
   - a new draft gives `form_retired`;
   - an existing open-period draft can still be saved, synced offline and submitted;
   - old reports open through show, paper, pdf and xlsx, district reports and dashboards;
   - unretire;
   - no row is deleted (counts before and after);
   - retiring needs an owner request.
4. **BuilderRolesTest**
   - every `design/*` endpoint gives 403 to an officer, a director, a pastor and a treasurer;
   - approve gives 403 to the IT admin, to another department's director, to another office's officer, and to an owner member without `forms.request`;
   - a change request from a non-owner unit gives `not_owner`.
5. **SeenByTest**
   - extends SectionVisibilityTest through the real PUT;
   - a newly ticked unit opens past reports;
   - a unit that is not ticked gets 403;
   - section ticks filter sections in show, paper, pdf and xlsx;
   - the owner and recipients are always included;
   - a ticked unit outside D2 never receives giving sections or giving attachments in any output;
   - a PUT without an owner request gives `owner_request_required`.
6. **BuilderAuditTest**: each action in §7 writes one row with before/after; a draft save writes a `form_draft_saves` row.
7. **DefinitionValidatorP5Test** plus new vectors: `missing_label`, `unknown_reference`, `circular_formula` (a self-reference and a three-node cycle), `missing_owner`; and every file in database/forms passes.
8. **D45MoveDraftsTest**
   - with the owner's `applies_to_current_period`, open drafts move;
   - answers are copied by key;
   - removed answers are kept in a revision copy;
   - `_meta.new_fields` is set and the filler is notified;
   - returned and submitted reports stay;
   - the impact counts equal the real moves;
   - an offline save against the old version is accepted (merged by key, never 422).
9. **ImportExportTest**: round trip; tampered checksum; v1 file; unknown unit warning; import never publishes; `key_taken`.
10. **FormRequestTest**: file upload limits and MIME; visibility of the files; status flow.
11. **HomeStatsTest**: field validation; giving refused; aggregates for sum, average and latest; preview gives the same shape.

### Vitest (app/tests)
- Validator parity through the vectors, including the new codes.
- Properties registry covers `definition-keys.json`.
- dnd `ops.ts`.
- Fixed sampleAnswers.
- CONTAINERS mapping per layout.
- HomeStatCard mapping.
- Export file builder and checksum, using a canonical JSON shared with PHP through a vector.
- i18n parity for new keys.

### e2e (Playwright)
- **New `e2e/p5-builder.spec.ts`, desktop 1280/1440:**
  1. A director requests a new form and attaches a PDF.
  2. The IT admin accepts, creates the form, drags a section and two fields onto the canvas (mouse; plus the keyboard path), sets labels and a calc, sees the three previews, and submits for review.
  3. The director opens the review, checks the previews and approves.
  4. The IT admin publishes.
  5. A pastor opens My Forms, fills and submits (reusing the smoke.spec core-flow steps), then downloads the PDF through `GET submissions/{id}/pdf` (the p4-acceptance `save()`) and checks `%PDF` and the title.
- **Phone 390:** the builder is read-only (no edit controls) and the review screen can approve.
- **Screenshots** at 1440 in light and dark: list, canvas, property panel, preview tab, settings ticks, Home tab, review screen, audit detail. Follow the screenshots.spec SHOTS_DIR pattern.

---

## 9. Work order (contracts first)

**C0. Contracts (one PR, before any code).**
- An API_CONTRACT.md "Phase 5" section with every endpoint, shape and error code above. Fix the publish `applies_from` note at :679.
- TS types in `features/builder/api.ts`, `features/requests/api.ts` and `features/dashboards/api.ts`.
- New vectors in `tests/definition-vectors.json`.
- `tests/definition-keys.json`.
- The export format fixture `tests/form-export-vectors.json`.
- docs/form-definition-v2.md §10: add the new codes.

**Backend**
1. B1: migrations M1–M8; the FormVersion immutability guard; the seeder sets `state`; FormPolicy.
2. B2: validator `missing_label`, `unknown_reference`, `circular_formula`, owner checks (PHP formula reference extraction from the AST); run them over all files and fix the files; history seeded with structural (P5-4).
3. B3: saveDraft through structural plus returned issues; `form_draft_saves`; DefinitionDiff and audit before/after.
4. B4: the review flow (submit, withdraw, approve, request-changes, publish gate); the impact endpoint; fix appliesTo.
5. B5: form requests, request files, and accept/decline.
6. B6: retire and unretire; the readable/openFor scopes at the 11 filter sites; the SubmissionService guard.
7. B7: the D45 move of open drafts on publish; the offline merge path.
8. B8: audiences tied to owner requests; draft section keys; owner and recipients always included.
9. B9: duplicate, export and import.
10. B10: `PaperData::fromDefinition` and paper-preview.
11. B11: home stats table, aggregation, dashboard `home_stats`, home-preview.

**Frontend**
Steps F1–F2 can start on C0 using mocks (the p2-shots mocking style).
1. F1: fix the editor bugs; the property registry and panel, with every key.
2. F2: the canvas, outline and palette; dnd with gesture-handler and Reanimated, plus the keyboard path; read-only below 1024.
3. F3: extract FillStepper; the three-pane preview with paper-preview and test-fill.
4. F4: Settings tab (owner Combobox, SelectPane ticks per form and section, request link).
5. F5: Translations tab.
6. F6: state badges, submit/withdraw/publish/retire/duplicate; the publish dialog with impact; History tab.
7. F7: request screens (with uploads) and the review and approve screen (phone-first).
8. F8: Home tab and HomeStatCard; the department dashboard renders `home_stats`.
9. F9: export download and import upload with an issues report.
10. F10: audit detail drawer.
11. F11: the e2e spec, screenshots and the Vitest additions.

**Order of dependencies.** C0 comes first. Then B1 → B2 → B3 → B4. B5, B6, B8 and B10 can run in parallel after B1. B7 needs B4. B9 needs B3. B11 needs B1. Each F step merges after its matching B step: F3 after B10, F6 after B4/B6, F7 after B4/B5, F8 after B11, F9 after B9. The e2e runs last.

---

## 10. Lead decisions (D84: decided by the Lead, pending the owner's review)

The draft's open points P5-1 to P5-15 and O1 to O4 are settled here. Reference image for the builder (D17): `docs/design-references/form-builder.png`.

**L141. Who approves.** A user who holds `forms.request` and has a current posting to the owning unit (`forms.department_id`) approves a version or a request. The person who submitted the version for review never approves it, and the IT admin never approves (D19, D27). Any such member of the owner unit may approve; there is no second approver (O4; the owner can ask for "director only" later, which needs a role flag on the posting).

**L142. Every publish needs the owner's approval; a request is optional.** D27 says the owner approves changes, so even a typo fix goes through review. A formal request (D4) is needed for a new form, a retirement and a ticks change, not for a fix the IT admin starts.

**L143. Drafts save with the structural checks only.** A half-built canvas must be savable. Strict and publish checks come back as `issues` on save and block submit-for-review and publish.

**L144. The new checks (`missing_label`, `unknown_reference`, `circular_formula`, `missing_owner`, `unknown_owner`) go into the strict validator, in PHP and TypeScript, with vectors.** The current files in `api/database/forms/` are fixed to pass them. History files seed with the structural checks, so frozen versions are never edited (L106, L120).

**L145. "Retired" is a form state with `retired_from`** (the next period start by default). Every filter on `status = 'published'` is split into "readable" (published or retired: dashboards, district reports, recipients of old reports) and "open for a period" (fillable forms, reminders, overdue). A new draft for a closed period is refused with `form_retired`; an existing draft can still be saved, synced and sent (D45). Nothing is deleted.

**L146. D45 "applies to the current period" moves open drafts only.** Returned and sent reports stay on their version. An offline save against the old version is merged by key and never refused. Removed answers are kept in a revision copy and stay in the stored answers, unread. New fields are highlighted and the filler is told.

**L147. Ticks change only with an owner request or an owner approval.** A ticks change is linked to a request of kind `settings` or `change`, or staged on a draft and applied when the owner approves it. The owner and the recipients are always added on the server. Ticks never expose giving by name (D2).

**L148. The owner sees a version from "in review" on**, not while it is being built; the approval binds the version's checksum, so an edit after approval needs a new approval (`approval_stale`).

**L149. Home statistics (D41) are kept outside the version**, in their own table, edited by the IT admin, audited, and shown to the owner in the review. Fields in a giving section can never be chosen (D2).

**L150. Duplicate copies the definition only**, not the ticks or Home statistics. The owner defaults to the source's owner and can be changed.

**L151. The builder's paper preview is the L109 paper model, not a PDF**, marked "Sample", with no reference and no QR. Nothing is stored.

**L152. `applies_from` comes from the definition.** API_CONTRACT.md's publish line is corrected.

**L153. Editing needs a desktop width (1024 px or more).** Tablet and phone show the builder read-only; the owner's review and approval work on a phone.

**L154. `missing_translation` is a warning, never a blocker** (English falls back; D43).

**L155. Only the owner unit can request a change, retirement or ticks change of an existing form.** Other units contact the owner.

**L156. No drag-and-drop library.** Dragging uses react-native-gesture-handler and Reanimated, already installed, with a keyboard and click path for every move (WCAG 2.5.7). If that fails, the Lead asks the owner about a library with its size first.

**L157. Owners of the three forms with none.** `church_monthly` (the Monthly Report to the Office of the CUC President) is owned by the President's office (D21, D27). `secretary_stats_q` is owned by the Executive Secretary's office (D21). `district_monthly` is a different form (phase 0 findings) that goes to the President; the Lead gives it to the President's office as its recipient, pending the owner's review.

**L158. Home statistics for the existing forms wait for the owner.** D41 says the agent proposes and the owner confirms: phase 5 delivers the proposal table per department (`docs/p5/HOME_STATS_PROPOSAL.md`) and seeds nothing until the owner says yes.

**L159. The first version of a brand-new form applies from the start**, so it can be filled in the current period; later versions follow D45 (next period by default).

### Critical files for implementation
- d:/CUC App/CUCReporting_App/api/app/Http/Controllers/Api/V1/Admin/DesignController.php
- d:/CUC App/CUCReporting_App/api/app/Forms/DefinitionValidator.php (and its mirror, d:/CUC App/CUCReporting_App/app/src/features/forms/validate.ts)
- d:/CUC App/CUCReporting_App/api/app/Models/FormVersion.php and d:/CUC App/CUCReporting_App/api/app/Models/Form.php
- d:/CUC App/CUCReporting_App/app/src/app/(app)/admin/forms/[key].tsx
- d:/CUC App/CUCReporting_App/api/app/Services/Export/PaperData.php (paper preview) and d:/CUC App/CUCReporting_App/api/app/Services/RecipientResolver.php (D27)