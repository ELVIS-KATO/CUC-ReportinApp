<?php

/*
 * Every user-facing server message. The app has its own en.json/lg.json for screen text; these are
 * the messages the API returns. Luganda lives in lang/lg/cuc.php (falls back to English per key).
 */
return [
    'errors' => [
        'forbidden' => 'You do not have permission to do this.',
        'not_found' => 'Not found.',
        'not_available' => 'This report is not available to you.',
        'unauthenticated' => 'Please sign in to continue.',
        'session_expired' => 'You were signed out after a period of inactivity. Please sign in again.',
        'validation_failed' => 'Some details are not valid.',
        // Phase 7 (L197, L200).
        'not_compilable' => 'Reports filled per church are not compiled.',
        // L209.6: PUT on a sent report; its changes go through an edit.
        'report_sent' => 'This report has been sent. Change it through an edit.',
        'audience_locked' => 'The audience of a published announcement cannot change. Delete it and send a new one.',
        'already_published' => 'This announcement is already published.',
        'announcement_hidden' => 'This announcement is hidden. Unhide it before publishing.',
        'invalid_credentials' => 'The email, phone number or password is not correct.',
        'too_many_attempts' => 'Too many failed attempts. Please wait :minutes minute(s) and try again.',
        'account_rejected' => 'Your registration was not approved. Please contact the Conference office.',
        'account_deactivated' => 'This account has been deactivated. Please contact the Conference office.',
        'account_suspended' => 'This account is suspended. Please contact the Conference office.',
        'account_suspended_until' => 'This account is suspended until the end of :until. Please contact the Conference office.',
        'self_action' => 'You cannot do this to your own account.',
        'grant_not_live' => 'This edit grant is no longer open.',
        // Phase 9 part 6 (L248, L249, L254.2).
        'department_in_use' => 'This department still has members or forms. Move them first.',
        'office_not_retirable' => 'An office cannot be retired.',
        'default_currency_required' => 'One currency must be the default. Make another currency the default instead.',
        'target_field_unknown' => 'That form has no target column of that name.',
        'target_scope_mismatch' => 'A target of a church table column is set for one church.',
        'target_scope_unknown' => 'That place is not in the conference.',
        'currency_unknown' => 'That is not an active currency of the conference.',
        'target_exists' => 'A target for this form, field, place and period exists already.',
        'deletion_request_pending' => 'You have already asked to close your account.',
        // Phase 9 part 7 (L252.2, L253).
        'no_email' => 'Your account has no email address to send the test to.',
        'mail_failed' => 'The test email could not be sent. Check the mail settings of the server.',
        'resolution_required' => 'Write what was done before marking the issue resolved.',
        // L265 (after the API review).
        'policy_approval_required' => 'This version changes the due date. Say who approved the change, the minute or letter, and the day.',
        'report_not_sent' => 'This report has not been sent yet. An intervention is asked for on a sent report only.',
        'account_exists' => 'An account with this email address or phone number already exists.',
        'invalid_phone' => 'Enter a valid phone number.',
        'district_not_in_zone' => 'That district does not belong to the zone you chose.',
        'district_pastor_taken' => 'This district already has an active District Pastor.',
        'zone_leader_taken' => 'This zone already has an active leader. End their leadership in Teams first.',
        'zone_leader_needs_district' => 'A zone leader is always a district pastor: choose the district they pastor within this zone.',
        'church_not_in_district' => 'That church does not belong to the district you chose.',
        'late_not_exportable' => 'Exports never show which reports were late. Choose Submitted, or another status, to export.',
        // L234.4.
        'already_waived' => 'This report has already been waived for that period.',
        // L234.5: messages that were written in the controllers.
        'district_outside_scope' => 'This district is outside your scope.',
        'church_outside_scope' => 'This church is outside your scope.',
        'report_outside_scope' => 'This report is outside your scope.',
        'roster_needs_unit' => 'Choose unit=mine, unit=received or a department.',
        'own_district_register' => 'You can only maintain the register of your own district.',
        // L234.8.
        'range_year_anchor' => 'A fiscal year is shown as a whole or so far: send it without a month or a period.',
        'already_decided' => 'This registration was already :status.',
        'no_claim' => 'This registration has no district claim to approve.',
        'own_registration' => 'You cannot decide on your own registration.',
        'no_conference_scope' => 'This action needs a conference.',
        'password_change_required' => 'You must change your temporary password before continuing.',
        'current_password_wrong' => 'Your current password is not correct.',
        'form_not_published' => 'This form is not published yet.',
        'not_a_zone_reporter' => 'You are not a zone leader or delegate for this form.',
        'no_active_posting' => 'You have no active district posting.',
        'already_submitted' => 'This report was already submitted.',
        'incomplete_submission' => 'Required fields are still blank: :fields',
        'check_failed' => 'A check on the form failed.',
        'warnings_unacknowledged' => 'A warning must be acknowledged before you submit: :warning',
        'not_submitted' => 'This report has not been submitted.',
        'church_name_taken' => 'A church with this name already exists in that district.',
        'too_many_requests' => 'Too many requests. Please wait a moment and try again.',
        'invalid_reset_token' => 'This password reset link is not valid or has expired. Please ask for a new one.',
        'already_sent' => 'This report was already sent by :name.',
        'someone' => 'someone else',
        'draft_conflict' => 'Someone else changed the same fields while you were editing. Choose which values to keep.',
        'edit_conflict' => 'This report was changed after you opened it. Reload it to see the latest figures, then make your edit again.',
        'hidden_problems' => 'This edit would raise problems in parts of the report you cannot see. Someone who can see those parts must make it.',
        'posting_warnings' => 'This posting breaks the usual pattern. Check the warnings and confirm to save it.',
        'send_gate_closed' => 'This report cannot be sent yet: :reason',
        'period_in_use' => 'A later period already has a report, so this calendar change cannot be applied.',
        // Phase 2B: structure (D29, L17-L22, L55-L66).
        'date_too_early' => 'That date is too early: a report already sent would change. The earliest date is :date.',
        'same_parent' => 'It is already there on that date.',
        'parent_retired' => 'That zone or district is retired on that date.',
        'item_retired' => 'This item is retired on that date. Restore it first.',
        'already_retired' => 'This item is already retired.',
        'not_retired' => 'This item is not retired.',
        'has_active_children' => 'Move or retire what it still contains first.',
        'type_retired' => 'That type is retired and cannot be chosen.',
        'type_key_taken' => 'A type with this key already exists (keys are never reused).',
        'zone_code_taken' => 'A zone with this code already exists.',
        'district_name_taken' => 'A district with this name already exists in that zone.',
        'structure_warnings' => 'This breaks the usual pattern. Check the warnings and confirm to save it.',
        'subject_retired' => 'This church, district or zone is not listed for that period, so no new report can be started for it.',
        'edit_window_closed' => 'The time to edit this report has ended. Ask to edit it instead.',
        'edit_request_pending' => 'A request to edit this report is already waiting for a decision.',
        'edit_request_not_needed' => 'This report can still be edited without a request.',
        'intervention_pending' => 'A request to open this report is already open.',
        'intervention_not_live' => 'This access is not approved or has ended.',
        'not_a_recipient' => 'Only the office or department that receives this report can do this.',
        'not_pending' => 'This request has already been decided.',
        'invalid_post_type' => 'Unknown kind of post.',
        'invalid_position' => 'That position does not fit this kind of post.',
        'posting_target_required' => 'Choose where this person is posted.',
        'invalid_policy_value' => 'That value is not valid for this rule.',
        'not_a_treasury_form' => 'Only treasury reports are confirmed.',
        'church_required' => 'Choose the church this report is for.',
        'it_admin_role_conflict' => 'An IT admin or system owner account cannot also hold a reporting role, an assistant seat or a delegation.',
        'posting_self' => 'You cannot change your own postings.',
        'assistant_self' => 'Choose someone other than yourself or the officer as the assistant.',
        'delegation_to_self' => 'You cannot grant a delegation to yourself.',
        'user_not_approved' => 'This account is not approved.',
        'requested_by_not_officer' => 'Name the officer who asked for this delegation.',
        'requested_by_not_active' => 'The officer who asked for this delegation must have an approved, active account.',
        'district_required' => 'Choose the district.',
        'unknown_form' => 'Unknown form.',
        'no_changes' => 'Nothing was changed.',
        'invalid_applies_from' => 'The date a version applies from must be a real date (YYYY-MM-DD), no earlier than the current period.',
        'temporary_password_expired' => 'This temporary password has expired. Ask the IT admin to set a new one, or use "Forgot password".',
        'password_unchanged' => 'Choose a new password that is different from the current one.',
        // Phase 5: the form builder, reviews and requests.
        'definition_invalid' => 'The form definition has problems.',
        'no_draft' => 'This form has no unpublished version.',
        'draft_in_review' => 'This version is waiting for the owner\'s approval. Withdraw it from review to change it.',
        'not_in_review' => 'This version is not waiting for approval.',
        'not_approved' => 'The owner has not approved this version yet.',
        'approval_stale' => 'The version changed after it was approved. It needs a new approval.',
        'version_immutable' => 'A published version is never changed or deleted.',
        'owner_request_required' => 'This needs a request from the form\'s owner.',
        'not_owner' => 'Only the department or office that owns this form can ask for this.',
        'key_taken' => 'A form with this key already exists (keys are never reused).',
        'display_name_taken' => 'Another form is already listed under this name. Choose a different display name.',
        'draft_exists' => 'This form already has an unpublished version.',
        'request_closed' => 'This request is closed.',
        'too_many_files' => 'A request takes at most 10 files.',
        'form_retired' => 'This form is retired for that period, so no new report can be started. A report already started can still be finished and sent.',
        'not_published' => 'This form has never been published.',
        'invalid_period' => 'Choose a period of the form\'s cycle that has not ended.',
        'file_too_large' => 'The file is larger than 1 MB.',
        'invalid_file' => 'This is not a form file (a JSON file exported from the form builder).',
        'unsupported_format' => 'This form file was written in a format this version does not read.',
        'checksum_mismatch' => 'The form file was changed after it was exported, so it is not imported.',
        'unknown_field' => 'This field is not a number field of the form.',
        'giving_not_allowed' => 'A field of members\' giving can never be shown on a Home.',
        'no_total_row' => 'This table column has no totals row, so it cannot be shown as one figure.',
        // Phase 9: the second step at sign-in and sessions (L238, L239, L240).
        'second_step_enrolment_required' => 'Set up the second sign-in step before you continue.',
        'second_step_required' => 'Your account must use the second sign-in step, so it cannot be turned off.',
        'second_step_challenge_expired' => 'This sign-in has expired. Enter your password again.',
        'second_step_code_invalid' => 'The code is not correct.',
        'second_step_method_unavailable' => 'This way of confirming your sign-in is not available.',
        'second_step_locked' => 'Too many wrong codes. Please wait :minutes minute(s) and try again.',
        'second_step_no_pending' => 'Start setting up the authenticator app again.',
        'second_step_not_enabled' => 'The second sign-in step is not turned on for this account.',
        'mail_unavailable' => 'The email could not be sent. Try again later, or use your authenticator app or a recovery code.',
        // Phase 9: encrypted backups (L242).
        'invalid_status' => 'This cannot be done in its present state (:status).',
        // Phase 9: account control (L241).
        'privileged_account' => 'Only a system owner can change the accounts of the officers, IT admins and system owners.',
        // users:privileged (L241.1), at the console only.
        'not_privileged' => 'This command manages the officers\', IT admins\' and system owners\' accounts only; manage this account in the app.',
        'last_system_owner' => 'This is the last system owner who can sign in; make or reactivate another one first.',
        'email_taken' => 'An account with this email already exists.',
        'target_required' => 'Name the account (its id or email).',
        'ambiguous_target' => 'More than one account matches; use the account id.',
        'office_not_found' => 'That office does not exist in this conference.',
        'backup_running' => 'A backup is already running. Wait for it to finish.',
        'backup_not_encrypted' => 'This backup was made before backups were encrypted, so it is not served. Use a newer backup.',
        'backup_key_missing' => 'Backups cannot run: the system owners\' backup key (BACKUP_PUBLIC_KEY) is not set or not valid.',
        'encryption_unavailable' => 'Backups cannot run: the server cannot encrypt them (the PHP sodium extension is missing).',
        'backup_failed' => 'The backup could not be made (:error_code). The system owners and IT admins have been told.',

        // ---- Phase 11 (the church treasury) ----
        'consent_required' => 'Confirm that the giver was told the notice and agreed.',
        'notice_outdated' => 'The notice has changed. Read the new notice to the giver first.',
        'similar_givers' => 'There are givers with a similar name. Check them before adding a new one.',
        'giver_merged' => 'This giver was merged into another one. Use the one kept.',
        'giver_anonymised' => 'This giver\'s name was removed under the retention rule.',
        'giver_not_in_church' => 'This giver is not on this church\'s list.',
        'merge_pending' => 'A merge of these two givers is already waiting for the pastor.',
        'merge_decided' => 'This merge was already decided.',
        'local_columns_full' => 'This church already has all its own local funds. Retire one first.',
        'local_fund_decided' => 'This local fund was already decided.',
        'deposit_slip_required' => 'Attach the deposit slip before confirming this report.',
        'finalised' => 'This report is final. Its deposit slips can no longer change.',
        'period_audited' => 'This period was audited by :name on :date. It can no longer change.',
        'findings_open' => 'Settle the findings of this period first: :count still open.',
        'weeks_open' => 'Every sent week of this period must be confirmed first: :count still waiting.',
        'assignment_closed' => 'This assignment was declined or has lapsed. Make a new assignment instead.',
        'finding_answered' => 'This finding was already answered.',
        'finding_not_answered' => 'The treasurer has not answered this finding yet.',
        'correction_stale' => 'The report has changed since this finding was raised. Raise a new finding.',
        'finding_row_removed' => 'The row this correction names is no longer in the report, so it was not applied. Raise a new finding on the row as it stands.',
        'assignment_overlaps' => 'This auditor is already assigned there for some of these dates.',
        'treasurer_seat_taken' => ':name already holds this seat at the church. End that posting first.',
        'rights_request_closed' => 'This request is already closed.',
        'not_an_auditor' => 'This account is not a church auditor.',
        'not_assigned' => 'You are not assigned to this church.',
        'no_receipt_entry' => 'This report has no Official Use block.',
        'retention_owner_only' => 'Only a system owner can confirm the retention period.',
        'rollup_locked' => 'This figure comes from the treasurer\'s weekly reports and cannot be typed.',
        // ---- Phase 10 (L274.3, L274.4).
        'maintenance' => 'We are updating the system. Please try again shortly.',
        'update_required' => 'Please update the app to continue.',
    ],

    'password_reset' => [
        'link_sent' => 'If an account with that email exists, a link to reset the password has been sent.',
        'done' => 'Your password has been reset. Please sign in with the new password.',
    ],

    'mail' => [
        'temporary_password' => [
            'subject' => 'Your :app password was changed',
            'greeting' => 'Hello :name,',
            'set' => 'The IT admin has set a temporary password on your :app account. They will tell you what it is.',
            'first_sign_in' => 'When you sign in with it, you will be asked to choose your own new password before you can continue.',
            'expires' => 'The temporary password stops working on :expires (:timezone time) if it has not been used.',
            'action' => 'Sign in',
            'not_expected' => 'If you did not expect this, contact the Conference office.',
        ],
        // Phase 9 (L238, L239.4): security notices by email. Never a code or a secret, except the
        // sign-in code itself.
        'security' => [
            'greeting' => 'Hello :name,',
            'not_you' => 'If this was not you, change your password and contact the IT admin at once.',
            'action' => 'Sign in',
        ],
        'security_new_device' => [
            'subject' => 'New sign-in to your :app account',
            'line' => 'Your account was signed in from :label (:client) on :at (:timezone time).',
        ],
        'security_second_step_changed' => [
            'subject' => 'Your :app sign-in security changed',
            'line' => ':what',
        ],
        'sign_in_code' => [
            'subject' => 'Your :app sign-in code',
            'code' => 'Your sign-in code is :code.',
            'expires' => 'It works once, until :expires (:timezone time).',
            'not_you' => 'If you are not signing in, someone else may know your password: change it and contact the IT admin.',
        ],
        'account_changed_by_admin' => [
            'subject' => 'Your :app account was changed by the IT admin',
            'line' => ':what',
        ],
        'backup_failed' => [
            'subject' => ':app: a database backup failed',
            'line' => 'The database backup could not be made. Error code: :error.',
            'next' => 'Open the console to run it again. If it keeps failing, check the backup key (BACKUP_PUBLIC_KEY), the PHP sodium extension and the free disk space.',
            'action' => 'Open the console',
        ],
        'email_changed' => [
            'subject' => 'The email of your :app account was changed',
            'line' => 'The email address of your :app account was changed by the IT admin. This address will no longer receive its messages.',
            'fallback_off' => 'For the next 72 hours, sign-in codes are not sent by email to the new address.',
        ],
        // Phase 9 part 6 (L254.2).
        'account_deletion_closed' => [
            'subject' => 'Your :app account was closed',
            'line' => 'Your :app account was closed, as you asked. You can no longer sign in with it.',
            'next' => 'The reports you sent stay on record under "Former user". If you did not ask for this, contact the Conference office.',
        ],
        'account_deletion_refused' => [
            'subject' => 'Your request to close your :app account',
            'line' => 'Your request to close your :app account was not carried out yet. Your account stays open.',
            'next' => 'Contact the IT admin if you have questions.',
        ],
        'account_deletion_note' => 'The IT admin wrote: :note',
        // Phase 9 part 7 (L252.2, L253). Never a setting, a host or a secret; an escalation names
        // only the issue's title and category.
        'mail_test' => [
            'subject' => ':app: test email',
            'line' => 'This is a test email sent from the system status page of :app.',
            'next' => 'If you can read it, the server sends email.',
        ],
        'support_escalated' => [
            'subject' => ':app: a support issue was escalated to the system owners',
            'line' => 'The IT admin escalated the support issue ":title" to you.',
            'category' => 'Category: :category.',
            'action' => 'Open the issue',
        ],
        'account_deletion_requested' => [
            'subject' => ':app: an officer or administrator asks to close their account',
            'line' => ':name asked to close their account.',
            'next' => 'Once their posts are handed over, close the request at the console (users:privileged close).',
            'action' => 'Open the console',
        ],
        // L283.14: the button of an alert that reaches the IT admins (no owner portal link).
        'it_admin_action' => 'Open the app',
        // ---- Phase 10 (L276.3, L276.4): route patterns, error codes and percentages only.
        'error_spike' => [
            'subject' => ':app: many server errors',
            'line' => ':count of the last :total requests (:pct %) failed with a server error in the last :minutes minutes.',
            'next' => 'Routes: :routes. Error codes: :codes. Open the owner portal\'s Requests and Logs pages to see them.',
            'next_it_admin' => 'Routes: :routes. Error codes: :codes. Tell the system owners if it goes on.',
            'action' => 'Open the owner portal',
        ],
        'disk_nearly_full' => [
            'subject' => ':app: the disk is nearly full',
            'line' => 'The :disk disk is :pct % full (the alert is set at :limit %).',
            'next' => 'Free some space or raise the hosting quota soon: backups and uploads fail when the disk is full.',
            'action' => 'Open the owner portal',
        ],
        // ---- L283.3: a system owner's change to an account that reads reports, told to the other owners.
        'account_changed_by_owner' => [
            'subject' => ':app: a system owner changed an account that reads reports',
            'line' => ':who: :change on account :account (:roles).',
            'next' => 'The officers see this change on their Account changes list. If you do not know why it was made, ask the owner who made it.',
            'action' => 'Open the account in the owner portal',
            'console' => 'the console (operator: :operator)',
            'changes' => [
                'created' => 'a new officer account',
                'password_reset' => 'a temporary password',
                'second_step_reset' => 'the second step reset',
                'email_changed' => 'a new email address',
                'posting_changed' => 'an office posting changed',
                'reactivated' => 'the account reactivated',
            ],
        ],
        'security_reset_pair' => [
            'subject' => ':app: an account\'s sign-in was changed twice in a short time',
            'line' => ':who changed account :account\'s email or password and also reset its second step within :hours hours.',
            'next' => 'This is how an account can be taken over. Check with the account\'s holder that they asked for it.',
            'action' => 'Open the security findings',
            'console' => 'Someone at the console',
            'person' => 'Account :id',
        ],
    ],

    'notifications' => [
        'registration_pending' => [
            'title' => 'New registration awaiting approval',
            'body' => ':name registered for :district.',
        ],
        'posting_conflict' => [
            'title' => 'District Pastor claim needs attention',
            'body' => ':name asked to be District Pastor of :district, which already has an active or competing District Pastor claim.',
        ],
        'account_approved' => [
            'title' => 'Your registration was approved',
            'body' => 'You can now sign in and use the reporting system.',
        ],
        'account_rejected' => [
            'title' => 'Your registration was not approved',
            'body' => ':reason',
        ],
        'report_submitted' => [
            'title' => ':form submitted for :subject',
            'body' => ':name submitted :reference.',
        ],
        'report_returned' => [
            'title' => ':form returned for correction',
            'body' => ':name returned :reference (:subject): :note',
        ],
        'report_resubmitted' => [
            'title' => ':form resubmitted for :subject',
            'body' => ':name resubmitted :reference.',
        ],
        'report_overdue' => [
            'title' => ':form for :subject is overdue',
            'body' => 'The :period report for :subject has not been submitted (due :due).',
        ],
        'backup_reminder' => [
            'title' => 'Database backup is overdue',
            'body' => 'The last backup is :days days old. Run Backups → Back up now, or schedule backup:run.',
        ],
        'announcement' => [
            'title' => ':title',
            'body' => ':body',
        ],
        'report_reminder' => [
            'title' => 'Reminder: :form for :subject',
            'body' => 'Please submit the :period report for :subject (due :due).',
        ],
        // Type `draft.merged`: nested so the dot-path lookup cuc.notifications.draft.merged.* resolves.
        'draft' => [
            'merged' => [
                'title' => 'Shared draft merged: :form',
                'body' => 'Your changes to the :form draft for :subject were merged with :name\'s. :resolved',
            ],
        ],
        'report_edited' => [
            'title' => ':form edited for :subject',
            'body' => ':name edited :reference after sending it.',
        ],
        'sign_off_waiting' => [
            'title' => ':form waiting for your confirmation',
            'body' => ':name sent :reference for :subject.',
        ],
        'report_reopened' => [
            'title' => ':form reopened for :subject',
            'body' => ':reference was reopened for correction until :until.',
        ],
        'report_review_requested' => [
            'title' => 'Please review :form for :subject',
            'body' => ':name asked you to review :reference: :note',
        ],
        'edit_request_decided' => [
            'title' => 'Your request to edit :form was :decision',
            'body' => ':reference (:subject). :note',
        ],
        'intervention_requested' => [
            'title' => 'Technical access requested: :form',
            'body' => ':name asks to open :reference (:subject) to fix a technical problem: :reason',
        ],
        'delegation_granted' => [
            'title' => 'Delegation granted at your request',
            'body' => ':name may fill :form for :district until :until.',
        ],
        // L265.2: the officer named confirms or declines what the IT admin prepared.
        'delegation_requested' => [
            'title' => 'A delegation waits for your confirmation',
            'body' => ':name would fill :form for :district until :until. Confirm or decline it; it lapses in 7 days.',
        ],
        'assistant_seat_requested' => [
            'title' => 'An assistant\'s seat waits for your confirmation',
            'body' => ':name would become your officer assistant. Confirm or decline it; it lapses in 7 days.',
        ],
        'confirmation_declined' => [
            'title' => 'Declined by the officer',
            'body' => ':officer declined the :kind for :name.',
        ],
        'registration_approved_in_district' => [
            'title' => 'A new colleague in your district',
            'body' => ':name was approved as :role of :district:church. If you do not know them, tell the Conference office.',
        ],
        'confirmation_lapsed' => [
            'title' => 'Lapsed without an answer',
            'body' => 'The :kind for :name was not confirmed within 7 days and has lapsed.',
        ],
        'form_review_requested' => [
            'title' => 'Please review :form',
            'body' => 'Version :version of :form is ready for your approval.',
        ],
        'form_review_decided' => [
            'title' => ':form version :version: :decision',
            'body' => ':unit: :note',
        ],
        'form_request_made' => [
            'title' => 'New form request: :title',
            'body' => ':unit asks for a :kind request.',
        ],
        'form_request_decided' => [
            'title' => 'Your form request was :decision',
            'body' => ':title. :note',
        ],
        'form_version_moved' => [
            'title' => ':form changed',
            'body' => 'Your draft for :subject (:period) now uses version :to_version of the form. New fields are highlighted.',
        ],
        'intervention_decided' => [
            'title' => 'Technical access :decision',
            'body' => ':reference (:subject). :note',
        ],
        // Phase 9 (L238, L239.4).
        'security_new_device' => [
            'title' => 'New sign-in to your account',
            'body' => ':label (:client) signed in on :at. If this was not you, change your password and tell the IT admin.',
        ],
        'security_second_step_changed' => [
            'title' => 'Your sign-in security changed',
            'body' => ':what If this was not you, tell the IT admin at once.',
        ],
        // Phase 9 (L241.2): an IT admin's change to the account; the officers see it too.
        'account_changed_by_admin' => [
            'title' => 'Your account was changed by the IT admin',
            'body' => ':what If you did not ask for this, tell the Conference office.',
        ],
        // Phase 9 (L247.2): metadata only, never the report (D35).
        'edit_request_made' => [
            'title' => 'Request to edit :form',
            'body' => ':name asks to edit the :period report for :subject.',
        ],
        'edit_grant_ended' => [
            'title' => 'Editing of :form ended',
            'body' => 'The time to edit the :period report for :subject was ended early.',
        ],
        // Phase 9 part 6 (L254.2): never the reason the person gave.
        'account_deletion_requested' => [
            'title' => 'Request to close an account',
            'body' => ':name asks to close their account.',
        ],
        'account_deletion_decided' => [
            'title' => 'Your request to close your account',
            'body' => 'It was not carried out yet: :note',
        ],
        // Phase 9 (L242.3).
        'backup_failed' => [
            'title' => 'A database backup failed',
            'body' => 'The backup could not be made (:error). Open Backups to run it again.',
        ],

        // ---- Phase 11 (the church treasury): never a giver's name or an amount ----
        'giver_merge_proposed' => [
            'title' => 'A merge of two givers at :church',
            'body' => ':name proposed merging two givers. Confirm or refuse it.',
        ],
        'giver_merge_decided' => [
            'title' => 'Your merge of two givers at :church',
            'body' => ':name :decision it.',
        ],
        'giver_rights_request' => [
            'title' => 'A giver\'s request at :church',
            'body' => 'A giver asked for :type of their records. Open it to carry it out.',
        ],
        'giver_rights_request_closed' => [
            'title' => 'A giver\'s request at :church is closed',
            'body' => 'The request you logged was closed (:outcome). Open it for the note.',
        ],
        'local_fund_proposed' => [
            'title' => 'A new local fund at :church',
            'body' => ':name proposed the local fund ":label". Approve or refuse it.',
        ],
        'local_fund_decided' => [
            'title' => 'The local fund ":label" at :church',
            'body' => ':name :decision it.',
        ],
        'finding_raised' => [
            'title' => 'An audit finding on :reference',
            'body' => ':name raised a finding on the :church report. Accept or dispute it.',
        ],
        'finding_answered' => [
            'title' => 'An audit finding answered on :reference',
            'body' => ':name :response the finding. Confirm the outcome.',
        ],
        'finding_closed' => [
            'title' => 'An audit finding closed on :reference',
            'body' => ':name confirmed the outcome: :outcome.',
        ],
        'period_audited' => [
            'title' => ':church: :period audited',
            'body' => ':name marked :period audited. Its reports can no longer be edited.',
        ],
        // Final finish (L342.1): the Executive Treasurer approves or returns the mark.
        'period_audit_awaiting' => [
            'title' => ':church: :period audited, awaiting your approval',
            'body' => ':name marked :period of :church audited. Approve the mark, or return it with a reason.',
        ],
        'period_audit_approved' => [
            'title' => ':church: :period audit approved',
            'body' => ':name approved the Audited mark of :period. It is final.',
        ],
        'period_audit_returned' => [
            'title' => ':church: :period audit returned',
            'body' => ':name returned the Audited mark of :period, with a reason. The period is open again as it was before the mark.',
        ],
        'auditor_assignment_waiting' => [
            'title' => 'An auditor assignment waits for you',
            'body' => ':name assigned :auditor to :place. Confirm or decline it within 7 days.',
        ],
        'auditor_assigned' => [
            'title' => 'You are assigned as auditor',
            'body' => 'You audit :place from :from.',
        ],
        // ---- Phase 10 (L274.3): the IT admins are told when maintenance starts and ends.
        'maintenance_started' => [
            'title' => 'Maintenance mode is on',
            'body' => 'The system owners turned maintenance on: ":message". Expected end: :until. You can still sign in and use the app.',
        ],

        'maintenance_ended' => [
            'title' => 'Maintenance mode is off',
            'body' => 'The system owners turned maintenance off. Everyone can use the app again.',
        ],
    ],

    // Phase 9: words the security notices fill in.
    'security' => [
        'client' => [
            'web' => 'web browser',
            'ios' => 'iPhone or iPad app',
            'android' => 'Android app',
        ],
        'second_step_change' => [
            'enrolled' => 'An authenticator app was set up for your account, with new recovery codes.',
            'disabled' => 'The second sign-in step was turned off for your account.',
            'recovery_codes_regenerated' => 'New recovery codes were made for your account; the old ones no longer work.',
            'reset' => 'The second sign-in step of your account was reset and every device was signed out; you will set it up again at your next sign-in.',
        ],
    ],

    // Phase 9 part 7 (L253): the support log's categories, in the escalation email.
    'support' => [
        'category' => [
            'sign_in' => 'Sign-in',
            'submission' => 'Submitting a report',
            'upload' => 'Uploads',
            'offline_sync' => 'Offline sync',
            'security' => 'Security',
            'other' => 'Other',
        ],
    ],

    // Phase 9 (L241.2): what the IT admin changed on an account, in the holder's notice.
    'accounts' => [
        'change' => [
            'created' => 'The IT admin made an account for you.',
            'password_reset' => 'The IT admin set a temporary password on your account.',
            'second_step_reset' => 'The IT admin reset the second sign-in step of your account; you will set it up again at your next sign-in.',
            'email_changed' => 'The IT admin changed the email address of your account.',
            'posting_changed' => 'The IT admin changed your posting.',
            'unlocked' => 'The IT admin unlocked sign-in to your account.',
            'signed_out' => 'The IT admin signed your account out on every device.',
            // L265.2: told when the officer confirms what the IT admin prepared.
            'assistant_seated' => 'You were given an officer assistant\'s seat, prepared by the IT admin and confirmed by the officer.',
            // Phase 11 (L310.2).
            'auditor_assigned' => 'You were assigned as a church auditor, prepared by the IT admin and confirmed by the Executive Treasurer.',
            'delegation_granted' => 'You were given a delegation to fill a district\'s reports, prepared by the IT admin and confirmed by the officer.',
            // L265.8: the IT admin approved the account's registration.
            'registration_approved' => 'The IT admin approved your registration.',
        ],
        // L265.8: the posts a registration claims, in a sentence.
        'role' => [
            'district_pastor' => 'district pastor',
            'associate_pastor' => 'associate pastor',
        ],
        'in_church' => ' (:church)',
    ],

    'defaults' => [
        'rejection_reason' => 'Please contact the Conference office for details.',
    ],

    'delegation' => [
        'all_forms' => 'all forms',
    ],

    // L265.2: what an officer confirms, as the notices word it.
    'confirmation' => [
        'kind' => [
            'assistant_seat' => 'officer assistant\'s seat',
            'delegation' => 'delegation',
            'auditor_assignment' => 'auditor assignment',
        ],
    ],

    // L197: the compiled zone summary and Union report (never late or on time, D53).
    'compile' => [
        'heading' => 'Compiled from :sent of :expected :level reports — :scope — :period',
        'text_note' => 'Text answers are in the :level reports.',
        'districts_sheet' => 'Districts',
        'status' => 'Status',
        'status_sent' => 'sent',
        'status_not_submitted' => 'not submitted',
        'zone_total' => ':zone total',
        'conference_total' => ':conference total',
    ],
    'print' => [
        // The subject line of an assembled export: every unit of a level, e.g. "All zones".
        'all_of' => 'All :levels',
        // The paper model (L109): generic words of the print, in the print's language.
        'no' => 'No.',
        'item' => 'Item',
        'value' => 'Value',
        'total' => 'Total',
        'whole_district' => 'Whole district',
        'attached' => 'Attached: :name',
        'yes' => 'Yes',
        'no_answer' => 'No',
        'name' => 'Name',
        'date' => 'Date',
        'confirmed' => 'Confirmed',
        'period' => 'Period',
        'reference' => 'Reference',
        'submitted' => 'Submitted',
        'received' => 'Date received',
        'by' => 'by :name',
        'version' => 'version :n',
        'verify_at' => 'Verify at :url',
        'qr_url' => 'QR code of this version: :url',
        'edited' => 'Edited :count time(s) after sending; last on :at',
        'warnings' => 'Acknowledged warnings',
        'draft' => 'Draft',
        // L190: a field the sender marked not applicable.
        'na' => 'N/A',
        // ---- Phase 11 (L302.5, L305.4, L310.5) ----
        'loose_cash' => 'Loose cash',
        'gender' => 'Gender',
        'received_by' => 'Received by',
        'receipt_no' => 'Receipt No.',
        'audited' => 'Audited by',
        'deposit_slip_missing' => 'Deposit slip missing',
        // D105: a table too wide for the page prints in parts (a section's `print_parts`); the
        // heading of each part, then the names a definition's `title_key` and `label_key` point at.
        'parts' => [
            'heading' => ':title (:n of :count): :part',
            'heading_untitled' => 'Part :n of :count: :part',
            'cash_book' => 'Cash book',
            'trust_funds' => 'Trust funds',
            'offerings_local' => 'Offerings and local funds',
        ],
    ],

    // ---- Phase 11: the treasury's words (reports, exports and checks) ----
    'treasury' => [
        'usual_range' => ':fund is :amount this week, outside its usual range (:low to :high over the last :weeks weeks).',
        'decision_confirmed' => 'confirmed',
        'decision_refused' => 'refused',
        'decision_approved' => 'approved',
        'response_accept' => 'accepted',
        'response_dispute' => 'disputed',
        'outcome_applied' => 'the correction was applied',
        'outcome_not_applied' => 'no change',
        // L336.9: a confirmed correction whose row was no longer in the report (notice and audit report).
        'outcome_row_removed' => 'no change, the row it named was removed from the report',
        'type_access' => 'a copy',
        'type_correction' => 'a correction',
        'register_title' => 'Monthly Tithe / Offering Register',
        'register_subtitle' => 'Total Members Involved in Tithes and Offerings',
        'analysis_title' => '{org_short_name} Sabbath Collections District Analysis',
        'statement_title' => 'Church Treasury Statement',
        'audit_report_title' => 'Church Audit Report',
        'rights_export_title' => 'Giver\'s Records',
        'church' => 'Church/Company',
        // D98 (P62): the register's own heading.
        'register_church' => 'CHURCH/COMPANY',
        'district' => 'District',
        'quarter' => 'Quarter',
        'month' => 'Month',
        'year' => 'Year',
        'age' => 'Age',
        'sex' => 'Sex',
        'member_name' => 'Member\'s Name',
        'variance' => ':fund Variance',
        'total' => 'TOTAL',
        'sabbath' => 'Sabbath',
        'trust' => 'Trust',
        'local' => 'Local',
        'remitted' => 'Remitted',
        'received' => 'Received',
        'exceptions' => 'Exceptions',
        'findings' => 'Findings',
        'outcome' => 'Outcome',
        'none' => 'None',
        'giver' => 'Giver',
        'notice_version' => 'Notice version',
        'informed_at' => 'Told and agreed',
        'receipt' => 'Receipt',
        'amount' => 'Amount',
        'fund' => 'Fund',
        'printed_on' => 'Printed :date',
        'loose_cash' => 'Loose cash',
        'list_entry' => 'List entry',
        'merges' => 'Merges',
        'rows' => 'Cash-book rows',
        'reference' => 'Reference',
        'status' => 'Status',
        'name' => 'Name',
        'gender' => 'Gender',
        'added' => 'Added',
        'merged_into' => 'Merged into',
        'request_line' => 'Request :id, :type, logged :date',
        'church_line' => 'Church: :church',
        'period_line' => 'Period: :period',
        'weeks_line' => 'Final weeks: :final of :expected',
        'combined' => 'Combined Offerings',
        'local_fund' => 'Local fund :n',
        'retained' => 'Retained',
        'receipt_no' => 'Receipt No.',
        'type' => 'Type',
        'detail' => 'Detail',
        'cell' => 'Cell',
        'row_removed' => '(removed row)',
        'note' => 'Note',
        'correction' => 'Proposed correction',
        'answer' => 'Answer',
        'giver_cell' => '(giver)',
        'audited_line' => 'Audited by :name on :date',
        'finding_open' => 'Open',
        'finding_accepted' => 'Accepted',
        'finding_disputed' => 'Disputed',
        'finding_closed' => 'Closed',
        // Never "late" or "on time" on paper (D53).
        'exception_receipts_gap' => 'Receipt numbers missing',
        'exception_receipts_repeated' => 'A receipt number used twice',
        'exception_declaration_mismatch' => 'The declaration differs from the cash book',
        'exception_slip_missing' => 'No deposit slip',
        'exception_late_banking' => 'Slip banked more than :days days after the Sabbath',
        'exception_unusual_amount' => 'An amount outside the usual range',
        'exception_not_sent' => 'No report sent',
        'exception_check_warning' => 'A check warning',
    ],

    // ---- Phase 10 (L274.3): words the maintenance notice fills in.
    'maintenance' => [
        'no_end' => 'not set',
    ],
];
