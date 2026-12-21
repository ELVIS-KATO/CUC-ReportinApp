# System architecture

State at phase 0 (21 December 2026, commit `3a00034`). Detailed findings, evidence and technical debt: `docs/p0/FINDINGS.md`. Decisions: `DECISIONS.md`.

## Overview

```
 Phone (Android/iOS, Expo)  ─┐                         ┌─ MariaDB cuc_v3 (44 tables)
 Browser (React Native Web) ─┼─ HTTPS /api/v1 (JSON) ──┤  Laravel 12 API
                             │   Sanctum bearer token  └─ storage: attachments, backups, logos
 Offline queue + cache on device                         cron: reminders, periods, backups
```

One Laravel API serves one Expo codebase shipped to web, Android and iOS. Hosting target: shared hosting (Apache, PHP 8.3, MariaDB, a single cron line, no long-running daemons; queue driver `sync`/`database`). See `docs/deployment.md`.

## Backend (`api/`)
| Layer | Where | Notes |
|---|---|---|
| Routes | `routes/api.php` (prefix `/api/v1`) | Public: registration directory, register (throttled), login. Signed in + approved: forms, submissions, exports, district reporting, dashboard, search, notifications, announcements, churches. Admin suite under `admin/*`. |
| Middleware | `ConferenceContext`, `EnsureApproved`, spatie `permission:` | Tenancy is resolved per request from the user's conference. |
| Controllers | `app/Http/Controllers/Api/V1/` (17) and `Admin/` (8) | Validation inline (no Form Requests yet). |
| Services | `app/Services/` | `SubmissionService` (draft → submit → return/received/reopen, 1516 lines), `ReportScope` (fill vs view rights), `DashboardService`, `PeriodService`, `ApprovalService`, `RegistrationService`, `LoginService`, `Notifier`, `AuditLogger`, `BackupService`, `SectionVisibility`, `Export/PaperData`. |
| Form engine | `app/Forms/` | `Definition`, `Calculator`, `Checks`, `Completeness`, `Blocks`, `MetricsFlattener`, `Formula/{Lexer,Parser,Evaluator}`. |
| Authorization | `app/Support/Access.php` + spatie roles (per conference, teams) | No Laravel Policies yet. Matrix: `RBAC_MATRIX.md`. |
| Data | `app/Models/` (31) with `Concerns/BelongsToConference` global scope | Schema: `DATABASE_SCHEMA.md`. |
| Forms as data | `database/forms/*.json` (14) published by `FormSeeder`; builder-made versions in `form_versions` | Designer API `Admin/DesignController`. |
| Exports | `barryvdh/laravel-dompdf` (PDF), `maatwebsite/excel` (XLSX); views `resources/views/reports/` | Print in the app = server PDF. |
| Jobs/commands | `NotifyReminders`, `NotifyOverdue`, `GeneratePeriods`, `RunBackup`, `RemindBackup`, `DemoReset`, `SendPushNotification` | Run from the scheduler cron. |
| Tests | Pest, `tests/Feature` (24) + `tests/Unit` (4), DB `cuc_v3_testing` | |

## Frontend (`app/`)
| Layer | Where | Notes |
|---|---|---|
| Routing and screens | `src/app/` (expo-router) | `(app)/_layout.tsx`: sidebar ≥ 900 px, phone tabs below; dashboard, forms, reports, churches, approvals, announcements, notifications, profile, admin/*, backups. |
| Features | `src/features/` | admin, announcements, builder, churches, dashboards, forms (renderer + calc), notifications, profile, reports, search. |
| Design system | `src/ui/`, `src/constants/theme.ts`, `src/lib/theme.tsx` | Neu*/Glass* components, KPI and chart cards, data table; light and dark. |
| Data and offline | `src/lib/api.ts` (single client), TanStack Query, `src/offline/` (cache, queue, merge) | Web token in localStorage; native in secure store. |
| i18n | `src/i18n/en.json`, `lg.json` | English and Luganda. |
| Formula engine | `src/lib/formula/` | Mirrors PHP; shared vectors `tests/formula-vectors.json`. |
| Tests | Vitest `tests/` (5 files, 98 tests), Playwright `e2e/` | |

## Cross-cutting
- **Tenancy**: `conference_id` + global scope on every tenant table. CUC is the only conference served (D6); tenancy stays as an adaptability seam.
- **Money**: `DECIMAL(20,4)` + currency code.
- **Audit**: `audit_logs` (never deleted).
- **Soft deletes** everywhere else.

## Target changes (by phase, from `docs/AGENT_PROMPT.md`)
- p1: new roles (station director, church treasurer, IT admin split from officers, system owner, auditor in p11), church-level subject, weekly/annual cycles, send-rule and edit-window settings, sign-off, postings with dates.
- p2: CUC specifics into settings (the hard-coded list in `docs/p0/FINDINGS.md` §4).
- p3: design system refresh, OpenMRS/Carbon look for inputs, glass with fallbacks, motion, role-based shells.
- p4: form definition v2 and the paper view (D30), PDF/Excel matching paper, no late marks (D53).
- p5: the existing designer grows into the full form builder with versions, owners and "Seen by" (D27, D45).
- p6–p11: role screens, IT admin console, owner portal, treasurer flow.
