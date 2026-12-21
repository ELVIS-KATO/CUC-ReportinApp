# Monthly financial report form: phone layout

Applies to screens 720 px wide or narrower. Everything stacks in a single column, except the amount fields, which sit in two columns.

## Wireframe

```
+------------------------------------+
| Monthly financial report           |
|                                    |
| Name of pastor *                   |
| [______________________________]   |
| Month *                            |
| [ mm / yyyy ____________  (cal) ]  |
| Church *                           |
| [ Select church _________  v   ]   |
|                                    |
| Remittances                        |
| Tithe            Camp Off          |
| [____________]   [____________]    |
| Combined offering  13th Sabbath    |
| [____________]   [____________]    |
| KAH              Prime             |
| [____________]   [____________]    |
| Hope T.V         ADRA              |
| [____________]   [____________]    |
| Total                              |
| [                            0 ]   |
+------------------------------------+
```

## Fields, in order

| # | Label | Type | Required | Width |
|---|-------|------|----------|-------|
| 1 | Name of pastor | Text | Yes | Full |
| 2 | Month | Month picker | Yes | Full |
| 3 | Church | Dropdown | Yes | Full |
| 4 | Tithe | Whole number, 0 or more | No | Half |
| 5 | Camp Off | Whole number, 0 or more | No | Half |
| 6 | Combined offering | Whole number, 0 or more | No | Half |
| 7 | 13th Sabbath | Whole number, 0 or more | No | Half |
| 8 | KAH | Whole number, 0 or more | No | Half |
| 9 | Prime | Whole number, 0 or more | No | Half |
| 10 | Hope T.V | Whole number, 0 or more | No | Half |
| 11 | ADRA | Whole number, 0 or more | No | Half |
| 12 | Total | Read-only, calculated | n/a | Full |

Total is the sum of fields 4 to 11, shown with thousands separators, and shows 0 when empty. There are no buttons on the form; submission is handled by the system.

## Layout differences from the PC version

- Page padding: 12 px top, 10 px sides. Card padding: 18 px top and bottom, 14 px sides. Card radius: 18 px.
- Title: 22 px, with 16 px below it.
- Amount fields: 2 equal columns, 10 px gaps. Labels sit above each field and are not truncated.
- Numbers are left-aligned in the amount fields (right-aligned on PC).
- Total: full-width bar below the amounts, with its label above it, as for every other field.
- Number fields open the numeric keypad on the phone.
- Fields are 44 px high, which is a comfortable touch size.

## Style tokens

Same as the PC version.

| Token | Light | Dark |
|-------|-------|------|
| Page gradient (135 deg) | #ffffff to #e4e9f7 | #161a27 to #1d2440 |
| Card fill | rgba(255,255,255,.7) | rgba(30,36,58,.75) |
| Text | #1f2a44 | #e8ebf7 |
| Label | #34415e | #c4cbe3 |
| Field fill | #eaeef8 | #252d4a |
| Border | #bcc8e0 | #3d476b |
| Focus ring | #3b5bdb | #8ea6ff |
| Required asterisk | #c92a2a | #ff8787 |
| Total fill | #dde4f5 | #2a3355 |

- Font: Segoe UI, then system-ui and sans-serif fallbacks, 15 px body.
- Labels: 14 px, semi-bold. Required fields carry a red asterisk after the label.
- Inputs and dropdown: 16 px radius, 16 px side padding. Focus shows a 2 px ring in the focus colour.
- Dark mode follows the device setting.

## Integration

The data hooks are identical to the PC version.

```js
setChurches(["Church A", "Church B"]);            // or [{ id, name }]
getReportData();                                   // one flat record, with church and total
document.addEventListener("report:change", e => console.log(e.detail));
```

The form does not validate required fields. The system should check pastor, month and church before saving.
