# CUC Reporting — agent notes

## Repo layout

```
api/          Laravel 12 API (PHP 8.3, MariaDB). Sanctum bearer auth, Spatie
              permissions, per-conference tenancy. Routes: api/routes/api.php.
              Tests: api/tests (Pest, RefreshDatabase, DB cuc_v3_testing).
app/          Expo SDK ~58 app (expo-router in src/app, RN Web, TS strict).
              src/ui design system, src/features api/logic, src/i18n locales,
              src/offline stores+queue. Tests: vitest in app/tests, Playwright
              e2e in app/e2e.
deploy/       build-package.sh, .env.example, .htaccess templates.
docs/         AGENT_PROMPT.md (brief), user guide, formula spec, deployment.
CLAUDE.md, DECISIONS.md and the shared *.md at the root: see CLAUDE.md.
docs/paper-forms/  paper originals, extracted dumps, INVENTORY.md.
```

## Test commands

```bash
# API (from api/) — first run rebuilds the test DB (~5 min). Always wrap in timeout.
./vendor/bin/pest

# App (from app/)
npx tsc --noEmit
npx expo lint
npx vitest run

# E2E (from app/): needs an API on :8001 and an Expo web dev server on :8082
# (`npm run e2e:server`). Ports 8000/8081 are reserved.
npm run e2e          # ~15–25 min

# E2E test API — IMPORTANT: `php artisan serve` strips env vars not in its
# passthrough list, so `DB_DATABASE=x php artisan serve` silently uses .env.
# Either run the built-in server directly:
DB_DATABASE=cuc_v3_testing php -S 127.0.0.1:8001 -t api/public
# or create api/.env.testing (copy of .env with DB_DATABASE=cuc_v3_testing and
# APP_ENV=testing) and run `php artisan serve --port=8001 --env=testing`.
# Smoke users are provisioned with `api/provision-e2e.php`
# (DB_DATABASE=<db> php artisan tinker --execute="include 'provision-e2e.php';").
```

- **Run only the tests for what you changed (D85).** No full Pest suite per phase or review round; the whole suite runs once after the last phase. Name the files you ran and their counts in your report.
- **API tests run on a fixed date (L90).** `Tests\TestCase` freezes time at `SUITE_NOW` (2026-11-15 10:00 Kampala) before the database seed. Never use real dates or `Carbon::setTestNow()` without an argument; travel with `$this->travelTo()` / `travelBack()` (which returns to the suite instant), pin a test that asserts one date's rules with `$this->onDate(...)` before making any data, and check date sensitivity with `CUC_TEST_NOW=2031-06-15` for a run.

## Stale Metro bundle / API base URL gotcha

The app resolves its API base URL at bundle time (`src/lib/api.ts`). A stale
Metro-cached bundle once shipped a **baked test API port to real users**. Two
defenses:

1. **Runtime override (web, dev mode).** `localStorage.getItem('api_base')`
   wins over every baked-in value. Recovery is a console one-liner:
   `localStorage.setItem('api_base', 'https://api.example.com/api/v1')`,
   not a rebuild (the old key `cuc_api_base` is read once and moved). Cleared with `localStorage.removeItem('api_base')`.
2. **Playwright e2e injects the override** via `context.addInitScript`
   (`app/e2e/fixtures.ts`), so even a stale served bundle is redirected to
   `E2E_API_BASE_URL`. The env var also remains as a fallback for bundles
   built before the override existed.

When starting or exporting for e2e, always pass `--clear`
(`npm run e2e:server` / `npm run e2e:export` already do) so Metro does not
serve a bundle baked against the wrong API.

## Conventions

- Money: DECIMAL(20,4) + currency code; never floats.
- Every tenant table has `conference_id` + a global scope; soft deletes
  everywhere except `audit_logs`.
- Commit prefixes per phase ("R5:" etc.); never force-push, never reset
  existing files/DBs.

## Multi-Agent Development Architecture

The project uses a coordinated multi-agent engineering team. All agents must follow the existing project architecture, technical conventions and documented requirements.

### 1. Technical Lead / Project Coordinator

Model: Opus

The main Claude Code session acts as the Technical Lead.

Responsibilities:
- Understand the complete application architecture.
- Analyse requirements before implementation.
- Break features into manageable tasks.
- Delegate frontend tasks to the frontend engineer.
- Delegate backend and database tasks to the backend engineer.
- Assign independent reviews to the technical reviewer.
- Maintain consistency between frontend, backend and database.
- Coordinate integration and resolve implementation conflicts.
- Ensure all agents follow existing project conventions.

The Technical Lead must not assume that agents have automatically shared their context. Provide each agent with the relevant requirements, files and technical decisions.

### 2. Frontend Engineer

Model: Sonnet

Primary ownership:
- `app/src/ui/`
- `app/src/features/`
- `app/src/app/`
- `app/src/i18n/`
- Other frontend-specific files where necessary.

Responsibilities:
- React Native, Expo and React Native Web development.
- Responsive UI and UX.
- Reporting forms and input validation.
- Dashboards and data visualizations.
- Reusable UI components.
- Accessibility and localization.
- API integration using the existing API client.
- Frontend unit and end-to-end testing.

Restrictions:
- Do not independently modify Laravel business logic.
- Do not modify database migrations or database schemas.
- Do not invent API endpoints or response structures.
- Coordinate API requirements with the backend engineer.

### 3. Backend and Database Engineer

Model: Opus

Primary ownership:
- `api/`
- Laravel application logic.
- API routes and controllers.
- Models and database migrations.
- Services, policies and authorization.
- Backend tests.

Responsibilities:
- Laravel 12 backend development.
- MariaDB database architecture.
- Database relationships and integrity.
- Authentication and authorization.
- Sanctum and Spatie permission integration.
- Conference tenancy and tenant isolation.
- Reporting and approval workflows.
- API development and documentation.
- Financial calculations.
- PDF and Excel generation.
- Audit logs and backend security.
- Pest testing.

Restrictions:
- Do not introduce breaking API changes without coordinating with the frontend engineer.
- Do not modify the frontend design system unnecessarily.
- Do not execute destructive database operations without explicit approval.
- Document all database schema changes and migrations.

### 4. Independent Technical Reviewer / QA Engineer

Model: Opus

Responsibilities:
- Independently review frontend and backend changes.
- Verify that implementations meet requirements.
- Check database relationships and tenant isolation.
- Review security and authorization.
- Check API compatibility.
- Identify duplicated logic and architectural inconsistencies.
- Verify error handling and validation.
- Run appropriate tests.
- Review frontend responsiveness.
- Report defects and recommend corrections.

The reviewer should initially operate in read-only mode.

The reviewer must not approve work based solely on implementation claims. Verify actual code, tests and integration results.

### 5. Agent Coordination Rules

All agents must follow these rules:

1. Read the relevant project documentation before starting work.
2. Respect the existing repository structure.
3. Never assume ownership of another agent's files.
4. Do not overwrite another agent's unfinished changes.
5. Communicate API contract changes before implementation.
6. Document database migrations before applying them.
7. Use existing shared components and services where possible.
8. Never duplicate existing functionality unnecessarily.
9. Report blockers instead of silently introducing workarounds.
10. Update relevant documentation when architectural decisions change.

### 6. Frontend and Backend Integration

The frontend and backend must use an agreed API contract.

Before implementing a new feature:
- Identify required API endpoints.
- Agree on request and response structures.
- Define validation and error response formats.
- Confirm authentication and permission requirements.
- Document pagination and filtering where applicable.

The frontend must use the existing API client in `app/src/lib/api.ts` rather than creating unnecessary independent API clients.

Do not hardcode API base URLs.

### 7. Database Safety and Integrity

All agents must respect the existing database conventions:

- Money must use DECIMAL(20,4) and currency codes.
- Never use floating-point values for financial calculations.
- Preserve conference-level tenant isolation.
- Respect existing global scopes.
- Preserve soft-delete conventions.
- Maintain foreign-key relationships.
- Use migrations for schema modifications.
- Preserve audit history.
- Test authorization across different conferences.

Never run database resets or destructive migrations against a production database.

### 8. Required Development Workflow

Every substantial feature must follow this workflow:

1. Technical Lead analyses the requirement.
2. Technical Lead identifies affected components and dependencies.
3. Backend engineer and frontend engineer receive clearly defined tasks.
4. Agents implement their respective responsibilities.
5. Technical reviewer independently inspects the changes.
6. Run relevant frontend, backend and integration tests.
7. Resolve identified defects.
8. Verify the complete feature.
9. Update documentation and integration status.

### 9. Feature Completion Criteria

A feature is not complete merely because its code has been written.

Before declaring completion, verify:

- Requirements are satisfied.
- Frontend works on mobile and desktop.
- Backend validation works.
- Permissions are enforced on the server.
- Database relationships remain correct.
- Frontend and backend integration works.
- Relevant tests pass.
- No existing functionality has regressed.
- Documentation is updated.

Report completed work, tests executed, failures, outstanding issues and any known limitations.