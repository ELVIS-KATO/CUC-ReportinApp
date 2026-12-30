# The final finish: design

The owner answered the open questions on 30 December 2026 (D97–D102), and the Lead read the open points (L341, in `docs/p11/DESIGN.md`). D102 holds every change they need until the final finish, and D103 starts it: build the changes, review them, run the full system test (D85), fix what it finds, and prepare a test copy for the owner.

Branch `final/finish`, from `main` at f37af8e (every phase from 0 to 11).

## 1. What is built

The list is in `INTEGRATION_STATUS.md`, "The owner's answers of 30 December: changes for the final finish", items 1 to 10.

| Item | Who | Source |
|---|---|---|
| 1. The weekly report, answered and published | backend | D97, L341.1 |
| 2. The Executive Treasurer approves the "Audited" mark | backend, then app | D97 (P53), L341.7, L342.1 |
| 3. The register's totals per giver and per fund | backend (paper model), app (paper view) | D98 |
| 4. One fund, "Hope Channel TV Uganda" | backend | D100, L342.2 |
| 5. The offering figure, the combined half and the camp meeting year | backend | D99, L341.3, L341.4, L342.5 |
| 6. Retention keeps everything | backend | D101, L341.9, L342.6 |
| 7. System owners read report content | backend, then app | D101, L341.8, L342.3 |
| 8. PDF attachments from phones | app | D102 |
| 9. Checks: givers offered as the treasurer types, and the header filled in | app | D97 (P52, P55) |
| 10. The shared docs | Lead, with each engineer's "as built" | D102 |

## 2. Lead decisions (D89)

**L342. The final finish's build choices (30 December 2026).**
1. **The Executive Treasurer's approval of the "Audited" mark (L341.7).**
   - The auditor's mark locks the period as it does today (L313.3, L315.4), so the Executive Treasurer reviews a period that cannot move. The mark is "awaiting the Executive Treasurer" until she acts.
   - **Approving** makes the mark final. Nothing changes after that, as before.
   - **Returning** needs a reason. It lifts the mark and its lock, so the period is as it was just before the mark: weeks that were final stay final, and findings stay as they were. The auditor can mark again.
   - Each step is audited and sends a notice: to the Executive Treasurer when a period is marked, and to the auditor and the church's treasurers when it is approved or returned.
   - Prints and exports never show the approval's state (D53); the app shows it.
2. **One Hope Channel fund (D100).** The key `hope_channel` stays, labelled "Hope Channel TV Uganda". The key `hope_tv` is retired. Wherever it is stored or mapped (the fund setting, `monthly_financial`'s Hope TV field, the analysis #20, the roll-ups), it folds into `hope_channel`. A migration moves any stored value, and a conference that switched one of the two off keeps the other switched on.
3. **What system owners may read (D101, Q33).**
   - Every report's content, including members' giving by name, across the conference, **read-only**: no filling, editing, sign-off, return, audit step or approval.
   - Through the same report endpoints as the officers, under the D2 guard. Every opening of giving by name is audited, as for the other D2 roles (G1: no `ETag`, `Cache-Control: no-store`).
   - In the app (L341.8). The owner portal stays free of report content, and its no-content sweep stands. The IT admin's rule (D69) does not change.
   - The app lock applies to them, as it does to every role that holds `giving.view`.
4. **The weekly report's answers (D97).** `church_weekly` leaves `api/database/forms/proposed/` for `api/database/forms/` and is published by `FormSeeder`, with every `"proposal"` mark removed.
   - "B No." is removed.
   - Up to 5 church-named local columns: `treasury.local_columns_max` defaults to 5.
   - No row number in any print.
   - DATE, CHURCH and DISTRICT come from the report's subject and period. A treasurer posted to one church gets that church without choosing.
   - **The declaration's check:** Trust + Local = TOTAL CASH, the notes-and-coins table only, at the same severity L306.1 has today. The check that cash + foreign + cheques = TOTAL BANKINGS is removed. TOTAL BANKINGS is the amount deposited, as written, and checked against nothing.
5. **The offering figure (D99).** Where one "offering" figure is summed (the treasury dashboard figures, the roll-ups of L307, the church figures), it is every fund except `tithe`: trust offerings, combined funds, local funds and the church-named local columns.
6. **Retention (D101).** `privacy.retention` defaults to `giving_rows: {years: 5, action: keep}`. The years record the owner's "we count 5 years". While the action is `keep`, the monthly job removes nothing and says so in its report. The portal page shows "Kept: nothing is removed", and its confirm page explains that confirming changes nothing while the action is "keep". A conference that already stored a different value keeps it, but the seeded default changes.

**L343. The app's first round (58a82d4, 291ca29).**
1. **Phone uploads were broken, and are fixed.** In SDK 58 the global `fetch` on a phone is `expo/fetch`, which refuses React Native's `{uri, name, type}` form part. Report attachments, deposit slips, paper scans and announcement files all used it. `app/src/lib/filePart.ts` now reads the file from the device and sends a real file part, and a test runs Expo's own converter on both shapes. It was never tried on a device, so the full system test uploads a photo and a PDF from a new Android build (`expo-document-picker` has native code).
2. **One picker for PDFs and photos** (`features/files/pick.ts`, with the API's rules in `features/files/rules.ts`: JPEG, PNG or PDF, at most 5 MB). `expo-document-picker` 58.0.5 measured 112,870 bytes in 71 files, with no dependencies (D102). The logo stays images only.
3. **The app's small choices are accepted:**
   - Android's chooser shows at most three buttons, so with camera, library and PDF it has no Cancel button; Back or a tap outside cancels.
   - Characters `expo/fetch` would percent-encode become `_` in a phone file's name.
   - The app checks the type and size before sending, on the web too. The server still checks.
   - A file with no type counts as a PDF when its name ends in `.pdf`, and the server checks its content.
4. **The two checks of D97 pass by reading the code:** a giver entered on an earlier Sabbath is offered from the second letter typed (P52), and a treasurer of one church gets the date, church and district without choosing (P55). Both are run in the full system test.
5. **`npm audit --omit=dev` reports 11 findings (8 moderate, 3 high),** none from the new library. The full system test looks at each, and fixes any that a safe update closes.

**L344. The API's build choices are accepted (8ee4ed3, 987cae9, b39cfe2; B22 to B29 in API_CONTRACT.md, "Final finish").**
1. **B22 to B29 stand as written.** In short:
   - the proposal seeder stays, empty (B22);
   - the treasurers and pastors are told at the mark, because their weeks lock then (B23);
   - KAH is `kireka_hospital`, remitted (B24);
   - system owners read reports and the documents made from them, but not the workspace, the givers list, the audit routes or My Forms (B25);
   - a change of the retention action from keep to anonymise clears a confirmation (B26);
   - marks made before the migration wait for the Executive Treasurer (B27);
   - the Executive Treasurer may decide any awaiting mark of the conference, and a returned mark is kept as a soft-deleted record (B28);
   - the audit log still hides report notes from system owners (B29).
2. **On B28, no second person.** An auditor's mark is always someone else's act, and the owner asked for one approver (the Executive Treasurer, D97 Q8). No separation of duties is added.
3. **The register keeps its "#" column.** Paper #19 has a No. column; the no-row-number answer (P51) was asked about the weekly report only.
4. **No offering figure is added to the dashboard.** Any money figure may take the `except` source when the IT admin configures one; the forms' offering figures are filled from the weekly reports (L342.5).
5. **The reconciliation's `declaration` is the typed TOTAL BANKINGS** (the deposit), with `treasury.declaration_total` unchanged.
6. **The seeders forget remembered settings before they publish** (`FormSeeder`, `ConferenceSettingsSeeder`), so a rebuilt database never publishes a form expanded from stale fund settings. On a deploy, migrate and seed run as separate processes, so the deploy was never affected.
7. **The giver notice placeholder is corrected to match D101.** Nothing is removed, and the system owners are among those who see the giving. It stays marked "to be replaced by the conference's approved text", which the owner still owes. Stored values are left alone: no production database exists yet, and the dev databases are rebuilt from seed.
8. **The shots, e2e and demo databases** hold the proposal's `church_weekly` v1, so `FormSeeder` publishes a new version on them. The full system test rebuilds the shots databases from seed (L322.3); `cuc_v3_demo` is not touched.

**L345. The app's second round (6bd1d5e) and the decisions it needed.**
1. **The Executive Treasurer's queue** is a new "Audit marks" tab in the workspace, shown with `audit.periods.approve`. Each mark shows its state and, when it was returned, the reason. Approve and Return appear only where the mark's `can` allows them; Return asks for a reason. The `period_audit_awaiting` notice opens the tab. The Executive Treasurer's Home also shows a card, "n audit marks awaiting your approval", hidden at 0 (round 3).
2. **The church's treasurers read the return reason in the app.** The contract says "the reason is read in the app", but the second round showed it only to the auditor and the Executive Treasurer. The church's D2 readers already get `GET /audit/periods?church=`. They get a read-only "Audit marks" page for their church (round 3), opened from the `period_audit_approved` and `period_audit_returned` notices and from History.
3. **The system owner's Home stays the console (L250).** The officers' dashboard is a new page, `/overview`, in the owner's menu: Home, Dashboard, Reports, Union reports, Register, Analysis, Churches. The app decides by `reading_conference`, never by the role's name. My Forms, the givers list, the workspace and the audit screens stay closed to owners (B25).
4. **On Reports, an owner gets "All departments"** by default, with no "My office" and no routed cards: an owner holds no office.
5. **The reading conference's name** shows on the dashboard, the top bar and the profile. The console header is unchanged.
6. **The fill table and the phone cards still number the cash book's rows,** because findings name rows that way. The paper view, the PDF and the Excel follow `row_numbers: false` (P51); the fill screen is for entering, not the paper.
7. **Two GET routes become reading routes for owners:** `GET /directory/org` (the conference's tree, read by the dashboard filters, the Churches list, the Reports and union filters and the register and analysis pickers) and `GET /churches/{church}/local-funds` (a church's local column names). Neither holds giving. Without them an owner's filters were empty.
8. **The weekly report needed no screen change:** the fill form follows the definition, the draft already sends no `church_id` for a one-church treasurer, and the paper view draws the server's model. The register's TOTAL column and foot need nothing either, because DocView already draws `head`, `rows`, `foot` and `align`.
9. **The three new notices need no app label:** their titles and texts come from the server.

**L346. The app's third round (48eea67), and one church choice for a treasurer of several churches.**
1. **The church's read-only "Audit marks" page** is `/treasury/audit-marks`. It shows each mark's state and approval, and for a returned mark who returned it, when and why. It has no buttons, whatever `can` says. It is open to the givers list's readers (the treasurers, assistants, pastors and officers) and closed to the IT admin and system owners. The server decides per church. It is reached from History and from the approved and returned notices: the church's audit screen sends anyone who is not the church's auditor on to it.
2. **The Executive Treasurer's Home card** reads `meta.total` only with `audit.periods.approve`, is hidden at 0, and opens the workspace's Audit marks tab.
3. **The developer gallery's sample declaration** types TOTAL BANKINGS and compares TOTAL CASH (notes and coins) with Trust + Local, as D97 says.
4. **A treasurer posted to two or more churches could not start a week.** Found in round 3, and older than the final finish: Home, Givers and History took the first posting, and "This Sabbath" sent no `church_id`, so the server answered `422 church_required`.
   - **Decision:** one current church for the whole treasurer flow (Home, This Sabbath, Givers, History, Audit marks), chosen on Treasurer Home and named in each treasurer screen's header.
   - It is shown only with two or more postings. A one-church treasurer sees nothing new, and their draft still sends no `church_id` (P55).
   - The choice is remembered on the device for each user, and falls back to the first posting when the remembered church is no longer theirs.
   - Built in round 4.
5. **The project has no component renderer in Vitest.** The card's gate and the page's read-only panels are checked by reading the source; the church choice and the notice redirect are tested as logic. The full system test views them on screen: the marks page as a treasurer, a returned notice tapped, and the Executive Treasurer's card.
6. **The server's part (c13d6ae, API_CONTRACT.md Final finish §8).**
   - `GET /my/forms` gives one item per posted church to a treasurer or assistant of two or more churches, for a church-level treasury form. `reports_due` counts them all.
   - Every church subject carries `subject.name`.
   - `GET /submissions` takes `church=`, refused with `403 church_outside_scope` outside the caller's reach.
   - Access by district, zone or conference never fans out.
   - Accepted with it:
     - a retired church still posted shows its started reports, as for a treasurer of one church (L83);
     - the scope check uses the church's current district;
     - `grouped=1` ignores `church`.
7. **The app's choices in round 4 (508777e) are accepted:**
   - the remembered church is only an id, so it survives sign-out, and is removed when the account is wiped;
   - a notice for another of the treasurer's churches makes it current;
   - My Forms is not narrowed to the current church, but its cards name the church for a user with two or more church postings (round 5).
8. **A stale test fixed:** `Phase9SecondStepTest` expected the second-step roles without `church_auditor`. That role holds `giving.view` since phase 11, so by L238.2 it needs the second step. The code was right; the test also failed on main.

**L347. The API review's findings, decided (review of 8ee4ed3, 987cae9 and b39cfe2).**
1. **F1 (medium, fixed):**
   - The problem: on the reading routes, a system owner lost the maintenance exemption (L274.3). `SecondStep::roleNames` took the team from `conference_id`, which now answers the reading conference, so every reading route answered `503 maintenance` to an owner.
   - The fix: team and "global account" checks use `teamId()` or the stored attribute, never the reading conference. The accessor says so in a comment, and the other checks on the reading path are swept.
2. **F2 (fixed): a system owner account now counts as one that reads content** (`AccountControl::readsContent`). Since D101 owners read giving by name, so the safeguards of L283.3 apply to them: creating an owner account, or resetting its password or second step, shows on the officers' account-changes feed, and the other owners are told.
3. **F3 (fixed):** `GET /me/summary` no longer shows a system owner the "reports received" tile, which was always 0. The owner's Home is the console (L250); the route stays off the reading list.
4. **F4 (fixed):** `period_audit_awaiting` goes to the conference's holders of `audit.periods.approve`, as the contract says, so a grant made elsewhere is followed.
5. **F5 (fixed):** a returned mark also tells the district's pastors and associates, who were told at the mark (B23), because their weeks' lock lifts. An approval tells no one new.
6. **F6 (fixed):** deciding a mark of a purged church reads the church with its trashed rows, so it answers rather than failing.
7. **F7 (fixed):** the unused `User::readsAsOwner()` is removed.
8. **F8 (left as it is):** migration `300003` renames only the English label of `hope_channel`. No Luganda fund label is seeded, and a label the IT admin typed is theirs to keep.
9. **F9 (fixed):** a test proves the published `church_weekly` fits its pages: the A4 landscape cash book with five local columns, and the portrait declaration (P45, D44).

**L348. The app review's findings, fixed (a6caeb8).**
1. **The phone's "continue" button keeps its church.** It opens the urgent item's own church (`&church=`), and the fill screen uses that church only when it is one of the user's. Before, a two-church treasurer's overdue week for one church opened the other's.
2. **The real-API e2e no longer reads a calculated TOTAL BANKINGS** (D97 P58): the slip amount is a literal, and the new mark is checked `awaiting`.
3. **A refused camera** is reported in the user's language, and never as "server unavailable".
4. **Sizes are checked before sending:** a file's size is measured when the picker gives none and after a photo is compressed, and a photo is never enlarged. This is not yet tried on a phone.
5. **The audit queue:**
   - A decision's error stays at the queue, so a mark that someone else decided first says why it left the list.
   - Return keeps the typed reason until it succeeds.
   - An emptied later page steps back.
   - A decision refreshes the reports lists and the workspace's weekly list.
6. **A reader of a returned report only reads** (G1). Editing follows the server's `can.fill` (Final finish §9) when it is sent. Without it, editing follows the report's subject against the person's own postings, so an officer, pastor or system owner opening another's returned report gets the read view. My Forms answers no-access to a system owner.
   - Accepted with it: if a non-filler still has queued changes on the device, the fill screen stays open read-only so they can be discarded.
   - Accepted with it: until `can.fill` is sent, a holder of the `delegated_user` role counts as a filler except for treasury reports, because `/me` does not carry a delegation's scope.
7. **The developer gallery** shows no "B No." and no number columns, and shows the cash difference as a warning (L306).
8. **The nits:**
   - `filePart.ts` explains its reliance on the converter's `bytes()` branch;
   - the logo upload is web only, and the phone says so;
   - the auditor's church screen asks the server only when it may open.

**L349. The owner's test copy (D104), the treasury demo data and fill rights.**
1. **The test copy** is the scratch database `cuc_v3_e2e_owner`. It was built with DatabaseSeeder, then ChurchRegisterSeeder, then DemoDataSeeder (its last step, announcements and applicants, added separately after a time limit cut it off), then `TreasuryDemoSeeder` (9b11d0e).
   - The API runs on `localhost:8040` and the web app on `localhost:8140`, on this computer only.
   - Every account that must use the second step is enrolled with one key made for this copy and given to the owner. It is not the e2e suite's public key, and it is written nowhere in the repository.
   - `cuc_v3` and `cuc_v3_demo` are not touched. One read-only check by the backend ran against `cuc_v3` by mistake: SELECTs only, and it failed on its first treasury query. Nothing was written.
2. **`TreasuryDemoSeeder`** makes its data through the system's own services, each step on its own date. It refuses production, `DB_URL`, any name outside the scratch rule, a clock before its last step, and a second run.
   - **Accepted with it:** `treasurer.two@cuc.org` holds the assistant seat at both of its churches, because each church already has a treasurer. The auditor's assignment runs from October 2026 to January 2027. Slips are written as the upload route writes them.
3. **`can.fill`** (db77b78, Final finish §9) is sent on a report, on the list rows and on My Forms items. It follows the same rule as the save, and the app gates editing on it (L348.6).
4. **The cash book does not fit one A4 landscape page at 8 pt** with all the funds switched on: 19 funds and local columns plus the receipt total, 21 money columns. It needs about 402 to 434 mm against 269 mm. Today's print keeps inside the page only by breaking names and figures in pieces.
   - A two-part print fits at 8 pt: part 1 holds the receipt total and the 9 trust funds; part 2 holds the combined funds, camp meeting expense, local offering, the 5 local columns and Combined LCB. Names and receipt numbers repeat on both parts. It takes about one more page per 20 givers.
   - This is the owner's choice (D9, D97 Q1), asked while the owner looks at the test copy.

**L350. The two-part cash book (D105, 652a10b).**
1. **Built as the backend proposed** (API_CONTRACT.md Final finish §10; B30 to B32 accepted):
   - part 2 leaves out the receipt total, since it fits only with 0.4 mm to spare (B30);
   - the parts repeat the name, with its gender, and the receipt number; the week's date is in the header (B31);
   - a giver column gets its 30 mm in every print, not only in the parts (B32).
   The key is documented in `docs/form-definition-v2.md` section 8.8.
2. **The test copy shows it.** `church_weekly` v2 was published on `cuc_v3_e2e_owner`, and that copy's 19 weekly reports (demo data only) were moved from v1 to v2 so the owner sees the two parts. This goes against D45 and is allowed only on a scratch database for a demonstration: the two versions differ only in `print_parts`. A real database keeps each report on its own version.
3. **Open for the app (next session):**
   - the TypeScript validator (`app/src/features/forms/validate.ts`) and the form builder learn `print_parts` and `invalid_print_parts`, so the builder keeps the key;
   - `tests/definition-vectors.json` gains its cases at the same time;
   - the new API words `cuc.print.parts.*` join the Luganda list.
