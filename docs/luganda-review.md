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

## Form labels awaiting translation: Youth Ministries quarterly, item 4 (D87, 27 Dec 2026)

`youth_q` gained these English labels. Form labels are not in `lg.json`: they are translated in the app's Translations screen (the L11 overlay) or as `lg` in the definition. Until then the form shows the English.

- Section titles: "Investitures and Inductions held including the number" (item 4, the paper's own wording) and "Persons invested and inducted, by club".
- Rows: "Investiture services held" (4a), "Induction services held" (4b), "Master Guide and Senior Youth Leader". Adventurer, Pathfinder and Ambassador are the labels of item 3.
- Columns: "Invested", "Inducted".
- Instructions (the D87 counting rule): "Count the investiture and induction services held in the district this quarter." and "Count the district's own young people, including those invested or inducted at a conference or union event (for example a Master Guide investiture at camp meeting). The conference totals then add up without counting anyone twice."
- Check messages (warnings): the six messages of `yq-4-invested-no-service`, `yq-4-inducted-no-service`, `yq-4-adventurer-members`, `yq-4-pathfinder-members`, `yq-4-ambassador-members` and `yq-4-mg-syl-leaders`.

## Phase 5 strings awaiting translation (English placeholders in `lg.json`, 27 Dec 2026)

Phase 5 (the form builder) added 598 keys to `en.json`; 597 of them sit in `lg.json` as the English text, so the parity test passes. They are:
- `builder.*`, 582 keys: the builder, the requests, the owner's review, the Home tab, import and export, the audit drawer, the issue messages (including `builder.issue.giving_marker_removed` and `builder.err.*`).
- The other 15: `common.remove`, `paper.sample`, `fill.new_mark`, `fill.version_moved`, `fill.version_moved_hint`, `fill.version_moved_none`, `layouts.fields`, `layouts.narrative`, `layouts.two_column_items`, `layouts.table`, `layouts.matrix`, `layouts.church_table`, `layouts.repeating_table`, `layouts.blocks`, `layouts.sign_off`.

Run `python` over `app/src/i18n/en.json` and `lg.json` for the full list: a key is waiting while its `lg` value equals its English value.

## Phase 6 strings awaiting translation (English placeholders in `lg.json`, 27 Dec 2026)

Phase 6 (the pastor, associate, zone leader and station director screens) added 190 keys to `en.json`. All of them sit in `lg.json` as the English text, so the parity test passes. They are, by area:
- **admin** (6): `admin.members_count_one`, `admin.members_count_other`, `admin.reminders_sent_one`, `admin.reminders_sent_other`, `admin.stat_backup_days_one`, `admin.stat_backup_days_other`
- **builder** (6): `builder.issues_errors_one`, `builder.issues_errors_other`, `builder.issues_warnings_one`, `builder.issues_warnings_other`, `builder.report_checks_one`, `builder.report_checks_other`
- **dashboard** (51): `dashboard.all_departments`, `dashboard.delta_previous`, `dashboard.gain_adjustments`, `dashboard.gain_baptism`, `dashboard.gain_letters_in`, `dashboard.gain_profession_of_faith`, `dashboard.growth_from_to`, `dashboard.growth_gains`, `dashboard.growth_losses`, `dashboard.growth_title`, `dashboard.kpi_baptisms`, `dashboard.kpi_membership`, `dashboard.kpi_tithe`, `dashboard.loss_adjustments`, `dashboard.loss_apostasy`, `dashboard.loss_deaths`, `dashboard.loss_letters_out`, `dashboard.loss_missing`, `dashboard.membership_district_title`, `dashboard.no_target`, `dashboard.not_due_yet`, `dashboard.per_member_average`, `dashboard.per_member_average_line`, `dashboard.per_member_hint`, `dashboard.per_member_no_figure`, `dashboard.per_member_title`, `dashboard.quarterly_figure`, `dashboard.range_month`, `dashboard.range_quarter`, `dashboard.range_title`, `dashboard.range_ytd`, `dashboard.reminders_count`, `dashboard.reminders_done`, `dashboard.reminders_title`, `dashboard.sent_on_label`, `dashboard.sent_title`, `dashboard.station`, `dashboard.target_label`, `dashboard.tithe_district_title`, `dashboard.tithe_district_title_nocur`, `dashboard.tithe_district_title_plain`, `dashboard.tithe_district_title_plain_nocur`, `dashboard.trend_4q`, `dashboard.trend_8q`, `dashboard.trend_mb_title_q`, `dashboard.trend_range_title`, `dashboard.unit_millions`, `dashboard.window`, `dashboard.zone_not_due`, `dashboard.zone_sent`, `dashboard.zone_status_title`
- **fill** (20): `fill.all_sections_complete_one`, `fill.all_sections_complete_other`, `fill.conflict_marked_na`, `fill.conflict_masked`, `fill.conflict_mine_na`, `fill.conflict_mine_typed`, `fill.conflict_typed`, `fill.edited_by`, `fill.filled_by`, `fill.first_sent_by`, `fill.hide_key_figures`, `fill.mark_dropped_value`, `fill.missing_count_one`, `fill.missing_count_other`, `fill.n_sections_one`, `fill.n_sections_other`, `fill.offline_pending_one`, `fill.offline_pending_other`, `fill.sent_by`, `fill.show_key_figures`
- **forms** (37): `forms.all_churches`, `forms.all_sent`, `forms.church_status_filled`, `forms.church_status_needs_correction`, `forms.church_status_not_started`, `forms.church_status_started`, `forms.churches_filled_one`, `forms.churches_filled_other`, `forms.days_left_one`, `forms.days_left_other`, `forms.days_overdue`, `forms.days_overdue_one`, `forms.days_overdue_other`, `forms.due_today`, `forms.empty_filter`, `forms.entry_church`, `forms.entry_district`, `forms.entry_mode_hint`, `forms.n_forms_one`, `forms.n_forms_other`, `forms.officers_card`, `forms.ordinal_0`, `forms.ordinal_1`, `forms.ordinal_2`, `forms.ordinal_3`, `forms.ordinal_4`, `forms.ordinal_n`, `forms.printed_rows_one`, `forms.printed_rows_other`, `forms.quarter_end`, `forms.quarter_end_pending`, `forms.reminder_after_one`, `forms.reminder_after_other`, `forms.reminder_before_one`, `forms.reminder_before_other`, `forms.send_opens_on`, `forms.to_send`
- **nav** (1): `nav.sign_off`
- **reports** (52): `reports.ask_already`, `reports.ask_reason_placeholder`, `reports.ask_to_edit`, `reports.ask_to_edit_hint`, `reports.ask_to_edit_title`, `reports.district_subtitle`, `reports.edit`, `reports.edit_answered_to_na`, `reports.edit_asked_on`, `reports.edit_blocking`, `reports.edit_conflict`, `reports.edit_conflict_recheck`, `reports.edit_conflict_recheck_by`, `reports.edit_derived`, `reports.edit_failed`, `reports.edit_forbidden`, `reports.edit_hidden_blocked_one`, `reports.edit_hidden_blocked_other`, `reports.edit_missing`, `reports.edit_na_to_answered`, `reports.edit_needs_connection`, `reports.edit_no_changes`, `reports.edit_open`, `reports.edit_review_title`, `reports.edit_saved`, `reports.edit_time_left`, `reports.edit_total`, `reports.edit_warnings_unacknowledged`, `reports.edit_window_closed`, `reports.editing_sent`, `reports.editing_sent_hint`, `reports.field_changes`, `reports.fix_and_resend`, `reports.left_days_hours`, `reports.left_hours_minutes`, `reports.left_minutes`, `reports.month_empty`, `reports.n_field_changes_one`, `reports.n_field_changes_other`, `reports.n_reports`, `reports.n_reports_one`, `reports.n_reports_other`, `reports.of_districts_one`, `reports.of_districts_other`, `reports.pill_not_due`, `reports.read_only`, `reports.returned_note`, `reports.review_changes`, `reports.save_changes`, `reports.send_request`, `reports.summary_total_one`, `reports.summary_total_other`
- **signoff** (13): `signoff.confirm`, `signoff.confirm_ask_body`, `signoff.confirm_ask_title`, `signoff.confirm_ask_yes`, `signoff.confirm_hint`, `signoff.confirm_title`, `signoff.confirmed_done`, `signoff.empty_hint`, `signoff.empty_title`, `signoff.review`, `signoff.subtitle`, `signoff.title`, `signoff.treasurer_confirmed`
- **structure** (2): `structure.children_move_one`, `structure.children_move_other`
- **treasury** (2): `treasury.givers.count_one`, `treasury.givers.count_other`

The API side added one message, `cuc.hidden_problems` in `api/lang/en/cuc.php` (L196). `api/lang/lg/` does not exist yet, so it shows in English (D43).

Run `python` over `app/src/i18n/en.json` and `lg.json` for the full list: a key is waiting while its `lg` value equals its English value.

## Phase 7 strings awaiting translation (English placeholders in `lg.json`, 28 Dec 2026)

Phase 7 added 111 keys to `en.json`. It covers the departmental screens, Union reports, announcements, offline and the shared phone, the reporting start date and the builder's name check. All 111 keys sit in `lg.json` as the English text, so the parity test passes. By area:
- **announcements** (41): `announcements.action_delete`, `announcements.action_edit`, `announcements.action_hide`, `announcements.action_publish`, `announcements.action_unhide`, `announcements.add_attachment`, `announcements.attachment`, `announcements.attachment_hint`, `announcements.attachment_hint_phone`, `announcements.audience`, `announcements.audience_departmentals`, `announcements.audience_everyone`, `announcements.audience_legacy`, `announcements.audience_locked`, `announcements.audience_officers`, `announcements.audience_pastors`, `announcements.by`, `announcements.delete_body`, `announcements.delete_title`, `announcements.description_reader`, `announcements.description_sender`, `announcements.draft_done`, `announcements.edit_title`, `announcements.edited`, `announcements.err.already_published`, `announcements.err.announcement_hidden`, `announcements.err.audience_locked`, `announcements.err.file_too_large`, `announcements.err.invalid_file`, `announcements.gone`, `announcements.load_more`, `announcements.open_attachment`, `announcements.published_done`, `announcements.remove_attachment`, `announcements.replace_attachment`, `announcements.save_draft`, `announcements.sent_empty`, `announcements.state_draft`, `announcements.state_hidden`, `announcements.state_published`, `announcements.unread`
- **auth** (7): `auth.account_closed`, `auth.no_connection`, `auth.server_unavailable`, `auth.sign_out_unsent_one`, `auth.sign_out_unsent_other`, `auth.sign_out_unsent_title`, `auth.unsent_waiting`
- **builder** (6): `builder.err.display_name_taken`, `builder.home.denominator`, `builder.home.err.missing_denominator`, `builder.home.kinds.ratio`, `builder.home.numerator`, `builder.io.warn.display_name_taken`
- **dashboard** (7): `dashboard.no_forms_department`, `dashboard.ratio_of`, `dashboard.ratio_points_one`, `dashboard.ratio_points_other`, `dashboard.reminders_see_all_one`, `dashboard.reminders_see_all_other`, `dashboard.scope_my_department`
- **fill** (16): `fill.not_on_device`, `fill.preview_offline`, `fill.unsent_already_there`, `fill.unsent_current`, `fill.unsent_discard`, `fill.unsent_discard_confirm_one`, `fill.unsent_discard_confirm_other`, `fill.unsent_discard_title`, `fill.unsent_explain`, `fill.unsent_mine`, `fill.unsent_no_access`, `fill.unsent_request_note`, `fill.unsent_request_reason`, `fill.unsent_review`, `fill.unsent_rows_one`, `fill.unsent_rows_other`
- **forms** (4): `forms.needs_attention`, `forms.not_sent`, `forms.report_n`, `forms.waiting_to_send`
- **nav** (1): `nav.union_reports`
- **reports** (24): `reports.compiled_forbidden`, `reports.compiled_from_one`, `reports.compiled_from_other`, `reports.department_description`, `reports.download_pdf_full`, `reports.download_xlsx_full`, `reports.entry_late`, `reports.entry_not_due`, `reports.entry_not_submitted`, `reports.entry_returned`, `reports.entry_sent`, `reports.filter_span`, `reports.latest_empty`, `reports.latest_title`, `reports.no_forms_department`, `reports.not_compilable`, `reports.request_form`, `reports.span_quarter`, `reports.span_year`, `reports.truncated`, `reports.union_description`, `reports.whole_conference`, `reports.zone_summary`, `reports.zone_summary_description`
- **settings** (3): `settings.date_set`, `settings.items.reporting_starts_on.help`, `settings.items.reporting_starts_on.label`
- **states** (2): `states.page_not_stored`, `states.server_banner`

Ten keys were removed with the screens they served: `announcements.description`, `admin.audience_all`, `admin.audience_pastors`, `admin.audience_zones`, `admin.published_done`, `admin.published_on`, `settings.groups.exports`, `settings.intro.exports`, `settings.items.exports_assembled_forms.label`, `settings.items.exports_assembled_forms.help`.

The API side added 14 messages in `api/lang/en/cuc.php`. They are the errors `cuc.errors.not_compilable`, `cuc.errors.report_sent`, `cuc.errors.audience_locked`, `cuc.errors.already_published`, `cuc.errors.announcement_hidden` and `cuc.errors.display_name_taken`, and the compiled report's own words `cuc.compile.heading` ("Compiled from N of M district reports"), `cuc.compile.text_note`, `cuc.compile.districts_sheet`, `cuc.compile.status`, `cuc.compile.status_sent`, `cuc.compile.status_not_submitted`, `cuc.compile.zone_total` and `cuc.compile.conference_total`. `api/lang/lg/` does not exist yet, so they show in English (D43). The compiled report's words print on the paper and the Excel, so they matter most.

## Phase 8 strings awaiting translation (English placeholders in `lg.json`, 28 Dec 2026)

Phase 8 added 45 keys to `en.json`, for the officer Home, My Reports for officers (routed cards, the roster, waive), the Churches district page and Staff. All 45 keys sit in `lg.json` as the English text, so the parity test passes. By area:
- **churches_page** (10): `churches_page.all_districts`, `churches_page.choose_district`, `churches_page.choose_district_first`, `churches_page.district_name`, `churches_page.edit_district`, `churches_page.heading_pastor`, `churches_page.no_district_pastor`, `churches_page.no_type`, `churches_page.officer_description`, `churches_page.other_pastors`
- **dashboard** (9): `dashboard.not_for_one_church`, `dashboard.place_church`, `dashboard.place_conference`, `dashboard.place_district`, `dashboard.place_zone`, `dashboard.target_progress`, `dashboard.target_progress_quarter`, `dashboard.unit_millions_value`, `dashboard.waived_count`
- **reports** (21): `reports.count_expected`, `reports.count_late`, `reports.count_not_due`, `reports.count_not_submitted`, `reports.count_returned`, `reports.count_sent`, `reports.count_waived`, `reports.entry_waived`, `reports.export_late_hidden`, `reports.my_office`, `reports.no_period_yet`, `reports.officer_description`, `reports.own_not_ready`, `reports.routed_none`, `reports.sections_only`, `reports.waive`, `reports.waive_hint`, `reports.waive_reason`, `reports.waive_reason_line`, `reports.waive_title`, `reports.waive_undo`
- **staff** (4): `staff.all_roles`, `staff.empty_filtered`, `staff.load_more`, `staff.shown`
- **states** (1): `states.screen_failed`

Two keys were removed with the officers' grouping by department: `reports.conference_office` (it had a Luganda text) and `reports.group_department`.

The API side added 7 messages in `api/lang/en/cuc.php`:
- `cuc.errors.late_not_exportable`
- `cuc.errors.already_waived`
- `cuc.errors.district_outside_scope`
- `cuc.errors.report_outside_scope`
- `cuc.errors.roster_needs_unit`
- `cuc.errors.own_district_register`
- `cuc.errors.range_year_anchor`

`api/lang/lg/` does not exist yet, so they show in English (D43).

## Phase 9 strings awaiting translation (English placeholders in `lg.json`, 29 Dec 2026)

Phase 9 added 968 keys to `en.json`, for the IT admin console. All of them are in `lg.json` with their English text, so the parity test passes.

To find them, look for the keys in these areas whose `lg.json` text is the same as their `en.json` text.

**Translate these first.** They are on screens that pastors, treasurers and officers see:
- **auth** (4). Covers the suspended account and the sign-out notices: `auth.account_suspended`, `auth.account_suspended_until`, `auth.session_ended`, `auth.signed_out_idle`.
- **second_step** (78). Covers the second sign-in step, setting up an authenticator app, recovery codes and the email code.
- **devices** (13). Covers signed-in devices and signing them out.
- **privacy** (4). Covers the public privacy page.
- **deletion** (24). Covers "Ask to delete my account" and the IT admin's queue for those requests.
- **access** (76). Covers the Access requests page, where the people who receive a report approve, refuse or revoke the IT admin's request to see it.
- **account_changes** (10). Covers the officers' feed "Account changes by the IT admin".

**Then these.** Only the IT admin and the system owners see them:
- **accounts** (97)
- **admin** (4)
- **audit** (154)
- **backups** (30)
- **console** (77)
- **currencies** (11)
- **departments** (26)
- **edit_requests** (25)
- **postings** (38)
- **reporting** (62)
- **security** (77)
- **settings** (29)
- **support** (37)
- **system_status** (53)
- **confirmations** (21): the officer's card for confirming or declining an assistant's seat or a delegation (L265.2). Only officers see it.
- **admin** (6 more), **account_changes** (4 more) and **builder** (3 more): the waiting, declined and lapsed seats, the feed's new changes and "Confirmed by", and the publish dialog's approval step.

Three existing keys changed their English text: `auth.position_treasurer_hint`, `auth.position_assistant_treasurer_hint` (they no longer point to a part of the form that has moved) and `backups.empty_hint`. None of them had a Luganda text.

75 keys were removed with the screens they served: the old admin dashboard's attention items and shortcut chips, the menu items Admin, Approvals and Backups (now inside the console), and the settings `backups.retention` and `session.idle_timeout_minutes`. Two of them had a Luganda text: `auth.claim_station_director` and `auth.claim_zone_leader`. Registration now picks the role from a fixed list.

The API side added 133 messages: 132 in `api/lang/en/cuc.php` and 1 in `api/lang/en/validation.php`. None were removed or changed. `api/lang/lg/` does not exist yet, so they show in English (D43).

**Translate these first.** Everyone with an account receives them:
- **Sign-in and account errors** (`cuc.errors`, 12): `account_suspended`, `account_suspended_until`, `second_step_enrolment_required`, `second_step_required`, `second_step_challenge_expired`, `second_step_code_invalid`, `second_step_method_unavailable`, `second_step_locked`, `second_step_no_pending`, `second_step_not_enabled`, `mail_unavailable`, `deletion_request_pending`.
- **Security emails** (`cuc.mail`, 23): `security.*` (3), `security_new_device.*` (2), `security_second_step_changed.*` (2), `sign_in_code.*` (4), `account_changed_by_admin.*` (2), `email_changed.*` (3), `account_deletion_closed.*` (3), `account_deletion_refused.*` (3) and `account_deletion_note`.
- **In-app notices** (`cuc.notifications`, 12): `security_new_device`, `security_second_step_changed`, `account_changed_by_admin`, `edit_grant_ended`, `account_deletion_decided` and `registration_approved_in_district` (to the district's pastors, L265.8), each with a `title` and a `body`.
- **Words put into those messages** (28): `cuc.security.client.*` (web, ios, android), `cuc.security.second_step_change.*` (4), `cuc.accounts.change.*` (10, with `registration_approved`), `cuc.accounts.role.*` (district_pastor, associate_pastor), `cuc.accounts.in_church`, `cuc.confirmation.kind.*` (assistant_seat, delegation) and `cuc.support.category.*` (6), the categories of a support issue.
- **The password rule** (1): `validation.cuc_password_breached`.

**Then these.** Only officers, the IT admin and the system owners see them:
- **Confirmations and edit requests** (`cuc.notifications`, 10): `delegation_requested` and `assistant_seat_requested` (to the officer named), `confirmation_declined` and `confirmation_lapsed` (to the IT admin), and `edit_request_made` (to the holders of `edit_requests.decide`).
- **The IT admin's errors** (`cuc.errors`, 28): `self_action`, `grant_not_live`, `department_in_use`, `office_not_retirable`, `default_currency_required`, `target_field_unknown`, `target_scope_mismatch`, `target_scope_unknown`, `currency_unknown`, `target_exists`, `no_email`, `mail_failed`, `resolution_required`, `policy_approval_required`, `report_not_sent`, `invalid_status`, `privileged_account`, `not_privileged`, `last_system_owner`, `email_taken`, `target_required`, `ambiguous_target`, `office_not_found`, `backup_running`, `backup_not_encrypted`, `backup_key_missing`, `encryption_unavailable`, `backup_failed`. Seven of them (`not_privileged` to `office_not_found`) appear only at the server's console (`users:privileged`).
- **The owners' emails** (`cuc.mail`, 15): `backup_failed.*` (4), `mail_test.*` (3), `support_escalated.*` (4) and `account_deletion_requested.*` (4).
- **The owners' in-app notices** (`cuc.notifications`, 4): `account_deletion_requested` and `backup_failed`.

## Phase 10 strings awaiting translation (English placeholders in `lg.json`, 29 Dec 2026)

Phase 10 added 41 keys to `en.json`. All of them are in `lg.json` with their English text, so the parity test passes. To find them, look for the keys in these areas whose `lg.json` text is the same as their `en.json` text.

**Translate these first.** Everyone with the app may see them:
- **app_lock** (13): the app lock on a phone, the screen-lock warning, and the two sign-out notices.
- **maintenance** (5): the maintenance screen.
- **app_update** (6): the "update the app" screen.
- **new_release** (2): the web banner "A new version is ready", with Reload.
- **common.request_reference** (1): the "Reference" shown under an error message, for the user to quote.

**Then these:**
- **account_changes** (3): the officers' feed lists a system owner's changes (`by_owner`, `by_console`, `change.reactivated`). Two existing keys changed their English text: `account_changes.title` (now "Account changes") and `account_changes.hint`. Neither had a Luganda text.
- **settings** (10) and **audit.actions** (1): only the IT admin sees them.

The API side added 34 messages in `api/lang/en/cuc.php`. None were removed or changed. `api/lang/lg/` does not exist yet, so they show in English (D43). The owner portal's own texts (`api/lang/en/owner.php`) are English only: only the system owners read them (L266).

**Translate these first.** Everyone with an account may receive them:
- **The maintenance and update answers** (`cuc.errors`, 2): `maintenance` (shown when the owners have written no message of their own) and `update_required`.

**Then these.** Only the IT admins and the system owners see them:
- **The IT admins' in-app notices** (`cuc.notifications`, 4): `maintenance_started` and `maintenance_ended`, each with a `title` and a `body`, and the word put into the first, `cuc.maintenance.no_end` (1).
- **The alert emails** (`cuc.mail`, 10): `error_spike.*` (5), `disk_nearly_full.*` (4) and `it_admin_action` (1).
- **The system owners' emails** (`cuc.mail`, 17): `account_changed_by_owner.*` (11) and `security_reset_pair.*` (6).

## Phase 11 strings awaiting translation (English placeholders in `lg.json`, 29 Dec 2026)

Phase 11 added 349 keys to `en.json`, for the church treasury: the weekly report, givers, sign-off, the Executive Treasurer's workspace and the church auditors. All of them are in `lg.json` with their English text, so the parity test passes.

To find them, look for the keys in these areas whose `lg.json` text is the same as their `en.json` text.

**Translate these first.** Church treasurers and district pastors see them every week (155):
- **The treasurer's screens:**
  - `p11.home` (18), `p11.weekly` (6), `p11.book` (7), `p11.sections` (4), `p11.send` (1), `p11.status` (5) and `p11.kind` (3): the week, the cash book and its states;
  - `p11.slip` (11): the deposit slip, with `p11.slip.photo`;
  - `p11.givers` (25) and `p11.merge` (16): givers, the "new giver" step and merging two names, with `p11.merge.already_waiting`;
  - `p11.history` (4) and `p11.common` (9), with `p11.common.whole_report`;
  - `p11.funds` (11): proposing a local fund;
  - `p11.refused` (4): what a refusal means (a closed assignment, open weeks, an audited period).
- **The district pastor's screens:**
  - `p11.approvals` (15): "Treasurer approvals";
  - `p11.rollup` (5): figures filled from the weekly reports;
  - `forms.church_status_from_weekly` and `forms.weeks_confirmed` (2): the "Church by church" chip.
- **The menu:** `nav` (9): This Sabbath, Declaration, Givers, History, Treasurer approvals, Treasury, Findings, Auditors and Targets.

**Then these.** Only the Executive Treasurer's office, the auditors, the officers and the IT admin see them (194):
- `p11.workspace` (24), `p11.receipt` (9), `p11.exceptions` (9), `p11.register` (5) and `p11.analysis` (3): the workspace, Official Use receipts, the exceptions list, the register (#19) and the analysis (#20);
- `p11.columns` (36): the workspace's table headings;
- `p11.findings` (26), `p11.audit` (25) and `p11.auditors` (18): the auditors' findings, the "Audited" mark and auditor assignments;
- `p11.targets` (12): the officers' targets;
- `settings` (27): the treasury settings and the fund list, for the IT admin.

Three existing keys changed their English text: `settings.items.money_fund_columns.label`, `settings.fund_columns_note` and `treasury.declaration.note2`. None of them had a Luganda text.

Seven keys were removed with the phase 3 sample screens that the live treasury replaced: `treasury.book.sign_district_treasurer`, `treasury.book.sign_auditor`, `treasury.declaration.team_stewardship`, `team_elder`, `team_participants`, `team_member` and `note1`. None of them had a Luganda text.

The API side added 139 messages, all in `api/lang/en/cuc.php`. None were removed or changed. `api/lang/lg/` does not exist yet, so they show in English (D43).

**Translate these first.** Treasurers and district pastors receive them:
- **Errors** (`cuc.errors`, 27). For example `deposit_slip_required`, `similar_givers`, `giver_merged`, `merge_pending`, `period_audited`, `findings_open`, `weeks_open`, `assignment_closed`, `correction_stale` and `rollup_locked`.
- **In-app notices** (`cuc.notifications`, 24): `giver_merge_proposed`, `giver_merge_decided`, `giver_rights_request`, `giver_rights_request_closed`, `local_fund_proposed`, `local_fund_decided`, `finding_raised`, `finding_answered`, `finding_closed`, `period_audited`, `auditor_assignment_waiting` and `auditor_assigned`, each with a `title` and a `body`.
- **Words on the printed weekly report** (`cuc.print`, 6): `loose_cash`, `gender`, `received_by`, `receipt_no`, `audited`, `deposit_slip_missing`.

**Then these.** The Executive Treasurer's office, the auditors and the officers see them:
- **The treasury documents** (`cuc.treasury`, 80): titles, headings and lines of the register, the analysis, the statements, the audit report and a giver's rights export, and the exceptions' and findings' words.
  - The register and the analysis print in English, as their papers do (L315.6). Translate these only if the owner wants Luganda copies.
- **Words put into other messages** (2): `cuc.accounts.change.auditor_assigned` and `cuc.confirmation.kind.auditor_assignment`.

**Added after that count (30 Dec 2026).** Sixteen more app keys, each in `lg.json` with its English text.

**Translate first** (treasurers and district pastors see them, and the conflict words appear on every form):
- `forms.period_audited`: the "Period audited" mark on My Forms;
- `forms.err_date`: a half-typed date;
- the conflict dialog and banner (L335 to L337): `fill.conflict_row_removed`, `fill.conflict_restore_row`, `fill.conflict_leave_removed`, `fill.conflicts_waiting`, `fill.conflicts_choose`, `fill.waiting_choice` and `fill.finish_field`;
- `p11.refused.open_waiting` and `p11.refused.period_audited_unnamed`.

**Then:**
- `audit.offline_store`: the audit log's "Stored for offline";
- `p11.findings.removed_row`;
- `p11.auditors.cancel`, `p11.auditors.status_cancelled` and `p11.auditors.dates_cancelled`.

Two keys changed their English text: `p11.refused.weeks_open_one` and `p11.refused.weeks_open_other`. They now say a week must be final before the period can be marked audited. Neither had a Luganda text.

Phase 11 now has 365 app keys: 166 to translate first and 199 then.

The API added 3 messages in `api/lang/en/cuc.php`, for a correction whose row was removed (L336.8, L336.9):
- `cuc.errors.finding_row_removed`;
- `cuc.treasury.outcome_row_removed`;
- `cuc.treasury.row_removed`.

That makes 142 in all: errors 28, notifications 24, print 6, treasury 82 and other 2.

## Final finish strings awaiting translation (English placeholders in `lg.json`, 30 Dec 2026)

The owner's answers of 30 December (D97 to D103), built in the final finish (`docs/final/DESIGN.md`, L342 to L347).

**Translate first** (treasurers, auditors and the Executive Treasurer see them):
- the Audited mark's states and actions: `p11.audit.status_awaiting`, `p11.audit.status_approved`, `p11.audit.status_returned`, `p11.audit.approved_by`, `p11.audit.returned_by`, `p11.audit.reason`, `p11.audit.approve`, `p11.audit.return`, `p11.audit.return_reason`, `p11.audit.not_pending`, `p11.audit.awaiting_hint`, `p11.audit.none_awaiting`;
- the marks page and the Home card: `p11.audit.marks_title`, `p11.audit.card_one`, `p11.audit.card_other`, `p11.workspace.audit_marks`;
- attaching a file from a phone: `common.attach_file_title`, `common.choose_pdf`.

**Then:**
- the menu of a system owner who reads reports: `nav.dashboard`, `nav.register`, `nav.analysis`, `reports.reader_description`;
- the developer gallery's sample declaration (developers only): `treasury.declaration.totals_title`.

**English changed** (a Luganda text, if any, needs a new look):
- `p11.audit.mark_warning`: it no longer says the mark cannot be removed, since the Executive Treasurer may return it;
- `forms.attach_hint`, `forms.photo_attached` and `fill.attach_stamped`: a photo or a PDF;
- `treasury.declaration.difference_ok`, `difference_short` and `difference_over` (gallery only).

**Removed:** `common.attach_photo_title`, `announcements.attachment_hint_phone` and `treasury.declaration.counted`.

**The API added these messages:**
- in `api/lang/en/cuc.php`:
  - the three notices `period_audit_awaiting`, `period_audit_approved` and `period_audit_returned` (title and body each);
  - `cuc.errors.church_outside_scope`;
  - the register's heading `cuc.treasury.register_church` ("CHURCH/COMPANY": the paper's own word; keep it as printed unless the conference prints its register in Luganda);
- in `api/lang/en/owner.php`: the retention page's `keep`, `kept_effect` and `confirm_kept`. Owners read the portal in English, so these are the last to translate.

**The giver notice placeholder** (`privacy.giver_notice`) changed its English (D101): it now says nothing is removed, and that the system's owners see the giving. It is still a placeholder for the conference's approved text. Translate the approved text when it comes, not the placeholder.
