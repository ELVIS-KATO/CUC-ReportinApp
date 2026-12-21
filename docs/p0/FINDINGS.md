# Phase 0 findings (21 December 2026)

Read at commit `3a00034` on branch `setup/team-and-p0`. Facts from `docs/AGENT_PROMPT.md` ("Facts to re-check", written at `b488389`) checked against the code. Paths are relative to the repo root.

## 1. Facts: confirmed, changed or wrong

| # | Fact | Verdict | Evidence and notes |
|---|---|---|---|
| 1 | Role grants in `Access.php` | **Confirmed**, plus extras | President and Executive Treasurer share `OFFICER_GRANTS` (`api/app/Support/Access.php:55-59,69,71`); Executive Secretary adds `users.reset_password`, `reports.mark_received` (`:70`); conference admin = all but `conferences.manage`, `demo.manage` (`:64,68`), so admin alone holds `reports.reopen`, `backups.manage`, `currencies.manage`, `settings.manage`, `data.purge`. Not in the brief: `officer_assistant` has `reports.view.all` + `reports.export` (`:72`); `delegated_user` has no grants, rights come from `delegations` rows (`:77`); `platform_owner` is global (`:67`); roles are per conference via spatie teams. |
| 2a | Statuses draft/submitted/returned; received is a stamp | **Confirmed** | `SubmissionService.php:565-590`. Display adds `late`, `overdue`, `due_soon`, `not_started` (`ReportScope.php:215-235`) and `waived`. Bug: `DistrictReportsController.php:498` tests for a `received` status that never exists. |
| 2b | Only the admin can reopen | **Confirmed** | `api/routes/api.php:62-63` (`permission:reports.reopen`); reopen works only on submitted reports (`SubmissionService::reopen`, `:591`). D26/D35 replace this. |
| 2c | Cycles monthly, quarterly, biannual | **Confirmed** | `api/app/Forms/Definition.php:268`, `DesignController.php:46,349`. |
| 2d | Subjects district or zone | **Confirmed** | `SubmissionService.php:41-77`. |
| 2e | Quarterly blocked until three monthlies submitted or waived | **Changed (narrower)** | `SubmissionService.php:813-875`: only district-level quarterly forms, only checks `church_monthly`, and does not bind for quarters that started before `church_monthly` was first published. |
| 2f | Reminders 7 days before, 5 after | **Confirmed** | Defaults of settings `reporting.reminder_days_before/after` (`NotifyReminders.php:51-52`), already editable by admin. |
| 2g | Pastor and associate share one draft | **Confirmed** | `firstOrCreate` on conference, form, period, subject, district, zone (`SubmissionService.php:88-102`) with a unique key; concurrent edits tracked in `draft_field_edits`. |
| 3 | 8 departments and form ownership counts | **Confirmed** | `DatabaseSeeder.php:36-45`. See table in section 3. `district_monthly` sections carry `visible_to`; so do `monthly_financial` sections `details`, `remittances`. |
| 4 | Forms are JSON files published by `FormSeeder`; does a designer exist? | **Confirmed; a designer exists** | `FormSeeder.php:36-75` (idempotent by checksum, skips builder-made versions). API `api/routes/api.php:172-181` → `Admin/DesignController.php` (list, create from template, draft version, publish, discard, formula test). UI `app/src/app/(app)/admin/forms/[key].tsx`: sections, elements (key, EN/LG label, type, carry-forward, formula), checks, settings (title, cycle, subject, due offset, owner), publish. Departmental designers limited to their own forms. Phase 5 extends this rather than starting over. |
| 5 | Screens: sidebar, phone tabs, dashboards, reports | **Confirmed, with extras** | `app/src/app/(app)/_layout.tsx`: wide ≥ 900 px; sidebar Home, My Forms, Reports, Churches, Approvals, Announcements, Admin, Backups, Notifications, Profile (permission-gated, text only, no icons); phone tabs fillers Home/My Forms/Notifications/Profile, others Home/Reports/Notifications/Profile; a floating button for the most urgent form. Dashboards `conference|zone|district|department|delegated`, quarter-anchored (`DashboardService.php:85-110`). Pastor reports have Churches/Quarterly/History tabs (`features/reports/PastorReports.tsx`). |
| 6a | Registration stores `associate`, code expects `associate_pastor` | **Confirmed** | `AuthController.php:30`, app `register.tsx:28,39`, `RegistrationService.php:65`; demo seeder too (`DemoDataSeeder.php:139,368`). Breaks `DashboardService.php:93`, `dashboard.tsx:45,59`, `UserAdminController.php:245`. |
| 6b | User guide says officers can reopen | **Confirmed** | `docs/user-guide.md:63`. |
| 6c | Misleading submit notification text | **Confirmed** | `app/src/i18n/en.json:803` says the associate will be told; the server notifies reviewers only (`SubmissionService.php:650,653-684`); docblock `:621` also wrong. |
| 6d | No forgot-password route | **Confirmed** | Only the admin reset `admin/users/{user}/reset-password`. |

### Paper form vs `district_monthly` (D21)
`church_monthly` (title "MONTHLY REPORT TO THE OFFICE CUC PRESIDENT…", no owner, monthly, district) is the digital version of the paper "Monthly Report to the Office of the CUC President". `district_monthly` ("District Leader Monthly Report") is a **different** form. D21 routes both to the President; they stay separate.

## 2. Late in prints and exports (D53)
Today the word LATE appears in:
- PDF: `api/resources/views/reports/submission.blade.php:42` (`(LATE)`, styled at `:28`).
- Single-report Excel: `api/resources/views/reports/submission-xlsx.blade.php:5`.
- List Excel: `api/app/Exports/SubmissionsListExport.php:31,44` (a "Late" column).
- Data: `api/app/Services/Export/PaperData.php:50-51`, `AssembledWomens.php:79`.
Printing in the app downloads the same server PDF (`app/src/features/reports/download.ts`), so fixing the templates fixes print. In-app status (`ReportScope::displayStatus`, roster, dashboards, status pills) stays. Planned fix: first task after approval, with a test asserting "LATE" never appears in any export.

## 3. Forms today

| Key | Title | Owner | Cycle | Subject |
|---|---|---|---|---|
| church_monthly | Monthly Church Statistics (President's Office) | none | monthly | district |
| church_tithe_q | District Tithe Performance Report | stewardship_development_pgd | quarterly | district |
| development_h | Development Department Bi-annual Report | stewardship_development_pgd | biannual | district |
| digital_media_q | Digital Media Quarterly Report | communication_asi | quarterly | district |
| district_monthly | District Leader Monthly Report | none | monthly | district |
| land_q | Church Land Quarterly Report | stewardship_development_pgd | quarterly | district |
| monthly_financial | Monthly Financial Report | stewardship_development_pgd | monthly | district |
| personal_ministries_q | Personal Ministries Quarterly Report | personal_ministry_amr_men | quarterly | district |
| sabbath_school_q | Sabbath School Quarterly Report | personal_ministry_amr_men | quarterly | district |
| secretary_stats_q | Secretary's Statistical Report (typo "Secterary's") | none | quarterly | district |
| stewardship_q | Stewardship Quarterly Report (typo "QUARTLY") | stewardship_development_pgd | quarterly | district |
| womens_ministries_q | Women's Ministries Statistical Report | women_children | quarterly | **zone** |
| youth_m | Youth Ministries Monthly Report | youth_chaplaincy_music | monthly | district |
| youth_q | Youth Ministries Quarterly Report | youth_chaplaincy_music | quarterly | district |

No Pastoral Performance Evaluation form or Health form exists yet (D52, D56).

## 4. Values hard-coded to CUC (rule 10, D29)
For the owner to approve moving into settings in phase 2.

**Code**
- Conference name: `api/app/Services/Export/AssembledWomens.php:73`, fallback `PaperData.php:45`.
- Logo file list and fallbacks: `AssembledWomens.php:83`, `PaperData.php:80`, `api/resources/brand/`, `app/assets/brand/`, `app/src/ui/BrandLogo.tsx`.
- PDF wording: "— for CUC office use" (`submission.blade.php:50`), footer "Generated from the CUC reporting system" (`:90`), letterhead order (`:33-46`).
- Reference format `CUC-YYYY-M11-…` with `'CUC'` fallback: `SubmissionService.php:1218,1236`.
- Currency `UGX`: `DashboardService.php:296`; app labels `app/src/i18n/en.json:168,179,181-182,355-356` and `lg.json`; `dashboard.tsx:108` (million scaling).
- Form and fund keys in code: `DashboardService.php:30-36` (`tithe.total_received`, `tithe.total_remitted`, `church_tithe_q`, `secretary_stats_q`), `ChurchFiguresController.php:24-34`, `DistrictReportsController.php:32` (`church_monthly`), `SubmissionService.php:837,1025,1029,1158,1192`, `ExportController.php:75` and route `api.php:69` (`womens_ministries_q`).
- Timezone `Africa/Kampala` inline: `NotifyReminders.php:58`, `DistrictReportsController.php:54,425`, `Models/Form.php:58-67`, while `config/app.php:68` is UTC.
- Sample CSV `KMZ,Kampala Central…`: `Admin/ChurchImportController.php:26`.
- Backup file name `cuc-backup-`: `BackupService.php:27,122`.
- Idle timeout constant 120 min ignoring setting `session.idle_timeout_minutes`: `api/app/Support/IdleTokens.php:15,18`.
- App: design tokens `app/src/constants/theme.ts:1-16`; 27 hard-coded hex colours in `.tsx` outside constants (for example `reports/index.tsx:372-374`, `GroupedReports.tsx:61-71`); token key `cuc.auth.token` (`storage.web.ts:1`); `app_name` "CUC Reporting" (`en.json:3`); `app/app.json` still Expo defaults (name/slug/scheme `app`, splash `#208AEF`).

**Seed data (acceptable as data; becomes IT admin managed per D29)**
Zones KMZ, CKZ, SKZ, EKZ and station SBS with 41 districts (`DatabaseSeeder.php:28-34`); departments (`:36-45`); conference slug, short name, UGX (`:53,64-70,107`); phone `+256` (`:135`); `api/database/data/church_register.csv`; demo `@cuc.org` users; form titles.

**Languages**: app Luganda in `app/src/i18n/lg.json` (same keys as `en.json`); form `title.lg`/`label.lg` (many null); server `api/lang/lg/` is empty, so notifications and errors are English only.

## 5. Architecture problems and technical debt
- **Very large units**: `SubmissionService.php` 1516 lines, `DashboardService.php` 851, `SubmissionController.php` 609, `DistrictReportsController.php` 551; app `FormRenderer.tsx` 700, `PastorReports.tsx` 569, `dashboard.tsx` 550, `GroupedReports.tsx` 549.
- **Duplication**: delegation lookup in `SubmissionService.php:44-66`, `ReportScope.php:129`, `DashboardService.php:140`; `reminderDays()` in two controllers; on-time/late mapping in `SubmissionController.php:357-427` and `DashboardService.php`.
- **No Laravel Policies and no Form Request classes**: authorization is spread across middleware, `ReportScope` and inline `abort_unless`; validation is inline.
- **Security**
  - Web token in `localStorage` (XSS can steal it); native uses the secure store.
  - No `config/cors.php`: default allows any origin; restrict to the app's origin in production.
  - Login is throttled in `LoginService` (5 per identifier per 15 min, 40 per IP) but there is no global API rate limiter.
  - Password rule 8–72 characters, a letter and a digit, no breached-password check (D46 wants 12+ and Laravel's `Password::uncompromised()`).
  - Logo upload accepts **SVG** on the public disk (`ReferenceAdminController.php:146-148`): stored-XSS risk.
  - Composer packages `barryvdh/laravel-dompdf`, `maatwebsite/excel` and web-push pinned to `"*"`: must be pinned for a 20-year system.
- **Settings defined but unused**: `reporting.late_submissions_allowed`, `session.idle_timeout_minutes`.
- **Timezone** mixed UTC and inline `Africa/Kampala`.
- **No CI** (`.github/` missing); API has Pint but no `pint.json`, no static analysis.
- **Clutter**: `tmp-shots/` (removed in this branch), default Expo assets and `scripts/reset-project.js`, local `app/dist`, `app/test-results`.
- **Test gaps**: no test for the associate posting value; no test that exports omit LATE.

## 6. Church and district types (D42)
To be completed from the code's church types plus the paper Development form's "Organized church, Company, Sabbath School branch"; see `docs/paper-forms/INVENTORY.md`.
