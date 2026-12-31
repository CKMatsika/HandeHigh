<?php

use App\Http\Controllers\Admin\AcademicReportController;
use App\Http\Controllers\Admin\AccountController;
use App\Http\Controllers\Admin\AccountMappingController;
use App\Http\Controllers\Admin\AttendanceController;
use App\Http\Controllers\Admin\BankReconciliationController;
use App\Http\Controllers\Admin\BankStudentPaymentAllocationController;
use App\Http\Controllers\Admin\BillController;
use App\Http\Controllers\Admin\BulkDocumentPrintController;
use App\Http\Controllers\Admin\BudgetController;
use App\Http\Controllers\Admin\CommunicationController;
use App\Http\Controllers\Admin\CreditNoteController;
use App\Http\Controllers\Admin\CurrencyController;
use App\Http\Controllers\Admin\CurriculumController;
use App\Http\Controllers\Admin\CustomerController;
use App\Http\Controllers\Admin\DebtorCreditorReportController;
use App\Http\Controllers\Admin\EnrollmentController;
use App\Http\Controllers\Admin\FeeStructureController;
use App\Http\Controllers\Admin\FinancialReportController;
use App\Http\Controllers\Admin\InterbankTransferController;
use App\Http\Controllers\Admin\InvoiceController;
use App\Http\Controllers\Admin\JournalBatchController;
use App\Http\Controllers\Admin\PaymentController;
use App\Http\Controllers\Admin\PaymentMethodController;
use App\Http\Controllers\Admin\PerformanceReportController;
use App\Http\Controllers\Admin\ProjectController;
use App\Http\Controllers\Admin\ReceiptController;
use App\Http\Controllers\Admin\SchoolClassController;
use App\Http\Controllers\Admin\SchoolController;
use App\Http\Controllers\Admin\SchoolProfileController;
use App\Http\Controllers\Admin\StatementController;
use App\Http\Controllers\Admin\StudentController as AdminStudentController;
use App\Http\Controllers\Admin\SubjectController;
use App\Http\Controllers\Admin\VendorController;
use App\Http\Controllers\Admin\YearEndProcessController;
use App\Http\Controllers\Admin\KioskTillController;
use App\Http\Controllers\Admin\KioskStockTakeController;
use App\Http\Controllers\Admin\StudentReconciliationController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Portal\LibrarianController;
use App\Http\Controllers\Portal\ParentController;
use App\Http\Controllers\Portal\StudentController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return redirect()->route('login');
});

Route::get('/login', [LoginController::class, 'showLoginForm'])->name('login');
Route::post('/login', [LoginController::class, 'login']);
Route::post('/logout', [LoginController::class, 'logout'])->name('logout');

// Public Mobile App Install & Welcome Hubs (QR Code destinations)
Route::get('/app/parent', [\App\Http\Controllers\MobileAppController::class, 'parentHub'])->name('app.parent');
Route::get('/app/teacher', [\App\Http\Controllers\MobileAppController::class, 'teacherHub'])->name('app.teacher');

// Parent First-Time Activation (Registered Mobile Number + Child's Surname -> Create Password)
Route::get('/parent/activate', [\App\Http\Controllers\Auth\ParentActivationController::class, 'showForm'])->name('parent.activate');
Route::post('/parent/activate/verify', [\App\Http\Controllers\Auth\ParentActivationController::class, 'verify'])->name('parent.activate.verify');
Route::post('/parent/activate/complete', [\App\Http\Controllers\Auth\ParentActivationController::class, 'complete'])->name('parent.activate.complete');
Route::post('/parent/activate/reset', [\App\Http\Controllers\Auth\ParentActivationController::class, 'resetStep'])->name('parent.activate.reset');

// Dedicated school logo streaming endpoint (accessible for branding, document printing, parent receipts)
Route::get('/schools/{school}/logo', [SchoolProfileController::class, 'streamLogo'])->name('schools.logo');

Route::middleware(['auth'])->group(function () {
    Route::post('/assistant/page-guide', [\App\Http\Controllers\PageGuideController::class, 'guide'])
        ->middleware('throttle:30,1')
        ->name('assistant.page-guide');
    Route::post('/assistant/extract-photo', [\App\Http\Controllers\PageGuideController::class, 'extractFromPhoto'])
        ->middleware('throttle:15,1')
        ->name('assistant.extract-photo');
    Route::get('/assistant/report/{token}', [\App\Http\Controllers\PageGuideController::class, 'showReport'])
        ->name('assistant.report.show');
    Route::get('/assistant/report/{token}/csv', [\App\Http\Controllers\PageGuideController::class, 'downloadReportCsv'])
        ->name('assistant.report.csv');
    Route::get('/notifications/feed', [\App\Http\Controllers\NotificationFeedController::class, 'feed'])
        ->name('notifications.feed');
    Route::post('/notifications/mark-read', [\App\Http\Controllers\NotificationFeedController::class, 'markRead'])
        ->name('notifications.mark-read');
    Route::get('/password/first-login', [\App\Http\Controllers\Auth\FirstLoginPasswordController::class, 'show'])->name('password.first-login');
    Route::post('/password/first-login', [\App\Http\Controllers\Auth\FirstLoginPasswordController::class, 'update'])->name('password.first-login.update');

    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard')->middleware('tenant');

    Route::middleware(['tenant'])->prefix('admin/student-reconciliation')->name('admin.student-reconciliation.')->group(function () {
        Route::get('/', [StudentReconciliationController::class, 'index'])->name('index')->middleware('permission:student-reconciliation.view');
        Route::get('/hardcopy', [\App\Http\Controllers\Admin\HardcopyRegisterReconciliationController::class, 'index'])->name('hardcopy')->middleware('permission:student-reconciliation.view');
        Route::post('/hardcopy/{student}/toggle', [\App\Http\Controllers\Admin\HardcopyRegisterReconciliationController::class, 'toggleTick'])->name('hardcopy.toggle')->middleware('permission:student-reconciliation.view');
        Route::post('/hardcopy/{student}/update-row', [\App\Http\Controllers\Admin\HardcopyRegisterReconciliationController::class, 'updateRow'])->name('hardcopy.update-row')->middleware('permission:student-reconciliation.view');
        Route::get('/hardcopy/search-missing', [\App\Http\Controllers\Admin\HardcopyRegisterReconciliationController::class, 'searchMissing'])->name('hardcopy.search-missing')->middleware('permission:student-reconciliation.view');
        Route::post('/hardcopy/{student}/pull', [\App\Http\Controllers\Admin\HardcopyRegisterReconciliationController::class, 'pullStudent'])->name('hardcopy.pull')->middleware('permission:student-reconciliation.view');
        Route::post('/hardcopy/quick-add', [\App\Http\Controllers\Admin\HardcopyRegisterReconciliationController::class, 'quickAdd'])->name('hardcopy.quick-add')->middleware('permission:student-reconciliation.view');
        Route::get('/hardcopy/enrichment-template', [\App\Http\Controllers\Admin\HardcopyRegisterReconciliationController::class, 'downloadEnrichmentTemplate'])->name('hardcopy.enrichment-template')->middleware('permission:student-reconciliation.view');
        Route::post('/hardcopy/enrichment-import', [\App\Http\Controllers\Admin\HardcopyRegisterReconciliationController::class, 'importEnrichmentCsv'])->name('hardcopy.enrichment-import')->middleware('permission:student-reconciliation.view');
        Route::post('/hardcopy/enrichment-review/accept', [\App\Http\Controllers\Admin\HardcopyRegisterReconciliationController::class, 'acceptEnrichmentRow'])->name('hardcopy.enrichment-accept')->middleware('permission:student-reconciliation.view');
        Route::post('/hardcopy/enrichment-review/dismiss', [\App\Http\Controllers\Admin\HardcopyRegisterReconciliationController::class, 'dismissEnrichmentRow'])->name('hardcopy.enrichment-dismiss')->middleware('permission:student-reconciliation.view');
        Route::post('/hardcopy/move-to-holding', [\App\Http\Controllers\Admin\HardcopyRegisterReconciliationController::class, 'moveUntickedToHolding'])->name('hardcopy.move-to-holding')->middleware('permission:student-reconciliation.view');
        Route::post('/hardcopy/holding/{student}/resolve', [\App\Http\Controllers\Admin\HardcopyRegisterReconciliationController::class, 'resolveHolding'])->name('hardcopy.holding.resolve')->middleware('permission:student-reconciliation.view');
        Route::get('/create', [StudentReconciliationController::class, 'create'])->name('create')->middleware('permission:student-reconciliation.upload');
        Route::post('/', [StudentReconciliationController::class, 'store'])->name('store')->middleware('permission:student-reconciliation.upload');
        Route::get('/{batch}', [StudentReconciliationController::class, 'show'])->name('show')->middleware('permission:student-reconciliation.view');
        Route::get('/{batch}/print', [StudentReconciliationController::class, 'print'])->name('print')->middleware('permission:student-reconciliation.view');
        Route::post('/{batch}/findings/{finding}/review', [StudentReconciliationController::class, 'review'])->name('review')->middleware('permission:student-reconciliation.review');
        Route::get('/{batch}/export', [StudentReconciliationController::class, 'export'])->name('export')->middleware('permission:student-reconciliation.export');
    });

    // Kiosk access is permission-scoped so cashier accounts do not need broad admin roles.
    Route::middleware(['tenant'])->prefix('admin/kiosk')->name('admin.kiosk.')->group(function () {
        Route::get('/cashier', [KioskTillController::class, 'dashboard'])->name('cashier')->middleware('permission:kiosk.cashier.access|kiosk.backoffice.view');
        Route::post('/tills/open', [KioskTillController::class, 'open'])->name('tills.open')->middleware('permission:kiosk.till.open');
        Route::post('/tills/{session}/close', [KioskTillController::class, 'close'])->name('tills.close')->middleware('permission:kiosk.till.close');
        Route::get('/tills/{session}/z-reading', [KioskTillController::class, 'reading'])->name('z-reading')->middleware('permission:kiosk.z-readings.view|kiosk.till.close');
        Route::get('/stock-takes', [KioskStockTakeController::class, 'index'])->name('stock-takes.index')->middleware('permission:kiosk.stock-takes.view');
        Route::get('/stock-takes/create', [KioskStockTakeController::class, 'create'])->name('stock-takes.create')->middleware('permission:kiosk.stock-takes.create');
        Route::post('/stock-takes', [KioskStockTakeController::class, 'store'])->name('stock-takes.store')->middleware('permission:kiosk.stock-takes.create');
        Route::post('/stock-takes/{take}/approve', [KioskStockTakeController::class, 'approve'])->name('stock-takes.approve')->middleware('permission:kiosk.stock-takes.approve');
        Route::get('/', [\App\Http\Controllers\Admin\KioskController::class, 'index'])->name('index')->middleware('permission:kiosk.backoffice.view');
        Route::get('/products', [\App\Http\Controllers\Admin\KioskController::class, 'products'])->name('products')->middleware('permission:kiosk.products.view');
        Route::get('/stock-movements', [\App\Http\Controllers\Admin\KioskController::class, 'stockMovements'])->name('stock-movements')->middleware('permission:kiosk.stock.view');
        Route::post('/products', [\App\Http\Controllers\Admin\KioskController::class, 'storeProduct'])->name('products.store')->middleware('permission:kiosk.products.manage');
        Route::put('/products/{product}', [\App\Http\Controllers\Admin\KioskController::class, 'updateProduct'])->name('products.update')->middleware('permission:kiosk.products.manage');
        Route::get('/pos', [\App\Http\Controllers\Admin\KioskController::class, 'pos'])->name('pos')->middleware('permission:kiosk.cashier.access|kiosk.backoffice.view');
        Route::post('/sales', [\App\Http\Controllers\Admin\KioskController::class, 'storeSale'])->name('sales.store')->middleware('permission:kiosk.sales.create');
        Route::get('/sales/{sale}', [\App\Http\Controllers\Admin\KioskController::class, 'showSale'])->name('sales.show')->middleware('permission:kiosk.sales.view|kiosk.cashier.access');
    });

    // SDA Portal Routes (for committee members)
    Route::middleware(['auth', 'tenant'])->prefix('sda')->name('sda.')->group(function () {
        // Main SDA dashboard - redirects based on role
        Route::get('/dashboard', [App\Http\Controllers\Sda\SdaController::class, 'dashboard'])->name('dashboard');

        // Role-specific dashboards
        Route::get('/chairman/dashboard', [App\Http\Controllers\Sda\SdaController::class, 'chairmanDashboard'])->name('chairman.dashboard');
        Route::get('/secretary/dashboard', [App\Http\Controllers\Sda\SdaController::class, 'secretaryDashboard'])->name('secretary.dashboard');
        Route::get('/finance/dashboard', [App\Http\Controllers\Sda\SdaController::class, 'financeDashboard'])->name('finance.dashboard');
        Route::get('/procurement/dashboard', [App\Http\Controllers\Sda\SdaController::class, 'procurementDashboard'])->name('procurement.dashboard');
        Route::get('/member/dashboard', [App\Http\Controllers\Sda\SdaController::class, 'memberDashboard'])->name('member.dashboard');

        // SDA Meetings
        Route::resource('meetings', App\Http\Controllers\Sda\SdaMeetingController::class)->only(['index', 'show', 'create', 'store']);
        Route::post('meetings/{meeting}/attendance', [App\Http\Controllers\Sda\SdaMeetingController::class, 'recordAttendance'])->name('meetings.attendance');

        // SDA Minutes
        Route::resource('minutes', App\Http\Controllers\Sda\SdaMinuteController::class)->only(['index', 'show', 'create', 'store', 'edit', 'update']);
        Route::post('minutes/{minute}/submit', [App\Http\Controllers\Sda\SdaMinuteController::class, 'submit'])->name('minutes.submit');
        Route::post('minutes/{minute}/approve', [App\Http\Controllers\Sda\SdaMinuteController::class, 'approve'])->name('minutes.approve');
        Route::post('minutes/{minute}/publish', [App\Http\Controllers\Sda\SdaMinuteController::class, 'publish'])->name('minutes.publish');

        // SDA Resolutions
        Route::resource('resolutions', App\Http\Controllers\Sda\SdaResolutionController::class)->only(['index', 'show', 'create', 'store', 'edit', 'update']);
        Route::post('resolutions/{resolution}/second', [App\Http\Controllers\Sda\SdaResolutionController::class, 'second'])->name('resolutions.second');
        Route::post('resolutions/{resolution}/implement', [App\Http\Controllers\Sda\SdaResolutionController::class, 'implement'])->name('resolutions.implement');

        // SDA Reports
        Route::resource('reports', App\Http\Controllers\Sda\SdaReportController::class)->only(['index', 'show', 'create', 'store', 'edit', 'update']);
        Route::post('reports/{report}/submit', [App\Http\Controllers\Sda\SdaReportController::class, 'submit'])->name('reports.submit');
        Route::get('reports/{report}/download', [App\Http\Controllers\Sda\SdaReportController::class, 'download'])->name('reports.download');

        // SDA Tasks
        Route::resource('tasks', App\Http\Controllers\Sda\SdaTaskController::class)->only(['index', 'show', 'create', 'store', 'edit', 'update']);
        Route::post('tasks/{task}/start', [App\Http\Controllers\Sda\SdaTaskController::class, 'start'])->name('tasks.start');
        Route::post('tasks/{task}/complete', [App\Http\Controllers\Sda\SdaTaskController::class, 'complete'])->name('tasks.complete');
        Route::post('tasks/{task}/cancel', [App\Http\Controllers\Sda\SdaTaskController::class, 'cancel'])->name('tasks.cancel');
    });

    // Role-specific dashboards use their own permission checks.
    Route::middleware(['tenant'])->prefix('admin')->name('admin.')->group(function () {
        Route::get('dashboard/headmaster', [\App\Http\Controllers\Admin\DashboardController::class, 'headmaster'])
            ->name('dashboard.headmaster')->middleware('permission:dashboard.headmaster');
        Route::get('dashboard/deputy-headmaster', [\App\Http\Controllers\Admin\DashboardController::class, 'deputyHeadmaster'])
            ->name('dashboard.deputy-headmaster')->middleware('permission:dashboard.deputy-headmaster');
        Route::get('dashboard/accounts-clerk', [\App\Http\Controllers\Admin\DashboardController::class, 'accountsClerk'])
            ->name('dashboard.accounts-clerk')->middleware('permission:dashboard.accounts-clerk');
        Route::get('dashboard/bursar', [\App\Http\Controllers\Admin\DashboardController::class, 'bursar'])
            ->name('dashboard.bursar')->middleware('permission:dashboard.bursar');
        Route::get('dashboard/procurement-officer', [\App\Http\Controllers\Admin\DashboardController::class, 'procurementOfficer'])
            ->name('dashboard.procurement-officer')->middleware('permission:dashboard.procurement-officer');
        Route::get('dashboard/stores-manager', [\App\Http\Controllers\Admin\DashboardController::class, 'storesManager'])
            ->name('dashboard.stores-manager');
        Route::get('dashboard/drilldown', [\App\Http\Controllers\Admin\DashboardController::class, 'drilldown'])
            ->name('dashboard.drilldown');
    });

    // School provisioning is system-level and requires a super-admin tenant exemption.
    Route::middleware(['role:super-admin'])
        ->prefix('admin')
        ->name('admin.')
        ->group(function () {
            Route::resource('schools', SchoolController::class)->except(['show']);
        });

    Route::middleware(['tenant', 'role:super-admin|school-admin|headmaster|deputy-headmaster|bursar|accountant|accounts-clerk|procurement-officer'])
        ->prefix('admin')
        ->name('admin.')
        ->group(function () {
            Route::get('quick-search', [\App\Http\Controllers\Admin\QuickSearchController::class, 'search'])->name('quick-search');
            Route::get('app-access', [\App\Http\Controllers\Admin\AppAccessController::class, 'index'])->name('app-access.index');
            Route::post('app-access/guardians/{guardian}/reset', [\App\Http\Controllers\Admin\AppAccessController::class, 'resetGuardianAccess'])->name('app-access.guardian-reset');
            Route::get('finance/health-check', [\App\Http\Controllers\Admin\FinanceHealthController::class, 'index'])->name('finance.health-check');
            Route::post('finance/health-check/recalculate-balances', [\App\Http\Controllers\Admin\FinanceHealthController::class, 'recalculateInvoiceBalances'])->name('finance.health-check.recalculate');
            // School Profile, Identity & Branding Management
            Route::get('funding', [\App\Http\Controllers\Admin\SponsorFundingController::class,'index'])->name('funding.index');
            Route::post('funding/sponsors', [\App\Http\Controllers\Admin\SponsorFundingController::class,'sponsor'])->name('funding.sponsors');
            Route::post('funding/sponsors/{fundingSponsor}/mapping', [\App\Http\Controllers\Admin\SponsorFundingController::class,'mapping'])->name('funding.mapping');
            Route::get('funding/template', [\App\Http\Controllers\Admin\SponsorFundingController::class,'template'])->name('funding.template');
            Route::post('funding/import', [\App\Http\Controllers\Admin\SponsorFundingController::class,'upload'])->name('funding.import');
            Route::get('funding/batches/{claimBatch}', [\App\Http\Controllers\Admin\SponsorFundingController::class,'batch'])->name('funding.batch');
            Route::post('funding/batches/{claimBatch}/rows/{row}', [\App\Http\Controllers\Admin\SponsorFundingController::class,'review'])->name('funding.review');
            Route::post('funding/batches/{claimBatch}/approve', [\App\Http\Controllers\Admin\SponsorFundingController::class,'approveBatch'])->name('funding.batch.approve');
            Route::post('funding/claims/{fundingClaim}/recognition', [\App\Http\Controllers\Admin\SponsorFundingController::class,'recognize'])->name('funding.claim.recognition');
            Route::post('funding/claims/{fundingClaim}/recognition/approve', [\App\Http\Controllers\Admin\SponsorFundingController::class,'approveRecognition'])->name('funding.claim.recognition.approve');
            Route::post('funding/settlements', [\App\Http\Controllers\Admin\SponsorFundingController::class,'prepareSettlement'])->name('funding.settlements');
            Route::post('funding/settlements/{sponsorSettlement}/approve', [\App\Http\Controllers\Admin\SponsorFundingController::class,'approveSettlement'])->name('funding.settlement.approve');
            Route::post('funding/corrections', [\App\Http\Controllers\Admin\SponsorFundingController::class,'correction'])->name('funding.corrections');
            Route::post('funding/corrections/{fundingApproval}/approve', [\App\Http\Controllers\Admin\SponsorFundingController::class,'approveCorrection'])->name('funding.correction.approve');
            Route::get('funding/reports', [\App\Http\Controllers\Admin\SponsorFundingController::class,'reports'])->name('funding.reports');
            Route::get('students/{student}/scholarships', [\App\Http\Controllers\Admin\ScholarshipController::class, 'index'])->name('students.scholarships');
            Route::post('students/{student}/scholarships', [\App\Http\Controllers\Admin\ScholarshipController::class, 'store'])->name('students.scholarships.store');
            Route::put('students/{student}/scholarships/{scholarship}', [\App\Http\Controllers\Admin\ScholarshipController::class, 'update'])->name('students.scholarships.update');
            Route::post('students/{student}/scholarship-mapping', [\App\Http\Controllers\Admin\ScholarshipController::class, 'mapping'])->name('students.scholarships.mapping');
            Route::post('students/{student}/scholarships/{scholarship}/approve', [\App\Http\Controllers\Admin\ScholarshipController::class, 'approve'])->name('students.scholarships.approve');
            Route::post('students/{student}/scholarships/{scholarship}/close', [\App\Http\Controllers\Admin\ScholarshipController::class, 'close'])->name('students.scholarships.close');
            Route::post('students/{student}/scholarships/{scholarship}/apply', [\App\Http\Controllers\Admin\ScholarshipController::class, 'apply'])->name('students.scholarships.apply');
            Route::post('students/{student}/scholarship-applications/{application}/reverse', [\App\Http\Controllers\Admin\ScholarshipController::class, 'reverse'])->name('students.scholarships.reverse');
            Route::post('students/{student}/scholarship-applications/{application}/sponsor-receipt', [\App\Http\Controllers\Admin\ScholarshipController::class, 'receiveSponsor'])->name('students.scholarships.sponsor-receipt');
            Route::post('students/{student}/sponsor-receipts/{scholarshipReceipt}/reverse', [\App\Http\Controllers\Admin\ScholarshipController::class, 'reverseSponsor'])->name('students.scholarships.sponsor-receipt.reverse');
            Route::get('school/profile', [SchoolProfileController::class, 'edit'])->name('school.profile');
            Route::match(['put', 'patch', 'post'], 'school/profile', [SchoolProfileController::class, 'update'])->name('school.profile.update');

            Route::get('enrollments/{enrollment}/print', [EnrollmentController::class, 'print'])->name('enrollments.print')->middleware('can:view,enrollment');
            Route::get('enrollments/bulk-create', [EnrollmentController::class, 'bulkCreate'])->name('enrollments.bulk-create');
            Route::post('enrollments/bulk-store', [EnrollmentController::class, 'bulkStore'])->name('enrollments.bulk-store');
            Route::get('enrollments/template', [EnrollmentController::class, 'downloadTemplate'])->name('enrollments.template');
            Route::resource('enrollments', EnrollmentController::class)->only(['index', 'create', 'store', 'show', 'edit', 'update', 'destroy'])
                ->middlewareFor('show', 'can:view,enrollment')
                ->middlewareFor(['edit', 'update'], 'can:update,enrollment')
                ->middlewareFor('destroy', 'can:delete,enrollment');

            Route::prefix('admissions')->name('admissions.')->group(function () {
                Route::get('/', [\App\Http\Controllers\Admin\AdmissionApplicationController::class, 'index'])->name('index')->middleware('permission:admissions.view');
                Route::get('/create', [\App\Http\Controllers\Admin\AdmissionApplicationController::class, 'create'])->name('create')->middleware('permission:admissions.create');
                Route::post('/', [\App\Http\Controllers\Admin\AdmissionApplicationController::class, 'store'])->name('store')->middleware('permission:admissions.create');
                Route::get('/{admissionApplication}', [\App\Http\Controllers\Admin\AdmissionApplicationController::class, 'show'])->name('show')->middleware('permission:admissions.view');
                Route::post('/{admissionApplication}/decision', [\App\Http\Controllers\Admin\AdmissionApplicationController::class, 'decide'])->name('decision')->middleware('permission:admissions.review');
                Route::post('/{admissionApplication}/enroll', [\App\Http\Controllers\Admin\AdmissionApplicationController::class, 'enroll'])->name('enroll')->middleware('permission:admissions.enroll');
                Route::post('/{admissionApplication}/documents', [\App\Http\Controllers\Admin\AdmissionApplicationController::class, 'uploadDocument'])->name('documents.store')->middleware('permission:admissions.review');
                Route::get('/{admissionApplication}/documents/{document}', [\App\Http\Controllers\Admin\AdmissionApplicationController::class, 'downloadDocument'])->name('documents.download')->middleware('permission:admissions.view');
            });

            Route::get('fees/print', [FeeStructureController::class, 'print'])->name('fees.print');
            Route::post('fees/sync-hande', [FeeStructureController::class, 'syncHandeSchedule'])->name('fees.sync-hande');
            Route::get('fees/{fee}', [FeeStructureController::class, 'show'])->name('fees.show')->middleware('can:view,fee');
            Route::resource('fees', FeeStructureController::class)->only(['index', 'store', 'update', 'destroy'])
                ->middlewareFor(['update'], 'can:update,fee')
                ->middlewareFor('destroy', 'can:delete,fee');

            Route::get('invoices/bulk-print', [BulkDocumentPrintController::class, 'index'])->name('invoices.bulk-print');
            Route::get('invoices/bulk-print/output', [BulkDocumentPrintController::class, 'print'])->name('invoices.bulk-print.output');
            Route::get('invoices/bulk-create', [InvoiceController::class, 'bulkCreate'])->name('invoices.bulk.create');
            Route::post('invoices/bulk-store', [InvoiceController::class, 'bulkStore'])->name('invoices.bulk.store');
            Route::get('invoices/auto-generate', [InvoiceController::class, 'autoGenerate'])->name('invoices.auto-generate');
            Route::post('invoices/process-auto-generate', [InvoiceController::class, 'processAutoGenerate'])->name('invoices.process-auto-generate');
            Route::post('invoices/bulk-destroy', [InvoiceController::class, 'bulkDestroy'])->name('invoices.bulk-destroy');
            Route::get('invoices/{invoice}/print', [InvoiceController::class, 'print'])->name('invoices.print')->middleware('can:view,invoice');
            Route::post('invoices/{invoice}/cancel', [InvoiceController::class, 'cancel'])->name('invoices.cancel')->middleware('can:update,invoice');
            Route::resource('invoices', InvoiceController::class)
                ->middlewareFor(['show'], 'can:view,invoice')
                ->middlewareFor(['edit', 'update'], 'can:update,invoice')
                ->middlewareFor('destroy', 'can:delete,invoice');
            Route::get('invoices/{invoice}/payments/create', [PaymentController::class, 'create'])->name('payments.create');
            Route::post('invoices/{invoice}/payments', [PaymentController::class, 'store'])->name('payments.store');
            Route::post('invoices/{invoice}/apply-advance', [PaymentController::class, 'applyAdvance'])->name('invoices.apply-advance');
            Route::get('payments/advance/create', [PaymentController::class, 'createAdvance'])->name('payments.advance.create');
            Route::post('payments/advance', [PaymentController::class, 'storeAdvance'])->name('payments.advance.store');
            Route::get('payments/{payment}/receipt', [PaymentController::class, 'receipt'])->name('payments.receipt');
            Route::get('payments/{payment}/receipt-mopse', [PaymentController::class, 'receiptMopse'])->name('payments.receipt-mopse');
            Route::get('students/{student}/statement', [StatementController::class, 'create'])->name('students.statement.create')->middleware('can:view,student');
            Route::post('students/{student}/statement', [StatementController::class, 'show'])->name('students.statement.show')->middleware('can:view,student');
            Route::get('students/{student}/statement/print', [StatementController::class, 'print'])->name('students.statement.print')->middleware('can:view,student');
            Route::get('students/{student}/statement/download', [StatementController::class, 'download'])->name('students.statement.download')->middleware('can:view,student');
            Route::post('students/{student}/statement/email', [StatementController::class, 'email'])->name('students.statement.email')->middleware('can:view,student');

            // Student Lifecycle Management
            Route::get('students/get-beds', [AdminStudentController::class, 'getBeds'])->name('students.get-beds');
            Route::post('students/{student}/assign-house', [AdminStudentController::class, 'assignHouse'])->name('students.assign-house');
            Route::get('students/{student}/manage-subjects', [AdminStudentController::class, 'manageSubjects'])->name('students.manage-subjects');
            Route::post('students/{student}/add-subject', [AdminStudentController::class, 'addSubject'])->name('students.add-subject');
            Route::delete('students/{student}/remove-subject/{subject}', [AdminStudentController::class, 'removeSubject'])->name('students.remove-subject');
            Route::post('students/{student}/move-class', [AdminStudentController::class, 'moveClass'])->name('students.move-class');
            Route::post('students/{student}/guardians', [\App\Http\Controllers\Admin\StudentGuardianController::class, 'store'])->name('students.guardians.store');
            Route::put('students/{student}/guardians/{guardian}', [\App\Http\Controllers\Admin\StudentGuardianController::class, 'update'])->name('students.guardians.update');
            Route::delete('students/{student}/guardians/{guardian}', [\App\Http\Controllers\Admin\StudentGuardianController::class, 'destroy'])->name('students.guardians.destroy');

            // Standalone Parents & Guardians Management + on-demand search
            Route::get('guardians', [\App\Http\Controllers\Admin\GuardianController::class, 'index'])->name('guardians.index');
            Route::get('guardians/search', [\App\Http\Controllers\Admin\GuardianController::class, 'search'])->name('guardians.search');
            Route::post('guardians', [\App\Http\Controllers\Admin\GuardianController::class, 'store'])->name('guardians.store');
            Route::put('guardians/{guardian}', [\App\Http\Controllers\Admin\GuardianController::class, 'update'])->name('guardians.update');
            Route::delete('guardians/{guardian}', [\App\Http\Controllers\Admin\GuardianController::class, 'destroy'])->name('guardians.destroy');
            Route::post('students/{student}/promote', [AdminStudentController::class, 'promote'])->name('students.promote');
            Route::post('students/{student}/demote', [AdminStudentController::class, 'demote'])->name('students.demote');
            Route::get('students/{student}/transfer', [AdminStudentController::class, 'transferForm'])->name('students.transfer-form');
            Route::post('students/{student}/transfer', [AdminStudentController::class, 'transfer'])->name('students.transfer');
            Route::get('students/{student}/exit', [AdminStudentController::class, 'exitForm'])->name('students.exit-form');
            Route::post('students/{student}/exit', [AdminStudentController::class, 'exitStudent'])->name('students.exit');
            Route::get('students/{student}/manage-boarding', [AdminStudentController::class, 'manageBoarding'])->name('students.manage-boarding');
            Route::post('students/{student}/assign-bed', [AdminStudentController::class, 'assignBed'])->name('students.assign-bed');
            Route::delete('students/{student}/release-bed', [AdminStudentController::class, 'releaseBed'])->name('students.release-bed');
            Route::post('students/{student}/residency/transition', [AdminStudentController::class, 'transitionResidency'])->name('students.residency.transition');
            Route::get('students/archived', [AdminStudentController::class, 'archived'])->name('students.archived')->middleware('permission:students.view');
            Route::post('students/{student}/archive', [AdminStudentController::class, 'archive'])->name('students.archive')->middleware('can:delete,student');
            Route::post('students/{student}/restore-archived', [AdminStudentController::class, 'restoreArchived'])->name('students.restore-archived')->middleware('can:delete,student');

            // Hostels & Dormitories Management
            Route::resource('hostels', \App\Http\Controllers\Admin\HostelController::class);
            Route::resource('dormitories', \App\Http\Controllers\Admin\DormitoryController::class);
            Route::post('dormitories/{dormitory}/beds', [\App\Http\Controllers\Admin\DormitoryController::class, 'addBed'])->name('dormitories.beds.store');
            Route::get('students/{student}/manage-clubs', [AdminStudentController::class, 'manageClubs'])->name('students.manage-clubs');
            Route::post('students/{student}/add-club', [AdminStudentController::class, 'addClub'])->name('students.add-club');
            Route::delete('students/{student}/remove-club/{club}', [AdminStudentController::class, 'removeClub'])->name('students.remove-club');
            Route::get('students/{student}/manage-sports', [AdminStudentController::class, 'manageSports'])->name('students.manage-sports');
            Route::post('students/{student}/add-sport', [AdminStudentController::class, 'addSport'])->name('students.add-sport');
            Route::delete('students/{student}/remove-sport/{sport}', [AdminStudentController::class, 'removeSport'])->name('students.remove-sport');
            Route::get('students/{student}/manage-positions', [AdminStudentController::class, 'managePositions'])->name('students.manage-positions');
            Route::post('students/{student}/add-position', [AdminStudentController::class, 'addPosition'])->name('students.add-position');
            Route::delete('students/{student}/remove-position/{position}', [AdminStudentController::class, 'removePosition'])->name('students.remove-position');
            Route::get('students/{student}/manage-assets', [AdminStudentController::class, 'manageAssets'])->name('students.manage-assets');
            Route::post('students/{student}/allocate-asset', [AdminStudentController::class, 'allocateAsset'])->name('students.allocate-asset');
            Route::delete('students/{student}/return-asset/{asset}', [AdminStudentController::class, 'returnAsset'])->name('students.return-asset');
            Route::get('students/{student}/manage-library', [AdminStudentController::class, 'manageLibrary'])->name('students.manage-library');
            Route::post('students/{student}/update-library', [AdminStudentController::class, 'updateLibrary'])->name('students.update-library');
            Route::resource('students', AdminStudentController::class)->except(['show'])
                ->middlewareFor(['edit', 'update'], 'can:update,student')
                ->middlewareFor('destroy', 'can:delete,student');
            Route::get('students/{student}', [AdminStudentController::class, 'show'])->name('students.show')->middleware('can:view,student');

            // Year-End Processes & Bulk Promotions / Graduation Clearance
            Route::prefix('year-end')->name('year-end.')->group(function () {
                Route::get('/', [YearEndProcessController::class, 'index'])->name('index');
                Route::post('/draft', [YearEndProcessController::class, 'createDraft'])->name('draft.create');
                Route::get('/draft/{process}', [YearEndProcessController::class, 'showDraft'])->name('draft');
                Route::post('/draft/{process}/update-student', [YearEndProcessController::class, 'updateDraftStudent'])->name('draft.update-student');
                Route::post('/draft/{process}/regenerate', [YearEndProcessController::class, 'regenerateDraft'])->name('draft.regenerate');
                Route::delete('/draft/{process}', [YearEndProcessController::class, 'destroyDraft'])->name('draft.destroy');
                Route::post('/draft/{process}/execute', [YearEndProcessController::class, 'approveAndExecute'])->name('draft.execute');

                // Clearance Hub
                Route::get('/clearance', [YearEndProcessController::class, 'clearanceIndex'])->name('clearance.index');
                Route::get('/clearance/{clearance}', [YearEndProcessController::class, 'clearanceShow'])->name('clearance.show');
                Route::post('/clearance/{clearance}/department', [YearEndProcessController::class, 'clearDepartment'])->name('clearance.clear-department');
                Route::post('/clearance/bulk-department', [YearEndProcessController::class, 'bulkClearDepartment'])->name('clearance.bulk-department');
                Route::post('/clearance/{clearance}/finalize-exit', [YearEndProcessController::class, 'finalizeExit'])->name('clearance.finalize-exit');
                Route::post('/clearance/bulk-finalize-exit', [YearEndProcessController::class, 'bulkFinalizeExit'])->name('clearance.bulk-finalize-exit');
                Route::get('/clearance/{clearance}/certificate', [YearEndProcessController::class, 'printCertificate'])->name('clearance.certificate');
            });

            Route::get('classes/standardize', [SchoolClassController::class, 'previewStandardize'])->name('classes.standardize');
            Route::post('classes/standardize', [SchoolClassController::class, 'applyStandardize'])->name('classes.standardize.apply');
            Route::resource('classes', SchoolClassController::class)
                ->middlewareFor('show', 'can:view,class')
                ->middlewareFor(['edit', 'update'], 'can:update,class')
                ->middlewareFor('destroy', 'can:delete,class');
            Route::resource('subjects', SubjectController::class)
                ->middlewareFor('show', 'can:view,subject')
                ->middlewareFor(['edit', 'update'], 'can:update,subject')
                ->middlewareFor('destroy', 'can:delete,subject');
            Route::resource('curricula', CurriculumController::class);
            Route::get('/teachers/bulk-import', [\App\Http\Controllers\Admin\TeacherBulkImportController::class, 'create'])->name('teachers.bulk-import')->middleware('permission:teachers.create');
            Route::post('/teachers/bulk-import', [\App\Http\Controllers\Admin\TeacherBulkImportController::class, 'store'])->name('teachers.bulk-import.store')->middleware('permission:teachers.create');
            Route::get('/teachers/bulk-import/template', [\App\Http\Controllers\Admin\TeacherBulkImportController::class, 'template'])->name('teachers.bulk-import.template')->middleware('permission:teachers.create');
            Route::get('/teachers/allocations-import', [\App\Http\Controllers\Admin\TeacherAllocationImportController::class, 'index'])->name('teachers.allocations-import')->middleware('permission:teachers.edit');
            Route::post('/teachers/allocations-import', [\App\Http\Controllers\Admin\TeacherAllocationImportController::class, 'import'])->name('teachers.allocations-import.import')->middleware('permission:teachers.edit');
            Route::get('/teachers/allocations-import/template', [\App\Http\Controllers\Admin\TeacherAllocationImportController::class, 'template'])->name('teachers.allocations-import.template')->middleware('permission:teachers.edit');
            Route::post('/teachers/allocations-import/accept', [\App\Http\Controllers\Admin\TeacherAllocationImportController::class, 'acceptRow'])->name('teachers.allocations-import.accept')->middleware('permission:teachers.edit');
            Route::post('/teachers/allocations-import/dismiss', [\App\Http\Controllers\Admin\TeacherAllocationImportController::class, 'dismissRow'])->name('teachers.allocations-import.dismiss')->middleware('permission:teachers.edit');
            Route::resource('teachers', \App\Http\Controllers\Admin\TeacherController::class)
                ->middlewareFor('show', 'can:view,teacher')
                ->middlewareFor(['edit', 'update'], 'can:update,teacher')
                ->middlewareFor('destroy', 'can:delete,teacher');
            Route::post('/teachers/{teacher}/qualifications', [\App\Http\Controllers\Admin\TeacherController::class, 'addQualification'])->name('teachers.qualifications.store');
            Route::delete('/teachers/{teacher}/qualifications/{qualification}', [\App\Http\Controllers\Admin\TeacherController::class, 'deleteQualification'])->name('teachers.qualifications.destroy');
            Route::post('/teachers/{teacher}/subjects', [\App\Http\Controllers\Admin\TeacherController::class, 'assignSubjects'])->name('teachers.subjects.assign');
            Route::post('/teachers/{teacher}/roles', [\App\Http\Controllers\Admin\TeacherController::class, 'addRole'])->name('teachers.roles.store');
            Route::post('/teachers/{teacher}/roles/{assignment}/remove', [\App\Http\Controllers\Admin\TeacherController::class, 'removeRole'])->name('teachers.roles.destroy');
            Route::post('/teachers/{teacher}/class-teacher', [\App\Http\Controllers\Admin\TeacherController::class, 'assignClassTeacher'])->name('teachers.class-teacher.assign');
            Route::post('/teachers/{teacher}/class-teacher/{class}/remove', [\App\Http\Controllers\Admin\TeacherController::class, 'removeClassTeacher'])->name('teachers.class-teacher.remove');
            Route::post('/teachers/{teacher}/teaching-assignments', [\App\Http\Controllers\Admin\TeacherController::class, 'addTeachingAssignment'])->name('teachers.teaching-assignments.store');
            Route::delete('/teachers/{teacher}/teaching-assignments/{curriculum}', [\App\Http\Controllers\Admin\TeacherController::class, 'removeTeachingAssignment'])->name('teachers.teaching-assignments.destroy');
            Route::get('attendance', [AttendanceController::class, 'index'])->name('attendance.index');
            Route::post('attendance/student', [AttendanceController::class, 'storeStudent'])->name('attendance.student.store');
            Route::post('attendance/staff', [AttendanceController::class, 'storeStaff'])->name('attendance.staff.store');
            Route::put('attendance/{attendance}', [AttendanceController::class, 'update'])->name('attendance.update')->middleware('can:update,attendance');

            // Communication
            Route::get('communication', [CommunicationController::class, 'index'])->name('communication.index');
            Route::get('communication/chat/{conversation}', [CommunicationController::class, 'showConversation'])->name('communication.chat');
            Route::post('conversation/create', [CommunicationController::class, 'createConversation'])->name('conversation.create');
            Route::post('communication/message/{conversation}', [CommunicationController::class, 'sendMessage'])->name('communication.message.send');
            Route::post('communication/conversations/{conversation}/voice-note', [CommunicationController::class, 'uploadVoiceNote'])->name('communication.voice-note');
            Route::post('communication/messages/{message}/react', [CommunicationController::class, 'toggleReaction'])->name('communication.message.react');
            Route::post('communication/conversations/{conversation}/members', [CommunicationController::class, 'addGroupMember'])->name('communication.group.add-member');
            Route::delete('communication/conversations/{conversation}/members/{targetUser}', [CommunicationController::class, 'removeGroupMember'])->name('communication.group.remove-member');
            Route::put('communication/conversations/{conversation}/group', [CommunicationController::class, 'updateGroup'])->name('communication.group.update');
            Route::get('communication/sms', [CommunicationController::class, 'showSMS'])->name('communication.sms');
            Route::post('communication/sms/send', [CommunicationController::class, 'sendSMS'])->name('communication.sms.send');
            Route::get('communication/email', [CommunicationController::class, 'showEmail'])->name('communication.email');
            Route::post('communication/email/send', [CommunicationController::class, 'sendEmail'])->name('communication.email.send');
            Route::get('communication/search-users', [CommunicationController::class, 'searchUsers'])->name('communication.search-users');
            Route::get('communication/messages/{conversation}/poll', [CommunicationController::class, 'pollMessages'])->name('communication.poll');
            Route::get('communication/unread-count', [CommunicationController::class, 'unreadCount'])->name('communication.unread-count');

            // Accounting - Accounting Periods
            Route::get('accounting-periods', [\App\Http\Controllers\Admin\AccountingPeriodController::class, 'index'])->name('accounting-periods.index');
            Route::post('accounting-periods', [\App\Http\Controllers\Admin\AccountingPeriodController::class, 'store'])->name('accounting-periods.store');
            Route::post('accounting-periods/{accountingPeriod}/close', [\App\Http\Controllers\Admin\AccountingPeriodController::class, 'close'])->name('accounting-periods.close');
            Route::post('accounting-periods/{accountingPeriod}/reopen', [\App\Http\Controllers\Admin\AccountingPeriodController::class, 'reopen'])->name('accounting-periods.reopen');
            Route::get('accounting-periods/{accountingPeriod}/validate-trial-balance', [\App\Http\Controllers\Admin\AccountingPeriodController::class, 'validateTrialBalance'])->name('accounting-periods.validate-trial-balance');

            // Audited, tenant-scoped receivable and Term 1 fee-vote account mappings.
            Route::get('account-mappings', [AccountMappingController::class, 'index'])->name('account-mappings.index');
            Route::post('account-mappings', [AccountMappingController::class, 'store'])->name('account-mappings.store');

            // Accounting - Chart of Accounts
            Route::get('accounts', [AccountController::class, 'index'])->name('accounts.index');
            Route::get('accounts/create', [AccountController::class, 'create'])->name('accounts.create');
            Route::post('accounts', [AccountController::class, 'store'])->name('accounts.store');
            Route::get('accounts/{account}/edit', [AccountController::class, 'edit'])->name('accounts.edit')->middleware('can:update,account');
            Route::put('accounts/{account}', [AccountController::class, 'update'])->name('accounts.update')->middleware('can:update,account');
            Route::put('accounts/{account}/toggle', [AccountController::class, 'toggle'])->name('accounts.toggle')->middleware('can:update,account');
            Route::delete('accounts/{account}', [AccountController::class, 'destroy'])->name('accounts.destroy');

            // Accounting - Journals
            Route::get('journals', [JournalBatchController::class, 'index'])->name('journals.index');
            Route::get('journals/create', [JournalBatchController::class, 'create'])->name('journals.create');
            Route::post('journals', [JournalBatchController::class, 'store'])->name('journals.store');
            Route::get('journals/{journalBatch}', [JournalBatchController::class, 'show'])->name('journals.show')->middleware('can:view,journalBatch');

            // Accounting - Reports
            Route::get('reports/dashboard', [FinancialReportController::class, 'dashboard'])->name('reports.finance-dashboard');
            Route::get('reports/school-revenue-summary', [FinancialReportController::class, 'schoolRevenueSummary'])->name('reports.school-revenue-summary');
            Route::get('reports/accounting-reconciliation', [FinancialReportController::class, 'accountingReconciliation'])->name('reports.accounting-reconciliation');
            Route::get('reports/debtors-aging', [FinancialReportController::class, 'debtorsAging'])->name('reports.debtors-aging');
            Route::get('reports/debtors-aging/export', [FinancialReportController::class, 'exportDebtorsAging'])->name('reports.debtors-aging.export');
            Route::get('reports/student-statement', [FinancialReportController::class, 'studentStatement'])->name('reports.student-statement');
            Route::get('reports/fee-collections', [FinancialReportController::class, 'feeCollections'])->name('reports.fee-collections');
            Route::get('reports/fee-collections/export', [FinancialReportController::class, 'exportFeeCollections'])->name('reports.fee-collections.export');
            Route::get('reports/outstanding-fees', [FinancialReportController::class, 'outstandingFees'])->name('reports.outstanding-fees');
            Route::get('reports/outstanding-fees/export', [FinancialReportController::class, 'exportOutstandingFees'])->name('reports.outstanding-fees.export');
            Route::match(['get', 'post'], 'reports/student-invoice-reconciliation', [FinancialReportController::class, 'studentInvoiceReconciliation'])->name('reports.student-invoice-reconciliation');
            Route::get('reports/student-invoice-reconciliation/export', [FinancialReportController::class, 'exportStudentInvoiceReconciliation'])->name('reports.student-invoice-reconciliation.export');
            Route::post('reports/student-invoice-reconciliation/clear-sheet', [FinancialReportController::class, 'clearReconciliationSheet'])->name('reports.student-invoice-reconciliation.clear-sheet');
            Route::post('reports/student-invoice-reconciliation/fix-student/{student}', [FinancialReportController::class, 'reconcileUpdateStudent'])
                ->name('reports.student-invoice-reconciliation.fix-student')
                ->middleware('can:update,student');
            Route::post('reports/student-invoice-reconciliation/adjust-invoice/{invoice}', [FinancialReportController::class, 'reconcileAdjustInvoice'])
                ->name('reports.student-invoice-reconciliation.adjust-invoice')
                ->middleware('can:update,invoice');
            Route::post('reports/student-invoice-reconciliation/cancel-invoice/{invoice}', [FinancialReportController::class, 'reconcileCancelInvoice'])
                ->name('reports.student-invoice-reconciliation.cancel-invoice')
                ->middleware('can:update,invoice');
            Route::get('reports/collection-summary', [FinancialReportController::class, 'collectionSummary'])->name('reports.collection-summary');
            Route::get('reports/income-expenditure', [FinancialReportController::class, 'incomeExpenditure'])->name('reports.income-expenditure');
            Route::get('reports/income-expenditure/export', [FinancialReportController::class, 'exportIncomeExpenditure'])->name('reports.income-expenditure.export');
            Route::get('reports/profit-and-loss', [FinancialReportController::class, 'projectProfitAndLoss'])->name('reports.profit-and-loss');
            Route::get('reports/profit-and-loss/export', [FinancialReportController::class, 'exportProjectProfitAndLoss'])->name('reports.profit-and-loss.export');
            Route::get('reports/cashbook-summary', [FinancialReportController::class, 'cashbookSummary'])->name('reports.cashbook-summary');
            Route::get('reports/daily-banking-handover', [FinancialReportController::class, 'dailyBankingHandover'])->name('reports.daily-banking-handover');
            Route::get('reports/daily-banking-handover/export', [FinancialReportController::class, 'exportDailyBankingHandover'])->name('reports.daily-banking-handover.export');

            Route::get('reports/trial-balance', [FinancialReportController::class, 'trialBalance'])->name('reports.trial-balance');
            Route::get('reports/income-statement', [FinancialReportController::class, 'incomeStatement'])->name('reports.income-statement');
            Route::get('reports/income-statement/export', [FinancialReportController::class, 'exportIncomeExpenditure'])->name('reports.income-statement.export');
            Route::get('reports/balance-sheet', [FinancialReportController::class, 'balanceSheet'])->name('reports.balance-sheet');
            Route::get('reports/cash-flow', [FinancialReportController::class, 'cashFlowStatement'])->name('reports.cash-flow');
            Route::get('reports/general-ledger', [FinancialReportController::class, 'generalLedger'])->name('reports.general-ledger');
            Route::get('reports/aged-receivables', [FinancialReportController::class, 'agedReceivables'])->name('reports.aged-receivables');
            Route::get('reports/budget-vs-actual', [FinancialReportController::class, 'budgetVsActual'])->name('reports.budget-vs-actual');
            Route::get('reports/student-fee-collection', [FinancialReportController::class, 'studentFeeCollection'])->name('reports.student-fee-collection');
            Route::get('reports/expense-analysis', [FinancialReportController::class, 'expenseAnalysis'])->name('reports.expense-analysis');
            Route::get('reports/departmental-performance', [FinancialReportController::class, 'departmentalPerformance'])->name('reports.departmental-performance');

            // Academic, Enrollment, Examination & Attendance Reports
            Route::get('reports/academic-dashboard', [AcademicReportController::class, 'academicDashboard'])->name('reports.academic-dashboard');
            Route::get('reports/enrollment-summary', [AcademicReportController::class, 'enrollmentSummary'])->name('reports.enrollment-summary');
            Route::get('reports/enrollment-summary/export', [AcademicReportController::class, 'exportEnrollmentSummary'])->name('reports.enrollment-summary.export');
            Route::get('reports/enrollment-by-class', [AcademicReportController::class, 'enrollmentByClass'])->name('reports.enrollment-by-class');
            Route::get('reports/student-register', [AcademicReportController::class, 'studentRegister'])->name('reports.student-register');
            Route::get('reports/class-category-register', [AcademicReportController::class, 'classCategoryRegister'])->name('reports.class-category-register');
            Route::get('reports/class-category-register/export', [AcademicReportController::class, 'exportClassCategoryRegister'])->name('reports.class-category-register.export');
            Route::get('reports/student-register/export', [AcademicReportController::class, 'exportStudentRegister'])->name('reports.student-register.export');
            Route::post('reports/student-register/reconciliation-export', \App\Http\Controllers\Admin\Term1ReconciliationExportController::class)
                ->name('reports.student-register.reconciliation-export')
                ->middleware(['role:super-admin|school-admin', 'throttle:2,1']);
            Route::get('reports/academic-performance', [AcademicReportController::class, 'academicPerformance'])->name('reports.academic-performance');
            Route::get('reports/subject-performance', [AcademicReportController::class, 'subjectPerformance'])->name('reports.subject-performance');
            Route::get('reports/subject-performance/export', [AcademicReportController::class, 'exportSubjectPerformance'])->name('reports.subject-performance.export');
            Route::get('reports/student-academic-profile', [AcademicReportController::class, 'studentAcademicProfile'])->name('reports.student-academic-profile');
            Route::get('reports/attendance-summary', [AcademicReportController::class, 'attendanceSummary'])->name('reports.attendance-summary');
            Route::get('reports/attendance-register', [AcademicReportController::class, 'attendanceRegister'])->name('reports.attendance-register');
            Route::get('reports/attendance-register/export', [AcademicReportController::class, 'exportAttendanceRegister'])->name('reports.attendance-register.export');
            Route::get('reports/exam-results', [AcademicReportController::class, 'examResultsRegister'])->name('reports.exam-results');
            Route::get('reports/exam-results/export', [AcademicReportController::class, 'exportExamResultsRegister'])->name('reports.exam-results.export');
            Route::get('reports/duplicate-records', [AcademicReportController::class, 'duplicateRecords'])->name('reports.duplicate-records');
            Route::delete('reports/duplicate-records/enrollments/{enrollment}', [AcademicReportController::class, 'deleteDuplicateEnrollment'])
                ->name('reports.duplicate-records.delete-enrollment')
                ->middleware('can:delete,enrollment');
            Route::post('reports/duplicate-records/students/{student}/archive', [AcademicReportController::class, 'archiveDuplicateStudent'])
                ->name('reports.duplicate-records.archive-student')
                ->middleware('can:delete,student');

            // Bank Reconciliation & Transfers
            Route::get('bank-reconciliations/available-matches', [BankReconciliationController::class, 'availableMatches'])->name('bank-reconciliations.available-matches');
            Route::get('bank-reconciliations/transactions/{account}', [BankReconciliationController::class, 'transactions'])->name('bank-reconciliations.transactions')->middleware('can:view,account');
            Route::post('bank-reconciliations/transactions/{account}', [BankReconciliationController::class, 'manualMatch'])->middleware('can:view,account');
            Route::post('bank-reconciliations/import-statement', [BankReconciliationController::class, 'importStatement'])->name('bank-reconciliations.import-statement');
            Route::post('bank-reconciliations/auto-match', [BankReconciliationController::class, 'autoMatch'])->name('bank-reconciliations.auto-match');
            Route::post('bank-reconciliations/add-bank-charge', [BankReconciliationController::class, 'addBankCharge'])->name('bank-reconciliations.add-bank-charge');
            Route::post('bank-reconciliations/manual-match', [BankReconciliationController::class, 'manualMatch'])->name('bank-reconciliations.manual-match');
            Route::post('bank-reconciliations/unmatch', [BankReconciliationController::class, 'unmatchTransaction'])->name('bank-reconciliations.unmatch');
            Route::post('bank-reconciliations/add-cashbook-transaction', [BankReconciliationController::class, 'addCashbookTransaction'])->name('bank-reconciliations.add-cashbook-transaction');
            Route::post('bank-reconciliations/add-bank-transaction', [BankReconciliationController::class, 'addBankTransaction'])->name('bank-reconciliations.add-bank-transaction');
            Route::get('bank-reconciliations/student-payment-allocation', [BankStudentPaymentAllocationController::class, 'index'])
                ->name('bank-reconciliations.student-payment-allocation')->middleware('permission:bank-reconciliations.view|payments.view');
            Route::get('bank-reconciliations/student-payment-allocation/deferred', [BankStudentPaymentAllocationController::class, 'deferred'])
                ->name('bank-reconciliations.student-payment-allocation.deferred')->middleware('permission:bank-reconciliations.view|payments.view');
            Route::post('bank-reconciliations/student-payment-allocation/defer-student', [BankStudentPaymentAllocationController::class, 'deferStudent'])
                ->name('bank-reconciliations.student-payment-allocation.defer')->middleware('permission:payments.create|bank-reconciliations.edit');
            Route::post('bank-reconciliations/student-payment-allocation/restore-student', [BankStudentPaymentAllocationController::class, 'restoreDeferredStudent'])
                ->name('bank-reconciliations.student-payment-allocation.restore')->middleware('permission:payments.create|bank-reconciliations.edit');
            Route::get('bank-reconciliations/student-payment-allocation/students', [BankStudentPaymentAllocationController::class, 'searchStudents'])
                ->name('bank-reconciliations.student-payment-allocation.students')->middleware('permission:bank-reconciliations.view|payments.view');
            Route::get('bank-reconciliations/student-payment-allocation/students/{student}', [BankStudentPaymentAllocationController::class, 'studentDetail'])
                ->name('bank-reconciliations.student-payment-allocation.student-detail')->middleware('permission:bank-reconciliations.view|payments.view');
            Route::patch('bank-reconciliations/student-payment-allocation/students/{student}/name', [BankStudentPaymentAllocationController::class, 'updateStudentName'])
                ->name('bank-reconciliations.student-payment-allocation.student-update-name')->middleware('permission:students.edit|payments.create|bank-reconciliations.edit');
            Route::get('bank-reconciliations/student-payment-allocation/{transaction}/choose-invoice', [BankStudentPaymentAllocationController::class, 'invoicePicker'])
                ->name('bank-reconciliations.student-payment-allocation.invoice-picker')->middleware('permission:bank-reconciliations.view|payments.view');
            Route::post('bank-reconciliations/student-payment-allocation/post', [BankStudentPaymentAllocationController::class, 'postSelected'])
                ->name('bank-reconciliations.student-payment-allocation.post')->middleware('permission:payments.create|bank-reconciliations.edit');
            Route::get('bank-reconciliations/student-payment-allocation/scan-exact', [BankStudentPaymentAllocationController::class, 'scanExact'])
                ->name('bank-reconciliations.student-payment-allocation.scan-exact')->middleware('permission:bank-reconciliations.view|payments.view');
            Route::post('bank-reconciliations/student-payment-allocation/ai-match-chunk', [BankStudentPaymentAllocationController::class, 'aiMatchChunk'])
                ->name('bank-reconciliations.student-payment-allocation.ai-match-chunk')->middleware('permission:bank-reconciliations.view|payments.view');
            Route::post('bank-reconciliations/student-payment-allocation/post-smart-chunk', [BankStudentPaymentAllocationController::class, 'postSmartChunk'])
                ->name('bank-reconciliations.student-payment-allocation.post-smart-chunk')->middleware('permission:payments.create|bank-reconciliations.edit');
            Route::resource('bank-reconciliations', BankReconciliationController::class)->parameters(['bank-reconciliations' => 'bankReconciliation'])->only(['index', 'create', 'store', 'show'])
                ->middlewareFor('show', 'can:view,bankReconciliation');
            Route::resource('interbank-transfers', InterbankTransferController::class)->only(['index', 'create', 'store']);

            // Budgets
            Route::resource('budgets', BudgetController::class)->only(['index', 'create', 'store', 'show', 'edit', 'update'])
                ->middlewareFor('show', 'can:view,budget')
                ->middlewareFor(['edit', 'update'], 'can:update,budget');

            // Budget Workflow
            Route::post('budgets/{budget}/submit', [BudgetController::class, 'submit'])->name('budgets.submit');
            Route::post('budgets/{budget}/bursar-review', [BudgetController::class, 'bursarReview'])->name('budgets.bursar-review');
            Route::post('budgets/{budget}/committee-review', [BudgetController::class, 'committeeReview'])->name('budgets.committee-review');
            Route::post('budgets/{budget}/activate', [BudgetController::class, 'activate'])->name('budgets.activate');
            Route::post('budgets/{budget}/close', [BudgetController::class, 'close'])->name('budgets.close');

            // Budget Lines
            Route::get('budgets/{budget}/lines/create', [BudgetController::class, 'createLine'])->name('budgets.lines.create');
            Route::post('budgets/{budget}/lines', [BudgetController::class, 'storeLine'])->name('budgets.lines.store');
            Route::get('budgets/{budget}/lines/{line}/edit', [BudgetController::class, 'editLine'])->name('budgets.lines.edit');
            Route::put('budgets/{budget}/lines/{line}', [BudgetController::class, 'updateLine'])->name('budgets.lines.update');
            Route::delete('budgets/{budget}/lines/{line}', [BudgetController::class, 'destroyLine'])->name('budgets.lines.destroy');

            // Bills & Vendors
            Route::resource('bills', BillController::class)->only(['index', 'create', 'store', 'show', 'edit', 'update']);
            Route::get('bills/{bill}/payments/create', [\App\Http\Controllers\Admin\BillPaymentController::class, 'create'])->name('bills.payments.create');
            Route::post('bills/{bill}/payments', [\App\Http\Controllers\Admin\BillPaymentController::class, 'store'])->name('bills.payments.store');
            Route::resource('vendors', VendorController::class)->only(['index', 'create', 'store', 'edit', 'update']);

            // Projects & Implementation Tasks
            Route::resource('projects', ProjectController::class)->only(['index', 'create', 'store', 'show', 'edit', 'update']);
            Route::post('projects/{project}/income', [ProjectController::class, 'recordIncome'])->name('projects.income');
            Route::post('projects/{project}/tasks', [\App\Http\Controllers\Admin\ProjectTaskController::class, 'store'])->name('projects.tasks.store');
            Route::put('projects/{project}/tasks/{task}', [\App\Http\Controllers\Admin\ProjectTaskController::class, 'update'])->name('projects.tasks.update');
            Route::patch('projects/{project}/tasks/{task}/toggle', [\App\Http\Controllers\Admin\ProjectTaskController::class, 'toggle'])->name('projects.tasks.toggle');
            Route::delete('projects/{project}/tasks/{task}', [\App\Http\Controllers\Admin\ProjectTaskController::class, 'destroy'])->name('projects.tasks.destroy');

            // Customers
            Route::resource('customers', CustomerController::class)->except(['show', 'destroy']);

            // Receipts (non-student)
            Route::resource('receipts', ReceiptController::class)
                ->middlewareFor('show', 'can:view,receipt')
                ->middlewareFor(['edit', 'update'], 'can:update,receipt')
                ->middlewareFor('destroy', 'can:delete,receipt');
            Route::get('receipts/{receipt}/print', [ReceiptController::class, 'print'])->name('receipts.print');
            Route::get('receipts/{receipt}/duplicate', [ReceiptController::class, 'duplicate'])->name('receipts.duplicate');

            // Debtor/Creditor summary
            Route::get('reports/debtor-creditor', [DebtorCreditorReportController::class, 'index'])->name('reports.debtor-creditor');

            // Credit Notes
            Route::resource('credit-notes', CreditNoteController::class)->parameters(['credit-notes' => 'creditNote'])->only(['index', 'create', 'store', 'show', 'edit', 'update']);
            Route::post('credit-notes/{creditNote}/issue', [CreditNoteController::class, 'issue'])->name('credit-notes.issue');
            Route::post('credit-notes/{creditNote}/cancel', [CreditNoteController::class, 'cancel'])->name('credit-notes.cancel');
            Route::post('credit-notes/{creditNote}/apply', [CreditNoteController::class, 'applyToInvoice'])->name('credit-notes.apply');

            // Analytics & Reports
            Route::get('/analytics', [App\Http\Controllers\Admin\AnalyticsController::class, 'dashboard'])->name('analytics.dashboard');
            Route::get('/analytics/academic', [App\Http\Controllers\Admin\AnalyticsController::class, 'academicPerformance'])->name('analytics.academic');
            Route::get('/analytics/financial', [App\Http\Controllers\Admin\AnalyticsController::class, 'financialAnalytics'])->name('analytics.financial');

            // AI Finance
            Route::get('/ai-finance', [App\Http\Controllers\Admin\AIFinanceController::class, 'dashboard'])->name('ai-finance.dashboard');
            Route::get('/ai-finance/health-score', [App\Http\Controllers\Admin\AIFinanceController::class, 'healthScore'])->name('ai-finance.health-score');
            Route::get('/ai-finance/anomalies', [App\Http\Controllers\Admin\AIFinanceController::class, 'anomalies'])->name('ai-finance.anomalies');
            Route::get('/ai-finance/forecast', [App\Http\Controllers\Admin\AIFinanceController::class, 'forecast'])->name('ai-finance.forecast');
            Route::get('/ai-finance/insights', [App\Http\Controllers\Admin\AIFinanceController::class, 'insights'])->name('ai-finance.insights');

            // Currency Management
            Route::get('/currency', [CurrencyController::class, 'index'])->name('currency.index');
            Route::post('/currency', [CurrencyController::class, 'update'])->name('currency.update');
            Route::post('/currency/convert', [CurrencyController::class, 'convert'])->name('currency.convert');

            // Payment Methods
            Route::resource('payment-methods', PaymentMethodController::class);
            Route::post('payment-methods/{paymentMethod}/toggle', [PaymentMethodController::class, 'toggle'])->name('payment-methods.toggle');
            Route::get('api/payment-methods', [PaymentMethodController::class, 'getActivePaymentMethods'])->name('api.payment-methods');
            Route::post('api/payment-methods/calculate-fee', [PaymentMethodController::class, 'calculateFee'])->name('api.payment-methods.calculate-fee');

            // School Development Association (SDA) Routes
            Route::prefix('sda')->name('sda.')->group(function () {
                // SDA Dashboard
                Route::get('/', [\App\Http\Controllers\Admin\SdaController::class, 'dashboard'])->name('dashboard');

                // Committees
                Route::resource('committees', \App\Http\Controllers\Admin\SdaCommitteeController::class);

                // Committee Members
                Route::post('committees/{committee}/members', [\App\Http\Controllers\Admin\SdaCommitteeMemberController::class, 'store'])->name('committees.members.store');
                Route::put('committees/{committee}/members/{member}', [\App\Http\Controllers\Admin\SdaCommitteeMemberController::class, 'update'])->name('committees.members.update');
                Route::delete('committees/{committee}/members/{member}', [\App\Http\Controllers\Admin\SdaCommitteeMemberController::class, 'destroy'])->name('committees.members.destroy');

                // Roles
                Route::resource('roles', \App\Http\Controllers\Admin\SdaRoleController::class);

                // Meetings
                Route::resource('meetings', \App\Http\Controllers\Admin\SdaMeetingController::class);
                Route::post('meetings/{meeting}/start', [\App\Http\Controllers\Admin\SdaMeetingController::class, 'start'])->name('meetings.start');
                Route::post('meetings/{meeting}/complete', [\App\Http\Controllers\Admin\SdaMeetingController::class, 'complete'])->name('meetings.complete');
                Route::post('meetings/{meeting}/cancel', [\App\Http\Controllers\Admin\SdaMeetingController::class, 'cancel'])->name('meetings.cancel');
                Route::post('meetings/{meeting}/attendance', [\App\Http\Controllers\Admin\SdaMeetingController::class, 'recordAttendance'])->name('meetings.attendance');

                // Meeting Minutes
                Route::get('meetings/{meeting}/minutes/create', [\App\Http\Controllers\Admin\SdaMinuteController::class, 'create'])->name('minutes.create');
                Route::post('meetings/{meeting}/minutes', [\App\Http\Controllers\Admin\SdaMinuteController::class, 'store'])->name('minutes.store');
                Route::resource('minutes', \App\Http\Controllers\Admin\SdaMinuteController::class)->except(['create', 'store']);
                Route::post('minutes/{minute}/submit', [\App\Http\Controllers\Admin\SdaMinuteController::class, 'submit'])->name('minutes.submit');
                Route::post('minutes/{minute}/chairman-review', [\App\Http\Controllers\Admin\SdaMinuteController::class, 'chairmanReview'])->name('minutes.chairman-review');
                Route::post('minutes/{minute}/approve', [\App\Http\Controllers\Admin\SdaMinuteController::class, 'approve'])->name('minutes.approve');
                Route::post('minutes/{minute}/publish', [\App\Http\Controllers\Admin\SdaMinuteController::class, 'publish'])->name('minutes.publish');
                Route::get('minutes/{minute}/download', [\App\Http\Controllers\Admin\SdaMinuteController::class, 'download'])->name('minutes.download');

                // Resolutions
                Route::resource('resolutions', \App\Http\Controllers\Admin\SdaResolutionController::class);
                Route::post('resolutions/{resolution}/second', [\App\Http\Controllers\Admin\SdaResolutionController::class, 'second'])->name('resolutions.second');
                Route::post('resolutions/{resolution}/debate', [\App\Http\Controllers\Admin\SdaResolutionController::class, 'debate'])->name('resolutions.debate');
                Route::post('resolutions/{resolution}/vote', [\App\Http\Controllers\Admin\SdaResolutionController::class, 'vote'])->name('resolutions.vote');
                Route::post('resolutions/{resolution}/implement', [\App\Http\Controllers\Admin\SdaResolutionController::class, 'implement'])->name('resolutions.implement');
                Route::post('resolutions/{resolution}/cancel', [\App\Http\Controllers\Admin\SdaResolutionController::class, 'cancel'])->name('resolutions.cancel');
                Route::post('resolutions/{resolution}/create-tasks', [\App\Http\Controllers\Admin\SdaResolutionController::class, 'createTasks'])->name('resolutions.create-tasks');

                // Reports
                Route::resource('reports', \App\Http\Controllers\Admin\SdaReportController::class);
                Route::post('reports/{report}/submit', [\App\Http\Controllers\Admin\SdaReportController::class, 'submit'])->name('reports.submit');
                Route::post('reports/{report}/review', [\App\Http\Controllers\Admin\SdaReportController::class, 'review'])->name('reports.review');
                Route::post('reports/{report}/approve', [\App\Http\Controllers\Admin\SdaReportController::class, 'approve'])->name('reports.approve');
                Route::post('reports/{report}/publish', [\App\Http\Controllers\Admin\SdaReportController::class, 'publish'])->name('reports.publish');
                Route::get('reports/{report}/download', [\App\Http\Controllers\Admin\SdaReportController::class, 'download'])->name('reports.download');

                // Tasks
                Route::resource('tasks', \App\Http\Controllers\Admin\SdaTaskController::class);
                Route::post('tasks/{task}/start', [\App\Http\Controllers\Admin\SdaTaskController::class, 'start'])->name('tasks.start');
                Route::post('tasks/{task}/complete', [\App\Http\Controllers\Admin\SdaTaskController::class, 'complete'])->name('tasks.complete');
                Route::post('tasks/{task}/cancel', [\App\Http\Controllers\Admin\SdaTaskController::class, 'cancel'])->name('tasks.cancel');
                Route::post('tasks/{task}/reassign', [\App\Http\Controllers\Admin\SdaTaskController::class, 'reassign'])->name('tasks.reassign');
                Route::get('tasks/overdue', [\App\Http\Controllers\Admin\SdaTaskController::class, 'overdue'])->name('tasks.overdue');
                Route::get('tasks/high-priority', [\App\Http\Controllers\Admin\SdaTaskController::class, 'highPriority'])->name('tasks.high-priority');
                Route::get('committees/{committee}/tasks', [\App\Http\Controllers\Admin\SdaTaskController::class, 'committeeTasks'])->name('tasks.committee');
                Route::get('users/{user}/tasks', [\App\Http\Controllers\Admin\SdaTaskController::class, 'userTasks'])->name('tasks.user');

                // API Endpoints
                Route::prefix('api')->name('api.')->group(function () {
                    Route::get('search-users', [\App\Http\Controllers\Admin\CommunicationController::class, 'searchUsers'])->name('search-users');
                    Route::get('committees/{committee}/members', [\App\Http\Controllers\Admin\SdaController::class, 'committeeMembers'])->name('committees.members');
                });
            });

            // Bank Accounts & Cashbook
            Route::get('/bank-accounts', [App\Http\Controllers\Admin\BankAccountController::class, 'index'])->name('bank-accounts.index');
            Route::get('/bank-accounts/create', [App\Http\Controllers\Admin\BankAccountController::class, 'create'])->name('bank-accounts.create');
            Route::post('/bank-accounts', [App\Http\Controllers\Admin\BankAccountController::class, 'store'])->name('bank-accounts.store');
            Route::get('/bank-accounts/{bankAccount}', [App\Http\Controllers\Admin\BankAccountController::class, 'show'])->name('bank-accounts.show');
            Route::get('/bank-accounts/{bankAccount}/edit', [App\Http\Controllers\Admin\BankAccountController::class, 'edit'])->name('bank-accounts.edit');
            Route::put('/bank-accounts/{bankAccount}', [App\Http\Controllers\Admin\BankAccountController::class, 'update'])->name('bank-accounts.update');
            Route::delete('/bank-accounts/{bankAccount}', [App\Http\Controllers\Admin\BankAccountController::class, 'destroy'])->name('bank-accounts.destroy');

            // Cash Transfers
            Route::get('/cash-transfers', [App\Http\Controllers\Admin\CashTransferController::class, 'index'])->name('cash-transfers.index');
            Route::get('/cash-transfers/create', [App\Http\Controllers\Admin\CashTransferController::class, 'create'])->name('cash-transfers.create');
            Route::post('/cash-transfers', [App\Http\Controllers\Admin\CashTransferController::class, 'store'])->name('cash-transfers.store');

            // Cashbook
            Route::get('/cashbook', [App\Http\Controllers\Admin\CashbookController::class, 'index'])->name('cashbook.index');
            Route::get('/cashbook/import-expenses', [App\Http\Controllers\Admin\CashbookController::class, 'importExpenses'])->name('cashbook.import-expenses');
            Route::get('/cashbook/import-expenses/template', [App\Http\Controllers\Admin\CashbookController::class, 'downloadExpenseTemplate'])->name('cashbook.import-expenses.template');
            Route::post('/cashbook/import-expenses', [App\Http\Controllers\Admin\CashbookController::class, 'storeExpenseImport'])->name('cashbook.import-expenses.store');
            Route::get('/cashbook/import-expenses/{batch}', [App\Http\Controllers\Admin\CashbookController::class, 'showExpenseImport'])->name('cashbook.import-expenses.show');
            Route::post('/cashbook/import-expenses/{batch}/rows/{row}/mapping', [App\Http\Controllers\Admin\CashbookController::class, 'updateExpenseImportMapping'])->name('cashbook.import-expenses.mapping');
            Route::post('/cashbook/import-expenses/{batch}/rows/{row}/post', [App\Http\Controllers\Admin\CashbookController::class, 'postExpenseImportRow'])->name('cashbook.import-expenses.rows.post');
            Route::post('/cashbook/import-expenses/{batch}/validate', [App\Http\Controllers\Admin\CashbookController::class, 'validateExpenseImport'])->name('cashbook.import-expenses.validate');
            Route::post('/cashbook/import-expenses/{batch}/post', [App\Http\Controllers\Admin\CashbookController::class, 'postExpenseImport'])->name('cashbook.import-expenses.post');
            Route::get('/cashbook/create', [App\Http\Controllers\Admin\CashbookController::class, 'create'])->name('cashbook.create');
            Route::post('/cashbook', [App\Http\Controllers\Admin\CashbookController::class, 'store'])->name('cashbook.store');
            Route::get('/cashbook/{cashbook}', [App\Http\Controllers\Admin\CashbookController::class, 'show'])->name('cashbook.show');
            Route::get('/cashbook/{cashbook}/edit', [App\Http\Controllers\Admin\CashbookController::class, 'edit'])->name('cashbook.edit');
            Route::put('/cashbook/{cashbook}', [App\Http\Controllers\Admin\CashbookController::class, 'update'])->name('cashbook.update');
            Route::delete('/cashbook/{cashbook}', [App\Http\Controllers\Admin\CashbookController::class, 'destroy'])->name('cashbook.destroy');

            // Smart Rules
            Route::get('/smart-rules', [App\Http\Controllers\Admin\SmartRuleController::class, 'index'])->name('smart-rules.index');
            Route::put('/smart-rules/fees', [App\Http\Controllers\Admin\SmartRuleController::class, 'updateFeeRules'])->name('smart-rules.fees.update');
            Route::put('/smart-rules/attendance', [App\Http\Controllers\Admin\SmartRuleController::class, 'updateAttendanceRules'])->name('smart-rules.attendance.update');
            Route::put('/smart-rules/academic', [App\Http\Controllers\Admin\SmartRuleController::class, 'updateAcademicRules'])->name('smart-rules.academic.update');

            // School Setup
            Route::get('/school-setup', [App\Http\Controllers\Admin\SchoolSetupController::class, 'index'])->name('school-setup.index');
            Route::get('/school-setup/edit', [App\Http\Controllers\Admin\SchoolSetupController::class, 'edit'])->name('school-setup.edit');
            Route::put('/school-setup', [App\Http\Controllers\Admin\SchoolSetupController::class, 'update'])->name('school-setup.update');
            Route::get('/school-setup/settings', [App\Http\Controllers\Admin\SchoolSetupController::class, 'settings'])->name('school-setup.settings');
            Route::put('/school-setup/settings', [App\Http\Controllers\Admin\SchoolSetupController::class, 'updateSettings'])->name('school-setup.settings.update');
            Route::get('/school-setup/logs', [App\Http\Controllers\Admin\SchoolSetupController::class, 'logs'])->name('school-setup.logs');

            // User Management
            Route::get('/user-management', [App\Http\Controllers\Admin\UserManagementController::class, 'index'])->name('user-management.index');
            Route::get('/user-management/create', [App\Http\Controllers\Admin\UserManagementController::class, 'create'])->name('user-management.create');
            Route::post('/user-management', [App\Http\Controllers\Admin\UserManagementController::class, 'store'])->name('user-management.store');
            Route::get('/user-management/{user}', [App\Http\Controllers\Admin\UserManagementController::class, 'show'])->name('user-management.show');
            Route::get('/user-management/{user}/edit', [App\Http\Controllers\Admin\UserManagementController::class, 'edit'])->name('user-management.edit');
            Route::put('/user-management/{user}', [App\Http\Controllers\Admin\UserManagementController::class, 'update'])->name('user-management.update');
            Route::delete('/user-management/{user}', [App\Http\Controllers\Admin\UserManagementController::class, 'destroy'])->name('user-management.destroy');
            Route::put('/user-management/{user}/reset-password', [App\Http\Controllers\Admin\UserManagementController::class, 'resetPassword'])->name('user-management.reset-password');
            Route::put('/user-management/{user}/toggle-status', [App\Http\Controllers\Admin\UserManagementController::class, 'toggleStatus'])->name('user-management.toggle-status');

            // Employee Management (HR)
            Route::get('/employees', [App\Http\Controllers\Admin\EmployeeController::class, 'index'])->name('employees.index');
            Route::get('/employees/create', [App\Http\Controllers\Admin\EmployeeController::class, 'create'])->name('employees.create');
            Route::post('/employees', [App\Http\Controllers\Admin\EmployeeController::class, 'store'])->name('employees.store');
            Route::get('/employees/{employee}', [App\Http\Controllers\Admin\EmployeeController::class, 'show'])->name('employees.show');
            Route::get('/employees/{employee}/edit', [App\Http\Controllers\Admin\EmployeeController::class, 'edit'])->name('employees.edit');
            Route::put('/employees/{employee}', [App\Http\Controllers\Admin\EmployeeController::class, 'update'])->name('employees.update');
            Route::delete('/employees/{employee}', [App\Http\Controllers\Admin\EmployeeController::class, 'destroy'])->name('employees.destroy');
            Route::put('/employees/{employee}/terminate', [App\Http\Controllers\Admin\EmployeeController::class, 'terminate'])->name('employees.terminate');
            Route::post('/employees/{employee}/qualifications', [App\Http\Controllers\Admin\EmployeeController::class, 'addQualification'])->name('employees.qualifications.store');
            Route::delete('/employees/{employee}/qualifications/{qualification}', [App\Http\Controllers\Admin\EmployeeController::class, 'deleteQualification'])->name('employees.qualifications.destroy');

            // Department Management
            Route::get('/departments', [App\Http\Controllers\Admin\DepartmentController::class, 'index'])->name('departments.index');
            Route::get('/departments/create', [App\Http\Controllers\Admin\DepartmentController::class, 'create'])->name('departments.create');
            Route::post('/departments', [App\Http\Controllers\Admin\DepartmentController::class, 'store'])->name('departments.store');
            Route::get('/departments/{department}', [App\Http\Controllers\Admin\DepartmentController::class, 'show'])->name('departments.show');
            Route::get('/departments/{department}/edit', [App\Http\Controllers\Admin\DepartmentController::class, 'edit'])->name('departments.edit');
            Route::put('/departments/{department}', [App\Http\Controllers\Admin\DepartmentController::class, 'update'])->name('departments.update');
            Route::delete('/departments/{department}', [App\Http\Controllers\Admin\DepartmentController::class, 'destroy'])->name('departments.destroy');

            // Leave Management
            Route::get('/leaves', [App\Http\Controllers\Admin\LeaveController::class, 'index'])->name('leaves.index');
            Route::get('/leaves/create', [App\Http\Controllers\Admin\LeaveController::class, 'create'])->name('leaves.create');
            Route::post('/leaves', [App\Http\Controllers\Admin\LeaveController::class, 'store'])->name('leaves.store');
            Route::get('/leaves/{leave}', [App\Http\Controllers\Admin\LeaveController::class, 'show'])->name('leaves.show');
            Route::post('/leaves/{leave}/approve', [App\Http\Controllers\Admin\LeaveController::class, 'approve'])->name('leaves.approve');
            Route::post('/leaves/{leave}/reject', [App\Http\Controllers\Admin\LeaveController::class, 'reject'])->name('leaves.reject');
            Route::post('/leaves/{leave}/cancel', [App\Http\Controllers\Admin\LeaveController::class, 'cancel'])->name('leaves.cancel');
            Route::delete('/leaves/{leave}', [App\Http\Controllers\Admin\LeaveController::class, 'destroy'])->name('leaves.destroy');

            // Payroll Management
            Route::get('/payroll', [App\Http\Controllers\Admin\PayrollController::class, 'index'])->name('payrolls.index');
            Route::get('/payroll/create', [App\Http\Controllers\Admin\PayrollController::class, 'create'])->name('payrolls.create');
            Route::post('/payroll/process', [App\Http\Controllers\Admin\PayrollController::class, 'process'])->name('payrolls.process');
            Route::get('/payroll/{payroll}', [App\Http\Controllers\Admin\PayrollController::class, 'show'])->name('payrolls.show');
            Route::get('/payroll/{payroll}/bulk-payslips', [App\Http\Controllers\Admin\PayrollController::class, 'bulkPayslips'])->name('payrolls.bulk-payslips');
            Route::get('/payroll/{payroll}/payslip/{employee}', [App\Http\Controllers\Admin\PayrollController::class, 'payslip'])->name('payrolls.payslip');
            Route::post('/payroll/{payroll}/payslip/{employee}/email', [App\Http\Controllers\Admin\PayrollController::class, 'emailPayslip'])->name('payrolls.email-payslip');
            Route::get('/payroll/{payroll}/statutory-report', [App\Http\Controllers\Admin\PayrollController::class, 'statutoryReport'])->name('payrolls.statutory-report');
            Route::get('/payroll/{payroll}/export-statutory/{type}', [App\Http\Controllers\Admin\PayrollController::class, 'exportStatutory'])->name('payrolls.export-statutory');
            Route::get('/payroll/{payroll}/export-tarms', [App\Http\Controllers\Admin\PayrollController::class, 'exportTarms'])->name('payrolls.export-tarms');
            Route::post('/payroll/{payroll}/approve', [App\Http\Controllers\Admin\PayrollController::class, 'approve'])->name('payrolls.approve');
            Route::post('/payroll/{payroll}/mark-paid', [App\Http\Controllers\Admin\PayrollController::class, 'markPaid'])->name('payrolls.mark-paid');
            Route::delete('/payroll/{payroll}', [App\Http\Controllers\Admin\PayrollController::class, 'destroy'])->name('payrolls.destroy');

            // Loan Management
            Route::get('/loans', [App\Http\Controllers\Admin\LoanController::class, 'index'])->name('loans.index');
            Route::get('/loans/create', [App\Http\Controllers\Admin\LoanController::class, 'create'])->name('loans.create');
            Route::post('/loans', [App\Http\Controllers\Admin\LoanController::class, 'store'])->name('loans.store');
            Route::get('/loans/{loan}', [App\Http\Controllers\Admin\LoanController::class, 'show'])->name('loans.show');
            Route::post('/loans/{loan}/settle', [App\Http\Controllers\Admin\LoanController::class, 'settle'])->name('loans.settle');
            Route::post('/loans/{loan}/repayments', [App\Http\Controllers\Admin\LoanController::class, 'recordRepayment'])->name('loans.repayments.store');

            // Career Guidance
            Route::get('/career-guidance', [App\Http\Controllers\Admin\CareerGuidanceController::class, 'index'])->name('career-guidance.index');
            Route::post('/career-guidance/assess', [App\Http\Controllers\Admin\CareerGuidanceController::class, 'assess'])->name('career-guidance.assess');
            Route::get('/career-guidance/assessments/{assessment}', [App\Http\Controllers\Admin\CareerGuidanceController::class, 'show'])->name('career-guidance.show');
            Route::get('/career-guidance/paths', [App\Http\Controllers\Admin\CareerGuidanceController::class, 'paths'])->name('career-guidance.paths');
            Route::post('/career-guidance/paths', [App\Http\Controllers\Admin\CareerGuidanceController::class, 'storePath'])->name('career-guidance.paths.store');
            Route::put('/career-guidance/paths/{path}', [App\Http\Controllers\Admin\CareerGuidanceController::class, 'updatePath'])->name('career-guidance.paths.update');
            Route::delete('/career-guidance/paths/{path}', [App\Http\Controllers\Admin\CareerGuidanceController::class, 'destroyPath'])->name('career-guidance.paths.destroy');
            Route::get('/career-guidance/interests', [App\Http\Controllers\Admin\CareerGuidanceController::class, 'interests'])->name('career-guidance.interests');
            Route::get('/career-guidance/students', [App\Http\Controllers\Admin\CareerGuidanceController::class, 'students'])->name('career-guidance.students');

            // Timetable Periods Configuration
            Route::get('/timetables/periods', [\App\Http\Controllers\Admin\TimetablePeriodController::class, 'index'])->name('timetables.periods.index');
            Route::post('/timetables/periods', [\App\Http\Controllers\Admin\TimetablePeriodController::class, 'store'])->name('timetables.periods.store');
            Route::post('/timetables/periods/seed-defaults', [\App\Http\Controllers\Admin\TimetablePeriodController::class, 'seedDefaults'])->name('timetables.periods.seed-defaults');
            Route::put('/timetables/periods/{period}', [\App\Http\Controllers\Admin\TimetablePeriodController::class, 'update'])->name('timetables.periods.update');
            Route::delete('/timetables/periods/{period}', [\App\Http\Controllers\Admin\TimetablePeriodController::class, 'destroy'])->name('timetables.periods.destroy');

            // Timetable Fixed Activities
            Route::get('/timetables/fixed-activities', [\App\Http\Controllers\Admin\TimetableFixedActivityController::class, 'index'])->name('timetables.fixed-activities.index');
            Route::post('/timetables/fixed-activities', [\App\Http\Controllers\Admin\TimetableFixedActivityController::class, 'store'])->name('timetables.fixed-activities.store');
            Route::put('/timetables/fixed-activities/{fixedActivity}', [\App\Http\Controllers\Admin\TimetableFixedActivityController::class, 'update'])->name('timetables.fixed-activities.update');
            Route::delete('/timetables/fixed-activities/{fixedActivity}', [\App\Http\Controllers\Admin\TimetableFixedActivityController::class, 'destroy'])->name('timetables.fixed-activities.destroy');

            // Timetable Examinations
            Route::get('/timetables/examinations', [\App\Http\Controllers\Admin\TimetableExaminationController::class, 'index'])->name('timetables.examinations.index');
            Route::post('/timetables/examinations', [\App\Http\Controllers\Admin\TimetableExaminationController::class, 'store'])->name('timetables.examinations.store');
            Route::put('/timetables/examinations/{examination}', [\App\Http\Controllers\Admin\TimetableExaminationController::class, 'update'])->name('timetables.examinations.update');
            Route::delete('/timetables/examinations/{examination}', [\App\Http\Controllers\Admin\TimetableExaminationController::class, 'destroy'])->name('timetables.examinations.destroy');

            // Timetable Management
            Route::get('/timetables', [\App\Http\Controllers\Admin\TimetableController::class, 'index'])->name('timetables.index');
            Route::get('/timetables/create', [\App\Http\Controllers\Admin\TimetableController::class, 'create'])->name('timetables.create');
            Route::post('/timetables', [\App\Http\Controllers\Admin\TimetableController::class, 'store'])->name('timetables.store');
            Route::get('/timetables/{timetable}', [\App\Http\Controllers\Admin\TimetableController::class, 'show'])->name('timetables.show');
            Route::get('/timetables/{timetable}/edit', [\App\Http\Controllers\Admin\TimetableController::class, 'edit'])->name('timetables.edit');
            Route::put('/timetables/{timetable}', [\App\Http\Controllers\Admin\TimetableController::class, 'update'])->name('timetables.update');
            Route::delete('/timetables/{timetable}', [\App\Http\Controllers\Admin\TimetableController::class, 'destroy'])->name('timetables.destroy');
            Route::post('/timetables/{timetable}/publish', [\App\Http\Controllers\Admin\TimetableController::class, 'publish'])->name('timetables.publish');
            Route::post('/timetables/{timetable}/unpublish', [\App\Http\Controllers\Admin\TimetableController::class, 'unpublish'])->name('timetables.unpublish');
            Route::get('/timetables/{timetable}/conflicts', [\App\Http\Controllers\Admin\TimetableController::class, 'conflicts'])->name('timetables.conflicts');
            Route::get('/timetables/{timetable}/validate', [\App\Http\Controllers\Admin\TimetableController::class, 'validateSchedule'])->name('timetables.validate');
            Route::get('/timetables/{timetable}/export', [\App\Http\Controllers\Admin\TimetableController::class, 'export'])->name('timetables.export');

            // Timetable Manual Slot Editing & Simulation
            Route::post('/timetables/{timetable}/slots', [\App\Http\Controllers\Admin\TimetableSlotController::class, 'store'])->name('timetables.slots.store');
            Route::put('/timetables/{timetable}/slots/{slot}', [\App\Http\Controllers\Admin\TimetableSlotController::class, 'update'])->name('timetables.slots.update');
            Route::delete('/timetables/{timetable}/slots/{slot}', [\App\Http\Controllers\Admin\TimetableSlotController::class, 'destroy'])->name('timetables.slots.destroy');
            Route::post('/timetables/{timetable}/slots/{slot}/lock', [\App\Http\Controllers\Admin\TimetableSlotController::class, 'lock'])->name('timetables.slots.lock');
            Route::post('/timetables/{timetable}/slots/{slot}/unlock', [\App\Http\Controllers\Admin\TimetableSlotController::class, 'unlock'])->name('timetables.slots.unlock');
            Route::post('/timetables/{timetable}/check-conflict', [\App\Http\Controllers\Admin\TimetableSlotController::class, 'checkConflict'])->name('timetables.check-conflict');

            // Phase 3D Timetable Requirements
            Route::get('/timetables/{timetable}/requirements', [\App\Http\Controllers\Admin\TimetableRequirementController::class, 'index'])->name('timetables.requirements.index');
            Route::post('/timetables/{timetable}/requirements', [\App\Http\Controllers\Admin\TimetableRequirementController::class, 'store'])->name('timetables.requirements.store');
            Route::post('/timetables/{timetable}/requirements/import-curriculum', [\App\Http\Controllers\Admin\TimetableRequirementController::class, 'importFromCurriculum'])->name('timetables.requirements.import');
            Route::delete('/timetables/{timetable}/requirements/{requirement}', [\App\Http\Controllers\Admin\TimetableRequirementController::class, 'destroy'])->name('timetables.requirements.destroy');

            // Phase 3D Timetable Generation, Optimization, Simulation & Candidates
            Route::get('/timetables/{timetable}/generate', [\App\Http\Controllers\Admin\TimetableGenerationController::class, 'showGenerate'])->name('timetables.generate.show');
            Route::post('/timetables/{timetable}/generate', [\App\Http\Controllers\Admin\TimetableGenerationController::class, 'generate'])->name('timetables.generate.run');
            Route::post('/timetables/{timetable}/simulate-generation', [\App\Http\Controllers\Admin\TimetableGenerationController::class, 'simulate'])->name('timetables.simulate');
            Route::get('/timetables/{timetable}/candidates', [\App\Http\Controllers\Admin\TimetableGenerationController::class, 'candidates'])->name('timetables.candidates.index');
            Route::get('/timetables/{timetable}/candidates/{candidate}', [\App\Http\Controllers\Admin\TimetableGenerationController::class, 'showCandidate'])->name('timetables.candidates.show');
            Route::get('/timetables/{timetable}/compare', [\App\Http\Controllers\Admin\TimetableGenerationController::class, 'compare'])->name('timetables.compare');
            Route::post('/timetables/{timetable}/candidates/{candidate}/apply', [\App\Http\Controllers\Admin\TimetableGenerationController::class, 'applyCandidate'])->name('timetables.candidates.apply');

            // Phase 3E Master Operations, Live Changes, Absences & Substitutions
            Route::get('/timetables-operations', [\App\Http\Controllers\Admin\TimetableOperationsController::class, 'index'])->name('timetables.operations');
            Route::get('/timetables/{timetable}/changes', [\App\Http\Controllers\Admin\TimetableOperationsController::class, 'changes'])->name('timetables.changes');
            Route::post('/timetables/{timetable}/slots/{slot}/change-teacher', [\App\Http\Controllers\Admin\TimetableOperationsController::class, 'changeTeacher'])->name('timetables.slots.change-teacher');
            Route::post('/timetables/{timetable}/slots/{slot}/change-room', [\App\Http\Controllers\Admin\TimetableOperationsController::class, 'changeRoom'])->name('timetables.slots.change-room');
            Route::post('/timetables/{timetable}/slots/{slot}/move', [\App\Http\Controllers\Admin\TimetableOperationsController::class, 'moveLesson'])->name('timetables.slots.move');
            Route::post('/timetables/{timetable}/slots/{slot}/cancel', [\App\Http\Controllers\Admin\TimetableOperationsController::class, 'cancelLesson'])->name('timetables.slots.cancel');
            Route::post('/timetables/{timetable}/slots/{slot}/restore', [\App\Http\Controllers\Admin\TimetableOperationsController::class, 'restoreLesson'])->name('timetables.slots.restore');

            // Teacher Absences
            Route::get('/timetables-absences', [\App\Http\Controllers\Admin\TimetableAbsenceController::class, 'index'])->name('timetables.absences.index');
            Route::post('/timetables-absences', [\App\Http\Controllers\Admin\TimetableAbsenceController::class, 'store'])->name('timetables.absences.store');
            Route::get('/timetables-absences/{absence}', [\App\Http\Controllers\Admin\TimetableAbsenceController::class, 'show'])->name('timetables.absences.show');
            Route::post('/timetables-absences/{absence}/cancel', [\App\Http\Controllers\Admin\TimetableAbsenceController::class, 'cancel'])->name('timetables.absences.cancel');

            // Teacher Substitutions
            Route::get('/timetables-substitutions', [\App\Http\Controllers\Admin\TimetableSubstitutionController::class, 'index'])->name('timetables.substitutions.index');
            Route::get('/timetables/slots/{slot}/substitutions/recommend', [\App\Http\Controllers\Admin\TimetableSubstitutionController::class, 'recommend'])->name('timetables.substitutions.recommend');
            Route::post('/timetables/slots/{slot}/substitutions', [\App\Http\Controllers\Admin\TimetableSubstitutionController::class, 'store'])->name('timetables.substitutions.store');
            Route::post('/timetables-substitutions/{substitution}/approve', [\App\Http\Controllers\Admin\TimetableSubstitutionController::class, 'approve'])->name('timetables.substitutions.approve');
            Route::post('/timetables-substitutions/{substitution}/reject', [\App\Http\Controllers\Admin\TimetableSubstitutionController::class, 'reject'])->name('timetables.substitutions.reject');

            Route::get('/schemes-of-work', [App\Http\Controllers\Admin\SchemeOfWorkManagementController::class, 'index'])->name('schemes-of-work.index');
            Route::get('/schemes-of-work/teacher/{teacher}', [App\Http\Controllers\Admin\SchemeOfWorkManagementController::class, 'teacherSchemes'])->name('schemes-of-work.teacher');
            Route::get('/schemes-of-work/{schemeOfWork}', [App\Http\Controllers\Admin\SchemeOfWorkManagementController::class, 'show'])->name('schemes-of-work.show');
            Route::get('/schemes-of-work/{schemeOfWork}/print', [App\Http\Controllers\Admin\SchemeOfWorkManagementController::class, 'print'])->name('schemes-of-work.print');
            Route::post('/schemes-of-work/{schemeOfWork}/approve', [App\Http\Controllers\Admin\SchemeOfWorkManagementController::class, 'approve'])->name('schemes-of-work.approve');
            Route::post('/schemes-of-work/{schemeOfWork}/reject', [App\Http\Controllers\Admin\SchemeOfWorkManagementController::class, 'reject'])->name('schemes-of-work.reject');
        });

    // Academic -> Exams & Assignments -> End-of-Term Performance Reports (Accessible to Teachers and Leadership)
    Route::middleware(['tenant', 'role:super-admin|school-admin|headmaster|deputy-headmaster|teacher'])
        ->prefix('admin')
        ->name('admin.')
        ->group(function () {
            Route::prefix('exams/performance-reports')->name('exams.performance-reports.')->group(function () {
                Route::get('/', [PerformanceReportController::class, 'index'])->name('index');
                Route::get('/my-subjects', [PerformanceReportController::class, 'mySubjects'])->name('my-subjects');
                Route::get('/entry/{class}/{subject}', [PerformanceReportController::class, 'teacherEntry'])->name('teacher-entry');
                Route::post('/subjects/{subjectItem}/save', [PerformanceReportController::class, 'saveSubjectEvaluation'])->name('save-subject');
                Route::post('/calculate-preview', [PerformanceReportController::class, 'calculateGradePreview'])->name('calculate-preview');
                Route::get('/{report}', [PerformanceReportController::class, 'show'])->name('show');
                Route::post('/{report}/comment', [PerformanceReportController::class, 'saveLeadershipComment'])->name('save-comment');
                Route::post('/{report}/sign', [PerformanceReportController::class, 'applySignature'])->name('sign');
                Route::post('/{report}/stamp', [PerformanceReportController::class, 'applyStamp'])->name('stamp');
                Route::post('/{report}/finalize', [PerformanceReportController::class, 'finalize'])->name('finalize');
                Route::post('/{report}/reopen', [PerformanceReportController::class, 'reopen'])->name('reopen');
                Route::get('/{report}/pdf', [PerformanceReportController::class, 'exportPdf'])->name('pdf');
                Route::get('/{report}/stream-pdf', [PerformanceReportController::class, 'streamPdf'])->name('stream-pdf');
                Route::post('/release-policy', [PerformanceReportController::class, 'updateReleasePolicy'])->name('update-release-policy');
                Route::post('/initialize', [PerformanceReportController::class, 'initializeReports'])->name('initialize');
            });
        });

    Route::middleware(['auth', 'tenant', 'role:teacher|super-admin'])
        ->prefix('teacher')
        ->name('teacher.')
        ->group(function () {
            Route::get('/dashboard', [\App\Http\Controllers\Portal\TeacherController::class, 'dashboard'])->name('dashboard');
            Route::get('/profile', [\App\Http\Controllers\Portal\TeacherController::class, 'profile'])->name('profile');
            Route::get('/classes/{class}', [\App\Http\Controllers\Portal\TeacherController::class, 'showClass'])->name('classes.show');
            Route::get('/timetable', [\App\Http\Controllers\Portal\TeacherTimetableController::class, 'index'])->name('timetable.index');
            Route::get('/timetable/today', [\App\Http\Controllers\Portal\TeacherTimetableController::class, 'today'])->name('timetable.today');

            Route::get('/schemes-of-work', [\App\Http\Controllers\Portal\SchemeOfWorkController::class, 'index'])->name('schemes-of-work.index');
            Route::get('/schemes-of-work/create', [\App\Http\Controllers\Portal\SchemeOfWorkController::class, 'create'])->name('schemes-of-work.create');
            Route::post('/schemes-of-work', [\App\Http\Controllers\Portal\SchemeOfWorkController::class, 'store'])->name('schemes-of-work.store');
            Route::get('/schemes-of-work/{schemeOfWork}', [\App\Http\Controllers\Portal\SchemeOfWorkController::class, 'show'])->name('schemes-of-work.show');
            Route::get('/schemes-of-work/{schemeOfWork}/print', [\App\Http\Controllers\Portal\SchemeOfWorkController::class, 'print'])->name('schemes-of-work.print');
            Route::get('/schemes-of-work/{schemeOfWork}/edit', [\App\Http\Controllers\Portal\SchemeOfWorkController::class, 'edit'])->name('schemes-of-work.edit');
            Route::put('/schemes-of-work/{schemeOfWork}', [\App\Http\Controllers\Portal\SchemeOfWorkController::class, 'update'])->name('schemes-of-work.update');
            Route::get('/schemes-of-work/{schemeOfWork}/preview', [\App\Http\Controllers\Portal\SchemeOfWorkController::class, 'preview'])->name('schemes-of-work.preview');
            Route::post('/schemes-of-work/{schemeOfWork}/submit', [\App\Http\Controllers\Portal\SchemeOfWorkController::class, 'submit'])->name('schemes-of-work.submit');
            Route::delete('/schemes-of-work/{schemeOfWork}', [\App\Http\Controllers\Portal\SchemeOfWorkController::class, 'destroy'])->name('schemes-of-work.destroy');

            // AI Resource Finder Routes
            Route::post('/ai-resources/search', [\App\Http\Controllers\Portal\AIResourceController::class, 'search'])->name('ai-resources.search');
            Route::get('/ai-resources/curriculum', [\App\Http\Controllers\Portal\AIResourceController::class, 'curriculum'])->name('ai-resources.curriculum');
            Route::get('/ai-resources/metadata', [\App\Http\Controllers\Portal\AIResourceController::class, 'metadata'])->name('ai-resources.metadata');

            // Career Guidance
            Route::get('/career-guidance', [\App\Http\Controllers\Portal\CareerGuidanceController::class, 'index'])->name('career-guidance.index');
            Route::get('/career-guidance/assessments/{assessment}', [\App\Http\Controllers\Portal\CareerGuidanceController::class, 'show'])->name('career-guidance.show');

            // Flash Cards
            Route::get('/flash-cards', [\App\Http\Controllers\Portal\FlashCardController::class, 'index'])->name('flash-cards.index');
            Route::get('/flash-cards/create', [\App\Http\Controllers\Portal\FlashCardController::class, 'create'])->name('flash-cards.create');
            Route::post('/flash-cards', [\App\Http\Controllers\Portal\FlashCardController::class, 'store'])->name('flash-cards.store');
            Route::get('/flash-cards/{flashCardSet}', [\App\Http\Controllers\Portal\FlashCardController::class, 'show'])->name('flash-cards.show');
            Route::get('/flash-cards/{flashCardSet}/edit', [\App\Http\Controllers\Portal\FlashCardController::class, 'edit'])->name('flash-cards.edit');
            Route::put('/flash-cards/{flashCardSet}', [\App\Http\Controllers\Portal\FlashCardController::class, 'update'])->name('flash-cards.update');
            Route::post('/flash-cards/{flashCardSet}/publish', [\App\Http\Controllers\Portal\FlashCardController::class, 'publish'])->name('flash-cards.publish');
            Route::delete('/flash-cards/{flashCardSet}', [\App\Http\Controllers\Portal\FlashCardController::class, 'destroy'])->name('flash-cards.destroy');
            Route::post('/flash-cards/generate', [\App\Http\Controllers\Portal\FlashCardController::class, 'generate'])->name('flash-cards.generate');
        });

    Route::middleware(['auth', 'tenant', 'role:student|super-admin'])
        ->prefix('student')
        ->name('student.')
        ->group(function () {
            Route::get('/dashboard', [StudentController::class, 'dashboard'])->name('dashboard');
            Route::get('/profile', [StudentController::class, 'profile'])->name('profile');
            Route::get('/timetable', [\App\Http\Controllers\Portal\StudentTimetableController::class, 'index'])->name('timetable.index');
            Route::get('/timetable/today', [\App\Http\Controllers\Portal\StudentTimetableController::class, 'today'])->name('timetable.today');
            Route::get('/fees', [StudentController::class, 'fees'])->name('fees');
            Route::get('/results', [StudentController::class, 'results'])->name('results');
            Route::get('/career-counsellor', [StudentController::class, 'careerCounsellor'])->name('counsellor');
            Route::get('/career-counsellor/welcome', [StudentController::class, 'counsellorWelcome'])->name('counsellor.welcome');
            Route::post('/career-counsellor/chat', [StudentController::class, 'counsellorChat'])->name('counsellor.chat');

            // Flash Cards
            Route::get('/flash-cards', [\App\Http\Controllers\Portal\StudentFlashCardController::class, 'index'])->name('flash-cards.index');
            Route::get('/flash-cards/{flashCardSet}', [\App\Http\Controllers\Portal\StudentFlashCardController::class, 'study'])->name('flash-cards.study');
            Route::post('/flash-cards/{flashCardSet}/start', [\App\Http\Controllers\Portal\StudentFlashCardController::class, 'startSession'])->name('flash-cards.start-session');
            Route::post('/flash-cards/result', [\App\Http\Controllers\Portal\StudentFlashCardController::class, 'submitResult'])->name('flash-cards.submit-result');
            Route::post('/flash-cards/session/{session}/complete', [\App\Http\Controllers\Portal\StudentFlashCardController::class, 'completeSession'])->name('flash-cards.complete-session');
        });

    // Notifications
    Route::get('/notifications', [\App\Http\Controllers\NotificationController::class, 'index'])->name('notifications.index');
    Route::post('/notifications/{id}/read', [\App\Http\Controllers\NotificationController::class, 'markAsRead'])->name('notifications.read');
    Route::post('/notifications/read-all', [\App\Http\Controllers\NotificationController::class, 'markAllAsRead'])->name('notifications.read-all');
    Route::get('/notifications/unread-count', [\App\Http\Controllers\NotificationController::class, 'unreadCount'])->name('notifications.unread-count');

    Route::middleware(['auth', 'tenant', 'role:parent|super-admin'])
        ->prefix('parent')
        ->name('parent.')
        ->group(function () {
            Route::get('/dashboard', [ParentController::class, 'dashboard'])->name('dashboard');
            Route::get('/profile', [ParentController::class, 'profile'])->name('profile');
            Route::get('/students/{student}/fees', [ParentController::class, 'studentFees'])->name('students.fees');
            Route::get('/students/{student}/results', [ParentController::class, 'studentResults'])->name('students.results');
            Route::get('/students/{student}/statement', [ParentController::class, 'studentStatement'])->name('students.statement');
        });

    Route::middleware(['auth', 'tenant', 'role:librarian|super-admin'])
        ->prefix('librarian')
        ->name('librarian.')
        ->group(function () {
            Route::get('/dashboard', [LibrarianController::class, 'dashboard'])->name('dashboard');
            Route::get('/profile', [LibrarianController::class, 'profile'])->name('profile');

            // Book Management
            Route::get('/books', [LibrarianController::class, 'booksIndex'])->name('books.index');
            Route::get('/books/create', [LibrarianController::class, 'booksCreate'])->name('books.create');
            Route::post('/books', [LibrarianController::class, 'booksStore'])->name('books.store');
            Route::get('/books/{book}', [LibrarianController::class, 'booksShow'])->name('books.show');
            Route::get('/books/{book}/edit', [LibrarianController::class, 'booksEdit'])->name('books.edit');
            Route::put('/books/{book}', [LibrarianController::class, 'booksUpdate'])->name('books.update');
            Route::delete('/books/{book}', [LibrarianController::class, 'booksDestroy'])->name('books.destroy');

            // Borrow Management
            Route::get('/borrow', [LibrarianController::class, 'borrowIndex'])->name('borrow.index');
            Route::post('/borrow', [LibrarianController::class, 'borrowStore'])->name('borrow.store');
            Route::post('/return/{borrowRecord}', [LibrarianController::class, 'returnBook'])->name('borrow.return');

            // Reports
            Route::get('/reports/popular', [LibrarianController::class, 'popularBooksReport'])->name('reports.popular');
            Route::get('/reports/overdue', [LibrarianController::class, 'overdueBooksReport'])->name('reports.overdue');
        });

    Route::middleware(['tenant', 'role:super-admin|school-admin|headmaster|bursar|accountant|procurement-officer|stores-person'])
        ->prefix('admin')
        ->name('admin.')
        ->group(function () {
            Route::get('inventory', [\App\Http\Controllers\Admin\InventoryController::class, 'dashboard'])
                ->name('inventory.index')->middleware('permission:inventory.view');

            Route::get('inventory/categories', [\App\Http\Controllers\Admin\InventoryController::class, 'categories'])
                ->name('inventory.categories.index')->middleware('permission:inventory.view');
            Route::get('inventory/categories/create', [\App\Http\Controllers\Admin\InventoryController::class, 'createCategory'])
                ->name('inventory.categories.create')->middleware('permission:inventory.catalog.manage');
            Route::post('inventory/categories', [\App\Http\Controllers\Admin\InventoryController::class, 'storeCategory'])
                ->name('inventory.categories.store')->middleware('permission:inventory.catalog.manage');
            Route::get('inventory/categories/{category}/edit', [\App\Http\Controllers\Admin\InventoryController::class, 'editCategory'])
                ->name('inventory.categories.edit')->middleware('permission:inventory.catalog.manage|accounts.edit');
            Route::put('inventory/categories/{category}', [\App\Http\Controllers\Admin\InventoryController::class, 'updateCategory'])
                ->name('inventory.categories.update')->middleware('permission:inventory.catalog.manage|accounts.edit');

            Route::get('inventory/items', [\App\Http\Controllers\Admin\InventoryController::class, 'items'])
                ->name('inventory.items.index')->middleware('permission:inventory.view');
            Route::get('inventory/items/create', [\App\Http\Controllers\Admin\InventoryController::class, 'createItem'])
                ->name('inventory.items.create')->middleware('permission:inventory.catalog.manage');
            Route::post('inventory/items', [\App\Http\Controllers\Admin\InventoryController::class, 'storeItem'])
                ->name('inventory.items.store')->middleware('permission:inventory.catalog.manage');
            Route::get('inventory/items/{item}/edit', [\App\Http\Controllers\Admin\InventoryController::class, 'editItem'])
                ->name('inventory.items.edit')->middleware('permission:inventory.catalog.manage');
            Route::get('inventory/items/{item}/bincard', [\App\Http\Controllers\Admin\InventoryController::class, 'bincard'])
                ->name('inventory.items.bincard')->middleware('permission:inventory.view');
            Route::put('inventory/items/{item}', [\App\Http\Controllers\Admin\InventoryController::class, 'updateItem'])
                ->name('inventory.items.update')->middleware('permission:inventory.catalog.manage');

            Route::get('inventory/warehouses', [\App\Http\Controllers\Admin\InventoryController::class, 'warehouses'])
                ->name('inventory.warehouses.index')->middleware('permission:inventory.view');
            Route::get('inventory/warehouses/create', [\App\Http\Controllers\Admin\InventoryController::class, 'createWarehouse'])
                ->name('inventory.warehouses.create')->middleware('permission:inventory.warehouses.manage');
            Route::post('inventory/warehouses', [\App\Http\Controllers\Admin\InventoryController::class, 'storeWarehouse'])
                ->name('inventory.warehouses.store')->middleware('permission:inventory.warehouses.manage');
            Route::get('inventory/warehouses/{warehouse}/edit', [\App\Http\Controllers\Admin\InventoryController::class, 'editWarehouse'])
                ->name('inventory.warehouses.edit')->middleware('permission:inventory.warehouses.manage');
            Route::put('inventory/warehouses/{warehouse}', [\App\Http\Controllers\Admin\InventoryController::class, 'updateWarehouse'])
                ->name('inventory.warehouses.update')->middleware('permission:inventory.warehouses.manage');
        });

    Route::middleware(['tenant'])->prefix('admin')->name('admin.')->group(function () {
        Route::get('inventory/settings', [\App\Http\Controllers\Admin\InventorySettingsController::class, 'edit'])
            ->name('inventory.settings.edit')->middleware('permission:accounts.edit');
        Route::put('inventory/settings', [\App\Http\Controllers\Admin\InventorySettingsController::class, 'update'])
            ->name('inventory.settings.update')->middleware('permission:accounts.edit');
        Route::get('inventory/fixed-assets', [\App\Http\Controllers\Admin\SchoolFixedAssetController::class, 'index'])
            ->name('inventory.fixed-assets.index')->middleware('permission:inventory.assets.view|inventory.assets.manage');
        Route::get('inventory/fixed-assets/depreciation', [\App\Http\Controllers\Admin\SchoolFixedAssetController::class, 'depreciationIndex'])
            ->name('inventory.fixed-assets.depreciation')->middleware('permission:inventory.assets.view|inventory.assets.manage');
        Route::post('inventory/fixed-assets/depreciation/run', [\App\Http\Controllers\Admin\SchoolFixedAssetController::class, 'runDepreciation'])
            ->name('inventory.fixed-assets.depreciation.run')->middleware('permission:inventory.assets.manage');
        Route::get('inventory/fixed-assets/maintenance', [\App\Http\Controllers\Admin\SchoolFixedAssetController::class, 'maintenanceIndex'])
            ->name('inventory.fixed-assets.maintenance')->middleware('permission:inventory.assets.view|inventory.assets.manage');
        Route::put('inventory/fixed-assets/maintenance/{maintenance}/complete', [\App\Http\Controllers\Admin\SchoolFixedAssetController::class, 'maintenanceComplete'])
            ->name('inventory.fixed-assets.maintenance.complete')->middleware('permission:inventory.assets.manage');
        Route::get('inventory/fixed-assets/{fixedAsset}', [\App\Http\Controllers\Admin\SchoolFixedAssetController::class, 'show'])
            ->name('inventory.fixed-assets.show')->middleware('permission:inventory.assets.view|inventory.assets.manage');
        Route::put('inventory/fixed-assets/{fixedAsset}/custody', [\App\Http\Controllers\Admin\SchoolFixedAssetController::class, 'updateCustody'])
            ->name('inventory.fixed-assets.custody')->middleware('permission:inventory.assets.manage');
        Route::put('inventory/fixed-assets/{fixedAsset}/depreciation', [\App\Http\Controllers\Admin\SchoolFixedAssetController::class, 'updateDepreciation'])
            ->name('inventory.fixed-assets.depreciation.update')->middleware('permission:inventory.assets.manage');
        Route::post('inventory/fixed-assets/{fixedAsset}/transfer', [\App\Http\Controllers\Admin\SchoolFixedAssetController::class, 'transfer'])
            ->name('inventory.fixed-assets.transfer')->middleware('permission:inventory.assets.manage');
        Route::post('inventory/fixed-assets/{fixedAsset}/dispose', [\App\Http\Controllers\Admin\SchoolFixedAssetController::class, 'dispose'])
            ->name('inventory.fixed-assets.dispose')->middleware('permission:inventory.assets.manage');
        Route::post('inventory/fixed-assets/{fixedAsset}/maintenance', [\App\Http\Controllers\Admin\SchoolFixedAssetController::class, 'maintenanceStore'])
            ->name('inventory.fixed-assets.maintenance.store')->middleware('permission:inventory.assets.manage');
    });

    Route::middleware(['tenant'])->prefix('admin')->name('admin.')->group(function () {
        Route::get('inventory/stock-levels', [\App\Http\Controllers\Admin\InventoryStockTakeController::class, 'stockLevels'])
            ->name('inventory.stock-levels')->middleware('permission:inventory.stock-levels.manage');
        Route::put('inventory/stock-levels', [\App\Http\Controllers\Admin\InventoryStockTakeController::class, 'updateStockLevels'])
            ->name('inventory.stock-levels.update')->middleware('permission:inventory.stock-levels.manage');
        Route::get('inventory/stock-takes', [\App\Http\Controllers\Admin\InventoryStockTakeController::class, 'index'])
            ->name('inventory.stock-takes.index')->middleware('permission:inventory.stock-takes.view|inventory.stock-takes.create|inventory.stock-takes.approve');
        Route::get('inventory/stock-takes/create', [\App\Http\Controllers\Admin\InventoryStockTakeController::class, 'create'])
            ->name('inventory.stock-takes.create')->middleware('permission:inventory.stock-takes.create');
        Route::post('inventory/stock-takes', [\App\Http\Controllers\Admin\InventoryStockTakeController::class, 'store'])
            ->name('inventory.stock-takes.store')->middleware('permission:inventory.stock-takes.create');
        Route::get('inventory/stock-takes/{stockTake}/edit', [\App\Http\Controllers\Admin\InventoryStockTakeController::class, 'edit'])
            ->name('inventory.stock-takes.edit')->middleware('permission:inventory.stock-takes.create');
        Route::put('inventory/stock-takes/{stockTake}', [\App\Http\Controllers\Admin\InventoryStockTakeController::class, 'update'])
            ->name('inventory.stock-takes.update')->middleware('permission:inventory.stock-takes.create');
        Route::get('inventory/stock-takes/{stockTake}', [\App\Http\Controllers\Admin\InventoryStockTakeController::class, 'show'])
            ->name('inventory.stock-takes.show')->middleware('permission:inventory.stock-takes.view|inventory.stock-takes.create|inventory.stock-takes.approve');
        Route::post('inventory/stock-takes/{stockTake}/approve', [\App\Http\Controllers\Admin\InventoryStockTakeController::class, 'approve'])
            ->name('inventory.stock-takes.approve')->middleware('permission:inventory.stock-takes.approve');
        Route::post('inventory/stock-takes/{stockTake}/return', [\App\Http\Controllers\Admin\InventoryStockTakeController::class, 'returnForCorrection'])
            ->name('inventory.stock-takes.return')->middleware('permission:inventory.stock-takes.approve');
    });

    Route::middleware(['tenant'])->prefix('admin')->name('admin.')->group(function () {
        Route::get('inventory/stock-requests', [\App\Http\Controllers\Admin\InventoryStockRequestController::class, 'index'])
            ->name('inventory.stock-requests.index')->middleware('permission:inventory.stock-requests.view');
        Route::get('inventory/stock-requests/create', [\App\Http\Controllers\Admin\InventoryStockRequestController::class, 'create'])
            ->name('inventory.stock-requests.create')->middleware('permission:inventory.stock-requests.create');
        Route::post('inventory/stock-requests', [\App\Http\Controllers\Admin\InventoryStockRequestController::class, 'store'])
            ->name('inventory.stock-requests.store')->middleware('permission:inventory.stock-requests.create');
        Route::get('inventory/stock-requests/{stockRequest}/edit', [\App\Http\Controllers\Admin\InventoryStockRequestController::class, 'edit'])
            ->name('inventory.stock-requests.edit')->middleware('permission:inventory.stock-requests.create');
        Route::put('inventory/stock-requests/{stockRequest}', [\App\Http\Controllers\Admin\InventoryStockRequestController::class, 'update'])
            ->name('inventory.stock-requests.update')->middleware('permission:inventory.stock-requests.create');
        Route::get('inventory/stock-requests/{stockRequest}', [\App\Http\Controllers\Admin\InventoryStockRequestController::class, 'show'])
            ->name('inventory.stock-requests.show')->middleware('permission:inventory.stock-requests.view|inventory.stock-requests.approve|inventory.stock-issues.create');
        Route::post('inventory/stock-requests/{stockRequest}/approve', [\App\Http\Controllers\Admin\InventoryStockRequestController::class, 'approve'])
            ->name('inventory.stock-requests.approve')->middleware('permission:inventory.stock-requests.approve');
        Route::post('inventory/stock-requests/{stockRequest}/return', [\App\Http\Controllers\Admin\InventoryStockRequestController::class, 'returnForCorrection'])
            ->name('inventory.stock-requests.return')->middleware('permission:inventory.stock-requests.approve');
        Route::post('inventory/stock-requests/{stockRequest}/issue', [\App\Http\Controllers\Admin\InventoryStockRequestController::class, 'issue'])
            ->name('inventory.stock-requests.issue')->middleware('permission:inventory.stock-issues.create');
    });

    Route::middleware(['tenant'])->prefix('admin')->name('admin.')->group(function () {
        Route::get('procurement', [\App\Http\Controllers\Admin\ProcurementController::class, 'dashboard'])
            ->name('procurement.index')->middleware('permission:procurement.view|procurement.approve|procurement.requisitions.create|procurement.grv.view|procurement.supplier-invoices.view');
        Route::get('procurement/requisitions/create', [\App\Http\Controllers\Admin\ProcurementController::class, 'createRequisition'])
            ->name('procurement.requisitions.create')->middleware('permission:procurement.requisitions.create');
        Route::post('procurement/items/quick-store', [\App\Http\Controllers\Admin\ProcurementController::class, 'quickStoreItem'])
            ->name('procurement.items.quick-store')->middleware('permission:procurement.requisitions.create');
        Route::post('procurement/requisitions', [\App\Http\Controllers\Admin\ProcurementController::class, 'storeRequisition'])
            ->name('procurement.requisitions.store')->middleware('permission:procurement.requisitions.create');
        Route::get('procurement/requisitions/{requisition}', [\App\Http\Controllers\Admin\ProcurementController::class, 'showRequisition'])
            ->name('procurement.requisitions.show')->middleware('permission:procurement.requisitions.create|procurement.view|procurement.approve');
        Route::get('procurement/requisitions/{requisition}/edit', [\App\Http\Controllers\Admin\ProcurementController::class, 'editRequisition'])
            ->name('procurement.requisitions.edit')->middleware('permission:procurement.requisitions.create');
        Route::put('procurement/requisitions/{requisition}', [\App\Http\Controllers\Admin\ProcurementController::class, 'updateRequisition'])
            ->name('procurement.requisitions.update')->middleware('permission:procurement.requisitions.create');
        Route::post('procurement/requisitions/{requisition}/submit', [\App\Http\Controllers\Admin\ProcurementController::class, 'submitRequisition'])
            ->name('procurement.requisitions.submit')->middleware('permission:procurement.requisitions.create');
        Route::post('procurement/requisitions/{requisition}/review', [\App\Http\Controllers\Admin\ProcurementController::class, 'reviewRequisition'])
            ->name('procurement.requisitions.review')->middleware('permission:procurement.approve');
        Route::get('procurement/requisitions/{requisition}/ai-quotes', [\App\Http\Controllers\Admin\ProcurementAiQuoteController::class, 'index'])
            ->name('procurement.requisitions.ai-quotes')->middleware('permission:procurement.rfq.create|procurement.quotations.create|procurement.comparison.create|procurement.approve|procurement.view');
        Route::post('procurement/requisitions/{requisition}/ai-quotes/upload', [\App\Http\Controllers\Admin\ProcurementAiQuoteController::class, 'upload'])
            ->name('procurement.requisitions.ai-quotes.upload')->middleware('permission:procurement.rfq.create|procurement.quotations.create|procurement.comparison.create|procurement.approve');
        Route::post('procurement/requisitions/{requisition}/ai-quotes/save', [\App\Http\Controllers\Admin\ProcurementAiQuoteController::class, 'saveDraft'])
            ->name('procurement.requisitions.ai-quotes.save')->middleware('permission:procurement.rfq.create|procurement.quotations.create|procurement.comparison.create|procurement.approve');
        Route::post('procurement/requisitions/{requisition}/ai-quotes/sync', [\App\Http\Controllers\Admin\ProcurementAiQuoteController::class, 'syncToRfq'])
            ->name('procurement.requisitions.ai-quotes.sync')->middleware('permission:procurement.rfq.create|procurement.quotations.create|procurement.comparison.create|procurement.approve');
        Route::post('procurement/requisitions/{requisition}/minutes', [\App\Http\Controllers\Admin\ProcurementMinuteController::class, 'store'])
            ->name('procurement.requisitions.minutes.store')->middleware('permission:procurement.requisitions.create|procurement.view|procurement.approve|procurement.committee');
        Route::get('procurement/minutes/{minute}', [\App\Http\Controllers\Admin\ProcurementMinuteController::class, 'show'])
            ->name('procurement.minutes.show')->middleware('permission:procurement.requisitions.create|procurement.view|procurement.approve|procurement.committee');
        Route::get('procurement/minutes/{minute}/attachment', [\App\Http\Controllers\Admin\ProcurementMinuteController::class, 'downloadAttachment'])
            ->name('procurement.minutes.attachment')->middleware('permission:procurement.requisitions.create|procurement.view|procurement.approve|procurement.committee');
        Route::delete('procurement/minutes/{minute}', [\App\Http\Controllers\Admin\ProcurementMinuteController::class, 'destroy'])
            ->name('procurement.minutes.destroy')->middleware('permission:procurement.requisitions.create|procurement.view|procurement.approve|procurement.committee');
        Route::get('procurement/requisitions/{requisition}/purchase-order/create', [\App\Http\Controllers\Admin\ProcurementController::class, 'createPurchaseOrder'])
            ->name('procurement.purchase-orders.create')->middleware('permission:procurement.purchase-orders.create');
        Route::post('procurement/requisitions/{requisition}/purchase-order', [\App\Http\Controllers\Admin\ProcurementController::class, 'storePurchaseOrder'])
            ->name('procurement.purchase-orders.store')->middleware('permission:procurement.purchase-orders.create');
        Route::get('procurement/purchase-orders/{purchaseOrder}', [\App\Http\Controllers\Admin\ProcurementController::class, 'showPurchaseOrder'])
            ->name('procurement.purchase-orders.show')->middleware('permission:procurement.requisitions.create|procurement.view|procurement.approve|procurement.grv.view|procurement.supplier-invoices.view');
        Route::get('procurement/purchase-orders/{purchaseOrder}/print', [\App\Http\Controllers\Admin\ProcurementController::class, 'printPurchaseOrder'])
            ->name('procurement.purchase-orders.print')->middleware('permission:procurement.requisitions.create|procurement.view|procurement.approve|procurement.grv.view|procurement.supplier-invoices.view');
        Route::post('procurement/purchase-orders/{purchaseOrder}/issue', [\App\Http\Controllers\Admin\ProcurementController::class, 'issuePurchaseOrder'])
            ->name('procurement.purchase-orders.issue')->middleware('permission:procurement.purchase-orders.issue');
        Route::get('procurement/purchase-orders/{purchaseOrder}/goods-received-vouchers/create', [\App\Http\Controllers\Admin\ProcurementController::class, 'createGoodsReceivedVoucher'])
            ->name('procurement.goods-received-vouchers.create')->middleware('permission:procurement.grv.create');
        Route::post('procurement/purchase-orders/{purchaseOrder}/goods-received-vouchers', [\App\Http\Controllers\Admin\ProcurementController::class, 'storeGoodsReceivedVoucher'])
            ->name('procurement.goods-received-vouchers.store')->middleware('permission:procurement.grv.create');
        Route::get('procurement/goods-received-vouchers/{voucher}', [\App\Http\Controllers\Admin\ProcurementController::class, 'showGoodsReceivedVoucher'])
            ->name('procurement.goods-received-vouchers.show')->middleware('permission:procurement.grv.view|procurement.grv.create|procurement.view|procurement.supplier-invoices.view|procurement.supplier-invoices.create');
        Route::get('procurement/goods-received-vouchers/{voucher}/print', [\App\Http\Controllers\Admin\ProcurementController::class, 'printGoodsReceivedVoucher'])
            ->name('procurement.goods-received-vouchers.print')->middleware('permission:procurement.grv.view|procurement.grv.create|procurement.view|procurement.supplier-invoices.view|procurement.supplier-invoices.create');
        Route::get('procurement/goods-received-vouchers/{voucher}/supplier-invoice/create', [\App\Http\Controllers\Admin\ProcurementSupplierInvoiceController::class, 'create'])
            ->name('procurement.supplier-invoices.create')->middleware('permission:procurement.supplier-invoices.create');
        Route::post('procurement/goods-received-vouchers/{voucher}/supplier-invoice', [\App\Http\Controllers\Admin\ProcurementSupplierInvoiceController::class, 'store'])
            ->name('procurement.supplier-invoices.store')->middleware('permission:procurement.supplier-invoices.create');
        Route::get('procurement/supplier-invoices/{supplierInvoice}', [\App\Http\Controllers\Admin\ProcurementSupplierInvoiceController::class, 'show'])
            ->name('procurement.supplier-invoices.show')->middleware('permission:procurement.supplier-invoices.view|procurement.supplier-invoices.create|procurement.supplier-invoices.approve');
        Route::get('procurement/supplier-invoices/{supplierInvoice}/edit', [\App\Http\Controllers\Admin\ProcurementSupplierInvoiceController::class, 'edit'])
            ->name('procurement.supplier-invoices.edit')->middleware('permission:procurement.supplier-invoices.create');
        Route::put('procurement/supplier-invoices/{supplierInvoice}', [\App\Http\Controllers\Admin\ProcurementSupplierInvoiceController::class, 'update'])
            ->name('procurement.supplier-invoices.update')->middleware('permission:procurement.supplier-invoices.create');
        Route::post('procurement/supplier-invoices/{supplierInvoice}/review', [\App\Http\Controllers\Admin\ProcurementSupplierInvoiceController::class, 'review'])
            ->name('procurement.supplier-invoices.review')->middleware('permission:procurement.supplier-invoices.approve');

        // Procurement Tender & RFQ Cycle
        Route::get('procurement/rfq', [\App\Http\Controllers\Admin\ProcurementRfqController::class, 'index'])
            ->name('procurement.rfq.index')->middleware('permission:procurement.rfq.view|procurement.rfq.create|procurement.view|procurement.approve');
        Route::get('procurement/rfq/create', [\App\Http\Controllers\Admin\ProcurementRfqController::class, 'create'])
            ->name('procurement.rfq.create')->middleware('permission:procurement.rfq.create');
        Route::post('procurement/rfq', [\App\Http\Controllers\Admin\ProcurementRfqController::class, 'store'])
            ->name('procurement.rfq.store')->middleware('permission:procurement.rfq.create');
        Route::get('procurement/rfq/{rfq}', [\App\Http\Controllers\Admin\ProcurementRfqController::class, 'show'])
            ->name('procurement.rfq.show')->middleware('permission:procurement.rfq.view|procurement.rfq.create|procurement.view|procurement.approve');
        Route::post('procurement/rfq/{rfq}/publish', [\App\Http\Controllers\Admin\ProcurementRfqController::class, 'publish'])
            ->name('procurement.rfq.publish')->middleware('permission:procurement.rfq.publish|procurement.approve');
        Route::get('procurement/rfq/{rfq}/quotations/create', [\App\Http\Controllers\Admin\ProcurementRfqController::class, 'createQuotation'])
            ->name('procurement.rfq.quotations.create')->middleware('permission:procurement.quotations.create|procurement.rfq.create');
        Route::post('procurement/rfq/{rfq}/quotations', [\App\Http\Controllers\Admin\ProcurementRfqController::class, 'storeQuotation'])
            ->name('procurement.rfq.quotations.store')->middleware('permission:procurement.quotations.create|procurement.rfq.create');
        Route::get('procurement/quotations/{quotation}', [\App\Http\Controllers\Admin\ProcurementRfqController::class, 'showQuotation'])
            ->name('procurement.quotations.show')->middleware('permission:procurement.quotations.view|procurement.rfq.view|procurement.view');
        Route::get('procurement/rfq/{rfq}/comparison', [\App\Http\Controllers\Admin\ProcurementRfqController::class, 'comparison'])
            ->name('procurement.rfq.comparison')->middleware('permission:procurement.comparison.view|procurement.comparison.create|procurement.approve|procurement.view');
        Route::get('procurement/rfq/{rfq}/comparison/print', [\App\Http\Controllers\Admin\ProcurementRfqController::class, 'printComparison'])
            ->name('procurement.rfq.comparison.print')->middleware('permission:procurement.comparison.view|procurement.comparison.create|procurement.approve|procurement.view');
        Route::post('procurement/rfq/{rfq}/comparison', [\App\Http\Controllers\Admin\ProcurementRfqController::class, 'storeComparison'])
            ->name('procurement.rfq.comparison.store')->middleware('permission:procurement.comparison.create|procurement.approve');
        Route::post('procurement/rfq/{rfq}/comparison/approve', [\App\Http\Controllers\Admin\ProcurementRfqController::class, 'approveComparison'])
            ->name('procurement.rfq.comparison.approve')->middleware('permission:procurement.approve');

        // Goods Return to Vendor / Debit Notes
        Route::get('inventory/returns', [\App\Http\Controllers\Admin\PurchaseReturnController::class, 'index'])
            ->name('inventory.returns.index')->middleware('permission:inventory.returns.view|inventory.returns.create|inventory.view|inventory.manage');
        Route::get('inventory/vouchers/{voucher}/returns/create', [\App\Http\Controllers\Admin\PurchaseReturnController::class, 'create'])
            ->name('inventory.returns.create')->middleware('permission:inventory.returns.create|inventory.manage');
        Route::post('inventory/vouchers/{voucher}/returns', [\App\Http\Controllers\Admin\PurchaseReturnController::class, 'store'])
            ->name('inventory.returns.store')->middleware('permission:inventory.returns.create|inventory.manage');
        Route::get('inventory/returns/{purchaseReturn}', [\App\Http\Controllers\Admin\PurchaseReturnController::class, 'show'])
            ->name('inventory.returns.show')->middleware('permission:inventory.returns.view|inventory.returns.create|inventory.view|inventory.manage');
        Route::get('inventory/returns/{purchaseReturn}/print', [\App\Http\Controllers\Admin\PurchaseReturnController::class, 'print'])
            ->name('inventory.returns.print')->middleware('permission:inventory.returns.view|inventory.returns.create|inventory.view|inventory.manage');
    });

    // ICT Coordination & Staff Helpdesk Routes
    Route::prefix('ict')->name('ict.')->group(function () {
        // Staff / Teacher ICT Support Requests
        Route::get('/tickets/create', [\App\Http\Controllers\Ict\IctTicketController::class, 'create'])->name('tickets.create');
        Route::post('/tickets', [\App\Http\Controllers\Ict\IctTicketController::class, 'store'])->name('tickets.store');
        Route::get('/tickets/my-tickets', [\App\Http\Controllers\Ict\IctTicketController::class, 'myTickets'])->name('tickets.my-tickets');
        Route::get('/tickets/{ticket}', [\App\Http\Controllers\Ict\IctTicketController::class, 'show'])->name('tickets.show');

        // ICT Coordinator Desk (Coordinator, School Admin, Super Admin)
        Route::middleware(['role:ict-coordinator|super-admin|school-admin'])->group(function () {
            Route::get('/dashboard', [\App\Http\Controllers\Ict\IctCoordinatorController::class, 'dashboard'])->name('dashboard');
            Route::get('/tickets', [\App\Http\Controllers\Ict\IctTicketController::class, 'index'])->name('tickets.index');
            Route::put('/tickets/{ticket}/status', [\App\Http\Controllers\Ict\IctTicketController::class, 'updateStatus'])->name('tickets.update-status');

            Route::get('/devices', [\App\Http\Controllers\Ict\IctCoordinatorController::class, 'devices'])->name('devices.index');
            Route::post('/devices', [\App\Http\Controllers\Ict\IctCoordinatorController::class, 'storeDevice'])->name('devices.store');
            Route::put('/devices/{device}/condition', [\App\Http\Controllers\Ict\IctCoordinatorController::class, 'updateDeviceCondition'])->name('devices.update-condition');
        });
    });
});
