# Project requirements

The full, authoritative requirements are in `docs/AGENT_PROMPT.md` (the owner's brief, version 3) and the owner's decisions in `DECISIONS.md`. This page is the one-screen summary; when they differ, `DECISIONS.md` wins, then `docs/AGENT_PROMPT.md`.

## Goal
Pastors and church treasurers report without travelling to hand in paper. They fill digital versions of the paper forms they use today and send them. Departmental directors and officers see the reports at any time, with better statistics than paper gave. A report's preview and download look exactly like the paper form it replaces (D9, D30), without any late mark (D53). The IT admin adds, edits and retires forms in a form builder without code changes (D4, D45). Simple, attractive, responsive on every device, fast on cheap Android phones and weak internet (D18), secure (D46), built to last about 20 years (D55).

## Scope
CUC only (D6). No Union view (D7), no SMS or WhatsApp (D11), no payments or mobile money (D12). Future work is listed in D14.

## Users
| User | Main job | Decisions |
|---|---|---|
| District pastor and associate pastors | Fill district forms monthly and quarterly; sign off church treasury reports; approve church treasurers | D10, D24, D26, D3, D37 |
| Church treasurer | Weekly cash book and cash declaration per church | D1, D32, D39 (built in phase 11) |
| Zone leader / station director | Zone view of all districts; zone leaders also have their district | D38 |
| Departmental director | View their department's reports and statistics; Union exports; announcements | D7, D27, D40, D41 |
| Officers (President, Executive Secretary, Executive Treasurer) | Conference oversight; routed reports; read-only staff list | D19, D21, D39 |
| Church auditor | Read-only audit of assigned churches, findings | D51 |
| IT admin | Accounts, structure and reference data, settings, form builder; no report content | D19, D29, D33–D35, D43 |
| System owners | Owner portal for health, logs, debugging | D20, D48 |

## Forms
Paper originals and their transcription: `docs/paper-forms/` and `INVENTORY.md`. New in this round: the Pastoral Performance Evaluation form for the Ministerial department, quarterly (D52), and the Health department forms (D22, D56).

## Phases
`setup` (team) → p0 orientation → p1 data model and permissions → p2 settings → p3 design system → p4 form definition v2 and paper view → p5 form builder → p6 pastor and zone screens → p7 departmental screens → p8 officer screens → p9 IT admin console → p10 owner portal → p11 treasurer flow and roll-ups. Progress: `INTEGRATION_STATUS.md`.
