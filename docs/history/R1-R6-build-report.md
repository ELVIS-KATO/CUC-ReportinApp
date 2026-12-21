# Build report — CUC Reporting System

Final report for the phased build (R1 → R6). Architecture: **Laravel 12 JSON
API** (`api/`) + **Expo / React Native Web SPA** (`app/`), targeting iFastNet
shared hosting (Apache + PHP 8.3 + MariaDB, one cron line, no daemons).

## What was built, per phase

### R1 — Foundation
- Laravel 12 API skeleton: Sanctum token auth, spatie/laravel-permission role
  model (`api/app/Support/Access.php` — 11 roles, granular permissions),
  conference/zone/district/church/org data model, migrations + seeders,
  registration → approval → sign-in flow with account statuses, login
  throttling, password rules, data-policy acceptance.
- Expo app shell: expo-router navigation, glass/neumorphic design system,
  auth screens wired to the API.

### R2 — Form engine & definitions
- JSON form-definition engine (`api/app/Forms/`): sections, fields,
  repeating tables, blocks (per-church / district scope), derived rows,
  carry-forward columns, review panels, visibility rules.
- Formula language: shared spec (`docs/formula-spec.md`), shared test vectors
  (`tests/formula-vectors.json`) executed by **both** the PHP evaluator and
  the TypeScript port — parity is enforced by tests.
- Cross-form `monthly_sum()`, `prev()`, `target` prefills; all paper forms
  encoded (`api/database/forms/*.json`) and validated by `tools/verify_forms.py`.

### R3 — Workflow, scope & reporting UI
- Submission pipeline: draft → submit → review → return / mark-received /
  reopen, with immutable revisions.
- `ReportScope`: fill vs view rights — officers read everything, only
  pastors/zone leaders/live delegations can type; delegations are time-boxed
  fill grants.
- Notifications (in-app inbox), dashboards, church register, My Forms,
  form renderer with autosave, N/A flags, preview & submit.

### R4 — Attachments, offline, exports, push, backups
- Scope-checked attachment upload/download/delete (camera or library picker).
- Shared-draft polling with ETag/304, offline queue + merge in the app.
- Paper-identical PDF (dompdf) and Excel exports per submission and filtered
  lists; assembled women's-ministry export.
- Push: device tokens + queued Expo/Web Push dispatch (Web Push self-disables
  without `gmp`; VAPID keys via `php artisan push:vapid-keys`).
- Backups: streamed PHP/`mysqldump` dumper → `storage/app/backups/*.sql.gz`,
  weekly schedule + stale-backup reminder, admin Backups screen, restore docs.

### R5 — Admin, builder, design system, e2e, hardening
- Admin suite: users/teams/reference/comms/system endpoints + screens,
  announcements, zone→district church picker, support access, demo conference
  seeder + `demo:reset`.
- Form builder: draft/publish versioning per period, per-form due offset,
  structured validation issues, formula tester, sample-data preview, starter
  template, non-clobbering seeder.
- Design system: i18n (en/lg) everywhere, light/dark themes, bundled fonts,
  dashboard charts, top-bar search, DataTable (sort/columns/CSV), accessibility
  pass, offline banner.
- Backend additions: `PATCH me/preferences`, scoped `GET search`, dashboard
  `membership_trend`.
- Browser e2e: Playwright smoke suite; fixes for dead inputs, autosave
  stale-closure data loss, sticky-overlay cells, warning waits.

### R6 — Release engineering (this phase)
- `deploy/build-package.sh`: idempotent packaging script →
  `deploy/dist/cuc-reporting-<date>.zip` (20 MB, 8 657 files) containing the
  production API tree with `composer install --no-dev --optimize-autoloader`
  already run, the fresh Expo web export, a clean `storage/` skeleton (no user
  files/backups), `docs/`, `deploy/` helpers and `.env.production.example`.
  Zip layout: `api/` code **outside** `public_html/`; `public_html/` = SPA at
  `/` + Laravel front controller at `/api/` (index.php pre-patched) + SPA
  fallback `.htaccess`.
- `deploy/post-deploy.sh`: `.env` from template → `key:generate` →
  `migrate --force` → `db:seed` → storage symlink → prints the cron line.
- `docs/deployment.md` (full iFastNet guide), `docs/user-guide.md`
  (role-based), root `README.md`, this report.
- Removed stray Laravel-Vite scaffolding (`api/package.json`,
  `api/vite.config.js` — unused by this API; `composer.json` dev/setup
  scripts updated to match).
- `app/src/lib/api.ts`: production web builds now resolve the API as
  `<same-origin>/api/v1` (no baked domain — one zip works on any host), and
  the `localStorage.cuc_api_base` override now applies in production web too.

## Verification results

| Suite | Command | Result |
|---|---|---|
| Pest (API) | `cd api && ./vendor/bin/pest` | **195 passed / 801 assertions, 0 failures** (27.6 min full run) |
| TypeScript | `cd app && npx tsc --noEmit` | clean, 0 errors |
| ESLint | `cd app && npx expo lint` | 0 errors, 2 pre-existing warnings (`import/no-named-as-default-member` in `src/i18n/index.ts`) |
| Vitest | `cd app && npx vitest run` | **97/97 passed** (5 files) |
| Playwright e2e | `cd app && npx playwright test` | 7 tests: route crawl ×5 roles + public routes + core pastor→admin flow (run during R5; requires the :8001 test API) |
| Package | `deploy/build-package.sh` | zip built; `php artisan --version` in staged tree → Laravel 12.76.0; `php -l` clean on artisan/bootstrap/index.php; `vendor/autoload.php` present; index.php paths verified |

> Pest note: the full suite ran once end-to-end for R6 — 195 tests, 801
> assertions, all green (the BackupTest file alone takes ~9 min because it
> restores a real dump into a scratch database).

## Key decisions (see DECISIONS.md for the full log)

- **`monthly_sum()`** for quarterly-vs-monthly comparisons; `prev()` +
  `carry_forward` cover previous-period values — no `offset()` needed.
- **Blocks layout** for stewardship_q scope switch (per-church vs district);
  both modes' answers kept, `activeKeys` decides what counts.
- **Fill ≠ view**: `canFill*` vs `canView` split; delegations are themselves
  fill grants with no extra permissions.
- **Departmental return** restricted to the director's own department forms.
- **Versioned form publishing** per period — edits never mutate submitted data.
- **Same-origin API on web** (`<origin>/api/v1`) so the production zip is
  domain-independent; `cuc_api_base` localStorage override retained as an
  escape hatch in all web builds.
- **No `config:cache` in the package** — it bakes `.env`; documented as a
  post-launch optimisation instead.
- **Composer `--no-dev` at package time** — shared hosts may lack composer.

## Known limits

- **Native push** requires an EAS build (Expo Go cannot do remote push); web
  push additionally needs PHP `gmp` + VAPID keys — on stock iFastNet it
  self-disables and the in-app inbox still works.
- **`mysqldump` is normally absent on iFastNet** — the built-in PHP dumper is
  used automatically (chunked `SHOW CREATE TABLE` + SELECTs into `.sql.gz`).
- **Luganda translations need owner review** — `docs/luganda-review.md` lists
  the strings flagged for a fluent speaker (`lg.json` is complete but
  unreviewed).
- **Spec sections 12–19 were absent from the source docx** — those areas
  (whatever they covered) were implemented by engineering judgment; see
  DECISIONS.md and `docs/source-typos.md`.
- Source documents contain typos/inconsistencies — catalogued, not silently
  "fixed" (`docs/source-typos.md`).
- Web export uses absolute asset paths → SPA must be served at the domain
  root (the package layout does this; serving under `/app` would break).
- `storage:link` may fail on hosts that disable `ln -s` — documented copy
  fallback in deployment.md §6.

## What the owner must supply

1. **iFastNet/cPanel account** + domain + SSL (AutoSSL).
2. **MySQL database credentials** (created in cPanel).
3. **The official SDA logo** — replace `sda-logo.placeholder.{png,svg}` in
   `app/assets/brand/` and `api/resources/brand/` before release (or upload it
   post-launch via Admin → Conference settings, which covers the app header
   and PDFs at runtime).
4. **SMTP mailbox credentials** (optional — in-app notifications work without
   mail; `MAIL_MAILER=log` disables outbound mail).
5. **VAPID keys** (optional — `php artisan push:vapid-keys` on the server,
   needs `gmp`).
6. **Luganda review** by a fluent speaker before go-live.
7. **Real pastor/zone/district data** — the seeder ships demo structure;
   production zones/districts/churches are entered via Admin → Reference or
   the CSV church import.
8. **Seed password decision** — set `SEED_PASSWORD` before first `db:seed`.
