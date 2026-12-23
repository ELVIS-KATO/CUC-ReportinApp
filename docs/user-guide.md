# User guide

CUC Reporting is a quarterly/statistical reporting system for the Central
Uganda Conference: pastors and zonal/delegated reporters fill in the SDA
report forms, officers review and return them, and the conference gets
consolidated figures, exports and a full audit trail.

The app is a web app (works in any modern browser) and an installable mobile
app. Everything below applies to both; the web app also works offline for
forms you have already opened (see *Offline*).

## Signing in

1. Open the app URL → **Log in**.
2. Enter the phone number/email and password your administrator gave you.
3. Accept the data-policy prompt on first login.

Forgot your password → tap **Forgot password?** on the login screen and enter
your email: if the account exists, a reset link arrives by email (the link
works once and expires). No SMS is sent. Accounts without an email ask the
admin to reset it (Admin → Users → reset password).

## Roles at a glance

| Role | What you can do |
|---|---|
| **District / Associate Pastor** | Fill and submit your district's report forms; view your own submissions and history. |
| **Zone Leader** | Everything a pastor does for the zone, plus view all district reports in your zone and export them. |
| **Delegated User** | Fill exactly the form(s)/district(s) an officer delegated to you — nothing else. |
| **Departmental Director** | Design your department's form(s), review submissions of your own forms, return them, export. |
| **Officer** (President, Exec. Secretary, Exec. Treasurer, Officer Assistant) | View everything, review/return reports, mark received, send announcements/reminders, manage delegations and targets, export, audit log. |
| **Conference Admin** | Everything officers can do plus users, teams, reference data, conference settings (incl. logo), backups, system tools, data purge. |
| **Platform Owner** | Conference/demo management only (multi-tenant level). |

## Pastor / reporter: filling a report

1. **Forms** (or **Dashboard → due reports**) lists the forms assigned to you
   for the current period, with due dates and status badges
   (*not started / draft / due soon / overdue / submitted / returned / late*).
2. Open a form → **Start** (or **Continue** a saved draft).
3. Fill in the sections. The form validates as you type; calculated fields
   (totals, formulas, carried-forward values) update automatically. Some
   fields are read-only (previous-quarter carries, derived rows).
4. **Save draft** any time — progress is kept per device and synced.
5. **Submit** when complete. You get a confirmation; the report moves to
   *submitted* and the reviewing officer is notified.
6. If the officer **returns** it, the status shows *returned* with their note —
   open the report, fix the flagged items and **submit** again. Every version
   is kept under **Revisions**.

Attachments (photos/documents) can be added where the form offers them —
tap the field and choose **camera** or **library**.

## Officer: reviewing reports

1. **Reports** lists submissions across the conference (filtered by
   zone/district/status/period). Officers see everything; department directors
   see their own forms; zone leaders see their zone.
2. Open a report → review answers, attachments and the completeness checks.
3. Actions:
   - **Mark received** — the report is accepted into the conference figures
     (Executive Secretary/Admin).
   - **Return** — send it back with a note to the reporter (must include a
     reason; the reporter is notified).

   Officers and department directors view reports but never edit or reopen
   them. When a submitted report needs correcting, return it to the reporter;
   only the Conference Admin can reopen a submitted report.
4. **Export** (PDF/Excel) from the report list or a single report — the same
   layout as the paper forms. Printed and exported copies never carry a late
   mark; the submission status is shown in the app.

## Admin tools (Conference Admin)

- **Admin → Users/Teams** — approve registrations, assign roles, manage
  zone/district postings, issue **delegations** (time-boxed fill rights for a
  specific district/form), reset passwords, and **reopen** a submitted report
  for correction.
- **Admin → Forms** — the form builder: sections, fields, validation checks,
  formulas, publish new versions. Changes apply to future periods; existing
  submissions are untouched.
- **Admin → Reference** — zones, districts, churches, departments, targets
  (quarterly targets per church), currencies, and the **conference logo**
  upload (PNG/SVG ≤ 1 MB — replaces the placeholder in app and PDFs).
- **Admin → Comms** — announcements and reminders to users/groups.
- **Backups** — run a database backup now, download `.sql.gz` dumps, see the
  backup schedule status.
- **Admin → System** — audit log, data purge (demo reset), health info.

## Zone leader / delegated user

- **Zone Leader** gets the pastor flow for the whole zone: every district form
  in your zone appears under **Forms**, you can fill on behalf of a district,
  and **Reports** shows your zone's submissions for review/export.
- **Delegated User** sees only what was delegated — e.g. one district's quarterly
  form for one period. When the delegation expires the access disappears
  automatically; ask an officer to renew it if needed.

## Notifications

The bell icon shows in-app notifications: report returned, report received,
reminders before due dates, announcements, backup warnings. Native/Web push is
sent too when enabled — you can mute categories in **Profile →
Notifications**.

## Offline use

- The web app caches the shell and any forms/reports you opened; **drafts are
  saved locally first** and synced when the connection returns.
- An offline banner appears when you lose connectivity. Submitting while
  offline queues the request — it will send on reconnect.
- Attachments picked offline upload once you are back online.

## Language & appearance

**Profile** lets each user pick English or Luganda, light/dark theme and the
reduced-motion ("lite look") option. Preferences follow your account across
devices.

## Exports

Every report list and every single report can be exported to **PDF** (print
design matching the paper forms) or **Excel**. Conference-wide consolidated
exports are under **Reports → Export** for officers/admins.
