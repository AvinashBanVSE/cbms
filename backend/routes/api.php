<?php

use App\Http\Controllers\MainPortalConfigurationController;
use App\Http\Controllers\MainPortalOverviewController;
use App\Http\Controllers\MainPortalSessionAdministrationController;
use App\Http\Controllers\MainPortalSessionController;
use App\Http\Controllers\ProtectedConsoleInstallationController;
use App\Http\Controllers\ProtectedConsoleOperationPrerequisitesController;
use App\Http\Controllers\ProtectedConsoleOwnerHandoverController;
use App\Http\Controllers\ProtectedConsoleOwnerRecoveryController;
use App\Http\Controllers\ProtectedConsoleSessionController;
use App\Http\Controllers\ProtectedConsoleStatusController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes (Laravel 13 API-only backend)
|--------------------------------------------------------------------------
| The backend is the authoritative business and security boundary. Domain
| routes are registered here, grouped by domain, as approved Foundation
| capabilities are implemented. No web/session blade routes are served.
*/

Route::prefix('v1')->group(function (): void {
    Route::get('/health', fn () => response()->json(['status' => 'ok']));

    Route::prefix('main-portal/{target}/session')->group(function (): void {
        Route::post('/login', [MainPortalSessionController::class, 'login']);
        Route::post('/restricted-admission/options', [MainPortalSessionController::class, 'restrictedAdmissionOptions']);
        Route::post('/restricted-admission/complete', [MainPortalSessionController::class, 'completeRestrictedAdmission']);
        Route::post('/logout', [MainPortalSessionController::class, 'logout']);
        Route::post('/owner', [MainPortalSessionController::class, 'owner']);
        Route::post('/own', [MainPortalSessionController::class, 'ownSessions']);
        Route::post('/security-activity', [MainPortalSessionController::class, 'securityActivity']);
        Route::post('/logout-all', [MainPortalSessionController::class, 'logoutAll']);
        Route::post('/logout-others', [MainPortalSessionController::class, 'logoutOthers']);
        Route::post('/revoke-own', [MainPortalSessionController::class, 'revokeOwn']);
        Route::post('/report-suspicious', [MainPortalSessionController::class, 'reportSuspicious']);
    });
    Route::prefix('main-portal/{target}/sessions')->group(function (): void {
        Route::post('/view-other', [MainPortalSessionAdministrationController::class, 'viewOther']);
        Route::post('/history', [MainPortalSessionAdministrationController::class, 'history']);
        Route::post('/revoke-other', [MainPortalSessionAdministrationController::class, 'revokeOther']);
        Route::post('/bulk-revoke', [MainPortalSessionAdministrationController::class, 'bulkRevoke']);
    });
    Route::get('/main-portal/{target}/overview', [MainPortalOverviewController::class, 'show']);
    Route::post('/main-portal/{target}/configuration/session', [MainPortalConfigurationController::class, 'session']);
    Route::post('/main-portal/{target}/configuration/security', [MainPortalConfigurationController::class, 'security']);
    Route::post('/protected-console/{target}/sessions/emergency-revoke', [ProtectedConsoleSessionController::class, 'emergencyRevoke']);
    Route::post('/protected-console/{target}/owner-recovery/begin', [ProtectedConsoleOwnerRecoveryController::class, 'begin']);
    Route::post('/protected-console/{target}/owner-recovery/restore', [ProtectedConsoleOwnerRecoveryController::class, 'restore']);
    Route::post('/protected-console/{target}/owner-code', [ProtectedConsoleOwnerHandoverController::class, 'show']);
    Route::get('/protected-console/{target}/status', [ProtectedConsoleStatusController::class, 'show']);
    Route::get('/protected-console/{target}/operations/{operation}/prerequisites', [ProtectedConsoleOperationPrerequisitesController::class, 'show']);
    Route::prefix('protected-console/{target}/installation')->group(function (): void {
        Route::post('/begin', [ProtectedConsoleInstallationController::class, 'begin']);
        Route::post('/verify', [ProtectedConsoleInstallationController::class, 'verify']);
        Route::get('/status', [ProtectedConsoleInstallationController::class, 'status']);
        Route::post('/abort', [ProtectedConsoleInstallationController::class, 'abort']);
        Route::post('/reconcile-expired', [ProtectedConsoleInstallationController::class, 'reconcileExpired']);
        Route::post('/stage', [ProtectedConsoleInstallationController::class, 'stage']);
        Route::post('/stage-and-reconcile', [ProtectedConsoleInstallationController::class, 'stageAndReconcile']);
        Route::post('/owner-setup/begin', [ProtectedConsoleInstallationController::class, 'ownerBegin']);
        Route::post('/owner-setup/resume', [ProtectedConsoleInstallationController::class, 'ownerResume']);
        Route::post('/owner-setup/status', [ProtectedConsoleInstallationController::class, 'ownerStatus']);
        Route::post('/owner-setup/send-otp', [ProtectedConsoleInstallationController::class, 'ownerSendOtp']);
        Route::post('/owner-setup/prove', [ProtectedConsoleInstallationController::class, 'ownerProve']);
        Route::post('/owner-setup/establish', [ProtectedConsoleInstallationController::class, 'ownerEstablish']);
        Route::post('/owner-setup/enroll', [ProtectedConsoleInstallationController::class, 'ownerEnroll']);
        Route::post('/finalize-admission', [ProtectedConsoleInstallationController::class, 'finalizeAdmission']);
    });
});
