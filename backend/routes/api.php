<?php

use App\Dashboards\HrReports;
use App\Http\Controllers\Access\CompanySupportAccessController;
use App\Http\Controllers\Access\InvitationController;
use App\Http\Controllers\Access\ProductAccessController;
use App\Http\Controllers\Access\RoleController;
use App\Http\Controllers\Access\UserAccessController;
use App\Http\Controllers\Access\UserController;
use App\Http\Controllers\Activity\ActivityHistoryController;
use App\Http\Controllers\Activity\ActivityIntegrityController;
use App\Http\Controllers\Approvals\ApprovalController;
use App\Http\Controllers\Approvals\ApprovalInboxController;
use App\Http\Controllers\Attendance\AttendanceExceptionController;
use App\Http\Controllers\Attendance\AttendanceHistoryController;
use App\Http\Controllers\Attendance\AttendanceSettingsController;
use App\Http\Controllers\Attendance\ClockController;
use App\Http\Controllers\Attendance\CorrectionController;
use App\Http\Controllers\Attendance\ShiftAssignmentController;
use App\Http\Controllers\Attendance\ShiftChangeController;
use App\Http\Controllers\Attendance\ShiftRotationController;
use App\Http\Controllers\Attendance\WorkingHoursChangeController;
use App\Http\Controllers\Attendance\WorkShiftController;
use App\Http\Controllers\Auth\AcceptInvitationController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\MfaController;
use App\Http\Controllers\Auth\MfaSettingsController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Auth\RegisterCompanyController;
use App\Http\Controllers\Auth\SessionController;
use App\Http\Controllers\Auth\ShortSignInController;
use App\Http\Controllers\Auth\SsoController;
use App\Http\Controllers\Company\CompanyBillingController;
use App\Http\Controllers\Company\CompanyProductsController;
use App\Http\Controllers\Company\CompanyProfileController;
use App\Http\Controllers\Company\CurrentCompanyController;
use App\Http\Controllers\Company\HolidayController;
use App\Http\Controllers\Company\PayrollCountryController;
use App\Http\Controllers\Company\PreferencesController;
use App\Http\Controllers\Company\RegionalSettingsController;
use App\Http\Controllers\Company\SetupChecklistController;
use App\Http\Controllers\Company\SignInSettingsController;
use App\Http\Controllers\Contractors\ContractController;
use App\Http\Controllers\Contractors\ContractorController;
use App\Http\Controllers\Contractors\ContractorFieldController;
use App\Http\Controllers\Contractors\ContractorReportController;
use App\Http\Controllers\Contractors\InvoiceController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Employees\EmployeeChangeController;
use App\Http\Controllers\Employees\EmployeeController;
use App\Http\Controllers\Employees\EmployeeDocumentController;
use App\Http\Controllers\Employees\EmployeeImportController;
use App\Http\Controllers\Employees\SelfServiceController;
use App\Http\Controllers\Leave\LeaveBalanceController;
use App\Http\Controllers\Leave\LeaveCalendarController;
use App\Http\Controllers\Leave\LeavePolicyController;
use App\Http\Controllers\Leave\LeaveRequestController;
use App\Http\Controllers\Leave\LeaveTypeController;
use App\Http\Controllers\Leave\UnpaidLeaveController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\NotificationSettingsController;
use App\Http\Controllers\Onboarding\ActivationController;
use App\Http\Controllers\Onboarding\EmployeeOnboardingController;
use App\Http\Controllers\Onboarding\OnboardingTaskController;
use App\Http\Controllers\Onboarding\OnboardingTemplateController;
use App\Http\Controllers\Organization\DepartmentController;
use App\Http\Controllers\Organization\LocationController;
use App\Http\Controllers\Organization\TeamController;
use App\Http\Controllers\Payroll\BankExportController;
use App\Http\Controllers\Payroll\BankFormatController;
use App\Http\Controllers\Payroll\ImpactPreviewController;
use App\Http\Controllers\Payroll\MyPayslipController;
use App\Http\Controllers\Payroll\PayItemController;
use App\Http\Controllers\Payroll\PayrollEmployeeController;
use App\Http\Controllers\Payroll\PayrollGroupController;
use App\Http\Controllers\Payroll\PayrollReadinessController;
use App\Http\Controllers\Payroll\PayrollReportController;
use App\Http\Controllers\Payroll\PayrollRulesController;
use App\Http\Controllers\Payroll\PayrollRunController;
use App\Http\Controllers\Payroll\PayrollSettingsController;
use App\Http\Controllers\Payroll\PayslipController;
use App\Http\Controllers\Payroll\RunIssueController;
use App\Http\Controllers\Platform\ActivityController as PlatformActivityController;
use App\Http\Controllers\Platform\BillingAccessController as PlatformBillingAccessController;
use App\Http\Controllers\Platform\BillingController as PlatformBillingController;
use App\Http\Controllers\Platform\BillingInvoiceController as PlatformBillingInvoiceController;
use App\Http\Controllers\Platform\CompanyController as PlatformCompanyController;
use App\Http\Controllers\Platform\CompanyStatusController as PlatformCompanyStatusController;
use App\Http\Controllers\Platform\HealthController as PlatformHealthController;
use App\Http\Controllers\Platform\OverviewController as PlatformOverviewController;
use App\Http\Controllers\Platform\ProductRequestController as PlatformProductRequestController;
use App\Http\Controllers\Platform\SupportAccessController;
use App\Http\Controllers\Platform\UserController as PlatformUserController;
use App\Http\Controllers\Reports\HrReportController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\ShortApps\AccountsController;
use App\Payroll\Reports\PayrollReports;
use App\Support\Products;
use Illuminate\Support\Facades\Route;
use Laravel\Passport\Http\Controllers\AccessTokenController;

Route::post('/auth/login', [LoginController::class, 'store']);
Route::post('/auth/mfa/verify', [MfaController::class, 'verify'])->middleware('throttle:10,1');
Route::post('/auth/sso/discover', [SsoController::class, 'discover'])->middleware('throttle:20,1');
Route::post('/auth/register-company', [RegisterCompanyController::class, 'store'])->middleware('throttle:5,1');
Route::get('/invitations/accept', [AcceptInvitationController::class, 'show'])->middleware('throttle:30,1');
Route::post('/invitations/accept', [AcceptInvitationController::class, 'store'])->middleware('throttle:10,1');
Route::post('/auth/forgot-password', [PasswordResetController::class, 'sendLink'])->middleware('throttle:6,1');
Route::post('/auth/reset-password', [PasswordResetController::class, 'reset'])->middleware('throttle:6,1');

// "Sign in with Short" for other Short apps (Short Ticketing): the app's server exchanges a one-time code for tokens
// (or renews them), then reads who signed in with the access token. An app's one server calls these for all of its
// users, so the limit (per address) is far above what one person would need. The named counters keep account syncing
// from using up the sign-in allowance: limits without a name all share one counter per address.
Route::post('/oauth/token', [AccessTokenController::class, 'issueToken'])->middleware('throttle:300,1,short-sign-in');
Route::get('/oauth/userinfo', [ShortSignInController::class, 'userInfo'])->middleware(['short.app', 'throttle:120,1']);
// Signing out of an app: its server revokes its tokens, then Short HR's sign-out page ends the shared sign-in and
// asks where to send the person back.
Route::post('/oauth/revoke', [ShortSignInController::class, 'revoke'])->middleware('throttle:300,1,short-sign-in');
Route::get('/oauth/sign-out-return', [ShortSignInController::class, 'signOutReturn'])->middleware('throttle:30,1');

// Accounts API for other Short apps, app to app with the app's own token (client credentials): the companies that
// have the app's product and their people with access to it.
Route::middleware(['short.app.server', 'throttle:600,1,short-accounts'])->prefix('accounts')->group(function (): void {
    Route::get('/companies', [AccountsController::class, 'companies']);
    Route::get('/companies/{company}', [AccountsController::class, 'company']);
    Route::get('/companies/{company}/people', [AccountsController::class, 'people']);
});

Route::middleware('auth:sanctum')->group(function (): void {
    Route::get('/auth/me', [SessionController::class, 'show']);
    // The signed-in person approves sign-in to another Short app (called by Short HR's /oauth/authorize page).
    Route::post('/oauth/authorize', [ShortSignInController::class, 'authorize'])->middleware('throttle:30,1');
    Route::post('/auth/logout', [LoginController::class, 'destroy']);
    Route::post('/auth/logout-others', [LoginController::class, 'destroyOthers']);
    Route::get('/auth/sign-ins', [LoginController::class, 'activity']);
    Route::get('/auth/mfa', [MfaSettingsController::class, 'show']);
    Route::put('/auth/mfa', [MfaSettingsController::class, 'update']);

    // Short Teams operations staff only: changes.
    Route::middleware('platform:ops')->prefix('platform')->group(function (): void {
        Route::post('/companies', [PlatformCompanyController::class, 'store']);
        Route::post('/companies/{company}/suspend', [PlatformCompanyStatusController::class, 'suspend'])->whereUlid('company');
        Route::post('/companies/{company}/reactivate', [PlatformCompanyStatusController::class, 'reactivate'])->whereUlid('company');
        Route::post('/users/{user}/mfa-reset', [PlatformUserController::class, 'resetMfa'])->whereUlid('user');
        Route::post('/users/{user}/lock', [PlatformUserController::class, 'lock'])->whereUlid('user');
        Route::post('/users/{user}/unlock', [PlatformUserController::class, 'unlock'])->whereUlid('user');
    });

    // Customer billing changes: operations staff given billing rights only.
    Route::middleware(['platform:ops', 'platform.billing'])->prefix('platform')->group(function (): void {
        Route::post('/billing/plans', [PlatformBillingController::class, 'storePlan']);
        Route::put('/billing/plans/{plan}', [PlatformBillingController::class, 'updatePlan'])->whereUlid('plan');
        Route::post('/companies/{company}/subscriptions', [PlatformBillingController::class, 'storeSubscription'])->whereUlid('company');
        Route::post('/companies/{company}/subscriptions/{subscription}/end', [PlatformBillingController::class, 'endSubscription'])->whereUlid(['company', 'subscription']);
        Route::post('/companies/{company}/invoices', [PlatformBillingInvoiceController::class, 'store'])->whereUlid('company');
        Route::put('/companies/{company}/invoices/{invoice}', [PlatformBillingInvoiceController::class, 'update'])->whereUlid(['company', 'invoice']);
        Route::post('/companies/{company}/invoices/{invoice}/void', [PlatformBillingInvoiceController::class, 'void'])->whereUlid(['company', 'invoice']);
        Route::post('/companies/{company}/invoices/{invoice}/payment', [PlatformBillingInvoiceController::class, 'recordPayment'])->whereUlid(['company', 'invoice']);
        Route::delete('/companies/{company}/invoices/{invoice}/payment', [PlatformBillingInvoiceController::class, 'undoPayment'])->whereUlid(['company', 'invoice']);
        Route::post('/billing/access/{user}', [PlatformBillingAccessController::class, 'grant'])->whereUlid('user');
        Route::delete('/billing/access/{user}', [PlatformBillingAccessController::class, 'revoke'])->whereUlid('user');
        Route::post('/product-requests/{productRequest}/handle', [PlatformProductRequestController::class, 'handle'])->whereUlid('productRequest');
    });

    // Staff console: any Short Teams staff role (ops or support) can view.
    Route::middleware('platform')->prefix('platform')->group(function (): void {
        Route::get('/overview', [PlatformOverviewController::class, 'show']);
        Route::get('/companies', [PlatformCompanyController::class, 'index']);
        Route::get('/companies/{company}', [PlatformCompanyController::class, 'show'])->whereUlid('company');
        Route::get('/users', [PlatformUserController::class, 'index']);
        Route::get('/users/{user}', [PlatformUserController::class, 'show'])->whereUlid('user');
        Route::get('/activity', [PlatformActivityController::class, 'index']);
        Route::get('/activity/export', [PlatformActivityController::class, 'export']);
        Route::get('/health', [PlatformHealthController::class, 'show']);
        Route::get('/billing', [PlatformBillingController::class, 'overview']);
        Route::get('/billing/plans', [PlatformBillingController::class, 'plans']);
        Route::get('/billing/access', [PlatformBillingAccessController::class, 'index']);
        Route::get('/billing/invoices', [PlatformBillingInvoiceController::class, 'index']);
        Route::get('/companies/{company}/invoices', [PlatformBillingInvoiceController::class, 'forCompany'])->whereUlid('company');
        Route::get('/companies/{company}/subscriptions', [PlatformBillingController::class, 'subscriptions'])->whereUlid('company');
        Route::get('/product-requests', [PlatformProductRequestController::class, 'index']);
        Route::get('/companies/directory', [PlatformCompanyController::class, 'index']);
        Route::get('/support-access', [SupportAccessController::class, 'index']);
        Route::post('/support-access', [SupportAccessController::class, 'store'])->middleware('throttle:20,1');
        Route::post('/support-access/{grant}/end', [SupportAccessController::class, 'end']);
    });

    // Suite-wide company pages: the shared account (company, people, roles, sign-in, history, products, billing),
    // open whichever Short products the company has.
    Route::middleware('company')->group(function (): void {
        // Who the person is in this company: roles, permissions and the products the company uses.
        Route::get('/company', [CurrentCompanyController::class, 'show']);

        // Company profile and sign-in controls
        Route::middleware('permission:company.settings.view,company.settings.manage')->group(function (): void {
            Route::get('/company/profile', [CompanyProfileController::class, 'show']);
            Route::get('/company/sign-in-settings', [SignInSettingsController::class, 'show']);
        });
        Route::middleware('permission:company.settings.manage')->group(function (): void {
            Route::put('/company/profile', [CompanyProfileController::class, 'update']);
            Route::put('/company/sign-in-settings', [SignInSettingsController::class, 'update']);
        });

        // Activity history
        Route::get('/activity/integrity', ActivityIntegrityController::class)->middleware('permission:activity.view');
        Route::get('/activity', [ActivityHistoryController::class, 'index'])->middleware('permission:activity.view');
        Route::get('/activity/export', [ActivityHistoryController::class, 'export'])->middleware('permission:activity.view');

        // Users with access to the company
        Route::get('/users', [UserController::class, 'index'])->middleware('permission:users.view,users.manage');
        Route::get('/invitations', [InvitationController::class, 'index'])->middleware('permission:users.view,users.manage');
        Route::get('/support-access', [CompanySupportAccessController::class, 'index'])->middleware('permission:users.view,users.manage');
        Route::middleware('permission:users.manage')->group(function (): void {
            Route::post('/invitations', [InvitationController::class, 'store']);
            Route::post('/invitations/{invitation}/resend', [UserAccessController::class, 'resendInvitation']);
            Route::delete('/invitations/{invitation}', [UserAccessController::class, 'revokeInvitation']);
            Route::post('/users/{membership}/roles', [UserAccessController::class, 'addRole']);
            Route::delete('/users/{membership}/roles/{assignment}', [UserAccessController::class, 'removeRole']);
            Route::post('/users/{membership}/suspend', [UserAccessController::class, 'suspend']);
            Route::post('/users/{membership}/reactivate', [UserAccessController::class, 'reactivate']);
            Route::post('/users/{membership}/remove', [UserAccessController::class, 'remove']);
            Route::post('/support-access/{grant}/revoke', [CompanySupportAccessController::class, 'revoke']);
        });

        // Roles and permissions
        Route::get('/roles', [RoleController::class, 'index'])->middleware('permission:users.view,users.manage,roles.manage');
        Route::middleware('permission:roles.manage')->group(function (): void {
            Route::post('/roles', [RoleController::class, 'store']);
            Route::put('/roles/{role}', [RoleController::class, 'update']);
        });

        // The company's own plan and invoices: company administrators only.
        Route::get('/company/billing', [CompanyBillingController::class, 'show'])->middleware('permission:company.settings.manage');
        // The company's Short products, and requests to add or drop one: company administrators only.
        Route::middleware('permission:company.settings.manage')->group(function (): void {
            Route::get('/company/products', [CompanyProductsController::class, 'index']);
            Route::post('/company/products/{product}/requests', [CompanyProductsController::class, 'storeRequest'])->whereIn('product', Products::OFFERED);
            Route::post('/company/product-requests/{request}/withdraw', [CompanyProductsController::class, 'withdrawRequest'])->whereUlid('request');
        });
        // Who may use each product other than Short HR.
        Route::get('/company/products/{product}/access', [ProductAccessController::class, 'index'])
            ->whereIn('product', Products::PER_PERSON)->middleware('permission:users.view,users.manage');
        Route::post('/company/products/{product}/access', [ProductAccessController::class, 'update'])
            ->whereIn('product', Products::PER_PERSON)->middleware('permission:users.manage');
    });

    // Short HR itself: only for companies that may use Short HR (Company::canUse).
    Route::middleware(['company', 'product:hr'])->group(function (): void {
        Route::get('/search', SearchController::class)->middleware('throttle:60,1');
        Route::get('/dashboard/hr', [DashboardController::class, 'hr'])->middleware('permission:employees.view,employees.manage');
        // In-product notifications (each person's own)
        Route::get('/notifications', [NotificationController::class, 'index']);
        Route::get('/notifications/count', [NotificationController::class, 'count']);
        Route::post('/notifications/read-all', [NotificationController::class, 'readAll']);
        Route::post('/notifications/{notification}/read', [NotificationController::class, 'read'])->whereUlid('notification');
        Route::get('/me/notification-preferences', [NotificationSettingsController::class, 'mine']);
        Route::put('/me/notification-preferences', [NotificationSettingsController::class, 'updateMine']);
        Route::get('/company/notification-settings', [NotificationSettingsController::class, 'show'])->middleware('permission:company.settings.view,company.settings.manage');
        Route::put('/company/notification-settings', [NotificationSettingsController::class, 'update'])->middleware('permission:company.settings.manage');

        Route::get('/dashboard/payroll', [DashboardController::class, 'payroll'])->middleware('permission:payroll.view,payroll.run,payroll.settings.manage');
        Route::get('/dashboard/manager', [DashboardController::class, 'manager'])->middleware('permission:employees.view,leave.approve,attendance.view');
        Route::get('/dashboard/me', [DashboardController::class, 'employee'])->middleware('permission:self.profile.view');

        // Company setup
        Route::middleware('permission:company.settings.view,company.settings.manage')->group(function (): void {
            Route::get('/company/setup-checklist', [SetupChecklistController::class, 'show']);
            Route::get('/company/regional-settings', [RegionalSettingsController::class, 'show']);
            Route::get('/company/preferences', [PreferencesController::class, 'show']);
            Route::get('/company/payroll-countries', [PayrollCountryController::class, 'show']);
        });

        Route::middleware('permission:company.settings.manage')->group(function (): void {
            Route::put('/company/regional-settings', [RegionalSettingsController::class, 'update']);
            Route::put('/company/preferences', [PreferencesController::class, 'update']);
            Route::post('/company/preferences/skip', [PreferencesController::class, 'skip']);
            Route::put('/company/payroll-countries', [PayrollCountryController::class, 'update']);

            Route::apiResource('locations', LocationController::class)->only(['store', 'update', 'destroy']);
            Route::apiResource('departments', DepartmentController::class)->only(['store', 'update', 'destroy']);
            Route::apiResource('teams', TeamController::class)->only(['store', 'update', 'destroy']);
        });

        // Work shift, late grace period and holidays: owners and HR (attendance settings).
        Route::get('/attendance/settings', [AttendanceSettingsController::class, 'show'])->middleware('permission:attendance.manage,company.settings.manage');
        Route::put('/attendance/settings', [AttendanceSettingsController::class, 'update'])->middleware('permission:attendance.manage,company.settings.manage');
        Route::get('/company/holidays', [HolidayController::class, 'index'])->middleware('permission:attendance.view,attendance.manage,company.settings.view,company.settings.manage');
        Route::post('/company/holidays', [HolidayController::class, 'store'])->middleware('permission:attendance.manage,company.settings.manage');
        Route::delete('/company/holidays/{holiday}', [HolidayController::class, 'destroy'])->middleware('permission:attendance.manage,company.settings.manage')->whereUlid('holiday');

        // Lists used by forms and filters across the app.
        Route::middleware('permission:company.settings.view,company.settings.manage,employees.view,users.view')->group(function (): void {
            Route::get('/locations', [LocationController::class, 'index']);
            Route::get('/departments', [DepartmentController::class, 'index']);
            Route::get('/teams', [TeamController::class, 'index']);
        });

        // Self-service
        Route::middleware('permission:self.profile.view')->prefix('me')->group(function (): void {
            Route::get('/profile', [SelfServiceController::class, 'show']);
            Route::post('/update-requests', [SelfServiceController::class, 'requestUpdate'])->middleware('throttle:10,1');
            Route::post('/update-requests/{request}/withdraw', [SelfServiceController::class, 'withdraw']);
        });
        Route::get('/employees/{employee}/update-requests', [SelfServiceController::class, 'index'])->whereUlid('employee');
        Route::post('/update-requests/{request}/review', [SelfServiceController::class, 'review'])->middleware('permission:employees.manage');

        // Employees
        Route::get('/employees', [EmployeeController::class, 'index'])->middleware('permission:employees.view,employees.manage');
        Route::get('/employees/export', [EmployeeController::class, 'export'])->middleware('permission:employees.view,employees.manage');
        Route::get('/employees/{employee}', [EmployeeController::class, 'show'])->whereUlid('employee');
        Route::put('/employees/{employee}', [EmployeeChangeController::class, 'updateDetails'])->whereUlid('employee');
        Route::post('/employees/{employee}/changes', [EmployeeChangeController::class, 'recordChange'])->whereUlid('employee');
        Route::post('/employees/{employee}/status', [EmployeeChangeController::class, 'changeStatus'])->whereUlid('employee');
        Route::get('/employees/{employee}/documents', [EmployeeDocumentController::class, 'index'])->whereUlid('employee');
        Route::post('/employees/{employee}/documents', [EmployeeDocumentController::class, 'store'])->whereUlid('employee')->middleware('throttle:30,1');
        Route::get('/employees/{employee}/documents/{document}/download', [EmployeeDocumentController::class, 'download'])->whereUlid(['employee', 'document']);
        Route::delete('/employees/{employee}/documents/{document}', [EmployeeDocumentController::class, 'destroy'])->whereUlid(['employee', 'document']);
        Route::put('/employees/{employee}/payroll-details', [EmployeeChangeController::class, 'updatePayrollDetails'])->whereUlid('employee');
        Route::get('/employees/form-options', [EmployeeController::class, 'formOptions'])->middleware('permission:employees.manage,payroll.settings.manage');
        Route::post('/employees', [EmployeeController::class, 'store'])->middleware('permission:employees.manage');

        // Employee import
        Route::middleware('permission:employees.import')->prefix('employee-imports')->group(function (): void {
            Route::get('/columns', [EmployeeImportController::class, 'columns']);
            Route::get('/template', [EmployeeImportController::class, 'template']);
            Route::post('/', [EmployeeImportController::class, 'store'])->middleware('throttle:20,1');
            Route::get('/{import}', [EmployeeImportController::class, 'show'])->whereUlid('import');
            Route::post('/{import}/cancel', [EmployeeImportController::class, 'cancel'])->whereUlid('import');
            Route::post('/{import}/validate', [EmployeeImportController::class, 'revalidate'])->whereUlid('import');
            Route::patch('/{import}/rows/{row}', [EmployeeImportController::class, 'updateRow'])->whereUlid('import')->whereNumber('row');
            Route::post('/{import}/rows/{row}/toggle', [EmployeeImportController::class, 'toggleRow'])->whereUlid('import')->whereNumber('row');
            Route::get('/{import}/errors', [EmployeeImportController::class, 'errors'])->whereUlid('import');
            Route::post('/{import}/confirm', [EmployeeImportController::class, 'confirm'])->whereUlid('import');
            Route::get('/', [EmployeeImportController::class, 'index']);
        });

        // Onboarding
        Route::middleware('permission:onboarding.manage')->prefix('onboarding')->group(function (): void {
            Route::get('/templates', [OnboardingTemplateController::class, 'index']);
            Route::post('/templates', [OnboardingTemplateController::class, 'store']);
            Route::put('/templates/{template}', [OnboardingTemplateController::class, 'update']);
            Route::post('/templates/{template}/default', [OnboardingTemplateController::class, 'makeDefault']);
            Route::delete('/templates/{template}', [OnboardingTemplateController::class, 'destroy']);
            Route::get('/employees', [OnboardingTaskController::class, 'overview']);
            Route::post('/employees/{employee}/start', [OnboardingTaskController::class, 'start'])->whereUlid('employee');
            Route::get('/employees/{employee}/activation', [ActivationController::class, 'show'])->whereUlid('employee');
            Route::post('/employees/{employee}/activate', [ActivationController::class, 'activate'])->whereUlid('employee')->middleware('permission:employees.manage');
        });
        Route::get('/onboarding/employees/{employee}/tasks', [OnboardingTaskController::class, 'forEmployee'])->whereUlid('employee');
        Route::get('/onboarding/my-tasks', [OnboardingTaskController::class, 'mine']);
        Route::patch('/onboarding/tasks/{task}', [OnboardingTaskController::class, 'update']);
        Route::get('/onboarding/tasks/{task}/submission', [EmployeeOnboardingController::class, 'submission']);
        Route::post('/onboarding/tasks/{task}/review', [EmployeeOnboardingController::class, 'review']);
        Route::get('/me/onboarding', [EmployeeOnboardingController::class, 'mine']);
        Route::post('/me/onboarding/tasks/{task}', [EmployeeOnboardingController::class, 'submit'])->middleware('throttle:20,1');

        // Approvals (shared by leave, attendance, invoices and payroll)
        // HR reports
        Route::middleware('permission:reports.hr.view')->group(function (): void {
            Route::get('/reports/hr', [HrReportController::class, 'options']);
            Route::get('/reports/hr/{type}', [HrReportController::class, 'show'])->whereIn('type', array_keys(HrReports::TYPES));
            Route::get('/reports/hr/{type}/export', [HrReportController::class, 'export'])->whereIn('type', array_keys(HrReports::TYPES));
        });

        Route::get('/approvals', [ApprovalInboxController::class, 'index']);
        Route::get('/approvals/assignees', [ApprovalInboxController::class, 'assignees']);
        Route::get('/approvals/{approval}', [ApprovalController::class, 'show'])->whereUlid('approval');
        Route::post('/approvals/{approval}/decide', [ApprovalController::class, 'decide'])->whereUlid('approval');
        Route::post('/approvals/{approval}/info', [ApprovalController::class, 'provideInfo'])->whereUlid('approval');
        Route::post('/approvals/{approval}/reassign', [ApprovalController::class, 'reassign'])->whereUlid('approval');

        // Leave
        Route::get('/leave/types', [LeaveTypeController::class, 'index']);
        Route::get('/me/leave/balances', [LeaveBalanceController::class, 'mine'])->middleware('permission:self.leave.request');
        Route::middleware('permission:self.leave.request')->group(function (): void {
            Route::get('/me/leave/requests', [LeaveRequestController::class, 'mine']);
            Route::post('/me/leave/requests', [LeaveRequestController::class, 'storeMine'])->middleware('throttle:20,1');
            Route::post('/me/leave/requests/{leaveRequest}', [LeaveRequestController::class, 'updateMine'])->whereUlid('leaveRequest');
            Route::post('/me/leave/requests/{leaveRequest}/cancel', [LeaveRequestController::class, 'cancelMine'])->whereUlid('leaveRequest');
        });
        Route::post('/leave/days-preview', [LeaveRequestController::class, 'preview']);
        Route::get('/leave/unpaid', UnpaidLeaveController::class)->middleware('permission:payroll.run,payroll.view,leave.balances.manage');
        Route::get('/leave/calendar', [LeaveCalendarController::class, 'month'])->middleware('permission:leave.requests.view,leave.approve,self.leave.request');
        Route::get('/leave/employees/{employee}/requests', [LeaveCalendarController::class, 'history'])->whereUlid('employee');
        Route::get('/leave/requests/{leaveRequest}/context', [LeaveRequestController::class, 'context'])->whereUlid('leaveRequest');
        Route::post('/leave/requests/{leaveRequest}/cancel', [LeaveRequestController::class, 'cancelFor'])->whereUlid('leaveRequest')->middleware('permission:leave.balances.manage');
        Route::get('/leave/requests', [LeaveRequestController::class, 'index'])->middleware('permission:leave.requests.view,leave.approve');
        Route::post('/leave/employees/{employee}/requests', [LeaveRequestController::class, 'storeFor'])->whereUlid('employee')->middleware('permission:leave.balances.manage');
        Route::get('/leave/employees/{employee}/balances', [LeaveBalanceController::class, 'forEmployee'])->whereUlid('employee');
        Route::get('/leave/balances', [LeaveBalanceController::class, 'overview'])->middleware('permission:leave.requests.view,leave.balances.manage');
        Route::post('/leave/balances/adjustments', [LeaveBalanceController::class, 'adjust'])->middleware('permission:leave.balances.manage');
        Route::middleware('permission:leave.policies.manage')->prefix('leave')->group(function (): void {
            Route::post('/types', [LeaveTypeController::class, 'store']);
            Route::put('/types/{leaveType}', [LeaveTypeController::class, 'update']);
            Route::post('/types/starters', [LeaveTypeController::class, 'addStarters']);
            Route::get('/policies', [LeavePolicyController::class, 'index']);
            Route::post('/policies', [LeavePolicyController::class, 'store']);
            Route::post('/policies/{policy}/versions', [LeavePolicyController::class, 'newVersion']);
            Route::get('/policies/preview', [LeavePolicyController::class, 'preview']);
        });

        // Attendance
        Route::middleware('permission:self.attendance.clock')->prefix('me/clock')->group(function (): void {
            Route::get('/', [ClockController::class, 'show']);
            Route::post('/in', [ClockController::class, 'in'])->middleware('throttle:20,1');
            Route::post('/out', [ClockController::class, 'out'])->middleware('throttle:20,1');
            Route::post('/break/start', [ClockController::class, 'breakStart'])->middleware('throttle:20,1');
            Route::post('/break/end', [ClockController::class, 'breakEnd'])->middleware('throttle:20,1');
        });

        Route::get('/me/attendance', [AttendanceHistoryController::class, 'mine'])->middleware('permission:self.attendance.clock');
        Route::middleware('permission:self.attendance.clock')->group(function (): void {
            Route::get('/me/attendance/corrections', [CorrectionController::class, 'mine']);
            Route::post('/me/attendance/corrections', [CorrectionController::class, 'store'])->middleware('throttle:20,1');
        });
        Route::get('/attendance/records', [AttendanceHistoryController::class, 'index'])->middleware('permission:attendance.view,attendance.manage');
        Route::get('/attendance/exceptions', AttendanceExceptionController::class)->middleware('permission:attendance.view,attendance.manage');
        Route::get('/attendance/corrections', [CorrectionController::class, 'index'])->middleware('permission:attendance.view,attendance.corrections.approve');
        Route::get('/attendance/records/{record}/corrections', [CorrectionController::class, 'history'])->whereUlid('record');
        Route::get('/attendance/employees/{employee}', [AttendanceHistoryController::class, 'forEmployee'])->whereUlid('employee');

        // Shifts, rotations and assignments: people who manage shift schedules (or attendance); everyone reads the shift list (for requests).
        Route::get('/attendance/shifts', [WorkShiftController::class, 'index'])->middleware('permission:self.attendance.clock,attendance.view,attendance.manage,attendance.shifts.manage');
        Route::middleware('permission:attendance.shifts.manage,attendance.manage')->prefix('attendance')->group(function (): void {
            Route::post('/shifts', [WorkShiftController::class, 'store']);
            Route::put('/shifts/{shift}', [WorkShiftController::class, 'update'])->whereUlid('shift');
            Route::delete('/shifts/{shift}', [WorkShiftController::class, 'destroy'])->whereUlid('shift');
            Route::get('/rotations', [ShiftRotationController::class, 'index']);
            Route::post('/rotations', [ShiftRotationController::class, 'store']);
            Route::put('/rotations/{rotation}', [ShiftRotationController::class, 'update'])->whereUlid('rotation');
            Route::delete('/rotations/{rotation}', [ShiftRotationController::class, 'destroy'])->whereUlid('rotation');
            Route::post('/shift-assignments/preview', [ShiftAssignmentController::class, 'preview']);
            Route::post('/shift-assignments', [ShiftAssignmentController::class, 'store']);
            Route::patch('/shift-assignments/{assignment}', [ShiftAssignmentController::class, 'end'])->whereUlid('assignment');
            Route::delete('/shift-assignments/{assignment}', [ShiftAssignmentController::class, 'destroy'])->whereUlid('assignment');
        });
        Route::get('/attendance/schedule', [ShiftAssignmentController::class, 'schedule'])->middleware('permission:attendance.view,attendance.manage,attendance.shifts.manage');
        Route::get('/attendance/shift-assignments', [ShiftAssignmentController::class, 'index'])->middleware('permission:self.attendance.clock,attendance.view,attendance.manage,attendance.shifts.manage');
        Route::get('/me/shifts', [ShiftAssignmentController::class, 'mine'])->middleware('permission:self.attendance.clock');

        // Shift and working-hours change requests: by the employee, or for them by their manager or HR.
        Route::middleware('permission:self.attendance.clock,attendance.view,attendance.manage')->group(function (): void {
            Route::get('/me/shift-changes', [ShiftChangeController::class, 'mine']);
            Route::post('/shift-changes', [ShiftChangeController::class, 'store'])->middleware('throttle:20,1');
            Route::post('/shift-changes/{change}/cancel', [ShiftChangeController::class, 'cancel'])->whereUlid('change');
            Route::post('/shift-changes/{change}/withdraw', [ShiftChangeController::class, 'withdraw'])->whereUlid('change');
            Route::get('/me/working-hours-changes', [WorkingHoursChangeController::class, 'mine']);
            Route::post('/working-hours-changes', [WorkingHoursChangeController::class, 'store'])->middleware('throttle:20,1');
            Route::post('/working-hours-changes/{change}/cancel', [WorkingHoursChangeController::class, 'cancel'])->whereUlid('change');
        });
        Route::get('/attendance/shift-changes', [ShiftChangeController::class, 'index'])->middleware('permission:attendance.view,attendance.manage');

        // Contractors
        Route::middleware('permission:contractors.view,contractors.manage')->group(function (): void {
            Route::get('/contractors', [ContractorController::class, 'index']);
            Route::get('/contractors/{contractor}', [ContractorController::class, 'show'])->whereUlid('contractor');
            Route::get('/contractor-contracts/upcoming', [ContractController::class, 'upcoming']);
            Route::get('/contractor-invoices', [InvoiceController::class, 'all']);
            Route::get('/contractor-invoices/export', [ContractorReportController::class, 'invoices']);
            Route::get('/contractors/export', [ContractorReportController::class, 'contractors']);
            Route::get('/contractors/{contractor}/contracts', [ContractController::class, 'index'])->whereUlid('contractor');
            Route::get('/contractors/{contractor}/contracts/{contract}/signed', [ContractController::class, 'download'])->whereUlid(['contractor', 'contract']);
            Route::get('/contractors/{contractor}/invoices', [InvoiceController::class, 'index'])->whereUlid('contractor');
            Route::get('/contractors/{contractor}/invoices/{invoice}/attachment', [InvoiceController::class, 'download'])->whereUlid(['contractor', 'invoice']);
        });
        Route::middleware('permission:contractors.manage')->group(function (): void {
            Route::post('/contractors', [ContractorController::class, 'store']);
            Route::put('/contractors/{contractor}', [ContractorController::class, 'update'])->whereUlid('contractor');
            Route::put('/contractor-fields', [ContractorFieldController::class, 'update']);
            Route::post('/contractors/{contractor}/contracts', [ContractController::class, 'store'])->whereUlid('contractor');
            Route::post('/contractors/{contractor}/contracts/{contract}', [ContractController::class, 'update'])->whereUlid(['contractor', 'contract']);
            Route::post('/contractors/{contractor}/invoices', [InvoiceController::class, 'store'])->whereUlid('contractor');
            Route::post('/contractors/{contractor}/invoices/{invoice}', [InvoiceController::class, 'update'])->whereUlid(['contractor', 'invoice']);
            Route::post('/contractors/{contractor}/invoices/{invoice}/status', [InvoiceController::class, 'move'])->whereUlid(['contractor', 'invoice']);
            Route::post('/contractors/{contractor}/invoices/{invoice}/payment', [InvoiceController::class, 'pay'])->whereUlid(['contractor', 'invoice']);
        });
        Route::middleware('permission:contractors.invoices.approve')->group(function (): void {
            Route::post('/contractors/{contractor}/invoices/{invoice}/review', [InvoiceController::class, 'review'])->whereUlid(['contractor', 'invoice']);
        });

        // Payroll
        Route::middleware('permission:self.payslips.view')->group(function (): void {
            Route::get('/me/payslips', [MyPayslipController::class, 'index']);
            Route::get('/me/payslips/{payslip}', [MyPayslipController::class, 'show'])->whereUlid('payslip');
        });
        Route::middleware('permission:payslips.manage,payroll.view')->group(function (): void {
            Route::get('/payroll/payslips', [PayslipController::class, 'index']);
            Route::get('/payroll/payslips/{payslip}', [PayslipController::class, 'show'])->whereUlid('payslip');
            Route::get('/payroll/runs/{run}/payslips', [PayslipController::class, 'forRun'])->whereUlid('run');
        });
        Route::middleware('permission:payroll.view,payroll.settings.manage')->group(function (): void {
            Route::get('/payroll/settings', [PayrollSettingsController::class, 'index']);
            Route::get('/payroll/groups', [PayrollGroupController::class, 'index']);
            Route::get('/payroll/groups/{group}', [PayrollGroupController::class, 'members'])->whereUlid('group');
            Route::get('/payroll/employees', [PayrollEmployeeController::class, 'index']);
            Route::get('/payroll/readiness', PayrollReadinessController::class);
            Route::get('/payroll/rules', PayrollRulesController::class);
            Route::get('/payroll/runs', [PayrollRunController::class, 'index']);
            Route::get('/payroll/runs/periods', [PayrollRunController::class, 'periods']);
            Route::get('/payroll/runs/{run}', [PayrollRunController::class, 'show'])->whereUlid('run');
            Route::get('/payroll/runs/{run}/issues', [RunIssueController::class, 'index'])->whereUlid('run');
            Route::get('/payroll/runs/{run}/comparison', [PayrollRunController::class, 'comparison'])->whereUlid('run');
            Route::get('/payroll/runs/{run}/changes', [PayrollRunController::class, 'changes'])->whereUlid('run');
            Route::get('/payroll/employees/{employee}', [PayrollEmployeeController::class, 'show'])->whereUlid('employee');
            Route::get('/payroll/employees/{employee}/pay-items', [PayItemController::class, 'index'])->whereUlid('employee');
            Route::post('/payroll/employees/{employee}/impact-preview', ImpactPreviewController::class)->whereUlid('employee');
            // Changes are checked in the controller (payroll settings and salary access).
            Route::post('/payroll/employees/{employee}/pay-items', [PayItemController::class, 'store'])->whereUlid('employee');
            Route::put('/payroll/employees/{employee}/pay-items/{item}', [PayItemController::class, 'update'])->whereUlid(['employee', 'item']);
            Route::post('/payroll/employees/{employee}/pay-items/{item}/change', [PayItemController::class, 'change'])->whereUlid(['employee', 'item']);
            Route::post('/payroll/employees/{employee}/pay-items/{item}/end', [PayItemController::class, 'end'])->whereUlid(['employee', 'item']);
            Route::delete('/payroll/employees/{employee}/pay-items/{item}', [PayItemController::class, 'destroy'])->whereUlid(['employee', 'item']);
        });
        Route::middleware('permission:payroll.settings.manage')->group(function (): void {
            Route::put('/payroll/settings/{country}', [PayrollSettingsController::class, 'update'])->where('country', '[A-Z]{2}');
            Route::post('/payroll/groups', [PayrollGroupController::class, 'store']);
            Route::put('/payroll/groups/{group}', [PayrollGroupController::class, 'update'])->whereUlid('group');
            Route::delete('/payroll/groups/{group}', [PayrollGroupController::class, 'destroy'])->whereUlid('group');
            Route::post('/payroll/groups/{group}/members', [PayrollGroupController::class, 'assign'])->whereUlid('group');
            Route::delete('/payroll/groups/{group}/members/{employee}', [PayrollGroupController::class, 'unassign'])->whereUlid(['group', 'employee']);
            Route::post('/payroll/bank-formats', [BankFormatController::class, 'store']);
            Route::put('/payroll/bank-formats/{format}', [BankFormatController::class, 'update'])->whereUlid('format');
            Route::delete('/payroll/bank-formats/{format}', [BankFormatController::class, 'destroy'])->whereUlid('format');
        });
        Route::get('/payroll/bank-formats', [BankFormatController::class, 'index'])->middleware('permission:payroll.view,payroll.settings.manage,payroll.export');
        Route::middleware('permission:payroll.reports.view')->group(function (): void {
            Route::get('/payroll/reports', [PayrollReportController::class, 'options']);
            Route::get('/payroll/reports/filing-summary', [PayrollReportController::class, 'filingSummary']);
            Route::get('/payroll/reports/filing-summary/download', [PayrollReportController::class, 'downloadFilingSummary']);
            Route::get('/payroll/reports/{type}', [PayrollReportController::class, 'show'])->whereIn('type', array_keys(PayrollReports::TYPES));
            Route::get('/payroll/reports/{type}/download', [PayrollReportController::class, 'download'])->whereIn('type', array_keys(PayrollReports::TYPES));
        });
        Route::middleware('permission:payroll.export')->group(function (): void {
            Route::get('/payroll/bank-exports', [BankExportController::class, 'index']);
            Route::get('/payroll/bank-exports/{export}/download', [BankExportController::class, 'download'])->whereUlid('export');
            Route::post('/payroll/bank-exports/{export}/payment', [BankExportController::class, 'recordPayment'])->whereUlid('export');
            Route::get('/payroll/runs/{run}/bank-file', [BankExportController::class, 'preview'])->whereUlid('run');
            Route::post('/payroll/runs/{run}/bank-exports', [BankExportController::class, 'store'])->whereUlid('run');
        });
        Route::middleware('permission:payroll.run')->group(function (): void {
            Route::post('/payroll/runs', [PayrollRunController::class, 'store']);
            Route::post('/payroll/runs/{run}/cancel', [PayrollRunController::class, 'cancel'])->whereUlid('run');
            Route::post('/payroll/runs/{run}/calculate', [PayrollRunController::class, 'calculate'])->whereUlid('run');
            Route::post('/payroll/runs/{run}/refresh', [PayrollRunController::class, 'refresh'])->whereUlid('run');
            Route::post('/payroll/runs/{run}/submit-review', [PayrollRunController::class, 'submitForReview'])->whereUlid('run');
            Route::post('/payroll/runs/{run}/corrections', [PayrollRunController::class, 'correct'])->whereUlid('run');
            Route::post('/payroll/runs/{run}/issues/review', [RunIssueController::class, 'review'])->whereUlid('run');
            Route::post('/payroll/runs/{run}/issues/unreview', [RunIssueController::class, 'unreview'])->whereUlid('run');
        });
        Route::middleware('permission:payroll.run,payroll.approve')->group(function (): void {
            Route::post('/payroll/runs/{run}/second-review', [PayrollRunController::class, 'secondReview'])->whereUlid('run');
        });
        Route::middleware('permission:payroll.approve')->group(function (): void {
            Route::post('/payroll/runs/{run}/approve', [PayrollRunController::class, 'approve'])->whereUlid('run');
        });
    });
});
