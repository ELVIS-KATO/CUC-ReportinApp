# Phase 2 design: CUC settings without code

Owner decisions: D6, D29, D33–D35, D42, D43, D46, D80–D84. Lead decisions L1–L16 below are taken under D84 and wait for the owner's review.

## 1. Scope and delivery

Phase 2 is delivered as two pull requests:

| PR | Branch | Content |
|---|---|---|
| 2A | `p2/settings` | Settings registry, organisation and letterhead, terminology, calendar (timezone, week start, fiscal year), money (currency, decimals, denominations, fund-column setting), dashboard figure sources, translations (app labels and form labels), the D80 moves, the idle-timeout fix, `GET /config`, the IT admin settings and translation screens. |
| 2B | `p2/structure` (stacked on 2A) | D29 and D42: zones, the station, districts and churches managed by the IT admin (add, edit, rename, move, retire), church and district types, a church moved to another district from a chosen date, before/after audit and a change history. |

**L1. Two pull requests.** Reason: 2A is configuration that every later phase reads; 2B is a separate data-model change (dated church moves) with its own risks. Smaller PRs are easier for the owner to review.

## 2. Settings registry (2A)

**L2. A typed registry in code, values in the database.** `App\Support\Settings\Registry` lists every setting key once: group, type, validation rules, default, whether it is public (sent before sign-in) and whether a change applies only from the next period. Values live in the existing `settings` table (one row per conference and key, JSON value, soft deletes). The registry holds only neutral defaults (no CUC text); CUC's values are written by a data migration and by `DatabaseSeeder`. Columns that already hold a value on `conferences` (`name`, `default_language`, `default_currency`, `logo_path`) stay where they are and are exposed through the same API, so there is one way to read and write every setting and no value is stored twice.

Every change is audited (`settings.update`) with the key, the old value and the new value. Reads are memoised per request.

Groups and keys (exact names and types are fixed by the backend in `API_CONTRACT.md` before coding):

| Group | Keys |
|---|---|
| Organisation | name (conference column), short name, app name, reference prefix, letterhead lines (address, phone, email, website), logo (conference column), PDF wording: office-use label, footer text |
| Calendar | timezone, week start day, fiscal year start month, cycles in use |
| Money | default currency (conference column, `currencies` table holds code, symbol, decimals), note denominations per currency, fund columns (list of key, labels, trust or local, order, active) |
| Languages | enabled languages, default language (conference column) |
| Dashboard | figure sources (D81) |
| Exports | forms that have an assembled export (today `womens_ministries_q`) |
| Session | idle timeout minutes (already defined, now read) |
| Backups | file name prefix, retention (already defined) |

Send rules, due dates, reminders and the edit window are already `reporting_policies` (phase 1, D33–D35). The settings screen links to them; they are not duplicated in the registry.

**L3. Wording with tokens.** PDF wording and the reference prefix may use `{short_name}` and `{name}`, filled from the organisation settings, so renaming the conference changes every print without editing each text.

**L4. Fund columns: the setting now, the list in phase 11.** The fund-column setting exists and is validated, but stays empty for CUC until Q20 is discussed with the owner (as `AGENT_PROMPT.md` phase 2 says). Nothing reads it yet.

**L5. Denominations from the paper.** The paper Cash Declaration (INVENTORY row 18) prints UGX 50,000 · 20,000 · 10,000 · 5,000 · 2,000 · 1,000 · 500 · 200 · 100 · 50. These are written as CUC's data for UGX. The table of other currencies on the paper has typed-in denominations, so other currencies start empty.

**L6. Timezone (D82).** The setting `calendar.timezone` (CUC: `Africa/Kampala`, written by data migration and seeder) replaces every inline `Africa/Kampala`. `config('app.timezone')` stays UTC and is the code fallback. One helper (for example `Conference::timezone()` or a `ConferenceClock`) gives "now" and "today" in the conference timezone; every current inline use goes through it.

**L7. Fiscal year and week start.** Stored now, defaults unchanged behaviour (January; weeks dated by Sabbath as in phase 1). Year-to-date figures on dashboards start at the fiscal year start month. Changing either applies from the next period (like D33) and the API refuses a change that would alter an open period.

**L8. Idle timeout.** `IdleTokens` reads `session.idle_timeout_minutes` (default 120, today's value) instead of its constant. The per-role session times of D46 are phase 9.

## 3. Dashboard figure sources (D81)

**L9. One setting maps figures to form fields.** `dashboard.figures` maps each figure the code computes (for example `tithe_received`, `tithe_remitted`, `membership`, `baptisms`, the district-monthly church grid, the President's report) to `{form_key, field_key, row_key?}`. The code names figures, never forms or fields. The API validates each mapping against a published form version (the form and the field must exist; a money figure needs a money field). CUC's current mapping is written by a data migration, so dashboards answer exactly as before. The assembled export route takes the form from the `exports.assembled_forms` setting instead of naming `womens_ministries_q`.

A test changes a mapping to another form and checks that the dashboard follows it with no code change.

## 4. Translations (D43)

**L10. One overlay table.** New tenant table `translations` (`conference_id`, `locale`, `namespace`, `key`, `value`, who changed it, timestamps, soft deletes, unique per conference, locale, namespace and key). Namespaces:

- `app`: overrides of the app's labels. The bundled `app/src/i18n/en.json` stays the list of keys and the English source; `lg.json` stays the bundled Luganda. The IT admin may override either language (so English wording is also editable, which gives terminology for free).
- `term`: names of levels (zone, station, district, church, singular and plural), roles and departments, read by both the app and the server (PDF, Excel, notifications).
- `form`: labels of a form, keyed by form key and label path (title, section titles, field labels, help text, options).

**L11. Translations do not create form versions.** A published form version never changes. A form-label translation is an overlay applied when a form is shown, previewed or exported in that language; what the form collects does not change, so no new version is needed. The builder (phase 5) edits the same overlay.

**L12. How the app gets them.** `GET /i18n/{locale}` returns the overrides for one locale with a version stamp (ETag), cacheable, readable before sign-in for the `app` and `term` namespaces only (labels are not secret). The app merges them over its bundle at start-up, keeps the last copy on the device for offline use, and refreshes when the version changes. Missing Luganda falls back to English. Form overlays come with the form (`GET /forms/{key}`).

**L13. "Missing" on the translation screen.** A Luganda label is missing when there is no Luganda override and the bundled Luganda is absent or identical to the English (the placeholders listed in `docs/luganda-review.md`). The screen shows English and Luganda side by side, filters missing, searches, and saves. The agent never machine-translates or invents Luganda.

## 5. Terminology, departments and roles

**L14. Department and role rights stay in code.** The IT admin edits department names (in every language), adds and retires departments, and edits the names of roles and levels. What each role may do stays in the grant table in code (`Access.php`). Reason: those grants enforce D2 (giving by name) and D19 (officers do not manage users); making them editable would let a setting break the rule. No department today needs different rights. If the owner wants per-department rights later, they will be chosen from a fixed list that excludes giving data and user management.

## 6. D80 moves

| Today | After |
|---|---|
| Conference name in `AssembledWomens.php`, fallback in `PaperData.php` | Organisation settings |
| Logo file list and fallbacks (API `resources/brand/`, app `assets/brand/`, `BrandLogo.tsx`) | Logo setting; the bundled logo is only the offline fallback of the build (L15) |
| PDF "— for CUC office use", footer "Generated from the CUC reporting system" | PDF wording settings with `{short_name}` |
| Reference prefix `CUC` fallback | `org.reference_prefix`; references already issued never change |
| `UGX` in `DashboardService` and app formatting (3 places) | Conference default currency with its symbol and decimals; one app money formatter |
| `cuc-backup-` file name | Backup file prefix setting |
| Sample church-import CSV `KMZ,Kampala Central…` | Built from the conference's own first zone and district, or neutral placeholders |
| App name "CUC Reporting" | App name setting, shown from `GET /config` (cached) |
| `app/app.json` Expo defaults (name, slug, scheme `app`, splash colour) | **L15.** Build-time values in `app/app.config.ts` read from a small brand file (`app/brand.json`) that the deployment fills; documented in `docs/deployment.md`. Native name, slug and scheme cannot change at run time, so they are build configuration, not database settings. |
| Inline `Africa/Kampala` (10+ files) | Conference timezone (L6) |
| Form and fund keys in dashboards and controllers | Figure sources (L9) |

## 7. `GET /config`

**L16. Public and signed-in parts.** Without sign-in: name, short name, app name, logo URL, enabled languages, default language and the translations version, which is what the sign-in and registration screens need. Signed in: also level, role and department names, currency (code, symbol, decimals), timezone, week start and fiscal year start. Never secrets, never report figures.

## 8. Screens (app)

IT admin, under Admin:
- **Settings**: Organisation and letterhead (logo upload, live letterhead preview), Calendar, Money (currency, decimals, denominations; fund columns shown read-only with "set up with the treasurer work"), Languages, Dashboard figures (pick a form, then a field), Session and backups. Each section shows what changes and when ("applies from the next period" where L7 says so).
- **Translations**: the side-by-side list (L13) for the app, terms and each form.
- **Terminology**: the level, role and department names in every enabled language (the `term` namespace).

Everyone: level, role and department names, the app name and money come from `GET /config`; no screen hard-codes them. No screen mentions other fields (D6).

## 9. Acceptance

- Changing a level name, a fund column or the letterhead in settings changes the app and the printed forms (PDF and Excel) with no code change (Pest and Vitest).
- Changing a figure source moves the dashboard figure (Pest).
- Translations: an override shows in the app and in a form; missing Luganda falls back to English (Vitest and Pest).
- A grep check (a test) that no string from the D80 list remains in `api/app`, `api/resources/views` or `app/src`.
- Every settings change is audited with before and after.
- Phase checks: Pest (timeout), `tsc`, lint, Vitest, `composer audit`, `npm audit --omit=dev`, screenshots of the new screens at 1440 and 390 px in light and dark, PDF preview of a changed letterhead.

## 10. Phase 2B: CUC's structure managed by the IT admin (D29, D31, D38, D42)

Facts (main at `4d2c847`): `submissions` and `metrics` already store `district_id` and `zone_id` when a report is made, so past reports keep their district and zone. `churches.district_id` and `districts.zone_id` hold only the current placement. Church types are a constant `organised, company, branch` in `ChurchController`; districts have no type. The IT admin's `structure.manage` already allows moving a church; officers have `structure.rename` (name and type anywhere); pastors maintain their own district's church list.

**L17. Dated placements.** New tenant tables `church_placements` (church, district, `from_date` inclusive, `to_date` exclusive or null) and `district_placements` (district, zone, same dates), backfilled with one open row per existing church and district starting at the earliest period start. `churches.district_id` and `districts.zone_id` stay as the current placement for fast reads. A move takes effect on its date: a move dated today or earlier updates the current placement at once; a future-dated move is applied by a scheduled command on its date (the existing scheduler, one cron line). Every place that needs "the churches of a district for a period" (church grids, rows from data, church-level subjects, dashboards by church) uses one helper that reads the placement valid on the period's start date.

**L18. A move is never back-dated into sent reports.** The move date may not be earlier than the start of the church's earliest open period. Reports already sent keep the district they were sent under (they are never rewritten). Drafts of that church for periods starting on or after the date follow the church. Before saving, the admin sees a preview: which drafts move, which sent reports stay.

**L19. Retire, not soft delete.** Zones, districts, churches and types get `retired_on` (date) and leave every list for new periods from that date; they stay visible on past reports, filters for past periods and history. Reason: a soft delete hides a row from every query, so past reports would lose their church, district or zone names; D29's intent is that past reports keep them. A retired item can be restored. Rows are never hard-deleted. Retiring a district or zone that still has active children is refused until the children are moved or retired.

**L20. Types are a list.** New tenant table `structure_types` (`level` church or district, `key`, English name, sort, `retired_on`); Luganda names through translations (`term` namespace `church_type.<key>`, `district_type.<key>`). Seeded church types: the three in code, named from the paper Development form: Organized church (`organised`), Company (`company`), Sabbath School branch (`branch`); spelling per D9 follows the paper's own word, "Organized". No district types are seeded (none exist in code or on the papers); the column is optional. Retired types stay on past records (D42).

**L21. History.** Every create, rename, type change, move, retire and restore is audited with before and after. The admin sees a per-item history (who, when, what changed). Officers' renames show in the same history (D29).

**L22. Station.** The station is a zone of type `station` (D38). More than one station is allowed but warned, like other D31 soft rules.

**Screens (2B).** Under Admin → Structure: a tree (zones and the station, then districts, then churches) with search; add, rename, change type, move (with date and preview), retire and restore; the types list; the history panel. Uses the D25 cascading pickers. Officers' existing rename screen (phase 8) is unchanged.

**Acceptance (2B).** Pest: a church moved from a date appears in the new district's grid for periods from that date and in the old district's before; sent reports keep their district; drafts follow; back-dated moves are refused; retiring hides from new periods and keeps past reports readable; types retire without changing past records; every change audited with before and after; tenant scoping. Vitest for the tree and the move preview. Screenshots at 1440 and 390 px, light and dark.

**Lead decisions taken while building 2B (D84).**
- **L58. Dates are typed.** Move, retire and restore dates are a `YYYY-MM-DD` box checked on the device, with the API's earliest allowed date offered as a one-tap choice. A calendar picker comes with the phase 3 date picker (L30), without a new library.
- **L59. Preview before confirm.** A move or retirement can be confirmed only after its preview has been run for the chosen target and date; changing either clears the preview.
- **L60. Retired items leave new choices.** Pickers hide retired zones, districts, churches and types; only filters over past periods still show them.
- **L61. One place per name.** English type names are edited on the Types tab; Luganda names on the Terminology screen (`term` namespace).
- **L79. Treasurers can register themselves.** The registration screen offers `church_treasurer` and `assistant_treasurer` beside the two pastor positions, with the church step required; their accounts wait for the district pastor's approval (D37), as `POST /auth/register` already allowed since phase 1. Associate pastors may pick a church (D24); district pastors do not.
- **L80. Two type lists.** The structure console reads `/admin/structure/types` (it needs retired types and `in_use`); every other picker reads `meta.types` of `GET /churches`.
- **L87. Cancelling a planned retirement keeps the parent check.** A restore that cancels a future `retired_on` (L86) is still refused with `parent_retired` when the parent is not listed for good, so no church is left listed inside a retired district.
- **L88. Manual reminders follow the scheduled ones.** `POST /admin/reminders` for a church-level form reaches the same people as the cron: the pastors of the church's district on the period's start.
- **L89. "Not listed", not "retired".** The app words `422 subject_retired` as "not listed for that period", which also covers a district or church created from a later date; the code stays as it is.
- **L90. Tests run on a fixed date.** The suite freezes time to a fixed instant in conference time; a test that needs another date travels to it explicitly. The suite must pass on any day (D55).

## 11. Lead decisions taken while building 2A (D84)

- **L34. Sentences keep their wording.** Sentences that contain a level word ("Report for the whole district", "{{count}} districts") stay bundled app labels, which the IT admin can edit on the Translations screen. Only name-like labels (column heads, filters, pickers, group labels, role and department chips) read the terms. Reason: templating every sentence with a term breaks Luganda grammar and the existing translations.
- **L35. Neutral offline first-run values.** Before the app has ever reached the server, money prints without a currency code, times use UTC, and the bundled English level and role names are used. The bundled app name is the only organisation wording in the app code (its offline first-run fallback).
- **L36. Brand colours in `brand.json` are copies.** `app/brand.json` copies the splash and icon colours from the theme tokens; they change together (documented in `docs/deployment.md` 11a).
- **L37. No client ETag.** The app fetches translations only when `translations_version` in `GET /config` changes; the browser does the HTTP caching. The server still answers `If-None-Match`.
- **L38. `react-native-svg` advisory.** `npm audit --omit=dev` (23 Dec 2026) reports `domutils` (high) and `css-what` (moderate) through `react-native-svg` → `css-select`. They concern parsing untrusted SVG or HTML text; the app draws SVG from components and parses no SVG text it receives, and logo uploads no longer accept SVG. The only fix offered is a forced breaking downgrade, so it waits for a `react-native-svg` release; re-checked every phase.
- **L39. Figure and export pickers read the form builder's list.** The IT admin holds `forms.design`, so the pickers use `GET /design/forms`; without it the field becomes a typed `section.field` box. A later contract may carry the forms and fields in the setting's options.
- **L40. Fiscal year start is a month picker** (the one presentation special case on the settings screen).
- **L41. Translation search and the missing filter run on the device** (about 900 app labels, fetched once, shown 40 at a time).
- **L42. Each settings section saves on its own**; unsaved edits are dropped when the admin switches section.
- **L43. Logo upload and removal take effect at once**, without the section's Save; the screen says so.
- **L44. Prints default to English.** PDF and Excel downloads offer a language only when more than one is enabled, and default to English so prints stay as the paper originals.
- **L45. Translations use `settings.manage`.** No new permission; the IT admin edits translations with the settings right.
- **L46. English department names live on the departments screen**; the `term` overlay refuses `department.*` in English, so there is one place for each name.
- **L47. Week start `sunday` or `monday`.** At the change there is one day of gap or overlap; weekly periods keep their Sabbath number and label.
- **L48. A fiscal-year change** takes effect at the next fiscal year with one short transition year (labels `Year 2027`, `Year 2027/28`, or `Jan – Mar 2027` for the short year).
- **L49. Future periods are re-dated** by soft delete and regeneration; the change is refused (`422 period_in_use`) when one of them already has a report or waiver.
- **L50. The demo conference prints "DEMO".** Its short name is `DEMO`, so its prints and references are never mistaken for CUC's.
- **L51. `GET /config` without a token** answers for the first active non-demo conference (there is one: CUC, D6).
- **L52. `calendar.cycles` is stored now** and read by the form builder in phase 5.
- **L53. App translation keys are checked by pattern only** on the server (the bundled `en.json` belongs to the app); "missing" for app labels is worked out on the device (L13, L41).
- **L54. Security patch updates are applied without asking.** A `composer audit` or `npm audit` advisory fixed by a patch or minor update of a package already in the lock file is applied in its own commit, with the suite re-run (D55). Adding a package, or a major update, still needs the owner's yes.
- **L55 (review B2, S8; replaces L39).** A dashboard figure can come from a scalar number field (read where the metric has no row) or from a table column that has a totals row; a column without a total is refused, since it would always read zero. The settings API sends the eligible fields and forms with the setting, so the screen needs no access to the form builder and offers exactly what the server accepts.
- **L56. Neutral storage keys.** The web API-base override key is `api_base` and the token key `auth.token`, each reading its old `cuc_` key once. The local preference keys (`cuc_pref_*`) are internal, never shown, and stay as they are, to avoid one more migration on every device.
- **L57. Labels that carry a currency** have a `_nocur` variant used when no currency is known yet (first run offline), so no empty brackets show.
- **L74. A table column used as a figure source may name another row** (`row_key`) of that table; a scalar field may not.
- **L75. Excel cells never hold formulas.** Text stays text (a quote prefix for `= + - @`); a value becomes a number only when it is a plain unsigned decimal with no leading zero, so phone numbers, negative counts and formatted amounts stay text.
- **L76. Reference prefix length.** A prefix that would be longer than 32 characters once its tokens are filled is refused on save; a later rename that makes it longer cuts it instead of refusing.
- **L77. One-line settings refuse control characters** (`string`, `email`, `url`, `timezone`); the letterhead address may contain line breaks. The backup writer strips them as well.
- **L78. Backup file names keep a UTC timestamp**, so files sort the same on any server.

L58–L61 and L79–L80 (structure screens) are in section 10; L62–L73 (structure API) in `API_CONTRACT.md` "Phase 2B".
