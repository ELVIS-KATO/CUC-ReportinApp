# Development rules

These rules apply to the Technical Lead and every subagent. They add to `CLAUDE.md`, the "How I work" and "Never do" sections of `docs/AGENT_PROMPT.md`, and `DECISIONS.md`.

## Ownership map

Directories as they exist at phase 0 (verified 21 December 2026).

| Path | Owner | Notes |
|---|---|---|
| `api/app/`, `api/routes/`, `api/config/`, `api/bootstrap/`, `api/resources/` | backend-engineer | Includes PDF views and Excel exports (`api/app/Exports/`) |
| `api/database/migrations/`, `seeders/`, `factories/`, `data/` | backend-engineer | Document each migration in `DATABASE_SCHEMA.md` first |
| `api/database/forms/*.json` | Lead (schema) + backend-engineer (edits) | The form definition schema is the contract between backend and frontend; changes need the Lead's approval and both engineers' agreement |
| `api/app/Forms/` (PHP form engine, formula evaluator) | backend-engineer | Formula changes also need the TS evaluator and `tests/formula-vectors.json` updated together |
| `api/tests/` | backend-engineer | Pest, DB `cuc_v3_testing` |
| `deploy/` | backend-engineer | |
| `app/src/app/`, `app/src/ui/`, `app/src/features/`, `app/src/hooks/`, `app/src/i18n/`, `app/src/constants/`, `app/src/offline/`, `app/src/lib/` (except `formula/`) | frontend-engineer | |
| `app/src/lib/formula/` | frontend-engineer, with the Lead's approval | Must agree with the PHP evaluator and the shared vectors |
| `app/tests/`, `app/e2e/`, `app/assets/`, `app/public/`, app config files | frontend-engineer | |
| `tests/formula-vectors.json` | Lead | Shared by both test suites |
| `tools/` | Lead | `verify_forms.py` checks definitions against the paper sources |
| `docs/`, `CLAUDE.md`, `AGENTS.md`, `DECISIONS.md`, root `*.md` | Lead | Engineers update `API_CONTRACT.md`, `DATABASE_SCHEMA.md` and `INTEGRATION_STATUS.md` for their own work |
| `.claude/` | Lead | |
| `design/` | Lead | Local screenshots of the UI for redesign; not committed |

## Change control
1. A change outside an agent's ownership: the agent explains why in its report, the Lead approves, and the owning agent makes it (or the Lead does).
2. No two agents edit the same files at the same time. Parallel work runs in separate git worktrees or branches.
3. Never overwrite existing work without reading it first. Uncommitted work by other people is never discarded.
4. API changes are written in `API_CONTRACT.md` before they are implemented; schema changes in `DATABASE_SCHEMA.md`.

## Engineering principles (D55)
- Single responsibility: controllers stay thin; business rules live in services and policies; screens compose small components.
- No duplication: reuse the existing services (`ReportScope`, `SubmissionService`, `DashboardService`) and UI components before adding new ones.
- Server is the authority: every permission and validation is enforced in the API, the UI only reflects it.
- Plain, documented data: forms are JSON definitions, settings are rows, money is `DECIMAL(20,4)` with a currency.
- Few dependencies, long-supported tools: every new library needs its size reported and the owner's yes.
- Every behaviour has a test; every bug fix starts with a failing test.
- Accessibility and performance are requirements, not polish: WCAG AA, 44 px touch targets, the targets in `docs/AGENT_PROMPT.md`.

## Security checklist (D46, every change)
- Validate all input server-side (Form Requests); never trust ids from the client without a policy check (no IDOR).
- Never build SQL by string concatenation; never render user text unescaped in Blade/PDF/HTML.
- Rate-limit sign-in, registration and password reset.
- Never log passwords, tokens, giving amounts or report figures.
- `composer audit` and `npm audit` results are reported in every phase.

## Git and pull requests (D54)
- Branch per piece of work; commit prefixes `setup:`, `p0:` … `p11:`.
- Commits and pull requests are authored by the owner's git identity. No AI co-author or "generated with" lines.
- Every pull request describes: what changed and why, the D-numbers it implements, migrations, API changes, tests run with results, screenshots, and open questions.
- Never force-push, reset or rewrite history.

## Definition of done
Requirements met; works on phone, tablet and PC in light and dark; permissions enforced on the server; tests pass (Pest, `tsc`, lint, Vitest); screenshots and print previews taken; independent review passed; documents updated; no regressions.
