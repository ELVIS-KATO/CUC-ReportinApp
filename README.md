# CUC Reporting System

Quarterly & statistical reporting for the **Central Uganda Conference (CUC)**
of Seventh-day Adventists — pastors, zone leaders and delegated reporters fill
in the conference report forms; officers review, return and consolidate them;
the conference admin manages users, forms, targets, exports, backups and
auditing.

Built as a Laravel 12 JSON API + Expo (React Native Web) single-page app,
designed to run on **iFastNet shared hosting** — no Node, composer, queue
daemon or websockets required on the server.

## Repository layout

| Path | What it is |
|---|---|
| `api/` | Laravel 12 API (PHP 8.3). Sanctum token auth, spatie/laravel-permission roles, Pest test suite, form definitions in `database/forms/*.json`, seeders, PDF/Excel exports, push notifications, weekly backups. |
| `app/` | Expo app (expo-router, React Native Web export). TypeScript, TanStack Query, i18n (en/lg), offline draft sync, Vitest + Playwright e2e. |
| `docs/paper-forms/` | Paper originals (.docx/.xls/.jpg), extracted text and `INVENTORY.md`, the source of truth for each form. |
| `docs/` | Engineering & ops docs — see below. |
| `deploy/` | `build-package.sh` (production zip), `post-deploy.sh`, env template, packaging README. |
| `tools/` | `verify_forms.py` — cross-checks form JSON definitions against the paper sources. |
| `tests/` | Shared formula test vectors (`formula-vectors.json`) consumed by both Pest and Vitest. |
| `DECISIONS.md` | R2–R5 design decisions log (form engine, workflow/scope, builder, e2e). |

## Quick start (development)

Prereqs: PHP 8.3+ with `pdo_sqlite`/`pdo_mysql`, Composer, Node 20+.

```bash
# API — http://127.0.0.1:8000/api/v1
cd api
composer install
cp .env.example .env && php artisan key:generate
php artisan migrate --seed          # sqlite by default; see api/.env for mysql
php artisan serve

# Web app — http://localhost:8081 (Expo web)
cd app
npm ci
npx expo start --web                # or: npx expo start (scan QR for Expo Go)
```

Log in with the seeded conference admin
(`conference.admin@example.test`; password printed by the seeder, or set
`SEED_PASSWORD` before seeding).

### Tests

```bash
cd api && ./vendor/bin/pest        # 195 tests / 801 assertions
cd app && npx tsc --noEmit         # typecheck
cd app && npx expo lint            # eslint
cd app && npx vitest run           # ~97 unit tests (forms engine, offline, i18n)
cd app && npx playwright test      # browser e2e smoke (needs test API on :8001)
```

## Documentation

- **[docs/deployment.md](docs/deployment.md)** — step-by-step iFastNet shared
  hosting install (the supported production path).
- **[docs/user-guide.md](docs/user-guide.md)** — role-based user guide.
- **[API_CONTRACT.md](API_CONTRACT.md)** — API surface & design endpoints.
- **[docs/formula-spec.md](docs/formula-spec.md)** — form formula language.
- **[docs/backup-restore.md](docs/backup-restore.md)** — backup & restore.
- **[docs/hosting-checklist.md](docs/hosting-checklist.md)** — API-only hosting
  variant checklist.
- **[docs/luganda-review.md](docs/luganda-review.md)** / **[docs/source-typos.md](docs/source-typos.md)** — translation & source-document notes.
- **[DECISIONS.md](DECISIONS.md)** — why things are the way they are.
- **[INTEGRATION_STATUS.md](INTEGRATION_STATUS.md)** — what is done, in progress and open; the earlier R1–R6 build report is in [docs/history/](docs/history/).
- **[CLAUDE.md](CLAUDE.md)** — shared instructions for the development team and its agents.

## Building a production package

```bash
./deploy/build-package.sh            # → deploy/dist/cuc-reporting-<date>.zip
./deploy/build-package.sh --rebuild  # force fresh web export
```

See `deploy/README.md` for the zip layout.
