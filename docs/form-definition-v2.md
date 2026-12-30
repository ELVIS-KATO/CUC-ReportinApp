# Form definition, schema v2

Every form is a JSON document in `api/database/forms/<key>.json`, published by `FormSeeder` (or the form builder) as a row of `form_versions`. The form engine, the checks, the prints and the app all run the same document. This file is the specification. Lead decisions: L106 (versioning, the upgrader, shared vectors) and L107 (the diff); requirements D3, D9, D22, D30, D44, D45, D53, D71.

Schema v2 is today's format plus a version marker and the additions below. A document without `"schema_version": 2` is v1.

## 1. How a definition is read

- **Upgrade on read.** `App\Forms\DefinitionUpgrader::toV2()` (PHP) and its TypeScript mirror turn v1 into v2 (section 11). It is pure and idempotent: a v2 document comes back unchanged.
- **Every reader sees v2.**
  - `FormVersion::$definition` is read through the `FormDefinitionCast`.
  - The `Definition` constructor upgrades too.
  - So the engine, the checks, completeness, section visibility, the prints, the form builder and every API response that sends a definition to the app see only v2.
- **Stored rows are never rewritten (D45).** A submission stays on its `form_version_id` and renders with the version it was filled on. New versions (the builder, `FormSeeder`) are stored as v2.
- **One validator, two modes.** `App\Forms\DefinitionValidator` holds every rule of section 10.
  - `issues()`: the full v2 rules, run where a definition is **published**: the form builder (`PUT /design/forms/{key}/draft`, publish) and `FormSeeder`, which refuses a file that is not valid once upgraded.
  - `structural()`: what the engine (`Definition`) needs to **run a stored version**: required document keys, a known cycle, section keys and layouts (no nested blocks), field keys present and unique, known types, checks, and `calc`/`expr` that parse. A version published before schema v2 was only held to these rules (a choice without `options`, a `min` written as text, a `default_expr` that does not parse), and it must keep saving, sending and printing (D45). At run time such a version is read leniently: a choice without options is not checked against options, a `default_expr` that does not parse leaves the field blank, a `visible_if` that does not parse shows the item.
  - Issues carry a stable `code` (section 10), a JSON path and an English message.
- **Shared vectors.** `tests/definition-vectors.json` holds validation and upgrade cases (section 12). Pest and Vitest both run it, the same way as `tests/formula-vectors.json`.

## 2. Labels

A label is a text or an object `{"en": "...", "lg": "..."}` with English required. Other languages fall back to English. Saved form-label translations overlay labels on read (L11). Label tokens (`{qs}`, `{qe}`, `{y}`, …) are filled per period (D30, D72).

## 3. The document

| Key | Type | Required | Meaning |
|---|---|---|---|
| `schema_version` | `2` | yes (v2) | The version marker. Any other value is `invalid_schema_version`. |
| `key` | string | yes | The form key, `[a-z0-9_]+`. |
| `title` | label | yes | The paper's title. |
| `display_name` | string\|null | no | A shorter listing name. |
| `subtitle`, `description`, `instruction`, `instructions`, `notes` | label or string | no | Printed or shown text. |
| `cycle` | `weekly`, `monthly`, `quarterly`, `biannual`, `annual` | yes | The reporting cycle. |
| `subject_level` | `district`, `zone`, `church` | yes | Who a report is about. `church` (phase 11, already read by `SubmissionService`): with `filler: "treasury"` the subject is one of the treasurer's churches, otherwise one of the pastor's district churches. |
| `entry_mode` | `district`, `per_church`, `both` | yes | Section 4. |
| `owner_department` | department key\|null | no | The owning unit. |
| `applies_from` | `YYYY-MM-DD`\|null | no | The first period this version governs. |
| `due_rule` | `{offset_days}` | no | Seeded into a reporting policy (D33). |
| `requires_sign_off`, `filler` | bool, string | no | Read by `Form::attributesFromDefinition` (D3, D24). |
| `sign_off_requires` | list of strings | no | **Phase 11 (L305.2).** Conditions the pastor's confirmation needs. The only one so far is `attachment:<field key>`: that attachment field holds at least one file. Refused at confirmation with `409 deposit_slip_required` (the code names the condition's field). An unknown condition is `invalid_sign_off_requires`. |
| `row_statuses` | bool | no | Per-church rows must each be marked filled before sending. |
| `header` | list of elements | no | Report header items (district, period, pastor). They print in the title block. |
| `sections` | list of sections | yes | Section 5. |
| `checks` | list of checks | no | Form checks (section 7.3). |
| `pages` | list of pages | no | Section 8.6. |
| `print` | object | no | Section 8.1. |

Recipients (`form_audiences`, D27) and due rules (reporting policies) live outside the definition.

## 4. Entry mode

| Value | Meaning |
|---|---|
| `district` | A whole-district (or zone) report. |
| `per_church` | A church-subject report. |
| `both` | A district report with a per-church entry aid that writes the same cells. |

It replaces v1 `scope_switch`: `true` becomes `both`, anything else becomes `district`. It turns on the church-table entry aid. L114 gives each form its value.

## 5. Sections

Common keys:

| Key | Type | Meaning |
|---|---|---|
| `key` | string | Unique among the top-level sections (`duplicate_section_key`). |
| `id` | string | The paper's own section id (informational). |
| `layout` | see below | Required. |
| `letter` | string `^[A-Z0-9]{1,3}$` | **v2.** The paper's section letter, kept apart from the title. Prints as "A. TITLE". |
| `title` | label | The section title, without the letter. |
| `instructions` | label | Shown and printed under the title. |
| `print_as` | `"row"` | **v2 (review).** Only on a `fields` section (`invalid_print_as`): the print draws the section as the paper's grid of one row, each answer a column headed by its label (the Women's report per district, D30). The fill screen is unchanged. |
| `visible_if` | formula | **v2.** Section 7.2. |
| `page_break_before` | bool | **v2.** The print starts this section on a new page. |
| `keep_together` | bool | **v2.** The print keeps the section on one page when it fits. |
| `review_panel` | bool | Office-use section; the filler never writes it, and it is not counted in completeness. |
| `row_numbers` | bool | **v2 (B3).** Print a "No." column numbering the rows: a `repeating_table` has one unless `false`; a `church_table` only when `true`. Read by the print only. |
| `personal_data` | `"giving"` | Per-member giving: D2 access and audit. |
| `row_checks`, `block_checks` | list of checks | Section 7.3. |

Layouts and their answers (`answers[section]`):

| Layout | Content keys | Answers |
|---|---|---|
| `fields` | `fields` | `{fieldKey: value}` |
| `narrative` | `fields` (long text) | `{fieldKey: value}` |
| `two_column_items` | `items` (each with `column`: `left`\|`right`) | `{itemKey: value}` |
| `table` | `columns` (header labels only), `rows` (each row is a scalar field) | `{rowKey: value}` |
| `matrix` | `rows` (row labels: `key`, `label`, optional `visible_if`), `columns` (typed cells), `column_groups`, `row_label_column`, `totals_label` | `{rowKey: {colKey: value}, _totals: {...}}` |
| `church_table` | `columns`, `column_groups`, `row_label_column`, `totals_label`, `card_layout`, `require_church_rows` | `{rowKey: {_church_id, _church_name, colKey: value}, _totals}`; rows come from the church register |
| `repeating_table` | `columns`, `printed_rows`, `min_rows`, `derive_rows {from, copy}` | `[{colKey: value}, ...]`; fully blank rows are dropped |
| `blocks` | `block_sections` (inner sections; no `blocks` or `church_table` inside, `blocks_nesting`), `block_checks` | `{blockKey: {innerSectionKey: {...}}}`; `_district` is the whole-district block |
| `sign_off` | `entries` | none (section 8.7) |

`column_groups`: `[{label, columns: [colKey]}]`, printed as a merged header row over its columns.

## 6. Elements: fields, rows, items and columns

### 6.1 Keys

| Key | Applies to | Meaning |
|---|---|---|
| `key` | all except `heading`, `blank` | Field keys are unique across the whole form, inner block sections included (`duplicate_field_key`). Column keys are unique within their section (`duplicate_column_key`). |
| `no` | fields, rows | The paper's item number ("1", "3c"). |
| `label` | all | The label (section 2). |
| `type` | all | Section 6.2; default `integer`. |
| `required` | inputs | Must be filled to send (completeness). |
| `zero` | numbers | `allowed` (default) or `not_allowed` (section 7.4). |
| `na` | inputs | The filler may mark "not applicable"; it counts as filled. |
| `min`, `max` | numbers | Range; a value outside it is an error (`range-min`, `range-max`). Both numbers, `min` ≤ `max` (`invalid_range`). For `rating` they are the scale. |
| `calc` | all | Formula; the value is calculated, never typed. |
| `blank_as_zero` | calculated | Blank inputs of this calc count as 0. |
| `default_expr` | inputs | Formula for a starting value; stays editable, filled only while blank. |
| `prefill` | inputs | Host prefill source (`church_count.<type>`, `last_membership`, `districts_in_zone`, `user.name`, `period.label`, `target`). |
| `read_only` | inputs | Not editable by the filler. |
| `source` | `auto` | Server value (`period.label`, `period.year`, `district.name`, `zone.name`, `church.name`, `pastor.name`, `submission.date`, `submission.received_date`, `submission.reference`). Printed in the title block (header items) and in sections (an `auto` field prints its source, else the stored answer). |
| `decimals` | `decimal`, `percent`, calculated | **v2 (review).** Places the print rounds to (0 to 6). Default 1 for `percent`, 2 for other non-whole numbers; trailing zeros are dropped. The stored value is never rounded. |
| `carry_forward`, `carry_from`, `running_total` | columns | Carried and running-total columns. |
| `total` | columns | `"sum"` adds a totals row cell. |
| `column` | items | `left` or `right` in `two_column_items`. |
| `options` | choice types | **v2 required** for `single_choice`, `multi_choice` and `checkbox_group`: a non-empty list of `{value, label}` with unique, non-empty text values (`missing_options`, `invalid_options`). |
| `min`, `max`, `step`, `labels` | `rating` | **v2.** The scale, by default 1 to 5 in steps of 1. `step` must be positive and divide `max - min`. `labels` is `{min?: label, max?: label}`, the end labels (`invalid_rating`). |
| `text` | `static_text` | **v2.** The printed text (a label). `label` is used when `text` is absent; one of them is required (`missing_text`). |
| `visible_if` | fields, rows, items, columns, matrix rows | **v2.** Section 7.2. |
| `width` | columns | **v2.** A relative width weight: a positive number (`invalid_width`). Columns without it weigh 1. |
| `align` | columns | **v2.** `left`, `center` or `right` (`invalid_align`). The default is right for numbers, left otherwise. |
| `_notes` | all | **v2.** Free notes for maintainers; never read by the engine. It holds v1 `label_source` (the paper's exact wording) and `system_count`. |
| `suggest_from` | church-table columns, scalar fields and table rows | **v2 (B3).** `{form, path}`: another form's figure for the same period, offered to fill this cell while it is blank (section 6.3, D72). |

### 6.2 Field types

| Type | Stored value | Notes |
|---|---|---|
| `integer` | integer | Rounded on save. |
| `decimal`, `percent` | number | |
| `currency` | number | The money type; the currency is the conference's (settings, D80). |
| `text` | string | At most 500 characters. |
| `long_text` | string | At most 5000 characters. |
| `date` | `YYYY-MM-DD` | |
| `month` | `YYYY-MM` | **v2.** A full date sent by a client is cut to its month; anything else is saved blank. On submit a stored value that is not `YYYY-MM` is an error (`invalid_month`). |
| `yes_no` | boolean | In formulas compare with `true`/`false`: `$has_school = true`. |
| `declaration` | boolean | The declaration tick; it stays an answer (D3). |
| `single_choice` | string | One option `value`. |
| `multi_choice` | list of strings | Several option values. |
| `checkbox_group` | list of strings | **v2.** Several options drawn as tick boxes. Stored like `multi_choice`: distinct values in the order given, blank when none. Prints every option with its box, ticked (☑) or not (☐), in the options' order, even when none is ticked. |
| `rating` | number | **v2.** On the scale and on a step, else `invalid_rating` on submit. Prints as "4 / 5". |
| `static_text` | none | **v2.** Printed text with no answer. It cannot be `required` (`invalid_static_text`) or a column type (`invalid_column_type`). Anything sent for it is dropped on save. |
| `attachment` | file reference | Prints as "Attached: <file name>". |
| `giver` | `{giver_id, name, gender}` or `{loose: true}` | **Phase 11 (L302.5, L303).** A column of a `repeating_table` in a section marked `personal_data: "giving"` only (`invalid_giver_column` elsewhere). The value is picked from the subject church's givers list; name and gender are stored with the row, so a later correction or merge never rewrites a sent report. `{loose: true}` is money given with no name ("Loose cash"). In formulas the cell reads as the giver id, or null for loose cash, so `count` counts named rows and `countdistinct` counts givers. It prints as two paper columns, the name and the gender, headed by the column's `label` and `gender_label`. |
| `auto` | server value | From `source`. |
| `calculated` | number | From `calc`. |
| `heading`, `blank` | none | Row markers inside `rows`, `fields`, `items`: a heading row, or an empty paper row. They have no key. |

Choice values on a draft: any text value is kept on save (an offline draft is never lost, D45). On submit and preview, a value that is not one of the `options` is an error (`invalid_option`, section 7.5). Calculated fields are not checked against options.

### 6.3 `suggest_from` ("Fill from other reports", D72)

`"suggest_from": {"form": "secretary_stats_q", "path": "stats.3c"}` on a column of a `church_table`, or on a scalar field (`fields`, `two_column_items`, `table` rows).

- `form` is another form's key; `path` is where the figure sits in that form's answers.
  - On a church-table column, `path` is `section.column` of a church table of the source: the row of the same church (`_church_id`) is read.
  - On a scalar field, `path` is a dot path into the source answers (`section.field`, or `section._totals.column`).
- The source is that form's **submitted** report for the **same period** and the same district, and only when the person filling may see it. Another cycle, a draft or returned report, another district or a calculated cell gives nothing.
- `GET /submissions/{id}/suggestions` lists the suggestions for the cells that are blank now; the app fills a cell only while it is still blank, and it stays editable. Nothing is locked or overwritten.
- It is read by the suggestions endpoint only; the engine, the checks and the print ignore it. A malformed value is ignored (it is not a validation error yet).
- In use: `church_monthly` columns `memberships` (`secretary_stats_q` `stats.3c`), `baptisms_ytd` (`stats.4a`) and `tithe_ytd` (`church_tithe_q` `tithe.total_received`).

### 6.4 `columns_from` and `rows_from`: the fund list (phase 11, L302.5, L304)

`"columns_from": {"setting": "money.fund_columns"}` on a `repeating_table`, and `"rows_from": {"setting": "money.fund_columns", "kind": ["trust"]}` on a `table`, take their money columns or rows from the fund list.

- **When:** they are expanded when a version is published, and in the draft preview. A published version holds real columns and rows and never changes when the setting changes. A fund switched on or off shows in the next published version (D45: answers are never deleted).
- **Columns:** one `currency` column per active fund, in the setting's order, with the key `fund_<key>`, the fund's label, and `fund: {key, kind, group}`. The expansion adds `local_1` … `local_N` (N is `treasury.local_columns_max` at publish), whose label is the church's own local fund name (`church_local_funds`) when the report is shown, or blank.
- **Rows:** one `calculated` row per fund of the kinds listed, `calc: sumcol($<table>.fund_<key>)` on the table named by `"of"`. A `combined` group adds one row, "Combined Offerings − <100 − pct>%", whose `calc` is the group's sum times the remitted share; `pct` is `money.combined_local_pct` at publish (D92). The local share is `"combined_local": true` on a row or column, calculated as the group's sum minus the remitted share, so the two always add up to the whole (L304.3).
- **Validation:** `invalid_columns_from` (not a repeating table, an unknown setting) and `invalid_rows_from` (not a table, an unknown kind, a missing `of`).
- **The keys as built (B3, phase 11):**
  - `columns_from`: `{"setting": "money.fund_columns", "after": "<column key>"}`.
    - The fund columns follow the column named by `after`, or go at the end when `after` is absent.
    - At publish the key gains `"expanded": {"funds": n, "local_columns": N, "combined_local_pct": pct}`.
    - Each generated column has `"generated": true`. A fund column carries `fund: {key, kind, group?}`. A local column is `local_<n>`, with `local_slot: n` and `fund: {key: "local_<n>", kind: "local"}`.
  - `rows_from`: `{"setting": "money.fund_columns", "kind": ["trust", "combined", "local"], "of": "<repeating table>", "prefix": "fund_", "combined_label": {…}}`.
    - The combined group's row is placed at the group's first fund.
    - Local rows are `local_<n>`.
    - At publish the key gains `"expanded": {"rows", "combined_local_pct"}`.
  - `sum_of_funds` on a column: `"all"`, `"trust"` or `"local"`. The column becomes calculated, summing that row's fund cells:
    - `trust` adds the remitted share of each combined group (`round(sum(group) * share, 4)`);
    - `local` adds each group's local share.
  - `sum_of_funds` on a table row: the same string (read over the table named in `rows_from.of`), or `{"measure": "all" | "trust" | "local", "of": "<repeating table>"}`. The calc is built over `sumcol($<of>.…)`.
  - `combined_local: true` on a column or table row: the sum, over the combined groups, of `sum(group) - round(sum(group) * share, 4)`, where `share` is `(100 - pct) / 100`, written as a literal at publish.
  - `seed_rows_from` on a repeating table: `{"setting": "money.denominations", "column": "<key>"}` expands to `seed_rows`, largest note first. A new draft starts with those rows, and the seeded cells are read-only.
  - Labels may hold `{local_pct}` and `{remitted_pct}`, which are filled at publish.

### 6.5 `rollup`: a figure from the treasurer's weekly reports (phase 11, L307)

`"rollup": {"fund": "tithe", "measure": "total", "part": "month_1"}` on a `currency` or `integer` field, or on a church-table column.

- **What it reads:** the final weekly totals (`treasury_week_totals`) of the subject church, or of the church row's `_church_id`, for the Sabbaths falling in the period part. Instead of `fund`, `kind` (`trust`, `local`) or `group` (`combined_offering`) sums several funds. `measure` is `total`, `remitted` (the trust funds and the remitted share of the combined offering) or `local`. `part` is `period`, `month_1`, `month_2`, `month_3`, `ytd` (the fiscal year to the period's end) or `calendar_ytd` (final finish, L341.4: from 1 January of the year the period ends in to the period's end, whatever the fiscal year; the camp meeting figures use it).
- **When it applies:** only for a church whose `treasury_live_from` is on or before the period's start. There the server fills the value and it is read-only, with the note "from the treasurer's weekly reports: n of m Sabbaths confirmed". Before that date the field is typed as before. A district scalar field is filled only when every church of the district is live.
- **On a matrix row (B4, phase 11):** the same object with `parts: {"<column key>": "<part>"}` in place of `part`, so one row fills each period column from its own part. `parts` must be a non-empty object, and `part` may not appear with it.
- **`except` (final finish, L342.5):** `{"except": ["tithe"], "measure": "total", "part": "period"}` sums every fund line except the funds named: the trust funds, the combined funds, the local funds and the church-named columns (`local_<n>`). It is a list of 1 to 20 fund keys, a selector of its own, and only with `measure: "total"`. "Offering" is every fund except `tithe` (D99).
- At most one of `fund`, `kind`, `group` and `except` is given.
- **Validation:** `invalid_rollup` (an unknown key, fund, kind, measure or part, `except` with a measure other than `total` or with another selector, or a field type other than `currency` or `integer`).

## 7. Rules

### 7.1 Formulas

`calc`, `default_expr`, check `expr` and `visible_if` use the formula language of `docs/formula-spec.md`. An expression that does not parse is `invalid_formula`.

### 7.2 `visible_if` (v2)

- **Where:** on a section, a field, row or item, a table column (matrix, church table, repeating table) or a matrix row.
- **What it may read:** only this report's answers. Host functions (`prev`, `prev_year`, `church_count`, `stats_metric`, `monthly_sum`, `church_stat_count`, `dept_reports_count`) are refused (`invalid_visible_if`).
- **Scope:**
  - It is evaluated against the current (recalculated) answers, with the formula engine's field resolution: `$key` is any scalar field of the form, or the list a list-valued field holds (`checkbox_group`, `multi_choice`: the ticked values, L121). Repeating-table rows are never searched.
  - Inside `blocks` it is evaluated per block, against that block's answers.
  - A column's condition is evaluated once for the whole table, not per row.
- **Result:**
  - The item is visible while the result is truthy, following the formula truthiness rules (`false`, `0`, `''`, null and an empty list are falsy; a non-empty list and the text `"0"` are truthy, L121). So a condition on a blank field hides.
  - An expression that fails while evaluating (for example arithmetic on text) leaves the item visible, so an error never hides a required figure.
- **A hidden item:**
  - is not required and not counted in completeness;
  - is not checked: range, value rules, the zero rule, `required` columns of repeating tables, `require_church_rows`, and row and block checks of a hidden section are all skipped;
  - reads as blank in form checks;
  - is not printed;
  - keeps its stored value (D45). Values are never deleted, and the item comes back with its value when the condition turns true.
- **Calculations** read a hidden item as blank (L122): a calculated field, a calculated column and a totals row never include a value the paper does not print. The stored value is kept, so it counts again when the item shows.
- **One pass:** a condition that reads a hidden item still sees its stored value. Conditions are not chained.
- **A checkbox group** is tested with `countif`: `countif($reasons, 'other') > 0`, or as a whole: `$reasons` shows while anything is ticked.
- **Shared vectors:** `tests/visibility-vectors.json` at the repository root; Pest (`api/tests/Unit/VisibilityVectorsTest.php`) and Vitest (`app/tests/visibility.test.ts`) both run every case.

### 7.3 Checks

`{id, severity: error|warning, expr, message: label}`. The expression is the violation condition (formula spec, "Checks"). Form checks sit in `checks`, per-row checks in a section's `row_checks`, and per-block checks in `block_checks`. Errors stop a send; warnings must be acknowledged by `id`. These are unchanged from v1.

**Server checks (phase 11, L306.5).** A check with `server` in place of `expr` is run by the server only, at the dry run and at send, because it reads history that a phone offline does not have: `{id, severity: "warning", server: "usual_range", params: {"of": "<table>", "lookback": 12, "min_weeks": 6, "mad": 4}, message}`. `usual_range` compares each fund's week total with the church's last final weeks (median and median absolute deviation, plus the halving and doubling rule; the parameters fall back to `treasury.usual_range.*`). The app shows a server warning when the dry run returns it. An unknown `server` value, or a check with both `server` and `expr`, is `invalid_server_check`.

### 7.4 `zero: "not_allowed"` (v2 enforcement)

A typed 0 in such a field or column is a **warning** with id `zero_not_allowed.<path>`. The sender acknowledges it like any warning, so no old draft becomes unsendable. Before v2 it was only shown by the app.

### 7.5 Value rules on submit (v2)

They run on submit, preview and edits (not on draft saves), on the answers with hidden items blank:

| Code | Severity | When |
|---|---|---|
| `invalid_option` | error | A `single_choice`, `multi_choice` or `checkbox_group` value is not one of the `options`. |
| `invalid_month` | error | A `month` value is not `YYYY-MM`. |
| `invalid_rating` | error | A `rating` is off the scale or off a step. |
| `zero_not_allowed` | warning | A 0 where `zero` is `not_allowed`. |

Each violation is `{id: "<code>.<path>", code, path, severity, message, row}`.

**Paths:**
- `section.field` for a scalar;
- `section.row.column` for a matrix or church-table cell;
- `section.<index>.column` for a repeating-table row (index from 0);
- prefixed `section.block.` inside `blocks`.

## 8. Paper layout (v2)

**Status (stage B3):** built. The paper model (L109, `App\Services\Export\PaperData`, API_CONTRACT.md "Phase 4") renders every key below, and the PDF, the Excel sheet and the app's paper view draw that one model.

### 8.1 `print`

| Key | Default | Rule |
|---|---|---|
| `paper` | `A4` | Only `A4` (`invalid_paper`). The PDF reads it instead of hard-coding A4. |
| `orientation` | `portrait` | `portrait` or `landscape` (`invalid_orientation`). |
| `font_pt` | `10` | A number, at least 8 (`invalid_font_pt`). |
| `margins_mm` | `{top: 18, right: 14, bottom: 18, left: 14}` | One number for every side, or an object with any of `top`, `right`, `bottom`, `left`, each a non-negative number (`invalid_margins`). |

`print` must be an object (`invalid_print`). v1 `print.template` is removed.

### 8.2 Section letter and title

`letter` holds "A" and `title` holds "GENERAL INFORMATION". The print shows "A. GENERAL INFORMATION" exactly like the paper. Titles of other shapes ("SECTION A: LAND INVENTORY") are kept exactly as written (D44) and have no `letter`. Bracketed department tags ("[Stewardship]") are routing notes from the owner's edited paper; they are never printed (D71), and the upgrader drops a trailing one.

A `section_title` element may carry `page_title` and `letterhead: true` (phase 11, B10). The section starts a new printed page that repeats the conference letterhead and prints the title under it, as a second paper of the same report does (the weekly report's cash declaration). `GET /submissions/{id}/pdf?part=<section>` prints that paper alone, with its own title and header lines.

### 8.3 Page flow

`page_break_before` starts a section on a new page. `keep_together` avoids splitting a section that fits on one page. Table headers repeat on every printed page (L107, L109).

### 8.3a The PDF's page breaks and metrics (L129)

The PDF is the printed truth: the app's paper view uses these rules and numbers so that it breaks pages where the PDF does. They come from `resources/views/reports/submission.blade.php`, `App\Services\Export\PaperPrint` and `PaperData::page()`; dompdf draws at 96 dpi, so 1 px = 0.75 pt.

**Page box**
- A4, in the definition's orientation: 210 x 297 mm portrait, 297 x 210 mm landscape.
- Margins: `print.margins_mm` (default top 18, right 14, bottom 18, left 14). The bottom margin is at least `PaperData::FOOTER_MM` = 18 mm, because the footer band holds the QR code (L132). The paper model's `page.margins_mm` already carries this effective bottom margin.
- Body width = page width - left - right margin. Body height = page height - top - bottom margin.
- Footer band (every page, inside the bottom margin): its foot sits max(3, bottom - 3) mm above the content box's foot, which is 3 mm from the page edge for an 18 mm margin. It holds the QR code, 14 mm square (`PaperPrint::QR_MM`), in a cell of 16 mm, then the footer line (reference, version, verify link, Edited badge) at the small size. It takes no body height.

**Font and sizes** (`f` = `page.font_pt`, default 10, at least 8)
- Font: DejaVu Sans (dompdf's bundled TTF; the app should use the same face, or one with the same advance widths, for widths to match). Column widths are fitted with these metrics (`App\Services\Export\ColumnFit`, section 8.4).
- Body text: `f` pt, CSS line height 1.25. dompdf applies that to DejaVu Sans's font height of 1.28 em, so **one line is 1.6 x `f` pt** (16 pt at 10 pt), measured in a real PDF (corrected 25 Dec 2026; the earlier text said 1.25 x `f`).
- A table block may carry its own `font_pt` (at least 8). When a table's figures do not fit across the page, or its header is taller than a third of the page, the PDF prints that table 1 pt smaller at a time, down to 8 pt (D44, `ColumnFit`). Use the block's `font_pt` for that table's rows and header, and `page.font_pt` everywhere else.
- Small text (letterhead lines, meta line, footer, office-use tag, sign-off "Confirmed"): max(6, `f` - 2) pt.
- Title (`h1`): `f` + 3 pt, uppercase, margin 3 px above and 1 px below.
- Section title (`h2`): `f` + 1 pt, uppercase, margin 9 px above and 3 px below; a caption title (`caption`) adds a 0.8 pt rule under it with 1 px padding.
- Block title inside `blocks` (`h3`): `f` pt, margin 7 px above and 2 px below.
- Section instructions: italic, 3 px below.

**Rows**
- Table (`grid`): 100 % of the body width, fixed layout, collapsed 0.6 pt borders, cell padding 2 px top and bottom, 3 px left and right. A one-line row is 1.6 x `f` pt + 3 pt of padding + the 0.6 pt border (about 1.6 x `f` + 3.6 pt); a cell that wraps adds 1.6 x `f` pt a line. `f` is the table's own `font_pt` when it has one. A dotted (empty) row has a height of round(0.55 x `f`, 1) mm. Margin 2 px above and 6 px below a table. Header cells are bold and centred.
- Line items (`lines`): label cell 55 % of the width, padding 2 px top and bottom (5 px above a heading item); margin 1 px above and 5 px below.
- Margins: the margin between a section title and the table right after it collapses (the larger of the two applies, as CSS margins do); the margin between a table and the title after it does not. A table's 0.6 pt closing rule under its last row counts toward the page.
- Title block: each item prints as a bold "Label:" followed by the value in regular weight, as one text that wraps like any other; a value that does not fit goes to the next line whole.
- Empty rows and values: an empty (dotted) table row prints its height with no rule; a filled line-item value has a 0.4 pt grey rule under it (in the app, a 1 px rule in the same grey, so row heights do not depend on the screen's pixel density).
- Acknowledged warnings: a bold heading, then one item a line; the block breaks between items, and the heading stays with at least its first item.
- Narrative: the label line, then the text, then ruled lines of round(0.6 x `f`, 1) mm each up to the section's `lines`. The text takes ceil(characters / C) + its line breaks, where C = max(30, floor(body width in mm / (0.19 x `f`))) characters a line; the ruled lines fill what is left.
- Sign-off: one row per entry, columns 34 %, 38 %, 28 %, padding 4 px above and 2 px below; margin 6 px above and 8 px below. The name cell holds "Name: " and the name at `f`, then "(Confirmed)" at max(6, `f` - 2) pt, in the print's language; the date cell ("Date: dd/mm/YYYY HH:ii", or dots) counts toward the row height. A wrapping name or label adds a line.

**Page-break rules**
1. A table's header rows repeat at the top of every page the table runs onto (`thead` as a table header group). Exception: a table block with `repeat_header: false` prints its header once, and its rows flow from there. The PDF sets this when the header and the first three rows cannot fit on one page.
2. A row never splits across two pages.
3. These never end a page (the break moves before them): a section title, a block title, the section's instructions, a table's header rows, the first two data rows of a table (with the header they make the `LEAD_ROWS` = 3 lead), a heading row inside a table, the last data row before a totals row, a heading line item and the first two line items of a `lines` block.
4. A section with `keep_together` stays on one page when its rows, items and ruled lines add up to at most 25 (`KEEP_TOGETHER_ROWS`); a longer one breaks like any other.
5. `page_break_before` starts the section on a new page, and every block of a `blocks` section after the first starts on a new page (one sheet per church, as on the paper).
   A church sheet (the blocks of one entry of a `blocks` section, same `block` key) that does not fit the room left on its page at `f` prints at the largest size from `f` - 1 down to 8 pt that fits, else at 8 pt with line height 1.0 (one line = 1.28 x 8 pt). The blocks of a fitted sheet carry `font_pt` and `line_pt` (the line pitch: 1.6 x size, or 1.28 x size with the tighter lines), and every kind of block in it (titles, lines, narratives, notes, sign-offs, tables) uses them: h2 = `font_pt` + 1, h3 = `font_pt`, small = max(6, `font_pt` - 2), a narrative ruled line = round(0.6 x `font_pt`, 1) mm. A sheet that fits at none of these sizes prints at `f`.
6. Everything else flows: a block follows the one before it on the same page while it fits.
7. A sign-off never starts a page alone: it moves to the next page with at least the last row or item before it (and, by rule 3, that block's heading). A sign-off never splits. A sign-off section with its own title stays with the section before it (`with_prev`).
8. A narrative breaks between its ruled lines. When a sign-off follows it, the whole run of ruled lines moves with the sign-off and the label and text stay behind.
9. A row that would end within about 1 pt of the bottom of the body moves to the next page (dompdf's tolerance, measured).
10. Text wraps at spaces and after a hyphen or soft hyphen (dompdf 3.1); a no-break space never splits a word. A word wider than its cell breaks between letters. A piece ending in a soft hyphen must fit with the hyphen drawn; a soft hyphen the line does not break at takes no room and does not print.

### 8.4 Columns

`width` is a relative weight. The print divides the table width in proportion to the weights, but never makes a column narrower than its widest piece that cannot break (a header word or a figure; words break at spaces and after hyphens, 8.3a rule 10). A figure (a cell with `num`, such as '-12.5%' or '-1,500,000') is one piece: it never splits after its minus sign; that width is taken from the other columns, and the paper model carries the fitted weights. On a table too wide for both, figures come first: they stay whole and the header words wrap. `align` sets the cell alignment. A grid row label with no definition `width` takes the room the other columns' text and headers do not use, up to its widest label; a label with a definition width is never widened.

- **Total rows (phase 11, B11):** `totals_label` also names a `repeating_table`'s total row ("TOTAL", "TOTAL CASH"). A total cell may span the label columns.
- **A giver column (B12):** it prints as two columns, the name and the gender (`<key>__gender`), headed by its `label` and `gender_label`.
- **Blank lines (B13):** a printed total treats a blank line as 0, and a total over no lines at all prints 0 when its formula ends in `, 0` (`sum(…, 0)`).

### 8.5 Empty rows and answers

- `printed_rows` on a repeating table: the print adds dotted empty rows after the filled ones, up to that count. In a numbered table the empty rows keep their numbers, as on the paper.
- An empty single answer prints as a dotted line.
- A `long_text` answer prints as a narrative with ruled lines: 6 in a `narrative` section, 3 in a `fields` section.
- An item with no `no` in a numbered table prints an empty "No." cell, not a dotted one.
- A `percent` prints rounded to `decimals` (default 1) with "%" ("85.7%"); other non-whole numbers to `decimals` (default 2). Excel keeps the number, a percent with the format `0.0"%"`.

### 8.5a The form's own text

The document's `instructions` (or `instruction`) print under the title block, and its `notes` (a footnote such as the Digital Media AWR note) after the last section, as `note` blocks with no section.

### 8.6 `pages` (D22)

`pages: [{no, title?, sections: [sectionKey]}]` is for forms made of numbered pages (the Health set).

- `no` is a positive integer, unique (`invalid_page`, `duplicate_page_no`).
- `title` is an optional label.
- `sections` is a non-empty list of top-level section keys.
- When `pages` is present, every top-level section is on exactly one page: `unknown_page_section`, `section_in_two_pages`, `section_not_in_page`. An empty list is `invalid_pages`.

### 8.7 Sign-off sections (D3)

`{"key": "sign", "layout": "sign_off", "entries": [{"role": "submitter", "label": {"en": "District pastor"}}]}`

- The section prints the digital confirmations (name, role and date) where the paper has its signature lines.
- `role` is one of:
  - `submitter`: who sent the report;
  - `treasurer`, `pastor`: the treasury sign-off sides;
  - `conference_receipt` (phase 11, L305.4): prints the Executive Treasurer's office's "Received by … Date … Receipt No." record, or dotted lines;
  - `receiver`: who marked it received.
- Each entry needs `role` and `label` (`missing_sign_off_entries`, `invalid_sign_off_entry`, `invalid_sign_off_role`).
- The generic "Signature / Date / Official stamp" block is removed from every print (L107).
- What each entry prints: `submitter` the person who sent the shown version and when; `treasurer` and `pastor` the live confirmations of the treasury sign-off; `receiver` who marked the report received and when. A missing confirmation prints as a dotted line.
- The `declaration` tick stays an answer.

### 8.8 `print_parts`: a wide table printed in parts (final finish, D105)

A `repeating_table` too wide for its page at 8 pt may name the parts it prints in. The weekly cash book uses it: part 1 holds the trust funds, part 2 the offerings and the church's own columns.

```jsonc
"print_parts": {
  "title_key": "cash_book",          // optional, or "title": a label; names the table in the part headings
  "figure": 9999999,                 // optional positive integer: every money column holds it on one line, and the one-table test uses it
  "repeat": ["giver", "receipt_no"], // required, not empty: the table's own columns every part repeats (a giver brings its gender column)
  "parts": [                         // required, 2 or more
    {"label_key": "trust_funds", "columns": ["receipt_total", {"fund_kind": "trust"}]},
    {"label_key": "offerings_local", "columns": [{"fund_kind": ["combined", "local"]}, "combined_lcb"]}
  ]
}
```

- **When it applies:** only when the whole table does not fit its page at 8 pt, with every figure and header word whole and the giver's name given its room (about 30 mm). The test uses the columns switched on and `figure`, never one week's amounts. A conference with few funds keeps one table.
- **What prints:**
  - each part has its heading, "<title> (n of count): <part>" (or "Part n of count: <part>" with no title), then the repeated columns and its own columns in the section's order, then its own totals row;
  - each part takes the same rows, so line n is the same giver on every part;
  - part 2 and later start on a new page;
  - the screen's paper view, the PDF and the Excel follow the one model (D30); in Excel the parts are stacked blocks.
- **A part's `columns`:** the table's own column keys, or `{"fund_kind": kind | [kinds]}` (`trust`, `combined`, `local`) for the columns `columns_from` makes. A fund column is chosen by its kind, never by its generated key. Each part has exactly one of `label_key` and `label`.
- **Words:** `label_key` and `title_key` match `^[a-z0-9_]+$` and name a text under `cuc.print.parts` in the API's lang files (not `heading` or `heading_untitled`).
- **Validation:** `invalid_print_parts` when:
  - the key is not on a `repeating_table`, or not an object;
  - a key is unknown;
  - a column is printed by none, or by more than one, of `repeat` and the parts;
  - with `columns_from`, a fund kind is not in exactly one part;
  - `fund_kind` is used without `columns_from`;
  - the definition fails as written or as expanded.
- **Safety:** if a column would be left out of every part, the table prints whole rather than lose it.
- **Mirrors:** the app's validator and the form builder learn the key, and the shared vectors gain cases with them (open, L350).

## 9. Answers outside sections

`answers._meta` is server-owned, except `scope` (`per_church` | `district`) for `blocks` forms in entry mode `both`. It also holds the carry locks.

## 10. Validation codes

The validator reports every issue it finds, not only the first. Codes:

| Code | Path | Meaning |
|---|---|---|
| `missing_key`, `missing_title`, `missing_cycle`, `missing_subject_level`, `missing_sections` | the key | A required document key is missing (`title` and `subject_level` only for a whole form). |
| `invalid_schema_version` | `schema_version` | Not 2. |
| `unknown_cycle` | `cycle` | Not a known cycle. |
| `invalid_applies_from` | `applies_from` | Not a real `YYYY-MM-DD` date. |
| `missing_entry_mode`, `invalid_entry_mode` | `entry_mode` | Missing, or not district, per_church or both. |
| `removed_key` | the key | A v1 key in a v2 document: `scope_switch`, `visible_to`, `assigned_role`, `print.template`, `label_source`, `system_count`. |
| `invalid_print`, `invalid_paper`, `invalid_orientation`, `invalid_font_pt`, `invalid_margins` | `print…` | Section 8.1. |
| `invalid_sections`, `invalid_section` | `sections…` | Not a list, or an element that is not an object. |
| `missing_section_key`, `duplicate_section_key` | `sections[i].key` | |
| `missing_layout`, `unknown_layout`, `blocks_nesting` | `sections[i].layout` | |
| `invalid_letter` | `sections[i].letter` | Not 1 to 3 capital letters or digits. |
| `invalid_boolean` | `sections[i].page_break_before` and others | `page_break_before`, `keep_together` or `review_panel` is not a boolean. |
| `invalid_print_as` | `sections[i].print_as` | Not `"row"`, or not on a `fields` section. |
| `invalid_field`, `missing_field_key`, `duplicate_field_key` | `…fields[j]` and the like | |
| `unknown_type` | `….type` | Not a v2 type (v1 `choice` included). |
| `invalid_column`, `missing_column_key`, `duplicate_column_key`, `invalid_column_type`, `invalid_width`, `invalid_align` | `…columns[j]…` | |
| `missing_options`, `invalid_options` | `….options` | |
| `invalid_rating` | the element | |
| `missing_text`, `invalid_static_text` | `….text`, `….required` | |
| `invalid_zero`, `invalid_range` | `….zero`, `….min` | |
| `invalid_formula` | `….calc`, `.expr`, `.default_expr`, `.visible_if` | Does not parse, or is not a non-empty string. |
| `invalid_visible_if` | `….visible_if` | Uses a host function. |
| `invalid_check`, `missing_check_id`, `missing_check_severity`, `missing_check_expr`, `invalid_severity` | `checks[k]…` | |
| `invalid_pages`, `invalid_page`, `duplicate_page_no`, `unknown_page_section`, `section_in_two_pages`, `section_not_in_page` | `pages…` | |
| `missing_sign_off_entries`, `invalid_sign_off_entry`, `invalid_sign_off_role` | `sections[i].entries…` | |
| `missing_label` | `title.en`, `sections[i].title`, `….label`, `header[j].label` | **Phase 5 (built, B2).** An empty English label (section 10.1). |
| `unknown_reference` | the formula's path (`….calc`, `….default_expr`, `….visible_if`, `checks[k].expr`, `sections[i].row_checks[k].expr`) | **Phase 5 (built, B2).** A field reference names nothing in the form. `meta: {ref}` (section 10.1). |
| `circular_formula` | the element path of the cycle's first node (`sections[i].fields[j]`, `sections[i].columns[j]`) | **Phase 5 (built, B2).** Calculations, starting values and conditions that depend on each other. `meta: {cycle: [node, …]}` (section 10.1). |
| `missing_owner`, `unknown_owner` | `owner_department` | **Phase 5 (built, B2).** Review and publish checks only (D27, section 10.1). |
| `giving_marker_removed` | `sections[i].personal_data` | **Phase 5 (built, L164).** Review and publish only, against the form's published versions: the section keeps elements of a giving section but has lost `personal_data: "giving"` (D2). `meta: {keys}` (section 10.1). Not a definition vector. |
| `missing_translation` | the label's path (`title`, `….label`, `….text`, `….options[k].label`, `checks[k].message` …) | **Phase 5 (built, B2). A warning, never an error** (L154). `meta: {locale}`. |

Unknown keys are allowed: the format is open for notes and future additions. Only the removed v1 keys are refused.

### 10.1 Phase 5 checks (built in B2; L143, L144, L154)

The validator gains two calls besides `issues()` and `structural()`:
- **Review and publish checks.** They run when a version is submitted for review, when it is published, and in the builder's `issues` on save. They are the strict checks plus `missing_owner` and `unknown_owner`, given the keys of the conference's existing departments and offices.
- **Warnings.** They are given the enabled languages other than English (today `lg`). They are returned beside the issues with `severity: "warning"` and never block anything.

`issues()` (strict) gains `missing_label`, `unknown_reference` and `circular_formula`. `structural()` is unchanged, so stored versions keep loading (L120), and a draft saves on `structural()` alone (L143). Every issue may carry `severity` (`error` unless stated) and `meta`.

**`missing_label`**
- The document title: present (else `missing_title`), but with empty English text (`{"en": ""}`, or Luganda only). Path `title.en`.
- A section title written with empty English text. Path `sections[i].title`. A section **without** a `title` key is valid: the paper prints none, as on the sign-off sections.
- Every element with an empty or missing English `label`: fields, items, table rows, matrix rows, `heading` rows, every column (typed and table header columns) and `header` items. Path `….label`.
- Not checked: `blank` rows, and `static_text`, which has its own `missing_text`. Options, rating end labels, page titles and sign-off entries keep their existing codes.
- "Empty" means blank after trimming. A label is a text or `{en, …}` (section 2).

**`unknown_reference`**
- Checked in `calc`, `default_expr`, `visible_if` and check `expr` (form checks, `row_checks`, `block_checks`).
- References are read from the parsed formula; a formula that does not parse is only `invalid_formula`.
- `$key` must name:
  - a field, item or table row of the form (inner block sections included);
  - a `header` item; or
  - a column of any matrix, church table or repeating table (row scope).
  - Matrix row keys alone are not values.
- `$t.c` must name a matrix, church table or repeating table section `t` with a column `c`.
- `$t[r].c` is checked like `$t.c`. In a matrix, `r` must also be one of its row keys or `_totals`. Church-table rows (churches) and repeating-table indexes are not checked.
- References inside `prev(...)` and `prev_year(...)` are checked too. The text arguments of host and cross-form functions (`monthly_sum('e.e1')`, `stats_metric('stats.6')`) are not.
- One issue per distinct reference per formula. `meta.ref` is the reference as written after `$`: `"zz"`, `"g.zz"`, `"m[r9].v"`.

**`circular_formula`**
- **Nodes:** each field (by key) and each column of a matrix, church table or repeating table (`section.column`).
- **Edges:** item A depends on node B when B is referenced in A's `calc`, `default_expr` or `visible_if` (visibility feeds calculations, L122).
  - A section's `visible_if` is an edge from every field and column in the section (inner block sections included).
  - A matrix row's `visible_if` is an edge from every column of its matrix.
  - Inside a table's column formulas, `$c` naming a column of the same table is that column's node (row scope); otherwise it is the field's.
- **Not edges:** references inside `prev()` and `prev_year()` (they read another period), and check expressions (checks compute nothing).
- **Reports:** one issue per strongly connected group of nodes that holds a cycle, a node that references itself included.
  - `meta.cycle` lists the group's nodes in document order.
  - The path is the element path of the first of them (`sections[0].fields[0]`).

**`missing_owner`, `unknown_owner`** (review and publish only, D27)
- `owner_department` absent, null or empty: `missing_owner`.
- Not exactly one key of an existing department or office of the conference (an unknown key, a list, a number): `unknown_owner`.
- Path `owner_department`.

**`giving_marker_removed`** (review and publish only, L164, D2)
- It compares two definitions, so the validator does not run it and `tests/definition-vectors.json` has no case for it. The review flow runs it on submit for review, on publish and in the builder's `issues` on save (`FormChecks`, Pest `GivingMarkerTest`), against every published version of the form. FormSeeder refuses a file that fails it.
- **Elements:** a top-level section's own key, and the keys of its fields, items and table rows, those of its inner block sections included (field keys are form-wide). Headings and blank rows have no answer and do not count. The rows and columns of a `matrix`, `church_table` or `repeating_table` are keyed inside their section, so such a table follows its section key.
- **Refused:** a section of the draft without `personal_data: "giving"` that holds the key of a section, or of an element of a section, marked `"giving"` in a published version.
- **Allowed:** removing those elements or the whole section, and moving a field into another section with the marker.
- **Reports:** one issue per refused section, at `sections[i].personal_data` (`i` is the section's index in the draft), with `meta: {keys: [the kept keys, the section key first]}`.

**`missing_translation`** (warning)
- Covers every label the Translations tab lists:
  - the document's `title`, `subtitle`, `description`, `instruction`, `instructions` and `notes`;
  - section `title` and `instructions`;
  - element and column `label`, `static_text` `text`, option labels and rating end labels;
  - `column_groups` labels, `row_label_column` labels and `totals_label`;
  - page titles, sign-off entry labels and check messages.
- A label given as plain text, or an object without a non-empty text for the locale, is missing.
- Labels whose English holds no letter once `{tokens}` are removed ("12", "No.", "%") need no translation and are skipped.
- One issue per label per locale, with `meta: {locale}`.

The cases are in `tests/definition-vectors.json` (named `p5 …`). Their runners take an optional `mode: "publish"` with `unit_keys`, `locales`, `expect.warnings` and `expect.issues` (exact issues with `path`, `severity` and `meta`); the file's `about` explains them.

`structural()` (section 1) reports only `missing_key`, `missing_cycle`, `missing_sections`, `unknown_cycle`, `invalid_sections`, `invalid_section`, `missing_section_key`, `duplicate_section_key`, `missing_layout`, `unknown_layout`, `blocks_nesting`, `invalid_field`, `missing_field_key`, `duplicate_field_key`, `invalid_column`, `missing_column_key`, `unknown_type`, `invalid_formula` (on `calc` and `expr`) and the check codes.

## 11. Upgrade, v1 to v2

`toV2(def)`:

1. **Already v2:** if `schema_version` is set and is not `1`, return `def` unchanged (idempotent).
2. **Top level:**
   - drop `schema_version` (when `1`), `visible_to` and `assigned_role`;
   - read `scope_switch`, then drop it; when `entry_mode` is absent, set it to `both` if `scope_switch === true`, else `district`;
   - drop `print.template`, and drop `print` if it is then empty.
3. **Sections, recursively through `block_sections`:**
   - drop `visible_to` and `assigned_role`;
   - drop a trailing bracketed tag (`\s*\[[^\[\]]+\]\s*$`) from every language of `title` (D71);
   - when the section has no `letter` and the English title matches `^([A-Z])\.\s+(\S.*)$`, set `letter` to the capital, set the English title to the rest, and remove the same `"<letter>. "` prefix from every other language that has it.
4. **Elements** (`fields`, `items`, `rows`, `columns` and the top-level `header`):
   - `type: "choice"` becomes `single_choice`;
   - `label_source` and `system_count` move into `_notes` (merged with an existing `_notes` object).
5. **Marker:** set `schema_version: 2` (first key).

Nothing else changes: keys, labels, formulas and order are kept exactly. L114 entry modes and L108 landscape changes are made in the definition files, not by the upgrader.

## 12. Shared vectors (`tests/definition-vectors.json`)

```json
{
  "version": 1,
  "validation": [
    { "name": "…", "input": { }, "expect": { "valid": false, "errors": ["missing_options"] } }
  ],
  "upgrades": [
    { "name": "…", "v1": { }, "v2": { } }
  ]
}
```

**Validation cases:**
- The `input` is passed through `toV2`, then validated as a whole form.
- `errors` is the set of distinct codes reported. Order does not matter, and each code is listed once.
- `valid: true` means no issue.

**Upgrade cases:**
- `toV2(v1)` must deep-equal `v2`, and `toV2(v2)` must deep-equal `v2`.
- Object key order does not matter; list order does.

Runners: `api/tests/Unit/DefinitionVectorsTest.php` (Pest) and the app's Vitest suite. Change this document, the vectors and both implementations together.

## 13. Diff from v1

### Added
- Stage B3 (print and fill aids only): section `row_numbers`; element `suggest_from` (section 6.3).
- Phase 4 review (print only): section `print_as: "row"`; element `decimals`; `auto` fields in sections print their `source`; the document's `instructions` and `notes` print; `checkbox_group` prints all its boxes.
- Document: `schema_version` (2), `entry_mode` (`district` | `per_church` | `both`), `pages` [{`no`, `title`?, `sections`}].
- `print`: `font_pt` (default 10, minimum 8) and `margins_mm` (a number or {top, right, bottom, left}). `paper` (only `A4`) and `orientation` are now read and validated.
- Section: `letter`, `visible_if`, `page_break_before`, `keep_together`. New layout `sign_off` with `entries` [{`role`: submitter|treasurer|pastor|receiver, `label`}].
- Field types: `month`, `rating` (`min`, `max`, `step`, `labels` {min?, max?}), `checkbox_group`, `static_text` (`text`).
- Element keys: `visible_if` (fields, rows, items, columns, matrix rows), `width` and `align` (columns), `_notes`.
- Rules:
  - `options` are required for `single_choice`, `multi_choice` and `checkbox_group`, as `{value, label}`.
  - Values are checked against `options` on submit (`invalid_option`).
  - `month` and `rating` values are checked on submit (`invalid_month`, `invalid_rating`).
  - `zero: "not_allowed"` is enforced as the warning `zero_not_allowed.<path>`.
  - `visible_if` semantics (section 7.2).
- Validation codes (section 10) on every issue; `PUT /design/forms/{key}/draft` details carry `code`.

- **Phase 11 (L302.5):** `subject_level: "church"` written down; document key `sign_off_requires`; field type `giver`; `columns_from` and `rows_from` (section 6.4); `rollup` (section 6.5); server checks (section 7.3); sign-off role `conference_receipt`. New codes: `invalid_sign_off_requires`, `invalid_giver_column`, `invalid_columns_from`, `invalid_rows_from`, `invalid_rollup`, `invalid_server_check`.
- **Final finish (L342.5, L341.4):** the `rollup` selector `except` and the part `calendar_ytd` (section 6.5).
- **Final finish (D105):** section `print_parts` (section 8.8), code `invalid_print_parts`.

### Changed
- `choice` (client-only) becomes `single_choice`.
- `scope_switch` becomes `entry_mode` (`true` becomes `both`, otherwise `district`).
- Section titles "A. TITLE" become `letter` + `title`. Other titles are unchanged, and trailing bracketed department tags are dropped (D71).
- `label_source` and `system_count` move to `_notes.label_source` and `_notes.system_count`.
- `single_choice` values are stored as text (at most 200 characters). `multi_choice` values are stored as a list of distinct texts.
- `min`/`max` on a `rating` are its scale, not a range check.
- The validator is one implementation, shared by the engine and the builder. Publishing (the builder, `FormSeeder`) runs every rule; the engine runs a stored version on its structure only (section 1), so versions published before v2 keep working.

### Removed
- `visible_to` (sections): routing is `form_audiences` (D27).
- `assigned_role` (sections): unread.
- `print.template`: unread.
- `scope_switch` (document): replaced by `entry_mode`.
- `label_source`, `system_count` (elements): moved under `_notes`.
- The type `choice`.
- `entries` on non-sign-off sections is no longer treated as a list of keyed fields by the builder's validator.
