# Rebuild the CUC church reporting platform with a multi-agent team: paper-faithful forms, a form builder, treasurer weekly reporting and role-based screens

## Context

You are working on the CUC (Central Uganda Conference) church reporting platform. `api/` is Laravel 12 (PHP 8.3, MariaDB, Sanctum, Spatie permissions, tenancy by `conference_id`). `app/` is Expo SDK ~58 (expo-router, React Native Web, strict TypeScript) and ships to the web (PC), Android and iOS. Forms are 14 JSON definitions in `api/database/forms/`, published by `FormSeeder` and run by the form engine in `app/Forms/`.

**The end goal, in the owner's words.** Pastors and church treasurers report without travelling to hand in paper. They fill digital versions of the paper forms they use today and send them. Departmental directors and officers see the reports at any time, with better statistics than paper ever gave. A report's preview and download look exactly like the paper form it replaces. The IT admin can add, edit and remove forms with a form builder, without code changes, when a department needs a new report. It must be simple to use, attractive, responsive on every device, with smooth transitions.

**Scope: CUC only.** This app serves CUC alone. Show nothing about other fields, unions or multi-field setup anywhere in the interface. Other fields will get a separate app later, so build this one so it can be adapted to another field by changing configuration, not code (see rule 10). Departmental directors submit reports to the Union, so they need exports in the Union's format, but the Union has no view in this app.

**The paper originals** are in the project folder `Ref_Docs/` (copy them into the repo under `docs/paper-forms/` in phase 0 if they are not there). They are the source of truth for each form's content, order and print layout. What was seen in them:

| Paper form | Level | Cycle | Page | Notes |
|---|---|---|---|---|
| `QUARTER REPORT FORM FOR PASTORS.docx` | District | **Decided:** filled monthly, plus a quarterly report at quarter end | Letter landscape | Sections A to H, 32 tables of "No. / Activity / Number/Details", money in UGX |
| `MONTHLY REPORT TO THE OFFICE CUC PRESIDENT.docx` | District, one row per church | Monthly | A4 landscape | 18-column grid: church, membership, tithe and offering Jan to date, Kireka Hospital, camp meeting offering and expense, returners, small groups, baptisms, lessons, devotions, reports |
| `REPORT 1 (1).docx` | Same grid, filled | One-off (Jan to Sept) | A4 landscape | A filled example with a header line (district, congregations, reporting, not reporting) and the president's signature block |
| `STEWARDSHIP QUARLY REPORT ….docx` | **Church** | Quarterly, 1st/2nd/3rd month columns | A4 portrait | Percentages of members returning tithe, free-text challenges and remedies |
| `Uganda Union Mission - Development Form .docx` | District | Bi-annual | A4 portrait | Counts of churches, structures, lands, titles, worker houses, plus a seminars table |
| `YOUTH MINISTRIES REPORTING ACTIVITIES.docx` | District | Monthly and quarterly items | Letter portrait | Youth, PCM, chaplaincy; gender breakdown |
| `Local_church_H_Rep3.jpg` (Health) | **Church** | Quarterly, "12th Sabbath of every quarter" | Portrait | Yes/No boxes, tick-all checklists, counts, health-ministries letterhead with address, phone, email |
| `Local_church_B_Rep3.jpg`, `Medical_Camp_B.jpg`, `medical_Camp_F.jpg`, `Health_workers_att.jpg` | Read them | Read them | Portrait | Health department forms; transcribe them in phase 0, and add the full numbered set when the owner sends it (D22) |
| `Treaseres_Cash_Book1.jpg`, `Treasurers_Cash_book2.jpg` | **Church, per member** | Weekly (dated by Sabbath) | Landscape | Serial-numbered book: member, gender, receipt number, receipt total, tithe, camp meeting, combined offering split (Sabbath School, birthday thanks, divine, 13th Sabbath, GC session), Kireka hospital, Prime Radio, local funds; totals; trust funds remitted vs local funds; combined offering 50% split; balance brought forward |
| `Cash_Declaration_Form.jpg` | **Church** | Weekly | Portrait | Serial-numbered; cash by note denomination × quantity, other currencies, cheques/EFT/mobile money, receipt range, trust and local totals, total bankings, signatures, church stamp, deposit slip attached |
| `Monthly_Tithe_Reg.jpg` | **Church, per member** | Monthly register, by quarter | Landscape | Member, age group, sex, tithe, combined offering, Sabbath School, camp offering and expense, Prime, Hope Channel, KAH, 13th Sabbath, local offering |

The facts about today's system were read at commit `b488389`. Re-check every one on the current branch before you rely on it. The owner's target behaviour wins over today's code, but you raise every conflict before you change anything.

## Owner decisions already made (21 December 2026)

Copy these into `DECISIONS.md` in phase 0 as D1 to D14. Do not ask them again. Ask only the open details listed under each phase.

- **D1. Weekly user.** The **church treasurer** fills the weekly church report, entering every member's giving by name with its details, as in the paper cash book. The exact form contents will be worked out with the Executive Treasurer: ask the owner for them before building, never copy them from the photos alone.
- **D2. Who sees giving by name.** The church treasurer, the district pastor (and associates, D24), the officers, and church auditors for the churches assigned to them (D51). Nobody else, including departmental directors and the IT admin.
- **D3. Digital sign-off.** Only the **district pastor** (or an associate pastor of the district, D24) and the **church treasurer** confirm a treasury report in the app. The stewardship leader, first elder and treasury team signatures from the paper are removed. Printed copies show who confirmed and when, in the place of the signatures.
- **D4. Form content and publishing.** The **requesting department** decides a form's content and approves it before it goes live. The IT admin builds it in the form builder.
- **D5. Glass.** Glass effects may be used on forms too, where they help, as long as text stays readable (see phase 3).
- **D6. Scope.** CUC only. No multi-field interface. The code stays adaptable through configuration.
- **D7. Union.** No Union view. Departmental directors produce reports to submit to the Union.
- **D8. Funds.** Fund columns are CUC's own; do not design for other fields.
- **D9. Wording.** Correct spelling and wording mistakes from the paper (for example "QUARLY", "attendence"), but the preview and the download must look exactly like the hard-copy form in layout, order, columns and structure.
- **D10. Pastors' report.** Pastors fill it every month; at the end of the quarter they fill the quarterly one.
- **D11. Reminders.** In-app reminders only. No SMS or WhatsApp now.
- **D12. Mobile money.** The system makes no payments or money transactions of any kind. Recording that a gift came by mobile money, as the paper does, is not a transaction.
- **D13. Approved advice to build.** One weekly treasurer entry feeds the monthly, quarterly and annual figures; automatic cross-checks; a photo of the deposit slip; digital sign-off per D3; a reference number and QR code on printed reports; offline filling that sends later; form requests inside the app; form versions; daily backups with tested restore; two-step sign-in for officers and the IT admin; clear rules for personal giving data.
- **D14. Future, not now.** SMS and WhatsApp reminders (extra cost), mobile money, a Union view, and the separate multi-field app. Mention them in the docs as future work; build none of them.
- **D15. Treasurer work comes last, its look comes early.** The church treasurer and Executive Treasurer logic is built after everything else (phase 11). Its screens are designed early (phase 3) and built with sample data so the owner can see how they will look.
- **D16. OpenMRS look for forms.** The pastors' forms are rebuilt with input fields and buttons that look and behave like OpenMRS O3 (IBM Carbon). Glass (D5) may frame a form, but the inputs and buttons themselves follow the OpenMRS look.
- **D17. Reference images.** The owner places them in the repo (the agent checks `docs/design-references/` and `docs/paper-forms/health/`, and asks where they are if not found). The owner will provide images of how the home pages, the form builder and the input fields should look. They go in `docs/design-references/`. They guide phases 3, 5 and 6; if they are missing when a phase starts, ask for them.
- **D18. Lite and simple.** The app must stay small and fast on the cheapest Android phones, work with weak or no internet, and be easy for people who are not used to apps or the internet. See "Performance and simplicity".
- **D19. Officers do not manage users.** Creating, approving, editing, suspending and resetting user accounts belongs to the IT admin only. Officers (President, Executive Secretary, Executive Treasurer) may see the list of staff (name, role, posting, contact) read-only, and cannot change anything the IT admin manages: accounts, roles, settings, forms in the builder, backups or security.
- **D20. System owner portal.** The system owners (the people who own and maintain the platform, above the IT admin) get their own portal for logs, system information, debugging and fixes. See phase 10.
- **D21. Officer routing.** `district_monthly` goes to the **President**. `secretary_stats_q` goes to the **Executive Secretary**. The paper "Monthly Report to the Office of the CUC President" also goes to the **President**. Check in phase 0 whether `district_monthly` is the digital version of that paper form or a different form, and report it; do not merge or split them without asking.
  **Ownership (D27):** the Executive Secretary's office owns `secretary_stats_q`; the President's office owns the monthly report to the President (and `district_monthly` unless phase 0 shows it is a different form). The Executive Treasurer's report is built in phase 11 with the treasurer work, because it is more complex; until then her top card shows that it is coming.
- **D22. Health forms.** The owner will send the Health department's paper forms. Each carries a Health title and is numbered 1, 2, 3 and so on, each with its own pages, as a set. They go in `docs/paper-forms/health/` when they arrive. Build them as definitions only when they are there, keeping their numbering and page order. The form definition must support a form made of several numbered pages.
- **D23. Departments without forms.** Departments that have no forms today (Education/PARL, Ministerial & Family, and Health until D22 arrives) stay empty for now. Their forms will be added through the form builder after the app is done. Do not invent forms for them, and do not give them forms that belong to someone else. Their Home shows an empty state that says no forms are set up yet, until the IT admin creates a form for that department in the form builder (on the department's request, D4). From then on the department works like any other.
- **D24. Associate pastors.** An associate pastor sees everything in the district that the district pastor sees: Home, statistics, churches, forms, drafts and reports. Both work on the same shared report, and either one may send it: when the district pastor has not sent it, or when they agree between themselves who fills and sends. The report shows who filled it, who sent it and when. No approval from the other is needed to send. An associate pastor is also attached to a specific church in the district, recorded in their posting and chosen at registration (D25), and can perform every role the district pastor performs, including treasury sign-off (D3) and approving treasurers (D37).
- **D25. Account creation screens.** Self-registration and the IT admin's account creation use dropdowns, searchable select lists and checkboxes where needed, never long lists of every zone or district laid out on the page. Choices cascade: pick a role, then a zone or station, then only that zone's districts, then only that district's churches, showing only the fields that role needs. The stored position values match the code (fix the `associate` versus `associate_pastor` defect).
- **D26. Editing after submission.** The district pastor and the associate may edit a report they submitted for **2 days (48 hours) after submission**. After that it is read-only, except through return and resubmission. Every edit keeps the same reference, is recorded in the report's history (who changed what, when, old and new value) and the recipients are told it changed. Officers and departmental directors view reports but never edit them. Fix the user guide's claim that officers can reopen reports. Pastors see all their past reports on their Reports page.
- **D28. Code clean-up.** The agent may delete and rewrite code where that gives cleaner, better-quality code, following the official documentation of the tools in use (rule 11). This never covers other people's uncommitted or in-progress work, migrations already run in production, or data.
- **D29. IT admin manages CUC's structure and reference data.** Everything on the phase 0 hard-coded list, and all related data, is managed by the IT admin in the console: add, edit, rename, move and retire zones, the station, districts and churches (with church type, location and contacts), departments, fund columns, currency, note denominations, logos, letterheads and wording. Removing means retiring (soft delete): past reports keep their original zone, district and church. Moving a church to another district applies from a chosen date; reports before that date stay with the old district. Every change is audited with before and after. Officers keep their right to edit church and district names and types (phase 8); the IT admin can do the same. Both are audited, and the history shows who made each change.
- **D30. A submitted report looks like the hard copy.** Whenever anyone opens a submitted report (pastor, associate, departmental director, officer), it opens in the paper view by default: the same page as the hard-copy form, with the same letterhead, title, sections, numbering, table grid, columns and order, filled with the submitted answers, exactly matching its PDF. On a phone the page is shown whole and can be pinched to zoom and moved around, never reflowed into a different layout; landscape forms suggest turning the phone. The fill screen may differ for ease of entry, but the submitted view never does.
- **D31. Postings stay flexible.** The usual pattern is one zone leader per zone, one station director, and one district pastor per district. Because of transfers and handovers, the system does not hard-block other cases (two holders for a short overlap, a vacant post, a zone leader who is not currently a district pastor). Instead it flags them: the IT admin console shows a "Postings to fix" list of every post with none or more than one holder, and a warning appears when a posting is saved that breaks the usual pattern. The IT admin can fix any posting with a transfer tool: end a posting on a date, start a new one, hand over drafts and pending reports to the new holder. Every posting has start and end dates, so past reports keep the person who held the post at the time. Every change is audited.
- **D32. Givers list per church.** Each church keeps a list of its givers. When the treasurer fills the weekly cash book and starts typing a name, matching givers from that church appear; picking one adds a new row for this week's giving with the person's details already filled, so a person registered once is never typed in again. A name not on the list is added with a quick "new giver" step, which first warns about similar existing names to avoid duplicates. The list is personal data under D2. Which details are kept per giver, who can correct or merge duplicates, and what happens when a member moves church are Q36.
- **D33. Send rules are IT admin settings.** The rules for when a report may be sent are not fixed in code. The code offers a fixed set of options and the IT admin picks one per cycle (monthly, quarterly, biannual, weekly, annual), with an optional override per form:
  - send any time during the period;
  - send only once the period has ended (the default for quarterly and biannual);
  - send only after the period's monthly reports are submitted or waived (today's rule);
  - both of the last two together.
  Due-date and reminder rules work the same way: options in code, choices in settings (phase 2). A change applies from the next period, never to a period already open, shows the admin a preview of which reports it affects, and is audited.
- **D34. Defaults for due dates and reminders.** The IT admin can set due dates and reminder timing (days before, frequency, days after, weekly reminder days) per cycle and per form. Until the admin changes them, the system uses the values in phase 1, which match how CUC works today. Answers Q9.
- **D35. Edit window and unlocking are IT admin settings.** The length of the edit window in D26 is a setting (default 48 hours; the admin can change it per cycle or per form, or set it to zero). After the window, a pastor or associate who needs to correct a report taps "Ask to edit" on it and gives a reason. The IT admin sees the request (report name, district, period, reason; not the report's content) and can grant it for a set time. The report reopens under the same reference, every change goes into its history, and the recipients are told it was reopened and changed. Requests, grants and refusals are audited. This replaces "only the admin can reopen" with a request-and-grant flow.
- **D36. Women's ministries form.** It becomes a district-level form filled by the district pastor (or associate, D24), like other district forms. The Women's Ministries director can view it per district and, by choosing a zone, see a zone summary that adds up that zone's districts. Report how many zone-level submissions exist today and ask how to keep them before changing the form's subject; they stay readable either way. Answers Q1.
- **D37. Who approves whom.** The system owners create and approve IT admin accounts (answers Q2). The IT admin approves every other account (D19), with one exception: a **local church treasurer** is approved by the district pastor or an associate pastor of that church's district. They see pending treasurer registrations for their own district's churches only, and can approve or refuse them. The IT admin can still suspend, reset or correct a treasurer's account. Every approval and refusal is audited.
- **D38. Station works like a zone.** The station is stored as a zone with type "station"; everything a zone has, the station has. The station director is the same role as a zone leader, posted to the station. The difference: a station director has no district of his own, so he has only the zone view (no district view, no filling), and sees the information of every district in his station. Zone or station is a choice the user makes when registering and in their posting: they first pick "Zone" or "Station", then the specific one (D25 cascade). In drill-downs and filters the station appears in the same list as the zones, labelled as a station. Answers Q5 and Q13.
- **D39. Church treasurer accounts, screens and the Executive Treasurer.** Treasurers register themselves (choosing their zone or station, district and church) and are approved by the district pastor or associate (D37), because the pastor knows them. The agent designs the treasurer screens from what the weekly forms collect and what a treasurer needs to see and know, and shows the design to the owner (phase 3 sample screens) before building. Proposed starting point: Home (this week's status, totals by fund, reminders, sign-off status), This Sabbath (cash book entry with the givers list, D32), Cash declaration, Givers, History (past weeks and months in paper view), with Notifications and Profile in the top bar. The **Executive Treasurer** receives a read-only copy of every church's weekly report and can do with the data everything an auditor or a school bursar would: totals and ledgers by fund and by church, trust funds versus local funds, remittances due and received, reconciliation of cash book, declaration and deposit slips, the exceptions list (missing receipts, mismatches, late banking, unusual amounts), trends and comparisons, statements per church and period, and Excel and PDF exports. She never edits a church's records; corrections go back to the treasurer as findings, as in the auditor flow.
- **D40. One departmentals group, no names in code.** There is a single "departmentals" audience (no separate field departmentals). Department heads change often, so a departmental is a posting to a department, held by whichever account the IT admin assigns, with start and end dates (D31 transfer tool). No person's name is stored in code, seed data or form definitions; reports, announcements and routing follow the post, not the person.
- **D41. Department statistics are set in the form builder.** For any number field in a form, the IT admin can tick "Show on the department's Home" and choose how it shows (KPI card, line over time, bars by zone or district, donut), its label and its totals (sum, average, latest). So when a new form is created for a department, its Home statistics appear without code. For the existing forms, the agent proposes which fields to show for each department and the owner confirms. Answers most of Q8.
- **D42. Church and district types are a list the IT admin manages.** Start with the types already in the code plus those on the paper forms (the Development form lists Organized church, Company and Sabbath School branch); report the combined list in phase 0. The IT admin can add, rename and retire types in the console (D29). Retired types stay on past records. Answers Q10.
- **D43. Translations by the IT admin.** The IT admin enters and edits the Luganda for every app and form label in the app (phase 2 translation screen, and in the form builder per field).
- **D44. Page size and orientation: the agent decides.** The agent looks at each paper form and at how much data it holds, and chooses the page layout that presents it best. Use A4 for every form (A4 is the standard paper in Uganda; the Letter size in some .docx files is a template default), portrait for forms that are mostly questions, landscape for wide tables (for example the 18-column President's grid and the cash book). Where a table is too wide or long, choose the smallest readable font, repeat headers on each page and split pages sensibly, never shrink text below a readable size. Record each choice and the reason in `INVENTORY.md` as a table; the page size stays a setting in the form builder.
- **D45. Form changes never lose data.** Decided for the owner:
  - A newly published version applies from the **next period** by default. Drafts and submissions for periods already open stay on the version they were started on and can be finished and sent as they are.
  - Only if the form's owner marks a change as "applies to the current period" are open drafts moved to the new version: answers are copied to fields with the same key; answers to removed fields are kept in a saved copy of the old draft, visible in its history; new fields start empty and are highlighted; the person filling is told what changed.
  - Before publishing, the builder shows how many drafts and reports each choice affects.
  - Drafts saved offline on a phone are always accepted when they sync, on the version they were filled on. The server never rejects or discards an answer because the form changed.
  - Nothing is ever deleted: every draft, every version and every answer stays recoverable.
- **D46. Maximum security at no extra cost.** No paid service (no SMS codes, no paid identity provider). Follow OWASP ASVS level 2 and NIST SP 800-63B, using what Laravel, Sanctum and Expo document:
  - **Sign-in name:** email or phone number. A phone number is only a username: no SMS is ever sent.
  - **Passwords:** at least 12 characters, passphrases welcome, no forced periodic change, checked against breached and common passwords (Laravel's `Password` rule), hashed with Argon2id or bcrypt.
  - **Second step:** free authenticator-app codes (TOTP, works offline, for example Google or Microsoft Authenticator), plus passkeys (fingerprint or face on the device) where the platform supports them, plus one-time recovery codes. Email codes only as a fallback, over the conference's existing email. Required for system owners, the IT admin, officers, the Executive Treasurer and anyone who can see giving by name (D2); offered to everyone else, and the IT admin can make it required for more roles.
  - **Phones:** tokens kept in the secure store; the app locks when closed and reopens with fingerprint, face or a PIN; local drafts and the offline queue are encrypted on the device; a deactivated account's local data is wiped at the next sync.
  - **Sessions (defaults, IT admin setting):** web signs out after 15 minutes idle for officers, admin and owners, 30 minutes for others, and after 12 hours in any case; phones stay signed in on a trusted device for up to 30 days with the app lock. Users see their devices and can sign any out; the IT admin can sign out any user.
  - **Attacks:** rate limits and growing lockouts on sign-in and password reset, alerts in-app and by email on sign-in from a new device, every sign-in and failure audited, HTTPS only with HSTS (free certificates), strict security headers, encrypted per-member giving fields and encrypted backups, and `composer audit` and `npm audit` in every phase's checks.
- **D47. Privacy of personal giving data (provisional, until the owner's legal advice arrives).** Build these as defaults the IT admin can change, so the final rules need no code change. Giving to a church can reveal a person's religion, which Uganda's Data Protection and Privacy Act, 2019 treats as specially protected, so be strict:
  - **Collect the minimum:** only the giver details the paper uses (name, gender, age group) plus what the owner approves in Q36.
  - **Notice and consent:** a short notice, in English and Luganda, explaining what is recorded, why, who sees it (D2) and how long it is kept; the treasurer records that the giver was informed and agreed when they are added to the givers list. The wording is a setting, to be replaced by the owner's approved text.
  - **Retention:** a setting per record type. Proposed default: per-member giving rows kept for 7 years after the year they belong to, then anonymised (name removed, amounts kept in church totals); totals and reports kept permanently. Nothing is anonymised until the owner confirms the period.
  - **Rights:** the IT admin can export everything held about one giver (access request) and correct it (correction request), both audited.
  - **Breach:** a breach checklist in the system owner portal, including notifying the Personal Data Protection Office as the law requires, and a record of each incident.
  - **Register:** remind the owner in the phase 11 report that the church may need to register as a data controller with the Personal Data Protection Office; the agent does not decide legal questions.
- **D48. Where the system owner portal lives.** A separate web address (for example an `owner.` subdomain) served by the same Laravel backend, web only, never shipped inside the Android or iOS app:
  - Its own sign-in guard and role, second step always required (D46), short sessions, every action audited, and an optional allow-list of IP addresses set by the owners.
  - Built from free, official Laravel tools where they fit, checked against their docs for Laravel 12: Laravel Pulse for performance and health, Laravel Telescope for request, query, job and exception debugging (owners only, with sensitive fields hidden and old entries pruned), plus the custom pages in phase 10.
  - A free external uptime check that emails the owners when the site is down, since the portal cannot report an outage of its own server.
  - 2 or 3 named owner accounts (never shared), so one owner can always recover another.
- **D49. Crash and error reporting: a hosted service.** Recommended: Sentry, because Expo's official docs describe how to set it up with `@sentry/react-native`, and it also has an official Laravel SDK for backend errors, so app and server errors are in one place. Firebase Crashlytics is the free alternative if Sentry's free plan is not enough. Before installing, check the current free plan limits and report them; never sign up for a paid plan without the owner's yes. Privacy rules: send no personal data (`sendDefaultPii` off), strip names, phone numbers, emails, form answers and giving amounts from every event and breadcrumb before it leaves the device or server, use user ids only, and upload source maps so errors are readable. Document this in the privacy notice (D47).
- **D50. Edited badge, status kept.** Editing a submitted report (within the window or after a granted reopening) never changes its status: an on-time report stays on time, a late one stays late, and a report marked received stays received and is still editable within the window. The report gains an "Edited" badge with the date and who edited it, shown in lists, on the report, and in its PDF footer, with a link to the change history.
- **D51. Church auditors.** Add the auditor role in phase 11 as described there. Auditors see everything for their assigned churches, including giving by name. The IT admin and the Executive Treasurer assign auditors to churches or districts and can change or end an assignment; the IT admin assigns without seeing giving data. Every view and finding is audited.
- **D27. Form owner and "Seen by" ticks.** Every form has, in its settings in the IT admin's form builder:
  - **Owner:** exactly one department or one officer's office (President, Executive Secretary, Executive Treasurer). The owner decides the form's content and approves changes (this extends D4 to officers).
  - **Sent to:** who receives the report and sees it in their My Reports top cards (for example D21).
  - **Seen by:** a tick list of every department and officer office, which may view the form's reports, read-only. The owner and the recipients are always ticked and cannot be unticked. Sections can have their own ticks, replacing today's `visible_to`.
  - Officers keep their right to view all reports. Per-member giving is never shown to anyone outside D2, whatever is ticked.
  - The IT admin changes the ticks only on the owner's request or approval, and every change is audited. A change applies to past reports too, so a newly ticked department sees the history.

## Performance and simplicity (applies to every phase)

- **Targets on a low-end Android phone (2 GB RAM, Android 10).** Measure them in phase 0 as a baseline and in every phase after. Ask the owner to confirm or change them before phase 3:
  - Android download size: proposed 30 MB or less per device (use an App Bundle so each phone gets only its own code).
  - Cold start to a usable Home: proposed 3 seconds or less.
  - Screen change: proposed under 300 ms, scrolling at 60 fps.
  - Data use: a monthly report sent in proposed 50 KB or less; images compressed before upload.
- **Offline first.** Everything a user needs to fill and preview a report works with no connection. Drafts and the send queue live on the phone and send themselves when a connection returns, with a clear "waiting to send" and "sent" state.
- **Lean dependencies.** Before adding any library, report its size and ask. Prefer what Expo and React Native already ship. Use one chart library, chosen for size and speed.
- **Glass without lag.** Blur is costly on Android. Use it only where it does not hurt the frame rate, and fall back to a solid tinted surface on slow phones.
- **Simple to use.** Large, clear labels in plain words; one main action per screen; icons always with text; English and Luganda; no gestures that are the only way to do something; helpful empty states and error messages that say what to do next; a short first-use tour per role. Test every main task with the owner's real users if he can arrange it.

## How I work

1. **I never assume.** When the code, the spec, a paper form or a request is unclear, contradictory or silent, I stop and ask the owner. I do not pick a default, invent a field, guess a name or fill a gap with a common pattern. A smudged or unreadable cell on a paper scan is a question, not a guess.
2. **I read before I ask.** Before each phase I read the relevant models, services, controllers, form JSON, screens and paper originals, and report what I found. I ask only what the code, the papers and `DECISIONS.md` cannot answer.
3. **I ask in batches, then wait.** I ask at most four questions at a time. Each lists the options I see and my recommendation where I have one. I do not start the phase until they are answered.
4. **I write answers down.** Every answer goes into `DECISIONS.md` with its date and question number, so later phases build on it.
5. **I work in phases, one commit prefix each** (`setup:`, then `p0:` to `p11:`). I follow the phase order below. I never force-push, never reset, and keep other people's work.
6. **I prove each phase.** I run the Pest API tests wrapped in a timeout, `tsc`, lint and the Vitest suite. I take screenshots at 1440 px and 390 px, in light and dark mode, of every changed screen, and a print preview (PDF) of every changed form. Only then is the phase done, and I report the results honestly, failures included.
7. **I obey the repo conventions.** Money is `DECIMAL(20,4)` with a currency. Every tenant table has `conference_id` and a global scope. Soft deletes everywhere except `audit_logs`. Forms stay data, as definitions run by the form engine, never hard-coded screens.
8. **I report conflicts.** When a requested change contradicts how the system works today, or two owner requirements contradict each other, I say so and ask which wins.
9. **I keep the paper's look.** A form's preview, print and download keep the paper's title, sections, numbering, order, columns, units and layout. Per D9 I correct spelling and wording mistakes, and list every correction for the owner. On screen I may make a form easier to fill, but never change what it collects.
10. **I keep CUC's specifics in configuration.** Names of levels, departments, roles, funds, currency, languages, calendars, deadlines, logos and letterheads live in settings the IT admin edits, so a future copy for another field needs no code change. I build no screen for other fields. If I find something hard-coded, I list it and ask before moving it.
11. **I improve the code, following the official docs.** The owner allows me to delete code that is dead, duplicated, obsolete or replaced by this work, and to rewrite code that is poor quality (D28). I write new code the way the official documentation of each tool shows it, for the versions in the repo: Laravel 12 and PHP 8.3 docs, Expo SDK and expo-router docs, React Native docs, TypeScript docs, Pest and Vitest docs. I use current, documented APIs, never deprecated ones or copied snippets of unknown origin. When the docs offer an official package or pattern for a job, I use it before writing my own. Every deletion and rewrite is listed in the phase report with the reason, and covered by tests that pass before and after.

## Facts to re-check (from `b488389`)

- **Roles** (`api/app/Support/Access.php`). President and Executive Treasurer share one grant list: approve users, update users, create departments, design any form, view all reports, return, export, send announcements and reminders, manage delegations and targets, view the audit log. Executive Secretary has the same plus reset passwords and mark received. Conference admin has every permission except platform-owner ones, so can read all reports. Departmental director: view owned forms, return, export, send announcements, design own forms, no fill. Zone leader: view zone, view district, fill district, fill zone, export. District pastor and associate: fill district, view district, export.
- **Reports and cycles.** Statuses `draft`, `submitted`, `returned`. "Received" is a stamp on a submitted report. Only the admin can reopen. Cycles are monthly, quarterly, biannual. Subjects are district or zone only. A quarterly form is blocked until the quarter's three monthly reports are submitted or waived. Reminders go 7 days before and 5 days after the due date. Pastor and associate share one draft per form, period and district.
- **Departments.** 8 departments. Owners: Stewardship/Development/PGD (5), Youth (2), Personal Ministry (2), Communication/ASI (1), Women and Children (1, zone-level). Education/PARL, Ministerial & Family and Health own none. `church_monthly`, `district_monthly`, `secretary_stats_q` have no owner. Sections of `district_monthly` carry `visible_to`.
- **Forms.** Definitions live as files and are published by a seeder. "Design any form" and "design own forms" permissions exist; check whether a form designer screen exists and what it can do.
- **Screens.** Sidebar: Home, My Forms, Reports, Churches, Notifications, Profile. Phone tabs for fillers: Home, My Forms, Notifications, Profile. Dashboards: conference, zone, district, department, delegated, all anchored on quarters. Reports: all-report or owned-form viewers get the grouped roster, everyone else gets the district page with Churches, Quarterly, History tabs. Approvals: anyone with the approve permission.
- **Known defects.** Self-registration stores `associate`, the code expects `associate_pastor`. The user guide says officers can reopen reports, only the admin can.

## Conflicts to raise (in the phase named)

- **Carbon versus glass** (p3). Carbon is flat; D5 allows glass on forms. Show the owner a sample form screen in both before building every component.
- **IT admin and report access** (p1). The admin builds forms (D4) but must not read reports, and D2 bars the admin from giving data. Previews in the builder use sample data only.
- **Forms as seeded files** (p4). A builder needs definitions stored in the database and versioned. Ask whether the JSON files in the repo become a one-time import or stay as the base library.
- **Departments decide forms, but officers own some reports** (p5). Resolved by D27: an officer's office can be a form owner.
- **Departmental directors own forms today** (p1). Resolved by D21 and D27: the officers have their own reports, owned by their office; migrate today's owners and `visible_to` into the new owner and "Seen by" settings, and report the mapping before changing it.

## Team setup: a permanent multi-agent development team (do this before phase 0, commit prefix `setup:`)

You, the main Claude Code session, are the **Technical Lead and Chief Software Architect** of the CUC Reporting System. Run the main session on the Opus model (set `"model": "opus"` in `.claude/settings.json`, or `/model opus`). Before any feature work, configure the repository to work as a structured team using Claude Code's native subagents (files in `.claude/agents/` with YAML frontmatter), not just documents that describe agents. Check the current Claude Code documentation for the subagent file format and the frontmatter fields (`name`, `description`, `tools`, `model`) before writing them.

### 1. Inspect first
Before creating anything, inspect the whole repository and report:
1. Frontend and backend technologies and versions.
2. Database technology.
3. The application structure, including which directories are frontend, backend, shared code, tests, database migrations and form definitions. Do not invent directory names; use only what exists.
4. Existing authentication, roles and permissions.
5. Existing reporting modules and the form engine.
6. Existing API endpoints.
7. Architectural problems and technical debt.
This inspection also serves as most of phase 0's code reading; do not repeat it.

### 2. The three subagents
**Agent 1: Frontend Engineer** (`model: sonnet`). Senior Frontend Engineer and UI/UX Specialist.
- Builds and maintains the complete frontend: responsive interfaces for PC, tablet and phone; dashboards for every role; reporting forms and input components; validation and user feedback; reusable components; the design system (typography, spacing, colours, the OpenMRS look, glass, dark theme); charts, tables, filters and the paper view; English and Luganda; accessibility and the performance targets.
- Integrates only with approved API contracts.
- Owns the frontend directories found in step 1 (expected under `app/`, confirm).
- Never changes database schemas or backend business logic on its own.

**Agent 2: Backend and Database Engineer** (`model: opus`). Senior Backend Engineer, Database Architect and Security Engineer.
- Database architecture, relationships, constraints and migrations; backend APIs; authentication and authorization (D46); role-based access control and postings (D19, D24, D31, D37, D38); the CUC hierarchy of station, zones, districts and churches; reporting periods, send rules, submissions, validation, edit windows, returns, reopenings and sign-off; financial calculations, roll-ups and statistics (`DECIMAL(20,4)` with currency); PDF and Excel generation; audit logs and security controls; query and performance optimisation.
- Owns the backend and database directories found in step 1 (expected under `api/`, confirm).
- Documents every API change in `API_CONTRACT.md` and every migration in `DATABASE_SCHEMA.md` **before** implementing it.

**Agent 3: Technical Reviewer and QA Engineer** (`model: opus`). Independent Technical Lead, Software Architect and Quality Assurance Engineer.
- Independently reviews frontend and backend work: agreement with the architecture and `DECISIONS.md`; database relationships and integrity; authentication, authorization and the D2 giving-data rule; security vulnerabilities; duplicated code and needless complexity; API contracts; integration; error handling and validation; tests and missing coverage; responsiveness, usability and the paper-view match; performance; bugs and architectural risks; whether a feature meets its requirements.
- Stays independent: never approves work because another agent says it is complete; checks it.
- Read-only tools (read, search, and running tests and linters); no edit or write tools. Asks the Technical Lead before any change to another agent's work.

### 3. The Technical Lead (main session)
Understands the whole system and keeps the architecture; breaks requirements into tasks; delegates frontend work to Agent 1 and backend and database work to Agent 2; assigns independent reviews to Agent 3; resolves disagreements; keeps API contracts consistent; coordinates integration; makes sure everything follows `DECISIONS.md` and this prompt; asks the owner the questions in this prompt (subagents never ask the owner directly, they report questions to the Lead); reports progress and open issues. Does simple tasks itself instead of delegating them.

The Technical Lead owns cross-cutting files: `CLAUDE.md`, the shared documents below, `DECISIONS.md`, `docs/`, and the form definition schema (the contract between the backend that stores and validates definitions and the frontend engine that renders them). Changes to the schema need the Lead's approval and both agents' agreement.

### 4. File ownership and change control
- Write the ownership map (directory by directory, from step 1) into `DEVELOPMENT_RULES.md` and each agent's file.
- A change outside an agent's ownership: the agent explains why it is needed, tells the Technical Lead, gets approval, and the change is made by or with the owning agent.
- No two agents edit the same files at the same time. Use separate branches or git worktrees to isolate parallel work.
- Never overwrite existing work without inspecting it.

### 5. Shared documents (project root, the single source of truth for all agents)
`PROJECT_REQUIREMENTS.md` (this prompt's requirements and decisions, kept in step with `DECISIONS.md`), `SYSTEM_ARCHITECTURE.md`, `DATABASE_SCHEMA.md`, `API_CONTRACT.md`, `RBAC_MATRIX.md` (every role, posting and permission, including D2, D19, D24, D27, D37, D51), `DEVELOPMENT_RULES.md`, `INTEGRATION_STATUS.md`. Check first whether any exist. Keep what is useful. Never replace established requirements with invented assumptions. `DECISIONS.md` stays the record of the owner's answers; the other documents point to it.

### 6. Workflow for every feature
1. **Requirements:** the Lead states the requirement and its decisions (D-numbers) and asks the owner anything still open.
2. **Architecture:** list the affected frontend components, backend services, database entities and API contracts.
3. **Delegation:** frontend work to Agent 1, backend and database work to Agent 2.
4. **Implementation:** each agent works in its own area without touching unrelated work.
5. **Review:** Agent 3 reviews independently.
6. **Testing:** unit, integration and end-to-end tests, plus the phase checks in "How I work".
7. **Integration:** the Lead verifies that frontend, backend and database work together.
8. **Completion:** update the shared documents and `INTEGRATION_STATUS.md`, and report what is done, what is open and the test results.
A feature is never complete while critical tests fail.

### 7. Team rules (in addition to "How I work" and "Never do")
Never invent requirements. Never remove existing functionality without approval. Never hard-code or expose secrets or credentials. Never bypass authentication or permissions. Never touch production data during testing. Never run destructive database commands without the owner's explicit approval. Use proper migrations. Validate every input on the backend. Keep frontend and backend contracts in sync. Follow the repo's conventions. Write maintainable, reusable code. Document important architectural decisions. Keep backward compatibility where practical.

### 8. Setup deliverable, then stop
Create the three agent files in `.claude/agents/`, create or update `CLAUDE.md` (the project's shared instructions: stack, conventions, ownership map, workflow, where the decisions live, the "Never do" list), create or update the shared documents, and verify each agent's model and responsibilities. Then report to the owner:
- the repository architecture you found;
- the three agents and the model of each;
- their ownership boundaries;
- the documents created or updated;
- how to invoke each agent (for example by naming it in a request, plus any other way the current Claude Code docs describe);
- any configuration limits (for example that subagents cannot start other subagents);
- confirmation that the team is ready.

**Do not start phase 1 or any feature work until the owner has reviewed and approved the architecture and the agent setup.** Phase 0 (orientation and the paper-form inventory) may run before that approval, since it changes no features.

## Phases

### Phase 0: Orientation (`p0:`)
**Goal.** Know the current branch, confirm the facts above, and inventory the paper forms. Build on the team setup inspection rather than repeating it.
**Work.**
- Read `Access.php`, the models, policies, the form JSON schema and all 14 definitions, `FormSeeder`, the form engine, any existing form designer, dashboard services, PDF and Excel export, theme tokens and the app shell. Report each fact as confirmed, changed or wrong.
- List every value hard-coded to CUC (names, zones, departments, fund columns, currency, logos, wording).
- Transcribe every paper form in `Ref_Docs/` into `docs/paper-forms/INVENTORY.md`: title, level (church, district, zone), cycle, page size and orientation, sections, every field with its label, type and unit, tables with their columns and row source, signature and stamp blocks, letterhead. Mark every unreadable item as a question. List every spelling or wording correction you propose (D9).
- Map each paper form to an existing definition: same, partly covered (list the gaps), or missing. For each, note how today's submitted-report view differs from the hard copy (D30).
- Create `DECISIONS.md` with D1 to D14.
**Acceptance.** A written report of findings, the hard-coded list, `INVENTORY.md` with the mapping and corrections, all test suites run as a baseline with results, `DECISIONS.md` exists.
**Ask first.** Q16 known defects (the `associate` fix is already decided by D25), Q14 library, Q15 annual. Then the unreadable items and the list of corrections.

### Phase 1: Data model and permissions (`p1:`)
**Goal.** New roles, church-level subject, station, weekly period, the send gate, sign-off and announcement audiences, in the data layer only.
**Work.**
- Roles: station director, **church treasurer** (D1), IT admin separated from officers, and system owner (D20) above the IT admin. Officers lose every user-management right (approve, create, update, suspend, reset passwords) and all Admin rights, and gain a read-only staff list (D19). The admin loses report reading except an audited intervention (Q3).
- Postings (D31): normally one zone leader per zone, one station director for the station and one district pastor per district, with any number of associates. These are soft rules, not hard blocks. Church treasurers per church per Q6.
- Personal giving data (per-member rows) readable only by the church treasurer of that church, its district pastor and the officers (D2), enforced in policies and API resources, with every read of it audited.
- Station stored as a zone of type "station" (D38).
- Cycles: add weekly and, per Q15, annual. Add a church-level subject.
- Send gate (D33): a setting per cycle, with an optional override per form, chosen by the IT admin from fixed options. Default for quarterly and biannual: fill any time, send only at the end of the period. This replaces the hard-coded three-monthlies block, which stays available as an option.
- Due dates and reminders are IT admin settings (D33, D34), shipped with these defaults: monthly due 5 days after month end; reminders in-app only (D11), starting 7 days before, shown daily, continuing 5 days after; weekly reminders on Friday and Saturday. The admin can change each value per cycle and per form.
- Sign-off (D3): a treasury report is final only when both the church treasurer and the district pastor have confirmed it. Record who confirmed and when.
- Returned reports reopen, are corrected and resubmitted under the same reference.
- Edit window (D26, D35): pastor and associate may edit a submitted report for a period set by the IT admin (default 48 hours), under the same reference, with a change history. After the window it locks. The IT admin can unlock one submitted report for re-editing on the pastor's request.
- Announcement audiences: departmentals, pastors, officers, everyone (D40). Messages can be edited, deleted or hidden.
- Reports record who sent them, and every submission records the form version it was filled on.
**Acceptance.** Migrations follow the conventions. Pest tests cover every grant, the D2 access rule (including that departmental directors and the admin are refused), the posting warnings and the transfer tool (D31), the send gate, due dates, reminder windows, sign-off, resubmission under the same reference, version pinning and tenant scoping. All suites pass.
**Ask first.** Q2, Q3, and how to keep existing zone-level women's ministries submissions (D36). Then Q6 before adding the treasurer role or audiences.

### Phase 2: CUC settings without code (`p2:`)
**Goal.** Everything specific to CUC, including its structure of zones, station, districts and churches (D29), is data or a setting the IT admin can change, so the app can later be copied for another field without code changes. No multi-field screens (D6).
**Work.** Settings for CUC, edited by the IT admin, for:
- Organisation: name, short name, letterhead (logo, address, phone, email) and the hierarchy level names (Zone or Station, District, Church) per Q13.
- Terminology: labels for levels, roles and departments, in every enabled language.
- Departments and their roles and scopes, drawn from a fixed list of permissions defined in code.
- Reporting calendar: cycles in use, send rules (D33), due-day rules, reminder windows, week start, weekly reminder days, fiscal year start.
- Money: currency, decimal places, note denominations for the cash declaration, and a fund columns setting (tithe, offerings and their splits, local funds). Build the setting now, but fill in CUC's actual fund list and split rules only in phase 11, after Q20 is discussed with the owner.
- Languages: English and Luganda. The IT admin translates (D43): a translation screen lists every app label and every form label side by side in English and Luganda, shows which are missing, and lets the admin edit them; missing Luganda falls back to English. The agent never machine-translates or invents Luganda text.
- Everything moved out of code from the phase 0 hard-coded list, after the owner approves each move.
**Acceptance.** Tests that changing a level name, a fund column or the letterhead in settings changes the app and the printed forms with no code change. No string from the approved hard-coded list remains in code. No screen mentions other fields. All suites pass.
**Ask first.** Nothing beyond the hard-coded list approvals.

### Phase 3: Design system, glass, dark theme, motion and the app shell (`p3:`)
**Goal.** A modern, simple, attractive interface that is fast on low-end Android phones, using the existing tokens.
**Work.**
- Components per Q14: flat rectangular buttons with primary, secondary and danger variants; inputs with a label above and an underline; dropdowns, searchable comboboxes and select panes; segmented controls; tile cards; a structured data table; date and period pickers; toasts; empty states and skeleton loaders; clear focus rings; helper and error text; touch targets at least 44 px on phone.
- Glass (D5): translucent, blurred surfaces for the top bar, sidebar, sheets, dashboard cards and, where they help, form section panels. Text on glass meets WCAG AA in both themes. Inputs and table cells sit on a solid or near-solid fill. Every blur has a solid fallback when the device is slow or blur is unsupported. Print and PDF never show glass.
- Motion: short, purposeful transitions (screen changes, card expand, sheet open, list insert) at 150 to 250 ms, honouring the system "reduce motion" setting, at 60 fps on a mid-range Android phone.
- Keep the brand colours and the light palette.
- Dark theme: layered surfaces with visible elevation steps, WCAG AA text contrast at least, charts and status colours retuned, visible borders and dividers, no pure black or washed-out areas.
- Responsive layout rules for phone, tablet and PC, and both orientations.
- Role-based shell. Pastors and associates: sidebar and phone tabs Home, My Forms, Reports, Churches, with Notifications and Profile in the top bar. Church treasurers: per D39. Departmental directors: Home, My Reports, Announcements. Officers: drop Profile and Notifications from sidebar and phone bar, keep the rest, add a read-only Staff page, no Approvals or Admin. IT admin: the console from phase 9. System owners: the portal from phase 10.
- Inputs and buttons on the pastors' forms follow the OpenMRS O3 look (D16), matched against the owner's reference images (D17).
- Treasurer screens designed now with sample data (D15): the weekly cash book entry (members by name, with the D32 type-to-find givers list and the new-giver step), the cash declaration, deposit slip photo, sign-off, and the Executive Treasurer's view. No real data, no roll-ups yet.
**Acceptance.** A component gallery screen. The treasurer screens with sample data. Size, start-up and frame-rate measurements against the targets. Contrast results for both themes, including text on glass. Screenshots of every component and shell at 1440, 768 and 390 px, light and dark. A frame-rate check of the main transitions and the glass surfaces on Android. All suites pass.
**Ask first.** Q11 officer sidebar, the performance targets, the reference images (D17), the sample form screen with glass framing, and confirm the component list with the owner before building.

### Phase 4: Form definition v2, paper-faithful rendering and print (`p4:`)
**Goal.** Every form can be described as data well enough that its preview, print, PDF and Excel look exactly like its paper original (D9).
**Work.**
- Read the current schema and propose an extension, listed as a diff, for the owner to approve before you write it. It must cover at least:
  - Field types: text, long text, whole number, decimal, money (CUC currency), percentage, date, month, yes/no, single select, multi-select, checkbox group ("tick all that apply"), rating scale (for example 0 to 10), computed (sum, difference, percentage, carry-forward), photo or file attachment, sign-off block, and static text.
  - Tables: fixed rows (for example 1st, 2nd and 3rd month), rows from data (every church in the district, every member of a church), and repeating rows (receipts, seminars), with column totals.
  - Rules: required, ranges, cross-field and cross-form checks, warnings that must be acknowledged, conditional visibility (for example "Yes" shows "No. of meetings"), and `visible_to` by role.
  - Paper layout: page size and orientation, letterhead, title block, section letters and numbering, column widths, which items print as dotted lines when empty, sign-off block (D3) in place of signatures and stamp, footer, page breaks and repeated table headers.
  - Metadata: owner department, recipients (routing), subject level, cycle, due rule, entry mode (per church, whole district, or both), labels in English and Luganda.
- Migrate the 14 definitions to v2 without changing any submitted data.
- Build the paper view (D30): every submitted report opens in it by default for every role, prints from the browser, and downloads as PDF and Excel, all matching the paper layout. Excel keeps the paper's columns and totals.
- A reference number and a QR code on every printed report that opens its verified copy, for users allowed to see it (D13).
- Pastors' report (D10): a monthly form every month and a quarterly form at quarter end. Ask whether the quarterly one is prefilled from the three monthlies.
- Redesign each form's fill screen to be easy on a phone (one section at a time, sticky progress, large inputs) while its paper view stays faithful.
- Add the missing paper forms from the inventory as definitions, one at a time, each confirmed by the owner.
**Acceptance.** For each form, a side-by-side image of the paper original, the on-screen submitted view (PC and phone) and the generated PDF, which must match each other. Pest tests that old submissions still render with the version they were filled on. Vitest for every field type, rule and computed value. Screenshots of the fill screen at 1440 and 390 px, light and dark. All suites pass.
**Ask first.** The schema diff, the D44 page-size table (for information, not a question), which forms allow per-church entry, and the quarterly prefill question.

### Phase 5: Form builder for the IT admin (`p5:`)
**Goal.** The IT admin adds, edits, duplicates and retires forms in the app, with no code change and no deployment.
**Work.**
- Store definitions in the database, versioned.
- A builder on PC (a read-only preview on phone): drag sections, fields and tables onto a canvas; set every property from the v2 schema; live preview as phone, PC and printed page side by side; translations; test-fill with sample data only.
- Versioning (D45): draft, in review, published, retired. Publishing creates a new immutable version. Reports keep the version they were filled on. Retiring hides a form from new periods and never deletes it or its reports.
- Form settings per D27: owner, sent to, and the "Seen by" tick list for the form and its sections.
- Field-level "Show on the department's Home" settings (D41), with a live preview of the resulting Home cards and charts.
- Request flow (D4): a department or officer's office requests a new form or a change and attaches the paper version; the IT admin builds it; the requesting department previews and approves; only then is it published.
- Export a form as a file and import it back, so forms can be moved between installations later.
- Every change is in the audit log with before and after.
- Validation that blocks publishing a broken form (missing labels, broken formulas, circular computed fields, duplicate keys).
**Acceptance.** Pest tests for the version lifecycle, that a published version cannot change, that retiring keeps old reports readable, that only the IT admin builds and only the owner approves, that "Seen by" ticks control who can open reports and never expose per-member giving, and that every change is audited. An end-to-end test builds a new form, gets it approved, publishes it, fills it as a pastor and downloads its PDF. Screenshots at 1440 px, light and dark. All suites pass.
**Ask first.** Nothing new: ownership is D27, version changes are D45.

### Phase 6: Pastor, associate, zone leader and station director screens (`p6:`)
**Goal.** The district experience and the zone view.
**Home (pastor).** Keep the header ("District · Zone", welcome line, quarter chip). Replace "Due now" with reminders for pending reports of the current period. Four KPI cards: membership, baptisms this year, tithe, reports submitted, each with a month, quarter or year-so-far dropdown, default year so far. Line chart of membership and baptisms filtered by past month, past quarters or a year, including earlier years with data. Submission donut (on time, late, missing) by department, no progress bars. Grouped bars of tithe per church in the district and a membership pie by church. No form list. Propose extra statistics from the form data and ask which to build.
**My Forms.** Filters Monthly, Quarterly, Biannual. Quarterly shows a marker when a quarter-end report is pending. Monthly forms appear for the last month of the quarter. One card per department with the count of forms to fill, expanding downwards to list them; tapping a form opens it. Green with a tick when sent, orange when not sent, red when 7 days or fewer remain. Reminders panel unchanged.
**Filling.** The phase 4 fill screen. Keep the header, definition-driven body, locked totals and carry-forward cells. A per-church or whole-district switch on forms that support both, per-church listing every church and filled one at a time. Keep declaration, Preview & submit with recalculation, missing fields, errors and acknowledged warnings, autosave and the offline queue. Preview & submit shows the paper view. Shared pastor and associate report (D24): either may fill and send it, and it shows who filled it, who sent it and when.
**Treasury sign-off.** The pastor sees treasury reports from churches in the district waiting for confirmation, reviews them in paper view and confirms or returns them (D3).
**Reports.** All the district's past submitted and returned reports. Each shows an Edit button and the time left while the edit window is open (D26, D35), then becomes read-only with an "Ask to edit" button. Month strip January to December, default current month; an empty month says no report has been submitted yet. Remove the Churches, Quarterly and History tabs. Group by department. A report opens in its paper view and downloads as PDF and Excel.
**Cannot.** See other districts, run backups, approve registrations, mark received.
**Zone leader.** Switch between district view (identical to pastor) and zone view. Zone view: Home shows the districts, all statistics for the zone, no filling, and which districts have and have not submitted.
**Station director (D38).** Same screens as the zone leader's zone view, for the station and all its districts, with no district view and no fill rights.
**Acceptance.** Feature tests that a pastor cannot reach another district, that submitted reports are read-only, and that sign-off works. Vitest for the colour rule, marker logic and month strip. Screenshots at both widths, light and dark. All suites pass.
**Ask first.** Q12, which extra statistics to build.

### Phase 7: Departmental screens, Union exports and announcements (`p7:`)
**Goal.** Conference-wide departmental work, reports for the Union, and a shared announcements module.
**Home.** Conference-wide, department-specific statistics, for example Youth baptisms from retreats and Youth for Christ.
**My Reports.** The five latest submitted reports of the own department at the top. Filters: department (default own), year, month, quarter, status (submitted and not submitted). Results grouped by zone or station, then districts, then the district's submitted reports in paper view, or "not submitted" for the period. Choosing a zone also offers a zone summary that adds up its districts' reports, used by Women's Ministries (D36) and available to every department. A button to request a new form or a change (phase 5 flow). No access to per-member giving (D2).
**Union reports (D7).** The director compiles the department's district reports into the report the Union expects, and downloads it as PDF and Excel in the Union's layout. The Union has no login or view.
**Announcements.** Inbox, compose, sent list, the audiences from phase 1, edit, delete and hide.
**Acceptance.** Tests that a director sees only permitted reports, never per-member giving, that the Union report totals match the district reports, and that audiences reach the right users. Screenshots at both widths, light and dark. All suites pass.
**Ask first.** Q8, Q30 Union report formats.

### Phase 8: Officer screens, including Churches (`p8:`)
**Goal.** Conference oversight for President, Executive Secretary and Executive Treasurer.
**Home.** Conference-wide by default. Filters by zone, district, church, month, quarter and year redraw every chart. Cards for total membership, tithe collection and report submissions for the filters. No submissions list at the bottom.
**My Reports.** Top cards with each officer's routed reports (D21): `secretary_stats_q` to the Executive Secretary; `district_monthly` and the Monthly Report to the Office of the CUC President to the President; the Executive Treasurer's report from phase 11 (until then a card saying it is coming). Filters: department, year, quarter, month, status, zone, plus Export Excel. Results by zone, then districts, then the forms each district submitted. Officers may open per-member giving (D2), and each opening is audited. A button to request a new form or a change.
**Churches.** Browse zone, districts, churches. On a district: details, edit name and church type, see the heading pastor.
**Staff (D19).** A read-only list of staff with name, role, posting and contact, filterable by zone, district and role. No buttons to create, approve, edit or suspend anyone.
**Announcements.** Same module as phase 7.
**Acceptance.** Tests for routing, filters, export and church edits, including audit entries for edits and for giving views. Screenshots at both widths, light and dark. All suites pass.
**Ask first.** Q4.

### Phase 9: IT admin console (`p9:`)
**Goal.** The admin runs the platform, the CUC settings and the form builder, and does not read report content.
**Work.** A dashboard built around these duties, showing no report content:
- Accounts (D25 cascading dropdowns on every create and edit screen): create, activate, deactivate, suspend, reset passwords, recovery, roles and scope across districts, churches and departments, all users with last login and activity, security rules, registration approvals.
- Forms: the phase 5 builder, the request queue and versions.
- Postings (D31): the "Postings to fix" list and the transfer tool.
- Edit requests (D35): the queue of "Ask to edit" requests, with grant for a set time or refuse, showing no report content.
- Structure and reference data (D29): church and district types (D42), zones, station, districts, churches, departments, fund columns, currency, denominations, logos, letterheads and wording, with add, edit, move and retire, and a history of every change.
- Configuration: the phase 2 settings, reporting periods, deadlines from approved policies only, financial setup, report categories, languages, in-app notifications and reminders, system preferences.
- Security: suspicious logins, access logs, permissions, password and session policy, sign-in security per D46, investigations, threat monitoring.
- Backup and recovery: automated daily backups, success and failure monitoring, restore, retention, regular restore tests.
- Monitoring: availability, server and database performance, errors, storage, maintenance, updates, deployments, downtime.
- Audit: system-wide log of account, role, permission, configuration and form changes, logins and logouts, unusual activity, report actions, giving-data views.
- Support: login problems, failed submissions and uploads, offline sync problems, escalation, issue and fix records.
- Integrations: email, PDF and Excel generation, file storage, API connections. SMS is listed as future, not built (D14).
- Deployment: production and staging, releases, environment config, migrations, application errors, technical documentation.
- Rule: no access to report content or per-member giving except an authorized, audited technical intervention. The admin configures approved policy and does not set it.
**Acceptance.** Tests that the admin cannot read report content or giving outside an audited intervention, that every intervention is logged, and that officers and admins cannot sign in without the second step. Screenshots at both widths, light and dark. All suites pass.
**Ask first.** Q3, and which parts of backup, monitoring and deployment already exist and which tools the owner uses.

### Phase 10: System owner portal (`p10:`)
**Goal.** The system owners see everything they need to keep the platform healthy, find bugs and fix them, without touching church data.
**Work.** A separate, strongly protected area per D48, with:
- **Health at a glance.** Up or down, response times, error rate, server CPU, memory and disk, database size and slow queries, storage use, queue length, failed jobs, scheduled tasks (reminders, roll-ups, backups) with their last run and result.
- **Logs.** Application and error logs with search and filters by time, level, user, screen and request; API request log (method, route, status, time taken, user, app version), with personal data and report figures masked.
- **Mobile app health.** Crash and error reports from Android and iOS (hosted service per D49), linked from the portal, app versions in use and how many users are on each, devices with stuck offline queues or failed syncs, failed uploads and submissions with their error.
- **Audit and security.** The full audit log, sign-ins and failed sign-ins, locked accounts, suspicious activity, every audited intervention and every view of per-member giving.
- **Platform information.** Running versions (PHP, Laravel, Expo SDK, app build, database), migration status, environment settings with secrets hidden, queue and cache drivers, mail, PDF and Excel services status, release and deployment history.
- **Backups.** Every backup with size, result and last restore test.
- **Support tools.** Look up a user's account status, devices, app version, last sync and recent errors to help them; retry a failed job; put the app in maintenance mode with a message; force users to update when an old app version is broken. Signing in as a user is not allowed unless Q33 says so.
- **IT admin accounts.** Create, suspend and reset IT admin accounts (answers the second half of Q2 if the owner agrees).
- **Alerts.** Email to the system owners when the site is down, errors spike, a backup fails or the disk is nearly full.
- **Rule.** The portal shows no report content and no per-member giving. Technical data that could identify a person is masked.
**Acceptance.** Tests that only system owners can reach the portal, that every action in it is audited, that masked fields never leak personal data or report figures, and that alerts fire. Screenshots at 1440 px and 390 px, light and dark. All suites pass.
**Ask first.** The owner account names (D48), Q33 signing in as a user, and which alerts go to whom.

### Phase 11: Church treasurer weekly flow and roll-ups (`p11:`)
**Goal.** The church treasurer's weekly entry becomes the single source of tithe and offerings on every report and dashboard.
**Work.**
- The church treasurer role, self-registration (D39), approved by the district pastor or associate (D37), with a "Treasurer approvals" list on their screens for their district's churches only.
- The weekly forms as definitions on the church-level subject, with the contents the owner gives after working with the Executive Treasurer (D1). Every member's giving by name with its details, as on the paper cash book, picked from the church's givers list (D32). A cash declaration per Sabbath.
- A photo of the bank deposit slip attached to the weekly report (D13).
- Sign-off by the treasurer and the district pastor (D3).
- Cross-checks (D13): the cash declaration total equals the cash book total for the same Sabbath; receipt numbers run in sequence with no gaps or repeats; a figure far from the church's usual range shows a warning that must be acknowledged.
- Friday and Saturday in-app reminders.
- Roll-ups from weekly to monthly, quarterly and annual, which fill the tithe and offering figures in the monthly tithe register, the president's monthly grid, the stewardship quarterly report and every dashboard, so nobody retypes them.
- Per-member giving visible only per D2. Privacy defaults per D47 (provisional).
- The Executive Treasurer's workspace (D39): read-only copies of every church's weekly reports and the analysis, reconciliation, exceptions, statements and export tools listed there.
- No payments or mobile money transactions (D12).
- **Church auditor role (D51).** Auditors are assigned churches or districts by the IT admin or the Executive Treasurer. For those churches they get read-only access to the cash book, cash declarations, deposit slip photos, givers' entries and the full change history. An exceptions list flags missing receipt numbers, duplicates, declaration totals that differ from the cash book, missing deposit slips, late banking and unusual amounts. Auditors never edit records: they raise findings and proposed corrections on a record; the treasurer accepts or disputes each one and the district pastor confirms; an accepted correction is applied under the same reference as an audit adjustment, with the auditor, reason and old and new values kept. When an audit is complete the auditor marks the period "Audited", which shows on the report and its PDF, and downloads an audit report. A visit list ranks churches by number of exceptions, so physical visits go where they are needed.
**Acceptance.** Tests that weekly entries roll up exactly, with `DECIMAL(20,4)` sums and currency, into monthly, quarterly and annual figures; that the cross-checks fire; that a report is final only after both confirmations; that the downstream forms are prefilled from the roll-ups; and that only D2 roles see names. Screenshots at both widths, light and dark. All suites pass.
**Ask first.** The weekly form contents (D1), Q20 fund columns and the 50% rule, Q6 details, Q29, Q36, Q15.

## Open questions (ask before the phase that needs them, at most four at a time, record in `DECISIONS.md`)

Questions answered on 21 December 2026 are recorded as D1 to D14 and are not asked again.

1. Answered by D36: the district pastor fills the women's ministries form; the department sees zone summaries.
2. Answered by D37: system owners approve IT admins; district pastors and associates approve their churches' treasurers; the IT admin approves everyone else.
3. What does an authorized, audited technical intervention on report data look like, and who authorizes it?
4. Routing to the President and Executive Secretary is decided (D21). The Executive Treasurer's report is defined in phase 11. Which department, if any, owns `church_monthly`, and who receives it?
5. Answered by D38: the station is a zone of type "station"; the station director is a zone leader posted there, chosen at registration.
6. Church treasurer: one per church, or can a church have more than one (for example an assistant)? (Registration, approval, screens and the Executive Treasurer's copy are decided by D37 and D39.)
7. Answered by D40: there is one "departmentals" audience; no field departmentals.
8. Mostly answered by D41. Confirm the agent's proposed Home statistics for each department's existing forms.
9. Answered by D34: reminders are daily by default, and the IT admin can change it.
10. Answered by D42: start from the types in code and on the papers; the IT admin manages the list.
11. What else belongs in the officer sidebar, for example Announcements?
12. Confirm the Quarterly marker logic and showing monthly forms in the last month of the quarter.
13. Answered by D38: the station appears in the same list as the zones, labelled as a station.
14. Mimic OpenMRS styling, or adopt the Carbon library?
15. Is annual a roll-up only, or a real form?
16. Associate pastors stay as a role (D24); the `associate` versus `associate_pastor` fix only makes the stored value consistent so associates work correctly (D25). Confirm the other fixes: the user guide's reopen claim, the misleading submit notification text and the missing forgot-password route.
20. (Phase 11, with the treasurer work.) What is the full list of CUC fund columns, and how does the 50% combined offering split work?
21. Answered by D43: the IT admin translates labels in the app.
23. Answered by D44: the agent decides page size and orientation per form and reports its choices.
27. Answered by D45.
28. Answered by D46. Confirm only the session times if the defaults prove impractical in use.
29. Personal giving data: D47 sets provisional defaults. The owner is getting legal advice; when it arrives, update D47 and the settings.
30. Which reports does each department submit to the Union, in what layout, and how often?
31. Answered by D48. Ask only for the names of the 2 or 3 owner accounts.
32. Answered by D49: a hosted service.
33. May a system owner or IT admin sign in as a user to reproduce a problem? If yes, with the user's consent, read-only, time-limited and audited?
34. Answered by D50.
35. Answered in D29: officers keep the right; the IT admin has it too.
36. Givers list (D32): which details are kept per giver (name, gender, age group as on the paper; phone?), who may correct or merge duplicate names, and what happens to a giver's history when they move to another church?
37. Answered by D51. Ask only who the auditors are when creating their accounts.
38. (Before launch, p9) App store rules: privacy policy text and an in-app "delete my account" request that closes the account but keeps church records as the law allows. Who writes the privacy policy?
39. (p0) Are the server, domain, Google Play and Apple developer accounts registered in CUC's name?
40. (p1) Pastor and associate editing the same draft offline: proposed rule is merge per field, and where both changed the same field, ask the person syncing which to keep. Confirm.
41. (p0) Starting data: import past years' figures, current givers lists and each church's opening balance from Excel at launch?
42. (p1) Acting roles: keep the existing delegations so someone can act for a pastor on leave?
43. (p6, p8) Targets: keep the existing targets and show progress against them on dashboards?
44. (p1) Who can waive a report, who marks reports received, and can departmentals return a report with comments?
45. (p11) Year-end closing: lock a year once it is audited?
46. (p4) Share a report's PDF through the phone's share button (WhatsApp and others)?
47. (p3) Use Expo's update service (free tier) for quick fixes without store review?
48. (p11) Other currencies on the cash declaration: who sets the exchange rate?
49. (p4) Quarterly membership check: last quarter plus baptisms and transfers in, minus transfers out and deaths, equals this quarter?
50. (p9) Launch plan: pilot zone, Luganda user guide, short videos, named support contact?
51. (Future) A church clerk role for membership records, after the treasurer?

## Never do

- Never guess, invent a field, a name or a default, or fill a gap with a common pattern. Never guess an unreadable cell on a paper scan.
- Never ask again a question that `DECISIONS.md` already answers.
- Never start a phase with unanswered questions for it.
- Never force-push, reset, rewrite history or discard other people's work.
- Never delete code without saying why in the phase report, and never delete a migration that has already run in production; add a new one instead.
- Never use a deprecated API or a pattern the official docs advise against.
- Never call a phase done without passing tests, `tsc`, lint, Vitest, the full screenshot set and the print previews.
- Never hard-code a form as a screen. Forms stay definitions.
- Never hard-code CUC specifics that belong in settings: names, levels, departments, roles, currency, funds, languages, letterheads.
- Never build screens for other fields, a Union view, SMS or WhatsApp sending, or mobile money (D6, D7, D11, D12, D14).
- Never make a payment or money transaction of any kind.
- Never change a published form version, and never delete a form that has reports. Retire it.
- Never let a preview or download differ in layout from the paper form, and never change what a form collects without the requesting department's approval.
- Never store money as float or without a currency.
- Never add a tenant table without `conference_id` and its global scope.
- Never hard-delete, except in `audit_logs` which is never deleted.
- Never change the brand colours or the light palette.
- Never put text on glass below WCAG AA contrast, never show glass in print or PDF, and never ship motion that ignores "reduce motion".
- Never install the Carbon library, or any library, without reporting its size and getting the owner's yes.
- Never let a phase make the app bigger or slower than the agreed targets without telling the owner.
- Never make a task depend on a live internet connection when it can be done offline.
- Never let the admin read report content or giving outside an audited intervention, or set reporting policy.
- Never give officers any user-management or admin action (D19). Their staff list is read-only.
- Never show report content or per-member giving in the system owner portal, and never log passwords, tokens or report figures.
- Never show one member's giving to anyone outside D2: the church treasurer, the district pastor and associates, the officers, and assigned church auditors.
- Never make a submitted report editable, except within the edit window or an admin-granted reopening for the pastor and associate (D26, D35) or through return and resubmission, always under the same reference.
- Never let officers or departmental directors edit a report.
- Never resolve a conflict between the spec, the papers and the code silently.
