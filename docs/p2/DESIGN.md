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
