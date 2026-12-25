# Formula language specification

The form engine's expression language. Implemented twice — PHP (`api/app/Forms/Formula/`) and
TypeScript (`app/src/lib/formula/`) — from this single specification. Both implementations are
tested against the shared vectors in `tests/formula-vectors.json` at the repository root; a change
to this document is not complete until the vectors and both implementations agree.

Expressions appear in form definitions as `calc` on calculated fields, `default_expr` on editable
starting values, `expr` in checks and `visible_if` on sections, fields, rows and columns (schema v2,
`docs/form-definition-v2.md`).
They are data, not code: there is no `eval` anywhere. Every expression is tokenised, parsed into a
tree and interpreted.

## Syntax

```
expr          := or_expr
or_expr       := and_expr ( "or" and_expr )*
and_expr      := not_expr ( "and" not_expr )*
not_expr      := "not" not_expr | comparison
comparison    := additive ( cmp_op additive )?
cmp_op        := "=" | "==" | "!=" | "<" | "<=" | ">" | ">="
additive      := multiplicative ( ("+" | "-") multiplicative )*
multiplicative:= unary ( ("*" | "/") unary )*
unary         := "-" unary | primary
primary       := number | string | boolean | "null"
               | function_call | field_ref | "(" expr ")"
number        := digits ( "." digits )?
string        := "'" characters "'"
boolean       := "true" | "false"
function_call := ident "(" [ expr ( "," expr )* ] ")"
field_ref     := "$" ident
               | "$" ident "." ident                (whole column of a table)
               | "$" ident "[" ident "]" "." ident  (one cell)
```

Whitespace is insignificant. Identifiers are case-sensitive and match `[a-z][a-z0-9_]*` or start
with a digit-bearing row code (form row keys such as `3c`, `16a` are valid identifiers).
Keywords (`and`, `or`, `not`, `if`, `true`, `false`, `null`) are case-insensitive.

## Values

Numbers (integers and decimals), strings, booleans and null. A blank form input is null. Blank is
never zero.

## Null propagation (blank in, blank out)

- Any arithmetic, comparison or boolean operator with a null operand evaluates to null.
- Division by zero evaluates to null (never an error).
- Aggregate functions (`sum`, `sumcol`, `count`, `min`, `max`, `countif`) skip null entries; when
  every input is null the result is null (`count`/`countif` excepted: they return 0 when the
  collection itself exists but every entry is null, and null only when the collection itself is
  null).
- `if(null, a, b)` is null.

A calculated field whose result is null is shown as a dash in the UI. A form may mark a field
`blank_as_zero: true`; then the engine substitutes 0 for null inputs *of that field's own inputs*
before evaluation (implemented by the engine, not the language).

## Truthiness

`if`, `and`, `or`, `not` treat `false`, `0`, `''`, null and an empty list as falsy; everything else
is truthy. The text `'0'` is a non-empty string, so it is truthy, in PHP as in TypeScript (L121;
PHP's own cast would read it as false).
Boolean operators return booleans, never the operand values.

## Field references

- `$key` — a field in the current scope (the same section, or the same row inside a table).
- `$table.column` — the whole column of a table: a list of values, one per row, in row order.
- `$table[row].column` — one cell of a table, addressed by row key.

Resolution is host-provided: the engine passes the reference path to the context, which knows the
answers being calculated. Unknown references evaluate to null, never an error — a form with a
renamed row must degrade visibly, not crash.

## Functions

| Function | Meaning |
|---|---|
| `sum(a, ...)` | Sum of all arguments; arrays are expanded. Null when everything is null. |
| `sumcol($t.c)` | Sum of one table column. Same null rule as `sum`. |
| `count(x)` | Number of non-null entries in an array (0 for scalars: 1 if non-null, 0 if null). |
| `countif(arr, value)` | Entries equal to `value`. |
| `countif(arr, op, value)` | Entries satisfying the comparison (`<`, `<=`, `>`, `>=`, `=`, `!=`). |
| `countdistinct(x)` | Number of distinct non-null entries in an array (1 for a non-null scalar). Null in, null out. |
| `monthly_sum(field_key)` | Cross-form reference: the metric `field_key` summed over the subject's submitted `district_monthly` reports for the months inside the current quarterly period. Host-provided; null when none exists. |
| `min(a, ...)`, `max(a, ...)` | Extremes over scalars/arrays, nulls skipped. Null when all null. |
| `round(x, digits?)` | Round half away from zero, default 0 digits. Null in, null out. |
| `abs(x)` | Absolute value. Null in, null out. |
| `if(cond, a, b)` | `a` when cond is truthy, `b` when falsy, null when cond is null. |
| `pct(a, b)` | `a / b * 100`; null when `b` is 0 or null, or `a` is null. |
| `prev($field)` | Same field in the same subject's previous period submission. Host-provided; null when there is none. Takes a field reference only. |
| `prev_year($field)` | Same field in the subject's latest earlier submission *of the same year* (running-total columns compare against it). Row-aware like `prev()` inside a table row. Null across a year boundary and when no earlier same-year submission exists. Host-provided; takes a plain field reference only (anything else is an evaluation error). The app's draft recalculation has no such data and returns null; the server value is authoritative. |
| `church_stat_count()` | `church_monthly` column 14: the number of submitted Secretary's Statistical Reports this year that hold a row for the church of the current table row. 0 outside a church row or for an unknown church. Host-provided; no arguments. The app returns 0; the server fills it on save. |
| `dept_reports_count()` | `church_monthly` column 15: the number of submitted departmental reports (every form with an owning department) for the subject district this year. 0 when none. Host-provided; no arguments. The app returns 0; the server fills it on save. |
| `church_count(type)` | Number of active entries of `type` in the subject district's church register. Host-provided. |
| `blank(x)` | true when `x` is null, `''` or an empty array. |
| `stats_metric(field_key)` | Cross-form reference (extension beyond the prompt, recorded in DECISIONS.md): a totals-row or scalar metric from the subject's most recent submitted Secretary's Statistical Report at or before the current period. Null when none exists — checks using it degrade to "not violated" through null propagation. Field keys are `section.column`, e.g. `'stats.6'` for end-of-quarter membership. |

Unknown function names are a parse-time error. Wrong argument counts are a parse-time error where
they can be detected statically, otherwise an evaluation error.

## Conditions (`visible_if`)

A `visible_if` expression decides whether a section, field, row or column is shown, required,
checked and printed (`docs/form-definition-v2.md` section 7.2). The item is visible while the
result is truthy (see Truthiness), so a condition on a blank field (null) hides it. The language is
the same; two rules apply:

- Only this report's answers: the host functions `prev`, `prev_year`, `church_count`,
  `stats_metric`, `monthly_sum`, `church_stat_count` and `dept_reports_count` are refused when the
  definition is validated.
- An evaluation error (for example arithmetic on text) leaves the item visible.

Useful forms: `$has_school = true` (yes/no answers are booleans), `$kind = 'other'` (a single
choice), `countif($reasons, 'other') > 0` (a checkbox group or multiple choice is a list of the
ticked values), `$members > 0`.

## Checks

A check expression is read as the *violation* condition: `$j2 <= $j1` means the check fires when
the expression is true. null and false both mean "not violated" (a blank input must not block a
submission on its own).

## Test vectors

`tests/formula-vectors.json`:

```json
{
  "version": 1,
  "vectors": [
    {
      "name": "human readable",
      "expr": "$a + $b",
      "values": { "a": 2, "b": 3 },
      "prev": {},
      "church_counts": {},
      "expect": 5
    }
  ]
}
```

`values` is the flat field map; a table is a nested object `{ "t": { "row1": { "v": 1 } } }`.
`expect` may be `{"error": true}` for expressions that must not parse, or any JSON value (null for
blank results). Numbers compare with a tolerance of 1e-9.
