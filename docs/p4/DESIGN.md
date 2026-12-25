# Phase 4 design: form definition v2, paper-faithful rendering and print

Branch `p4/forms-v2`, stacked on `p3/design-system`. Requirement: `docs/AGENT_PROMPT.md` phase 4, with D3, D9, D10, D13, D22, D30, D36, D44, D45, D50, D53, D65, D71, D72, D80 and L44, L75, L102.

The owner asked the Lead to decide open questions himself overnight and record them (D84). Every L-number below is pending the owner's review. The "ask first" items of phase 4 (the schema diff, per-church entry, the quarterly prefill) are decided here as L107, L114 and L113. The paper P-questions that block new forms stay open, so those forms are built only as drafts (L117).

## 1. What exists (gap analysis, 24 Dec 2026)

- **Definitions:** 14 forms in `api/database/forms/`, with no schema version field.
  - The format is checked in PHP only: `Forms/Definition.php` and `DesignController::definitionIssues`.
  - The client types in `app/src/features/forms/types.ts` have drifted. `choice` is client-only, `single_choice` draws as plain text and `multi_choice` draws as single select.
- **Missing from the engine:**
  - field types: month, rating, checkbox group;
  - rules: conditional visibility, server-side checks of choice options, and enforcement of `zero: not_allowed`;
  - layout: column widths, dotted empty rows on print, repeated table headers, pages (D22), and a single entry-mode key.
- **Unread keys:** `visible_to`, `assigned_role` and `print.template` are read by nothing.
- **Versions:** old submissions are pinned to their `form_version_id`, and reprinting a v1 definition already works. No test proves that an old submission still renders.
- **Output:**
  - PDF and Excel come from one generic model, `Services/Export/PaperData.php`.
  - Field sections print as "Item | Value" tables, so the paper's own columns are lost.
  - Repeating tables print only filled rows, and headers do not repeat.
  - Every form prints a generic "Signature / Date / Official stamp" block, against D3.
  - A4 is hard-coded.
- **App:** a submitted report reflows through `FormRenderer`. There is no paper page, no zoom, no Print button and no rotate hint on it.
- **References:** reference numbers exist, but the sequence is `count()+1`, which is not safe when two reports are sent at once. There is no QR code and no verify route.
- **Paper forms with no definition:** Pastoral Performance Evaluation (D52, D60), the three Health forms (D56), the treasury forms (phase 11) and the Sabbath collections analysis (an output report, phase 11). The district-level Women's form (D36, D65) is still to do.

## 2. Lead decisions

**L106. Schema v2 is an extension of today's format with a version marker.**
- A definition carries `"schema_version": 2`. A definition without the marker is v1.
- One upgrader turns v1 into v2 when a definition is read: PHP `App\Forms\DefinitionUpgrader::toV2()`, mirrored in TypeScript.
- Every reader (engine, checks, print, app) sees only v2.
- Stored `form_versions.definition` rows are never rewritten (D45), so every old submission keeps rendering with the version it was filled on.
- The specification is `docs/form-definition-v2.md`, with the diff listed. Shared test cases are in `tests/definition-vectors.json` (valid and invalid definitions, and v1→v2 upgrade cases), run by Pest and Vitest, the same way as `tests/formula-vectors.json`.
- No JSON Schema library is added. Reason: one format, one upgrade path and no data migration. Two implementations stay in step through shared vectors, which is how the formula language is already kept honest.

**L107. The v2 diff.**
- **Field types:**
  - Added: `month` (stored `YYYY-MM`), `rating` (`min`, `max`, `step`, optional end labels), `checkbox_group` (several options as tick boxes, stored as an array), `static_text` (printed text, no answer).
  - Kept: `currency` stays the money type name (CUC currency from settings, D80). `heading` and `blank` row markers stay.
  - `single_choice`, `multi_choice` and `checkbox_group` values are checked against `options` on the server. An unknown value is refused (`invalid_option`).
  - `attachment` prints as "Attached: <file name>".
  - The client-only `choice` type is upgraded to `single_choice`.
- **Rules:**
  - `visible_if`: a formula expression on a section, field, row or column. A hidden item is not required, not checked and not printed. Its value is kept, never deleted (D45).
  - `zero: "not_allowed"` is enforced as a warning that must be acknowledged, not a hard error, so no old draft becomes unsendable.
  - `required`, `min`, `max`, checks, acknowledged warnings and cross-form functions stay as they are.
- **Entry:** a top-level `entry_mode`, one of:
  - `district`: a whole-district report;
  - `per_church`: a church-subject report;
  - `both`: a district report with a per-church entry aid that writes the same cells.

  It replaces `scope_switch` (true becomes `both`) and turns the church-table entry aid on.
- **Paper layout:**
  - `print`: `{paper: "A4", orientation, font_pt (default 10, never below 8), margins_mm}`. The PDF reads `paper` instead of hard-coding A4.
  - Section `letter`, separate from `title`. The upgrader splits titles of the form "A. GENERAL INFORMATION". Bracketed department tags never print (D71).
  - Section `page_break_before` and `keep_together`.
  - Column `width` (relative weight) and `align`.
  - `printed_rows` is printed as dotted empty rows after the filled rows, and empty single answers print as dotted lines.
  - Table headers repeat on every page.
  - The `header` items print in the title block.
  - Optional `pages: [{no, title?, sections: [key]}]` for forms made of numbered pages (D22).
- **Sign-off (D3):**
  - A section with `layout: "sign_off"` and `entries: [{role, label}]` prints the digital confirmations (name, role, date) where the paper has its signature lines.
  - The generic signature and stamp block is removed from every print.
  - The existing `declaration` tick stays as an answer.
- **Removed by the upgrader:** `visible_to` (routing lives in `form_audiences`, D27), `assigned_role`, `print.template` and `scope_switch`. `label_source` and `system_count` move under `_notes`.
- **Metadata stays outside the definition:** recipients (`form_audiences`, D27) and due rules (reporting policies, phase 1). The definition keeps owner department, subject level, cycle, entry mode, and labels in `{en, lg}`.

**L108. Migration of the 14 definitions.**
- All 14 JSON files are rewritten as v2.
- `FormSeeder` publishes each as a new version, as it does for any changed checksum. Old submissions and open drafts stay on their version.
- No submitted answer is changed or moved.
- `land_q` and `monthly_financial` become landscape, as the D44 table says.
- A Pest test fills a report on the v1 definition, publishes v2, and proves that the old report still renders the same in the paper model, the PDF and Excel.

**L109. One paper model for every output.**
- `PaperData` becomes a list of print blocks:
  - `section_title {letter, title}`;
  - `table {columns, header_rows, rows, totals, repeat_header}`, where cells are values, dotted empties, calculated or headings;
  - `lines {items: [{no?, label, value|null}]}`;
  - `narrative {label, text|null, lines}`;
  - `sign_off {entries}`;
  - `note {text}`;
  - `page_break`.
- Around the blocks come the letterhead, the title block, the meta line, the footer (reference, verify code, Edited badge, D50) and acknowledged warnings. There is never a "late" mark (D53).
- The PDF (Blade and dompdf), the app paper view (`GET /submissions/{id}/paper`) and Excel all render this one model. That is how screen, PDF and Excel match.
- Field sections print in the paper's own columns: "No. | Item | Value" where the definition numbers its items, label and value lines otherwise.
- Section visibility, the giving audit (D2), label overlays (L11) and label tokens apply as today.

**L110. Paper view in the app (D30).**
- Every sent report opens in the paper view by default, for every role, and so does "Open full preview" before sending.
- **Page:** a fixed A4 page at CSS 96 dpi (794 × 1123 px portrait, 1123 × 794 landscape), scaled to fit the width. It is never reflowed.
- **Zoom and pan:**
  - On phones: pinch to zoom (1× to 4×) and pan, through `react-native-gesture-handler` and Reanimated (both installed).
  - On web: zoom buttons and scrolling.
- **Rotate hint:** shown on landscape forms.
- **Print button on web:** prints the paper page only, with `@page` set to A4 and the form's orientation.
- **Other controls:** the structured "details" view stays one tap away, and PDF and Excel downloads stay.

**L111. Excel.**
- Values only (L75).
- **Sheets:** one per report, laid out like the paper. It has the letterhead lines and title, the paper's columns, group headers as merged cells, and totals rows.
- **Formatting:** column widths from the definition, and number formats (money `#,##0` with the currency code in the header).
- **Print setup:** frozen header rows, and print setup with A4, orientation and repeated header rows.

**L112. Reference numbers and verification (D13).**
- **Reference numbers:**
  - The format stays the same.
  - The sequence becomes per conference and per year, allocated under a row lock on a counter, so two sends at once cannot collide.
- **Verify token:**
  - Every sent version (each submit or resubmit revision) gets a random 32-character verify token.
  - The printed footer shows the reference, the version and "Verify at `<app url>/v/<token>`".
- **Verify route:**
  - `GET /verify/{token}` needs sign-in.
  - It opens that version's paper view only for users allowed to see the report: the same scope, section visibility and giving audit.
  - Anyone else gets a plain "not available to you", with no details.
  - If the report was edited later, the page says "This print is version N; the latest is version M".
- **QR image:**
  - It needs a library. The proposal is `chillerlan/php-qrcode` 6.0.1, under MIT or Apache-2.0: about 564 KB of PHP with its one dependency, with SVG output (no GD needed) and needing only `ext-mbstring`, which Laravel already requires.
  - CLAUDE.md requires the owner's yes before adding a library. Until then a `QrRenderer` interface has a text-only implementation, and the footer carries the link and code as text.
  - With the yes, it is one class and one composer line.
  - **The owner said yes (D86, 24 Dec 2026).** The library is added after the B3 build stage, with an SVG `QrRenderer` in the PDF footer and the app paper view.

**L113. Pastors' report (D10).**
- The monthly is `district_monthly`.
- "The quarterly one" is the set of quarterly forms in the pastors' pack (Sabbath School, Personal Ministries, Digital Media, Secretary's statistics, Women's, District church statistics, Church land). No new combined quarterly form is made: the paper pack has none, and the cover heading is open as P10.
- **Prefill:** where a quarterly asks for a figure that the three monthlies already collect, it starts from their sum as an editable value (`default_expr: monthly_sum(...)`, already used by Personal Ministries and Sabbath School). It is never locked, and it is extended to every matching figure.
- **D72:** the President's report gets "Fill from other reports". It copies figures from the quarter's sent reports into blank cells only, and never overwrites a typed value.

**L114. Entry mode per form.**
- `both`: `stewardship_q`, `church_monthly`, `church_tithe_q` and `monthly_financial`. The paper is per church, or a district sheet with a row per church.
- `both`, pending P22 (is each row a church?): `secretary_stats_q`.
- `district`: all the others (`district_monthly`, `sabbath_school_q`, `personal_ministries_q`, `digital_media_q`, `land_q`, `development_h`, `youth_m`, `youth_q`, `womens_ministries_q`). Their paper is district-only.
- `per_church`: the Health local church form, when it is confirmed (L117).

**L115. Fill screen on phones.**
- One section at a time (exists below 900 px).
- A sticky header with the section stepper and the progress bar.
- Inputs at least 48 px high with 16 px text (no iOS zoom on focus), number keypads for numbers, and Back / Next fixed at the bottom.
- The paper view is unchanged by any of this.

**L116. Autosave stays whole-document (answers L102).**
- The largest body is about 35 KB for an 80-church district, under the 50 KB target (L24).
- Whole-document saves keep the offline queue (D45) and the `base_version` conflict check simple.
- The server already records `changed_paths`.
- Revisit if real fills show heavy data use.

**L117. Missing paper forms are built as drafts.**
- Pastoral Performance Evaluation and the three Health forms are transcribed into `api/database/forms/drafts/`. `FormSeeder` never publishes drafts.
- Each draft lists its open P-questions in a `_questions` key:
  - Pastoral: P1–P5;
  - Health: P38–P44, P69, P70.
- The owner confirms them one at a time, as AGENT_PROMPT asks, and then a draft moves to `forms/`.
- The Health set uses `pages` (D22).
- The medical camp form needs a per-event cycle, which does not exist. It is drafted, but it cannot be published until that cycle is decided.
- The treasury forms (phase 11) and the Sabbath collections analysis (an output report) are not part of this phase.

**L118. Women's Ministries becomes district-level (D36, D65).**
- A new version of `womens_ministries_q` with `subject_level: district`, applying from the first quarter after it is published.
- The existing zone reports stay readable as zone reports, on their version.
- The director's zone summary adds up that zone's districts. The assembled export takes the district rows.

**L119. Acceptance images.**
- For each form, `design/p4/<form>/` holds:
  - the paper original: Word, then PDF, then PNG for `.docx`; Excel, then PDF, then PNG for the `.xls`; the photos for Health and treasury;
  - the paper view at 1440 and 390 px;
  - the generated PDF's pages as PNG;
  - one side-by-side image.
- The script is `tools/side_by_side.py`. It needs PyMuPDF installed locally (`pip install pymupdf`), as a development tool only, not a project dependency.
- `design/` stays gitignored. The Pest and Vitest proof is committed.

### Lead decisions after the phase 4 build and review (24 Dec 2026, pending owner review, D84)

These answer what the build and review agents asked.

**L120. Stored form versions load with the structural checks only.**
- The engine loads a stored version with `DefinitionValidator::structural()`; publishing keeps the strict `issues()`.
- An old version therefore never stops loading because a later rule is stricter (D10).

**L121. `visible_if` follows the formula spec's truthiness (`docs/formula-spec.md`).**
- The text `"0"` is a non-empty string, so it is truthy. PHP's `Evaluator::truthy` is fixed to match TypeScript, with a shared formula vector.
- A list-valued field (`checkbox_group`, `multi_choice`) resolves to its list: an empty list is falsy, a non-empty one truthy. The server's `findScalar` stops skipping lists.
- The visibility vectors move to the root `tests/visibility-vectors.json`, and both Pest and Vitest run them.

**L122. Hidden items count as blank in calculations too.**
- A total never includes a value the paper does not print. The stored value is kept (D45), so the item reappears with its value when shown again.

**L123. Sign-off roles and the receiver.**
- The roles are `submitter`, `treasurer`, `pastor` and `receiver`.
- `GET /submissions/{id}` adds `received_by: {id, name} | null`, so the Details view and the print can show who received the report.

**L124. Stewardship sign-off (D3).**
- Stewardship is a treasury report, so only the district pastor (or associate, D24) and the church treasurer confirm.
- The typed treasurer name is removed. The pastor's and treasurer's confirmations, each with name and date, print in its place under the paper's heading, which is kept exactly as printed (D9).
- No stamp image is drawn. "Confirmed" is the label for a confirmation.

**L125. Signatories who are not app users keep a typed name.**
- development_h's Development Director and Treasurer do not confirm in the app, so their names stay typed fields, printed on the signature line.
- Only the district leader is a `sign_off` confirmation.

**L126. "SECTION A: …" titles stay as printed.**
- `land_q` and `sabbath_school_q` keep the whole title, with no `letter` split.

**L127. Labels follow the INVENTORY corrections.**
- The Women's report uses "Reclaimed Members" and "Training Seminars" (INVENTORY form 8).
- development_h rows p and q use "fundraisers" (correction 38).

**L128. Schema keys `print_as` and `decimals`.**
- Both are part of v2. The TS validator learns them, and `tests/definition-vectors.json` gains an `invalid_print_as` case and a `decimals` case.

**L129. The PDF's page breaks are the printed truth.**
- The app paper view uses the PDF's rules:
  - headers repeat after a break;
  - a heading, a header row, a lead row and the row before a total never end a page;
  - the form's `font_pt`, with the same font metrics.
- Target: the same page count as the PDF for every form in the acceptance dataset. The images report measures this.

**L130. The paper model is not cached offline.**
- Offline, the report opens in the Details view with an offline banner. The paper view needs the server's figures (D13 verify).

**L131. The youth_q membership matrix stays where it is until the owner answers P35**, because moving it changes answer paths. *Ended by D87 (25 December 2026): the matrix moves to item 3, as on the paper.*

**L132. QR code (D86).**
- `chillerlan/php-qrcode` draws an SVG that encodes `FRONTEND_URL/verify/{token}`. It is printed in the PDF footer and the Excel footer note, and sent in the paper model as `qr: {url, svg}`. The app draws that SVG in the paper view.
- `FRONTEND_URL` is required in production (`docs/deployment.md`).

**L133. Stewardship sign-off until phase 11.**
- The pastor's line prints the sender of the shown version and the send time when the sender held a district pastor or associate posting of that district on that day (D3, D24). A recorded confirmation wins.
- The church treasurer's confirmation for each church block comes with the treasurer flow of phase 11 (D13). Until then the treasurer line prints dotted.

**L134. QR footer.**
- The QR is 14 mm square, error correction M, quiet zone 2, with a bottom margin of at least 18 mm. That is the smallest size that scanned reliably from a printed page.
- Forms that set a smaller bottom margin get 18 mm.

**L135. The fill screen shows the values the system fills in.**
- `GET /submissions/{id}` adds `auto_values: {"<section>.<field>": string}` for the read-only `auto` fields that have a `source` (leader, district, zone, date). These are the same values the print shows.
- The fill screen draws them read-only.

**L136. church_monthly v1 prints at the automatic smaller size (D44).**
- The v1 grid prints at 8 pt, chosen by `ColumnFit`. The history file is not changed, and stored versions are never rewritten.

**L137. Shared fixture for hidden items in totals.**
- `tests/hidden-totals-vectors.json` is read by both Pest (`HiddenItemsInTotalsTest`) and Vitest.

**L138. The confirmation label is "Confirmed".**
- L124 named the label "Confirmed"; the print and the app said "Confirmed in the app", which no decision asked for and which wraps under the name on district_monthly and sabbath_school_q.
- The print (`cuc.print.confirmed`) and the paper view (`paper.confirmed`) read "Confirmed", in both languages' files; the Luganda text waits for the translator (D43).

**L139. A sign-off step is named "Sign-off".**
- On the fill screen a step that holds only a sign-off section with no title reads "Sign-off", and the bar before it reads "Next: Sign-off". The report is sent from Preview, so "Send" is kept for that action alone.

**L140. Header words set a column's floor in the app as in the PDF.**
- In the paper view a column is never narrower than its longest header word or figure (8.4). When the floors add up to more than the page, the app keeps the paper model's fitted weights. church_tithe_q's two empty columns stay as printed on the paper (D9); they are not widened in the definition.

## 3. Work order

1. API:
   - `DefinitionUpgrader`, the v2 validator, `docs/form-definition-v2.md` and `tests/definition-vectors.json`;
   - engine support for the new types and rules;
   - `API_CONTRACT.md` for `GET /submissions/{id}/paper` and `GET /verify/{token}`.
2. API:
   - migrate the 14 definitions to v2;
   - the Women's district version;
   - Pest tests for old versions.
3. API:
   - the PaperData v2 blocks, the PDF Blade, Excel, reference sequence, verify tokens and route;
   - "Fill from other reports".
4. App (in parallel with 1–3, against the contract):
   - field types, `visible_if` and the TypeScript upgrader;
   - the phone fill screen;
   - Vitest for every field type, rule and computed value.
5. App:
   - the paper view, the Print button and the verify page;
   - wiring to the real paper endpoint.
6. Drafts of the missing forms (L117).
7. Acceptance images (L119), review, verification and fixes.

## 4. Acceptance

- Per form, side-by-side images as in L119.
- Pest: definition vectors, old submissions rendering on their version (paper model, PDF and Excel), options checks, `visible_if`, the reference sequence under concurrent sends, and verify access, both allowed and refused.
- Vitest: definition vectors, every field type, rule and computed value, the paper view layout maths.
- Screenshots of the fill screen at 1440 and 390 px, light and dark.
- `tsc`, lint, `composer audit` and `npm audit --omit=dev`.
- Only the targeted Pest files run (D85). The full suite runs once after phase 11.
