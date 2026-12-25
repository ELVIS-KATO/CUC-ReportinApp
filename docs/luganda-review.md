# Luganda (lg) translation review

`app/src/i18n/lg.json` mirrors every key in `en.json`. Keys whose value is still
English are **placeholders** awaiting review by a Luganda-speaking officer —
they render correctly (i18next has no gaps) but should be replaced before a
Luganda rollout.

## Translation status by area

| Namespace | State | Notes |
| --- | --- | --- |
| `common`, `nav` | Mixed | Core words translated; rare verbs (Revoke, Grant, Assign, Discard) left in English — confirm with a church worker which register pastors expect. |
| `auth` | Mixed | Registration/login strings translated; the data-policy sentence (`auth.policy_accept`) is legal-sensitive — needs a careful human translation, not a literal one. |
| `dashboard`, `forms`, `fill`, `reports` | Translated | KPI and fill-flow copy translated during the screen pass. |
| `status`, `search_results`, `states` | Translated | Short status words translated. |
| `admin` | Mostly English placeholders | Admin screens serve conference staff; translating 130+ admin keys was deferred. Priority order if translated: `*_title`, `*_hint` (menu), then `users_*`, then the rest. |
| `roles`, `layouts`, `field_types` | English | Role/layout names appear inside chips; English technical terms may be preferable even in a Luganda UI — decide deliberately. |

## Conventions to keep

- `{{placeholder}}` interpolation must survive translation unchanged.
- Keep church-office vocabulary consistent with the printed SDA stationery the
  forms mirror (e.g. the English form titles on `*.form.title` come from form
  definitions and already carry `lg` labels where supplied).
- Numbers/dates stay as the device renders them; only surrounding words change.

## Process

1. A Luganda-speaking officer reviews `lg.json` top to bottom.
2. Replace any value that is identical to its `en.json` twin.
3. Re-run `npx tsc --noEmit` and spot-check long strings on a narrow phone —
   Luganda words tend to run longer than English.

## Needs translation (21 Dec 2026)

Currently English copy in `lg.json`; needs a Luganda-speaking officer.

- `auth.forgot_link`
- `auth.forgot_title`
- `auth.forgot_body`
- `auth.forgot_submit`
- `auth.forgot_sent`
- `auth.forgot_back`
- `auth.reset_title`
- `auth.reset_body`
- `auth.reset_submit`
- `auth.reset_invalid_link`
- `auth.reset_request_new`
- `auth.reset_success`
- `fill.confirm_line` (reworded: no longer claims the associate is notified)

## Phase 1 strings awaiting translation (English placeholders in `lg.json`)

- `reports.receipts`, `reports.receipt_auto`, `reports.receipt_manual`
- `fill.conflict_title`, `fill.conflict_hint`, `fill.conflict_theirs`, `fill.conflict_someone`, `fill.conflict_mine`, `fill.conflict_apply`
- `admin.posting_warnings_title`, `admin.posting_confirm_anyway`, `admin.posting_warning.*`
- `roles.it_admin`, `roles.system_owner`, `roles.church_treasurer`
- `admin.delegation_requested_by`, `admin.delegation_district`, `admin.delegation_expires`, `admin.delegation_error.*`
- `admin.reminder_window_hint`, `admin.reminder_days_before_placeholder`, `admin.reminder_days_after_placeholder`
- `admin.cycle_weekly`, `admin.cycle_annual`
- `common.open`, `dashboard.was`, `dashboard.empty_title`, `dashboard.empty_hint`
- `nav.more`, `nav.collapse`, `nav.expand`
- `status.received`, `status.on_time`, `status.not_submitted`, `status.edited`
- `churches_page.description`, `announcements.description`, `notifications.description`, `approvals.description`

## Needs translation: temporary passwords (D76, 23 Dec 2026)

English copy in `lg.json` (the "Choose a new password" screen and the sign-in message); needs a Luganda-speaking officer.

- `auth.change_password_title`, `auth.change_password_body`, `auth.change_password_submit` (reworded; also used on the profile screen)
- `auth.change_password_current`, `auth.change_password_signed_in_as`, `auth.change_password_expires`
- `auth.change_password_error.current_password_wrong`, `auth.change_password_error.password_unchanged`, `auth.change_password_error.too_many_requests`
- `auth.temporary_password_expired`

## Needs translation: follow-ups (23 Dec 2026)

English copy in `lg.json`; needs a Luganda-speaking officer. (`admin.delegation_expires` and the two `admin.reminder_days_*_placeholder` strings were English before this work too; git history holds no earlier Luganda for them.)

- `auth.password_rule` (D79: 8 to 12 characters, a letter and a number), `auth.change_password_different`
- `admin.password_temporary_until`, `admin.reset_password_optional`, `admin.temp_password_title`, `admin.temp_password_for_name`, `admin.temp_password_expires`, `admin.temp_password_tell`, `admin.temp_password_once`, `admin.temp_password_copy`, `admin.temp_password_copied`, `admin.temp_password_copy_failed`
- `admin.reminder_days_invalid`, `admin.delegation_delegate`
- `notifications.delegation_granted_title`, `notifications.delegation_granted_body`
- `forms.row_n`, `forms.cycle_weekly`, `forms.cycle_annual`
- `reports.filter_week`, `reports.filter_year_cycle`
- `roles.delegated_user`

## Phase 3 strings awaiting translation (24 Dec 2026)

319 new keys, all English placeholders in `lg.json`.

**First: seen by every user** (menus, pickers, lists, staff page). Translate these before a Luganda rollout:

- `nav.my_reports`
- `nav.staff`
- `nav.profile_menu`
- `ui.prev_month`
- `ui.next_month`
- `ui.date_before_min`
- `ui.date_after_max`
- `ui.date_hint`
- `ui.choose_date`
- `ui.today`
- `ui.clear`
- `ui.search_options`
- `ui.search_in`
- `ui.selected_count`
- `ui.select_all`
- `ui.select_none`
- `ui.no_matches`
- `ui.remove_item`
- `ui.type_to_search`
- `ui.choose`
- `ui.open_list`
- `ui.close_list`
- `ui.dismiss`
- `ui.fiscal_year`
- `ui.fiscal_year_label`
- `ui.half_label`
- `ui.quarter_label`
- `ui.sabbath_label`
- `ui.this_period`
- `ui.period_kind.week`
- `ui.period_kind.month`
- `ui.period_kind.quarter`
- `ui.period_kind.half`
- `ui.period_kind.year`
- `ui.rotate_hint`
- `staff.title`
- `staff.description`
- `staff.roles`
- `staff.postings`
- `staff.search_label`
- `staff.search_placeholder`
- `staff.load_failed`
- `staff.empty`
- `staff.empty_search`
- `staff.empty_search_hint`
- `staff.call`
- `staff.write`

**Later: gallery and treasurer sample screens.** These are only reachable from the gallery (L32, L98). Translate the `treasury.*` keys when phase 11 makes the treasurer screens live; the `gallery.*` keys can stay English (IT admin only).

- `gallery.col_amount.*` (1 key)
- `gallery.col_church.*` (1 key)
- `gallery.col_note.*` (1 key)
- `gallery.col_status.*` (1 key)
- `gallery.description.*` (1 key)
- `gallery.dialog_text.*` (1 key)
- `gallery.dialog_title.*` (1 key)
- `gallery.empty_hint.*` (1 key)
- `gallery.empty_title.*` (1 key)
- `gallery.glass_forced_solid.*` (1 key)
- `gallery.glass_mode.*` (1 key)
- `gallery.glass_off.*` (1 key)
- `gallery.glass_on.*` (1 key)
- `gallery.glass_text.*` (1 key)
- `gallery.ink_accent.*` (1 key)
- `gallery.ink_link.*` (1 key)
- `gallery.ink_soft.*` (1 key)
- `gallery.ink_text.*` (1 key)
- `gallery.kpi_label.*` (1 key)
- `gallery.open_dialog.*` (1 key)
- `gallery.open_sheet.*` (1 key)
- `gallery.reduce_motion_note.*` (1 key)
- `gallery.sample_choice_a.*` (1 key)
- `gallery.sample_choice_b.*` (1 key)
- `gallery.sample_choice_c.*` (1 key)
- `gallery.sample_error.*` (1 key)
- `gallery.sample_helper.*` (1 key)
- `gallery.sample_money.*` (1 key)
- `gallery.sample_name.*` (1 key)
- `gallery.section.*` (13 keys)
- `gallery.show_toast_error.*` (1 key)
- `gallery.show_toast_info.*` (1 key)
- `gallery.show_toast_ok.*` (1 key)
- `gallery.state.*` (8 keys)
- `gallery.surface.*` (1 key)
- `gallery.theme.*` (1 key)
- `gallery.tile_subtitle.*` (1 key)
- `gallery.tile_title.*` (1 key)
- `gallery.title.*` (1 key)
- `gallery.toast_error.*` (1 key)
- `gallery.toast_info.*` (1 key)
- `gallery.toast_ok.*` (1 key)
- `gallery.toc.*` (1 key)
- `gallery.toggle_glass.*` (1 key)
- `gallery.treasurer_link.*` (1 key)
- `gallery.treasurer_link_hint.*` (1 key)
- `treasury.book.*` (45 keys)
- `treasury.declaration.*` (36 keys)
- `treasury.description.*` (1 key)
- `treasury.entry.*` (14 keys)
- `treasury.executive.*` (21 keys)
- `treasury.givers.*` (9 keys)
- `treasury.history.*` (8 keys)
- `treasury.home.*` (15 keys)
- `treasury.newgiver.*` (22 keys)
- `treasury.sabbath_of.*` (1 key)
- `treasury.sample_banner.*` (1 key)
- `treasury.sample_banner_text.*` (1 key)
- `treasury.signoff.*` (11 keys)
- `treasury.slip.*` (10 keys)
- `treasury.status.*` (4 keys)
- `treasury.title.*` (1 key)
- `treasury.view.*` (6 keys)
- `treasury.views_label.*` (1 key)

## Phase 4 strings awaiting translation (English placeholders in `lg.json`, 25 Dec 2026)

102 keys: new keys for the paper view, the verify page, the phone fill screen, the field types and the form editor, plus two changed English texts (`paper.confirmed` is now "Confirmed", L138). The print has no Luganda file yet (`api/lang/lg/`), so PDFs in Luganda print English words until it is added (D43).

- **admin** (18): `admin.add_option`, `admin.entry_mode`, `admin.entry_mode_both`, `admin.entry_mode_district`, `admin.entry_mode_per_church`, `admin.keep_together`, `admin.local_problems`, `admin.option_label`, `admin.option_value`, `admin.options`, `admin.orientation_landscape`, `admin.orientation_portrait`, `admin.page_break_before`, `admin.paper_size`, `admin.print_orientation`, `admin.rating_step`, `admin.section_letter`, `admin.static_text_text`
- **field_types** (20): `field_types.attachment`, `field_types.auto`, `field_types.blank`, `field_types.calculated`, `field_types.checkbox_group`, `field_types.currency`, `field_types.date`, `field_types.decimal`, `field_types.declaration`, `field_types.heading`, `field_types.integer`, `field_types.long_text`, `field_types.month`, `field_types.multi_choice`, `field_types.percent`, `field_types.rating`, `field_types.single_choice`, `field_types.static_text`, `field_types.text`, `field_types.yes_no`
- **fill** (14): `fill.complete_label`, `fill.complete_pct`, `fill.jump_to`, `fill.next_named`, `fill.section_of`, `fill.step_preview`, `fill.step_sign_off`, `fill.step_titled_of`, `fill.suggest_button`, `fill.suggest_done`, `fill.suggest_hint`, `fill.suggest_more`, `fill.suggest_none`, `fill.suggest_offline`
- **forms** (11): `forms.auto_sender_preview`, `forms.err_integer`, `forms.err_max`, `forms.err_min`, `forms.err_month`, `forms.err_number`, `forms.err_option`, `forms.err_rating`, `forms.err_zero`, `forms.not_confirmed`, `forms.row_card`
- **paper** (27): `paper.by`, `paper.confirmed`, `paper.date`, `paper.draft`, `paper.edited`, `paper.edited_badge`, `paper.fit`, `paper.name`, `paper.not_ticked`, `paper.page_n`, `paper.period`, `paper.preparing`, `paper.print`, `paper.qr_label`, `paper.received`, `paper.reference`, `paper.submitted`, `paper.ticked`, `paper.verify_at`, `paper.version`, `paper.view_details`, `paper.view_paper`, `paper.view_switch`, `paper.warnings`, `paper.zoom`, `paper.zoom_in`, `paper.zoom_out`
- **reports** (1): `reports.received_by`
- **verify** (11): `verify.back_home`, `verify.not_available`, `verify.not_available_title`, `verify.not_latest`, `verify.open_report`, `verify.period`, `verify.reference`, `verify.sent`, `verify.subject`, `verify.verified_copy`, `verify.version`
