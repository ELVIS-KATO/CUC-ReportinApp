<?php

use App\Http\Controllers\Api\V1\Admin;
use App\Http\Controllers\Api\V1\AnnouncementController;
use App\Http\Controllers\Api\V1\AttachmentController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\BackupController;
use App\Http\Controllers\Api\V1\ChurchController;
use App\Http\Controllers\Api\V1\ChurchFiguresController;
use App\Http\Controllers\Api\V1\ConfigController;
use App\Http\Controllers\Api\V1\DashboardController;
use App\Http\Controllers\Api\V1\DeviceController;
use App\Http\Controllers\Api\V1\DirectoryController;
use App\Http\Controllers\Api\V1\DistrictController;
use App\Http\Controllers\Api\V1\DistrictReportsController;
use App\Http\Controllers\Api\V1\ExportController;
use App\Http\Controllers\Api\V1\FormController;
use App\Http\Controllers\Api\V1\FormRequestController;
use App\Http\Controllers\Api\V1\FormReviewController;
use App\Http\Controllers\Api\V1\InterventionController;
use App\Http\Controllers\Api\V1\MeSummaryController;
use App\Http\Controllers\Api\V1\MyFormsController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\PaperController;
use App\Http\Controllers\Api\V1\PasswordResetController;
use App\Http\Controllers\Api\V1\RegistrationController;
use App\Http\Controllers\Api\V1\SearchController;
use App\Http\Controllers\Api\V1\StaffController;
use App\Http\Controllers\Api\V1\SubmissionController;
use App\Http\Controllers\Api\V1\TreasurerRegistrationController;
use Illuminate\Support\Facades\Route;

// Prefix /api/v1 (bootstrap/app.php). Sanctum bearer tokens for web and native alike.

Route::get('directory/registration', [DirectoryController::class, 'registration']);
// Phase 2 (L12, L16): public configuration and translations; a valid token adds the signed-in part.
Route::get('config', [ConfigController::class, 'config'])->middleware('throttle:config');
Route::get('i18n/{locale}', [ConfigController::class, 'i18n'])->where('locale', '[a-z]{2}')->middleware('throttle:config');
Route::post('auth/register', [AuthController::class, 'register'])->middleware('throttle:10,1');
Route::post('auth/login', [AuthController::class, 'login']);
Route::post('auth/forgot-password', [PasswordResetController::class, 'forgot'])->middleware('throttle:password-reset');
Route::post('auth/reset-password', [PasswordResetController::class, 'reset'])->middleware('throttle:password-reset');

Route::middleware(['auth:sanctum', 'conference'])->group(function () {
    // D76: only me (minimal), logout and the password change are open while a temporary password
    // is in force; every other signed-in route carries `password.changed` (a test checks this).
    Route::get('me', [AuthController::class, 'me']);
    Route::get('me/summary', [MeSummaryController::class, 'show'])->middleware('password.changed');
    Route::patch('me/preferences', [AuthController::class, 'updatePreferences'])->middleware('password.changed');
    Route::post('auth/logout', [AuthController::class, 'logout']);
    Route::post('auth/password', [AuthController::class, 'changePassword'])->middleware('throttle:password-change');

    Route::middleware(['password.changed', 'approved'])->group(function () {
        Route::middleware('permission:users.approve')->group(function () {
            Route::get('registrations', [RegistrationController::class, 'index']);
            Route::post('registrations/{user}/approve', [RegistrationController::class, 'approve'])->whereNumber('user');
            Route::post('registrations/{user}/reject', [RegistrationController::class, 'reject'])->whereNumber('user');
        });

        Route::get('forms', [FormController::class, 'index']);
        Route::get('forms/{form:key}', [FormController::class, 'show']);
        Route::post('forms/{form:key}/periods/{period}/draft', [SubmissionController::class, 'draft']);
        Route::get('submissions', [SubmissionController::class, 'index']);
        Route::get('reports/church-figures', [ChurchFiguresController::class, 'index']);
        Route::get('submissions/mine', [SubmissionController::class, 'mine']);
        Route::get('submissions/{submission}', [SubmissionController::class, 'show'])->whereNumber('submission');
        Route::get('submissions/{submission}/revisions', [SubmissionController::class, 'revisions'])->whereNumber('submission');
        // Phase 4 (L109, L112, D72): the paper model, verification by the printed code, fill from other reports.
        Route::get('submissions/{submission}/paper', [PaperController::class, 'paper'])->whereNumber('submission');
        Route::get('submissions/{submission}/suggestions', [PaperController::class, 'suggestions'])->whereNumber('submission');
        Route::get('verify/{token}', [PaperController::class, 'verify'])->middleware('throttle:verify');
        Route::put('submissions/{submission}', [SubmissionController::class, 'save'])->whereNumber('submission');
        Route::post('submissions/{submission}/preview', [SubmissionController::class, 'preview'])->whereNumber('submission');
        Route::post('submissions/{submission}/submit', [SubmissionController::class, 'submit'])->whereNumber('submission');
        Route::post('submissions/{submission}/return', [SubmissionController::class, 'sendBack'])->whereNumber('submission');
        Route::post('submissions/{submission}/received', [SubmissionController::class, 'received'])
            ->whereNumber('submission')->middleware('permission:reports.mark_received');
        Route::post('submissions/{submission}/attachments', [AttachmentController::class, 'store'])->whereNumber('submission');
        Route::get('attachments/{attachment}', [AttachmentController::class, 'show'])->whereNumber('attachment');
        Route::delete('attachments/{attachment}', [AttachmentController::class, 'destroy'])->whereNumber('attachment');

        // Phase 1: edits after send, edit requests, review requests and treasury sign-off.
        Route::post('submissions/{submission}/review', [SubmissionController::class, 'review'])->whereNumber('submission');
        Route::post('submissions/{submission}/edits', [SubmissionController::class, 'edit'])
            ->whereNumber('submission')->middleware('permission:reports.edit_submitted');
        Route::get('submissions/{submission}/changes', [SubmissionController::class, 'changes'])->whereNumber('submission');
        Route::post('submissions/{submission}/edit-requests', [SubmissionController::class, 'requestEdit'])
            ->whereNumber('submission')->middleware('permission:reports.request_edit');
        Route::post('submissions/{submission}/sign-off', [SubmissionController::class, 'signOff'])
            ->whereNumber('submission')->middleware('permission:reports.sign_off');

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

        Route::middleware('permission:treasurers.approve')->group(function () {
            Route::get('treasurer-registrations', [TreasurerRegistrationController::class, 'index']);
            Route::post('treasurer-registrations/{user}/approve', [TreasurerRegistrationController::class, 'approve'])->whereNumber('user');
            Route::post('treasurer-registrations/{user}/reject', [TreasurerRegistrationController::class, 'reject'])->whereNumber('user');
        });
        Route::get('staff', [StaffController::class, 'index'])->middleware('permission:staff.view');

        Route::middleware('permission:reports.export')->group(function () {
            Route::get('submissions/export.xlsx', [ExportController::class, 'listXlsx']);
            Route::get('submissions/{submission}/pdf', [ExportController::class, 'pdf'])->whereNumber('submission');
            Route::get('submissions/{submission}/xlsx', [ExportController::class, 'xlsx'])->whereNumber('submission');
            // Assembled zone exports: the forms listed in setting exports.assembled_forms (D81).
            Route::get('forms/{form:key}/periods/{period}/assembled.{format}', [ExportController::class, 'assembled'])
                ->whereNumber('period')->whereIn('format', ['pdf', 'xlsx']);
        });

        Route::get('my/forms', [MyFormsController::class, 'forms']);

        // District-first reporting: the "{Zone} · {District}" page and per-church monthly entry.
        Route::get('reports/districts', [DistrictReportsController::class, 'districts']);
        Route::get('districts/{district}/overview', [DistrictReportsController::class, 'overview'])->whereNumber('district');
        Route::get('districts/{district}/church-grid', [DistrictReportsController::class, 'churchGrid'])->whereNumber('district');
        Route::post('districts/{district}/church-grid/submit', [DistrictReportsController::class, 'submitGrid'])->whereNumber('district');
        Route::get('districts/{district}/churches/{church}/monthly', [DistrictReportsController::class, 'churchMonthly'])->whereNumber('district')->whereNumber('church');
        Route::patch('districts/{district}/churches/{church}/monthly', [DistrictReportsController::class, 'patchChurchMonthly'])->whereNumber('district')->whereNumber('church');
        Route::get('districts/{district}/quarter', [DistrictReportsController::class, 'quarter'])->whereNumber('district');
        Route::post('waivers', [DistrictReportsController::class, 'storeWaiver']);
        Route::delete('waivers/{waiver}', [DistrictReportsController::class, 'destroyWaiver'])->whereNumber('waiver');
        Route::get('dashboard', [DashboardController::class, 'show']);
        Route::get('search', [SearchController::class, 'index']);

        Route::get('notifications', [NotificationController::class, 'index']);
        Route::get('notifications/unread-count', [NotificationController::class, 'unreadCount']);
        Route::post('notifications/read-all', [NotificationController::class, 'readAll']);
        Route::post('notifications/{notification}/read', [NotificationController::class, 'read'])->whereNumber('notification');

        Route::post('devices', [DeviceController::class, 'store']);
        Route::delete('devices/{device}', [DeviceController::class, 'destroy'])->whereNumber('device');
        Route::get('push/config', [DeviceController::class, 'config']);

        Route::middleware('permission:backups.manage')->group(function () {
            Route::get('backups', [BackupController::class, 'index']);
            Route::post('backups', [BackupController::class, 'store']);
            Route::get('backups/{backup}/download', [BackupController::class, 'download'])->whereNumber('backup');
        });

        Route::get('churches', [ChurchController::class, 'index']);
        Route::post('churches', [ChurchController::class, 'store']);
        Route::put('churches/{church}', [ChurchController::class, 'update'])->whereNumber('church');
        // Phase 2B (D29, L70): officers rename a district or change its type.
        Route::put('districts/{district}', [DistrictController::class, 'update'])->whereNumber('district');

        Route::get('directory/org', [DirectoryController::class, 'org']);
        Route::get('announcements', [AnnouncementController::class, 'index']);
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
            Route::post('admin/announcements', [Admin\CommsAdminController::class, 'storeAnnouncement']);
            Route::post('admin/announcements/{announcement}/publish', [Admin\CommsAdminController::class, 'publishAnnouncement'])->whereNumber('announcement');
            Route::put('admin/announcements/{announcement}', [Admin\CommsAdminController::class, 'updateAnnouncement'])->whereNumber('announcement');
            Route::post('admin/announcements/{announcement}/hide', [Admin\CommsAdminController::class, 'hideAnnouncement'])->whereNumber('announcement');
            Route::post('admin/announcements/{announcement}/unhide', [Admin\CommsAdminController::class, 'unhideAnnouncement'])->whereNumber('announcement');
            Route::delete('admin/announcements/{announcement}', [Admin\CommsAdminController::class, 'destroyAnnouncement'])->whereNumber('announcement');
        });
        Route::post('admin/reminders', [Admin\CommsAdminController::class, 'sendReminder'])->middleware('permission:reminders.send');
        // Phase 5: the owner's review of a form version (forms.request plus owner membership, L141).
        Route::middleware('permission:forms.request')->group(function () {
            Route::get('form-reviews', [FormReviewController::class, 'index']);
            Route::get('form-reviews/{versionId}', [FormReviewController::class, 'show'])->whereNumber('versionId');
            Route::post('form-reviews/{versionId}/approve', [FormReviewController::class, 'approve'])->whereNumber('versionId');
            Route::post('form-reviews/{versionId}/request-changes', [FormReviewController::class, 'requestChanges'])->whereNumber('versionId');
            // B5 (D4, L155): the unit's requests to the IT admin, with paper scans.
            Route::get('form-requests', [FormRequestController::class, 'index']);
            Route::post('form-requests', [FormRequestController::class, 'store']);
            Route::post('form-requests/{id}/files', [FormRequestController::class, 'storeFile'])->whereNumber('id');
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
        Route::get('admin/audit-logs', [Admin\OpsAdminController::class, 'auditLogs'])->middleware('permission:audit.view');
        Route::post('admin/purge', [Admin\OpsAdminController::class, 'purge'])->middleware('permission:data.purge');
    });
});
