# Integration status

What is done, in progress and open. Every agent updates this at the end of its work. Newest first.

## Branch `p1/exports-and-defects` (stacked on PR #4) — ready for review

### Done
- **D53**: LATE removed from the PDF, single-report Excel and list Excel; list "Status" column shows draft/submitted/returned/received only. Test guards it. In-app status unchanged.
- **D25/D61**: posting position `associate_pastor` everywhere; legacy `associate` input normalised; migration `2026_12_21_000001` converts existing rows (runs on deploy via `post-deploy.sh`).
- **D61**: submit confirmation text and `notifySubmitted` docblock corrected; user guide no longer says officers reopen; **forgot/reset password by email** (API + screens), no SMS, no account enumeration (1 s timebox), throttled, tokens revoked on reset, audited.
- **Fill rights**: only an active `district_pastor`/`associate_pastor` posting (or a delegation) fills a district report; zone-level forms unchanged (D38).
- **Security (D55)**: Laravel 12.77, Guzzle 7.19, Symfony 7.4.27 and others updated; `composer audit` clean (27 advisories before). dompdf, excel and web-push pinned to caret ranges. Optional `TRUSTED_PROXIES` setting. Scheduled `auth:clear-resets` and failed-job pruning.
- Independent review: approve with nits; all nits fixed.

### Tests
Pest 270 passed (1394 assertions); `tsc` clean; Vitest 98 passed; lint 0 errors (2 old warnings); `composer audit` clean; `npm audit --omit=dev`: 6 moderate in `minimatch` via Expo's build tooling (`@expo/fingerprint`), fix needs a breaking Expo change — waiting for an Expo patch release.

### Open
- After deploying, check whether the host is behind a proxy (see `deploy/.env.production.example`, `TRUSTED_PROXIES`).
- Luganda for the new strings (`docs/luganda-review.md`, "Needs translation").
- 11 older API files fail Pint formatting at HEAD; format them in a separate tidy-up commit.

## Setup + phase 0 (branch `setup/team-and-p0`) — waiting for the owner's review

### Done
- **Team setup**: `.claude/agents/frontend-engineer.md` (Sonnet), `backend-engineer.md` (Opus), `technical-reviewer.md` (Opus, read-only); `.claude/settings.json` sets the main session to Opus. `CLAUDE.md`, `DEVELOPMENT_RULES.md` (ownership map), `PROJECT_REQUIREMENTS.md`, `SYSTEM_ARCHITECTURE.md`, `DATABASE_SCHEMA.md`, `API_CONTRACT.md` (moved from `docs/api.md`), `RBAC_MATRIX.md`.
- **Decisions**: `DECISIONS.md` with D1–D51 from the brief and D52–D56 from the owner's message (Pastoral evaluation form, no "late" on prints/exports, PRs in the owner's name, quality bar, Health forms arrived).
- **Phase 0 orientation**: `docs/p0/FINDINGS.md` (facts confirmed/changed/wrong, hard-coded CUC values, technical debt, where "LATE" appears in exports).
- **Paper forms**: originals moved from `source-docs/` to `docs/paper-forms/` (Health set in `health/`, treasury photos in `treasury/`); the Pastoral Performance Evaluation form added; `docs/paper-forms/INVENTORY.md` transcribes 21 sources with mapping, D44 page-layout table, 82 D9 corrections and 70 open questions (P1–P70).
- **Design references**: `docs/design-references/` (two dashboards, one form builder) with notes.
- **Clean-up**: removed tracked `tmp-shots/` (13 MB of probe screenshots); emptied `BUILD_REPORT.md` removed and its earlier content kept in `docs/history/`.

### Baseline test results (21 December 2026, before any feature change)
| Suite | Result |
|---|---|
| `npx tsc --noEmit` (app) | Pass, 0 errors |
| `npx vitest run` (app) | 5 files, 98 tests passed |
| `npx expo lint` (app) | 0 errors, 2 warnings (`app/src/i18n/index.ts:16,29`, `import/no-named-as-default-member`) |
| Pest (api) | 249 passed, **3 failed** (1210 assertions, 1367 s). Pre-existing: this branch changes no `api/` code. Identified: `Forms/FormSeederTest.php:8` expects 13 definitions, 14 exist (`monthly_financial` added later, stale test); `WorkflowScopeTest.php:292` a zone leader may save another district's report (expected 403, got 200: a real fill-rights bug or a stale expectation, to settle in phase 1). The third failure's name was cut from the captured log; it is re-run in the first phase 1 task. |

### Next (after the owner approves the setup)
1. D53: remove LATE from PDF, Excel and list exports; add a regression test. Keep in-app status.
2. Known defects (Q16): `associate` → `associate_pastor` (D25), user-guide reopen claim, submit notification text, forgot-password route.
3. Phase 1 (data model and permissions) once its questions are answered.
4. Pastoral Performance Evaluation and Health forms as definitions once P1–P6 and P37–P44, P69–P70 are answered (phase 4 schema v2 needed for paper layout).

### Open questions waiting for the owner
P1–P70 in `docs/paper-forms/INVENTORY.md`; Q-numbers in `docs/AGENT_PROMPT.md` ("Open questions"); the phase 0 "Ask first" items (Q14 library, Q15 annual, Q16 defects).
