<?php

use App\Http\Controllers\Api\V1\AppointmentController;
use App\Http\Controllers\Api\V1\AuditController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\BranchController;
use App\Http\Controllers\Api\V1\CashSessionController;
use App\Http\Controllers\Api\V1\ClinicalController;
use App\Http\Controllers\Api\V1\CommissionController;
use App\Http\Controllers\Api\V1\DashboardController;
use App\Http\Controllers\Api\V1\FileController;
use App\Http\Controllers\Api\V1\InventoryController;
use App\Http\Controllers\Api\V1\InvoiceController;
use App\Http\Controllers\Api\V1\LabController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\OdontogramController;
use App\Http\Controllers\Api\V1\PatientController;
use App\Http\Controllers\Api\V1\PaymentController;
use App\Http\Controllers\Api\V1\PlatformController;
use App\Http\Controllers\Api\V1\PlatformSettingsController;
use App\Http\Controllers\Api\V1\PortalController;
use App\Http\Controllers\Api\V1\PrescriptionController;
use App\Http\Controllers\Api\V1\PublicController;
use App\Http\Controllers\Api\V1\ReportController;
use App\Http\Controllers\Api\V1\ServiceController;
use App\Http\Controllers\Api\V1\StaffController;
use App\Http\Controllers\Api\V1\SubscriptionController;
use App\Http\Controllers\Api\V1\TenantController;
use App\Http\Controllers\Api\V1\TreatmentPlanController;
use App\Http\Controllers\Api\V1\VisitController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::get('/health', [PublicController::class, 'health']);
    Route::get('/files/{fileObject}/signed', [FileController::class, 'signedDownload'])->middleware(['bindings', 'signed'])->name('files.signed');
    Route::get('/plans', [PublicController::class, 'plans']);

    Route::middleware('throttle:10,1')->group(function () {
        Route::post('/auth/register', [AuthController::class, 'register']);
        Route::post('/auth/login', [AuthController::class, 'login']);
        Route::post('/auth/forgot-password', [AuthController::class, 'forgotPassword']);
        Route::post('/auth/reset-password', [AuthController::class, 'resetPassword']);
        Route::post('/auth/accept-invitation', [AuthController::class, 'acceptInvitation']);
        Route::post('/portal/login', [PortalController::class, 'login']);
    });

    Route::middleware(['auth:sanctum', 'tenant', 'bindings'])->group(function () {
        Route::get('/auth/me', [AuthController::class, 'me']);
        Route::post('/auth/logout', [AuthController::class, 'logout']);
        Route::post('/auth/verify-contact', [AuthController::class, 'verifyContact']);
        Route::get('/auth/sessions', [AuthController::class, 'sessions']);
        Route::delete('/auth/sessions/{sessionId}', [AuthController::class, 'revokeSession']);
        Route::post('/auth/change-password', [AuthController::class, 'changePassword']);
        Route::get('/auth/mfa', [AuthController::class, 'mfaStatus']);
        Route::post('/auth/mfa/setup', [AuthController::class, 'mfaSetup']);
        Route::post('/auth/mfa/enable', [AuthController::class, 'mfaEnable']);
        Route::post('/auth/mfa/disable', [AuthController::class, 'mfaDisable']);
        Route::post('/auth/mfa/recovery-codes', [AuthController::class, 'mfaRecoveryCodes']);
        Route::get('/announcements', [PlatformSettingsController::class, 'activeAnnouncements']);

        Route::get('/tenant', [TenantController::class, 'show'])->middleware('perm:tenant.settings.view');
        Route::patch('/tenant', [TenantController::class, 'update'])->middleware('perm:tenant.settings.update');
        Route::patch('/tenant/settings', [TenantController::class, 'updateSettings'])->middleware('perm:tenant.settings.update');

        Route::get('/branches', [BranchController::class, 'index'])->middleware('perm:branches.view');
        Route::post('/branches', [BranchController::class, 'store'])->middleware(['perm:branches.create', 'subscription']);
        Route::get('/branches/{branch}', [BranchController::class, 'show'])->middleware('perm:branches.view');
        Route::patch('/branches/{branch}', [BranchController::class, 'update'])->middleware('perm:branches.update');
        Route::post('/branches/{branch}/archive', [BranchController::class, 'archive'])->middleware('perm:branches.archive');
        Route::put('/branches/{branch}/settings', [BranchController::class, 'updateSettings'])->middleware('perm:branches.update');

        Route::get('/services', [ServiceController::class, 'index'])->middleware('perm:tenant.settings.view');
        Route::post('/services', [ServiceController::class, 'store'])->middleware('perm:services.manage');
        Route::patch('/services/{service}', [ServiceController::class, 'update'])->middleware('perm:services.manage');
        Route::delete('/services/{service}', [ServiceController::class, 'destroy'])->middleware('perm:services.manage');

        Route::get('/rooms', [BranchController::class, 'rooms'])->middleware('perm:branches.view');
        Route::post('/rooms', [BranchController::class, 'storeRoom'])->middleware('perm:branches.update');
        Route::patch('/rooms/{room}', [BranchController::class, 'updateRoom'])->middleware('perm:branches.update');
        Route::delete('/rooms/{room}', [BranchController::class, 'destroyRoom'])->middleware('perm:branches.update');

        Route::get('/staff', [StaffController::class, 'index'])->middleware('perm:staff.view');
        Route::post('/staff/invitations', [StaffController::class, 'invite'])->middleware(['perm:staff.invite', 'subscription']);
        Route::get('/staff/invitations', [StaffController::class, 'invitations'])->middleware('perm:staff.view');
        Route::delete('/staff/invitations/{invitation}', [StaffController::class, 'revokeInvitation'])->middleware('perm:staff.invite');
        Route::get('/staff/{staffProfile}', [StaffController::class, 'show'])->middleware('perm:staff.view');
        Route::patch('/staff/{staffProfile}', [StaffController::class, 'update'])->middleware('perm:staff.update');
        Route::post('/staff/{staffProfile}/deactivate', [StaffController::class, 'deactivate'])->middleware('perm:staff.deactivate');
        Route::get('/roles', [StaffController::class, 'roles'])->middleware('perm:roles.view');
        Route::post('/roles', [StaffController::class, 'storeRole'])->middleware('perm:roles.manage');
        Route::patch('/roles/{role}', [StaffController::class, 'updateRole'])->middleware('perm:roles.manage');
        Route::delete('/roles/{role}', [StaffController::class, 'destroyRole'])->middleware('perm:roles.manage');
        Route::get('/permissions', [StaffController::class, 'permissions'])->middleware('perm:roles.view');
        Route::get('/doctors', [StaffController::class, 'doctors'])->middleware('perm:appointments.view');
        Route::put('/doctor-schedules', [StaffController::class, 'saveSchedules'])->middleware('perm:staff.update');

        Route::get('/dashboard/overview', [DashboardController::class, 'overview'])->middleware('perm:appointments.view|reports.view');

        Route::get('/patients', [PatientController::class, 'index'])->middleware('perm:patients.view');
        Route::post('/patients', [PatientController::class, 'store'])->middleware(['perm:patients.create', 'subscription']);
        Route::post('/patients/merge', [PatientController::class, 'merge'])->middleware('perm:patients.merge');
        Route::get('/patients/{patient}', [PatientController::class, 'show'])->middleware('perm:patients.view');
        Route::patch('/patients/{patient}', [PatientController::class, 'update'])->middleware('perm:patients.update');
        Route::post('/patients/{patient}/archive', [PatientController::class, 'archive'])->middleware('perm:patients.archive');
        Route::get('/patients/{patient}/statement', [PatientController::class, 'statement'])->middleware('perm:invoices.view');
        Route::get('/patients/{patient}/export', [PatientController::class, 'export'])->middleware('perm:patients.export');

        Route::get('/patients/{patient}/medical-history', [PatientController::class, 'medicalHistory'])->middleware('perm:patients.sensitive.view');
        Route::post('/patients/{patient}/medical-history', [PatientController::class, 'storeMedicalHistory'])->middleware('perm:patients.sensitive.view');
        Route::get('/patients/{patient}/allergies', [PatientController::class, 'allergies'])->middleware('perm:patients.sensitive.view');
        Route::post('/patients/{patient}/allergies', [PatientController::class, 'storeAllergy'])->middleware('perm:patients.sensitive.view');
        Route::patch('/patients/{patient}/allergies/{allergy}', [PatientController::class, 'updateAllergy'])->middleware('perm:patients.sensitive.view');
        Route::get('/patients/{patient}/medications', [PatientController::class, 'medications'])->middleware('perm:patients.sensitive.view');
        Route::post('/patients/{patient}/medications', [PatientController::class, 'storeMedication'])->middleware('perm:patients.sensitive.view');
        Route::get('/patients/{patient}/contacts', [PatientController::class, 'contacts'])->middleware('perm:patients.view');
        Route::post('/patients/{patient}/contacts', [PatientController::class, 'storeContact'])->middleware('perm:patients.update');
        Route::get('/patients/{patient}/consents', [PatientController::class, 'consents'])->middleware('perm:patients.view');
        Route::post('/patients/{patient}/consents', [PatientController::class, 'storeConsent'])->middleware('perm:patients.update');

        Route::get('/patients/{patient}/files', [FileController::class, 'patientFiles'])->middleware('perm:patients.view');
        Route::post('/patients/{patient}/files', [FileController::class, 'upload'])->middleware(['perm:patients.update', 'subscription']);
        Route::delete('/patient-files/{patientFile}', [FileController::class, 'destroy'])->middleware('perm:patients.update');
        Route::get('/files/{fileObject}/download', [FileController::class, 'download'])->middleware('perm:patients.view');
        Route::get('/files/{fileObject}/url', [FileController::class, 'temporaryUrl'])->middleware('perm:patients.view');

        Route::get('/appointments', [AppointmentController::class, 'index'])->middleware('perm:appointments.view');
        Route::post('/appointments', [AppointmentController::class, 'store'])->middleware(['perm:appointments.create', 'subscription']);
        Route::get('/appointments/{appointment}', [AppointmentController::class, 'show'])->middleware('perm:appointments.view');
        Route::patch('/appointments/{appointment}', [AppointmentController::class, 'update'])->middleware('perm:appointments.update');
        Route::post('/appointments/{appointment}/confirm', [AppointmentController::class, 'confirm'])->middleware('perm:appointments.update');
        Route::post('/appointments/{appointment}/check-in', [AppointmentController::class, 'checkIn'])->middleware('perm:appointments.check_in');
        Route::post('/appointments/{appointment}/start', [AppointmentController::class, 'start'])->middleware('perm:clinical_records.create');
        Route::post('/appointments/{appointment}/complete', [AppointmentController::class, 'complete'])->middleware('perm:appointments.update');
        Route::post('/appointments/{appointment}/no-show', [AppointmentController::class, 'noShow'])->middleware('perm:appointments.update');
        Route::post('/appointments/{appointment}/cancel', [AppointmentController::class, 'cancel'])->middleware('perm:appointments.cancel');
        Route::get('/schedule/availability', [AppointmentController::class, 'availability'])->middleware('perm:appointments.view');
        Route::get('/waitlist', [AppointmentController::class, 'waitlist'])->middleware('perm:appointments.manage_waitlist');
        Route::post('/waitlist', [AppointmentController::class, 'storeWaitlist'])->middleware('perm:appointments.manage_waitlist');
        Route::patch('/waitlist/{waitlistEntry}', [AppointmentController::class, 'updateWaitlist'])->middleware('perm:appointments.manage_waitlist');

        Route::get('/patients/{patient}/visits', [VisitController::class, 'byPatient'])->middleware('perm:clinical_records.view');
        Route::post('/visits', [VisitController::class, 'store'])->middleware(['perm:clinical_records.create', 'subscription']);
        Route::get('/visits/{visit}', [VisitController::class, 'show'])->middleware('perm:clinical_records.view');
        Route::patch('/visits/{visit}', [VisitController::class, 'update'])->middleware('perm:clinical_records.update_draft');
        Route::post('/visits/{visit}/sign', [VisitController::class, 'sign'])->middleware('perm:clinical_records.sign');
        Route::post('/visits/{visit}/close', [VisitController::class, 'close'])->middleware('perm:clinical_records.sign');
        Route::get('/visits/{visit}/amendments', [VisitController::class, 'amendments'])->middleware('perm:clinical_records.view');
        Route::post('/visits/{visit}/amendments', [VisitController::class, 'amend'])->middleware('perm:clinical_records.amend');
        Route::get('/visits/{visit}/diagnoses', [ClinicalController::class, 'diagnoses'])->middleware('perm:clinical_records.view');
        Route::post('/visits/{visit}/diagnoses', [ClinicalController::class, 'storeDiagnosis'])->middleware('perm:clinical_records.update_draft');
        Route::delete('/visits/{visit}/diagnoses/{visitDiagnosis}', [ClinicalController::class, 'destroyDiagnosis'])->middleware('perm:clinical_records.update_draft');
        Route::get('/diagnoses', [ClinicalController::class, 'dictionary'])->middleware('perm:clinical_records.view');

        Route::get('/odontogram/conditions', [OdontogramController::class, 'conditions'])->middleware('perm:odontogram.view');
        Route::get('/odontogram/teeth', [OdontogramController::class, 'teeth'])->middleware('perm:odontogram.view');
        Route::get('/patients/{patient}/odontogram', [OdontogramController::class, 'show'])->middleware('perm:odontogram.view');
        Route::get('/patients/{patient}/odontogram/history', [OdontogramController::class, 'history'])->middleware('perm:odontogram.view');
        Route::get('/patients/{patient}/odontogram/compare', [OdontogramController::class, 'compare'])->middleware('perm:odontogram.view');
        Route::post('/patients/{patient}/odontogram/events', [OdontogramController::class, 'storeEvents'])->middleware('perm:odontogram.update');
        Route::post('/visits/{visit}/odontogram/snapshot', [OdontogramController::class, 'snapshot'])->middleware('perm:odontogram.update');

        Route::get('/treatment-plans', [TreatmentPlanController::class, 'index'])->middleware('perm:treatment_plans.view');
        Route::post('/treatment-plans', [TreatmentPlanController::class, 'store'])->middleware(['perm:treatment_plans.manage', 'subscription']);
        Route::get('/treatment-plans/{treatmentPlan}', [TreatmentPlanController::class, 'show'])->middleware('perm:treatment_plans.view');
        Route::patch('/treatment-plans/{treatmentPlan}', [TreatmentPlanController::class, 'update'])->middleware('perm:treatment_plans.manage');
        Route::post('/treatment-plans/{treatmentPlan}/items', [TreatmentPlanController::class, 'storeItem'])->middleware('perm:treatment_plans.manage');
        Route::patch('/treatment-plans/{treatmentPlan}/items/{item}', [TreatmentPlanController::class, 'updateItem'])->middleware('perm:treatment_plans.manage');
        Route::delete('/treatment-plans/{treatmentPlan}/items/{item}', [TreatmentPlanController::class, 'destroyItem'])->middleware('perm:treatment_plans.manage');
        Route::post('/treatment-plans/{treatmentPlan}/approve', [TreatmentPlanController::class, 'approve'])->middleware('perm:treatment_plans.manage');
        Route::post('/treatment-plans/{treatmentPlan}/items/{item}/complete', [TreatmentPlanController::class, 'completeItem'])->middleware('perm:treatment_plans.manage');
        Route::post('/treatment-plans/{treatmentPlan}/invoice', [TreatmentPlanController::class, 'invoice'])->middleware('perm:invoices.create');

        Route::get('/prescriptions', [PrescriptionController::class, 'index'])->middleware('perm:prescriptions.view');
        Route::post('/prescriptions', [PrescriptionController::class, 'store'])->middleware(['perm:prescriptions.create', 'subscription']);
        Route::get('/prescriptions/{prescription}', [PrescriptionController::class, 'show'])->middleware('perm:prescriptions.view');
        Route::post('/prescriptions/{prescription}/cancel', [PrescriptionController::class, 'cancel'])->middleware('perm:prescriptions.cancel');

        Route::get('/invoices', [InvoiceController::class, 'index'])->middleware('perm:invoices.view');
        Route::post('/invoices', [InvoiceController::class, 'store'])->middleware(['perm:invoices.create', 'subscription']);
        Route::get('/invoices/{invoice}', [InvoiceController::class, 'show'])->middleware('perm:invoices.view');
        Route::patch('/invoices/{invoice}', [InvoiceController::class, 'update'])->middleware('perm:invoices.create');
        Route::post('/invoices/{invoice}/issue', [InvoiceController::class, 'issue'])->middleware('perm:invoices.create');
        Route::post('/invoices/{invoice}/void', [InvoiceController::class, 'void'])->middleware('perm:invoices.void');
        Route::get('/invoices/{invoice}/pdf', [InvoiceController::class, 'pdf'])->middleware('perm:invoices.view');

        Route::get('/payments', [PaymentController::class, 'index'])->middleware('perm:payments.view');
        Route::post('/payments', [PaymentController::class, 'store'])->middleware(['perm:payments.collect', 'subscription']);
        Route::get('/payments/{payment}', [PaymentController::class, 'show'])->middleware('perm:payments.view');
        Route::post('/payments/{payment}/refunds', [PaymentController::class, 'refund'])->middleware('perm:payments.refund');
        Route::get('/receipts/{receipt}', [PaymentController::class, 'receipt'])->middleware('perm:payments.view');
        Route::get('/receipts/{receipt}/pdf', [PaymentController::class, 'receiptPdf'])->middleware('perm:payments.view');

        Route::get('/cash-sessions', [CashSessionController::class, 'index'])->middleware('perm:cash_sessions.open|cash_sessions.close');
        Route::get('/cash-sessions/current', [CashSessionController::class, 'current'])->middleware('perm:cash_sessions.open|cash_sessions.close');
        Route::post('/cash-sessions/open', [CashSessionController::class, 'open'])->middleware(['perm:cash_sessions.open', 'subscription']);
        Route::get('/cash-sessions/{cashSession}', [CashSessionController::class, 'show'])->middleware('perm:cash_sessions.open|cash_sessions.close');
        Route::post('/cash-sessions/{cashSession}/close', [CashSessionController::class, 'close'])->middleware('perm:cash_sessions.close');
        Route::post('/cash-sessions/{cashSession}/movements', [CashSessionController::class, 'addMovement'])->middleware('perm:cash_sessions.close');

        Route::get('/lab-cases', [LabController::class, 'index'])->middleware(['perm:lab_cases.view', 'feature:lab']);
        Route::post('/lab-cases', [LabController::class, 'store'])->middleware(['perm:lab_cases.manage', 'feature:lab', 'subscription']);
        Route::get('/lab-cases/{labCase}', [LabController::class, 'show'])->middleware(['perm:lab_cases.view', 'feature:lab']);
        Route::patch('/lab-cases/{labCase}', [LabController::class, 'update'])->middleware(['perm:lab_cases.manage', 'feature:lab']);
        Route::post('/lab-cases/{labCase}/send', [LabController::class, 'send'])->middleware(['perm:lab_cases.manage', 'feature:lab']);
        Route::post('/lab-cases/{labCase}/receive', [LabController::class, 'receive'])->middleware(['perm:lab_cases.manage', 'feature:lab']);
        Route::get('/lab-cases/{labCase}/files', [FileController::class, 'labFiles'])->middleware(['perm:lab_cases.view', 'feature:lab']);
        Route::post('/lab-cases/{labCase}/files', [FileController::class, 'uploadLabFile'])->middleware(['perm:lab_cases.manage', 'feature:lab']);
        Route::delete('/lab-case-files/{labCaseFile}', [FileController::class, 'destroyLabFile'])->middleware(['perm:lab_cases.manage', 'feature:lab']);
        Route::get('/dental-labs', [LabController::class, 'labs'])->middleware(['perm:lab_cases.view', 'feature:lab']);
        Route::post('/dental-labs', [LabController::class, 'storeLab'])->middleware(['perm:lab_cases.manage', 'feature:lab']);

        Route::get('/inventory/items', [InventoryController::class, 'items'])->middleware(['perm:inventory.view', 'feature:inventory']);
        Route::post('/inventory/items', [InventoryController::class, 'storeItem'])->middleware(['perm:inventory.manage', 'feature:inventory']);
        Route::patch('/inventory/items/{inventoryItem}', [InventoryController::class, 'updateItem'])->middleware(['perm:inventory.manage', 'feature:inventory']);
        Route::get('/inventory/stock', [InventoryController::class, 'stock'])->middleware(['perm:inventory.view', 'feature:inventory']);
        Route::get('/inventory/movements', [InventoryController::class, 'movements'])->middleware(['perm:inventory.view', 'feature:inventory']);
        Route::post('/inventory/movements', [InventoryController::class, 'storeMovement'])->middleware(['perm:inventory.adjust', 'feature:inventory']);
        Route::get('/suppliers', [InventoryController::class, 'suppliers'])->middleware(['perm:inventory.view', 'feature:inventory']);
        Route::post('/suppliers', [InventoryController::class, 'storeSupplier'])->middleware('perm:suppliers.manage');
        Route::patch('/suppliers/{supplier}', [InventoryController::class, 'updateSupplier'])->middleware('perm:suppliers.manage');
        Route::get('/purchase-orders', [InventoryController::class, 'purchaseOrders'])->middleware(['perm:inventory.view', 'feature:inventory']);
        Route::post('/purchase-orders', [InventoryController::class, 'storePurchaseOrder'])->middleware('perm:purchases.manage');
        Route::post('/purchase-orders/{purchaseOrder}/receive', [InventoryController::class, 'receivePurchaseOrder'])->middleware('perm:purchases.manage');

        Route::get('/commissions/rules', [CommissionController::class, 'rules'])->middleware('perm:financial_reports.view|reports.view');
        Route::post('/commissions/rules', [CommissionController::class, 'storeRule'])->middleware('perm:staff.update');
        Route::patch('/commissions/rules/{rule}', [CommissionController::class, 'updateRule'])->middleware('perm:staff.update');
        Route::delete('/commissions/rules/{rule}', [CommissionController::class, 'destroyRule'])->middleware('perm:staff.update');
        Route::get('/commissions/entries', [CommissionController::class, 'entries'])->middleware('perm:financial_reports.view|reports.view');
        Route::get('/commissions/summary', [CommissionController::class, 'summary'])->middleware('perm:financial_reports.view|reports.view');
        Route::get('/commissions/payouts', [CommissionController::class, 'payouts'])->middleware('perm:financial_reports.view|reports.view');
        Route::post('/commissions/payouts', [CommissionController::class, 'storePayout'])->middleware('perm:staff.update');

        Route::get('/reports/overview', [ReportController::class, 'overview'])->middleware(['perm:reports.view', 'feature:reports']);
        Route::get('/reports/appointments', [ReportController::class, 'appointments'])->middleware(['perm:reports.view', 'feature:reports']);
        Route::get('/reports/clinical-activity', [ReportController::class, 'clinicalActivity'])->middleware(['perm:reports.view', 'feature:reports']);
        Route::get('/reports/revenue', [ReportController::class, 'revenue'])->middleware(['perm:financial_reports.view|reports.view', 'feature:reports']);
        Route::get('/reports/inventory', [ReportController::class, 'inventory'])->middleware(['perm:inventory.view', 'feature:inventory']);
        Route::post('/reports/exports', [ReportController::class, 'export'])->middleware(['perm:reports.export|financial_reports.export', 'feature:reports']);
        Route::get('/audit-logs', [AuditController::class, 'index'])->middleware('perm:audit.view');

        Route::get('/notifications', [NotificationController::class, 'index']);
        Route::post('/notifications/{notification}/read', [NotificationController::class, 'markRead']);
        Route::get('/notification-preferences', [NotificationController::class, 'preferences']);
        Route::put('/notification-preferences', [NotificationController::class, 'updatePreferences']);

        Route::get('/subscription', [SubscriptionController::class, 'show']);
        Route::get('/subscription/plans', [SubscriptionController::class, 'plans']);
        Route::post('/subscription/change-plan', [SubscriptionController::class, 'changePlan'])->middleware('perm:tenant.settings.update');
        Route::post('/subscription/cancel', [SubscriptionController::class, 'cancel'])->middleware('perm:tenant.settings.update');
        Route::get('/subscription/invoices', [SubscriptionController::class, 'invoices'])->middleware('perm:tenant.settings.view');

        Route::middleware(['platform'])->prefix('platform')->group(function () {
            Route::get('/dashboard', [PlatformController::class, 'dashboard'])->middleware('perm:platform.dashboard.view');
            Route::get('/usage', [PlatformController::class, 'usage'])->middleware('perm:platform.dashboard.view');
            Route::get('/staff', [PlatformController::class, 'staff'])->middleware('perm:platform.staff.manage');
            Route::get('/tenants', [PlatformController::class, 'tenants'])->middleware('perm:platform.tenants.view');
            Route::post('/tenants', [PlatformController::class, 'createTenant'])->middleware('perm:platform.tenants.create');
            Route::get('/tenants/{tenant}', [PlatformController::class, 'showTenant'])->middleware('perm:platform.tenants.view');
            Route::patch('/tenants/{tenant}', [PlatformController::class, 'updateTenant'])->middleware('perm:platform.tenants.create');
            Route::post('/tenants/{tenant}/suspend', [PlatformController::class, 'suspendTenant'])->middleware('perm:platform.tenants.suspend');
            Route::post('/tenants/{tenant}/activate', [PlatformController::class, 'activateTenant'])->middleware('perm:platform.tenants.activate');
            Route::get('/plans', [PlatformController::class, 'plans'])->middleware('perm:platform.plans.manage');
            Route::post('/plans', [PlatformController::class, 'storePlan'])->middleware('perm:platform.plans.manage');
            Route::patch('/plans/{plan}', [PlatformController::class, 'updatePlan'])->middleware('perm:platform.plans.manage');
            Route::get('/subscriptions', [PlatformController::class, 'subscriptions'])->middleware('perm:platform.subscriptions.manage');
            Route::patch('/subscriptions/{subscription}', [PlatformController::class, 'updateSubscription'])->middleware('perm:platform.subscriptions.manage');
            Route::post('/subscriptions/{subscription}/record-payment', [PlatformController::class, 'recordPayment'])->middleware('perm:platform.subscriptions.manage');
            Route::get('/invoices', [PlatformController::class, 'invoices'])->middleware('perm:platform.subscriptions.manage');
            Route::get('/audit-logs', [PlatformController::class, 'auditLogs'])->middleware('perm:platform.audit.view');
            Route::post('/support-access-grants', [PlatformController::class, 'createSupportGrant'])->middleware('perm:platform.support.access');
            Route::get('/support-access-grants', [PlatformController::class, 'supportGrants'])->middleware('perm:platform.support.access');
            Route::post('/support-access-grants/{grant}/revoke', [PlatformController::class, 'revokeSupportGrant'])->middleware('perm:platform.support.access');
            Route::get('/feature-flags', [PlatformSettingsController::class, 'flags'])->middleware('perm:platform.plans.manage');
            Route::post('/feature-flags', [PlatformSettingsController::class, 'storeFlag'])->middleware('perm:platform.plans.manage');
            Route::patch('/feature-flags/{flag}', [PlatformSettingsController::class, 'updateFlag'])->middleware('perm:platform.plans.manage');
            Route::get('/announcements', [PlatformSettingsController::class, 'announcements'])->middleware('perm:platform.plans.manage');
            Route::post('/announcements', [PlatformSettingsController::class, 'storeAnnouncement'])->middleware('perm:platform.plans.manage');
            Route::patch('/announcements/{announcement}', [PlatformSettingsController::class, 'updateAnnouncement'])->middleware('perm:platform.plans.manage');
            Route::delete('/announcements/{announcement}', [PlatformSettingsController::class, 'destroyAnnouncement'])->middleware('perm:platform.plans.manage');
        });

    });

    Route::middleware(['auth:sanctum', 'portal', 'bindings'])->prefix('portal')->group(function () {
        Route::get('/me', [PortalController::class, 'me']);
        Route::get('/appointments', [PortalController::class, 'appointments']);
        Route::get('/doctors', [PortalController::class, 'doctors']);
        Route::get('/services', [PortalController::class, 'services']);
        Route::post('/appointments', [PortalController::class, 'requestAppointment']);
        Route::get('/treatment-plans', [PortalController::class, 'treatmentPlans']);
        Route::post('/treatment-plans/{treatmentPlan}/decision', [PortalController::class, 'decidePlan']);
        Route::get('/invoices', [PortalController::class, 'invoices']);
        Route::get('/documents', [PortalController::class, 'documents']);
        Route::get('/files/{fileObject}/download', [PortalController::class, 'download']);
    });
});
