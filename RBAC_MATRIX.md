# Roles and permissions matrix

Two parts: **today** (phase 0, read from `api/app/Support/Access.php`) and **target** (from `DECISIONS.md`). Phase 1 turns the target into code; this file is updated in the same commit.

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
| IT admin | Accounts, structure, settings, form builder, edit requests, security, backups, audit — never report content or giving outside an audited intervention | Everything in the console | Set reporting policy; read reports | D19, D29, D33–D35, D43 |
| System owner | Owner portal: health, logs, audit, platform info — no report content | Create/approve IT admins; maintenance | Report content, per-member giving | D20, D37, D48 |

**Per-member giving (D2)** is readable only by: the church's treasurer, the district pastor and associates of that district, the officers, and auditors assigned to that church. Every read is audited. Nobody else, whatever "Seen by" ticks say (D27).

**Second sign-in step (D46)** required for: system owners, IT admin, officers, the Executive Treasurer, and anyone who can see per-member giving.
