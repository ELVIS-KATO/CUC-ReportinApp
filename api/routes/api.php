<?php

use App\Http\Controllers\Api\V1\AccountChangesController;
use App\Http\Controllers\Api\V1\Admin;
use App\Http\Controllers\Api\V1\AnnouncementController;
use App\Http\Controllers\Api\V1\AttachmentController;
use App\Http\Controllers\Api\V1\AuditController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\BackupController;
use App\Http\Controllers\Api\V1\ChurchController;
use App\Http\Controllers\Api\V1\ChurchFiguresController;
use App\Http\Controllers\Api\V1\ConfigController;
use App\Http\Controllers\Api\V1\ConfirmationController;
use App\Http\Controllers\Api\V1\DashboardController;
use App\Http\Controllers\Api\V1\DeletionRequestController;
use App\Http\Controllers\Api\V1\DeviceController;
use App\Http\Controllers\Api\V1\DirectoryController;
use App\Http\Controllers\Api\V1\DistrictController;
use App\Http\Controllers\Api\V1\DistrictReportsController;
use App\Http\Controllers\Api\V1\ExportController;
use App\Http\Controllers\Api\V1\FormController;
use App\Http\Controllers\Api\V1\FormRequestController;
use App\Http\Controllers\Api\V1\FormReviewController;
use App\Http\Controllers\Api\V1\GiverController;
use App\Http\Controllers\Api\V1\GiverRightsController;
use App\Http\Controllers\Api\V1\HealthController;
use App\Http\Controllers\Api\V1\InterventionController;
use App\Http\Controllers\Api\V1\LocalFundController;
use App\Http\Controllers\Api\V1\MeSummaryController;
use App\Http\Controllers\Api\V1\MyFormsController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\PaperController;
use App\Http\Controllers\Api\V1\PasswordResetController;
use App\Http\Controllers\Api\V1\RegistrationController;
use App\Http\Controllers\Api\V1\RoutedReportsController;
use App\Http\Controllers\Api\V1\SearchController;
use App\Http\Controllers\Api\V1\SecondStepController;
use App\Http\Controllers\Api\V1\SessionController;
use App\Http\Controllers\Api\V1\StaffController;
use App\Http\Controllers\Api\V1\SubmissionController;
use App\Http\Controllers\Api\V1\SyncHealthController;
use App\Http\Controllers\Api\V1\TreasurerRegistrationController;
use App\Http\Controllers\Api\V1\TreasuryController;
use App\Http\Controllers\Api\V1\TreasuryReportController;
use App\Http\Controllers\Api\V1\WorkspaceController;
use Illuminate\Support\Facades\Route;

// Prefix /api/v1 (bootstrap/app.php). Sanctum bearer tokens for web and native alike.

Route::get('directory/registration', [DirectoryController::class, 'registration']);
// Phase 2 (L12, L16): public configuration and translations; a valid token adds the signed-in part.
Route::get('config', [ConfigController::class, 'config'])->middleware('throttle:config');
Route::get('i18n/{locale}', [ConfigController::class, 'i18n'])->where('locale', '[a-z]{2}')->middleware('throttle:config');
// Phase 9 (L254.1): the privacy notice, public.
Route::get('privacy', [ConfigController::class, 'privacy'])->middleware('throttle:config');
Route::post('auth/register', [AuthController::class, 'register'])->middleware('throttle:10,1');
Route::post('auth/login', [AuthController::class, 'login']);
// Phase 9 (L238.3): the second step answers a sign-in challenge; LoginService keeps the budgets.
Route::post('auth/second-step', [AuthController::class, 'secondStep']);
Route::post('auth/second-step/email', [AuthController::class, 'secondStepEmail']);
Route::post('auth/forgot-password', [PasswordResetController::class, 'forgot'])->middleware('throttle:password-reset');
Route::post('auth/reset-password', [PasswordResetController::class, 'reset'])->middleware('throttle:password-reset');

Route::middleware(['auth:sanctum', 'conference'])->group(function () {
    // D76: only me (minimal), logout and the password change are open while a temporary password
    // is in force; every other signed-in route carries `password.changed` (a test checks this).
    // L238.4: while a required second step is not set up, these and the three enrolment routes
    // below are open; every other signed-in route carries `second.step` too (a test checks this).
    Route::get('me', [AuthController::class, 'me']);
    Route::post('auth/logout', [AuthController::class, 'logout']);
    Route::post('auth/password', [AuthController::class, 'changePassword'])->middleware('throttle:password-change');

    Route::middleware('password.changed')->group(function () {
        // Phase 9 (L238.4): setting up the authenticator, open in the enrolment state.
        Route::get('me/second-step', [SecondStepController::class, 'show']);
        Route::post('me/second-step/totp', [SecondStepController::class, 'startTotp'])->middleware('throttle:password-change');
        Route::post('me/second-step/totp/confirm', [SecondStepController::class, 'confirmTotp']);

        Route::middleware('second.step')->group(function () {
            Route::get('me/summary', [MeSummaryController::class, 'show']);
            Route::patch('me/preferences', [AuthController::class, 'updatePreferences']);
            Route::post('me/second-step/recovery-codes', [SecondStepController::class, 'regenerateRecoveryCodes'])->middleware('throttle:password-change');
            Route::delete('me/second-step', [SecondStepController::class, 'disable'])->middleware('throttle:password-change');
            // Phase 9 (L239.3): the devices signed in.
            Route::get('me/sessions', [SessionController::class, 'index']);
            Route::delete('me/sessions/{session}', [SessionController::class, 'destroy'])->whereNumber('session');
            Route::post('me/sessions/sign-out-others', [SessionController::class, 'signOutOthers']);
            // Phase 9 (L254.2): asking to close one's own account; the password is checked, so throttled.
            Route::get('me/deletion-request', [DeletionRequestController::class, 'show']);
            Route::post('me/deletion-request', [DeletionRequestController::class, 'store'])->middleware('throttle:password-change');
            Route::delete('me/deletion-request', [DeletionRequestController::class, 'destroy']);
        });
    });

    Route::middleware(['password.changed', 'second.step', 'approved'])->group(function () {
        Route::middleware('permission:users.approve')->group(function () {
            Route::get('registrations', [RegistrationController::class, 'index']);
            Route::post('registrations/{user}/approve', [RegistrationController::class, 'approve'])->whereNumber('user');
            Route::post('registrations/{user}/reject', [RegistrationController::class, 'reject'])->whereNumber('user');
        });

        Route::get('forms', [FormController::class, 'index'])->middleware('owner.reading');
        Route::get('forms/{form:key}', [FormController::class, 'show'])->middleware('owner.reading');
        Route::post('forms/{form:key}/periods/{period}/draft', [SubmissionController::class, 'draft']);
        Route::get('submissions', [SubmissionController::class, 'index'])->middleware('owner.reading');
        Route::get('reports/church-figures', [ChurchFiguresController::class, 'index'])->middleware('owner.reading');
        Route::get('submissions/mine', [SubmissionController::class, 'mine']);
        // Phase 7 (L199): a department's reports across its forms, zone › district › form.
        Route::get('submissions/roster', [SubmissionController::class, 'roster'])->middleware('owner.reading');
        Route::get('submissions/{submission}', [SubmissionController::class, 'show'])->whereNumber('submission')->middleware('owner.reading');
        Route::get('submissions/{submission}/revisions', [SubmissionController::class, 'revisions'])->whereNumber('submission')->middleware('owner.reading');
        // Phase 4 (L109, L112, D72): the paper model, verification by the printed code, fill from other reports.
        Route::get('submissions/{submission}/paper', [PaperController::class, 'paper'])->whereNumber('submission')->middleware('owner.reading');
        Route::get('submissions/{submission}/suggestions', [PaperController::class, 'suggestions'])->whereNumber('submission');
        Route::get('verify/{token}', [PaperController::class, 'verify'])->middleware('throttle:verify');
        Route::put('submissions/{submission}', [SubmissionController::class, 'save'])->whereNumber('submission');
        Route::post('submissions/{submission}/preview', [SubmissionController::class, 'preview'])->whereNumber('submission');
        Route::post('submissions/{submission}/submit', [SubmissionController::class, 'submit'])->whereNumber('submission');
        Route::post('submissions/{submission}/return', [SubmissionController::class, 'sendBack'])->whereNumber('submission');
        Route::post('submissions/{submission}/received', [SubmissionController::class, 'received'])
            ->whereNumber('submission')->middleware('permission:reports.mark_received');
        Route::post('submissions/{submission}/attachments', [AttachmentController::class, 'store'])->whereNumber('submission');
        Route::get('attachments/{attachment}', [AttachmentController::class, 'show'])->whereNumber('attachment')->middleware('owner.reading');
        Route::delete('attachments/{attachment}', [AttachmentController::class, 'destroy'])->whereNumber('attachment');

        // Phase 1: edits after send, edit requests, review requests and treasury sign-off.
        Route::post('submissions/{submission}/review', [SubmissionController::class, 'review'])->whereNumber('submission');
        Route::post('submissions/{submission}/edits', [SubmissionController::class, 'edit'])
            ->whereNumber('submission')->middleware('permission:reports.edit_submitted');
        Route::get('submissions/{submission}/changes', [SubmissionController::class, 'changes'])->whereNumber('submission')->middleware('owner.reading');
        Route::post('submissions/{submission}/edit-requests', [SubmissionController::class, 'requestEdit'])
            ->whereNumber('submission')->middleware('permission:reports.request_edit');
        Route::post('submissions/{submission}/sign-off', [SubmissionController::class, 'signOff'])
            ->whereNumber('submission')->middleware('permission:reports.sign_off');
        // Phase 6 (L175): the district's treasury reports waiting for the pastor's confirmation.
        Route::get('sign-offs/pending', [SubmissionController::class, 'pendingSignOffs'])->middleware('permission:reports.sign_off');

        // Interventions (D62, D69): metadata index, request, decide, read-only look.
        Route::get('admin/report-index', [InterventionController::class, 'reportIndex'])->middleware('permission:interventions.request');
        Route::post('interventions', [InterventionController::class, 'store'])->middleware('permission:interventions.request');
        Route::get('interventions', [InterventionController::class, 'index']);
        Route::post('interventions/{intervention}/approve', [InterventionController::class, 'approve'])
            ->whereNumber('intervention')->middleware('permission:interventions.decide');
        Route::post('interventions/{intervention}/refuse', [InterventionController::class, 'refuse'])
            ->whereNumber('intervention')->middleware('permission:interventions.decide');
        Route::post('interventions/{intervention}/revoke', [InterventionController::class, 'revoke'])
            ->whereNumber('intervention')->middleware('permission:interventions.decide');
        Route::get('interventions/{intervention}/report', [InterventionController::class, 'report'])
            ->whereNumber('intervention')->middleware('permission:interventions.request');
        // L245: one request, its views, the requester's withdraw and the paper view of a live grant.
        Route::get('interventions/{intervention}', [InterventionController::class, 'show'])->whereNumber('intervention');
        Route::get('interventions/{intervention}/views', [InterventionController::class, 'views'])->whereNumber('intervention');
        Route::post('interventions/{intervention}/withdraw', [InterventionController::class, 'withdraw'])
            ->whereNumber('intervention')->middleware('permission:interventions.request');
        Route::get('interventions/{intervention}/paper', [InterventionController::class, 'paper'])
            ->whereNumber('intervention')->middleware('permission:interventions.request');

        Route::middleware('permission:treasurers.approve')->group(function () {
            Route::get('treasurer-registrations', [TreasurerRegistrationController::class, 'index']);
            Route::post('treasurer-registrations/{user}/approve', [TreasurerRegistrationController::class, 'approve'])->whereNumber('user');
            Route::post('treasurer-registrations/{user}/reject', [TreasurerRegistrationController::class, 'reject'])->whereNumber('user');
        });
        Route::get('staff', [StaffController::class, 'index'])->middleware('permission:staff.view');
        // Phase 9 (L241.2, L256.4): the IT admin's changes to content accounts, for the officers.
        Route::get('staff/account-changes', [AccountChangesController::class, 'index'])->middleware('permission:account_changes.view');

        Route::middleware('permission:reports.export')->group(function () {
            Route::get('submissions/export.xlsx', [ExportController::class, 'listXlsx'])->middleware('owner.reading');
            Route::get('submissions/{submission}/pdf', [ExportController::class, 'pdf'])->whereNumber('submission')->middleware('owner.reading');
            Route::get('submissions/{submission}/xlsx', [ExportController::class, 'xlsx'])->whereNumber('submission')->middleware('owner.reading');
            // L197: the compiled zone summary and Union report; `assembled` stays as its alias.
            // L215.4, L218.3: the JSON runs the same compile; its own limit, as the screen loads it often.
            Route::get('forms/{form:key}/periods/{period}/compiled', [ExportController::class, 'compiled'])
                ->whereNumber('period')->middleware('throttle:compiled-json')->middleware('owner.reading');
            Route::get('forms/{form:key}/periods/{period}/compiled.{format}', [ExportController::class, 'compiledFile'])
                ->whereNumber('period')->whereIn('format', ['pdf', 'xlsx'])->middleware('throttle:compiled-files')->middleware('owner.reading');
            Route::get('forms/{form:key}/periods/{period}/assembled.{format}', [ExportController::class, 'compiledFile'])
                ->whereNumber('period')->whereIn('format', ['pdf', 'xlsx'])->middleware('throttle:compiled-files')->middleware('owner.reading');
            // Phase 8 (L225.3): the roster across forms as Excel, the compiled files' limit.
            Route::get('submissions/roster.xlsx', [ExportController::class, 'rosterXlsx'])->middleware('throttle:compiled-files')->middleware('owner.reading');
        });

        Route::get('my/forms', [MyFormsController::class, 'forms']);

        // District-first reporting: the "{Zone} · {District}" page and per-church monthly entry.
        Route::get('reports/districts', [DistrictReportsController::class, 'districts'])->middleware('owner.reading');
        Route::get('districts/{district}/overview', [DistrictReportsController::class, 'overview'])->whereNumber('district')->middleware('owner.reading');
        Route::get('districts/{district}/church-grid', [DistrictReportsController::class, 'churchGrid'])->whereNumber('district')->middleware('owner.reading');
        Route::post('districts/{district}/church-grid/submit', [DistrictReportsController::class, 'submitGrid'])->whereNumber('district');
        Route::get('districts/{district}/churches/{church}/monthly', [DistrictReportsController::class, 'churchMonthly'])->whereNumber('district')->whereNumber('church')->middleware('owner.reading');
        Route::patch('districts/{district}/churches/{church}/monthly', [DistrictReportsController::class, 'patchChurchMonthly'])->whereNumber('district')->whereNumber('church');
        Route::get('districts/{district}/quarter', [DistrictReportsController::class, 'quarter'])->whereNumber('district')->middleware('owner.reading');
        Route::post('waivers', [DistrictReportsController::class, 'storeWaiver']);
        Route::delete('waivers/{waiver}', [DistrictReportsController::class, 'destroyWaiver'])->whereNumber('waiver');
        Route::get('dashboard', [DashboardController::class, 'show'])->middleware('owner.reading');
        Route::get('search', [SearchController::class, 'index']);

        Route::get('notifications', [NotificationController::class, 'index']);
        Route::get('notifications/unread-count', [NotificationController::class, 'unreadCount']);
        Route::post('notifications/read-all', [NotificationController::class, 'readAll']);
        Route::post('notifications/{notification}/read', [NotificationController::class, 'read'])->whereNumber('notification');

        Route::post('devices', [DeviceController::class, 'store']);
        Route::delete('devices/{device}', [DeviceController::class, 'destroy'])->whereNumber('device');
        Route::get('push/config', [DeviceController::class, 'config']);

        // L262.1: the list, one backup and its sealed file are read by the IT admin (backups.manage)
        // and by the system owners (system.portal), who hold the key and record the restore tests.
        Route::middleware('permission:backups.manage|system.portal')->group(function () {
            Route::get('backups', [BackupController::class, 'index']);
            // Phase 9 (L242): one backup with its manifest and restore tests; the file is ciphertext.
            Route::get('backups/{backup}', [BackupController::class, 'show'])->whereNumber('backup');
            Route::get('backups/{backup}/download', [BackupController::class, 'download'])->whereNumber('backup');
        });
        Route::post('backups', [BackupController::class, 'store'])->middleware('permission:backups.manage');
        // L242.5, L256.13: the system owners, who hold the key, record restore tests.
        Route::post('backups/{backup}/restore-tests', [BackupController::class, 'storeRestoreTest'])
            ->whereNumber('backup')->middleware('permission:system.portal');

        Route::get('churches', [ChurchController::class, 'index'])->middleware('owner.reading');
        Route::post('churches', [ChurchController::class, 'store']);
        Route::put('churches/{church}', [ChurchController::class, 'update'])->whereNumber('church');
        // Phase 2B (D29, L70): officers rename a district or change its type.
        Route::put('districts/{district}', [DistrictController::class, 'update'])->whereNumber('district');
        // Phase 8 (L226): the district page of Churches.
        Route::get('districts/{district}', [DistrictController::class, 'show'])->whereNumber('district')->middleware('owner.reading');
        // Phase 8 (L224): My Reports' routed cards.
        Route::get('reports/routed', [RoutedReportsController::class, 'index'])->middleware('owner.reading');

        // D101 (L342.3): the owner screens' zone and district pickers read the home conference's tree.
        Route::get('directory/org', [DirectoryController::class, 'org'])->middleware('owner.reading');
        // L265.2: the officer named in a seat or a delegation confirms or declines it.
        Route::get('me/confirmations', [ConfirmationController::class, 'index']);
        Route::post('assistant-seats/{id}/confirm', [ConfirmationController::class, 'confirmSeat'])->whereNumber('id');
        Route::post('assistant-seats/{id}/decline', [ConfirmationController::class, 'declineSeat'])->whereNumber('id');
        Route::post('delegations/{id}/confirm', [ConfirmationController::class, 'confirmDelegation'])->whereNumber('id');
        Route::post('delegations/{id}/decline', [ConfirmationController::class, 'declineDelegation'])->whereNumber('id');

        Route::get('announcements', [AnnouncementController::class, 'index']);
        // L203.5: one announcement, the inbox item's shape; 404 for anyone it is not for.
        Route::get('announcements/{announcement}', [AnnouncementController::class, 'show'])->whereNumber('announcement');
        Route::post('announcements/{announcement}/read', [AnnouncementController::class, 'read'])->whereNumber('announcement');
        Route::get('announcements/{announcement}/attachment', [AnnouncementController::class, 'attachment'])->whereNumber('announcement');

        // ---- Admin suite (every write is audited) ----
        // Overview figures for the admin landing page — per-block permission gating inside.
        Route::get('admin/overview', [Admin\AdminOverviewController::class, 'show']);
        Route::middleware('permission:users.manage')->group(function () {
            Route::get('admin/users', [Admin\UserAdminController::class, 'index']);
            Route::post('admin/users', [Admin\UserAdminController::class, 'store']);
            Route::get('admin/users/{user}', [Admin\UserAdminController::class, 'show'])->whereNumber('user');
            Route::put('admin/users/{user}', [Admin\UserAdminController::class, 'update'])->whereNumber('user');
            Route::post('admin/users/{user}/posting', [Admin\UserAdminController::class, 'posting'])->whereNumber('user');
            Route::post('admin/users/{user}/deactivate', [Admin\UserAdminController::class, 'deactivate'])->whereNumber('user');
            Route::post('admin/users/{user}/reactivate', [Admin\UserAdminController::class, 'reactivate'])->whereNumber('user');
            Route::get('admin/assistants', [Admin\OrgAdminController::class, 'assistants']);
            Route::post('admin/assistants', [Admin\OrgAdminController::class, 'storeAssistant']);
            Route::delete('admin/assistants/{assistant}', [Admin\OrgAdminController::class, 'revokeAssistant'])->whereNumber('assistant');
            Route::post('admin/users/{user}/reset-password', [Admin\UserAdminController::class, 'resetPassword'])->whereNumber('user');
            // Phase 9 part 5 (L246): the cascade's steps, suspension and the person's security panel.
            Route::get('admin/users/form-options', [Admin\UserAdminController::class, 'formOptions']);
            Route::post('admin/users/{user}/suspend', [Admin\UserAdminController::class, 'suspend'])->whereNumber('user');
            Route::post('admin/users/{user}/unsuspend', [Admin\UserAdminController::class, 'unsuspend'])->whereNumber('user');
            // Phase 9 part 6 (L254.2): requests to close an account.
            Route::get('admin/deletion-requests', [Admin\DeletionRequestAdminController::class, 'index']);
            Route::post('admin/deletion-requests/{deletionRequest}/close', [Admin\DeletionRequestAdminController::class, 'close'])->whereNumber('deletionRequest');
            Route::post('admin/deletion-requests/{deletionRequest}/refuse', [Admin\DeletionRequestAdminController::class, 'refuse'])->whereNumber('deletionRequest');
            Route::get('admin/users/{user}/security', [Admin\UserSecurityController::class, 'show'])->whereNumber('user');
            Route::post('admin/users/{user}/unlock', [Admin\UserSecurityController::class, 'unlock'])->whereNumber('user');
            Route::post('admin/users/{user}/sign-out', [Admin\UserSecurityController::class, 'signOut'])->whereNumber('user');
            Route::post('admin/users/{user}/second-step/reset', [Admin\UserSecurityController::class, 'resetSecondStep'])->whereNumber('user');
        });

        Route::middleware('permission:postings.manage')->group(function () {
            Route::get('admin/zone-leaders', [Admin\OrgAdminController::class, 'zoneLeaders']);
            Route::post('admin/zone-leaders', [Admin\OrgAdminController::class, 'assignZoneLeader']);
            Route::post('admin/zone-leaders/{posting}/end', [Admin\OrgAdminController::class, 'endZoneLeader'])->whereNumber('posting');
            Route::get('admin/postings', [Admin\PostingAdminController::class, 'index']);
            Route::post('admin/postings', [Admin\PostingAdminController::class, 'store']);
            Route::get('admin/postings/to-fix', [Admin\PostingAdminController::class, 'toFix']);
            Route::post('admin/postings/transfer', [Admin\PostingAdminController::class, 'transfer']);
            Route::post('admin/postings/{posting}/end', [Admin\PostingAdminController::class, 'end'])->whereNumber('posting');
        });

        Route::middleware('permission:edit_requests.decide')->group(function () {
            Route::get('admin/edit-requests', [Admin\EditRequestAdminController::class, 'index']);
            Route::post('admin/edit-requests/{editRequest}/grant', [Admin\EditRequestAdminController::class, 'grant'])->whereNumber('editRequest');
            Route::post('admin/edit-requests/{editRequest}/refuse', [Admin\EditRequestAdminController::class, 'refuse'])->whereNumber('editRequest');
            Route::post('admin/edit-requests/{editRequest}/end', [Admin\EditRequestAdminController::class, 'end'])->whereNumber('editRequest');
        });
        Route::middleware('permission:reporting_policies.manage')->group(function () {
            Route::get('admin/reporting-policies', [Admin\ReportingPolicyController::class, 'index']);
            Route::put('admin/reporting-policies', [Admin\ReportingPolicyController::class, 'update']);
            Route::post('admin/reporting-policies/preview', [Admin\ReportingPolicyController::class, 'preview']);
        });
        Route::middleware('permission:form_audiences.manage')->group(function () {
            Route::get('admin/forms/{form:key}/audiences', [Admin\FormAudienceController::class, 'show']);
            Route::put('admin/forms/{form:key}/audiences', [Admin\FormAudienceController::class, 'update']);
        });

        Route::middleware('permission:departments.manage')->group(function () {
            Route::get('admin/departments', [Admin\OrgAdminController::class, 'departments']);
            Route::post('admin/departments', [Admin\OrgAdminController::class, 'storeDepartment']);
            Route::put('admin/departments/{department}', [Admin\OrgAdminController::class, 'updateDepartment'])->whereNumber('department');
            // Phase 9 part 6 (L248.2): retirement and the unit's history.
            Route::post('admin/departments/{department}/retire', [Admin\OrgAdminController::class, 'retireDepartment'])->whereNumber('department');
            Route::post('admin/departments/{department}/restore', [Admin\OrgAdminController::class, 'restoreDepartment'])->whereNumber('department');
            Route::get('admin/departments/{department}/history', [Admin\OrgAdminController::class, 'departmentHistory'])->whereNumber('department');
            Route::get('admin/departments/{department}/members', [Admin\OrgAdminController::class, 'departmentMembers'])->whereNumber('department');
            Route::post('admin/departments/{department}/members', [Admin\OrgAdminController::class, 'addDepartmentMember'])->whereNumber('department');
            Route::delete('admin/departments/{department}/members/{user}', [Admin\OrgAdminController::class, 'removeDepartmentMember'])->whereNumber(['department', 'user']);
        });
        Route::middleware('permission:delegations.manage')->group(function () {
            Route::get('admin/delegations', [Admin\OrgAdminController::class, 'delegations']);
            Route::post('admin/delegations', [Admin\OrgAdminController::class, 'storeDelegation']);
            Route::post('admin/delegations/{delegation}/revoke', [Admin\OrgAdminController::class, 'revokeDelegation'])->whereNumber('delegation');
        });
        Route::middleware('permission:currencies.manage')->group(function () {
            Route::get('admin/currencies', [Admin\ReferenceAdminController::class, 'currencies']);
            Route::post('admin/currencies', [Admin\ReferenceAdminController::class, 'storeCurrency']);
            Route::put('admin/currencies/{currency}', [Admin\ReferenceAdminController::class, 'updateCurrency'])->whereNumber('currency');
        });
        Route::middleware('permission:settings.manage')->group(function () {
            Route::get('admin/settings', [Admin\SettingsAdminController::class, 'show']);
            Route::put('admin/settings', [Admin\SettingsAdminController::class, 'update']);
            Route::get('admin/settings/history', [Admin\SettingsAdminController::class, 'history']);
            Route::post('admin/settings/logo', [Admin\SettingsAdminController::class, 'uploadLogo']);
            Route::delete('admin/settings/logo', [Admin\SettingsAdminController::class, 'deleteLogo']);
            Route::get('admin/translations', [Admin\TranslationAdminController::class, 'index']);
            Route::put('admin/translations', [Admin\TranslationAdminController::class, 'update']);
            Route::get('admin/churches/import/template', [Admin\ChurchImportController::class, 'template']);
            Route::post('admin/churches/import', [Admin\ChurchImportController::class, 'import']);
        });
        Route::middleware('permission:targets.manage')->group(function () {
            Route::get('admin/targets', [Admin\ReferenceAdminController::class, 'targets']);
            Route::post('admin/targets', [Admin\ReferenceAdminController::class, 'storeTarget']);
            Route::put('admin/targets/{target}', [Admin\ReferenceAdminController::class, 'updateTarget'])->whereNumber('target');
            Route::delete('admin/targets/{target}', [Admin\ReferenceAdminController::class, 'destroyTarget'])->whereNumber('target');
        });
        Route::middleware('permission:announcements.send')->group(function () {
            Route::get('admin/announcements', [Admin\CommsAdminController::class, 'announcements']);
            Route::post('admin/announcements', [Admin\CommsAdminController::class, 'storeAnnouncement'])->middleware('throttle:announcement-uploads');
            Route::post('admin/announcements/{announcement}/publish', [Admin\CommsAdminController::class, 'publishAnnouncement'])->whereNumber('announcement');
            Route::put('admin/announcements/{announcement}', [Admin\CommsAdminController::class, 'updateAnnouncement'])->whereNumber('announcement')
                ->middleware('throttle:announcement-uploads');
            Route::post('admin/announcements/{announcement}/hide', [Admin\CommsAdminController::class, 'hideAnnouncement'])->whereNumber('announcement');
            Route::post('admin/announcements/{announcement}/unhide', [Admin\CommsAdminController::class, 'unhideAnnouncement'])->whereNumber('announcement');
            Route::delete('admin/announcements/{announcement}', [Admin\CommsAdminController::class, 'destroyAnnouncement'])->whereNumber('announcement');
        });
        Route::post('admin/reminders', [Admin\CommsAdminController::class, 'sendReminder'])->middleware('permission:reminders.send');
        // Phase 5: the owner's review of a form version (forms.request plus owner membership, L141).
        Route::middleware('permission:forms.request')->group(function () {
            Route::get('form-reviews', [FormReviewController::class, 'index']);
            Route::get('form-reviews/{versionId}', [FormReviewController::class, 'show'])->whereNumber('versionId');
            // The owner's paper preview (design section 4.3): the version's own definition, sample answers.
            Route::post('form-reviews/{versionId}/paper-preview', [FormReviewController::class, 'paperPreview'])->whereNumber('versionId');
            Route::post('form-reviews/{versionId}/approve', [FormReviewController::class, 'approve'])->whereNumber('versionId');
            Route::post('form-reviews/{versionId}/request-changes', [FormReviewController::class, 'requestChanges'])->whereNumber('versionId');
            // B5 (D4, L155): the unit's requests to the IT admin, with paper scans.
            Route::get('form-requests', [FormRequestController::class, 'index']);
            Route::post('form-requests', [FormRequestController::class, 'store']);
            Route::post('form-requests/{id}/files', [FormRequestController::class, 'storeFile'])->whereNumber('id')->middleware('throttle:request-files');
            Route::delete('form-requests/{id}/files/{file}', [FormRequestController::class, 'destroyFile'])->whereNumber(['id', 'file']);
            Route::post('form-requests/{id}/withdraw', [FormRequestController::class, 'withdraw'])->whereNumber('id');
        });
        // A request's scan: for the requesting unit and for the IT admin (checked in the controller).
        Route::get('form-requests/{id}/files/{file}', [FormRequestController::class, 'showFile'])->whereNumber(['id', 'file']);
        Route::middleware('permission:forms.design')->group(function () {
            Route::get('design/forms', [Admin\DesignController::class, 'forms']);
            Route::post('design/forms', [Admin\DesignController::class, 'storeForm']);
            // B9 (design section 6): a form file is imported only ever as a draft.
            Route::post('design/forms/import', [Admin\DesignController::class, 'import']);
            Route::get('design/forms/{form:key}', [Admin\DesignController::class, 'show']);
            Route::post('design/forms/{form:key}/duplicate', [Admin\DesignController::class, 'duplicate']);
            Route::get('design/forms/{form:key}/export', [Admin\DesignController::class, 'export']);
            // B10 (L151): the paper model of sample answers; nothing is stored.
            Route::post('design/forms/{form:key}/paper-preview', [Admin\DesignController::class, 'paperPreview']);
            // B11 (D41, L149): the Home statistics and their cards; never a giving field.
            Route::put('design/forms/{form:key}/home-stats', [Admin\DesignController::class, 'homeStats']);
            Route::post('design/forms/{form:key}/home-preview', [Admin\DesignController::class, 'homePreview']);
            Route::put('design/forms/{form:key}/draft', [Admin\DesignController::class, 'saveDraft']);
            Route::post('design/forms/{form:key}/submit-review', [Admin\DesignController::class, 'submitReview']);
            Route::post('design/forms/{form:key}/withdraw-review', [Admin\DesignController::class, 'withdrawReview']);
            Route::get('design/forms/{form:key}/impact', [Admin\DesignController::class, 'impact']);
            Route::post('design/forms/{form:key}/publish', [Admin\DesignController::class, 'publish']);
            Route::post('design/forms/{form:key}/retire', [Admin\DesignController::class, 'retire']);
            Route::post('design/forms/{form:key}/unretire', [Admin\DesignController::class, 'unretire']);
            Route::delete('design/forms/{form:key}/draft', [Admin\DesignController::class, 'discardDraft']);
            Route::get('design/templates', [Admin\DesignController::class, 'templates']);
            Route::post('design/formula/test', [Admin\DesignController::class, 'testFormula']);
            Route::get('design/requests', [Admin\DesignRequestController::class, 'index']);
            Route::post('design/requests/{id}/accept', [Admin\DesignRequestController::class, 'accept'])->whereNumber('id');
            Route::post('design/requests/{id}/decline', [Admin\DesignRequestController::class, 'decline'])->whereNumber('id');
        });
        // Phase 2B: CUC's structure managed by the IT admin (D29, D38, D42, L17-L22).
        Route::middleware('permission:structure.manage')->prefix('admin/structure')->group(function () {
            $s = Admin\StructureAdminController::class;
            Route::get('tree', [$s, 'tree']);
            Route::get('types', [$s, 'types']);
            Route::post('types', [$s, 'storeType']);
            Route::put('types/{type}', [$s, 'updateType'])->whereNumber('type');
            Route::post('types/{type}/retire', [$s, 'retireType'])->whereNumber('type');
            Route::post('types/{type}/restore', [$s, 'restoreType'])->whereNumber('type');
            Route::post('zones', [$s, 'storeZone']);
            Route::put('zones/{zone}', [$s, 'updateZone'])->whereNumber('zone');
            Route::post('districts', [$s, 'storeDistrict']);
            Route::put('districts/{district}', [$s, 'updateDistrict'])->whereNumber('district');
            Route::post('districts/{district}/move/preview', [$s, 'previewDistrictMove'])->whereNumber('district');
            Route::post('districts/{district}/move', [$s, 'moveDistrict'])->whereNumber('district');
            Route::post('churches', [$s, 'storeChurch']);
            Route::put('churches/{church}', [$s, 'updateChurch'])->whereNumber('church');
            Route::post('churches/{church}/move/preview', [$s, 'previewChurchMove'])->whereNumber('church');
            Route::post('churches/{church}/move', [$s, 'moveChurch'])->whereNumber('church');
            Route::post('{kind}/{id}/retire/preview', [$s, 'retirePreview'])->whereIn('kind', ['zones', 'districts', 'churches'])->whereNumber('id');
            Route::post('{kind}/{id}/retire', [$s, 'retire'])->whereIn('kind', ['zones', 'districts', 'churches'])->whereNumber('id');
            Route::post('{kind}/{id}/restore', [$s, 'restore'])->whereIn('kind', ['zones', 'districts', 'churches'])->whereNumber('id');
            Route::get('{kind}/{id}/history', [$s, 'history'])->whereIn('kind', ['zones', 'districts', 'churches', 'types'])->whereNumber('id');
        });
        Route::middleware('permission:audit.view')->group(function () {
            Route::get('admin/audit-logs', [Admin\AuditLogController::class, 'index']);
            Route::get('admin/audit-logs/actions', [Admin\AuditLogController::class, 'actions']);
            Route::get('admin/audit-logs/export.xlsx', [Admin\AuditLogController::class, 'export'])->middleware('throttle:compiled-files');
            // Phase 9 part 7 (L251): the security page, scoped like the audit log.
            Route::get('admin/security/summary', [Admin\SecurityAdminController::class, 'summary']);
            Route::get('admin/security/events', [Admin\SecurityAdminController::class, 'events']);
            Route::get('admin/roles', [Admin\SecurityAdminController::class, 'roles']);
        });
        // Phase 9 part 7 (L252, L256.19): system status, release history and the mail test.
        Route::middleware('permission:settings.manage')->group(function () {
            Route::get('admin/system/status', [Admin\SystemAdminController::class, 'status']);
            Route::get('admin/system/releases', [Admin\SystemAdminController::class, 'releases']);
            Route::post('admin/system/mail-test', [Admin\SystemAdminController::class, 'mailTest'])->middleware('throttle:mail-test');
        });
        // Phase 9 part 7 (L253): the support log.
        Route::middleware('permission:support.manage')->group(function () {
            Route::get('admin/support-issues', [Admin\SupportIssueAdminController::class, 'index']);
            Route::post('admin/support-issues', [Admin\SupportIssueAdminController::class, 'store']);
            Route::get('admin/support-issues/{issue}', [Admin\SupportIssueAdminController::class, 'show'])->whereNumber('issue');
            Route::put('admin/support-issues/{issue}', [Admin\SupportIssueAdminController::class, 'update'])->whereNumber('issue');
        });
        Route::post('admin/purge', [Admin\OpsAdminController::class, 'purge'])->middleware('permission:data.purge');

        // ---- Phase 11 (L300 to L312): the church treasurer's weekly flow and roll-ups. ----
        // The givers list (L303, D93, D47): D2 and the auditors' scope are checked in the controller.
        Route::middleware('permission:givers.view')->group(function () {
            Route::get('churches/{church}/givers', [GiverController::class, 'index'])->whereNumber('church')->middleware('throttle:giver-search');
            Route::get('churches/{church}/givers/similar', [GiverController::class, 'similar'])->whereNumber('church');
            Route::get('givers/{giver}', [GiverController::class, 'show'])->whereNumber('giver');
            Route::get('giver-merges', [GiverController::class, 'merges']);
        });
        Route::get('givers/notice', [GiverController::class, 'notice']);
        Route::middleware('permission:givers.manage')->group(function () {
            Route::post('churches/{church}/givers', [GiverController::class, 'store'])->whereNumber('church');
            Route::put('givers/{giver}', [GiverController::class, 'update'])->whereNumber('giver');
            Route::post('churches/{church}/giver-merges', [GiverController::class, 'propose'])->whereNumber('church');
            Route::post('giver-merges/{id}/withdraw', [GiverController::class, 'withdraw'])->whereNumber('id');
        });
        Route::middleware('permission:givers.merge.confirm')->group(function () {
            Route::post('giver-merges/{id}/confirm', [GiverController::class, 'confirm'])->whereNumber('id');
            Route::post('giver-merges/{id}/refuse', [GiverController::class, 'refuse'])->whereNumber('id');
        });
        // Rights requests (D47, B1): the IT admin logs; a pastor, an associate or an officer carries out.
        Route::middleware('permission:givers.rights.log')->group(function () {
            Route::post('admin/giver-rights-requests', [GiverRightsController::class, 'store']);
            Route::get('admin/giver-rights-requests', [GiverRightsController::class, 'logged']);
        });
        Route::middleware('permission:givers.rights.carry_out')->group(function () {
            Route::get('giver-rights-requests', [GiverRightsController::class, 'index']);
            Route::post('giver-rights-requests/{id}/match', [GiverRightsController::class, 'match'])->whereNumber('id');
            Route::get('giver-rights-requests/{id}/export.{format}', [GiverRightsController::class, 'export'])
                ->whereNumber('id')->whereIn('format', ['pdf', 'xlsx'])->middleware('throttle:compiled-files');
            Route::post('giver-rights-requests/{id}/correct', [GiverRightsController::class, 'correct'])->whereNumber('id');
            Route::post('giver-rights-requests/{id}/close', [GiverRightsController::class, 'close'])->whereNumber('id');
        });
        // Retention (L303.6): a system owner confirms the period.
        Route::post('admin/privacy/retention-confirmed', [Admin\PrivacyRetentionController::class, 'confirm'])->middleware('permission:system.portal');
        // Church local funds (L304.2, P49): the treasurer proposes, the district pastor decides.
        Route::get('churches/{church}/local-funds', [LocalFundController::class, 'index'])->whereNumber('church')->middleware('owner.reading');
        Route::post('churches/{church}/local-funds', [LocalFundController::class, 'store'])->whereNumber('church')->middleware('permission:reports.fill.church');
        Route::put('local-funds/{id}', [LocalFundController::class, 'update'])->whereNumber('id')->middleware('permission:reports.fill.church');
        Route::post('local-funds/{id}/approve', [LocalFundController::class, 'approve'])->whereNumber('id')->middleware('permission:reports.sign_off');
        Route::post('local-funds/{id}/refuse', [LocalFundController::class, 'refuse'])->whereNumber('id')->middleware('permission:reports.sign_off');
        Route::post('local-funds/{id}/retire', [LocalFundController::class, 'retire'])->whereNumber('id');
        // Deposit slips (L305.2): a slip's banking date and amount.
        Route::patch('attachments/{attachment}', [AttachmentController::class, 'update'])->whereNumber('attachment');
        // The Official Use record and the churches' start dates (L305.4, L307.4, B2).
        Route::middleware('permission:treasury.manage')->group(function () {
            Route::put('submissions/{submission}/conference-receipt', [TreasuryController::class, 'recordReceipt'])->whereNumber('submission');
            Route::delete('submissions/{submission}/conference-receipt', [TreasuryController::class, 'clearReceipt'])->whereNumber('submission');
            Route::put('treasury/churches/{church}/live-from', [TreasuryController::class, 'liveFrom'])->whereNumber('church');
        });
        // Church auditors (L310): assignments wait for the Executive Treasurer when the IT admin makes them (L310.2).
        Route::middleware('permission:auditors.assign')->group(function () {
            Route::get('auditor-assignments', [AuditController::class, 'assignments']);
            Route::post('auditor-assignments', [AuditController::class, 'assign']);
            Route::post('auditor-assignments/{id}/end', [AuditController::class, 'endAssignment'])->whereNumber('id');
            Route::post('auditor-assignments/{id}/confirm', [AuditController::class, 'confirmAssignment'])->whereNumber('id');
            Route::post('auditor-assignments/{id}/decline', [AuditController::class, 'declineAssignment'])->whereNumber('id');
        });
        Route::post('submissions/{submission}/findings', [AuditController::class, 'raise'])->whereNumber('submission')->middleware('permission:audit.findings.raise');
        Route::get('submissions/{submission}/findings', [AuditController::class, 'submissionFindings'])->whereNumber('submission')->middleware('owner.reading');
        Route::get('findings', [AuditController::class, 'findings'])->middleware('owner.reading');
        Route::post('findings/{id}/answer', [AuditController::class, 'answer'])->whereNumber('id')->middleware('permission:audit.findings.answer');
        Route::post('findings/{id}/confirm', [AuditController::class, 'confirm'])->whereNumber('id')->middleware('permission:audit.findings.confirm');
        Route::post('audit/periods', [AuditController::class, 'markPeriod'])->middleware('permission:audit.periods.mark');
        Route::get('audit/periods', [AuditController::class, 'periods']);
        // Final finish (L342.1): the Executive Treasurer approves or returns an auditor's mark.
        Route::middleware('permission:audit.periods.approve')->group(function () {
            Route::post('audit/periods/{id}/approve', [AuditController::class, 'approvePeriod'])->whereNumber('id');
            Route::post('audit/periods/{id}/return', [AuditController::class, 'returnPeriod'])->whereNumber('id');
        });
        // Derived reports (L308): the register (#19, D2, audited) and the analysis (#20).
        Route::get('treasury/register', [TreasuryReportController::class, 'register'])->middleware('owner.reading');
        Route::get('treasury/register.{format}', [TreasuryReportController::class, 'register'])->whereIn('format', ['pdf', 'xlsx'])->middleware('throttle:compiled-files')->middleware('owner.reading');
        Route::get('treasury/analysis', [TreasuryReportController::class, 'analysis'])->middleware('owner.reading');
        Route::get('treasury/analysis.{format}', [TreasuryReportController::class, 'analysis'])->whereIn('format', ['pdf', 'xlsx'])->middleware('throttle:compiled-files')->middleware('owner.reading');
        // The Executive Treasurer's workspace (L309, read-only) and the roll-up sums (L307).
        Route::middleware('permission:treasury.workspace')->group(function () {
            Route::get('treasury/weekly', [WorkspaceController::class, 'weekly']);
            Route::get('treasury/ledger', [WorkspaceController::class, 'ledger']);
            Route::get('treasury/exceptions', [WorkspaceController::class, 'exceptions']);
            Route::get('treasury/trust-local', [WorkspaceController::class, 'trustLocal']);
            Route::get('treasury/remittances', [WorkspaceController::class, 'remittances']);
            Route::get('treasury/reconciliation', [WorkspaceController::class, 'reconciliation']);
            Route::get('treasury/trends', [WorkspaceController::class, 'trends']);
            Route::get('treasury/statements', [WorkspaceController::class, 'statements']);
            Route::get('treasury/statements.{format}', [WorkspaceController::class, 'statements'])->whereIn('format', ['pdf', 'xlsx'])->middleware('throttle:compiled-files');
        });
        Route::get('treasury/rollups', [WorkspaceController::class, 'rollups']);
        // The audit report (L310.6): an assigned auditor, or the workspace (checked in the controller).
        Route::get('audit/churches/{church}/report.pdf', [WorkspaceController::class, 'auditReport'])->whereNumber('church')->middleware('throttle:compiled-files');
        // The auditor's visit list and church views (L310.6).
        Route::middleware('permission:audit.findings.raise|audit.periods.mark')->group(function () {
            Route::get('audit/churches', [WorkspaceController::class, 'visitList']);
            Route::get('audit/churches/{church}/weekly', [WorkspaceController::class, 'auditWeekly'])->whereNumber('church');
            Route::get('audit/churches/{church}/exceptions', [WorkspaceController::class, 'auditExceptions'])->whereNumber('church');
        });
        // ---- End of phase 11. ----
    });
});

// ---- Phase 10 (L276.2, L270.6).
// The owners' external uptime check: public, no request line, never refused for maintenance.
// L283.14: throttled inside the controller, after the database check.
Route::get('health', HealthController::class);
Route::middleware(['auth:sanctum', 'conference', 'password.changed', 'second.step', 'approved'])->group(function () {
    // The offline queue's state of this session (counts and codes only).
    Route::post('me/sync-health', [SyncHealthController::class, 'store'])->middleware('throttle:sync-health');
});
