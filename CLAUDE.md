# CUC Reporting System: shared instructions

Church reporting platform for the Central Uganda Conference (CUC) of the Seventh-day Adventist Church. Pastors, church treasurers and departments fill digital versions of their paper forms; officers and departments see the reports and statistics. CUC only (D6). Built to run and be maintained for about 20 years (D55).

## Read first, every session
1. `docs/AGENT_PROMPT.md`: the full requirements, phases and owner decisions.
2. `DECISIONS.md`: the owner's answers (D1 onwards). Never ask again what it already answers.
3. `INTEGRATION_STATUS.md`: what is done, in progress and open. Continue from there.
4. `docs/paper-forms/INVENTORY.md`: the paper originals transcribed; the source of truth for each form's content and print layout.

If any of these is missing, say so and stop; do not guess its contents.

## Stack (verified at phase 0, see `SYSTEM_ARCHITECTURE.md`)
- `api/`: Laravel 12, PHP 8.3, MariaDB (`cuc_v3`; tests use `cuc_v3_testing`), Sanctum bearer tokens, spatie/laravel-permission, tenancy by `conference_id`, Pest. Forms are JSON definitions in `api/database/forms/`, published by `FormSeeder`.
- `app/`: Expo SDK ~58, expo-router (`app/src/app`), React Native Web, strict TypeScript, TanStack Query, Vitest, Playwright e2e. Read `app/AGENTS.md` before touching Expo APIs.
- Formula language implemented twice (PHP and TypeScript) with shared vectors in `tests/formula-vectors.json` (spec: `docs/formula-spec.md`).
- Hosting target: shared hosting (Apache, PHP 8.3, MariaDB, one cron line, no daemons). See `docs/deployment.md`.

## Commands
```bash
# api/ — first run rebuilds the test DB (~5 min); always wrap in a timeout
timeout 1500 php artisan test --compact
composer audit
# app/
npx tsc --noEmit && npx expo lint && npx vitest run
npm audit --omit=dev
```
E2E and the API-base-URL gotcha: see `AGENTS.md`.

## The team (`.claude/agents/`)
| Agent | Model | Owns |
|---|---|---|
| Technical Lead (main session) | Opus (`.claude/settings.json`) | Architecture, `CLAUDE.md`, `AGENTS.md`, shared docs at the root, `DECISIONS.md`, `docs/`, the form definition schema, `tests/formula-vectors.json`, `tools/` |
| `frontend-engineer` | Sonnet | `app/` (see its file for the exact map) |
| `backend-engineer` | Opus | `api/`, `deploy/` |
| `technical-reviewer` | Opus | Nothing: read-only review and test runs |

Full ownership map and change control: `DEVELOPMENT_RULES.md`. Subagents never ask the owner; they report questions to the Lead. The Lead asks the owner at most four questions at a time and records answers in `DECISIONS.md`.

Workflow per feature: requirement and D-numbers → affected components and contracts → delegate → implement → independent review → tests → integration check → update `INTEGRATION_STATUS.md` and the shared docs → pull request.

## Shared documents (root)
`PROJECT_REQUIREMENTS.md`, `SYSTEM_ARCHITECTURE.md`, `DATABASE_SCHEMA.md`, `API_CONTRACT.md`, `RBAC_MATRIX.md`, `DEVELOPMENT_RULES.md`, `INTEGRATION_STATUS.md`, `DECISIONS.md`.

## Core rules
- Never assume. When the code, the requirements, a paper form or a request is unclear, ask the owner. A smudged cell on a scan is a question, not a guess.
- Work phase by phase in the order of `docs/AGENT_PROMPT.md`, commit prefixes `setup:`, `p0:` … `p11:`. Do not start a phase with unanswered questions for it.
- Prove every phase: the Pest files for what changed (D85: no full suite per phase; one full run after the last phase), `tsc`, lint, Vitest, screenshots at 1440 px and 390 px in light and dark, PDF previews of changed forms. Report failures honestly.
- Money is `DECIMAL(20,4)` with a currency. Every tenant table has `conference_id` and a global scope. Soft deletes everywhere except `audit_logs`. Forms are data run by the form engine, never hard-coded screens.
- Submitted reports look exactly like the paper originals on screen, in print, PDF and Excel (D9, D30). Prints and exports never show "late" (D53); the app shows submission status.
- Members' giving by name is visible only to the roles in D2 (with D24 and D51), and every view is audited.
- CUC specifics (names, levels, departments, funds, currency, letterheads, wording) belong in settings, not code (rule 10, D29).
- Write code the way the official docs show it for the versions in the repo. No deprecated APIs. Report a library's size and get the owner's yes before adding it.
- Never force-push, reset, rewrite history, discard other people's work, touch production data or run destructive database commands without the owner's explicit approval.
- Never hard-code or expose secrets; never log passwords, tokens or report figures.
- Commits and pull requests are in the owner's name, with no AI co-author or "generated with" lines (D54).

## Never do
The full list is at the end of `docs/AGENT_PROMPT.md` ("Never do"). It applies to every agent.
