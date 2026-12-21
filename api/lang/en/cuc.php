<?php

/*
 * Every user-facing server message. The app has its own en.json/lg.json for screen text; these are
 * the messages the API returns. Luganda lives in lang/lg/cuc.php (falls back to English per key).
 */
return [
    'errors' => [
        'forbidden' => 'You do not have permission to do this.',
        'not_found' => 'Not found.',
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
    ],

    'password_reset' => [
        'link_sent' => 'If an account with that email exists, a link to reset the password has been sent.',
        'done' => 'Your password has been reset. Please sign in with the new password.',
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
    ],

    'defaults' => [
        'rejection_reason' => 'Please contact the Conference office for details.',
    ],
];
