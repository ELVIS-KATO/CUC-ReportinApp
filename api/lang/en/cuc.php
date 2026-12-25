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
        'invalid_credentials' => 'The email, phone number or password is not correct.',
        'too_many_attempts' => 'Too many failed attempts. Please wait :minutes minute(s) and try again.',
        'account_rejected' => 'Your registration was not approved. Please contact the Conference office.',
        'account_deactivated' => 'This account has been deactivated. Please contact the Conference office.',
        'account_exists' => 'An account with this email address or phone number already exists.',
        'invalid_phone' => 'Enter a valid phone number.',
        'district_not_in_zone' => 'That district does not belong to the zone you chose.',
        'district_pastor_taken' => 'This district already has an active District Pastor.',
        'zone_leader_taken' => 'This zone already has an active leader. End their leadership in Teams first.',
        'zone_leader_needs_district' => 'A zone leader is always a district pastor: choose the district they pastor within this zone.',
        'church_not_in_district' => 'That church does not belong to the district you chose.',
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
        'draft_exists' => 'This form already has an unpublished version.',
        'request_closed' => 'This request is closed.',
        'too_many_files' => 'A request takes at most 10 files.',
        'form_retired' => 'This form is retired for that period, so no new report can be started. A report already started can still be finished and sent.',
        'not_published' => 'This form has never been published.',
        'invalid_period' => 'Choose a period of the form\'s cycle that has not ended.',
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
    ],

    'defaults' => [
        'rejection_reason' => 'Please contact the Conference office for details.',
    ],

    'delegation' => [
        'all_forms' => 'all forms',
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
    ],
];
