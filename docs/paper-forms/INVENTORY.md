# Paper forms inventory

The source of truth for rebuilding each reporting form so that its print view matches the paper original.

- **Originals:** in this folder (`docs/paper-forms/`): the .docx/.xls forms at the top level, the Health set in `health/`, the treasury photos and the Sabbath collections analysis in `treasury/`. The owner's working copies are in `CUC_Data/Ref_Docs/`. `3ASTORAL PERFORMANCE EVALUATION FORM.docx` is stored here as `PASTORAL PERFORMANCE EVALUATION FORM.docx`.
- **How each source was read:**
  - **.docx:** `word/document.xml` and `word/numbering.xml` parsed directly. Page size comes from `w:pgSz` in the final `w:sectPr`; none of the documents has an inner section break, a header part, a footer part or an embedded image.
  - **.xls:** read with xlrd 2.0.2. Page setup comes from the BIFF `SETUP` and margin records.
  - **.jpg:** read visually. Handwritten ink on the photos is sample data and is **not** a label; it is mentioned only to show what kind of value a column takes.
- **Cross-checks:** the text in `extracted/*.txt` was checked against the originals. Where they differ, the original wins.
- **Q markers:** **Q (Pn)** marks an item that is unreadable, cut off or ambiguous. Every Q is collected again under "Open questions" at the end of this file. No smudged or cropped value has been guessed.
- **Page size units:** twips, where 1440 = 1 inch. Letter is 12240 × 15840; A4 is 11906 × 16838.

---

## Index

| # | Paper form (as printed) | Source file | Level | Cycle | Definition |
|---|---|---|---|---|---|
| 1 | PASTORAL PERFORMANCE EVALUATION FORM | `3ASTORAL PERFORMANCE EVALUATION FORM.docx` | pastor (district) | quarterly | **missing** |
| 2 | MONTHLY REPORT TO THE OFFICE CUC PRESIDENT | `MONTHLY REPORT TO THE OFFICE CUC PRESIDENT.docx` | district (rows per church) | monthly | `church_monthly` |
| 2b | Earlier filled-in variant of #2 | `REPORT 1 (1).docx` | district | one-off (Jan–Sept 2026) | `church_monthly` |
| 3 | DISTRICT LEADER MONTHLY REPORT FORM | `QUARTER REPORT FORM FOR PASTORS.docx` (part 1) | district | monthly | `district_monthly` |
| 4 | SABBATH SCHOOL QUARTERLY REPORTING FORM | same .docx (part 2) | district | quarterly | `sabbath_school_q` |
| 5 | PERSONAL MINISTRIES QUARTERLY REPORT | same .docx (part 3) | district | quarterly | `personal_ministries_q` |
| 6 | DIGITAL MEDIA REPORT - QUARTERLY | same .docx (part 4) | district | quarterly | `digital_media_q` |
| 7 | Secretary's Statistical Report - Quarterly | same .docx (part 5) + `New Statistical Reporting form.xls` | district (rows per church) | quarterly | `secretary_stats_q` |
| 8 | Women's Ministries Statistical Report | same .docx (part 6) | conference (rows per zone) | quarterly | `womens_ministries_q` |
| 9 | DISTRICT CHURCH STATISTICS quoter | same .docx (part 7) | district (rows per church) | quarterly | `church_tithe_q` |
| 10 | QUARTERLY CHURCH LAND REPORTING FORM | same .docx (part 8) | district | quarterly | `land_q` |
| 11 | STEWARDSHIP QUARTLY PROGRESS REPORT FORM | `STEWARDSHIP QUARLY REPORT CENTRAL UGANDA CONFERENCE.docx` | church | quarterly | `stewardship_q` |
| 12 | Church Development Department Bi-annual Report | `Uganda Union Mission - Development Form .docx` | district | bi-annual | `development_h` |
| 13 | YOUTH MINISTRIES REPORTING ACTIVITIES | `YOUTH MINISTRIES REPORTING ACTIVITIES.docx` | district | monthly + quarterly | `youth_m`, `youth_q` |
| 14 | LOCAL CHURCH REPORTING FORM (Health) | `Local_church_H_Rep3.jpg` + `Local_church_B_Rep3.jpg` | church | quarterly | **missing** |
| 15 | MEDICAL/HEALTH CAMP REPORT FORM | `medical_Camp_F.jpg` + `Medical_Camp_B.jpg` | church/event | per event | **missing** |
| 16 | ATTACHMENT OF HEALTH WORKERS | `Health_workers_att.jpg` | event attachment | per event | **missing** |
| 17 | (…)Treasurer's Cash Bo(ok) | `Treaseres_Cash_Book1.jpg` + `Treasurers_Cash_book2.jpg` | church | weekly/per Sabbath | **missing** |
| 18 | LOCAL CHURCH TREASURY CASH DECLARATION FORM | `Cash_Declaration_Form.jpg` | church | per banking | **missing** |
| 19 | MONTHLY TITHE / OFFERING REGISTER | `Monthly_Tithe_Reg.jpg` | church (rows per member) | monthly (header says QUARTER) | **missing** |
| 20 | CUC SABBATH COLLECTIONS DISTRICT ANALYSIS | `Analysis.jpg` | district (blocks per church) | annual, month columns (output report) | **missing** (derived) |
| 21 | Monthly financial report: phone layout (spec, not paper) | `monthly-financial-report-phone.md` | church row in district | monthly | `monthly_financial` |

`CUC Reporting System - Agent Build Prompt.docx` is in the same folder. It is a specification, not a form, and is not inventoried here.

---

## 1. PASTORAL PERFORMANCE EVALUATION FORM

- **Source:** `3ASTORAL PERFORMANCE EVALUATION FORM.docx`. The "3" in the file name is a typo for "P".
- **Owner (stated by the owner):** Ministerial department, quarterly.
- **Proposed title:** Pastoral Performance Evaluation Form.
- **Level:** pastor. The header asks for "District/Church", so one form is filled per pastor.
- **Cycle:** quarterly. "Evaluation Period: Quarterly" is printed as fixed text.
- **Page:** US Letter portrait (12240 × 15840). Margins: top 810, right 1440, bottom 720, left 1440.
- **Letterhead:** none. There is no conference name, logo or address.

**Body, in order:**

1. Title, centred and bold: `PASTORAL PERFORMANCE EVALUATION FORM`.
2. Header lines, all bold, each label followed by an underscore line:
   - `Evaluation Period: Quarterly`. Fixed text, not a field.
   - `Pastor Name:` (text).
   - `District/Church:` (text).
   - `Conference/Field:` (text).
   - `Period Covered:` (text or date range). **Q (P1):** "Period Covered" duplicates the quarter. Is it a free date range or the quarter label?
3. Table, 6 columns, 1 header row and 10 fixed rows:

   | No. | Indicator | Quarterly Target | Actual | Achievement | Comment |
   |---|---|---|---|---|---|
   | 1 | Number of People Baptized | | | | |
   | 2 | Number of Backslidden Reclaimed/Restored | | | | |
   | 3 | Number of Discipleship Programs Conducted | | | | |
   | 4 | Number of Evangelistic Campaigns Held | | | | |
   | 5 | Number of New Churches Opened | | | | |
   | 6 | Number of Sabbath School Branches Opened | | | | |
   | 7 | Number of Members Visited | | | | |
   | 8 | Stewardship Promotion Activities Conducted | | | | |
   | 9 | Percentage Increase in Tithe | | | | |
   | 10 | Percentage Increase in Offering | | | | |

   - The header cell "Quarterly Target" is printed on two lines ("Quarterly" / "Target"). Row 6's label also wraps over two lines ("…Branches" / "Opened").
   - **Column types:**
     - Target and Actual are integers for rows 1–8 and percentages for rows 9–10.
     - Achievement is probably Actual ÷ Target as a percentage. **Q (P2):** confirm the Achievement formula, and whether it is a number, a percentage or a rating.
     - Comment is text.
   - **Q (P3):** for rows 9 and 10, is "Actual" to be computed from tithe and offering data (quarter against the previous quarter, or against the same quarter last year), or typed in?
   - **Q (P4):** who sets the Quarterly Target (the Ministerial department in advance, or the pastor)?
   - **Totals:** none.
4. `Overall Comment` (bold), then 1 underscore line. Long text.
5. `Areas Needing Improvement` (bold), then 3 underscore lines. Long text.
6. `Recommendation` (bold), then 3 underscore lines. Long text.
7. `Final Evaluation:` (bold), then 1 underscore line. **Q (P5):** is this free text or a rating scale (for example Excellent/Good/Fair/Poor)?

- **Signature/stamp:** none printed. **Q (P6):** who evaluates (the Ministerial director, a zone leader or the pastor themself), and should the form carry evaluator name, signature and date blocks plus the pastor's acknowledgement? Items 4–7 read like the evaluator's comments.
- **Footer:** none.

---

## 2. MONTHLY REPORT TO THE OFFICE CUC PRESIDENT

- **Source:** `MONTHLY REPORT TO THE OFFICE CUC PRESIDENT.docx`.
- **Proposed title:** Monthly Report to the Office of the CUC President. Subtitle: "Report required from all districts".
- **Level:** district, with one row per church.
- **Cycle:** monthly.
- **Page:** A4 landscape (16834 × 11909, `orient=landscape`). Margins: top 360, right 1440, bottom 29, left 1440.
- **Letterhead:** none.

**Body:**

1. Centred line (NormalWeb style): `MONTHLY REPORT TO THE OFFICE CUC PRESIDENT –REPORT REQUIRED FROM ALL DISTRICTS`. The en dash has no space after it.
2. Centred, bold: `Please complete the form below and ensure that the information provided is accurate and complete.`
3. Centred, bold: `REPORTING FORM: DISTRICT CHURCH STATISTICS`.
4. Table, 18 columns, 1 header row and 20 numbered blank rows (1–20).
   - **Row source:** one row per church.
   - **Totals:** no TOTAL row is printed on this blank version.
   - **Columns, in order:**

   | # | Header as printed | Type |
   |---|---|---|
   | 1 | No. | row number |
   | 2 | Church Name | church |
   | 3 | Memberships | integer |
   | 4 | Total sabbath school membership | integer |
   | 5 | Tithe performance Jan – Sept 2026 | UGX |
   | 6 | Offering Performance Jan – Sept 2026 | UGX |
   | 7 | Kireka Adventist Hospital Jan – Sept 2026 | UGX |
   | 8 | Camp meeting Offering 2026 | UGX |
   | 9 | Camp meeting Expense 2026 | UGX |
   | 10 | No. of Tithe returners by Sept 2026 | integer |
   | 11 | No. of Offering returners by Sept 2026 | integer |
   | 12 | No. of Active Small Groups by Sept 2026 | integer |
   | 13 | No of Baptisms (Monthly) Jan – Sept | integer |
   | 14 | No of Lesson bought Quarterly for 4th, Qtr | integer |
   | 15 | No of Morning Devotions bought Quarterly by Sept | integer |
   | 16 | No of Quarterly Statistical reports Submitted by Sept | integer |
   | 17 | No of Departmental reports Submitted by Sept | integer |
   | 18 | No of congregations uploaded on Church locator by Sept | integer |

   - The months and year are hard-coded on the paper. The definition makes them parameters (`{m}`, `{y}`, `{nq}`), which is correct.
   - **Q (P7):** column 13, "No of Baptisms (Monthly) Jan – Sept": is it a year-to-date running total or this month only? The words "(Monthly)" and "Jan – Sept" conflict.
   - **Q (P8):** column 18 counts "congregations" per church row. What does it mean for a single church (0 or 1)? In the filled sample in 2b the values are mostly 01 or 02.

- **Signature/stamp:** none on the blank version.
- **Footer:** none.

### 2b. REPORT 1 (1).docx: earlier filled-in variant (reference only)

- **Page:** A4 landscape, with the same margins as #2.
- **Differences from #2:**
  - The opening line reads `FROM THE OFFICE OF THE CUC PRESIDENT – URGENT REPORT REQUIRED FROM ALL DISTRICTS`.
  - It adds a salutation: "Dear Pastors and Associates," and "You are requested to urgently submit the following report for your respective districts before Thursday, 15 October 2026."
  - It adds a bold, underlined district header line: `District ___ No. of Congregations ___ Reporting congregation ___ None reporting ___`, then `Total district Memberships ___ and Total Sabbath school membership ___`. The two membership figures sit here at district level, not as per-church columns.
  - The table title is `REPORTING FORM: DISTRICT CHURCH STATISTICS (JAN – SEPT 2026)`.
  - The table has 16 columns: the 18 columns of #2 without "Memberships" and "Total sabbath school membership". It has 18 church rows and a **TOTAL** row summing every numeric column.
  - The footer text reads "Submit this report to President's office through his administrative Secretary (Mrs. Kibirango)", then "Thanks", "Pr. Simwogerere David", "President CUC".
- The filled values are real data and are not to be reused. Sample formats show amounts with thousands separators and counts with leading zeros ("02", "012", "018").
- **Q (P9):** should the rebuilt #2 print include (a) the district header line with congregations, reporting and non-reporting counts, and (b) a TOTAL row, as in 2b? The current blank form has neither.

---

## 3. DISTRICT LEADER MONTHLY REPORT FORM

- **Source:** `QUARTER REPORT FORM FOR PASTORS.docx`, part 1.
- **Page (whole file, one section):** US Letter **landscape** (15840 × 12240). Margins: 720 top and bottom, 810 left and right.
- **Proposed title:** District Leader Monthly Report Form.
- **Level:** district.
- **Cycle:** monthly.
- **Letterhead (text only, centred, bold):** `SEVENTH-DAY ADVENTIST CHURCH` / `CENTRAL UGANDA CONFERENCE` / `DISTRICT LEADER MONTHLY REPORT FORM`.
- **Cover lines above that letterhead, at the very top of the file:**
  - `CENTRAL UGANDA CONFERENCE` (centred, bold).
  - `DISTRICT STATISTICAL QUARTER REPORT` (centred, bold).
  - `This report must be completed not later than the fifth day following the close of each quarter.` (bold).
- **Q (P10):** the cover lines describe a *quarterly* "District Statistical Quarter Report" due on the 5th day after the quarter, but the form that follows is *monthly*. Is the cover heading a leftover, is it the title of the whole pastors' pack, or does the 5-day deadline rule apply to the quarterly forms in the pack?

**Body:**

- `REPORTING MONTH: ______ YEAR: ______` (bold).
- **A. GENERAL INFORMATION.** Two-column table, header `Particulars | Details`, 8 fixed rows:
  1. Name of District Leader
  2. Church District
  3. Station/Zone
  4. Number of Organized Churches
  5. Number of Companies
  6. Number of Congregations
  7. Number of Church Members
  8. Date of Submission
- **Sections B–I** are three-column tables `No. | Activity | Number/Details`. Section E uses `No. | Indicator | Amount (UGX)`. Section I uses `No. | Reporting Requirement | Status/Remarks`. All rows are fixed:
  - **B. PASTORAL MINISTRY AND CHURCH VISITATION** (12 rows):
    1. Churches visited during the month
    2. Churches where Divine Services were conducted
    3. Churches where Holy Communion was conducted
    4. Baptismal services conducted
    5. Child dedication services conducted
    6. Wedding ceremonies conducted
    7. Funeral services conducted
    8. House blessings conducted
    9. Sick members visited
    10. Members counselled
    11. New members visited and integrated
    12. Church discipline cases handled
  - **C. EVANGELISM AND CHURCH GROWTH** (10 rows):
    1. Public evangelistic campaigns conducted
    2. Revival meetings conducted
    3. Personal evangelism/outreach activities conducted
    4. Active small groups
    5. Bible study interests reached
    6. Baptisms during the month
    7. New companies organized
    8. New Sabbath School branches established
    9. Community outreach activities conducted
    10. Prison, hospital and chaplaincy ministry activities
  - **D. CHURCH LEADERSHIP AND ADMINISTRATION** (10 rows):
    1. District Council meetings held
    2. Church Board meetings held
    3. Church Business meetings held
    4. Churches with approved annual budgets
    5. Churches with departmental work plans
    6. Churches visited for administrative supervision
    7. Churches with updated membership records
    8. Churches with updated financial records
    9. Official reports submitted to CUC
    10. Policy implementation issues addressed
  - **E. FINANCIAL PERFORMANCE AND ACCOUNTABILITY** (8 rows, values in UGX):
    1. Total Tithe received
    2. Total Tithe remitted to CUC
    3. Total Church Offerings received
    4. Total Church Offerings remitted
    5. Kireka Adventist Hospital contributions
    6. Other special offerings
    7. Outstanding financial reports
    8. Prime Radio offerings
    - **Q (P11):** row 7, "Outstanding financial reports", sits in the "Amount (UGX)" column but reads as a count of reports. Is it a count or a money amount? The definition types it as currency.
    - Below the table, two bold lines: `Number of churches that submitted monthly financial reports: ______` and `Number of churches that did not submit financial reports: ______`. Both are integers.
  - **F. DEPARTMENTAL MINISTRIES AND LEADERSHIP DEVELOPMENT** (8 rows):
    1. Departmental training programmes conducted
    2. Church officers trained
    3. Elders trained
    4. Deacons and Deaconesses trained
    5. Sabbath School leaders trained
    6. Youth leaders trained
    7. Departmental seminars/workshops conducted
    8. Churches with active departmental programmes
  - **G. EDUCATION AND INSTITUTIONAL OVERSIGHT** (5 rows):
    1. Primary school management board meetings attended
    2. Secondary school board meetings attended
    3. Church educational institutions visited
    4. Institutional challenges addressed
    5. Follow-up actions taken
  - **H. COMMUNITY RELATIONS AND CHURCH WELFARE** (6 rows):
    1. Community engagement activities conducted
    2. Community leaders engaged
    3. Welfare and benevolence activities conducted
    4. Members assisted in times of need
    5. Interfaith or civic engagements conducted
    6. Conflict resolution and reconciliation cases handled
  - **I. CHURCH RECORDS AND REPORTING** (8 rows, value column `Status/Remarks`, which is text):
    1. Monthly tithe reports submitted
    2. Monthly offering reports submitted
    3. Membership records updated
    4. Baptismal records updated
    5. Church board minutes maintained
    6. Church business meeting minutes maintained
    7. ACMS records updated
    8. Other required reports submitted
    - The definition types these rows as yes/no. **Q (P12):** the paper column is "Status/Remarks", free text. Should it be yes/no plus a remark?
- **J. KEY ACHIEVEMENTS DURING THE MONTH.** The heading is not bold on the paper, unlike the other headings. It is followed by 4 empty decimal-numbered lines (1.–4.): a list of up to 4 items.
- **K. CHALLENGES AND ISSUES REQUIRING CUC ATTENTION.** Table `No. | Challenge/Issue | Action Taken | Support Required from CUC`, with rows numbered 1, 2, 3 and a 4th unnumbered blank row. Repeating, 4 rows printed.
- **L . PRIORITIES AND PLANNED ACTIVITIES FOR THE FOLLOWING / MONTH.** The heading is split across two paragraphs and has a stray space after "L". Table `No. | Planned Activity | Expected Outcome | Target Date` with 5 numbered rows. Repeating, 5 rows printed.
- **M. GENERAL REMARKS.** Heading only. No lines are printed after it (free text).
- **N. DECLARATION AND APPROVAL.**
  - Statement: "I certify that the information provided in this report is true and reflects the pastoral, evangelistic, administrative and financial activities conducted in my district during the reporting month."
  - Signature block: `DISTRICT LEADER (PASTOR)` (bold), then `Name: ____`, `Signature: ____`, `Date: ____`.
- **Stamp:** none.
- **Footer:** none.

---

## 4. SABBATH SCHOOL QUARTERLY REPORTING FORM

- **Source:** same .docx, part 2.
- **Page:** same as #3 (Letter landscape).
- **Proposed title:** unchanged.
- **Level:** district.
- **Cycle:** quarterly.
- **Letterhead (text, centred, bold):** `SEVENTH-DAY ADVENTIST CHURCH` / `CENTRAL UGANDA CONFERENCE` / `SABBATH SCHOOL QUARTERLY REPORTING FORM`.

**Header lines (bold):**

- `QUARTER: ______ YEAR: ______`
- `DISTRICT: ______`
- `DISTRICT LEADER: ______`
- `NAME OF THE SABBATH SCHOOL DISTRICT COORDINATOR: ______ CONTACT ______`
- `DATE OF SUBMISSION: ______`

**Sections A–J** are three-column tables `No. | Reporting Indicator | Number`. Section B uses `No. | Division | Number of Members`, Section H uses `Amount (UGX)`, and Section I uses `Number/Status`. All rows are fixed.

- **SECTION A: SABBATH SCHOOL ORGANIZATION AND COVERAGE** (7 rows):
  1. Number of Branch Sabbath Schools
  2. Number of Company Sabbath Schools
  3. Number of Organized Church Sabbath Schools
  4. Total Number of Sabbath Schools (a total of rows 1–3, though nothing on the paper marks it as calculated)
  5. Number of Sabbath Schools with Active Councils
  6. Number of Sabbath Schools Following Action Units
  7. Number of Churches with Functional Sabbath School Committees
- **SECTION B: SABBATH SCHOOL MEMBERSHIP BY AGE GROUP** (9 rows and an unnumbered total row):
  1. Beginners (0–3 years)
  2. Kindergarten (4–6 years)
  3. Primary (7–9 years)
  4. Junior (10–12 years)
  5. Earliteen (13–14 years)
  6. Youth (15–18 years)
  7. Young Adults (19–35 years)
  8. Adults (36 years and above)
  9. Baptismal Class Members
  - Total row, no number: `TOTAL SABBATH SCHOOL MEMBERSHIP`.
- **SECTION C: SABBATH SCHOOL BIBLE STUDY AND QUARTERLIES** (9 rows):
  1. Members Reading Their Quarterlies Daily
  2. Beginners' Quarterlies Sold
  3. Kindergarten Quarterlies Sold
  4. Primary Quarterlies Sold
  5. Junior and Earliteen Quarterlies Sold
  6. Youth Quarterlies Sold
  7. Young Adult Quarterlies Sold
  8. Adult Quarterlies Sold
  9. Number of Sabbath School Baptized Members
- **SECTION D: TEACHER TRAINING AND LEADERSHIP DEVELOPMENT** (7 rows):
  1. Sabbath School Councils Held
  2. Sabbath School Teacher Training Courses Conducted
  3. Sabbath School Teacher Training Course Graduates
  4. Churches Holding Weekly Teachers' Classes
  5. Sabbath School Teachers Trained During the Quarter
  6. Sabbath School Leaders Trained During the Quarter
  7. Churches with Active Sabbath School Committees
- **SECTION E: SABBATH SCHOOL PROGRAMMES AND SPECIAL EVENTS** (9 rows; row 9 is a numbered total):
  1. Sabbath School Guest Days Conducted
  2. 13th Sabbath Programmes Conducted
  3. Sabbath School Decision Days Conducted
  4. Sabbath School Promotion Days Conducted
  5. Sabbath School Rallies Conducted
  6. Vacation Bible Schools Conducted
  7. Sabbath School Appreciation Programmes Conducted
  8. Other Special Sabbath School Programmes Conducted
  9. TOTAL SPECIAL PROGRAMMES CONDUCTED
- **SECTION F: ATTENDANCE AND PARTICIPATION** (6 rows):
  1. Total Sabbath School Attendance During the Quarter
  2. Average Weekly Sabbath School Attendance
  3. Total Non-Adventist Attendance
  4. Visitors and Guests Received
  5. Converts Resulting from Sabbath School Guest Days
  6. Members Participating in Sabbath School Outreach
- **SECTION G: SABBATH SCHOOL EVANGELISM AND COMMUNITY OUTREACH** (7 rows):
  1. Sabbath School Classes Conducting Outreach
  2. Bible Study Interests Generated
  3. Bible Studies Conducted Through Sabbath School
  4. Community Outreach Activities Conducted
  5. Home and Member Visitation Activities Conducted
  6. Community Service Projects Conducted
  7. Baptisms Resulting from Sabbath School Evangelism
- **SECTION H: SABBATH SCHOOL INVESTMENT AND MISSION OFFERINGS** (4 rows and an unnumbered total row, values in UGX):
  1. Total Sabbath School Mission Offerings
  2. Total Sabbath School Investment Offerings
  3. Total 13th Sabbath Offerings
  4. Other Sabbath School Special Offerings
  - Total row, no number: `TOTAL OFFERINGS`.
- **SECTION I: FACILITIES, RESOURCES AND PROGRAMME MANAGEMENT** (6 rows):
  1. Churches with Adequate Sabbath School Classrooms
  2. Churches with Adequate Sabbath School Teaching Materials
  3. Churches with Functional Audio-Visual Equipment
  4. Churches with Active Sabbath School Music Programmes
  5. Churches with Updated Sabbath School Records
  6. Churches with Approved Quarterly Sabbath School Plans
- **SECTION J: CONFERENCE/DISTRICT REPORTING COMPLIANCE** (5 rows):
  1. Total Church Districts in the Station/Zone
  2. Districts that Submitted Sabbath School Reports
  3. Churches Expected to Submit Sabbath School Reports
  4. Churches that Submitted Sabbath School Reports
  5. Churches that Did Not Submit Reports
  - **Q (P13):** rows J1–J2 ask about districts in the Station/Zone, but this form is filled per district. Should a district pastor fill them, or are they zone-level only?

**Closing sections:**

- **SECTION K: ACHIEVEMENTS, CHALLENGES AND RECOMMENDATIONS.** Four bold sub-headings, each followed by 3 numbered blank list lines:
  - Major Achievements During the Quarter
  - Major Challenges Experienced
  - Recommendations and Support Required from CUC
  - Planned Priorities for the Next Quarter
- **SECTION L: CERTIFICATION AND APPROVAL.**
  - Statement: "I certify that the information provided in this report is accurate and reflects the Sabbath School activities and performance within my district during the reporting quarter."
  - Signature block: `DISTRICT LEADER`, then `Name: ____`, `Signature: ____`, `Date: ____`.
- **Stamp:** none.
- **Footer:** none.

---

## 5. PERSONAL MINISTRIES QUARTERLY REPORT

- **Source:** same .docx, part 3. The form is a single 6-column table with 21 rows, laid out like a spreadsheet.
- **Page:** Letter landscape (inherited from the pack).
- **Proposed title:** Personal Ministries Quarterly Report.
- **Level:** district (implied). **Q (P14):** the paper has no District, Church or Submitted-by field. Who is reporting?
- **Cycle:** quarterly.

**Table layout:**

- **R0:** `CENTRAL UGANDA CONFERENCE`, merged across columns 2–5.
- **R1:** `PERSONAL MINISTRIES QUARTERLY REPORT`, merged across columns 2–5.
- **R2–R3:** blank rows.
- **R4:** `QUARTER:` in column 2; `DATE SENT:` in column 5, with the value in column 6.
- **R5 (column headers):** `No | ACTIVITY | (blank) | No | ACTIVITY | TOTAL`. The left value column has no header; the right one is headed "TOTAL".
- **R6–R20:** two item lists side by side.
  - Left list (number, activity, value):
    - 1 Public Evangelism (Efforts) Conducted
    - 2 Number of Converts from Public Evangelism
    - 3 Personal Ministries Training Programs Held
    - 4 Bible Studies conducted by Church Members
    - 5 Number of Converts From Bible Studies
    - 6 Pieces of Distributed Literature
    - 7 Bible Correspondence School Enrolment (VOP, etc)
    - 8 Bible Correspondence School Graduates (VOP, etc)
    - 9 Bible Correspondence School Baptisms
    - 10 The number of Community Services Conducted
    - 11 How many participated in the Community Services
    - 12 Federations Held (Festivals, Congresses, etc)
    - **13** Number of Attendance
    - **13** Number of active Small groups (Home and Church). Printed as 13 a second time; 14 is missing.
    - 15 Total Number of organized churches
  - Right list (number, activity, TOTAL):
    - 16 Churches Participated This Quarter
    - 17 Personal Ministries Councils held
    - 18 Food/Clothing/cash, etc Value in Ugsh. (money in UGX)
    - 19 Hours of Christian Help work
    - 20 Number of other witnessing Projects
    - 21 Baptisms from other witnessing projects
    - 22 Number of Satellite Sites
    - 23 People Baptized as the result of Satellite Evangelism
    - 24 Total Converts this Quarter
    - 25 Total Baptisms this Quarter
    - 26 People registered in Discipleship Class after baptism
    - 27 Number of members involved this Quarter
    - 28 How many Churches have reported
    - **29** (blank label and blank value)
    - The last right-hand cell, beside left item 15, is empty.
- All values are integers except item 18 (UGX).

**Questions about the items:**

- **Q (P15):** should the second "13" become 14? The definition keeps "13" twice.
- **Q (P16):** item 13, "Number of Attendance": attendance at what (the Federations in item 12)?
- **Q (P17):** item 29 has no label. Is it an "Other" item with a free-text label, or an empty spare row to drop?
- **Q (P18):** are items 24 and 25 typed in or calculated? Item 24 could be 2+5+9+21+23; the definition calculates it, which the paper does not show.

**Signature, stamp and footer:** none.

---

## 6. DIGITAL MEDIA REPORT - QUARTERLY

- **Source:** same .docx, part 4. A 12-column, 28-row table.
- **Page:** Letter landscape.
- **Proposed title:** Digital Media Report – Quarterly.
- **Level:** district ("Organization Reporting").
- **Cycle:** quarterly.

**Table layout:**

- **R0:** `DIGITAL MEDIA REPORT - QUARTERLY`, merged across all 13 grid columns.
- **R1:** `Organization Reporting:` with a value cell spanning 5 columns; `Submitted by:` with a value cell spanning 2 columns; `For :` (the period).
- **R3–R5:** a three-row header with groups:

  | Col | Group (R3) | Note under the group (R4) | Sub-header (R5) |
  |---|---|---|---|
  | 1 | Organization (District, Church Board, Company, Sabbath School, or Church Institution), merged over 3 rows | | |
  | 2–3 | YOUTUBE: "Please list individual Youtube Channels owned by the Church" | "Do not include those owned by Church members, or Church affiliated institutions" | Number of Followers · Reach (Engagements) |
  | 4 | Total Number of Watch Hours uploaded, merged over 3 rows | | |
  | 5–6 | FACEBOOK: "Please list individual Facebook pages owned by the Church" | (same note) | Number of Followers · Reach (Engagements) |
  | 7–8 | TIKTOK: "Please list individual **Facebook pages** owned by the Church" | (same note) | Number of Followers · Engagements (Shares) |
  | 9 | Total Number of Video views, merged over 3 rows | | |
  | 10–11 | INSTAGRAM: "Please list individual **Facebook pages** owned by the Church" | (same note) | Number of Followers · Interactions |
  | 12 | Total number of views, merged over 3 rows | | |

- **R6–R25:** 20 blank data rows. Repeating; one row per channel or organization.
- **R26:** `Totals`, with the cells under columns 2–6 pre-filled "0". These are leftover Excel formulas; columns 7–12 have no total. **Q (P19):** total every numeric column, or only the first five as printed?
- **R27:** `Note: 1 If AWR publishes your podcast, contact them for the latest statistics`, merged across 12 columns. **Q (P20):** the note mentions a podcast, but the form has no podcast column. Add Podcast columns (for example episodes and downloads), or drop the note?
- **Column types:** all integers except column 1 (text).
- **Q (P21):** "Total Number of Watch Hours uploaded": watch hours (a viewing metric) or hours of video uploaded?
- **Signature, stamp and footer:** none.

---

## 7. Secretary's Statistical Report - Quarterly

- **Sources:**
  - `New Statistical Reporting form.xls`, Sheet1. This is authoritative for the grid.
  - The same grid embedded in the pastors' .docx (part 5) as a Word field `LINK Excel.Sheet.8 "C:\Users\Admin\Downloads\New Statistical Report- to districts (1) (2).xls" "Sheet1!R2C2:R32C19"`.
- **xls page setup:**
  - Letter (paper code 1), **landscape**, scale 80%, fit to 1 × 1.
  - Margins: left and right 0.25", top 0.5", bottom 0.25".
  - Print area: rows 1–32, columns A–S.
  - No header or footer text.
  - Fonts include Arial 10 and CG Times.
- The Ref_Docs copy and the source-docs copy of the .xls differ at byte level, but their cell contents and merges are identical.
- **Proposed title:** Secretary's Statistical Report – Quarterly.
- **Level:** district, with one row per church. **Q (P22):** column 1 is headed "District", not "Church". Is each row a church, so that the column holds the church name, or is it one row per district for a zone or conference roll-up?
- **Cycle:** quarterly.

**Title and header rows** (merged across columns B–Q in the xls):

- **R1:** `CENTRAL UGANDA CONFERENCE`.
- **R2:** `Secterary's Statistical Report - Quarterly`. The xls has this typo; the .docx copy prints `Secretary's Statistical Report - Quarterly`, correctly spelled with a curly apostrophe.
- **R4:** `District Reporting :  ______    Submitted by Pastor:  ______    ___Quarter ____`.
- **R6:** `Date Sent: ______            Date Received ______`.

**Grid:**

- **R8:** printed column codes.
- **R9–R12:** a four-line header. "Members Added During Quarter" is merged over 4a–4d; "Members Dropped During Quarter" is merged over 5a–5e.

| xls col | Code (xls) | Code (docx) | Group | Label | Type |
|---|---|---|---|---|---|
| B | **1** | **7** | | District | text (church?) |
| C | 21 | 21 | | Churches | integer |
| D | 2b | 2b | | Companies | integer |
| E | 3a | 3a | Church Attendance | 7th Sabbath Count | integer |
| F | 3b | 3b | Church Attendance | 2nd Sabbath Count | integer |
| G | 3c | 3c | Church Membership | At Beginning Of Quarter | integer (carried from the previous quarter's 6) |
| H | 4a | 4a | Members Added During Quarter | Baptism | integer |
| I | 4b | 4b | Members Added During Quarter | Profession Of Faith | integer |
| J | 4c | 4c | Members Added During Quarter | Letters Received | integer |
| K | 4d | 4d | Members Added During Quarter | Adjust-ments | integer |
| L | 5a | 5a | Members Dropped During Quarter | Letters Granted | integer |
| M | 5b | 5b | Members Dropped During Quarter | Death | integer |
| N | 5c | 5c | Members Dropped During Quarter | Apostacies | integer |
| O | 5d | 5d | Members Dropped During Quarter | Missing | integer |
| P | 5e | 5e | Members Dropped During Quarter | Adjust-ments | integer |
| Q | 6 | 6 | Church Membership | At End Of Quarter | integer (3c + 4a..4d − 5a..5e) |
| R | 16a | 16a | Church Attendance | 2nd Sabbath Count | integer |
| S | 16b | 16b | Church Attendance | 7th Sabbath Count | integer |

- In the raw xls grid the codes sit directly above their labels; there is **no** column offset. The 3c-over-"At Beginning Of Quarter" alignment confirms this. The offset worry in `source-docs/extracted/secretary_stats_q…dump.txt` does not apply.
- **Q (P23):** the first code is "1" in the xls and "7" in the docx, and "Churches" carries code "21". These codes look scrambled; the usual General Conference statistical codes would be 1 = churches and 2 = companies. Which codes should be printed?
- **Q (P24):** attendance is asked twice: 3a/3b ("7th" and "2nd" Sabbath Count) at the start and 16a/16b at the end, in reverse order. Is this beginning-of-quarter against end-of-quarter attendance? It is not labelled.
- **Data rows:** 19 blank rows (xls rows 13–31; docx R11–R29). Repeating, one row per church.
- **Totals row:** none printed.
- **Signature, stamp and footer:** none, apart from the header lines "Submitted by Pastor", "Date Sent" and "Date Received".

---

## 8. Central Uganda Conference Women's Ministries Statistical Report

- **Source:** same .docx, part 6.
- **Page:** Letter landscape.
- **Proposed title:** Central Uganda Conference Women's Ministries Statistical Report.
- **Level:** **conference**, with one row per zone or station. **Cycle:** quarterly.

**Heading lines** (bold; tab-indented):

- `Central Uganda Conference Women's Ministries`
- `Year: ______-    Statistical Report` (underlined; a stray "-" follows the year line)
- `Quarter: ______`

**Table:** 11 columns, 1 header row and 7 rows.

- **Columns, in order:**
  1. NAME OF THE ENTITY
  2. Retreats/ Congress/ Conference
  3. SDA Women Attending
  4. Non-SDA Women Attending
  5. **Reclaimed Members** (one cell, printed on two lines "Reclaimed" / "Members")
  6. Training Seminars
  7. Series of Evan-gelistic Meetings
  8. Other Meetings
  9. Scholar-ships Awarded through GC WM
  10. Scholar-ships Award through Division WM
  11. Baptisms
- **Fixed rows (entity names):**
  - Central Kampala Zone
  - East Kampala Zone
  - Kampala Metropolitan Zone
  - South Kampala Zone
  - South Buganda Station
  - South Buganda Zone
  - (1 blank row)
- **Q (P25):** is the blank 7th row a Total row or a spare entity row? No label is printed. Should the zone list come from the zones table rather than being fixed? The paper lists exactly these six.
- **Types:** all integers except column 1.
- **Signature, stamp and footer:** none.

---

## 9. DISTRICT CHURCH STATISTICS quoter ______

- **Source:** same .docx, part 7.
- **Page:** Letter landscape.
- **Proposed title:** District Church Statistics – Tithe Performance for the Quarter.
- **Level:** district, with rows per church.
- **Cycle:** quarterly.

**Layout:**

- Heading, centred and bold: `DISTRICT CHURCH STATISTICS quoter ______`. "quoter" means "quarter".
- Table, 16 grid columns and 20 rows:
  - R0 headers: `No. | Church Name | ` and **14 blank header cells**.
  - R1–R15: number 1–15. In every row the "Church Name" cell is pre-printed with the text `Tithe Performance for the Quarter`, and all other cells are blank.
  - R16–R19: 4 fully blank rows.
- **Q (P26):**
  - The paper is evidently unfinished. The text that should be a column header ("Tithe Performance for the Quarter") is repeated down the Church Name column, and the 14 value columns have no headings.
  - The definition `church_tithe_q` invents 14 columns (month 1/2/3 received and remitted, totals, target and so on), as the build prompt instructs.
  - The owner (Treasurer/Stewardship) must confirm those 14 headings before the print view can "match the paper".
- **Signature, stamp, footer and totals:** none.

---

## 10. QUARTERLY CHURCH LAND REPORTING FORM

- **Source:** same .docx, part 8.
- **Page:** Letter landscape.
- **Proposed title:** unchanged.
- **Level:** district.
- **Cycle:** quarterly.
- **Letterhead (centred, bold):** `CENTRAL UGANDA CONFERENCE` / `QUARTERLY CHURCH LAND REPORTING FORM`.

**Header lines (plain text):**

- `Reporting Quarter: ______ Year: ______ Station/Zone: ______`
- `District: ______ Name of Reporting Officer: ______ Date of Submission: ______`

**Sections:**

- **SECTION A: LAND INVENTORY AND OWNERSHIP STATUS** (bold).
  - Instruction: "Use this section to report all church land within your district, including previously acquired land and any new acquisitions."
  - Table `No. | Location of Land | Block | Plot | Type of Registration | Date Acquired`, 10 numbered rows. Repeating.
  - **Q (P27):** "Type of Registration" and "Registration Type" (Section D) are free text on the paper. Should they be a fixed list (for example Freehold, Leasehold, Mailo, Kabaka land, Customary)? Not specified.
- **SECTION B: LAND DOCUMENTATION STATUS.** Table `No. | Location | Title Available | Survey Plan Available | Land Agreement Available | Physical Boundaries Marked | Remarks`, 5 rows. The four "Available/Marked" columns are yes/no (the definition agrees); Remarks is text.
- **SECTION C: LAND ISSUES AND CHALLENGES.** Table `No. | Location | Nature of Land Issue/Challenge | Action Taken | Support Required`, 6 rows.
- **SECTION D: NEW LAND ACQUISITIONS DURING THE QUARTER.** Table `No. | Location | Land Size | Block | Plot | Registration Type | Date Acquired | Purchase Price (UGX)`, 6 rows.
  - **Q (P28):** what unit is "Land Size" (acres, hectares or decimals)?
- **SECTION E: LAND DEVELOPMENT AND UTILISATION.** Table `No. | Location | Current Use of Land | Development Undertaken During the Quarter | Planned Development`, 6 rows.
- **SECTION F: QUARTERLY SUMMARY.** Two-column table `Indicator | Number` with **no No. column**, 8 fixed rows:
  - Total number of church land properties
  - Total number of properties with land titles
  - Total number of properties without land titles
  - Total number of properties with survey plans
  - Total number of properties with unresolved land disputes
  - Number of new land acquisitions during the quarter
  - Number of properties surveyed during the quarter
  - Number of properties with marked boundaries
- **FOR CUC OFFICE USE** (bold): `Date Received: ____`, `Reviewed By: ____`, `Remarks: ____`, then a tab-indented `Signature: ____`.

- **Signature by the reporting officer:** none beyond the header name. **Stamp:** none. **Footer:** none.

---

## 11. STEWARDSHIP QUARTLY PROGRESS REPORT FORM

- **Source:** `STEWARDSHIP QUARLY REPORT CENTRAL UGANDA CONFERENCE.docx`.
  - The **file name** has "QUARLY"; the **printed title** has "QUARTLY". `docs/source-typos.md` records "QUARLY" as the printed title, which is wrong: the document body says QUARTLY.
- **Page:** A4 portrait (11906 × 16838). All margins 1440.
- **Proposed title:** Stewardship Quarterly Progress Report Form.
- **Level:** **church**. The paper has a `CHURCH:` field and a "Local church Treasurer" signature.
- **Cycle:** quarterly.
- **Letterhead (centred, plain):** `CENTRAL UGANDA CONFERENCE,` (trailing comma) / `STEWARDSHIP QUARTLY PROGRESS REPORT FORM`.

**Header fields** (dotted leaders, "…"):

- `Date: ……` and `Month……`. The build prompt approves changing "Month" to "Quarter".
- `DISTRICT: ……` and `CHURCH: ……`.
- `Total Membership: ……` (integer).
- `Membership Participating in Returning Tithe: …… Percentage: ……` (integer and %).
- `Membership Participating in Giving Offering: …… Percentage: ……` (integer and %).

**Tables:**

- **Tithes and Offerings Received** (bold). Table `(blank) | 1st Month | 2nd Month | 3rd Month`, 3 fixed rows, values in UGX:
  - Total Tithe Returned
  - Total Offering Given
  - Total Sum of T & O. This is a calculated total, the sum of the two rows above, per month.
  - There is no total column across the months.
- **Stewardship Activities** (bold). Table with the same month columns, 9 fixed rows, all integers:
  - Stewardship WOP
  - Total attendence (attendance at the WOP)
  - Seminars Conducted
  - Total Attendance (attendance at the seminars)
  - Visits Conducted
  - Commitments Signed
  - Standing Orders Sent
  - App. Letters Issued (KAH)
  - Stewardship Sabbath conducted
  - **Q (P29):** "WOP" presumably means Week of Prayer, and "App. Letters Issued (KAH)" presumably means appeal letters for Kireka Adventist Hospital. Confirm both expansions before they go in print.

**Questions:**

- `Do you have a strategic plan for the Stewardship Ministries at your local church? …`. There is a single "…" leader and no Yes/No boxes. **Q (P30):** a yes/no answer, as the definition has it, or free text?
- `What Challenges do you face in this ministry? ……`, followed by 2 full dotted lines.
- `What are your proposed remedies to these Challenges? ……`, followed by 1 full dotted line.

**Signatures and Rubber Stamp:** (bold)

- `Stewardship Coordinator, Name: …… Sign ……`
- `District Leader Name: …… Sign ……`
- `Local church Treasurer, Name: …… Sign ……`
- A rubber stamp is required; no box is drawn for it.

**Footer:** none.

**Q (P31):** the paper is one form per church. The definition (`subject_level: district`, layout `blocks`) produces one district report with a block per church. Should the print show one page per church (matching the paper), or all churches on one sheet?

---

## 12. Church Development Department Bi-annual Report

- **Source:** `Uganda Union Mission - Development Form .docx`. The file name says Uganda Union Mission; the heading says Central Uganda Conference.
- **Page:** A4 portrait. All margins 1440.
- **Proposed title:** Church Development Department Bi-annual Report.
- **Level:** district.
- **Cycle:** bi-annual. **Q (P32):** which months close the two halves (June and December)?
- **Letterhead (Heading 1, centred, bold):** `CENTRAL UGANDA CONFERENCE` / `Church Development Department` / `Bi-annual Report`.

**Body:**

- Note (bold): `*This report/record entails church property and developments and should be filled with accuracy as it will be the actual representation of an entity`.
- `CHURCH DISTRICT: ……` (bold).
- **Organization** (bold):
  - `Number of all congregations: ……` (unnumbered)
  - a) `Number of Organized churches:`
  - b) `Number of Companies:`
  - c) `Number of Sabbath School branches:`
  - All integers.
- **Structures** (bold), sub-heading **Churches** (bold):
  - a) `Number of churches with complete church buildings:`
  - b) `…with incomplete church structure:`
  - c) `…with only land:`
  - d) `Number of churches renting:`
- **Lands** (bold):
  - `Total number of churches owned lands: ……` (unnumbered)
  - a) `Number of lands with titles:`
  - b) `Number of churches on Kabaka Land:`
  - c) `Number of lands with agreements only:`
  - d) `Number of lands without any documents:`
- **Worker's houses** (bold), "Number of organized churches…":
  - a) `…with a complete worker's house:`
  - b) `…with an incomplete worker's house:`
  - c) `…without a worker's house:`
  - d) `…renting a worker's house:`
- **Church Projects** (bold), lettered a) to t) with integer values except where noted:
  - a) Number of church based Primary Schools
  - b) Number of church based/government aided Primary schools
  - c) Number of church related Primary Schools
  - d)–f) the same three for Secondary Schools
  - g)–i) the same three for Vocational Schools
  - j)–l) the same three for Tertiary Schools
  - m) Number of church based health facilities
  - n) Number of church based/government aided health facility
  - o) Number of church related health facility
  - p) Number Local church development (major and minor) fundraisings conducted
  - q) Total amount generated from local church development fundraisings (UGX)
  - r) Number of land /Items/ buildings donated as Planned Giving and Trust Service
  - s) List the projects ran by churches in your district: (1 long dotted line, long text)
  - t) List the projects / business ran by members but brings together church members: (1 long dotted line, long text)
- **Members status** (bold):
  - a) Number of baptized members with basic education (P.7)
  - b) Number of baptized members without basic education (P.7)
  - c) Number of baptized members in self-employment
  - d) Number of baptized members under employment
  - e) Number of baptized members without a job
- **Development Oriented Seminars** (bold): table `No. | Dates | Type of Seminar | Church/District/Zone | Facilitator | Attendance`, 10 numbered rows. Repeating; Attendance is an integer.

**Signature blocks** (each heading bold):

- `Reported by`: `Development Director: (Name) …… (Date) …… (Signature) ……`
- `Checked by`: `Treasurer: (Name) …… (Date) …… (Signature) ……`
- `Approved by`: `DISTRICT LEADER: (Name) …… (Date) …… (Signature) ……`

**Stamp:** none. **Footer:** none.

---

## 13. YOUTH MINISTRIES REPORTING ACTIVITIES

- **Source:** `YOUTH MINISTRIES REPORTING ACTIVITIES.docx`.
- **Page:** US Letter portrait (12240 × 15840). All margins 1440.
- **Proposed titles:** Youth Ministries Monthly Report (`youth_m`) and Youth Ministries Quarterly Report (`youth_q`), split as the build prompt directs.
- **Level:** district (implied).
- **Cycle:** monthly and quarterly items in one document.
- **Letterhead:** none.
- **Header fields:** **none** (no district, period, or name). **Q (P33):** confirm that the app's added header fields (District, Month/Quarter, Submitted by) are acceptable.

**Body.** The numbering below is the numbering Word actually renders, worked out from `numbering.xml` start values.

- **A. YOUTH MINISTRIES** (bold)
  - *Monthly Reporting*:
    1. Number of youth-led evangelistic and community service activities conducted.
    2. Number of young people participating in youth ministry activities.
    3. Number of youth baptisms during the reporting period.
  - *Quarterly Reporting* (numbering continues):
    4. Number of active Adventurer, Pathfinder, Ambassador, and Young Adult Clubs/Ministries.
    5. Number of Master guides and Senior Youth Leaders
    6. Membership of each club/ministry, disaggregated by gender.
    7. Investitures and Inductions held including the number
- **B. PUBLIC CAMPUS MINISTRIES (PCM)**
  - *Monthly Reporting*:
    1. Number of PCM fellowship or outreach activities conducted.
    2. Number of students participating in PCM activities.
  - *Quarterly Reporting*:
    3. Number of active PCM associations.
    4. Number of students in association
    5. Number of students baptized through PCM initiatives.
- **C. CHAPLAINCY MINISTRIES**
  - *Monthly Reporting*:
    1. Number of Church schools in your district
    2. Number of church-related schools
    3. Number of primary schools
    4. Number of secondary schools
    5. Number of spiritual programs conducted in schools and other institutions.
    6. Number of institutions reached through chaplaincy ministry.
  - *Quarterly Reporting*. The list **restarts at 3**, so these two print as 3 and 4. This looks like a copy error: they "should" be 7 and 8.
    3. Number of active chaplains serving in institutions.
    4. Number of baptisms resulting from institutional ministry.
- **D. MUSIC MINISTRIES**
  - *Quarterly Reporting*:
    1. Number of active church choirs and organized singing groups.
    2. Number of music training or capacity-building programs conducted.
    3. Number of music evangelism or outreach activities conducted.

**Notes on the items:**

- Every item is a sentence with no answer line. Values are integers, apart from A6, a breakdown by club and gender, and A7, a count of events plus a count of persons.
- **Q (P34):** A6. The definition builds a matrix of Adventurer / Pathfinder / Ambassador / Young Adult × Male / Female. Confirm those four rows; the paper's A4 also mentions "Clubs/Ministries".
- **Q (P35):** A7. "Investitures and Inductions held including the number": the definition splits it into two rows, both numbered "4". Should it be two values (events held, and persons invested or inducted)? **Answered by D87:** investitures and inductions are separate. Each has services held in the district and persons by club (Adventurer, Pathfinder, Ambassador, Master Guide and Senior Youth Leader).
- **Q (P36):** C monthly items 1–4 (numbers of schools) are fairly static facts. Should they be asked every month?

**Signature, stamp and footer:** none.

---

## 14. LOCAL CHURCH REPORTING FORM (Adventist Health Ministries)

- **Source:** `Local_church_H_Rep3.jpg` (front) and `Local_church_B_Rep3.jpg` (back). These are photos of a printed sheet.
- **Page:** looks like A4 portrait. **Q (P37):** confirm A4 against Letter; it cannot be measured from a photo.
- **Proposed title:** Local Church Health Ministries Quarterly Report.
- **Level:** church.
- **Cycle:** quarterly.
- **Owner:** Health Ministries.
- **Handwritten marks:** a blue-ink "3" at the top and bottom of **both** sides. This is a hand-written set number, not printed.

**Letterhead (front only):**

- Left: the Adventist Health Ministries logo (stylised hands and flame), then `Central Uganda Conference` / `Adventist Health Ministries` (large).
- Right, after a vertical double rule: `Kireka Hill 2Km from Jinja Road` / `Tel: 0414662974` / `Email cuchealthministries@gmail.com` (underlined).
- A thick horizontal rule underneath.

**Title (front):** `LOCAL CHURCH REPORTING FORM` (bold, underlined), with the italic subtitle `(To be filled and submitted on the 12th Sabbath of every Quarter)`. "th" is superscript.

**Header fields:**

- `Quarter Ending: Month ____ Year ____`
- `Church: ____` and `Church District: ____`
- `Health Ministries Director: ____ Tel: ____ Email: ____`

**Numbered items, front:**

1. `Availability of a Functional Health Committee?` Yes ☐ No ☐; `No. of Meetings held____` (integer).
2. `Number of Health Professionals in your church____` (integer); `Level of Participation (0-10) ____` (integer 0–10).
3. `Availability of an inducted Health & Wellness Club?` Yes ☐ No ☐; `Registration No. ____` (text).
4. `Was a health sermon preached in your church?` Yes ☐ No ☐; `No. of Sermons____`.
5. `Was a health Topic taught in your church?` Yes ☐ No ☐; `No. of Topics____`.
6. `Health seminar hosted in your church?` Yes ☐ No ☐; `Total Number of Seminars____`.
   - Then `(Classify the seminars by writing the number of seminars in the boxes)`, with four number boxes: Lifestyle (NCDs) ☐, Health Revival ☐, Health Evangelism ☐, Health Leadership ☐.
7. `Does your church have the following in place?` *Tick all that is available.* (italic). Eleven tick boxes, in printed order:
   - Clean toilet/latrine
   - Clean and Neat Compound
   - Tree(s)
   - Flower(s)
   - Utensil Rack/stand
   - Waste disposal pit
   - Diaper Pit
   - Waste Bins
   - Bin liners
   - Access to water and soap for Handwashing
   - Access to water for Drinking
8. `Please tick all the health diagnostic & therapeutic equipment available at your church?` Fourteen tick boxes:
   - BP Machine
   - Infrared thermometer
   - Glucometer
   - Over the counter drugs
   - Weigh scale
   - Hb & Lipid Meter
   - Height board
   - BMI Chart
   - First Aid Box
   - Health Banner
   - Privacy screen
   - Storage Cabin
   - a Couch
   - a health tent
9. `Did you conduct a Health/Medical camp this quarter?` Yes ☐ No ☐; `No. of Camps____`.
   - `Number of Persons attended.  SDA____ non-SDA____ Total____`. Total = SDA + non-SDA.
10. `Did you organize/host blood donation drive?` Yes ☐ No ☐; `Units of blood____`.
11. `Is your Department involved in any evangelistic outreach programme?` Yes ☐ No ☐.
    - `Number of persons baptized from your department contribution to evangelism____`.
12. `Do you implement the Adventist Family Health Model (AFHM) project?` Yes ☐ No ☐.
    - `Number of Families/homes visited and assessed____ of which____ are of standard.` The second value must be ≤ the first.

**Footer (both sides):** centred SDA church logo | Health Ministries logo, then `Seventh-day Adventist Church` / `Central Uganda Conference` / `Health Ministries` (small print).

**Back side** (no letterhead; items continue):

13. `Community Service:`
    - `Have you Conducted any community health outreach service?` Yes ☐ No ☐.
      - `If Yes, Please specify (e.g. community cleaning, bush clearance etc.)`, a dotted line and 2 further dotted lines (long text).
    - `Are you currently involved in any community project (s)?` Yes ☐ No ☐.
      - `If yes, please indicate the type (s). (e.g. cooking class, drug abuse awareness, dispensary etc)`, a dotted line and 3 further lines.
14. `Is there any health programme you would like to report on?` Yes ☐ No ☐.
    - `If Yes, please use this space to report`, a dotted line and 3 further lines.
15. `List down any challenges you face as a department or individual in carrying out your activities.`, then 4 dotted lines.
16. `In case you need any assistance from the conference in your department, Please specify below`, then 4 dotted lines.
17. `Please List your department's future plans for your church in the next quarter.`, then 4 dotted lines.

**Signature, distribution and stamp:**

- `Signed by ________ on this date of ________`. No role is printed. **Q (P38):** the signer's role (the Health Ministries Director?).
- `cc. District/Zone Leader`.
- **Stamp:** none.

**Questions:**

- **Q (P39):** item 2, "Level of Participation (0-10)": of whom (the health professionals), and is it a 0–10 rating?
- **Q (P40):** the "Quarter Ending: Month" plus "Year" pair. The app should take this from the period. Confirm it should print as the last month of the quarter.

---

## 15. MEDICAL/HEALTH CAMP REPORT FORM

- **Source:** `medical_Camp_F.jpg` (front) and `Medical_Camp_B.jpg` (back).
- **Page:** appears to be A4 portrait (**Q (P37)** applies).
- **Proposed title:** Medical/Health Camp Report Form.
- **Level:** church or organizing committee, per event.
- **Cycle:** per event, not periodic.
- **Owner:** Health Ministries.
- **Handwritten marks:** a blue-ink "1" at the top of both sides and a small "1" at the bottom.

**Front:**

- **Letterhead:** identical to #14.
- **Title:** `MEDICAL/HEALTH CAMP REPORT FORM` (bold, underlined), with the italic subtitle `(To be filled and submitted through the conference health email)`.
- **Fields:**
  - `Medical Camp Site:____` (text).
  - `Organized by:____` (text).
  - `Duration/Period: ____ (number of days)`, `From: ____ (date)`, `to: ____ (date)`. Days could be calculated from the two dates.
  - `Total Number of Patients: ____ Of whom ____ SDA and ____ Non-SDA`. Integers; total = SDA + Non-SDA.
  - `Total Number of Health Workers: ____ of whom ____ Professionals and ____ Students`. Integers; total = Professionals + Students.
  - `Ratio of Health Workers to Patients:`, a boxed value (calculated). Beside it, in italics: `(Please attach a list of all health workers on the report)`.
  - **Q (P41):** how should the ratio print ("1 : 25" or a decimal)?
- **`Services Provided:`** (bold), subtitle `(Please tick all that applies and list what is not included)` (italic):
  - Tick boxes: Health Education ☐, Preaching ☐, Counselling ☐, Literature Distribution ☐.
  - Baptisms ☐ and `No. Baptisms: ____`.
  - Community Health Services ☐ and `Specify the activity:____`.
- **Two side-by-side tables:**
  - Left, `Clinical Services | No. Pts`, 11 fixed rows:
    - Lifestyle diagnostics (BP, BMI)
    - Laboratory diagnostics
    - Medical Services
    - Surgical Services
    - Dental Services
    - Physiotherapy Services
    - Ophthalmology Services
    - Immunization/vaccination
    - Ca Screening (Breast, Cx, Prost)
    - Family Planning
    - HIV Screening and Testing
  - Right, `Other clinical Services | No. Pts`: 2 pre-printed rows (Safe Male Circumcision, Free reading glasses), then blank rows for other services. Repeating; the label is typed in.
    - **Q (P42):** the number of blank rows in the right-hand table. It appears to be 9, which would make 11 rows in all to match the left table, but perspective makes the count uncertain.
  - **Q (P43):** should either table have a total row? None is printed.
- **Footer:** the same logos as #14.

**Back:**

- `Most Prevalent Conditions: 1.____ 2.____` (text × 2).
- `Least Prevalent Conditions 1.____ 2.____` (text × 2; no colon after the label).
- `Sponsors:` with `Main Sponsors ____` (1 line) and `Other Sponsors____` (3 lines).
- `Challenges`, then 6 lines.
- `Recommendations`, then 5 lines.
- `Specific Requests from the Conference`, then 2 lines.
- *`The report is compiled and submitted by:`* (italic), then two signature blocks side by side, each with lines captioned (italic) `Name`, `Signature`, `Date`:
  - Left: `Chairperson` (bold) / `Organizing Committee`.
  - Right: `Church Pastor` (bold) / `Organizing Church`.
- **Stamp:** none.
- **Footer:** the same logos.

---

## 16. ATTACHMENT OF HEALTH WORKERS

- **Source:** `Health_workers_att.jpg`.
- **Page:** appears to be A4 portrait.
- **Proposed title:** Attachment of Health Workers (Medical/Health Camp).
- **Level and cycle:** per event; an attachment to #15.
- **Handwritten marks:** a blue-ink "2" at the top and a small "2" at the bottom.
- **Letterhead:** none.

**Body:**

- Title, top left: `ATTACHMENT OF HEALTH WORKERS` (bold, underlined).
- Instruction (italic, centred): `Please indicate the health workers Professional registration number under registration #` / `Or *Student* under registration # in case the health worker is still under training`. "Student" is in bold.
- Table `# | Name of Health Worker | Cadre/Expertise | Registration # | Contact`:
  - 1 blank row directly under the header;
  - rows numbered 1–25;
  - 1 blank row after row 25.
  - Repeating; text in every column.
  - The right edge of the photo is cut off at the Contact column. **Q (P44):** is there another column to the right of Contact?
- **Rules:** the row count should equal "Total Number of Health Workers" on #15. The number of rows whose Registration # is "Student" should equal "Students".
- **Footer:** the same logos as #14.

---

## 17. Treasurer's Cash Book (local church)

- **Source:** `Treaseres_Cash_Book1.jpg` (upper page) and `Treasurers_Cash_book2.jpg` (lower part of the same page). A printed book page in red/pink ink with a serial number. It may be a carbon or duplicate book.
- **Page:** a wide landscape page, larger than A4 judging by the column count. **Q (P45):** the original book size is unknown.
- **Proposed title:** Church Treasurer's Cash Book.
- **Level:** church.
- **Cycle:** weekly, per Sabbath. The header says `Month:` and `Date:`, while the statement block says "Funds Received for the Week" and "Balance as at end of week". **Q (P46):** is one page one Sabbath/week or one month?

**Header:**

- The top line is cut off by the photo; only `…easurer's Cash Bo…` is visible. **Q (P47):** the full printed title and anything above it (a conference name or logo).
- `SDA Church ________`.
- Red serial number top right: `226019` (pre-printed).
- `Month:` · `Date:` · `B No.`. **Q (P48):** what is "B No." (book number, batch number or banking-slip number)?

**Main table:** one row per giver or receipt. Columns, left to right:

| # | Header as printed | Group | Type |
|---|---|---|---|
| 1 | Name | | text (the member's name, or "Loose cash" in the sample) |
| 2 | Gender M/F | | M/F |
| 3 | Receipt Number | | text/integer |
| 4 | Receipt Total | | UGX (the sum of columns 5–last on the row) |
| 5 | Tithe | | UGX |
| 6 | Camp Meeting Offering | | UGX |
| 7 | Sabbath School | COMBINED OFFERING | UGX |
| 8 | Birthday Thanks | COMBINED OFFERING | UGX |
| 9 | Divine Offering | COMBINED OFFERING | UGX |
| 10 | 13th Sabbath | | UGX |
| 11 | GC Session | | UGX |
| 12 | Kireka Adv. Hospital (Eddwaliro) | | UGX |
| 13 | Prime Radio | | UGX |
| 14 | Camp Meeting Expense | | UGX |
| 15–18 | (blank headers) | | UGX. Headed by hand in the sample ("Social welfare", "Lunch" and two short unreadable abbreviations), so these are user-defined local-fund columns. |
| 19 | Combined Offering (LCB) '50% | | UGX |

- **Q (P49):** confirm the number of blank user-defined columns. Four are visible.
- **Q (P50):** what does "(LCB)" stand for (local church budget?), and is column 19 calculated as 50% of the combined offering (columns 7–9), with the other 50% remitted? The bottom block lists "Combined Offerings - 50%" under Trust Funds Remitted.
- The name column's left edge is cut off. **Q (P51):** is there a row-number column?
- **Body rows:** about 30 ruled lines. **Q (P52):** the exact count is not clear from the photo.
- **TOTAL row:** label `TOTAL`, with a total under every money column.

**Bottom block, left to right:**

1. `Total No. Of Participants` (a box; integer, the count of giver rows).
2. `Trust Funds Remitted` | `Shs.`, rows:
   - Tithe
   - Campmeeting Offering
   - Combined Offerings - 50%
   - 13th Sabbath
   - GC Session
   - Kireka Adv. Hospital (Eddwaliro)
   - Prime Radio
   - 2–3 blank rows
   - `Total Remitted`
3. `Funds Remitted` | `Shs.`, rows:
   - Cash
   - Total Bankslips (Cash Deposits)
   - Total Bankslips (Cheques)
   - Total Cheques
   - **Grand Total**
   - then signature rows: `Church Treasurer`, `Church Pastor`, `District Treasurer`, `Conference Auditor`
   - **Q (P53):** do the signature rows take a signature in the `Shs.` column? No separate signature column is printed.
4. `Statement of Local Church Funds (Church Offering, Building Funds etc)` | `Shs.`, rows:
   - Balance Brought Forward
   - Funds Received for the Week
   - (blank)
   - **TOTAL**
   - **Less Payment**
   - Balance as at end of week
   - **Break Down**
   - Cash in Hand
   - Cash at Bank
5. **For Official Use Only:** `Received by ……… Date ………` and `Receipt No. ………`.

**Stamp:** none printed.

---

## 18. LOCAL CHURCH TREASURY CASH DECLARATION FORM

- **Source:** `Cash_Declaration_Form.jpg`.
- **Page:** portrait, a half-book or A4 page (**Q (P45)**).
- **Proposed title:** Local Church Treasury Cash Declaration Form.
- **Level:** church.
- **Cycle:** per banking or Sabbath; it accompanies the cash book.

**Header:**

- The top is cropped and tilted: `…RAL UGANDA CONFERENCE` / `…CHURCH TREASURY CASH DECLARATION FORM`, with a logo partly visible top left. **Q (P54):** the full first line (presumably "CENTRAL UGANDA CONFERENCE") and the logo.
- Red serial number `19537` (pre-printed).
- Three header fields on the left whose labels are cut off: `…` (the sample holds a date), `…H:` (the sample holds a church name), `…T:` (the sample holds a district name). **Q (P55):** the exact labels; probably DATE / CHURCH / DISTRICT.
- Right: `Receipt No. From ………… To …………`.

**Table 1, local cash:**

- Columns `(row no.) | DENOMINATION (UGX) | QTY | AMOUNT`.
- Rows 1–10 carry fixed note and coin values: 50,000 · 20,000 · 10,000 · 5,000 · 2,000 · 1,000 · 500 · 200 · 100 · 50.
- AMOUNT = value × QTY.
- Last row: `TOTAL CASH`.

**Table 2, `OTHER CURRENCIES i.e. Kshs, USD...`:**

- Columns `NO. | DENOMINATION | QTY | AMOUNT`.
- Rows 1–3 plus 1 blank row. The denomination is typed in.
- **Q (P56):** is AMOUNT in the foreign currency or converted to UGX? Is an exchange rate needed?

**Table 3, `CHEQUES/EFT/MOMO`:**

- Rows 1–3, then a row labelled `TOTAL CASH`.
- The three columns follow on from the table above, so they have no headers of their own. **Q (P57):** what are the column meanings for cheques/EFT/MoMo (reference, ?, amount)? Is the second "TOTAL CASH" meant to read "TOTAL CHEQUES/EFT/MOMO"?

**Totals:**

- `Total Trust Funds: ……`
- `Total Local Funds: ……`
- `TOTAL BANKINGS ……` = Trust + Local. **Q (P58):** should it also equal the sum of the cash, foreign-currency and cheque totals?

**Declaration of Treasury Team** (bold):

1. `TREASURER'S NAME: …… SIGNATURE: ……`
2. `STEWARDSHIP LEADER'S …… SIGNATURE: ……` ("NAME" is missing after LEADER'S)
3. `FIRST ELDER'S NAME: …… SIGNATURE: ……`
4. `PASTOR'S NAME: …… SIGNATURE: ……`
5. `TREASURY TEAM THAT HAVE PARTICIPATED …… SIGNATURE: ……`, then `NAME: …… SIGNATURE: ……` × 2 and `NAME: ……` × 1.
   - **Q (P59):** the third NAME line's signature is not visible (the sheet curls). Is it 3 names with 3 signatures?

**Note (bold, caps):**

- `NOTE: 1- DECLARATION SHOULD BE STAMPED`
- `2- PASTOR , ELDER & STEWARDSHIP LEADER SHOULD SIGN AFTER THE DEPOSIT SLIP IS ATTACHED`

**Stamp:** required (by Note 1). The sample is stamped with the church's rubber stamp, which includes a "Date:" line.

**Footer:** cut off at the bottom of the photo. **Q (P60):** is there anything printed below Note 2?

---

## 19. MONTHLY TITHE / OFFERING REGISTER

- **Source:** `Monthly_Tithe_Reg.jpg`.
- **Page:** landscape, a wide register page (**Q (P45)**).
- **Proposed title:** Monthly Tithe and Offering Register: Members Involved in Tithes and Offerings.
- **Level:** church, with one row per member.
- **Cycle:** monthly by title. **Q (P61):** the header asks for `QUARTER`, not month. Monthly or quarterly?

**Heading (centred, three lines):**

- `SEVENTH-DAY ADVENTIST CHURCH CENTRAL UGANDA CONFERENCE` (bold)
- `MONTHLY TITHE / OFFERING REGISTER`
- `TOTAL MEMBER INVOLVED IN TITHES AND OFFERINGS`

**Header fields:**

- `…………… DISTRICT…………… QUARTER……………`.
- The first label is cut off on the left; only "…COMPANY" is faintly visible. **Q (P62):** the exact label, perhaps "CHURCH/COMPANY".

**Table:**

| # | Header as printed | Type |
|---|---|---|
| 1 | (row no., pre-printed 1, 2, 3 …) | |
| 2 | …'s Name (the left part is cut off; **Q (P63):** probably "Member's Name") | text |
| 3 | Age | text/category (the sample shows "Ad", so it is an age group, not years). **Q (P64):** what are the allowed values (Ad = adult, Y = youth, C = child?) |
| 4 | Sex | M/F |
| 5 | Tithe | UGX |
| 6 | Comb/ Off | UGX |
| 7 | Sabb Sch | UGX |
| 8 | Camp Off | UGX |
| 9 | Camp Exp | UGX |
| 10 | Prime | UGX |
| 11 | Hope Cha | UGX |
| 12 | KAH | UGX |
| 13 | 13TH Sabb | UGX |
| 14 | Local Off | UGX |

- **Rows:** pre-numbered and repeating; at least 26 are visible and the page continues below the photo. **Q (P65):** the total number of rows, and whether there is a TOTAL row or footer.
- **Signature/stamp:** none visible.

---

## 20. CUC SABBATH COLLECTIONS DISTRICT ANALYSIS

- **Source:** `Analysis.jpg`. A computer (spreadsheet) printout, not a form to fill in. It is an **output report**.
- **Page:** landscape. **Q (P66):** paper size unknown.
- **Proposed title:** CUC Sabbath Collections District Analysis.
- **Level:** district, with one block per church.
- **Cycle:** annual view with month columns, refreshed monthly.
- **Probable owner:** Treasury.

**Layout:**

- Title band across the top: `CUC SABBATH COLLECTIONS DISTRICT ANALYSIS`.
- Top-left cells: `YEAR | 2026` (dark band), then `BWEYOGERERE DISTRICT`.
- Columns: [church name, merged down the block] | [row label] | Jan … Dec | TOTAL.
- A dark band of month headings (`Jan … Dec`, `TOTAL`) is repeated above every church block.
- **Rows per church block, in order (17):**
  - Tithe
  - Tithe Variance
  - Combined
  - Combined Variance
  - Camp Offering
  - Camp Off Variance
  - 13th Sabbath
  - 13th Sabb. Var
  - Prime Radio
  - Prime Radio Var.
  - KAH
  - KAH Variance
  - Hope TV
  - Hope TV Variance
  - CUC Media Center
  - CUC Media Center Var.
  - **TOTAL**
- **Variance rows:** month-on-month % change. For example, Feb tithe 5,335,550 against Jan 4,618,300 gives +15.53. January is blank. A month with no data shows −100.00 (a formula artefact; the app should show a blank instead).
- **Number formats:** amounts with 2 decimals and thousands separators; variances with 2 decimals. Some amount cells have no separators (for example 61000), which is inconsistent formatting in the source.
- **Sample church blocks visible:** BWEYOGERERE, KIREKU, KIRINYA (data, not labels).
- **Q (P67):** in the photo the TOTAL column values sit about one row lower than their labels (for example the tithe total is printed on the "Tithe Variance" line). This is a print/merge misalignment in the source or perspective. The rebuild should place the totals on the amount rows. Confirm.
- **Q (P68):** the analysis categories are Tithe, Combined, Camp Offering, 13th Sabbath, Prime Radio, KAH, Hope TV and **CUC Media Center**. The monthly financial definition instead has Tithe, Camp Off, Combined offering, 13th Sabbath, KAH, Prime, Hope T.V and **ADRA**: no CUC Media Center, and an extra ADRA. Which list is authoritative?
- **Signature/stamp/footer:** none visible.

---

## 21. Monthly financial report: phone layout (spec, not a paper form)

- **Source:** `monthly-financial-report-phone.md`. A UI specification for screens 720 px or narrower, not a scanned paper form.
- **Fields:**
  1. Name of pastor (text, required)
  2. Month (month picker, required)
  3. Church (dropdown, required)
  4. Tithe
  5. Camp Off
  6. Combined offering
  7. 13th Sabbath
  8. KAH
  9. Prime
  10. Hope T.V
  11. ADRA
  12. Total (read-only; the sum of 4–11, with thousands separators, 0 when empty)
  - Fields 4–11 are whole numbers ≥ 0.
- **Notes from the spec:**
  - There are no buttons on the form.
  - The form does not validate required fields; the server checks pastor, month and church.
  - Style tokens (light and dark) are given for the on-screen form only.
- **Print:** no paper original exists. See the mapping table for how this relates to #17, #19 and #20.

---

## Mapping: paper form → existing definition

The app currently renders every definition in a generic fill/view screen and does not reproduce the paper layout. The "differs from the hard copy" column lists what can be read from the definition JSON.

| # | Paper form | Definition key | Verdict | Gaps, and how the submitted-report view differs from the hard copy |
|---|---|---|---|---|
| 1 | Pastoral Performance Evaluation | none (only `templates/starter_departmental_q.json`, a generic starter) | **missing** | Needs a new definition: pastor-level, quarterly, owner Ministerial. Fixed 10-row Target/Actual/Achievement/Comment table, 4 narrative blocks. No signature on the paper (P6). |
| 2 | Monthly Report to the Office CUC President | `church_monthly` | **same** (columns match 1:1; month/year parameterised) | The definition adds `column_groups` ("Membership", "Money, running totals for the year", …) that are **not** on the paper. It adds a declaration and header (month/year, submission date) not on the paper. No TOTAL row and no district header line, unlike variant 2b (P9). |
| 3 | District Leader Monthly Report | `district_monthly` | **same**, minor gaps | The paper cover heading "DISTRICT STATISTICAL QUARTER REPORT … fifth day" is not represented (P10). J and M are single long-text boxes; the paper has 4 numbered lines for J. K and L are repeating with min 0; the paper prints 4 and 5 rows. N stores only the name and a tick-box declaration; the paper has Name, Signature and Date lines. Section I is typed yes/no; the paper says "Status/Remarks" (P12). E7 is typed currency (P11). |
| 4 | Sabbath School Quarterly | `sabbath_school_q` | **same** | Quarter and year are one header item on the screen but two blanks on paper. Section K is four long-text boxes; the paper has 3 numbered lines each. L has a declaration and name but no Signature or Date lines. A4 total is calculated in the definition, not on the paper. |
| 5 | Personal Ministries Quarterly | `personal_ministries_q` | **same** (two-column item layout, duplicate 13 kept) | The definition adds a declaration not on the paper. Item 24 is calculated (P18). Item 29 is a label plus a number (P17). The paper has no district field (P14). |
| 6 | Digital Media Quarterly | `digital_media_q` | **same**, with gaps | Groups and notes are encoded in `column_groups`, and `printed_rows: 20` matches. The paper has a **Totals** row, which the definition has no explicit total for (P19). The podcast note has no column (P20). The TikTok and Instagram notes repeat "Facebook pages", and the definition keeps that copy error. |
| 7 | Secretary's Statistical Report | `secretary_stats_q` | **same** grid, minor gaps | Column codes are stored as keys (`21`, `2b`, …). The paper's first column "District" (code 1 or 7) is replaced by the church-name row label (P22, P23). The title copies the xls typo "Secterary's", while the docx copy is spelled correctly. The definition adds a declaration. |
| 8 | Women's Ministries Statistical Report | `womens_ministries_q` | **partly covered** | Level mismatch: the paper is **one conference sheet with a row per zone/station** (6 fixed plus 1 blank); the definition is one zone-level record of fields. The conference print must compile zone submissions into rows. Label bug: the paper column is "Reclaimed Members" followed by "Training Seminars"; the definition has "Reclaimed" and "**Members Training Seminars**". |
| 9 | District Church Statistics "quoter" | `church_tithe_q` | **partly covered** | The paper has 14 unheaded columns and its rows are mislabelled. The definition's 14 columns are invented per the build prompt and must be confirmed (P26). The paper prints 15 numbered and 4 blank rows. |
| 10 | Quarterly Church Land Reporting | `land_q` | **same** | Repeating tables have min 0; the paper prints 10/5/6/6/6 rows. The definition's print orientation is portrait; the paper is landscape. Section F rows are numbered 1–8 in the definition but unnumbered on paper. The Office-use block is role-restricted (executive_secretary), which is correct. |
| 11 | Stewardship Quarterly Progress | `stewardship_q` | **partly covered** | Level mismatch: the paper is **per church**; the definition is a district report with a block per church (P31). The CHURCH header field is replaced by the per-church block. The signature lines have Name only; the paper has Name and Sign, plus a rubber stamp. The title keeps the typo "QUARTLY". "Month" → "Quarter" is an approved change. |
| 12 | Development Bi-annual | `development_h` | **same** | Church Projects is rendered as a 3-column table (No., Indicator, Number); the paper has a lettered list with dotted leaders. The signatories have Name only; the paper has (Name)(Date)(Signature) for Reported, Checked and Approved by. The definition adds one declaration. |
| 13 | Youth Ministries Reporting Activities | `youth_m` + `youth_q` | **same** (split as approved), minor gaps | The definition adds header fields that are not on the paper (P33). `youth_q` A is numbered 1, 2, 4, 4 (duplicate "4"), while the paper is 4, 5, 6, 7. A6 is rendered as an invented 4×2 matrix (P34). C quarterly is renumbered 1, 2; the paper prints 3, 4. |
| 14 | Health: Local Church Reporting Form | none | **missing** | Needs a new church-level quarterly definition with Yes/No + count pairs, tick-box groups (11 + 14), seminar classification boxes, narratives 13–17, the "Signed by … on this date of" block, and "cc. District/Zone Leader". Health letterhead and footer logos. |
| 15 | Health: Medical/Health Camp Report | none | **missing** | Needs an event-based definition (no period cycle), with calculated totals and ratio and two clinical-services tables (fixed + repeating). Two signature blocks. Attach #16. |
| 16 | Health: Attachment of Health Workers | none | **missing** | A repeating 4-column table (25 rows printed) as part of #15. |
| 17 | Treasurer's Cash Book | none (`monthly_financial` covers only district-level monthly remittance totals per church) | **missing** | A per-giver receipt ledger with ~19 columns, user-named local-fund columns, and remittance, funds and local-fund statements with four signatures. Not the same as `monthly_financial`. |
| 18 | Cash Declaration Form | none | **missing** | Denomination count tables, totals, treasury-team declaration, stamp. |
| 19 | Monthly Tithe/Offering Register | none | **missing** | A per-member monthly register with 10 money columns. Its categories differ from both #17 and `monthly_financial` (adds Hope Cha and Local Off; no GC Session or ADRA). |
| 20 | Sabbath Collections District Analysis | none | **missing (derived report)** | Could be generated from `monthly_financial`, but the categories differ: ADRA against CUC Media Center (P68). Needs a report and print view, not a fill form. |
| 21 | Monthly financial report (phone spec) | `monthly_financial` | **same** fields | The spec is one church per record (Church dropdown). The definition uses a `church_table` (rows per church) in a district report with `card_layout` on phones, so the totals and pastor name are per district report, not per church. The definition prints portrait with 9 money columns plus the church column; landscape is better (see D44). |

---

## Page layout choice (D44)

Every form prints on **A4**. Several originals are US Letter (#1, #3–#10, #13 and the .xls); they are re-laid on A4.

| # | Form | Orientation | Reason |
|---|---|---|---|
| 1 | Pastoral Performance Evaluation | Portrait | Header fields, a 6-column table with short numeric columns, then narrative blocks. |
| 2 | Report to CUC President (quarterly from 2027, D70) | Landscape | 18 columns of per-church figures. |
| 3 | District Leader Monthly | Portrait | Three-column question tables (No./Activity/Value) and narratives. The original pack is Letter landscape, but the content is mostly questions. |
| 4 | Sabbath School Quarterly | Portrait | Three-column indicator tables. |
| 5 | Personal Ministries Quarterly | Portrait | 29 items in a two-column list (6 narrow columns) fit A4 portrait. |
| 6 | Digital Media Quarterly | Landscape | 12 data columns with grouped headers. |
| 7 | Secretary's Statistical Report | Landscape | 18 columns (the .xls is landscape at 80%). |
| 8 | Women's Ministries Statistical | Landscape | 11 columns. Filled per district from the next quarter (D36, D65, L118); the director's zone summary has a row per district. |
| 9 | District Tithe Performance (quarter) | Landscape | 16 columns. |
| 10 | Church Land Quarterly | Landscape | Tables of 5–8 text-heavy columns (Section D has 8). The original is landscape; the definition currently says portrait. |
| 11 | Stewardship Quarterly | Portrait | Header questions and two 4-column month tables. |
| 12 | Development Bi-annual | Portrait | A long list of questions and one 6-column table. |
| 13 | Youth Ministries (monthly/quarterly) | Portrait | Short question lists. |
| 14 | Health Local Church Form | Portrait | Questions and tick boxes, 2 pages (front and back). |
| 15 | Medical/Health Camp Report | Portrait | Fields, two side-by-side 2-column tables, narratives, 2 pages. |
| 16 | Attachment of Health Workers | Portrait | A 5-column list (matches the original). |
| 17 | Treasurer's Cash Book | Landscape | About 19 money columns plus three statement blocks. May need reduced font or scaling; still A4. |
| 18 | Cash Declaration | Portrait | Narrow denomination tables and a declaration list. |
| 19 | Monthly Tithe/Offering Register | Landscape | 14 columns with a row per member. |
| 20 | Sabbath Collections District Analysis | Landscape | 14 columns (12 months, a label column and a total). |
| 21 | Monthly financial (district print) | Landscape | 10+ columns with a row per church. |

---

## Spelling/wording corrections (D9)

Each correction lists the original text, the corrected text and where it occurs.

| # | Original | Corrected | Where |
|---|---|---|---|
| 1 | 3ASTORAL | PASTORAL | File name of #1 |
| 2 | QUARLY | QUARTERLY | File name of #11; also the wrong "printed title" entry in `docs/source-typos.md` |
| 3 | STEWARDSHIP QUARTLY PROGRESS REPORT FORM | STEWARDSHIP QUARTERLY PROGRESS REPORT FORM | #11 title |
| 4 | CENTRAL UGANDA CONFERENCE, | CENTRAL UGANDA CONFERENCE | #11 letterhead (trailing comma) |
| 5 | Total attendence | Total attendance | #11 Stewardship Activities, row 2 |
| 6 | Month (header) | Quarter | #11 header (approved change in the build prompt) |
| 7 | Do you have a strategic plan … ? … | Do you have a strategic plan …? Yes / No | #11 |
| 8 | Treaseres / Treasurers (file names) | Treasurer's | `Treaseres_Cash_Book1.jpg`, `Treasurers_Cash_book2.jpg` |
| 9 | Secterary's | Secretary's | #7 .xls title (the .docx copy is already correct); also the `secretary_stats_q` title |
| 10 | Apostacies | Apostasies | #7 column 5c |
| 11 | Adjust- / ments (hyphenated over two lines) | Adjustments | #7 columns 4d and 5e |
| 12 | At End  Of Quarter (double space) | At End of Quarter | #7 column 6 |
| 13 | quoter | Quarter | #9 heading |
| 14 | Tithe Performance for the Quarter (in every Church Name cell) | (move to the heading/column header) | #9 table |
| 15 | Scholar-ships | Scholarships | #8 columns 9 and 10 |
| 16 | Scholar-ships Award through Division WM | Scholarships Awarded through Division WM | #8 column 10 |
| 17 | Evan-gelistic | Evangelistic | #8 column 7 |
| 18 | Year: ______- | Year: ______ | #8 heading (stray hyphen) |
| 19 | Number of active Small groups | Number of active small groups | #5 item "13" |
| 20 | 13 (second occurrence) | 14 | #5 numbering (P15) |
| 21 | Churches Participated This Quarter | Churches that participated this quarter | #5 item 16 |
| 22 | Food/Clothing/cash, etc Value in Ugsh. | Food, clothing, cash, etc. (value in UGX) | #5 item 18 |
| 23 | Bible Correspondence School Enrolment (VOP, etc) | … (VOP, etc.) | #5 items 7 and 8 (missing full stop after "etc") |
| 24 | The number of Community Services Conducted | Number of community services conducted | #5 item 10 |
| 25 | How many participated in the Community Services | Number who participated in community services | #5 item 11 |
| 26 | Youtube | YouTube | #6 group header |
| 27 | TIKTOK … Please list individual Facebook pages owned by the Church | TIKTOK … Please list individual TikTok accounts owned by the Church | #6 |
| 28 | INSTAGRAM … Please list individual Facebook pages owned by the Church | INSTAGRAM … Please list individual Instagram accounts owned by the Church | #6 |
| 29 | Note: 1 If AWR publishes … | Note 1: If AWR publishes … | #6 footer note |
| 30 | MONTHLY REPORT TO THE OFFICE CUC PRESIDENT –REPORT REQUIRED | MONTHLY REPORT TO THE OFFICE OF THE CUC PRESIDENT – REPORT REQUIRED | #2 title |
| 31 | Memberships | Membership | #2 column 3 |
| 32 | Total sabbath school membership | Total Sabbath School membership | #2 column 4 |
| 33 | No of … (several columns) | No. of … | #2 columns 13–18 |
| 34 | No of Lesson bought Quarterly for 4th, Qtr | No. of lesson quarterlies bought for the 4th Qtr | #2 column 14 |
| 35 | None reporting | Non-reporting | #2b district header |
| 36 | L . PRIORITIES … FOLLOWING / MONTH | L. PRIORITIES AND PLANNED ACTIVITIES FOR THE FOLLOWING MONTH | #3 heading (stray space, split line) |
| 37 | J. KEY ACHIEVEMENTS DURING THE MONTH (not bold) | (bold, like the other headings) | #3 formatting |
| 38 | Number Local church development … fundraisings conducted | Number of local church development … fundraisers conducted | #12 Church Projects p |
| 39 | List the projects ran by churches | List the projects run by churches | #12 Church Projects s |
| 40 | List the projects / business ran by members but brings together church members | List the projects/businesses run by members that bring church members together | #12 Church Projects t |
| 41 | Number of church based/government aided health facility | … health facilities | #12 Church Projects n |
| 42 | Number of church related health facility | … health facilities | #12 Church Projects o |
| 43 | Total number of churches owned lands | Total number of church-owned lands | #12 Lands |
| 44 | church based / church related | church-based / church-related | #12 throughout |
| 45 | Uganda Union Mission - Development Form (file name) | Central Uganda Conference – Church Development Bi-annual Report | #12 file name and heading mismatch |
| 46 | Number of Master guides | Number of Master Guides | #13 A5 |
| 47 | Number of students in association | Number of students in associations | #13 B4 |
| 48 | Investitures and Inductions held including the number | Investitures and inductions held (and number invested/inducted) | #13 A7 (P35) |
| 49 | C quarterly items numbered 3., 4. | 7., 8. (or 1., 2. in the split form) | #13 Chaplaincy numbering |
| 50 | Number of Backslidden Reclaimed/Restored | Number of Backsliders Reclaimed/Restored | #1 row 2 |
| 51 | Tick all that is available. | Tick all that are available. | #14 item 7 |
| 52 | Please tick all the health diagnostic & therapeutic equipment available at your church? | Please tick all the health diagnostic and therapeutic equipment available at your church. | #14 item 8 (a question mark on an instruction) |
| 53 | Storage Cabin | Storage Cabinet | #14 item 8 (**Q (P69):** confirm that "Cabinet" was meant) |
| 54 | a Couch / a health tent | Couch / Health tent | #14 item 8 (consistent capitalisation) |
| 55 | Health seminar hosted in your church? | Was a health seminar hosted in your church? | #14 item 6 |
| 56 | Number of Persons attended. | Number of persons who attended: | #14 item 9 |
| 57 | Did you organize/host blood donation drive? | Did you organize/host a blood donation drive? | #14 item 10 |
| 58 | your department contribution | your department's contribution | #14 item 11 |
| 59 | Have you Conducted | Have you conducted | #14 item 13 |
| 60 | community project (s)? / the type (s) | community project(s)? / the type(s) | #14 item 13 |
| 61 | Please List your department's future plans | Please list your department's future plans | #14 item 17 |
| 62 | in case you need … Please specify below | … please specify below | #14 item 16 |
| 63 | Please tick all that applies | Please tick all that apply | #15 Services Provided |
| 64 | Other clinical Services | Other Clinical Services | #15 right table header |
| 65 | No. Pts | No. of Patients | #15 both tables |
| 66 | Ca Screening (Breast, Cx, Prost) | Cancer Screening (Breast, Cervical, Prostate) | #15 clinical row 9 |
| 67 | Least Prevalent Conditions 1. | Least Prevalent Conditions: 1. | #15 back (missing colon) |
| 68 | Ratio of Health Workers to Patients (fine) / "Of whom" (capital O) | of whom | #15 front, patients line |
| 69 | health workers Professional registration number | health worker's professional registration number | #16 instruction |
| 70 | Campmeeting Offering | Camp Meeting Offering | #17 Trust Funds Remitted |
| 71 | Bankslips | Bank slips | #17 Funds Remitted (×2) |
| 72 | Combined Offering (LCB) '50% | Combined Offering (LCB) 50% | #17 last column (stray apostrophe) |
| 73 | Total No. Of Participants | Total No. of Participants | #17 bottom block |
| 74 | STEWARDSHIP LEADER'S | STEWARDSHIP LEADER'S NAME: | #18 declaration item 2 |
| 75 | TREASURY TEAM THAT HAVE PARTICIPATED | TREASURY TEAM MEMBERS WHO PARTICIPATED | #18 declaration item 5 |
| 76 | OTHER CURRENCIES i.e. Kshs, USD... | OTHER CURRENCIES (e.g. KES, USD) | #18 table 2 |
| 77 | TOTAL CASH (under Cheques/EFT/MoMo) | TOTAL CHEQUES/EFT/MOMO | #18 table 3 (P57) |
| 78 | PASTOR , ELDER & STEWARDSHIP LEADER | PASTOR, ELDER & STEWARDSHIP LEADER | #18 note 2 |
| 79 | TOTAL MEMBER INVOLVED IN TITHES AND OFFERINGS | TOTAL MEMBERS INVOLVED IN TITHES AND OFFERINGS | #19 heading |
| 80 | Comb/ Off · Sabb Sch · Camp Off · Camp Exp · Hope Cha · 13TH Sabb · Local Off | Combined Offering · Sabbath School · Camp Meeting Offering · Camp Meeting Expense · Hope Channel · 13th Sabbath · Local Offering | #19 column headers (expand the abbreviations; keep the short forms only if space forces it) |
| 81 | 13th Sabb. Var / Camp Off Variance / Prime Radio Var. / CUC Media Center Var. | 13th Sabbath Variance / Camp Offering Variance / Prime Radio Variance / CUC Media Centre Variance | #20 row labels (consistent "Variance") |
| 82 | −100.00 for months with no data | (blank) | #20 variance rows |

---

## Health forms as a numbered set

What the photos show:

- Each Health page carries a **hand-written blue-ink numeral**, at the top centre and again, smaller, near the bottom logo. These are written by hand, not printed:
  - `medical_Camp_F.jpg` (camp report, front): **1**
  - `Medical_Camp_B.jpg` (camp report, back): **1**
  - `Health_workers_att.jpg` (attachment): **2**
  - `Local_church_H_Rep3.jpg` (local church form, front, with letterhead): **3**
  - `Local_church_B_Rep3.jpg` (local church form, back, items 13–17): **3**
- So the set reads as **document numbers**, not page numbers: 1 = the Medical/Health Camp Report Form (two sides of one sheet), 2 = the Attachment of Health Workers, 3 = the Local Church Reporting Form (two sides of one sheet).
- The file-name suffixes "H/B" (head/back) and "F/B" (front/back) match the two sides of one sheet.
- No "3a"/"3b" marks appear anywhere; both sides of the local church form are marked just "3".
- **How the pages belong together:**
  - The Medical camp form front (1) and back (1) are one form. The front's note "(Please attach a list of all health workers on the report)" ties the **Attachment of Health Workers (2)** to the camp report: #15 + #16 make one submission.
  - The Local Church Reporting Form (3) is a **separate**, quarterly, church-level form. Its back continues the numbering (13–17) from the front (1–12) and carries the signature, so front and back make one form.
- All the printed health pages share the same footer (SDA logo | Health Ministries logo with "Seventh-day Adventist Church / Central Uganda Conference / Health Ministries"). Only the first side of each form carries the full letterhead; the attachment has none.
- **Q (P70):** were the numbers 1, 2, 3 written by the Health department to show a required order, or by whoever photographed them? Is there a document "4" or more in the set that we have not received?

---

## Open questions

| No. | Form | Question |
|---|---|---|
| P1 | #1 Pastoral Evaluation | Is "Period Covered" a free date range or the quarter label (it duplicates "Evaluation Period: Quarterly")? |
| P2 | #1 | What is the Achievement column: Actual ÷ Target %, a number, or a rating? |
| P3 | #1 | Rows 9–10 (% increase in tithe/offering): calculated from financial data (against which base period?) or typed in? |
| P4 | #1 | Who sets the Quarterly Target: the Ministerial department in advance, or the pastor? |
| P5 | #1 | Is "Final Evaluation" free text or a rating scale? |
| P6 | #1 | No signature block. Who evaluates and signs (evaluator, pastor acknowledgement, dates)? |
| P7 | #2 | "No of Baptisms (Monthly) Jan – Sept": year-to-date total or this month only? |
| P8 | #2 | "No of congregations uploaded on Church locator" per church row: what value does a single church give? |
| P9 | #2 | Add 2b's district header line (congregations / reporting / non-reporting, district membership) and a TOTAL row to the print? |
| P10 | #3 | The cover heading "DISTRICT STATISTICAL QUARTER REPORT … fifth day after quarter" sits above a monthly form. Is it a leftover, a pack title, or a deadline rule? |
| P11 | #3 | E7 "Outstanding financial reports" is in an Amount (UGX) column. Is it a count or money? |
| P12 | #3 | Section I "Status/Remarks": yes/no (as the definition has it), free text, or both? |
| P13 | #4 | J1–J2 ask about districts in the zone on a district form. Who fills them? |
| P14 | #5 | No district or reporter field on the Personal Ministries sheet. Confirm that a district reports it. |
| P15 | #5 | Renumber the second "13" as 14? |
| P16 | #5 | Item 13 "Number of Attendance": attendance at what? |
| P17 | #5 | Item 29 has no label. An "Other" item, or drop it? |
| P18 | #5 | Are items 24 and 25 typed in or calculated? |
| P19 | #6 | The Totals row pre-fills only the first 5 numeric columns. Total all of them? |
| P20 | #6 | The podcast/AWR note has no podcast column. Add columns or drop the note? |
| P21 | #6 | "Total Number of Watch Hours uploaded": watch hours or upload hours? |
| P22 | #7 | First column "District": does each row hold a church or a district? |
| P23 | #7 | Column codes "1"/"7", "21", "2b" look scrambled (xls and docx differ). Which codes should print? |
| P24 | #7 | Attendance appears twice (3a/3b and 16a/16b, in reverse order). What is the difference? |
| P25 | #8 | The blank 7th row is a total or a spare entity? Fixed zone list or from the database? |
| P26 | #9 | The 14 column headings are blank on paper. The owner must confirm the definition's invented headings. |
| P27 | #10 | Should "Type of Registration"/"Registration Type" be a fixed list? |
| P28 | #10 | What unit is "Land Size"? |
| P29 | #11 | Confirm "WOP" = Week of Prayer and "App. Letters Issued (KAH)" = appeal letters for Kireka Adventist Hospital. |
| P30 | #11 | Strategic plan question: yes/no or free text? |
| P31 | #11 | The paper is per church; the definition is per district with church blocks. Print one page per church? |
| P32 | #12 | Which months close each half-year? |
| P33 | #13 | The paper has no header fields. Accept the app-added District/Period/Submitted by? |
| P34 | #13 | Confirm the A6 club list (Adventurer/Pathfinder/Ambassador/Young Adult) × Male/Female. |
| P35 | #13 | A7 "Investitures and Inductions held including the number": two values (events and persons)? **Answered: D87.** |
| P36 | #13 | C monthly items 1–4 (numbers of schools) are static. Ask every month? |
| P37 | #14–16 | Paper size of the Health sheets (A4 or Letter): cannot be measured from photos. |
| P38 | #14 | The role of the person in "Signed by" (Health Ministries Director?). |
| P39 | #14 | Item 2 "Level of Participation (0-10)": whose participation, and is it a rating? |
| P40 | #14 | "Quarter Ending: Month/Year": print the last month of the period? |
| P41 | #15 | Ratio format (1 : n or a decimal)? |
| P42 | #15 | The exact number of blank rows in the "Other clinical Services" table (about 9?). |
| P43 | #15 | Total rows for the clinical-services tables? |
| P44 | #16 | The right edge is cropped. Is there a column after "Contact"? |
| P45 | #17–19 | Original page sizes of the treasury book pages and register. |
| P46 | #17 | Is one cash-book page a week/Sabbath or a month ("Month:" against "Funds Received for the Week")? |
| P47 | #17 | Full printed title (the top is cut off: "…easurer's Cash Bo…") and anything above it. |
| P48 | #17 | Meaning of "B No.". |
| P49 | #17 | How many blank user-defined columns (4 visible)? |
| P50 | #17 | Meaning of "(LCB)"; is the column calculated as 50% of the combined offering? |
| P51 | #17 | Is there a row-number column left of "Name" (cropped)? |
| P52 | #17 | The exact number of ruled body rows per page. |
| P53 | #17 | Where do the four signatures (Church Treasurer, Church Pastor, District Treasurer, Conference Auditor) go: in the Shs. column? |
| P54 | #18 | The full first title line and logo (cropped). |
| P55 | #18 | The three cropped header labels (probably DATE / CHURCH / DISTRICT). |
| P56 | #18 | Foreign currency amount: in its own currency or converted to UGX (exchange rate)? |
| P57 | #18 | Column meanings in Cheques/EFT/MoMo; should its "TOTAL CASH" read "TOTAL CHEQUES/EFT/MOMO"? |
| P58 | #18 | Should TOTAL BANKINGS equal the cash + other-currency + cheque totals as well as Trust + Local? |
| P59 | #18 | Item 5: is the third NAME line paired with a signature (not visible)? |
| P60 | #18 | Anything printed below Note 2 (the photo is cut off)? |
| P61 | #19 | The title says MONTHLY but the header asks for QUARTER. Which cycle applies? |
| P62 | #19 | The cropped first header label ("…COMPANY"; probably CHURCH/COMPANY). |
| P63 | #19 | The cropped name column header (probably "Member's Name"). |
| P64 | #19 | Allowed values for "Age" (the sample shows "Ad"). |
| P65 | #19 | Total number of rows, and whether there is a TOTAL row or footer (the page continues beyond the photo). |
| P66 | #20 | Paper size of the analysis printout. |
| P67 | #20 | The TOTAL column appears one row lower than its labels. Confirm that totals belong on the amount rows. |
| P68 | #20/#21 | Which category list is authoritative: CUC Media Center (analysis) or ADRA (monthly financial)? Should Hope TV, GC Session and Local Offering be added? |
| P69 | #14 | "Storage Cabin": is "Storage Cabinet" meant? |
| P70 | Health set | Who wrote the 1/2/3 set numbers, and are there more documents in the Health set? |

**Total open questions: 70.**

## Owner edits, 21 December 2026 (evening)

Two source files were replaced with the owner's edited versions (originals are in git history).

- **#2 `MONTHLY REPORT TO THE OFFICE CUC PRESIDENT.docx`** is now the *Quarterly* report to the President (D70): new title, a "QUORTER…… YEAR……" line (D9: "QUARTER"), and three re-worded columns ("Membership at the begining of the quarter" (D9: "beginning"), "Tithe performance of the quarter", "Offering Performance (quarter period ie jan – march)"). The other columns still carry "Jan – Sept 2026" / "by Sept 2026" wording (N1b in `docs/p1/DESIGN.md`).
- **#3 and the rest of `QUARTER REPORT FORM FOR PASTORS.docx`**: department names were added in brackets after section and form titles (D68): District Leader sections B–I; Personal Ministries "(men/sabbath school/evangelism)"; Digital Media "(communication)"; Church Land "(Stewardship and Treasury)". Whether the bracketed names also print on the paper view and PDF is open (N1a in `docs/p1/DESIGN.md`).
