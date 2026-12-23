# Luganda (lg) translation review

`app/src/i18n/lg.json` mirrors every key in `en.json`. Keys whose value is still
English are **placeholders** awaiting review by a Luganda-speaking officer —
they render correctly (i18next has no gaps) but should be replaced before a
Luganda rollout.

## Translation status by area

| Namespace | State | Notes |
| --- | --- | --- |
| `common`, `nav` | Mixed | Core words translated; rare verbs (Revoke, Grant, Assign, Discard) left in English — confirm with a church worker which register pastors expect. |
| `auth` | Mixed | Registration/login strings translated; the data-policy sentence (`auth.policy_accept`) is legal-sensitive — needs a careful human translation, not a literal one. |
| `dashboard`, `forms`, `fill`, `reports` | Translated | KPI and fill-flow copy translated during the screen pass. |
| `status`, `search_results`, `states` | Translated | Short status words translated. |
| `admin` | Mostly English placeholders | Admin screens serve conference staff; translating 130+ admin keys was deferred. Priority order if translated: `*_title`, `*_hint` (menu), then `users_*`, then the rest. |
| `roles`, `layouts`, `field_types` | English | Role/layout names appear inside chips; English technical terms may be preferable even in a Luganda UI — decide deliberately. |

## Conventions to keep

- `{{placeholder}}` interpolation must survive translation unchanged.
- Keep church-office vocabulary consistent with the printed SDA stationery the
  forms mirror (e.g. the English form titles on `*.form.title` come from form
  definitions and already carry `lg` labels where supplied).
- Numbers/dates stay as the device renders them; only surrounding words change.

## Process

1. A Luganda-speaking officer reviews `lg.json` top to bottom.
2. Replace any value that is identical to its `en.json` twin.
3. Re-run `npx tsc --noEmit` and spot-check long strings on a narrow phone —
   Luganda words tend to run longer than English.

## Needs translation (21 Dec 2026)

Currently English copy in `lg.json`; needs a Luganda-speaking officer.

- `auth.forgot_link`
- `auth.forgot_title`
- `auth.forgot_body`
- `auth.forgot_submit`
- `auth.forgot_sent`
- `auth.forgot_back`
- `auth.reset_title`
- `auth.reset_body`
- `auth.reset_submit`
- `auth.reset_invalid_link`
- `auth.reset_request_new`
- `auth.reset_success`
- `fill.confirm_line` (reworded: no longer claims the associate is notified)

## Phase 1 strings awaiting translation (English placeholders in `lg.json`)

- `reports.receipts`, `reports.receipt_auto`, `reports.receipt_manual`
- `fill.conflict_title`, `fill.conflict_hint`, `fill.conflict_theirs`, `fill.conflict_someone`, `fill.conflict_mine`, `fill.conflict_apply`
- `admin.posting_warnings_title`, `admin.posting_confirm_anyway`, `admin.posting_warning.*`
- `roles.it_admin`, `roles.system_owner`, `roles.church_treasurer`
- `admin.delegation_requested_by`, `admin.delegation_district`, `admin.delegation_expires`, `admin.delegation_error.*`
- `admin.reminder_window_hint`, `admin.reminder_days_before_placeholder`, `admin.reminder_days_after_placeholder`
- `admin.cycle_weekly`, `admin.cycle_annual`
- `common.open`, `dashboard.was`, `dashboard.empty_title`, `dashboard.empty_hint`
- `nav.more`, `nav.collapse`, `nav.expand`
- `status.received`, `status.on_time`, `status.not_submitted`, `status.edited`
- `churches_page.description`, `announcements.description`, `notifications.description`, `approvals.description`
