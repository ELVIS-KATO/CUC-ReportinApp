# Integration status

What is done, in progress and open. Every agent updates this at the end of its work. Newest first.

## Branch `final/full-run` (the combined branch, 30 December 2026): phase 10 merged with phase 11

- **What it holds:** `main` (phases 0 to 9 and phase 11, merged by D96), D96, and phase 10 (`p10/owner-portal`, f1ee10f) merged in. Its pull request supersedes phase 10's #68, #72, #74, #77 and #78.
- **The merge (L339):** 18 files were changed by both phases. Both sides are kept in each; the choices are in `docs/p11/DESIGN.md` L339.
- **L340 built (the review of the combined branch):**
  - `security:scan`'s `giving_churches` rule now counts `giving.view` and `givers.view`, and takes the church from `meta.church_id` or from a `church` subject. Phase 11's register, rights export and givers list now count. No other phase 10 reader had the gap: the portal's audit page already used the `giving_views` category.
  - `Phase9ConfigTest` now expects the combined group order.
  - The IT admin's no-content sweep runs again, with a sentinel giver. It found no leak. It also needed a recent scheduler tick, because phase 10's `/health` answers 503 without one, and no rate limit on its requests, because phase 11's files made `throttle:compiled-files` answer 429 before those routes were checked.
  - The owner portal has a `/retention` page. It confirms or withdraws through the same service as `POST /admin/privacy/retention-confirmed`, now `Retention::confirm`.
  - L340.6: each confirmation and withdrawal is behind a confirm page (`/retention/confirm`), which says what a run removes and from which year. It shows no counts: only a full run of the retention job counts rows, too heavy for a page and unsafe on a confirmed conference.
  - L340.7: the route sweeps that send a request to every route run without the request throttle and fail on any 429: the IT admin's no-content sweep, the portal's no-content sweep and the second-step sweep (`Phase9ReviewFixesTest`). No other test walks the route table. The G1 giving tests call named routes and assert exact statuses, so a 429 already fails them. None of the sweeps found a fault.
  - L340.8 (the re-check):
    - The confirm page names the date of the next run and the year that run removes, worked out at the run's time. Opened in December, it had named one year fewer than the January run removes. The schedule and the page read the run's day and time from `Retention::RUN_DAY` and `RUN_TIME`.
    - The IT admin's sweep calls the register and the analysis with a church, a period and a district, and expects `403`. Without them, validation answered `422` before the giving check.
    - The givers search limit has a `429` test.
    - The note's hint asks why, and where it was decided, not who.
- **Checks (D94, targeted):** listed in the pull request. The full system test (D85) runs on this branch when the owner says so.

### The owner's answers of 30 December: changes for the final finish (D97–D102, L341)
The owner answered the open questions. On the owner's word (D102), the changes below are built in the final finish (branch `final/finish`, design `docs/final/DESIGN.md`, L342 to L344), before the full system test.

**Progress (30 December 2026, evening):**
- **The API: built** (8ee4ed3 the contract, 987cae9 the schema and roles, b39cfe2 the API). It covers items 1 to 7, with the backend's choices B22 to B29 accepted (L344).
  - Targeted Pest runs passed: the last, 15 files, 152 tests with 2,842 assertions. `FinalFinishTest` has 8 tests. `composer audit` is clean.
- **The app: round 1 built** (58a82d4, 291ca29: item 8, the phone upload fix, and the checks of item 9; L343). Round 2 is being built: items 2 and 7 on screen, and the weekly definition's new path in two tests.
- **Built since:**
  - the app's rounds 2 to 5: the approval screens, the owners' reading screens, the treasurer's marks page, and one church choice for a treasurer of several churches (L345, L346);
  - the server's part of L346;
  - both independent reviews and their fixes (L347, L348);
  - `can.fill` and the treasury demo seeder (L349).
- **Now (D104):** the owner looks at the system as each user on the test copy (`cuc_v3_e2e_owner`; the web app on `localhost:8140`, the API on `localhost:8040`). The adjustments the owner asks for are built.
- **The cash book prints in two parts on A4 landscape** (D105, L350, 652a10b), when the funds switched on do not fit one table.
- **Open for the next session:** the app's validator and the form builder learn `print_parts`, with the shared vectors (L350.3). Then the owner's adjustments from the test copy, the full system test (D85) and the final PR.

The list:
1. **The weekly report (`church_weekly`, D97):**
   - "B No." is removed (L341.1).
   - `treasury.local_columns_max` defaults to 5.
   - No row number is printed.
   - DATE, CHURCH and DISTRICT fill from the signed-in treasurer's church.
   - **The declaration's check:** Trust + Local = TOTAL CASH (notes and coins only). The second check of L306 (cash + foreign + cheques = bankings) is removed, and TOTAL BANKINGS is the deposit, as written.
   - The `"proposal"` marks are dropped, and the definition moves to `api/database/forms/` and is published (D1 answered).
2. **The "Audited" mark is approved by the Executive Treasurer (L341.7):**
   - the new step, with the "awaiting the Executive Treasurer" state, the return with a reason, the audit rows and the notices;
   - in the API, the Executive Treasurer's workspace and the auditor's screen.
3. **The register (#19, D98):** a total column for each giver, and a total row for each fund at the bottom. Its headers read "CHURCH/COMPANY" and "Member's Name".
4. **The funds (D100):** one fund, "Hope Channel TV Uganda", in place of `hope_channel` and `hope_tv`. Check first for any data that uses either key.
5. **The money terms (D99, L341.3, L341.4):**
   - one "offering" figure means all giving except tithe, wherever it is summed (treasury dashboard figures, the roll-ups of L307, the church figures);
   - `monthly_financial`'s "Combined offering" is the remitted half;
   - camp meeting totals use the calendar year.
6. **Retention keeps everything (D101, L341.9):**
   - the default action is "keep", and the monthly job removes nothing;
   - the portal page shows "kept";
   - the notice placeholder stays until the owner's text arrives.
7. **System owners read report content (D101, L341.8):**
   - in the app's report screens, under the D2 guard and the giving audit;
   - `RBAC_MATRIX.md`, the access grants and their tests are updated;
   - the IT admin's rule (D69) and the portal's no-content sweep stay as they are.
8. **PDF attachments from phones (D102):** add `expo-document-picker` 58.0.5, with its size checked again at install.
9. **To check, not to change:**
   - a giver entered on an earlier Sabbath is offered as the treasurer types (P52);
   - the header fills from the treasurer's church (P55).
10. **Docs:** `docs/p11/DESIGN.md` section 3, `API_CONTRACT.md`, `DATABASE_SCHEMA.md`, `RBAC_MATRIX.md` and the help pages are updated to the answers.

**Still open for the owner:** the giver notice text, the Luganda review (`docs/luganda-review.md`), and the setup items: hosting passwords, the backup key pair, alert emails, the owner subdomain and accounts, Sentry, uptime, the privacy notice, the help contact, the launch plan, the production MariaDB version and an Android test build.

## Branch `p11/treasury` (phase 11, in PRs #67, #69, #71, #75, #76, #79–#92 and the final part): the church treasurer's weekly report, givers, roll-ups, the Executive Treasurer's workspace and church auditors — ready for review

### Done (Lead decisions L300–L338 in `docs/p11/DESIGN.md` section 2; `API_CONTRACT.md` "Phase 11", as built)
The goal: the church treasurer's weekly entry becomes the single source of tithe and offerings on every report and dashboard.

#### The weekly report is a proposal until the owner answers (L300, D1)
- **Where it lives:** `church_weekly` is written from the cash book (#17) and the cash declaration (#18) as INVENTORY reads them. Every open P-question (P45–P68) is marked in the definition as `"proposal": "Pnn"`.
- **It is not live:**
  - it lives in `api/database/forms/proposed/`;
  - `FormSeeder` does not publish it;
  - `ProposedFormsSeeder` loads it into test and screenshot databases only, and refuses production and live database names.
- **Everything else is built for real** and does not depend on the open cells. Publishing the weekly report is one step once the owner and the Executive Treasurer have answered section 3 of the design.

#### The weekly report (L302, L304, L305, L306, L311, L312)
- **The form:** one per church per Sabbath, in four parts: the cash book, the statements, the cash declaration and the deposit slips.
  - The cash book has a giver column (name and gender, D93) and a column for every active fund, each switchable by the IT admin (D91), plus up to 4 church-defined local funds.
  - Combined offerings are split by D92: half kept, half sent. The split rounds to whole shillings, the halves add up, and the per-fund lines are shared out so they add up to the paper's line (L319.4, L321).
- **Sign-off (D3, D63):** the treasurer sends, and a sent week is locked. The pastor confirms only once a deposit slip is attached, and the Executive Treasurer's office records the Official Use receipt. Slips are kept with the report, never on the paper (L316.1.3).
- **Cross-checks (D13):** declaration against cash book, the receipt sequence, the usual range, and the statement balance. Each is a warning acknowledged with a note, and each appears on the exceptions list.
- **Other currencies:** the declaration records foreign money in its own currency and the UGX amount the bank credited (L312).
- **The treasurer's screens:** Home, This Sabbath, Declaration, Givers and History, from the phase 3 samples. On a sent week, the Declaration tab shows the declaration alone (L316.2.3).

#### Givers (L303, D2, D47, D93)
- **The list:** a church's givers list with the D47 notice and consent. A type-ahead warns about similar names. The treasurer proposes a merge and the pastor confirms it; history stays with the church.
- **Rights:** access and correction requests are logged. Retention settings strip names, but only after a system owner confirms (L303.6, L315.5.3).
- **Audit:**
  - every read that shows giving by name writes `giving.view`, as D2 requires;
  - merge proposals show names and no amounts, so reading them is audited as `givers.view` (L317.2);
  - giving answers are `no-store`.

#### Roll-ups (L307, L314, L316.3.1, L319.3)
- **What rolls up:** final weekly totals fill the monthly, quarterly and annual forms and the dashboards, from each church's `treasury_live_from` date.
- **The four shared forms** get new versions with a roll-up key only on the fields whose paper label names exactly one fund: `church_tithe_q`, `stewardship_q`, `church_monthly` and `monthly_financial`. Their printed papers are pixel-identical before and after. A filled figure is locked, and the form says "n of m Sabbaths confirmed".
- **On district reports:** the "Church by church" list says when a church's figures come from its weekly reports.
- **Section routing:** roll-ups follow it, so a viewer gets no figures from a section they are not routed.

#### Derived reports and the Executive Treasurer's workspace (L308, L309)
- **The register (#19) and the Sabbath collections analysis (#20)** are generated from the weekly data, with PDF and Excel. The analysis title takes the conference's short name from settings.
  - The district pastor reaches the analysis by a button (L316.5).
  - The real check matched the analysis with the confirmed weekly reports: October 351,000; November 1,509,300; December 807,300.
- **The workspace (D39):** ledgers, trust and local, remittances, reconciliation, exceptions, trends, statements, exports and targets. It is read-only for her office. Excel files hold numbers with the paper's page setup (L315.5.11).

#### Church auditors (L310, D51)
- **Findings name rows by id (L336.8, L337.7):**
  - the auditor's screen sends the row's id and the value it saw, so a correction lands on the right giver even when the report was edited after the screen loaded;
  - a changed cell refuses the raise;
  - if the row is gone, the pastor's confirm closes the finding as not applied, and the auditor is told why (L336.9).
- **Assignments:** the auditor role is assigned per church for a period. An assignment made by the IT admin waits for the Executive Treasurer.
  - Ending one only shortens it (L315.1).
  - One that has not started can be cancelled, so the auditor never sees giving (L319.5).
- **Findings and the mark:**
  - findings with corrections are answered and confirmed;
  - "Audited" marks a period, and is refused while a finding is open or a week is sent but not final;
  - nothing then changes the period: no return, sign-off, draft, save, send, edit or edit request (L315.4, L319.1);
  - a report says itself when it is closed (L322.2).
- **The audit report:** it is a PDF. It writes `giving.view` when it prints corrections to giving (L319.8).

#### Giving and the device (L318, L320, L220.4)
- **The treasurer's own drafts** are saved on the phone for offline entry. The read that saves them asks with `?for=offline` and is audited as "stored for offline", and it counts as no opening (L320.3).
- **Every other read of a report with giving** is held in memory only. A sweep at start and at each sign-in removes any copy that breaks the rule.

#### The formula language (L322)
- `countdistinct` counts a record, such as a giver, as one entry, so "Total No. of Participants" counts givers.
- The rule is in `docs/formula-spec.md`, with three new shared vectors.

#### Tables in the form engine (L324–L338)
The real checks on the cash book found faults in how every form's tables are saved and calculated. They are fixed for every form, not only the weekly report.
- **Saved rows come back:** a saved repeating table opens with its rows (L324).
- **A row reads its own row:** a row's calculation reads only its own cells for its table's columns, and form fields for other names (L325). Before, a row could add up other rows' values, and a 41,001 total stored as 83,003. One draft in the screenshot database was recounted. No live data exists yet, so nothing else was.
- **Order does not matter:** calculations repeat until nothing changes, so a total placed before its table still reads the finished rows (L326.3, L330.6).
- **Removing rows:** a cleared middle row is removed and the rest close up, without overwriting the next row (L327.2). Only repeating tables are read as lists (L327.1).
- **A plain name never reads a table** (L329, L333), and the app reads other sections as the server does on every form (L331).
- **Every row of a repeating table has an id (L335, L336).** A migration gives one to every row stored before. A save names the row by its id, not by its place. The treasurer and the assistant treasurer can type in different rows at once, online or from a phone that was offline, and neither touches the other's rows. A row someone else removed is shown as a conflict, with "Restore my row" or "Leave it removed".
- **After a save the app works from facts (L334, L335):** what it sent, the rows the server dropped, and each row's id.
  - A value unchanged since it was sent is settled.
  - A draft stores text as typed, and the app sends only complete dates and whole numbers, so nothing the user is typing is replaced.
  - A conflict waits for the user's choice, and is never sent first.
  - So a report never saves itself in a loop, and no row is doubled, lost or moved onto another giver's row.
  - A blank row just added stays on the screen and is sent once typed in (L332.1, L335.3).
- **The district block** is recalculated as the pastor types, as on the server (L332.2).
- **Shared vectors:** `tests/row-calc-vectors.json` holds the cases, and both the API and the app run them (L325, L330).

#### Data
- 7 migrations, `2026_12_30_200001` to `200007`: the givers tables, church local funds, treasury columns, `treasury_week_totals`, the audit tables, the phase 11 roles and permissions, and the seeded fund columns.
- Two data migrations, `200008` and `200009`: the first gives every stored repeating row an id (L336), and the second turns audit findings' row paths into ids where it can be sure of the row (L336.8, L337.7, L338). They change only the shape the data is kept in, never a figure, version or timestamp, and they write a record only if it has not changed since they read it. On a live site they run in maintenance mode (`docs/deployment.md` §5).
- `200010` adds the reason a finding closed without a change (L336.9).
- No library was added.

### Tests (D85, D94: what phase 11 changed)
- **Engineers, API:**
  - **L313:**
    - run 8: 59 passed, 2 failed (a validator fault, fixed);
    - run 9: 223 passed, 1 failed (a fault in the test itself, fixed and re-run: 1 of 1).
  - **The paper revision:** 14 of 14, and settings 34 of 34.
  - **The review fixes (L315, L316.1):**
    - run 10: 122 passed, 2 failed (6089 assertions). Both were in the new file and both were fixed: the treasury Excel files printed one row off, and an expectation was wrong.
    - the new file's 13 cases all passed across runs 11 and 12;
    - the other Excel tests: 2 of 2;
    - the paper tests that read calculated money: 40 of 40.
  - **L318:** 14 of 14. **L320.3:** 2 of 2.
  - **L319:** 108 passed, 1 failed (6205 assertions). The failure was an older expectation of a new field; corrected, it passes.
  - **L321:** 35 of 35. **L322:** 90 of 90, with the formula vectors.
  - **L325 to L328:**
    - the row vectors and the saving cases: 10 of 10;
    - the weekly, review, row-status, totals, formula, paper, scope and visibility files: 181 of 181 (5,629 assertions);
    - the fixture, once corrected: 5 of 5.
  - **L330:**
    - the row vectors, the saving cases, the scope file and the draft-move file: 49 passed and 1 failed. The failure was in the row-vector runner, which did not yet read the fixture's `absent`;
    - fixed, the row vectors pass 8 of 8.
  - **L332:** the draft-move file and the L322 file, with a new case for a version move that renumbers rows: 14 of 14 (191 assertions).
  - **L333:** the two new cases failed before the fix (the save threw on an empty declaration), then the L322 and row-vector files passed 19 of 19 (212 assertions).
  - **L334:** the L322 file and the file that asserts the save answer's shape, with `dropped_rows` checked exactly for a cleared middle row, a trailing blank row, a block's table, a version move, a roll-up form and the 409: 49 of 49 (499 assertions).
  - **L335:**
    - the L322, paper, paging, scope, draft-move, save-shape, weekly, review and structure files: 183 passed and 1 failed (7,006 assertions). The failure was in a new print case, which looked for the text `_row` that the paper's own key `header_rows` contains;
    - corrected, it passes. Its cases include ids kept and given, a co-editor's removal, the removed-row 409 from another user and from the same treasurer's other device, "Restore my row", two people editing different rows at once, text kept in a draft and trimmed when sent, and no id on any paper, PDF or Excel sheet.
    - the real test found that Laravel's TrimStrings middleware still trimmed draft text. It is now skipped for the draft save only. Two cases through HTTP show the text kept and then trimmed when sent: the L322 file passed 24 of 24, and its first new case failed with the skip forced off.
  - **L336:** the migration that names every stored row, with the L322 and paper model files: 33 of 33 (4,680 assertions). After a change to its guard, the migration case passed again, 1 of 1. On the screenshot database it named 160 of 172 rows. No figure, version, revision or audit row changed, and a second run changes nothing.
  - **L336.8, findings by id:** the workspace, weekly, L322, review and marking files: 68 passed and 1 failed (1,164 assertions). The failure was in a new case, which counted the cash book's `_totals` as a row; corrected, it passes. A correction raised before an earlier row was removed lands on the right giver.
  - **L336.9:** the workspace and marking files: 14 passed and 1 failed (448 assertions). The new mark case had used November, which had not ended on the tests' day; moved to October, it passes. A finding whose row is gone closes as not applied, and the period can then be marked audited. The same work fixed three audit notices that showed a literal ":reference" and ":name".
  - **L337.7:** the workspace file: 10 of 10 (364 assertions). A raise from a screen loaded before an edit is refused as stale, and the findings migration leaves by place what it cannot be sure of.
  - Pint and `composer audit` are clean throughout.
- **Engineers, app:**
  - **The third pass:** Vitest 155 of 155, mock e2e 33 of 33.
  - **L316:** `p11-l316` (8 tests), `p11-pass2`, `p11-treasury`, `i18n-parity`, `p8-admin-access` and `no-fixed-colours` pass, with the new mock shots.
  - **L317:** 47 + 72 passed.
  - **L318 and L320:** 233 passed over 16 files. **L319:** 105 more. Then 26 after the last change.
  - **L322:** 256 passed, with the formula and definition vectors.
  - **L324 to L330:** the whole Vitest suite, run after each change: 1,462, then 1,471, 1,472 and 1,474 passed.
  - **L331 and L332:** the whole Vitest suite, 105 files: 1,482 passed, with the new cases in `tests/p11-l331.test.ts`.
  - **L334:** the whole Vitest suite: 1,490 passed. The new cases cover a row typed or cleared during a save, the stewardship report in both scopes, `''` and a trailing space, the 409, the poll and the L333 cases.
  - **L335:** the whole Vitest suite, 106 files: 1,509 passed. The new cases are in `tests/p11-l335.test.ts`: the ghost row, a co-editor's removal, rows stored before L335, held conflicts, the poll rule, typed text and Add row.
  - **L336:** the whole Vitest suite, 107 files: 1,516 passed. Three older path cases expected paths by place and were rewritten.
  - **L337 and L337.7:** the whole Vitest suite, 108 files: 1,526 passed.
  - **L338:** the L337 and path test files: 18 of 18.
  - **Mock e2e:** only the new specs (D94).
- **Real-API checks** on `cuc_v3_p11shots`. `p11-real.spec.ts` has tests 1 to 16:
  - treasurer, pastor, Executive Treasurer, auditor, roll-ups and paper;
  - the analysis against the weekly reports;
  - the pastor's device holding no giving;
  - cancelling an assignment;
  - the whole-shilling split;
  - the audited month;
  - adding, clearing and removing cash book rows (L324–L329);
  - the district pastor's monthly report saving once per edit, and Add row saving nothing until typed in (L331, L332);
  - the cash book and the district report again after L334, and the district stewardship report saving exactly once per edit, with only the typed field (L334);
  - the treasurer and the assistant treasurer on one cash book: one removes a row while the other types in another; the removed row stays removed, the typing lands on its own row, and the conflict is not sent before the choice (L335, test 16; run again after L336 on the migrated database, with the "Waiting for your choice" header, and again after L337).

  After L335, tests 13 and 14 ran on the app code before its last change, which touches only rows stored without ids. Test 16 leaves the screenshot draft with two rows, while 13 needs three, so 13 runs again in the full run after the database is rebuilt (L322.3).

  They found 4 API faults (L316.1), the participants count (L322.1), the tables that opened empty or added up other rows (L324, L325) and the save loops (L329, L331, L334). All are fixed.
- **Lead (D94):**
  - `tsc` clean;
  - `expo lint` 0 errors, with 2 older warnings in `src/i18n/index.ts`;
  - `python tools/verify_forms.py`: 670 strings checked, 77 excepted, 0 problems;
  - the four shared forms' PDFs are pixel-identical before and after their roll-up versions.
- **Screenshots** (gitignored, in `design/p11/`): mock and `real-` shots at 1440 px and 390 px, in light and dark.
- **Review:**
  - The independent review found 4 major and 13 minor problems, decided as L315.
  - The re-check approved with nits: M1 to M4 closed with each path traced, and no D2 leak or tenancy gap. Its 7 minors and 5 nits are decided as L319.
  - Its second part found giving saved on readers' devices, fixed by L320.
  - The final check of L319 to L322 approved with nits (L323).
  - The reviews of the table fixes approved with nits twice (L327, L330). A third found the second save loop, fixed by L331.
  - The final look at L330 approved with nits. Its traces found no way for a moved row, a version move or the app's pass limit to go wrong. It found two older faults in the app, Add row's loop and the district block, decided as L332.
  - The reviews of L331 to L334 each found faults in matching rows by their place after a save, with co-editors or during a save: a doubled row, a lost clear, a stewardship loop, then a ghost row. L334 and then L335, row ids, replaced the matching.
  - The review of L335 found the id model right for rows with ids, and two gaps: the moment after a 409, and rows stored before L335. Both are closed by L336, which holds a 409's conflicts at once and adds a migration that names every stored row.
  - The final look at L336 approved with nits. It found the migration sound and no value on another giver's row. Its three minors are fixed as L337: a reused blank-row id, older answers at two more places, and the deploy window, which is handled in `docs/deployment.md` §5 and in the app.
  - The look at L336.8 approved with nits. The auditor's screen still chose rows by place, and the findings migration could not be sure of an edited report; both are fixed as L337.7.
  - The last check of L336.9, L337 and L337.7 approved with nits. Every minor is closed. Nothing loses, doubles or misplaces a value, and neither the conflict view nor the notices show giving by name outside D2. Its two small nits are fixed as L338.

### Open (for the owner; `docs/p11/DESIGN.md` section 3)
- **The weekly report's contents (D1):** P45–P68. The proposal stands in for each, and nothing goes live until you and the Executive Treasurer answer. Note 2's wording (P60) is among them.
- **From L314:**
  - which funds count as "offering";
  - whether `monthly_financial`'s "Combined offering" is the whole offering or the remitted half;
  - KAH (P29);
  - the `church_tithe_q` headings (P26);
  - whether the camp meeting year is the calendar year.
- **The fund list:**
  - the kinds of the last five funds (L304.1);
  - the 5 fund columns not on paper #17: Hope Channel, Hope TV, CUC Media Center, ADRA and Local Offering.
- **Giving data (Q29, D47):**
  - the giver notice text and the 7-year retention;
  - whether the church registers as a data controller with the Personal Data Protection Office;
  - the D2 and D47 conflict on access requests (L303.6).
- **Not built:** importing past figures and givers lists from Excel (Q41). Opening balances are typed in the first week.
- **Luganda:** 365 app keys and 142 API messages, in `docs/luganda-review.md`.

## Branch `p10/owner-portal` (phase 10, in PRs #68, #72, #74, #77 and the final part): the system owner portal, observability, maintenance and the app lock — ready for review

### Done (Lead decisions L266–L285 in `docs/p10/DESIGN.md` section 2; `API_CONTRACT.md` "Phase 10", as built)

#### The owner portal (L266, L267, L272–L275, L278, L281, L283, L284)
- **Where it runs:** server-rendered pages on `OWNER_PORTAL_HOST` only, in English. They have no script and a strict content security policy. The portal has its own guard and cookie (`cuc_owner_session`: host-only, Secure, HttpOnly, SameSite=Strict), and `/api` answers 404 there.
- **Sign-in:**
  - the app's password, then the authenticator or a recovery code, every time;
  - 15 minutes idle and 8 hours at most;
  - a fingerprint that ends the session when the account changes;
  - an IP allow-list, with `owner:allowlist --clear` at the console.
- **Audit:** every page read is audited as `portal.view`, and never with free text from a search box (L281).
- **Pages:**
  - health, logs, requests, app health and app versions;
  - the audit log, with every row's content hidden;
  - security findings, and incidents with the breach checklist;
  - platform, backups, user lookup (by id, email or phone, never by name);
  - failed jobs (the class only, L284), maintenance, privileged accounts, settings and alerts.
- **Privileged accounts:**
  - IT admins and officers are created and managed in the portal, through the same service as `users:privileged`. System owners are created only at the console.
  - A page offers only the actions that apply, and none on your own account.
  - A system owner's change to a content account appears on the officers' "Account changes" and is sent to the other owners (L283.3). The security rule `reset_pair` catches an email or password change paired with a second-step reset.

#### Observability (L268–L271, L276)
- **Request id:** `X-Request-Id` is on every answer, and the app shows it as "Reference" under an error.
- **The request log:**
  - One masked JSON request line per request.
  - Every 5 minutes it is aggregated into hourly figures and samples: 1 in 20, plus every 4xx, 5xx and slow request.
  - It is read in batches of at most 20,000 lines or 8 MB.
  - Slow queries are kept with placeholders only. The server's figures are sampled too.
- **Logs:**
  - Daily JSON logs, masked: emails, phones, tokens, long numbers and amounts.
  - Expected refusals (any answer below 500, and maintenance) are not reported (L283.2).
- **Sentry (D90):** for the API and the app. It is off without a DSN, and sends only allow-listed fields.
- **Alerts:**
  - A security scan with 6 rules.
  - Alerts through `OwnerAlerts`: error spikes (maintenance not counted) and a nearly full disk.
  - `GET /health` for a free external uptime check.

#### Maintenance, updates and devices (L270, L274)
- **Maintenance:** a window answers `503 maintenance` with the owners' message. The IT admins and the owners are exempt. The app shows a maintenance screen that ends by itself.
- **Forced update:** a phone below the minimum version gets `426 update_required`, with the store link. The web is never refused. A new web release shows a "new version" banner with Reload (L283.10).
- **Devices:** they report their offline queue's health (`POST /me/sync-health`), and the portal shows devices whose reports are stuck.

#### The app lock (L279)
- On a phone, the fingerprint, face or device PIN is asked after 5 minutes in the background and at start.
- It is required for officers, IT admins, system owners and everyone who reads giving by name, and optional (on by default) for everyone else.
- 5 failed attempts sign out. A required account on a phone with no screen lock is signed out and told why (L283.9).
- Phone sessions now go idle after 14 days (`session.phone_idle_days`).

#### Build and tests
- `build-package.sh` exports the web app afresh by default. The build environment, with Sentry's secret, is listed in `docs/deployment.md`.
- `CUC_TEST_REUSE_DB=1` reuses a migrated test database while building. It is checked against the migrations, seeders and forms, and is off for the final run (L282).

### Tests (D85, D94: what phase 10 changed)
- **Lead (D94):** `tsc` clean; `expo lint` 0 errors (2 older warnings in `src/i18n/index.ts`). No form changed in phase 10, so no PDF preview. Pest and Vitest were run by the engineers on what they changed; the full run of every suite comes after phase 11.
- **Engineers, API:**
  - First build: run 1 had 2 passed and 17 failed (a test helper's slash and the 404 page's content type); run 2, 35 passed and 7 failed; run 3, 141 passed and 7 failed; run 4, 77 of 77. The six real faults these runs found are fixed (2aa33af).
  - The review fixes (L283, L283.16): 106 of 106 (2255 assertions), over the new file and every changed feature's file, from phases 10 and 9.
  - L284.3: 13 of 13. L285.2 (labels from the terms): 13 of 13.
  - Pint and `composer audit` are clean. `sentry/sentry-laravel` 4.32.0, about 2.1 MB.
- **Engineers, app:**
  - Vitest 1419 of 1419 (100 files) before D94; then `p10-app` 20 of 20, `p9-accounts` 12 of 12 and the language parity test.
  - Mock e2e: `p10-app` 37 of 37, plus the L283 specs.
  - `tsc` clean; lint 0 errors (2 older warnings).
  - Libraries (D90): `@sentry/react-native` 8.28.1 (63 MB on disk, 13 MB of it the build-time CLI), `expo-application` 58.1.2, `expo-local-authentication` 58.0.3.
  - `npm audit --omit=dev`: 11 findings (8 moderate, 3 high); the 3 new moderate ones are in Sentry's build tooling.
- **The merge of phase 9 (873671b):** `tsc` clean; Vitest 67 of 67 (5 files); Pest 34 of 34 (3 files).
- **Real-API check** on `cuc_v3_p10shots`:
  - "Reference" equals the answer's `X-Request-Id`.
  - Maintenance gave a pastor 503 and the IT admin 200, and the app's screen ended by itself.
  - An Android 1.0.0 request below a minimum of 9.0.0 got 426 with the store link, and the web got 200. The update screen was checked through the app's gate with those real answers.
- **Screenshots** (gitignored, in `design/p10/`): 32 app screens, and 26 portal pages at 1440 px and 390 px in light and dark (104). The pages changed by L283 and L284 were photographed again after those fixes: on `/jobs` and its confirm pages only the class shows, and a made-up name in a job's error line never appears in the page source.
- **Review:** the independent review found no blockers, 3 major, 10 minor and some nits, all decided as L283 and built. The re-check approved the phase with nits: every finding fixed or settled, the merge of phase 9 lossless (checked line by line over the 14 files both sides changed), and the no-content rule holding on `/jobs`, `/logs`, the alerts and Sentry. Its last nits are decided as L285 and built: role and posting labels from the organisation's terms, and Home reloading for a new release for every role (`p10-app` 21 of 21).

### Open (for the owner; `docs/p10/DESIGN.md` section 5)
- **Before release:** a development build on an Android phone, to try the app lock, the update screen and Sentry.
- **Libraries, if wanted:** `expo-screen-capture`, to hide the app-switcher preview while locked; encrypted local drafts and device attestation need further libraries (L279.6).
- **Sentry:** the account, and the build secret `SENTRY_AUTH_TOKEN`. Native crash reports hold stack and device data only; the privacy notice should say so.
- **Hosting:**
  - the owner subdomain for `OWNER_PORTAL_HOST`;
  - a free uptime service watching `GET /health`;
  - `OWNER_ALERT_EMAILS`;
  - the D48 owner accounts, created with `users:privileged create`.
- **Q33** (a system owner reading report content) is not built.
- **Luganda:** 41 app keys and 34 API messages, in `docs/luganda-review.md`.

## Branch `p9/admin-console` (phase 9, in PRs #53–#66, #70 and the final part): the IT admin console, sign-in security and the no-content rule — ready for review

### Done (Lead decisions L237–L265 in `docs/p9/DESIGN.md` section 3; `API_CONTRACT.md` "Phase 9", as built)
The phase closes the gap maps' faults G1–G14 (DESIGN section 2).

#### Sign-in security (L238, L239, L240, L256, L257)
- **A second sign-in step (TOTP, RFC 6238) is required for:** system owners, IT admins, the three officers, and everyone who can see members' giving (pastors, associates, treasurers and their assistants), plus the roles that the setting `security.second_step_extra_roles` adds.
  - It also accepts 10 hashed recovery codes, and an email code as a fallback. The fallback is off for 72 hours after someone else changes the email.
  - Sign-in answers a challenge (10 minutes, 5 tries) and gives no token until the second step.
  - An account that has not enrolled gets an enrolment-only session.
- **Sessions:**
  - **Web:** 15 minutes idle for privileged roles and 30 for others, and 12 hours in all. `401 session_expired {reason: idle|absolute}`.
  - **Phone app:** 30 days.
  - **Devices:** a list of them, with sign-out, and an alert for a new device.
  - **Known limit until the app lock (L265.3):** a browser can claim to be the phone app.
- **Protection:**
  - **Audit:** failed sign-ins, sign-outs and lockouts are recorded.
  - **Lockouts:** they grow from 15 minutes, doubling up to 24 hours. The IT admin can unlock an account.
  - **Breached passwords:** refused through `Password::uncompromised()`, which fails open.
  - **Security headers:** sent on API answers. The web package carries a content security policy, and HSTS over HTTPS.
- **The order with D76:** an enrolled account passes the second step before changing its temporary password. A new account enrols after that change.

#### No report content for the IT admin (L241–L244, L260, L262, L264, L265)
- **Encrypted backups (G1):**
  - libsodium secretstream, sealed to the system owners' `BACKUP_PUBLIC_KEY`. Production refuses to run without the key.
  - They run daily at 02:00, each with its status, hashes and manifest.
  - Retention keeps 14 daily and 12 monthly backups.
  - Restore tests are recorded by the system owners, with a warning after 90 days.
  - Failure alerts go to the IT admins and to `OWNER_ALERT_EMAILS`, falling back to the system owners' accounts.
  - `backup:keypair` and `backup:decrypt`.
  - Plaintext backups from before phase 9 are never deleted by code.
- **Privileged accounts (G2, G3, G4):** the accounts of officers, IT admins and owners are managed only by system owners: `accounts.privileged.manage`, and `users:privileged` at the console.
  - The IT admin may still sign them out and unlock them.
  - Reactivation works only from deactivated.
- **The IT admin's changes to other accounts are shown:**
  - The holder is told of every change the IT admin makes to an account that can read reports.
  - The officers see these changes in "Account changes by the IT admin".
  - An officer assistant's seat and a delegation take effect only once the named officer confirms them (L265.2).
- **The audit log (G5, G6, G14):**
  - scoped to the conference;
  - filters and categories, with escaped search;
  - an Excel export, which is itself audited;
  - `role.grant`, `role.revoke` and `submission.export` are recorded;
  - report notes are hidden from anyone who cannot open the report;
  - `user.update` records name, email and phone as "changed" only.
- **The route sweep:** it calls every GET route as the IT admin, and a sentinel member name and amount never appear (L244).

#### Interventions (L245, L256.10, L256.11, L258, G9)
- **The IT admin's side:** the IT admin finds a report through its metadata, asks with a reason, follows the request, and can withdraw it.
- **The recipients' side:** the people who receive the report approve it for 1–72 hours, refuse it, or revoke it on `/access-requests`.
- **The paper view:** read-only, with members' names hidden and no QR or verify code, for as long as the grant lasts.
- **Audit:** every step and every view is recorded. Grants expire at night.

#### Accounts, postings and edit requests (L246, L247, L259, L262, L263)
- **Users list:**
  - real paging;
  - filters, by zone among them;
  - each row shows activity, suspension, the second step, a lock and whether the account is privileged.
- **The person screen:**
  - postings;
  - the security panel: second step, devices, unlock, sign-out and second-step reset;
  - suspend until a date with a reason, lifted every hour.
- **A new account:**
  - the level → zone → district → church cascade (D25), with stations marked;
  - church treasurers and their assistants included;
  - posting warnings confirmed before saving.
- **Postings:** "To fix" and "All", transfer, actions that follow `can`, and no 40-district cut (G8).
- **Edit requests:** a queue, grants of 1–168 hours, and early end.
- **Registration and delegations:** refusing a registration needs a reason. The delegations tab uses the cascade and the date picker.

#### The console and configuration (L248–L250, L254, L255, L261)
- **The console is the IT admin's Home (G12):**
  - work queues first, then the sections;
  - the menu is Home, Churches, Staff and Announcements.
- **Reporting policies:** they need an approval (by, reference, date) on every route that writes one, publishing a changed due rule among them (L265.1). The send gate's monthly forms are policy too.
  - No write changes a row in place: a row of the same day is superseded and kept with its value and approval, and the audit names `superseded_id` (D55).
  - A form with no reports takes a new due rule from the first day of the current period.
- **Departments:** rename, retire, restore and history.
- **Settings:** each key's history, and the `roles` and localised-text types.
- **Currencies:** editing, with decimals.
- **Targets (L249):** the API is fixed. The screen comes in phase 11.
- **The privacy notice:** a setting with a public page.
- **"Ask to delete my account":** the IT admin's queue for these requests. Closing an account anonymises it as "Former user #id" and keeps its records.
- **The help contact.**

#### Operations (L251–L253)
- **The security page:** sign-in events, two warnings and a read-only view of roles.
- **System status:** versions, database, disk, queue, scheduled tasks, backups and integrations, with no secrets shown.
- **Also:** a mail test, the release history (`release:record`), and the support log with escalation.

### Tests (D85: what phase 9 changed)
- **Lead (D94):** `tsc` clean; `expo lint` 0 errors, with 2 older warnings in `src/i18n/index.ts`; `python tools/verify_forms.py`: 670 strings checked, 77 excepted, 0 problems (no form changed in phase 9). Pest and Vitest were run by the engineers on what they changed; the full run of every suite comes after phase 11.
- **Engineers:**
  - **API:**
    - part 2: 319 and 63 passed;
    - parts 3 and 4: 152, 137 and 15 passed, after fixes to the tests;
    - parts 5 and 6: 213 and 93 passed;
    - part 7: 266 passed on the first run;
    - the review fixes (L264, L265.1–L265.7): run 2 over 40 files gave 723 passed and 6 failed (3 faults in the new tests, 2 old tests now refused by design, 1 real N+1, fixed); run 3 gave 68 passed and 2 failed (test-only, fixed); run 4 gave 10 passed;
    - the re-review fixes (L265.8, L265.9): 88 passed and 2 failed, both in the new test (a church the test database does not seed); fixed, and its file re-run: 5 passed;
    - the Lead's last decisions (one notice per event, every policy write supersedes, the no-reports due rule; 9a709a2): 94 passed and 0 failed over the 6 files of those routes;
    - the formula and Forms batch after the Pint commit: 419 passed and 0 failed before the 90-minute limit cut it. It is not run again (D94): the final full run covers it.
    - Pint and `composer audit` are clean.
  - **App:** Vitest 99 files, 1399 passed. The p9 e2e with mocks passed 109 plus `p9-confirm`, and p8 33.
- **Reviews:**
  - **App** (no blockers; 1 major, 10 minor): fixed under L262.
  - **API** (2 major, 14 minor): fixed under L265.
    - The re-check by the reviewer confirmed M1, M2 and all 14 minors as fixed or settled. Its runs gave 72 passed (6 files) and 47 passed (3 files), with `composer audit` and Pint clean.
    - It found one new major (N1: approving a registration told nobody) and 3 minors with some nits. These are decided as L265.8 and L265.9, and built (f59b050). The Lead's follow-up (an approved account gets `account_approved` only; policy history kept) is built in 9a709a2.
- **Real-API check on `cuc_v3_p9shots`** (the app driven through the second step):
  - p9-real passed 9 of 9, including the confirm and decline flow; p8-real 14 of 14 after one app fix; p5-real-shots 11 of 11.
  - It found no API faults. The app fault it found is fixed: the QR code's class names broke second-step enrolment on the web.
  - 68 accounts were enrolled with the e2e secret.
  - The older p6, p7 and smoke specs still expect wording and layouts from before phases 7 to 9 (p6 8 of 12, smoke 6 of 7, p7 stopped at round 2). They are brought up to date in the final full run (D94).
- **The L265 app work:** the officer's confirm card on Home and in Staff, the IT admin's waiting rows, and the publish approval dialog. Vitest 1399 of 1399 before D94, then the changed files; mock e2e `p9-confirm` passed.

### Open (for the owner; DESIGN section 6)
- **Libraries:**
  - Approved by D90: Sentry, `expo-application` and `expo-local-authentication`, for phase 10.
  - **Answered: no confirmation step for registrations and postings (D95).** The IT admin approves them, as D37 says, and every approval is announced (L265.8).
  - Passkeys wait for a 1.0 release.
- **Hosting and backups:**
  - who holds the cPanel and database passwords (the system owners are recommended);
  - the backup key pair, to be made by the owners with `php artisan backup:keypair`;
  - `OWNER_ALERT_EMAILS`.
- **Text and launch:** the privacy notice text, the help contact, and the launch plan.
- **Luganda:** 968 app keys and the API messages, listed in `docs/luganda-review.md`, the ones everyone sees first. `api/lang/lg/` does not exist yet (D43).
- **The production MariaDB version:** to be checked as `docs/deployment.md` §2 describes.

## Branch `p8/officers` (phase 8, in PRs #42–#49, #51 and the final part): officer screens, including Churches — ready for review

### Done (Lead decisions L222–L236 in `docs/p8/DESIGN.md` section 9; `API_CONTRACT.md` "Phase 8", as built)
Q4 is answered by L157 (`church_monthly` is owned by and sent to the President's office), Q11 by L23 (the officer menu), and Q43 by L223.4.

#### Officer Home (L222, L223, L229, L232.2)
- **One filter bar** that every card and chart follows:
  - **Place:** zone › district › church, cascading; the default is the whole conference.
  - **Time:** one window, a fiscal year (`calendar.fiscal_year_start_month`), a quarter or a month; the default is the current fiscal year so far.
  - The first request sends no year, and the year comes from the server's answer.
  - The per-card range menus are gone on the officer view only. The trend keeps its range (L231.1).
- **Cards:** membership, tithe, reports submitted and baptisms, each labelled with the place it covers.
  - For one church, the figures come from the church's own rows. A figure with no church rows says "Not available for one church". The reports card counts the church's district.
  - The tithe card shows progress against the church tithe form's quarterly targets (Q43).
- **Charts:** bars by zone, district or church, following the window; a church's own trend; the status donut.
- **No submissions list.**
- **API:** `GET /dashboard` takes `district`, `church` and `range=year`.
  - An unknown or foreign id answers `404`; ids that disagree answer `422` (G5).
  - `range=year` with `month` or `period` answers `422`.
  - The query budget is 33 (L233.1).

#### My Reports for an officer (L224, L225, L230, L231.8)
- **Routed cards** (`GET /reports/routed`): one card for each form the office receives, as the routing settings say, with the latest period's counts and the five latest reports.
  - An office with no published form of its own gets "not ready yet"; today that is the Executive Treasurer's, until phase 11.
- **The roster below:** zone › district › forms, with the paper view in the side panel at 1440 px.
  - **"My office"** (`unit=received`) and the current quarter are the default; "All departments" and each department are choices.
  - **Filters:** department, year, quarter, month, status, zone and form (`form=`).
- **Excel** (`GET /submissions/roster.xlsx`) with no lateness (D53): Submitted, Waived, Returned, Not submitted, Not due.
  - Late only is refused (`422 late_not_exportable`), and the app hides the button and says why.
- **Waive and undo** (D64) on a not-submitted entry, for recipients, directors included.
  - A waived entry shows "Waived" with its reason and counts as waived everywhere, never as missing.
  - A second waiver of the same entry answers `409 already_waived`.
- The request button.

#### Churches (L226, G2, G6, G7)
- **Browse:** zones (stations labelled) › districts › the district page (`GET /districts/{id}`).
- **The district page:** the heading pastor (or "No district pastor"), the other pastors by position, and the churches.
- **Officers edit names and types only.** The edits are audited (`district.update`, `church.update`, `via: officer`). There is no add, retire or active switch.
- `DistrictPolicy` and `ChurchPolicy` now hold the rules, with no change in behaviour.
- The church edit that officers could not save is fixed, and so is the "Add church" they were shown.

#### Staff (L227, G4, G10)
- Every approved account, with name, roles, postings, phone and email only (D19).
- Filtered by zone, district, role and search, a page at a time.
- Before, the list was silently cut at 500.

#### Security and access
- **G1 (D2):** an answer that shows members' giving has no `ETag` and carries `Cache-Control: no-store`, and never answers `304`, so every opening is audited and the browser keeps no copy. It is tested on every route the contract lists.
- **G8 (L228):** every `/admin` screen, Approvals and Backups are guarded by the permission they need, so officers can no longer open them by address.
- Officers keep `targets.manage`, but the `targets` table feeds nothing and opens no screen until phase 9 (L223.4).

### Tests (D85: what phase 8 changed)
- **Lead:**
  - Pest at `b29bf73`: every `Phase8*` file, **37 passed, 0 failed** (805 assertions, 621 s), with nothing else using the test database. Pint passes on every PHP file phase 8 changed.
  - App at `4bb639c`: `tsc` clean; `expo lint` 0 errors (the 2 old warnings in `i18n/index.ts`); Vitest **90 files, 1292 passed**.
  - `python tools/verify_forms.py`: 670 strings checked, 77 excepted, 0 problems.
- **Engineers:**
  - Pest: every `Phase8*` file, 37 passed (GivingCache 9, OfficerHome 11, HomeSpeed 1, RoutedCards 4, Roster 7, DistrictPage 3, Staff 2).
    - The earlier files phase 8 changed or touches: 97 passed (2,341 assertions), and 81 passed after the message move.
  - Pint and `composer audit` are clean. There are no migrations.
  - After L235: `Phase8RosterTest` 8 and `Phase8RoutedCardsTest` 4, 12 passed (a not-due entry waived and undone).
  - App at `f0beb06`: tsc clean; lint 0 errors; Vitest 90 files, 1292 passed; Playwright on mocks p8 33 of 33, p7 47 of 47, p6 22 of 22.
- **Independent reviews:**
  - **App:** APPROVE WITH NITS, with no access, D2 or D53 problem. All nine points are fixed (L232).
  - **API:** APPROVE WITH NITS, with no security, D2, D53 or tenancy defect. All nine points are fixed (L234), including the server error on a second waiver.
- **Real-API check** on the scratch database `cuc_v3_p8shots`, a copy of the phase 7 one (`app/e2e/p8-real.spec.ts`, run with `P8_E2E=1`; shots in `design/p8/final/`):
  - **First run: 14 of 14 passed**, after two app fixes it found (Staff and My Reports blank offline in a tab that never opened them; a long figure broken at 390 px).
    - **Officer Home:** the cascade and the bars per level. For Makerere in Q3 2026, the API, `metrics` and the report answers agree: tithe 104,270,000, membership 3,699, and the target 108,630,000 (96%).
    - **Routed cards:** each officer's are as routed, and the counts add up (41 = 18 + 4 + 0 + 19).
    - **Roster:** by office, by all departments and by department, with `form=` (123 rows of one form).
    - **Waive and undo:** the counts move and come back, and a director is refused with `403`.
    - **Excel:** 246 rows, no cell says late, and late only is refused with `422`.
    - **Churches:** renames audited `via: officer` and put back.
    - **Staff:** 50 of 74, then 74 of 74; the filters; only D19's fields.
    - **Also:** the admin guard; offline; no regression for the director, the pastor and the zone leader.
  - **After L235: 13 of 14.** The waive case failed for a missing `aria-expanded` on the web and passed alone after that fix.
  - **Timing on the development machine's single-threaded server, first and second call:** conference 3.4 s and 3.0 s, zone 0.2 s and 0.1 s, district 1.4 s and 0.6 s, church 0.3 s and 1.6 s. Pest's 2 s test passes (L235.6).
  - **Left in the scratch database:** no live waiver (soft-deleted rows only), the renames put back, and new audit rows and tokens.

### Open
- **Owner review** of L222–L236 (D89).
- **Luganda:** 45 new app keys are English copies in `lg.json` (`docs/luganda-review.md`, "Phase 8 strings"), and the API's new messages are in `api/lang/en/cuc.php`.
- **Phase 9 decides** whether the `targets` table is wired to a dashboard or removed (L223.4), and builds the screen that decides interventions (L225.7).
- **The performance pass (L101):**
  - a period filter on the Home's waivers if they grow (L233.3);
  - the not-saved state on the admin and builder screens (L221.5);
  - the conference-level officer Home read, about 3 s on the development machine (L235.6).
- **Not proven live:**
  - a giving section (no seeded form has one before phase 11; `Phase8GivingCacheTest` proves it);
  - "Not available for one church" (every seeded figure has church rows; Pest and Vitest prove it);
  - a failed script of a nested layout such as `admin/_layout` (L236.6);
  - the full e2e suite.
- **SDK upgrades:** the screen error boundary uses expo-router's `unstable_settings.screenErrorBoundary` (L236.1). Its e2e case must pass after every upgrade.
- **Pint on all of `api/`** flags 10 older files that no phase 8 commit touched, among them `Forms/Formula/Lexer.php` and `Jobs/SendPushNotification.php`. Fix them before the final full run (D85).
- **PR #50** (from the backup branch `p8/officers-safe`) overlaps #42–#51; the owner may close it.

## Branch `p7/departments` (phase 7, in PRs #27–#41): departmental screens, Union reports and announcements — ready for review

### Done (Lead decisions L197–L221 in `docs/p7/DESIGN.md` section 9; `API_CONTRACT.md` "Phase 7" and its later sections, as built)

#### One compiling engine (L197, L210.2, L211.1, L211.6)
- **What it compiles.** The zone summary and the Union report are one compile of a department's own form in its own paper layout. It covers the **sent** district reports of one period, headed "Compiled from N of M district reports".
  - Numbers, tables, matrices and church tables are summed.
  - Text prints "—".
  - Only active blocks count.
- **What it leaves out:**
  - giving sections, never compiled (D2);
  - declaration, signature, sign-off and office-use sections;
  - hidden items, trimmed.
- **Routes:** `GET /forms/{key}/periods/{period}/compiled` gives the JSON, with `.pdf` and `.xlsx` for the files.
  - `?zone=` gives the zone summary.
  - The Excel has a Districts sheet with zone subtotals and a conference total.
  - `422 not_compilable` for a church-level form.
  - Rate limits per user: 30 a minute for the JSON, and 10 a minute for the PDF and Excel together (L211.7, L218.3).
- **Who:** needs `reports.export` and every covered district visible (ReportScope), else 403.

#### Department Home (L198, L202, L211.3, L213, L214)
- **What it shows:** only the department's own figures. That is the status of the forms it owns and receives (D68), its D41 cards seeded from the phase 5 proposal, and the five latest reports.
  - A new `ratio` kind, for example the investiture rate by club.
  - The empty state when the department neither owns nor receives a form.
  - "My department" in the scope switch for dual roles.
- **Display names:** forms are named by display name in lists and charts, and the paper keeps its title (L213.1, L214.3, L216.1).
  - The builder refuses a name another form lists under: today, in a later version or in review, both ways, after NFC (L215.1, L218.4).
- **Charts:**
  - the by-form bars carry their counts;
  - phone month labels are thinned;
  - skeletons show while loading;
  - one offline banner per screen.
- **Speed (L213.5, L214.1):** the figure cards' read was rewritten, with no index and no migration. Once warm, every Home answers in 0.3–0.6 s of server time on the demo data.
  - The first read on the development machine is set by XAMPP's 16 MB buffer pool.
  - `docs/deployment.md` checks the host's pool.
  - A Pest test times every view's Home against a 2 s budget.

#### My Reports for a department (L199, L202)
- **Filters:** `unit=mine`, department, year, month or quarter (`quarter=YYYY-Qn`), and status.
- **The roster across forms**, grouped zone or station › district › forms. At 1440 px a report opens in a side panel.
- **The zone summary**, and the request button preset to the form.
- **Drafts:** viewers never see one, on any list, roster, search, Home or district screen. Fillers still do.

#### Reporting start date (L215.2)
- A setting, Calendar › "Reporting starts on". A period that ends before it is not expected on:
  - the Home and the roster across forms;
  - the district screens;
  - My Forms;
  - the quarterly send gate;
  - reminders and overdue notices.
- It is empty in the demo. The deployment checklist sets it to the go-live date.

#### Announcements (L200, L203.5, L211.5, L211.8, L212.4)
- **Compose and audience:** the four audiences (everyone, departmentals, pastors, officers), an optional attachment, and Save draft or Publish.
- **Sent and moderation:**
  - Sent shows the caller's own announcements; `announcements.moderate` (the IT admin) sees all of them.
  - Edit, hide, unhide and soft delete.
  - Another author's announcement answers 404.
- **Notifications** follow the announcement: withdrawn on hide or delete, restored on unhide, rewritten on edit.
- **Opening one:** `GET /announcements/{id}` opens one announcement and carries `state`.
- **The inbox** pages in SQL.
- **Security fixes:** G1–G5 (drafts and audiences leaked to every sender, publish without an author check, a role check instead of a permission).

#### Offline and the shared phone (L205–L210, L212, L216, L217)
- **Offline start:** the app opens offline with the last signed-in person.
- **One store per person:** the offline store is per user id, and another person's unsent changes wait. Sign-out with unsent changes asks first.
- **Wipe:** a deactivated or rejected account is wiped. `revoked_tokens` gives `401 account_deactivated` or `401 account_rejected` (migration `700006`, pruned after 180 days).
- **Sending:** the queue sends drafts by itself. A sent report goes through "Review and send" (`POST /submissions/{id}/edits`), and `PUT` on a sent report gives `422 report_sent`.
- **Status:** "Waiting to send", "Not sent" and "Needs your attention" show in My Forms and on Home. A refused change offers "Ask to edit" or a confirmed Discard.
- **Answers and sessions:**
  - An answer acts only for the session that asked.
  - Time limits are 30 s, and 120 s for files.
  - On the web, tabs notice another tab's sign-out or sign-in.
  - Downloads are guarded, and phone copies are deleted after sharing and at sign-out.
  - A wiped account gets nothing back from a late save.
- **Web offline:** read-through queries are offline-first. An open web tab fetches the scripts of the fill, preview, report, My Forms, Home and Announcements screens after sign-in, so they open when the connection drops.
- **Saves and screens offline:** an offline save reaches the send queue (mutations run with `networkMode: 'always'`).
  - While online, My Forms stores the drafts and returned reports among its ten most urgent items, skipping a copy already held at the same `answers_version` (L219, L220).
  - No screen is blank offline: where no copy is stored, whether the read failed or the browser holds it, the screen says so and offers "Try again" (L220, L221). The panels and the announcements lists do the same.

#### API review fixes (L211)
- A save is checked again after the lock (`422 report_sent`).
- One meaning of "open" (`Form::countsAsOpen`).
- Church figures with no figure source answer an empty list.
- `app_notifications` has the conference global scope.
- `/me` reads the caller's postings once.
- brick/math is called by its current names (`^0.14`).
- The backup reminder is sent per conference.

### Tests (D85: what phase 7 changed)
- **Lead, at `b636d19`:**
  - Pest on the 12 `Phase7*` files: **77 passed, 0 failed** (2,129 assertions, 823 s), with nothing else using the test database.
  - App: `tsc` clean; `expo lint` 0 errors (the 2 old warnings in `i18n/index.ts`); Vitest 79 files, 1233 passed.
  - `python tools/verify_forms.py`: 670 strings checked, 77 excepted, 0 problems.
- **Lead, at `5257ecd` (the head):** app `tsc` clean; `expo lint` 0 errors (the same 2 warnings); Vitest **81 files, 1241 passed**.
- **Engineers:**
  - Pest:
    - 34 files, 314 passed (L211, L213);
    - 3 files, 11 passed (L214.3);
    - 31 files, 255 passed (L215);
    - the compile files, 13 passed (L218.3);
    - Phase7L215Test, 11 passed (L220.2).
  - Pint and `composer audit` are clean.
  - App at `696bbd3`: tsc clean; lint 0 errors; Vitest 80 files, 1237 passed; the phase 7 shots spec, 46 of 46.
  - App at `f530085` (L220.1): Vitest 81 files, 1241 passed; the phase 7 shots spec, 47 of 47, with an offline case for a list never stored and a server that cannot be reached.
- **Independent reviews:**
  - The first app review (M1 sessions, decided in L210 and L212) and the first API review (M1 doubled totals, M2 the save race, decided in L211): all fixed.
  - The follow-up API review approved with nits (L215).
  - The follow-up app review asked for changes: one major finding, decided in L216. All fixed.
- **Real-API checks** on the scratch database `cuc_v3_p7shots` (222 sent, 67 draft and 8 returned reports):
  - Round 1 (`app/e2e/p7-real.spec.ts`, shots in `design/p7/final/`): flows 1–7 and 9 passed; flow 8 partly. Its findings became L213.
  - Round 2 (`c621ab5`, `-r2` shots in `design/p7/final/`):
    - **Compile:** youth_q zone 2, 2 of 8 reports sent: 28 of 28 cells equal the sum of the sent reports. church_monthly, 7 of 8 sent: 17 of 17 columns equal. No declaration, signature, sign-off or office-use section in the JSON, PDF or Excel.
    - **Display names:** distinct on the Home, the roster and My Forms; the paper keeps its title.
    - **Start date:** set to 2026-11-01, youth missing went from 153 to 71 and the pastor's My Forms from 75 items to 14; both returned when it was cleared.
    - **Announcements:** the full row after an edit, `state`, and 404 for another author's announcement.
    - **Builder:** it refuses a taken name.
    - **Two tabs:** sign-out in one tab signs the other out.
    - **Offline:** failed. A draft never opened showed a blank screen; fixed in L219 and L220.
  - The mocked shots are in `design/p7/`.

### Open
- **Owner review** of L197–L221 (D89).
- **Owner question:** a PDF attachment from a phone waits for the owner's yes on `expo-document-picker` (58.0.5, about 113 KB unpacked, first party, no dependencies, L203.1). Until then a phone attaches photos only.
- **Luganda:**
  - The 111 new app keys are English copies in `lg.json` (`docs/luganda-review.md`, "Phase 7 strings").
  - The API's new messages are in `api/lang/en/cuc.php`. `api/lang/lg/` does not exist yet (D43).
- **Later security work (L208.5):** encryption of the offline store on a phone, and the app lock.
- **Performance pass (L101):**
  - a service worker so the web app opens after an offline reload (L217.3);
  - the cold-read cost and a covering index (L214.2);
  - the label overlay that runs twice and the shared query budget (L215.5);
  - the not-saved state on the admin and builder screens (L221.5).
- **Phase 11 decides** whether reports with giving by name are left out of the offline store, or whether the store's reads are audited as "stored for offline" (L220.4).
- **Home timing on the development machine:** the first youth Home after the scratch server started took 22–24 s once; later calls took 0.3–5 s. It was not reproduced, and the built-in server answers one request at a time (L219.4).
- **Not proven:**
  - a giving section in the compile (no seeded form has one; the unit tests prove it is cut);
  - the live 429 of the rate limits, and a fresh notification's display-name text (Pest proves both);
  - the Draft option for a filler in the browser (no pastor screen has a status filter);
  - the phone exports folder (no device);
  - the full e2e suite;
  - Luganda in use.
- **P26:** the `church_tithe_q` labels the seeder invented.

## Branch `p6/district` (phase 6, in PRs #19–#25 and the final part): pastor, associate, zone leader and station director screens — ready for review

### Done (Lead decisions L168–L196 in `docs/p6/DESIGN.md` section 9; `API_CONTRACT.md` "Phase 6" and "Phase 6 API fixes", as built)
- **Security fix F1.** `GET /districts/{id}/quarter` now checks that the caller may see that district. Every `districts/{id}/…` and `churches/{id}/…` route was swept for the same gap (F3: `GET /churches?district=` is scoped). The `district=` filter of the reports list and its Excel export takes one id or a comma list and answers 403 outside the caller's view. Every 403 uses the `{error: {code: "forbidden"}}` envelope.
- **Pastor's Home:**
  - reminders replace "Due now" (L172);
  - KPI cards with a month, quarter or year-so-far range, default year so far (L169);
  - the line chart by quarter with 4 or 8 quarters or a year (L170);
  - the donut by department, "missing" only once past the due date in the conference timezone (L171, L194);
  - three extra statistics: membership growth with gains and losses, tithe per member by church, tithe sent against target (L168);
  - a chosen past period anchors every card (L188).
  - Figures are worked out on the server from 16 figure sources (migration `600001`).
- **My Forms:**
  - Monthly, Quarterly and Biannual at every width, department cards, the colour rule, the quarter-end marker (L173);
  - every period of the last 12 months still owed, not only those with a draft (L194);
  - the list follows the district or zone view (L185).
- **Filling:**
  - the form-level "Whole district / Church by church" switch from `entry_mode`;
  - the church list with one status rule shared with completeness (L174, L186, L193);
  - "Filled by … · Sent by … on …" (D24, L189);
  - Preview opens on the paper view, with one tick and one note per warning, naming the churches it fires on (L196).
- **"Not applicable" marks** are stored with the report (migration `600002`), set or lifted by path, empty the field, count as filled at save, send, edit and version move, and print "N/A" (L190, L193).
- **Edits:**
  - a dry run first, with the changes, the derived totals marked, and the warnings to confirm (L182, L194);
  - `409 edit_conflict` on a stale version, then the app checks again (L193);
  - warning notes checked (L193);
  - Ask to edit, with a granted edit shown until the grant ends (L184);
  - History opens each edit to its field changes, matched by version (L194, L195).
- **Sign-off:** the pastor's "Waiting for you" list, paper view, Confirm or Return (L175).
- **Reports:** one list by department with a month strip and a year, only sent and returned reports, Edit with the time left, "Fix and resend" for a returned report (L176, L183).
- **Zone leader and station director:**
  - the "My district | My zone" switch on Home and Reports;
  - a zone Home with figures by district and what each district has sent (L177);
  - zone filling only through a zone of type zone, on open zone-level forms (D65);
  - the station director sees the station only, fills nothing (D38).
  - A zone leader who pastors a district holds both roles; roles follow postings both ways (L194, L195).
- **Members' giving (D2):** answers to saves and other actions that carry giving are audited (autosaves at most once per user and report every 30 minutes); the dry run and History show giving only to the D2 roles and audit it.
- **Demo data:** `pastor@cuc.org` for Kireka, a church treasurer for each Kireka church (`church.treasurer@cuc.org` first), consistent growth figures and tithe targets (L194). Treasurer reports for the demo wait for the church treasury forms of phase 11 (L195).

### Tests (D85: what phase 6 changed)
- **Lead:**
  - Pest at `172d291`, 16 files (the `Phase6*` files, DemoDataSeeder, QueryBudget, DistrictReports, Export, SectionVisibility, WorkflowScope): **112 passed, 0 failed**, 1666 assertions, 1003 s, with nothing else using the test database.
  - Pest at `5634f9a`: Phase6ApiFixes, Phase6NaFlags and Phase6EditDryRun, **42 passed**, 533 assertions.
  - App at `7512ea0`: `tsc` clean; `expo lint` 0 errors (the 2 old warnings in `i18n/index.ts`); Vitest 67 files, 1030 tests passed. The final run at `7cac87c` gave 68 files and 1033 tests.
  - `python tools/verify_forms.py`: 670 strings checked, 77 excepted, 0 problems.
- **Engineers:**
  - Pest 31 files, 312 passed (L192–L194); 18 files, 188 passed (L196);
  - Pint, `php -l` and `composer audit` clean.
- **Independent reviews**, all findings decided and fixed:
  - the app review (decided in L182–L189);
  - the API review (L193);
  - the review of the fixes (L196).
  - The last review found the D2, tenancy, N/A, edit conflict, warning notes and 403 rules correct.
- **Playwright against the real API** (`app/e2e/p6-real.spec.ts`, `P6_E2E=1`) on the scratch database `cuc_v3_p6final`:
  - 10 of 10 flows pass: pastor Home, My Forms, filling church by church with a warning on two churches, Reports, an edit with a second session's conflict, Ask to edit with a grant, sign-off, a dual-hat zone leader and a zone-only leader, the station director, the phone at 390 px.
  - Shots at 1440 and 390 px, light and dark, are in `design/p6/final/`. The mocked shots are in `design/p6/`.
  - The pass fixed 10 app bugs on the way (0613825, 752f8ac, 7cac87c).

### Open
- Owner review of L168–L196 (D89).
- **Luganda:** the 190 new keys are English copies in `lg.json` (`docs/luganda-review.md`, "Phase 6 strings").
- **Carried into phase 7:**
  - the Home reminders list is capped with "See all", because 72 owed reports pushed the figures off a phone;
  - a form version with no `applies_from` counts as always applied, so My Forms lists earlier periods owed on the demo data too.
- **Stays as decided:** list rows name only the latest sender, and "First sent by" is on the report page (L194.3).
- **P26:** the `church_tithe_q` labels the seeder invented.
- **`needs_correction`:** kept, but nothing sets it yet (L195.3).
- **Not proven:**
  - the Ask to edit and sign-off flows were not re-run after the last fixes (they change data, so they run once per scratch database);
  - Luganda was not exercised;
  - the real phone project was not run (the 390 px checks set their own viewport);
  - sign-off ran on converted district reports, because the church treasury forms come in phase 11 (L195.2).

## Branch `p5/finish` (phase 5 after #13, in PRs #14–#17 and part 5): form builder for the IT admin — ready for review

### Done (Lead decisions L141–L167 in `docs/p5/DESIGN.md`; `API_CONTRACT.md` "Phase 5", as built)
- **Version lifecycle.** A version moves from draft to in review, approved, published and retired.
  - Published versions cannot change: a model guard plus an arch test that also catches writes through relations.
  - Drafts save on the structural checks, with a save history and a keyed diff (L143).
- **Validator codes**, in PHP and TypeScript with shared vectors:
  - `missing_label`, `unknown_reference`, `circular_formula`;
  - `missing_owner` and `unknown_owner` at review and publish;
  - `missing_translation` as a warning;
  - `giving_marker_removed` (L164, D2), which also guards the seeder.
- **Owner requests and review.**
  - Requests carry paper scans (JPEG, PNG or PDF; limits in L161) and are accepted or declined.
  - The owner reviews on phone or PC, with phone, computer and paper previews (L166) and "Now / After" for ticks and Home statistics.
  - Approval binds the checksum, the review round and the period (L148, L162), and publishing checks them.
  - On publish, open drafts move to the new version (D45), with the owner's choice. An offline merge keeps dropped giving answers in a revision.
- **Other form actions:**
  - retire and unretire (L145);
  - ticks change only through the owner (L147);
  - duplicate (L150);
  - export and import of `.cucform.json` with a checksum; an import never publishes;
  - paper preview from the paper model (L151);
  - Home statistics, with the proposal for the owner in `docs/p5/HOME_STATS_PROPOSAL.md` (L158).
  - Every change is audited with before and after, including request status changes.
- **Builder screens:**
  - three panes after `docs/design-references/form-builder.png`;
  - drag and drop with gesture-handler, plus a keyboard path and a click path (L156);
  - read-only below 1024 px (L153);
  - Translations, Settings ticks, Home tab, History, the import report and the audit drawer.
- **Filling:** the app sends `form_version` on every save, and shows "New" marks after a version move.
- **D87, youth_q item 4.** Investiture and induction services held, and persons by club, with warning checks. The app's paper view matches the PDF: 2 pages, the same breaks.
- **Faster tests.** The backup tests no longer force a rebuild of the test database, which saves about 9 minutes per run.
- **Dev database `cuc_v3` brought up to date (D89).**
  - Backup: `D:/CUC App/db-backups/cuc_v3-2026-12-27-before-phase1-5-migrations.sql`. Restored into a check database, all 44 tables and every row count matched; the check database was then dropped.
  - The 39 waiting migrations ran.
  - `FormSeeder` published v2 of the 14 forms. The 288 old reports keep their versions.

### Tests (D85: what phase 5 changed)
- **Lead, on the final code:**
  - `tsc` clean; `expo lint` 0 errors (2 old warnings); Vitest 60 files, 928 tests passed;
  - `python tools/verify_forms.py`: 670 strings checked, 77 excepted, 0 problems;
  - Pest `tests/Feature/Forms` and `tests/Unit`: 527 passed, 8777 assertions, 889 s;
  - earlier, Pest `tests/Feature/Forms/P5` and DefinitionVectors on part 1: 234 passed.
- **Engineers:**
  - Pest `tests/Feature/Forms`, DemoDataSeederTest and FormsV2EngineTest: 224 passed;
  - the backup, giving-marker and seeder files: 76 passed;
  - `composer audit` clean, after the carbon 3.17.0 patch.
- **Playwright:**
  - `p5-builder` against the real API on `cuc_v3_p5shots`: 8 of 8 (6 desktop, 2 phone). It covers request, build, review, approve, publish, pastor fill and the PDF, and the keyboard path;
  - `p5-youth-paper`: 2 pages, the same break as the PDF;
  - `p5-final-shots`: passes.
  - Screenshots are in `design/p5/` (`real/`, `e2e/`, `final/`).

### Open
- Owner review of L141–L167. D87 and D89 are applied.
- **Home statistics proposal (L158).** Under D89 the Lead applies it with the departmental Home of phase 7, unless the owner objects first. The investiture rate by club needs a ratio kind of statistic (L167).
- **Luganda:** 597 builder strings and the D87 labels (`docs/luganda-review.md`).
- **Not checked in a browser:** the "New" marks after a version move, the 429 and `not_approved` messages, and the giving-marker jump. Vitest covers them.
- `p5-real-shots`, `p5-owner-shots` and `p5-shots` were updated but not run again.
- **Backups.** The backup tool's `mysqldump` call fails on this machine and it falls back to the PHP dumper. The MariaDB tools are in `C:/Program Files/MariaDB 13.0/bin`, not on PATH. Check before deployment (`docs/deployment.md`).
- About 80 old test dumps are in `api/storage/app/backups` (gitignored).
- The performance pass and the one full run of every suite come after phase 11 (D85, L101).

## Branch `p4/forms-v2` (phase 4, on `main`, which already has PRs #8–#11 merged): form definition v2, paper-faithful rendering and print — ready for review

### Done (Lead decisions L106–L140 in `docs/p4/DESIGN.md`; schema in `docs/form-definition-v2.md`)
- **Schema v2 (L106–L108)**: an extension of v1 with `schema_version: 2` and `DefinitionUpgrader` (stored versions are upgraded on read, never rewritten). New element and section types: month, rating, checkbox group, static text, option checks, `visible_if`, `entry_mode`, print layout keys, numbered `pages`, sign-off in place of signatures. The validator is in PHP and TypeScript with shared vectors (`tests/definition-vectors.json`, `tests/visibility-vectors.json`, `tests/hidden-totals-vectors.json`). Stored versions load with structural checks; publishing uses strict checks (L120).
- **The 14 forms** in `api/database/forms/` are moved to v2, with the INVENTORY labels (L126, L127). `tools/verify_forms.py` checks 657 strings against the paper transcriptions: 0 problems, 69 reasoned exceptions.
- **One paper model (L109)** feeds the screen, the PDF and Excel: `GET /submissions/{id}/paper`, the dompdf PDF and the Excel export follow `docs/form-definition-v2.md` 8.3a/8.4. These cover the metrics, page-break rules 1–10, column fitting with DejaVu widths, D44 automatic smaller type, and one sheet per church on stewardship.
- **Paper view in the app** with zoom (L110); Excel keeps the paper layout (L111). It breaks pages where the PDF breaks (L129), and all 16 acceptance reports have equal page counts, equal rows per page and the same break points. Whole-word find and copy, and screen readers read whole words.
- **References, verify links and QR (L112, L132, L134)**: a reference number and a `FRONTEND_URL/verify/{token}` link on every printed report. The QR (chillerlan/php-qrcode, D86) is 14 mm, ECC M, and decodes in every sent PDF and app sheet.
- **Sign-off (L123–L125, L133, L138)**: the roles are submitter, treasurer, pastor and receiver, plus `received_by`. On stewardship the pastor confirms, and the treasurer line is dotted until phase 11. Each confirmation prints "Confirmed" with the name and date (D3). Signatories who are not app users keep typed names.
- **Phone fill screen (L115, L135, L139)**: a stepper with short titles and "Next: Sign-off". Next labels take at most two lines. The position ("Section E · step 5 of 15") is shown apart from the completion. Repeating tables and matrices are a card per row below 768 px, so no column is cut off. Figures show thousand separators while reading. Read-only `auto_values` come from the server, and a draft's sender field reads "Will print as <name> when sent". Autosave sends the whole document (L116).
- **Pastors' quarterly, entry mode, drafts (L113, L114, L117, L118)**: the pastors' quarterly is filled from the monthly sums, which stay editable. Entry mode is set per form. Missing paper forms are built as drafts (`api/database/forms/drafts/`, never published). Women's Ministries is filed at district level.
- **Acceptance images (L119)**: `design/p4/` (gitignored) holds a side-by-side of PDF and app for every form, paper views at 1440 and 390 in light and dark, Details, and the fill screens. `app/e2e/p4-pdf-rows.spec.ts` compares rows per page and header rows against the downloaded PDF.

### Tests (D85: targeted)
- Pest, per changed area: the Forms feature tests, ExportTest, SubmissionPipelineTest, the Phase 2 settings tests, SectionVisibilityTest, the definition, visibility and hidden-totals vector tests, and VerifyFormsTest. Run by the Lead on the final commit: `tests/Feature/Forms`, ExportTest, DemoDataSeederTest, SectionVisibilityTest and the Unit tests for definition, visibility, formula and hidden-totals vectors, plus VerifyFormsTest. Result: 347 passed (6164 assertions). Pint was run on every changed file.
- `npx tsc --noEmit`: clean. `npx expo lint`: 0 errors, 2 old warnings. `npx vitest run`: 49 files, 725 tests passed (run by the Lead on the final commit).
- Playwright: p4-acceptance, p4-acceptance-extra, p4-paper, p4-pdf-rows. On the scratch database `cuc_v3_p4shots`: p4-acceptance and p4-acceptance-extra 19/19; p4-pdf-rows 13/13 at device scale 1 and 13/13 at 2; p4-paper 7 passed, 1 skipped. `p4-phone-fill` was written in the last round and not yet run; it needs `P4_PHONE_FILL=1` and an accept list.
- `composer audit`: no advisories. `python tools/verify_forms.py`: 0 problems.

### Open
- **P35 answered (D87, 25 December 2026)**: youth_q item 4 becomes investiture and induction services held, plus persons invested and inducted by club, and the membership matrix moves to item 3. The change to `api/database/forms/youth_q.json` is queued for after the phase 5 build.
- Owner review of L106–L140.
- Luganda for the new keys (`docs/luganda-review.md`). `api/lang/lg/` does not exist yet, so prints in Luganda fall back to English (D43).
- The paper model is not cached offline; the Details view is the fallback (L130).
- church_tithe_q: two empty narrow columns break their header words inside words in both the PDF and the app, as fitted. The paper has them (D9), so they are kept.
- About 1.4 pt page-1 offset in the app (no break affected).
- An overdue draft shows "Overdue" next to "0 days left" (app status, allowed by D53). Proposal: show "Overdue" alone.
- The "turn your phone sideways" hint now shows only on read-only views.
- Treasurer confirmation per church block on stewardship: phase 11.
- Start-up performance (L101) and the full suite run: after phase 11.

## Branch `p3/design-system` (phase 3, stacked on `p2/structure`): design system, glass, dark theme, motion, shell — ready for review

### Done (app/ only; Lead decisions L23–L33, L91–L105 in `docs/p3/DESIGN.md`)
- **Theme**: surface tokens `surface0`–`surface3`, glass, rail, focus, status and report tokens; `warnText` for amber text (L91); every hex literal outside `constants/theme.ts` gone; a ratchet test on the fixed light palette (L92).
- **Glass (L26, L27)**: `GlassSurface` gives web blur where `backdrop-filter` works, iOS `expo-glass-effect` when both availability checks pass, and solid on Android, in lite look and with reduce transparency. Used on the top bar, sidebar, tab bar, dialogs, sheets and dashboard cards; forms stay solid. Lite look is detected by default on low-memory devices.
- **Print**: the print stylesheet hides the chrome, makes glass solid, lets the page flow over several sheets and switches to the light theme while printing.
- **Motion (L28)**: `useMotion()` with 150–250 ms presets, all off with reduce motion; one `Overlay` frame for every dialog and sheet; screen fade; KPI count-up 250 ms. The reduce-motion and reduce-transparency flags are shared across mounts.
- **Components (L30)**: underline inputs (O3), date picker (sheet or popover, typed entry), period picker (L94), combobox (single or multi, keyboard), select pane, toasts (L95), tiles, table upgrades, focus rings, 44 px targets. Popovers move focus in and back.
- **Shell (L23, L97)**: menus per role, with Notifications and the profile menu in the top bar; read-only Staff page (`GET /staff`, L105); responsive rules for 390, 768 and 1440 px; the rotate hint on landscape forms (L33).
- **Gallery and treasurer samples (L31, L32, L98, L99)**: `/gallery` with every component in every state; treasurer screens covering Home, This Sabbath (paper cash book), Cash declaration, Givers, History (paper view per week) and the Executive view. They use sample data only and are reachable from the gallery only.
- **Proof**:
  - `docs/p3/MEASUREMENTS.md` (L24): bundle sizes, start-up, report size, the Android procedure;
  - `app/e2e/screenshots.spec.ts` (L33, L100) and `app/e2e/p3-interactions.spec.ts`;
  - 174 screenshots in `design/p3/` (gitignored).

### Tests (D85: targeted)
- `npx tsc --noEmit`: clean.
- `npx expo lint`: 0 errors, 2 old warnings (`src/i18n/index.ts`).
- `npx vitest run`: 32 files, 412 tests passed.
- Playwright against a gallery export with the mocked API: `p3-interactions` 3/3, `screenshots` 20/20.
- Pest: not run. No API change.

### Open
- Throttled web start-up fails the 3 s target (11.4 s cold; L101). A performance pass is due before the final full run.
- About 130 fixed-palette colour uses remain in 29 files (L92). Convert them as screens are touched.
- 319 new Luganda placeholders (`docs/luganda-review.md`).
- Native iOS and Android, screen readers and the real API are not checked. The phone procedure is in MEASUREMENTS section 4.
- Autosave sends the whole document (L102, phase 4).
- npm audit: 7 advisories (L103).
- Fiscal-year naming when the fiscal year does not start in January (L94).
- Monthly tithe register history (phase 11).

## Branch `p2/structure` (PR 2B): CUC's structure managed by the IT admin, API part — ready for review

### Done
- **Dated placements (L17)**: tenant tables `church_placements` and `district_placements` (`from_date` inclusive, `to_date` exclusive or null), backfilled with one open row per church and district from the conference's earliest period start. `churches.district_id` and `districts.zone_id` stay as today's placement. `StructureTimeline` (scoped singleton, one query per conference and request) answers "churches of district D / districts of zone Z listed on T"; every period reader uses it: church grid, church monthly row, district overview and quarter, rows from data and prefill, church-level subjects, roster and report filters, dashboards (district, zone and church sums), church figures, reminders and overdue notices, the assembled Women's export, posting checks, registration and the directory.
- **Moves (L18, L62, L66, L67)** with `from_date` and a preview: refused before `min_date` (the start of the placement in force today, or the day after the latest period start with a sent report of anything the move touches); sent reports never rewritten; drafts of periods starting on or after the date follow (church-level drafts change subject, church rows move between district drafts with their values, the target draft is made when needed). A future-dated move is applied by `structure:apply-moves` (scheduled daily 00:05 conference time), audited `*.move_applied`.
- **Retire and restore (L19, L64, L68)** via `retired_on` for zones (station included), districts, churches and types; a district or zone with active children is refused. `churches.active` and `districts.status` are dropped (migration `2026_12_24_100003`, data moved to `retired_on`); both are still derived in every response.
- **Types (L20, L65)**: `structure_types` seeded with `organised` "Organized church", `company` "Company", `branch` "Sabbath School branch"; districts get an optional `type`. Keys immutable and never reused; retired types stay on records and cannot be chosen. `GET /i18n/en` includes `church_type.<key>` / `district_type.<key>`; English names are edited on the structure screen only (Luganda via translations); the i18n version changes with the types. `GET /churches` adds `meta.types` for pickers outside the console.
- **Admin console API** under `structure.manage` (`/admin/structure/*`, 20 routes): tree (with `on`, `include_retired`, `search`), zones and stations (second station: `409 structure_warnings` until acknowledged, L22), districts, churches (location and contacts, L69), types, move preview and move, retire preview, retire, restore, per-item history with placements and named before/after (L21). Officers rename churches and (new `PUT /districts/{id}`) districts; pastors keep their own district's register; all write before/after audits.
- **Registration (D24, D25, D39)**: `GET /directory/registration` lists only zones, districts and churches listed today, with churches per district; `POST /auth/register` takes an optional `church_id` for associate pastors (validated: listed in the chosen district today, else `422 church_not_in_district`), required as before for treasurers.
- Migrations `2026_12_24_100001`–`100004` (reversible, frozen constants, run only on `cuc_v3_testing_2b`; not on `cuc_v3`, `cuc_v3_demo` or `cuc_v3_testing`). `DemoReset` clears the new tables; `StructureTypesSeeder` seeds fresh installs and the demo.

### 2B review fixes (review of 54611d8; Lead decisions L81–L86)
- **My Forms and the summary** match reports by `subject_key` (a district that moved zone keeps its report of a period that started before the move); a period with no report is left out when the subject is not listed on its start. `SubmissionService::draft` finds the existing report by `subject_key` and creates with a unique-key retry (no `firstOrCreate` on district and zone).
- **Renames** are checked against every parent the church or district has from today on (pending moves included); **move previews** run the name check (`refusal` `church_name_taken` / `district_name_taken`). **`structure:apply-moves`** runs hourly (L84), applies each item in its own transaction (a failure is logged with ids and error class and retried next run), and audits `from_date` = the placement's start.
- **`PUT /churches`** is one transaction (a refused move or retirement saves nothing). `active: false` on a church retired from a later date moves the date to `suggested_date` (`retireFromSuggested`, also used by the import); `already_retired` only when retired on or before the date.
- **Import**: the dry run is the commit rolled back, so it refuses exactly what the commit refuses; each row is applied on its own (`error_codes` per row, skipped by the commit). Batch mode (`StructureService::batch`): new churches' draft rows are added once per draft at the end, the epoch is read once; the `churches.import` audit adds `drafts`.
- **L81** church `contact_*` only for `structure.manage`, officers, the church's district pastors (district and associate) and its treasurers (`StructurePresenter` takes the viewer; null for everyone else, and for a presenter without a viewer).
- **L82** church counts: `church_count.<key>` for every church type, `congregations` = every listed church; church type key `congregations` reserved. Seeded form prefills (`district_monthly`, `development_h`, `personal_ministries_q`) resolve as before.
- **L83** no new work on retired structure: new draft `422 subject_retired`; new posting `422 item_retired` (PostingService, so the admin form, transfer, user and org screens); treasurers' default church for new work is one listed on the date; to-fix code `post_retired`; a listed church or district may only be created, moved or restored under a parent listed for good from that date (`parent_retired` also for a parent retiring later).
- **L86** restoring an item whose `retired_on` is still in the future cancels the retirement (`<kind>.retire_cancelled`, rows back in drafts). L85 is app side (recorded in the contract).
- Smaller: dashboard keeps its own placed-district rows (models unchanged); history names preloaded (one query per kind); preview submissions read in one query; reminders' church-level recipients and the overdue sweep's zone leader follow the period's structure; `100003` `down()` documents `curdate()`; `NoHardCodedConferenceValuesTest` accepts `StructureTimeline::today()` (self-test extended); the contract's history action list no longer names `churches.import`.
- Tests: `tests/Feature/Phase2StructureReviewTest.php` (new, 27 tests through real flows). Full suite on the isolated `cuc_v3_testing_2b` (`php vendor/pestphp/pest/bin/pest --configuration=phpunit.2b.xml`, `timeout 6000`), one run of the whole suite: **518 passed, 0 failed** (4804 assertions, 1788 s). Pint clean on touched files; `composer audit`: no advisories.
- **Tests run on a fixed date (D55)**: `Tests\TestCase::setUp()` travels to `TestCase::SUITE_NOW` (2026-11-15 10:00 Africa/Kampala) before the app boots, so the one-off seed (periods, form versions, governing form shape) and every test run on that instant; `travelBack()` returns there, never to the real date. Env `CUC_TEST_NOW` (e.g. `2027-03-15`, `2031-06-15 08:30`) shifts it to prove nothing depends on it. Tests that assert the 2026 rules (church_monthly monthly, quarterly "monthlies first") or the 2027 switch are pinned with `$this->onDate(TestCase::BEFORE_2027)` (travels, makes that year's periods, dates seeded versions no later, syncs form shapes): whole files `DistrictReportsTest`, `Forms/BlocksAndDerivedTest`, `Forms/SecretaryStatsPipelineTest`, `WorkflowScopeTest`, `Phase1Test`, `Phase1CoverageTest`, `Phase1RulesTest`; single tests in `Forms/SubmissionPipelineTest` (2), `Phase1LeadFixesTest` (4), `Phase1ReviewFixesTest` (7), `Phase2StructureReviewTest` (3), `Phase2StructureTest` (3). Found by the freeze: the district overview's month chips counted 12 only in December (now the open month). Runs on `cuc_v3_testing_2b`: one full run at the default date before D85, **517 passed, 1 failed** (the month-chip test, then fixed); a full run at 2027-03-15 with no pins yet, 455 passed, 63 failed (all in the files pinned above; every other file passed); then targeted runs (D85) of the 13 changed files plus `QueryBudgetTest`, `Phase2SettingsTest`, `Auth/TemporaryPasswordTest`, `FormDesignTest`: default date **271 passed**; 2027-03-15 270 passed, 1 failed (the weekly-periods test met 2028 periods already seeded, now made fresh in the test; that test then passed at the default date and 2027-03-15); 2031-06-15 **271 passed**. The final full run should watch the files not run since the pins: `AdminOverviewTest`, `ExportTest`, `PreferencesSearchTest`, `AttachmentTest`, `MonthlyFinancialTest`, `SectionVisibilityTest`, `ChurchRegisterTest`, `ChurchImportTest`, `Forms/*` other than the three above. Production code on database time: `announcement_reads.read_at` is filled by the column default (`CURRENT_TIMESTAMP`, the database server's clock), not by the app; migration `2026_12_24_100003` `down()` uses `curdate()`.

### For the app (app/)
- Shapes in `API_CONTRACT.md` "Phase 2B: structure". Since the contract commit `d3651d0`: previews add `refusal` (error code or null); `GET /churches` adds `meta.types {church: [{key, name, retired_on}], district: [...]}`; history `before`/`after` add `district`, `zone`, `type_name` beside the ids; `POST /auth/register` accepts `church_id` for `associate_pastor`; the error data (`min_date`, `blocked_by`, `count`, `items`, `warnings`) is in `error.details`.
- Phase 1's `PUT /churches` `active` / `district_id` (no date) now use `suggested_date` (first of this month, or `min_date` if later), so earlier months keep the church where it was.
- Review fixes: church `contact_name` / `contact_phone` / `contact_email` may now be null for readers who neither maintain nor oversee the church (L81: show nothing, do not treat null as "no contact recorded" for those readers). New codes: `422 subject_retired` (new draft), `422 item_retired` on postings, `refusal` `church_name_taken` / `district_name_taken` in previews, to-fix code `post_retired`, history action `<kind>.retire_cancelled`, import rows `error_codes`. Restore on a future retirement cancels it (L86); move targets and parents exclude any item with a `retired_on` (L85).

### Tests
`tests/Feature/Phase2StructureTest.php` (new, 16 tests, 433 assertions): placements backfilled and grids unchanged when nothing moves; a church moved from a date is in the new district's grid from that date and in the old one's before; sent reports keep their district and values, drafts follow with their row values, back-dated moves refused (`date_too_early` with `min_date` and `blocked_by` in `error.details`); future-dated move applied by `structure:apply-moves` (idempotent, audited) and the command is scheduled; district move between zones; retire hides from new periods and keeps past reports readable, restore; district/zone with active children refused; types (seeded names, new, retired stays on records, cannot be chosen, `/i18n/en` terms, district types, `GET /churches` `meta.types`, named history); English type terms refused in translations, Luganda saved; second station warning; tree (search, retired on request) and history; permissions (IT admin, officers rename only, pastor own district, director and treasurer refused); associate pastor's church at registration; the app's console calls in the documented shapes; tenant scoping. Existing tests updated for the dropped `active`/`status` columns (`ChurchRegisterTest`, `MonthlyFinancialTest`, `QueryBudgetTest`, `WorkflowScopeTest`); `QueryBudgetTest` now forgets the structure memo before each measured request (as a fresh production request does); budgets unchanged.
Run on the isolated `cuc_v3_testing_2b` (`php vendor/pestphp/pest/bin/pest --configuration=phpunit.2b.xml`; `artisan test` always adds `phpunit.xml`). The database server was shared with another suite running on `cuc_v3_testing`, so the full suite did not fit in one 3000 s run: run 1 (whole suite, `timeout 3000`) **333 passed, 0 failed** before the timeout; run 2 (the 12 remaining files) 149 passed, 8 failed (test queries on the dropped `districts.status`, a test helper reading a scoped relation, two query-budget counts from the memo kept between test requests); run 3 after fixes (`QueryBudgetTest`, `WorkflowScopeTest`, `Phase2StructureTest`) 47 passed, 1 failed (a real bug: previews failed on a plain collection, fixed in `StructureRules::describe`); run 4 `Phase2StructureTest` **16 passed**. Every test passed in its latest run; no single green run of the whole suite. Pint clean on touched files; `composer audit` clean.

### Open
- **2027-rule workflow tests.** The main workflow tests (send, return, receipts, dashboards, church grid) run on the 2026 rules (`onDate(BEFORE_2027)`). From 2027 CUC runs `church_monthly` quarterly with the `after_period_end` send gate, covered only by a few tests. Add 2027-rule versions of the main workflow tests in a later phase, then consider moving `SUITE_NOW` after the switch.
- `announcement_reads.read_at` is filled by the database clock (column default), not the app; set it in `AnnouncementController::read` (phase 9, announcements).
- Final full run (D85) to watch: files not run since the fixed date went in (`AdminOverviewTest`, `ExportTest`, `PreferencesSearchTest`, `AttachmentTest`, `MonthlyFinancialTest`, `SectionVisibilityTest`, `ChurchRegisterTest`, `ChurchImportTest`, the other `Forms/*`).
- Proposed Lead decisions L62–L73 (contract) and L63 revised (phase 1 routes take `suggested_date`, not `min_date`) for the owner's review.
- Giving access (D2/D24/D51) for a moved church follows the church's current district (phase 1 rule), not the period's.
- A retired church's own church-level drafts stay (they are its records); the district draft row leaves.
- A church row moved into a district draft keeps its values; for a church that only gets a skeleton row (new, restored, or moved without values) carry-forward from last month is blank.
- Zone drafts' `districts_in_zone` prefill is not recalculated on a district move (follow-up).
- Review open items: cancelling a future retirement (L86) still checks the parent (`parent_retired`) so a church cannot outlive its district; the Lead may want that relaxed. `POST /admin/reminders` for a church-level form still lists districts (phase 1 behaviour, not changed). Retired-structure refusals use the retirement date and the placements on the period's start, so a district created from a later `from_date` also answers `subject_retired` for earlier periods. Test calendar: `church_monthly` becomes quarterly from 2027-01-01 (its definition's `applies_from`); `Phase2StructureTest` and `Phase2StructureReviewTest` draft it for the current month, so from January 2027 those tests need a monthly row form or a pinned date (follow-up).
- `RBAC_MATRIX.md` (Lead's file): no new permission; `PUT /districts/{id}` uses `structure.manage` or `structure.rename` + `reports.view.all`.

## Branch `p2/settings` (PR 2A): CUC settings without code, API part — ready for review

### Done
- **Settings registry** (`App\Support\Settings\Registry`, L2): 27 typed keys in 8 groups (organisation, calendar, money, languages, dashboard, exports, session, backups), neutral defaults only; values in `settings` rows (plus the existing `conferences` columns for name, logo, language and currency). `Settings` reads each conference's rows once per request; every write goes through `SettingsService` (all or nothing, one `settings.update` audit entry per changed key with `key`, `old`, `new`, and `applies_from` for next-period keys). CUC's values: data migration `2026_12_23_300002_write_conference_settings.php` (existing databases) and `ConferenceSettingsSeeder` (fresh installs, demo).
- **Endpoints** (all in `API_CONTRACT.md` "Phase 2A"): public `GET /config` (signed-in block with a valid approved token, also on a temporary password) and `GET /i18n/{locale}` (ETag, 304), throttle `config` 60/min/IP; `GET/PUT /admin/settings` (adds `groups` and `PUT {values}`; the phase 1 `settings` object and shortcut fields kept); `POST/DELETE /admin/settings/logo`; `GET/PUT /admin/translations`.
- **Calendar**: `ConferenceClock` (timezone `calendar.timezone`, CUC `Africa/Kampala`) replaces every inline zone name in `app/` (13 files) and the scheduler; `config('app.timezone')` stays UTC. `calendar.week_start` and `calendar.fiscal_year_start_month` apply from the next weekly / annual period: later generated periods are re-dated, or `422 period_in_use` when one has a report or waiver; a fiscal change leaves one short transition year. Annual periods follow the fiscal year; "Baptisms this year" on the dashboard is the fiscal year (January: unchanged). Idle timeout from `session.idle_timeout_minutes`.
- **Money**: dashboard unit is the conference currency; `GET /config` gives code, symbol, decimals from `currencies`; UGX denominations from the paper (L5); `money.fund_columns` validated, empty, read by nothing yet (L4).
- **Figure sources (D81, L9)**: `dashboard.figures` names the form and field of `membership`, `baptisms`, `seventh_sabbath`, `tithe_received`, `tithe_remitted` and the report forms `statistics_report`, `church_grid`, `presidents_report`, `district_monthly_report`; `DashboardService`, `ChurchFiguresController`, `DistrictReportsController` and `SubmissionService` read them. `exports.assembled_forms` drives `GET /forms/{key}/periods/{period}/assembled.*`. The quarterly `send_gate_monthly_forms` is a stored policy row (code default now `[]`). **Identity proven**: 93 responses (`/dashboard` for every period and zone, `/reports/districts`, district overview, church grid, quarter, church figures, `/my/forms`) for the president, a zone leader, a district pastor and a departmental director on `cuc_v3_demo` are byte-identical before and after (new migrations run there with `--path`; not on `cuc_v3`).
- **Translations (L10–L13)**: tenant table `translations` (migration `2026_12_23_300001`, generated `scope_key`, unique with `alive_key`); `term` namespace complete in English (code defaults, department names), other languages saved values only; form labels by label path as an overlay on `GET /forms/{key}`, `GET /submissions/{id}`, the intervention view, PDF, Excel and the assembled export (`?locale=en|lg`, default `en`); published versions never change.
- **D80 moves**: conference name, letterhead lines, logo (uploaded file now really printed; bundled logo as fallback), office-use label and footer with `{short_name}`/`{name}` tokens, level names in prints from terms, reference prefix `org.reference_prefix` (issued references unchanged), backup file prefix and retention, church-import sample row from the conference's first zone and district. Logo upload accepts PNG, JPEG, WebP only (SVG refused; an old SVG logo is ignored). `submission.department` adds `key`.
- **Grep test** `tests/Unit/NoHardCodedConferenceValuesTest.php`: no D80 string or form-key literal in `api/app`, `api/resources/views`, `api/routes` (allow-list empty).

### For the app (app/)
- `GET /config` and `GET /i18n/{locale}` as documented; `logo_url` is absolute or null; `organisation.letterhead` added; `signed_in` adds `calendar.cycles`, `denominations`, `fund_columns`.
- Settings screen: read `groups[].items[]` (`type`, `value`, `default`, `applies`, `pending`, `options`); save with `PUT /admin/settings {values: {key: value}}`; errors come as `details[].field = "values.<key>"`; show `pending.applies_from` for week start and fiscal year; handle `422 period_in_use`.
- Translations screen: `GET /admin/translations?namespace=app|term|form&form_key=&search=&missing=1`; `PUT {namespace, form_key?, locale, entries}`; for `app` the server only knows overrides, so "missing" is computed against the bundles (L13).
- Prints: pass `?locale=lg` to PDF/Excel/assembled when the user wants Luganda.

### Tests
`tests/Feature/Phase2SettingsTest.php` (new, 20 tests): `GET /config` public, signed-in, bad token and temporary password; `GET /i18n` complete English terms, ETag/304, unknown locale; registry list, all-or-nothing saves, audit with old and new, officers refused; letterhead and wording in `/config`, the PDF and the Excel view; unchanged default prints; a level name in `/i18n` and prints, Luganda falling back to English; form-label overlay on the form, the report and the print with no new version; a figure source moving the dashboard figure and bad sources refused; currency unit; assembled-export setting; fund columns and denominations; logo SVG refused, PNG absolute URL; idle timeout; conference clock; reference prefix; import template; department key; week start and fiscal year from the next period (and refused when a later period has a report). `tests/Unit/NoHardCodedConferenceValuesTest.php` (new, D80 grep). Full suite **459 passed** (3721 assertions, 1710 s) on `cuc_v3_testing` (run with `timeout 3000`: the suite takes longer than 1500 s); Pint clean on touched files; `composer audit`: one advisory (Open). Identity diff on `cuc_v3_demo`: 93 of 93 responses byte-identical.

### Review fixes (2026-12-24, API side)
- **B1**: the PHP backup dumper's header and the temporary-password email name `org.app_name` (one-line settings now refuse control characters, and the dumper strips them too, so an app name can never end the SQL comment line); the email gives the conference timezone (`:timezone`, from `ConferenceClock`) instead of "(Kampala time)". The D80 grep now also scans `api/lang` and `api/config` and refuses `Central Uganda`, `CUC Reporting`, `'CUC'`, `"CUC"`, `Kampala Central`, `Kampala time` (allow-list still empty).
- **B2 (L55)**: `MetricFields::of()` records for each metric field its type, its label and where its total is read: `scalar` (read with `row_key IS NULL`), `total` (a table column with a totals row, read from `_totals`) or none (a column without totals: refused on PUT and never offered). `FigureSources::row()` returns null for a scalar field; every `DashboardService` total read uses `whereNull` for it. `GET /admin/settings` sends the eligible `fields` / `forms` with `dashboard.figures` and the zone forms with `exports.assembled_forms` (contract committed first, `p2: contract: figure field options`).
- **S1**: weeks are continuous by construction (`FiscalCalendar::week`: a week starts the day after the previous one ends; the rule is the one in force on its Sabbath). The week a change takes effect is 8 days (Sunday → Monday rule) or 6 days (Monday → Sunday rule); `applies_from` is that week's first day (`FiscalCalendar::nextWeekStart`).
- **S3**: `App\Exports\TextSafeValueBinder` is the Maatwebsite `value_binder.default` (new `config/excel.php` with only that key): text stays text (quote prefix for `= + - @`), no cell is ever a formula, plain unsigned counts stay numbers.
- **S4 (D82)**: every calendar "today" in `api/app` comes from `ConferenceClock` (form periods, My Forms, `Period::latestStartedByCycle`, dashboard, form builder, profile summary incl. "submitted this year" and "last sign-in", overdue sweep, admin overview, delegations in scope, due-soon status, period generation year, reminder and backup-reminder keys). A second grep test refuses `now()->toDateString()`, `now()->year`, `today()`, `Carbon::today()` and the like in `api/app` (allow-list empty). Stored times stay UTC.
- **S6**: the filled reference prefix is at most 32 characters (PUT refuses a longer one; a later rename cuts it).
- **S7**: the district quarter tab reads `send_gate_monthly_forms` (cycle policy for `missing_months`, each form's own policy for `blocked`), the same rule as the send gate.
- **S9**: logo `dimensions:max_width=2000,max_height=2000`; the old file is deleted after the DB update (the new file is deleted if the update fails); DELETE updates and audits in a transaction, then deletes the file. Data step `2026_12_24_300003_clear_svg_logos.php` clears SVG logos and deletes their files (update only, `down()` no-op).
- **S10**: `DATABASE_SCHEMA.md` documents that `300002`'s `down()` also removes values the IT admin saved later for those keys.
- **Nits**: removed `Registry::has()`, `Registry::publicKeys()`, `Registry::TOKENS`, `Settings::stored()`; `PaperData::build()` uses `inLocale()`; `Registry::all()` and the timezone list are memoised; the assembled export's "All zones" comes from `cuc.print.all_of`; cancelling a pending next-period change audits `{old: <pending>, new: <in force>, pending_cancelled: true}` (never old == new), replacing one adds `pending_replaced`, saving the pending value again writes nothing.
- **Tests added**: figure reads through real submissions (`Calculator` + `SubmissionService::writeMetrics`, no hand-made `_totals`): a table total and a scalar field, refused column without totals and row on a scalar; the offered options equal what PUT accepts; both week-start directions with no gap or overlap; fiscal year changed twice and back to January (audits); `/config` for pending and suspended accounts and a demo-conference token; `/i18n/lg` 404 when Luganda is off; `translations_version` after a department rename; reference prefix length; logo dimension limit, old-file removal, DELETE audit; SVG data step; Excel cells `=1+1`, `+1`, `-1`, `@x` and a form label stay text, `7` a number; email app name and timezone; quarter tab following the policy (`DistrictReportsTest`); clock grep.
- **Proof**: full suite **475 passed** (4025 assertions, 3666 s; run with `timeout 6000` because the 2B suite shared the database server, the 3000 s run timed out at test 336 with no failure), then `Phase2SettingsTest`, `BackupTest`, `AdminTest`, `Phase1ReviewFixesTest` and `tests/Unit` again after the last change (control characters): **177 passed** (973 assertions, 2675 s). Pint clean on every touched file; `composer audit` clean. Dashboard identity on `cuc_v3_demo`: the 93 responses of the four demo roles taken with the code before these fixes and after, at the same hour (02:00–02:20 EAT, inside the midnight–03:00 window), are 92 byte-identical; the 93rd is the departmental director's `403` on `/reports/districts`, whose debug trace differs only in line numbers and the script path. No migration was run on `cuc_v3` or `cuc_v3_demo`.

### Open
- Proposed Lead decisions (D84) taken in this work: see the PR description and the backend report (print language defaults to English; translations use `settings.manage`; English department names stay on the departments screen; demo conference short name `DEMO`; week start choices `sunday`/`monday` with a one-day gap or overlap at the change; fiscal transition year).
- `composer audit`: the `spomky-labs/pki-framework` advisory (PKSA-5fcg-ymjr-sx1z) was fixed by the patch update to 1.6.5 (commit `e854e95`, L54); audit clean.
- `RBAC_MATRIX.md` (Lead's file): translations admin uses `settings.manage`; no new permission.
- Per-church figures (`GET /reports/church-figures`, the dashboard's per-church lists) read church rows only, as before: a figure pointed at a scalar field of a district form has a conference/zone total but no per-church values (there are none to read). Fine for CUC's sources (all table totals).
- Test runs: `BackupTest` and `Phase1ReviewFixesTest` restore into fixed scratch databases (`cuc_v3_restore_test`, `cuc_v3_restore_rf`); two suites on the same server at once (main and 2B) can wait on each other there (one test took 756 s). A per-run name would remove the wait; not changed here. Those two tests (and any test running DDL on the test connection) also end the test transaction, so Laravel's `RefreshDatabase` migrates the whole database again before the next test (about 5 minutes each on this machine); that is most of why the suite now takes about an hour. Moving the scratch restore to a second connection would avoid it.

## Branch `p1/data-model`: dashboard and list performance — ready for review

### Done
- **No query per form, period, district or zone** on `GET /dashboard`, `GET /my/forms`, `GET /me/summary` and `GET /submissions` (responses unchanged: every response for the four demo roles is byte-identical before and after on `cuc_v3_demo`). `DashboardService` reads the conference's forms, districts, zones and quarterly periods once per request and answers every count and sum with one grouped query; `Period::latestStartedByCycle()` finds the current period of every cycle in one query; My Forms and the profile summary read all the caller's reports in one query.
- **Reporting policies**: `ReportingRules` reads each policy key once per request (all rows of the key, newest first) instead of two queries per form and period; a policy row saved, deleted or restored through the model clears the memo.
- **Postings memo**: `User::withPostingMemo()` reads the user's current postings, delegations and seats once while a read-only endpoint runs (dashboard, My Forms, profile summary); outside it every call reads the database as before.
- **Index**: migration `2026_12_23_200001_add_aggregate_index_to_metrics.php`, `metrics_aggregate_index (conference_id, form_id, field_key, row_key, period_id, district_id, deleted_at, value_num)`; the dashboard sums are answered from the index alone (EXPLAIN: `Using index`). Reversible. Run on `cuc_v3_demo` only (with `--path`); not on `cuc_v3`.
- Queries per request on `cuc_v3_demo` (before → after): dashboard president 138 → 21, district pastor 165 → 24, departmental director 77 → 23, zone leader 139 → 22; reports list 24–44 → 17–19; My Forms 22–117 → 9–16; profile summary 23–88 → 10–12. Rows read by InnoDB per dashboard: about 23,000–25,000 → 750–2,900. DB time per dashboard with a warm cache: 45 ms president, 36 ms district pastor, 90–290 ms zone leader (the old code took 4.2 s for the president with the index in place); with a cold cache on this machine the times are disk reads (see Open).

### Tests
`tests/Feature/QueryBudgetTest.php` (new): the dashboard for the four roles stays within 25 queries and does not grow when forms (with their own due rules), districts, reports and figures are added; My Forms, the profile summary and the reports list likewise (20); figures, counts and due dates of the batched code checked. Pest **438 passed** (3533 assertions, 1695 s) on `cuc_v3_testing`; Pint clean on touched files; `composer audit`: no advisories.

### Open
- The local MariaDB has the XAMPP default `innodb_buffer_pool_size` of 16 MB, smaller than `metrics` and its indexes (about 23 MB on the demo copy), and the test suite rebuilds share the same server, so query times on this machine are mostly disk reads. Worth checking the production host's buffer pool size.
- `GET /me/summary` "reports due" looks up the caller's report without the church (`church_id`) filter that My Forms uses, so for a church-level form with several churches it may pick another church's report. Unchanged here (results kept identical); a fix would change the count.

## Branch `p1/data-model`: password rule and temporary-password follow-ups (D77, D78, D79) — ready for review

### Done
- **D79 password rule** (`App\Support\Rules\PasswordRule`): 8 to 12 characters (characters, not bytes; 72-byte bcrypt ceiling kept), at least one letter and one number, on every endpoint that sets a password (`POST /auth/register`, `POST /auth/reset-password`, `POST /auth/password`, `POST /admin/users`, `POST /admin/users/{id}/reset-password`). Limits in config `auth.password_min_length` / `auth.password_max_length` (env `AUTH_PASSWORD_MIN_LENGTH` / `AUTH_PASSWORD_MAX_LENGTH`, defaults 8 / 12). Each `422 validation_failed` message states the whole rule (exact texts in `API_CONTRACT.md` "Password rule (D79)"). Sign-in applies no rule: longer passwords set before D79 keep working.
- **Generated temporary passwords**: 12 characters from letters and digits without `0 O o 1 l I`, at least one of each, from PHP's `Random\Randomizer` (CSPRNG); no more `Tmp-` prefix.
- **D77**: data migration `2026_12_23_100002_expire_pre_d76_temporary_passwords.php` sets `password_temporary_until = now + auth.temporary_password_hours` for flagged accounts with no expiry (soft-deleted included; `down()` no-op).
- **D78**: already the behaviour (expiry fixed when the IT admin sets the password); now asserted by a test.
- **Review nits**: `API_CONTRACT.md` admin table row for `POST /admin/delegations` matches the detailed section; `POST /admin/delegations` refuses a `requested_by` officer whose account is not approved (`422 requested_by_not_active`, field `requested_by`); the "all forms" wording in the `delegation_granted` notification is the lang key `cuc.delegation.all_forms`.

### For the app (app/)
- Client-side checks should follow 8 to 12 characters with a letter and a number (register, reset, change, admin create/reset); show the server `error.message` as is. Sign-in must not check length.
- Handle `422 requested_by_not_active` on the delegation form (field `requested_by`).

### Tests
`tests/Feature/Auth/PasswordRuleTest.php` (new), `TemporaryPasswordTest.php` (D77, D78), `Phase1ReviewFixesTest.php` (delegation officer status, all-forms wording), updated passwords in `AdminTest.php`, `PasswordResetTest.php`, `RegistrationTest.php`.

### Open
- The seeders' throwaway passwords (`Phase1-Throwaway1`, 17 characters) are set directly, not through the rule; they still sign in, but a user cannot choose such a password again. Left as they are; the Lead may want them shortened (the seeder prints the password it sets).

## Branch `p1/temp-passwords` (stacked on `p1/data-model`) — ready for review

### Done (D76)
- **API**: migration `2026_12_23_100001_add_password_temporary_until_to_users.php` (`users.password_temporary_until`, reversible). Every password the IT admin sets (`POST /admin/users`, `POST /admin/users/{id}/reset-password`, which now accepts an optional chosen `password`) is temporary for 72 h (config `auth.temporary_password_hours`), audited `auth.temporary_password_set` (by whom, reason, expiry; never the password) and emailed to the user, queued after commit, without the password (`TemporaryPasswordNotification`). Sign-in with it is audited (`auth.login` `meta.temporary_password`); after expiry `401 temporary_password_expired` (audited, only after the right password). While it is in force, middleware `password.changed` (prioritised before route-model binding) lets through only `GET /me` (minimal profile, empty lists), `POST /auth/password` and `POST /auth/logout`; everything else, `GET /me/summary` and `PATCH /me/preferences` included, is `403 password_change_required`. `POST /auth/password` (`PasswordChangeService`) clears the flag and expiry, revokes the other tokens, clears the sign-in lockout, refuses the same password (`422 password_unchanged`), is throttled (6/min per account) and audits `was_temporary`. Self-service reset clears the expiry too and never sets one.
- **App**: `lib/session.ts` (`homeFor`, the `password_change_required` signal); the API client signals any `403 password_change_required` and the auth provider flags the session, so the shell routes to "Choose a new password" from any screen; the screen (`app/change-password.tsx`) cannot be skipped (no back gesture, guard redirects, only "Sign out"), shows who is signed in and when the temporary password expires, words the known errors in i18n, matches the sign-in screen (logo, language and theme toggles, glass card, light/dark). Sign-in words `temporary_password_expired`. Push registration waits until the password is changed. Strings in `en.json`/`lg.json` (Luganda: English placeholders listed in `docs/luganda-review.md`).

### Tests
See the branch report: `tests/Feature/Auth/TemporaryPasswordTest.php` (Pest) and `app/tests/session.test.ts` (Vitest).

### Open
- ~~Accounts flagged with `must_change_password` before D76 have no expiry~~: resolved by D77 (migration `2026_12_23_100002`).
- ~~The expiry runs from when the temporary password was set~~: confirmed by D78.
- The admin app screens (`features/admin`) do not yet show `temporary_password_expires_at` or offer a chosen password on reset; the API accepts both.

## Branch `p1/data-model` (phase 1: data model and permissions) — ready for review

### Done
- **Roles and grants** (D19, D37, D62): `system_owner`, `it_admin`, new `church_treasurer`; grant table in `api/app/Support/Access.php`, synced so removed grants are revoked. Officers lose user management, admin screens and the audit log (N9 toggle `Access::OFFICERS_READ_AUDIT_LOG`); the IT admin sees no report content (metadata index + audited, time-limited interventions only, names masked, D69).
- **Postings for every post** (D24, D31, D38, D40, D63): district, church (treasurers), zone, unit (departments and officer offices); warnings to acknowledge instead of hard limits, "postings to fix", transfer tool, `postings:expire`.
- **Recipients** (D27, D64, D74): `form_audiences` with section routing; only recipients return, receive, review, waive and approve interventions; per-unit receipts with auto receipt on first open (D75, `CUC_AUTO_RECEIPT_ON_OPEN`, default on).
- **Reports**: church-level subject, D66 draft merge (`409 draft_conflict`, `draft.merged`), one sender (`409 already_sent`), send gate and due/reminder rules from effective-dated `reporting_policies` (D33–D35), edit window and edit requests (D26, D35, D50), treasury sign-off (D3), giving visible only per D2 with one audit per read.
- **Reminders**: every day of the policy window (or every N days / listed weekdays), waived subjects skipped.
- **Announcements**: audience kinds, inbox filtering, edit/hide/delete.
- **President's report** (D70, D72): `church_monthly` v2 quarterly from 2027-01-01 (quarter-neutral headings); v1 in `api/database/forms/history/` governs 2026; key unchanged.
- Docs: `DATABASE_SCHEMA.md`, `API_CONTRACT.md`, `RBAC_MATRIX.md` change logs; D75 in `DECISIONS.md`.

### Review fixes (2026-12-23)
- **Security**: the IT admin and system owners can no longer reach report content or giving through a delegation, an officer-assistant seat or a posting (`422 it_admin_role_conflict`, `posting_self`, `assistant_self`, `delegation_to_self`); delegations held by an admin give nothing. Delegations name the officer who asked (`requested_by`, migration `000017`), are district-only and dated. Staff list scoped to the conference. Change history and attachments follow section routing; giving reads in history, preview and attachments are audited. Treasurer claims are refused only by the pastorate. Unpublished announcements stay private. The assembled Women's Ministries export follows Seen by.
- **Rules**: office postings take `holder` only, departments `director`/`member`; overlap warnings use the posting's own dates; ending the last holder warns `post_vacant`; users and moves return their warnings and moves go through the postings rules. Weekly (per Sabbath) and annual periods; every `due_on` from the cycle `due_rule` policy. The settings screen writes policies (no silent no-op); an emptied reminder list switches reminders off (also in migration `000013`). `forms.due_rule` no longer read; builder publish syncs `filler`/`requires_sign_off`, validates `applies_from` and stores the due rule as a policy. Label tokens filled in PDF/Excel. The President's report counts only departmental reports, and in the quarterly version only the quarter's. `draft.merged` text renders. Legacy announcements to renamed roles reach them. A no-op edit is `422 no_changes`.
- **Data/performance**: memoised policy lookup (no N+1), one reminder dedupe query per sweep, eager loads for `mine()` and lists, receipt row lock, PHP backup dumper skips generated columns (dumps restore), unique keys on `form_audiences`/`reporting_policies` use generated non-null keys, phase 1 migrations no longer read app code (frozen constants and `database/data/p1/form_routing.2026-12-22.json`), dead relations and support-window comments removed.
- `league/commonmark` 2.11.1 (`composer audit` clean).
- Tests after the review fixes: Pest **346 passed** (1852 assertions, 1469 s) on `cuc_v3_testing`; new `tests/Feature/Phase1ReviewFixesTest.php` (26) and `Phase1CoverageTest.php` (18, the DESIGN 10.3 gaps of review F15: grant table for every role, district_monthly section routing, Edited footer, zero-hour window and snapshot, the other sender after `already_sent`, station director). `composer audit`: no advisories.

### Lead follow-ups (2026-12-23)
- **Security**: `POST /admin/users` no longer assigns `officer_assistant` or `delegated_user` (seats only through `/admin/assistants` and `/admin/delegations`; update and posting take no role). The `officer_assistant` role fails closed: with no live `officer_assistants` row (never seated, or revoked) it grants nothing; grants from the user's other roles are unaffected.
- Edit history (DESIGN 6.2): an edit also writes one `submission_changes` row per recalculated, defaulted or derived path whose value changed, in the same revision; section and giving rules apply to them.
- `%`, `_` and `\` in `/staff` and `/admin/users` search are literal (escaped). The automatic receipt on open is skipped quietly when the report is returned under the lock (the GET still answers). The PHP dumper skips only real generated columns (`STORED|VIRTUAL|PERSISTENT GENERATED`, not `DEFAULT_GENERATED`). A granted delegation notifies the officer in `requested_by` (`delegation_granted`, audited in `delegation.create` `notified`, D67). Overview and profile user counts are the caller's conference only.
- **Approved by the Lead** (2026-12-23): (a) `weekly` and `annual` cycles in the definition schema, `POST /design/forms` and the builder validation (D59, D32/D39); `GET /forms?grouped=1` adds weekly/annual groups only when used. (b) F10 split: the quarter window for the quarterly `church_monthly` version only; v1 2026 keeps the calendar-year window (test added). (c) D31 warnings on users/create and users/posting stay returned for information (no 409).
- App follow-ups (owned by the frontend): drop `officer_assistant` from the create-user role picker in `app/src/app/(app)/admin/users.tsx` (keep it as a list filter); `weekly`/`annual` in `app/src/app/(app)/forms/index.tsx` `CYCLES` and in `periodShort`/`periodLabelKey` of `app/src/app/(app)/reports/index.tsx`; the `delegation_granted` notification type; `submission_changes` rows for derived paths in the history view. The TS form engine does not validate `cycle`, so no engine change is needed.
- Tests: Pest **361 passed** (1932 assertions, 1519 s) on `cuc_v3_testing`; new `tests/Feature/Phase1LeadFixesTest.php` (15); `Phase1Test` edit test now expects the named path and its total (`a.a1`, `a.a4`); `TestCase::makeUser("officer_assistant")` seats the assistant like `/admin/assistants`. Pint clean on touched files; `composer audit`: no advisories.

### Tests
Pest **302 passed** (1626 assertions, 1016 s) on `cuc_v3_testing` with `php artisan test --compact`; new `tests/Feature/Phase1Test.php` (25) and `Phase1RulesTest.php` (7); older tests updated to the phase 1 rules (IT admin instead of officers for admin routes, recipients only for return/receive, policy reminder window, Q4 2026 vs Q1 2027 send rule). `phpunit.xml` sets `memory_limit` 512M (the full run passed 128M late in the Excel exports). Pint clean on touched files; `tools/verify_forms.py`: 657 checked, 51 excepted, 0 problems. `composer audit`: 1 new medium advisory, `league/commonmark` < 2.11.1 (published 2026-12-22, not from this branch); fix with `composer update league/commonmark` in its own commit.

### Open
- Review follow-ups for the Lead: (1), (2) and (4) approved and done (see Lead follow-ups). (3) SEC-2: an officer confirming an assistant seat (DESIGN 1.3) is not built; the IT admin can no longer take the seat.
- App follow-ups from the review fixes: `POST /admin/delegations` now needs `requested_by` (an officer), `scope_type: district` and `expires_on`; the settings screen's reminder lists hold one value each and edit the monthly/quarterly/biannual policies from the next period; `warnings` on users, user posting and posting end; `422 no_changes` on edits.
- Not run on `cuc_v3`: migration 1 deletes permission rows and migration 7 drops a unique index; run `php artisan migrate` on deploy after a backup.
- Frontend (`app/`) follow-ups: renamed permissions and roles, removed support-access and reopen, officers lose admin screens, new endpoints (edits, edit requests, sign-off, interventions, postings, policies, audiences, treasurer registrations, staff).
- `womens_ministries_q` v2 (district level) definition; prefill from other reports and camp-meeting running totals (p4/p5).
- Luganda for the new strings.
- Lead approvals: church_monthly v2 JSON and history file, `tools/verify_forms_exceptions.json` edit, new definition keys (`personal_data`, `member_name`, `applies_from`, `filler`, `requires_sign_off`, tokens `{qs}`/`{qe}`).

### Frontend adaptation to phase 1 (app/)
- Permission names, `it_admin`/`system_owner`/`church_treasurer` roles, removed `reports.reopen`, `/admin/support-access` and reopen action; Admin nav and screens guarded by the IT admin permissions (officers keep `targets.manage`, announcements and reminders through their own screens).
- Report detail uses `submission.can.{return,receive}` (falls back to permissions) and lists per-unit `receipts`.
- `409 draft_conflict` on draft save: a per-field "theirs or mine" dialog (`features/forms/ConflictModal.tsx`); the choice is re-sent with `resolved_paths` and a fresh `base_version`.
- `409 posting_warnings` on zone-leader assignment: warnings dialog, then re-sent with `acknowledge_warnings`.
- Gaps (later phases): screens for edits, edit requests, sign-off, interventions, postings, policies, audiences, treasurer registrations, staff list; the `review` action; creating a `church_treasurer` in the user form; `all_postings` and `recipient_forms` are not read yet; `draft.merged` notifications show as plain notifications; posting_warnings is not handled on the registration approve or users/posting screens (approve no longer refuses). Offline queue replay does not handle `draft_conflict` (the conflict dialog appears on the next online save). Luganda for new strings is English placeholder (see `docs/luganda-review.md`).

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
