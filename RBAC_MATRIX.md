# Roles and permissions matrix

Two parts: **today** (phase 0, read from `api/app/Support/Access.php`) and **target** (from `DECISIONS.md`). Phase 1 turns the target into code; this file is updated in the same commit.

## Change log

| Date | Phase | Change | D-numbers |
|---|---|---|---|
| 2026-12-22 | p1 | Grant table below implemented in `api/app/Support/Access.php`; roles `platform_owner` → `system_owner`, `conference_admin` → `it_admin`, new `church_treasurer`; grants are synced (removals now reach the database). Recipient actions need the permission **and** a current posting in a recipient unit of the form (`RecipientResolver`). Officers lose every user-management and admin right and the audit log (N9, one constant `Access::OFFICERS_READ_AUDIT_LOG`). `data.purge` stays with the IT admin (N14, one line in `Access::IT_ADMIN_GRANTS`). | D2, D3, D19, D24, D35, D37, D62, D64, D74 |
| 2026-12-23 | p1 | Temporary passwords: an account holding a password the IT admin set (`users.must_change_password`) has, in effect, **no permissions** until it chooses its own: every signed-in route except `GET /me` (minimal, empty `permissions`), `POST /auth/password` and `POST /auth/logout` answers `403 password_change_required`, before any permission check (middleware `password.changed`). Applies to every role, officers, the IT admin and pastors included. The temporary password expires after 72 h unused. | D76 |
| 2026-12-23 | p2 | No new permission. Conference settings, the logo and the translation overlays (`GET/PUT /admin/settings`, `POST/DELETE /admin/settings/logo`, `GET/PUT /admin/translations`) all use `settings.manage` (IT admin). `GET /config` and `GET /i18n/{locale}` are public (signed-in values only with a token). | D80, D81, D43, L45 |

## Phase 1 grant table (implemented)

SO system owner · IT it admin · Off President, Executive Secretary, Executive Treasurer (identical) · OA officer assistant · DD departmental director · ZL zone leader / station director · Pa district pastor and associate · Tr church treasurer and assistant. "Rec" = also requires being a recipient of the form.

| Permission | SO | IT | Off | OA | DD | ZL | Pa | Tr |
|---|---|---|---|---|---|---|---|---|
| reports.fill.district | | | | | | | ✓ | |
| reports.fill.zone | | | | | | ✓ | | |
| reports.fill.church | | | | | | | ✓ | ✓ |
| reports.view.district | | | | | | | ✓ | |
| reports.view.zone | | | | | | ✓ | | |
| reports.view.church | | | | | | | | ✓ |
| reports.view.seen_by | | | | | ✓ | | | |
| reports.view.all | | | ✓ | ✓ | | | | |
| reports.export | | | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ |
| reports.edit_submitted, reports.request_edit, reports.sign_off | | | | | | | ✓ | ✓ |
| reports.return | | | Rec | | Rec | | treasury forms, own district | |
| reports.mark_received, reports.waive, interventions.decide | | | Rec | | Rec | | | |
| giving.view | | | ✓ | | | | ✓ | ✓ |
| treasurers.approve | | | | | | | ✓ | |
| staff.view | | ✓ | ✓ | | | | | |
| structure.rename | | ✓ | ✓ | | | | ✓ (own district) | |
| structure.manage, users.manage, users.approve, postings.manage, departments.manage, forms.design, form_audiences.manage, delegations.manage, edit_requests.decide, settings.manage, reporting_policies.manage, currencies.manage, backups.manage, data.purge | | ✓ | | | | | | |
| forms.request | | | ✓ | | ✓ | | | |
| announcements.send | | ✓ | ✓ | | ✓ | | | |
| reminders.send | | ✓ | ✓ | | | | | |
| targets.manage | | | ✓ | | | | | |
| audit.view | ✓ | ✓ | | | | | | |
| interventions.request | ✓ | ✓ | | | | | | |
| it_admins.manage, conferences.manage, demo.manage, system.portal | ✓ | | | | | | | |

OA grants are a ceiling: each live `officer_assistants` row narrows them to its `permissions` JSON, and without a live row (never seated through `/admin/assistants`, or revoked) the OA role grants nothing (fail closed). `officer_assistant` and `delegated_user` are never assigned through `POST /admin/users`; seats come only from `/admin/assistants` and `/admin/delegations`.

An account with a temporary password (D76) holds none of the grants above until it replaces it.

Per-member giving is further limited by `ChurchPolicy::viewGiving` (current church posting at that church, current pastorate of its district, or an officer); every allowed read is audited (`giving.view`).

## Today (phase 0)

Legend: ✓ granted. "Officers" = President and Executive Treasurer (identical); Executive Secretary = Officers + two extra.

| Permission | Pastor / Associate | Zone leader | Dept. director | Officers | Exec. Secretary | Officer assistant | Conf. admin | Platform owner |
|---|---|---|---|---|---|---|---|---|
| reports.fill.district | ✓ | ✓ | | | | | ✓ | |
| reports.fill.zone | | ✓ | | | | | ✓ | |
| reports.view.district | ✓ | ✓ | | | | | ✓ | |
| reports.view.zone | | ✓ | | | | | ✓ | |
| reports.view.owned_forms | | | ✓ | | | | ✓ | |
| reports.view.all | | | | ✓ | ✓ | ✓ | ✓ | |
| reports.export | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | |
| reports.return | | | ✓ | ✓ | ✓ | | ✓ | |
| reports.mark_received | | | | | ✓ | | ✓ | |
| reports.reopen | | | | | | | ✓ | |
| forms.design.own | | | ✓ | | | | ✓ | |
| forms.design.any | | | | ✓ | ✓ | | ✓ | |
| users.approve / users.update | | | | ✓ | ✓ | | ✓ | |
| users.reset_password | | | | | ✓ | | ✓ | |
| departments.create | | | | ✓ | ✓ | | ✓ | |
| announcements.send | | | ✓ | ✓ | ✓ | | ✓ | |
| reminders.send, delegations.manage, targets.manage, audit.view | | | | ✓ | ✓ | | ✓ | |
| backups.manage, currencies.manage, settings.manage, data.purge | | | | | | | ✓ | |
| conferences.manage, demo.manage | | | | | | | | ✓ |

`delegated_user` has no role grants; rights come from time-limited `delegations` rows. Fill vs view on a specific report is decided by `ReportScope` (posting, zone, delegation).

## Target (decided, to build from phase 1)

| Role / post | Sees | Does | Never | Decisions |
|---|---|---|---|---|
| District pastor | Own district: Home, stats, churches, forms, drafts, reports, per-member giving of its churches | Fill district forms; edit within the window; ask to edit; sign off treasury reports; approve church treasurers | Other districts; backups; approve other registrations; mark received | D2, D3, D10, D24, D26, D35, D37 |
| Associate pastor | Same as the district pastor; attached to one church | Everything the district pastor does | Same | D24 |
| Zone leader | District view (own district) and zone view (all districts of the zone) | Fill only in own district | Fill in the zone view | D38 |
| Station director | Station view (all its districts) | No filling | District view | D38 |
| Church treasurer | Own church | Weekly cash book, cash declaration, givers list, sign-off | Other churches | D1, D32, D39 |
| Departmental director (posting) | Own department's reports, zone summaries, statistics | Announcements; request forms; Union exports; return reports (Q44) | Per-member giving; editing reports | D2, D7, D27, D40, D41 |
| President / Exec. Secretary / Exec. Treasurer | Everything, routed reports, per-member giving (audited), read-only staff list | Return, mark received (Q44), edit church/district names and types, announcements | Any user-management or admin action; editing reports | D2, D19, D21, D29 |
| Executive Treasurer (extra) | Read-only copy of every church's weekly report; ledgers, reconciliation, exceptions | Findings to treasurers; assign auditors | Editing church records | D39, D51 |
| Church auditor | Assigned churches incl. per-member giving | Findings, mark period audited | Editing records | D51 |
| IT admin | Accounts, structure, settings, form builder, edit requests, security, backups, audit — never report content or giving outside an audited intervention | Everything in the console | Read reports (send rules and reporting policy ARE IT admin settings, D33) | D19, D29, D33–D35, D43 |
| System owner | Owner portal: health, logs, audit, platform info — no report content | Create/approve IT admins; maintenance | Report content, per-member giving | D20, D37, D48 |

**Per-member giving (D2)** is readable only by: the church's treasurer, the district pastor and associates of that district, the officers, and auditors assigned to that church. Every read is audited. Nobody else, whatever "Seen by" ticks say (D27).

**Second sign-in step (D46)** required for: system owners, IT admin, officers, the Executive Treasurer, and anyone who can see per-member giving.
