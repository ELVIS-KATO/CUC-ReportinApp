# Home statistics: proposal per department (D41, L158)

**Status: a proposal for the owner. Nothing in this file is seeded.** D41 says the agent proposes and the owner confirms. When the owner agrees, the IT admin enters the rows on each form's Home tab in the builder (`PUT design/forms/{key}/home-stats`), or the Lead turns them into a seeder. Until then, every form has no Home statistics.

## How to read the tables
- **Field:** the metric key `<section>.<field or column>` (`MetricFields`). The table shows only number fields the builder accepts. A table column must have a totals row (`no_total_row` otherwise). A field in a giving section is refused (`giving_not_allowed`, D2). No current form has a giving section.
- **Kind:**
  - `kpi`: the current period against the previous one;
  - `line`: one point per period of the fiscal year so far;
  - `bars_zone` and `bars_district`: one bar per zone or per district, for the latest period with reports;
  - `donut`: each zone's share, for the latest period with reports.
- **Total:**
  - `sum` adds the reports of the period. It suits counts of things done in the period, such as baptisms, meetings and amounts received.
  - `latest` adds each district's most recent figure. It suits stocks such as membership, churches or followers. A district that has not yet reported this period still counts with its last figure, so the total does not dip while reports come in.
  - `average` is the mean per report. None is proposed: every figure here is better shown as a conference total.
- **Label:** the English card title. The Luganda label is left for the translators (`label.lg`).
- All figures come from submitted reports only, across the whole conference.

## Offices and departments

### President's office (`president`)
Forms: `church_monthly` (the President's report, quarterly per D72) and `district_monthly` (monthly).

| # | Form | Field | Kind | Total | Label | Reason |
|---|---|---|---|---|---|---|
| 1 | church_monthly | `stats.memberships` | kpi | latest | Membership | The headline figure of the President's report. It is a stock, so each district's latest count is used. |
| 2 | church_monthly | `stats.baptisms_ytd` | line | sum | Baptisms per quarter | Shows growth through the year. D72 says every column covers the quarter, so the quarters add up. |
| 3 | church_monthly | `stats.tithe_ytd` | bars_zone | sum | Tithe by zone (UGX) | Compares the zones for the latest quarter. This is the district total, not any member's giving. |
| 4 | church_monthly | `stats.small_groups` | kpi | latest | Active small groups | A stock ("by the end of the quarter"). |
| 5 | district_monthly | `c.c6` | line | sum | Baptisms per month (district leaders) | The monthly view between the quarterly reports. |
| 6 | district_monthly | `b.b1` | bars_district | sum | Churches visited this month | Shows the pastoral visits district by district. |

### Executive Secretary's office (`executive_secretary`)
Form: `secretary_stats_q` (quarterly).

| # | Form | Field | Kind | Total | Label | Reason |
|---|---|---|---|---|---|---|
| 1 | secretary_stats_q | `stats.6` | kpi | latest | Membership at the end of the quarter | The membership figure of record. |
| 2 | secretary_stats_q | `stats.6` | donut | latest | Membership by zone | Each zone's share of the membership. |
| 3 | secretary_stats_q | `stats.4a` | line | sum | Baptisms per quarter | Accessions through the year. |
| 4 | secretary_stats_q | `stats.4b` | kpi | sum | Profession of faith | The second way members are added. |
| 5 | secretary_stats_q | `stats.5d` | kpi | sum | Members missing | Retention, which the Secretary follows. |
| 6 | secretary_stats_q | `stats.21` | kpi | latest | Churches | The count of organised churches (a stock). |

### Stewardship/Development/PGD (`stewardship_development_pgd`)
Forms: `church_tithe_q` (quarterly), `monthly_financial` (monthly), `land_q` (quarterly), `development_h` (twice a year) and `stewardship_q` (quarterly).

| # | Form | Field | Kind | Total | Label | Reason |
|---|---|---|---|---|---|---|
| 1 | church_tithe_q | `tithe.total_received` | kpi | sum | Tithe received this quarter (UGX) | The department's headline. This is the district total, not any member's giving. |
| 2 | church_tithe_q | `tithe.total_remitted` | line | sum | Tithe remitted to CUC per quarter (UGX) | The trend of remittances through the year. |
| 3 | church_tithe_q | `tithe.outstanding` | bars_zone | sum | Tithe outstanding by zone (UGX) | Shows where follow-up is needed. |
| 4 | monthly_financial | `remittances.total` | line | sum | Monthly remittances (UGX) | The month-by-month view. See question 1 below. |
| 5 | land_q | `f.f_no_titles` | bars_zone | latest | Church lands without titles, by zone | The main risk this form tracks (a stock). |
| 6 | land_q | `f.f_disputes` | kpi | latest | Lands with unresolved disputes | A stock to bring down. |
| 7 | land_q | `f.f_new` | kpi | sum | New land acquisitions this quarter | Progress in the quarter. |
| 8 | development_h | `structures.st_incomplete` | bars_zone | latest | Churches with incomplete buildings, by zone | The development work still to do. |
| 9 | development_h | `projects.p_q` | kpi | sum | Raised by local development fundraisers (UGX) | The fundraising result of the half-year. |

`stewardship_q`: none can be chosen. Its figures sit in a section repeated per church (blocks), and the metrics table holds no single figure per report for them (MetricFields gives no field). See question 3.

### Communication/ASI (`communication_asi`)
Form: `digital_media_q` (quarterly).

| # | Form | Field | Kind | Total | Label | Reason |
|---|---|---|---|---|---|---|
| 1 | digital_media_q | `media.fb_followers` | kpi | latest | Facebook followers | Followers are a stock. Facebook is the largest platform on the paper. |
| 2 | digital_media_q | `media.yt_followers` | kpi | latest | YouTube subscribers | A stock. |
| 3 | digital_media_q | `media.yt_watch_hours` | line | sum | YouTube watch hours per quarter | Engagement through the year. |
| 4 | digital_media_q | `media.fb_reach` | bars_zone | sum | Facebook reach by zone | Where the online work reaches people. |

### Personal Ministry/AMR/Men Ministry (`personal_ministry_amr_men`)
Forms: `personal_ministries_q` and `sabbath_school_q` (both quarterly).

| # | Form | Field | Kind | Total | Label | Reason |
|---|---|---|---|---|---|---|
| 1 | personal_ministries_q | `items.i25` | kpi | sum | Baptisms this quarter | The form's own total of baptisms. |
| 2 | personal_ministries_q | `items.i24` | line | sum | Converts per quarter | The result of evangelism through the year. |
| 3 | personal_ministries_q | `items.i4` | bars_zone | sum | Bible studies by zone | The members' witnessing, compared across zones. |
| 4 | personal_ministries_q | `items.i14` | kpi | latest | Active small groups | A stock. |
| 5 | sabbath_school_q | `b.b_total` | kpi | latest | Sabbath School membership | The form's total membership (a stock). |
| 6 | sabbath_school_q | `f.f2` | line | sum | Average weekly attendance | The districts' weekly averages added give the conference's weekly attendance. |
| 7 | sabbath_school_q | `g.g7` | bars_zone | sum | Baptisms from Sabbath School evangelism, by zone | The Sabbath School's part in growth. |

### Women and Children (`women_children`)
Form: `womens_ministries_q` (quarterly).

| # | Form | Field | Kind | Total | Label | Reason |
|---|---|---|---|---|---|---|
| 1 | womens_ministries_q | `report.baptisms` | kpi | sum | Baptisms this quarter | The headline result. |
| 2 | womens_ministries_q | `report.sda_women` | line | sum | SDA women attending per quarter | Participation through the year. |
| 3 | womens_ministries_q | `report.non_sda_women` | kpi | sum | Non-SDA women attending | Outreach beyond the church. |
| 4 | womens_ministries_q | `report.evangelistic_meetings` | bars_zone | sum | Evangelistic meeting series by zone | The activity across zones. |

### Youth/Chaplaincy/Music (`youth_chaplaincy_music`)
Forms: `youth_q` (quarterly) and `youth_m` (monthly).

| # | Form | Field | Kind | Total | Label | Reason |
|---|---|---|---|---|---|---|
| 1 | youth_q | `a_membership.total` | kpi | latest | Club and ministry membership | The table's totals row (a stock). |
| 2 | youth_q | `a.a1` | bars_zone | latest | Active clubs and ministries by zone | Where the clubs are. |
| 3 | youth_q | `b.b3` | kpi | sum | Students baptised through PCM | The campus ministry result. |
| 4 | youth_q | `c.c2` | kpi | sum | Baptisms from institutional ministry | The chaplaincy result. |
| 5 | youth_m | `a.a3` | line | sum | Youth baptisms per month | The monthly view between the quarterly reports. |
| 6 | youth_m | `a.a2` | line | sum | Young people taking part per month | Participation through the year. |

### Departments with no form yet
Education/PARL (`education_parl`), Ministerial & Family Ministry (`ministerial_family`) and Health Ministries (`health_ministries`) own no form. There is nothing to propose until their forms are built.

## Not proposed, and why
- `church_monthly`:
  - `stats.dept_reports` has no totals row, so the builder refuses it (`no_total_row`).
  - `stats.camp_offering_ytd` and `stats.camp_expense_ytd` are left out. D72 says the system keeps a running total for the year, so whether a report holds the quarter's amount or the running total decides between `sum` and `latest`. See question 2.
- `church_tithe_q`: `tithe.pct_of_target`, `tithe.prev_total` and `tithe.change_pct` have no totals row. A percentage does not add up across districts.
- `land_q`: `d.purchase_price` has no totals row.
- `development_h`: `seminars.attendance` has no totals row.

## Questions for the owner (through the Lead)
1. **`monthly_financial` remittances.** Every remittance column (tithe, camp offering, combined offering, 13th Sabbath, KAH, Prime, Hope TV, ADRA) is typed `integer`, not `currency`. Only `remittances.total` is `currency`. A card on one of these columns would show no "UGX". Should these columns become money in the next version of the form?
2. **Camp meeting offering and expense (`church_monthly`).** Does each report hold the quarter's amount or the year's running total? The answer decides `sum` or `latest`, if the President wants them on his Home.
3. **`stewardship_q`.** Its figures (tithe and offering per church, activities per month) sit in a section repeated per church, so the Home cannot show them yet. Is a conference total of these wanted on the Stewardship Home? That needs a later change to how the metrics are stored.
4. **Officers' Home.** The design sends `home_stats` on the dashboard's department view only. The President and the Executive Secretary see the conference view, so their rows above would show only in the builder preview and in the review until `home_stats` is extended to that view. Should it be extended?
