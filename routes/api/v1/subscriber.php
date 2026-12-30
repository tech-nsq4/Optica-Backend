<?php

use App\Http\Controllers\Api\V1\Subscriber\Appointments\AppointmentController;
use App\Http\Controllers\Api\V1\Subscriber\Auth\AuthController;
use App\Http\Controllers\Api\V1\Subscriber\Auth\SignupController;
use App\Http\Controllers\Api\V1\Subscriber\Billing\BillingController;
use App\Http\Controllers\Api\V1\Subscriber\Branches\BranchController;
use App\Http\Controllers\Api\V1\Subscriber\Brands\BrandController;
use App\Http\Controllers\Api\V1\Subscriber\Categories\CategoryController;
use App\Http\Controllers\Api\V1\Subscriber\Customers\CustomerController;
use App\Http\Controllers\Api\V1\Subscriber\Dashboard\DashboardController;
use App\Http\Controllers\Api\V1\Subscriber\Documents\DocumentController;
use App\Http\Controllers\Api\V1\Subscriber\Expenses\ExpenseController;
use App\Http\Controllers\Api\V1\Subscriber\FixedAssets\FixedAssetController;
use App\Http\Controllers\Api\V1\Subscriber\FollowUps\FollowUpController;
use App\Http\Controllers\Api\V1\Subscriber\Insurance\ClaimController as InsuranceClaimController;
use App\Http\Controllers\Api\V1\Subscriber\Insurance\EligibilityController as InsuranceEligibilityController;
use App\Http\Controllers\Api\V1\Subscriber\Insurance\PreauthorizationController as InsurancePreauthorizationController;
use App\Http\Controllers\Api\V1\Subscriber\Insurance\ReceivableController as InsuranceReceivableController;
use App\Http\Controllers\Api\V1\Subscriber\Insurers\InsurerController;
use App\Http\Controllers\Api\V1\Subscriber\Inventory\InventoryController;
use App\Http\Controllers\Api\V1\Subscriber\Inventory\StockReceiptController;
use App\Http\Controllers\Api\V1\Subscriber\Inventory\SupplierController;
use App\Http\Controllers\Api\V1\Subscriber\Invoices\InvoiceController;
use App\Http\Controllers\Api\V1\Subscriber\Journal\AutoJournalController;
use App\Http\Controllers\Api\V1\Subscriber\Journal\BankReconciliationController;
use App\Http\Controllers\Api\V1\Subscriber\Journal\FinancialStatementController;
use App\Http\Controllers\Api\V1\Subscriber\Journal\FiscalYearController;
use App\Http\Controllers\Api\V1\Subscriber\Journal\JournalController;
use App\Http\Controllers\Api\V1\Subscriber\Journal\JournalTemplateController;
use App\Http\Controllers\Api\V1\Subscriber\Journal\VatReturnController;
use App\Http\Controllers\Api\V1\Subscriber\Labs\LabController;
use App\Http\Controllers\Api\V1\Subscriber\LensOptions\LensOptionController;
use App\Http\Controllers\Api\V1\Subscriber\Orders\OrderController;
use App\Http\Controllers\Api\V1\Subscriber\Payroll\PayrollController;
use App\Http\Controllers\Api\V1\Subscriber\Pos\PosCustomerController;
use App\Http\Controllers\Api\V1\Subscriber\Pos\PosProductController;
use App\Http\Controllers\Api\V1\Subscriber\Pos\PosSellerController;
use App\Http\Controllers\Api\V1\Subscriber\Prescriptions\PrescriptionController;
use App\Http\Controllers\Api\V1\Subscriber\Products\ProductController;
use App\Http\Controllers\Api\V1\Subscriber\Products\ProductCostController;
use App\Http\Controllers\Api\V1\Subscriber\Products\ProductImportController;
use App\Http\Controllers\Api\V1\Subscriber\Products\ProductStockController;
use App\Http\Controllers\Api\V1\Subscriber\Purchases\PurchaseController;
use App\Http\Controllers\Api\V1\Subscriber\Purchases\PurchaseLineImportController;
use App\Http\Controllers\Api\V1\Subscriber\Purchases\PurchaseReturnController;
use App\Http\Controllers\Api\V1\Subscriber\Reports\ReportController;
use App\Http\Controllers\Api\V1\Subscriber\Roles\RoleController;
use App\Http\Controllers\Api\V1\Subscriber\Sales\SaleController;
use App\Http\Controllers\Api\V1\Subscriber\Sales\SaleHoldController;
use App\Http\Controllers\Api\V1\Subscriber\Schedules\StaffScheduleController;
use App\Http\Controllers\Api\V1\Subscriber\Settings\SettingController;
use App\Http\Controllers\Api\V1\Subscriber\Team\TeamController;
use App\Http\Controllers\Api\V1\Subscriber\Transfers\TransferController;
use App\Http\Controllers\Api\V1\Subscriber\Treasury\CardSettlementController;
use App\Http\Controllers\Api\V1\Subscriber\Treasury\TreasuryController;
use App\Services\Subscriber\FinancialStatementService;
use Illuminate\Support\Facades\Route;

Route::prefix('subscriber')
    ->name('subscriber.')
    ->group(function (): void {
        Route::prefix('auth')->name('auth.')->group(function (): void {
            Route::post('login', [AuthController::class, 'login'])
                ->middleware('throttle:subscriber-login')
                ->name('login');

            Route::post('password/otp', [AuthController::class, 'requestPasswordOtp'])
                ->middleware('throttle:subscriber-password-otp')
                ->name('password.otp');

            Route::post('password/verify', [AuthController::class, 'verifyPasswordOtp'])
                ->middleware('throttle:subscriber-password-otp')
                ->name('password.verify');

            Route::post('password/reset', [AuthController::class, 'resetPassword'])
                ->middleware('throttle:subscriber-password-otp')
                ->name('password.reset');

            Route::prefix('signup')->name('signup.')->middleware('throttle:subscriber-signup')->group(function (): void {
                Route::post('account', [SignupController::class, 'account'])->name('account');
                Route::post('organization', [SignupController::class, 'organization'])->name('organization');
                Route::post('branch', [SignupController::class, 'branch'])->name('branch');
                Route::get('slug-available', [SignupController::class, 'slugAvailable'])->name('slug-available');
            });

            Route::middleware(['auth:sanctum', 'subscriber'])->group(function (): void {
                Route::post('logout', [AuthController::class, 'logout'])->name('logout');
                Route::post('password/change', [AuthController::class, 'changePassword'])->name('password.change');
                Route::get('me', [AuthController::class, 'me'])->name('me');
                Route::get('branch', [AuthController::class, 'workingBranch'])->name('branch.show');
                Route::post('branch', [AuthController::class, 'selectWorkingBranch'])->name('branch.select');
            });
        });

        Route::middleware(['auth:sanctum', 'subscriber', 'subscriber.active', 'subscriber.branch'])->group(function (): void {
            Route::get('dashboard', [DashboardController::class, 'show'])
                ->middleware('subscriber.permission:dashboard.view')
                ->name('dashboard');
            Route::get('dashboard/sales', [DashboardController::class, 'sales'])
                ->middleware('subscriber.permission:dashboard.view')
                ->name('dashboard.sales');

            Route::middleware('subscriber.permission:team.manage')->group(function (): void {
                Route::get('team', [TeamController::class, 'index'])->name('team.index');
                Route::post('team', [TeamController::class, 'store'])->name('team.store');
                Route::get('team/{member}', [TeamController::class, 'show'])->name('team.show');
                Route::put('team/{member}', [TeamController::class, 'update'])->name('team.update');
                Route::post('team/{member}/password', [TeamController::class, 'resetPassword'])->name('team.password');
                Route::post('team/{member}/logout-all', [TeamController::class, 'logoutAll'])->name('team.logout-all');
                Route::post('team/{member}/suspend', [TeamController::class, 'suspend'])->name('team.suspend');
                Route::post('team/{member}/activate', [TeamController::class, 'activate'])->name('team.activate');
            });

            Route::middleware('subscriber.permission:roles.manage')->group(function (): void {
                Route::get('roles', [RoleController::class, 'index'])->name('roles.index');
                Route::post('roles', [RoleController::class, 'store'])->name('roles.store');
                Route::put('roles/{role}', [RoleController::class, 'update'])->name('roles.update');
                Route::delete('roles/{role}', [RoleController::class, 'destroy'])->name('roles.destroy');
            });

            Route::get('labs', [LabController::class, 'index'])
                ->middleware('subscriber.permission:labs.view')
                ->name('labs.index');
            Route::post('labs', [LabController::class, 'store'])
                ->middleware('subscriber.permission:labs.manage')
                ->name('labs.store');
            Route::get('labs/{lab}', [LabController::class, 'show'])
                ->middleware('subscriber.permission:labs.view')
                ->name('labs.show');
            Route::put('labs/{lab}', [LabController::class, 'update'])
                ->middleware('subscriber.permission:labs.manage')
                ->name('labs.update');
            Route::delete('labs/{lab}', [LabController::class, 'destroy'])
                ->middleware('subscriber.permission:labs.manage')
                ->name('labs.destroy');

            Route::get('lens-options', [LensOptionController::class, 'index'])->name('lens-options.index');
            Route::middleware('subscriber.permission:settings.manage')->group(function (): void {
                Route::post('lens-options', [LensOptionController::class, 'store'])->name('lens-options.store');
                Route::put('lens-options/{lensOption}', [LensOptionController::class, 'update'])->name('lens-options.update');
                Route::delete('lens-options/{lensOption}', [LensOptionController::class, 'destroy'])->name('lens-options.destroy');
            });

            Route::post('reports/export', [ReportController::class, 'export'])
                ->middleware('subscriber.permission:reports.sales')
                ->name('reports.export');
            Route::get('reports/{tab}', [ReportController::class, 'show'])
                ->middleware('subscriber.permission:reports.sales')
                ->name('reports.show');

            Route::get('appointments', [AppointmentController::class, 'index'])
                ->middleware('subscriber.permission:appointments.view')
                ->name('appointments.index');
            Route::get('appointments/slots', [AppointmentController::class, 'slots'])
                ->middleware('subscriber.permission:appointments.view')
                ->name('appointments.slots');
            Route::post('appointments', [AppointmentController::class, 'store'])
                ->middleware('subscriber.permission:appointments.manage')
                ->name('appointments.store');
            Route::patch('appointments/{appointment}', [AppointmentController::class, 'update'])
                ->middleware('subscriber.permission:appointments.manage')
                ->name('appointments.update');

            Route::get('prescriptions', [PrescriptionController::class, 'index'])
                ->middleware('subscriber.permission:prescriptions.view')
                ->name('prescriptions.index');
            Route::get('prescriptions/create', [PrescriptionController::class, 'create'])
                ->middleware('subscriber.permission:prescriptions.view')
                ->name('prescriptions.create');
            Route::post('prescriptions', [PrescriptionController::class, 'store'])
                ->middleware('subscriber.permission:prescriptions.create')
                ->name('prescriptions.store');
            Route::get('prescriptions/{prescription}', [PrescriptionController::class, 'show'])
                ->middleware('subscriber.permission:prescriptions.view')
                ->name('prescriptions.show');
            Route::patch('prescriptions/{prescription}', [PrescriptionController::class, 'update'])
                ->middleware('subscriber.permission:prescriptions.create')
                ->name('prescriptions.update');
            Route::post('prescriptions/{prescription}/amend', [PrescriptionController::class, 'amend'])
                ->middleware('subscriber.permission:prescriptions.amend')
                ->name('prescriptions.amend');
            Route::get('prescriptions/{prescription}/print', [DocumentController::class, 'prescription'])
                ->middleware('subscriber.permission:prescriptions.view')
                ->name('prescriptions.print');

            Route::get('follow-ups', [FollowUpController::class, 'index'])
                ->middleware('subscriber.permission:followups.view')
                ->name('follow-ups.index');
            Route::post('follow-ups/{followUp}/close', [FollowUpController::class, 'close'])
                ->middleware('subscriber.permission:followups.close')
                ->name('follow-ups.close');
            Route::post('follow-ups/{followUp}/start-sale', [FollowUpController::class, 'startSale'])
                ->middleware('subscriber.permission:sales.create')
                ->name('follow-ups.start-sale');

            Route::get('orders', [OrderController::class, 'index'])
                ->middleware('subscriber.permission:orders.view')
                ->name('orders.index');
            Route::get('orders/{order}', [OrderController::class, 'show'])
                ->middleware('subscriber.permission:orders.view')
                ->name('orders.show');
            Route::patch('orders/{order}/stage', [OrderController::class, 'updateStage'])
                ->middleware('subscriber.permission:orders.update_stage')
                ->name('orders.stage');
            Route::post('orders/{order}/notify', [OrderController::class, 'notify'])
                ->middleware('subscriber.permission:orders.update_stage')
                ->name('orders.notify');
            Route::post('orders/{order}/deliver', [OrderController::class, 'deliver'])
                ->middleware('subscriber.permission:orders.deliver')
                ->name('orders.deliver');

            Route::middleware('subscriber.permission:settings.manage')->group(function (): void {
                Route::get('settings/{tab}', [SettingController::class, 'show'])->name('settings.show');
                Route::put('settings/organization', [SettingController::class, 'updateOrganization'])->name('settings.organization');
                Route::put('settings/branding', [SettingController::class, 'updateBranding'])->name('settings.branding');
                Route::post('settings/logo', [SettingController::class, 'uploadLogo'])->name('settings.logo');
                Route::put('settings/sales', [SettingController::class, 'updateSales'])->name('settings.sales');
                Route::put('settings/messages', [SettingController::class, 'updateMessages'])->name('settings.messages');
            });

            Route::middleware('subscriber.permission:billing.manage')->group(function (): void {
                Route::get('billing/subscription', [BillingController::class, 'subscription'])->name('billing.subscription');
                Route::post('billing/cancel', [BillingController::class, 'cancel'])->name('billing.cancel');
            });

            Route::middleware('subscriber.permission:branches.manage')->group(function (): void {
                Route::get('branches', [BranchController::class, 'index'])->name('branches.index');
                Route::post('branches', [BranchController::class, 'store'])->name('branches.store');
                Route::get('branches/{branch}', [BranchController::class, 'show'])->name('branches.show');
                Route::put('branches/{branch}', [BranchController::class, 'update'])->name('branches.update');
            });

            Route::get('brands', [BrandController::class, 'index'])
                ->middleware('subscriber.permission:inventory.view')
                ->name('brands.index');
            Route::post('brands', [BrandController::class, 'store'])
                ->middleware('subscriber.permission:inventory.manage')
                ->name('brands.store');
            Route::get('brands/{brand}', [BrandController::class, 'show'])
                ->middleware('subscriber.permission:inventory.view')
                ->name('brands.show');
            Route::put('brands/{brand}', [BrandController::class, 'update'])
                ->middleware('subscriber.permission:inventory.manage')
                ->name('brands.update');
            Route::delete('brands/{brand}', [BrandController::class, 'destroy'])
                ->middleware('subscriber.permission:inventory.manage')
                ->name('brands.destroy');

            Route::get('insurers', [InsurerController::class, 'index'])
                ->middleware('subscriber.permission:insurance.view')
                ->name('insurers.index');

            Route::get('insurance/receivables', [InsuranceReceivableController::class, 'index'])
                ->middleware('subscriber.permission:insurance.view')
                ->name('insurance.receivables');
            Route::get('insurance/claims', [InsuranceClaimController::class, 'index'])
                ->middleware('subscriber.permission:insurance.view')
                ->name('insurance.claims.index');
            Route::post('insurance/claims/submit-drafts', [InsuranceClaimController::class, 'submitDrafts'])
                ->middleware('subscriber.permission:insurance.submit')
                ->name('insurance.claims.submit-drafts');
            Route::post('insurance/claims/{claim}/submit', [InsuranceClaimController::class, 'submit'])
                ->middleware('subscriber.permission:insurance.submit')
                ->name('insurance.claims.submit');
            Route::post('insurance/claims/{claim}/payment', [InsuranceClaimController::class, 'payment'])
                ->middleware('subscriber.permission:insurance.payment')
                ->name('insurance.claims.payment');
            Route::post('insurance/claims/{claim}/write-off', [InsuranceClaimController::class, 'writeOff'])
                ->middleware('subscriber.permission:insurance.payment')
                ->name('insurance.claims.write-off');
            Route::get('insurance/preauthorizations', [InsurancePreauthorizationController::class, 'index'])
                ->middleware('subscriber.permission:prescriptions.view')
                ->name('insurance.preauthorizations.index');
            Route::post('insurance/preauthorizations', [InsurancePreauthorizationController::class, 'store'])
                ->middleware('subscriber.permission:prescriptions.view')
                ->name('insurance.preauthorizations.store');
            Route::post('insurance/preauthorizations/{claim}/response', [InsurancePreauthorizationController::class, 'respond'])
                ->middleware('subscriber.permission:insurance.submit')
                ->name('insurance.preauthorizations.respond');
            Route::post('insurance/eligibility', [InsuranceEligibilityController::class, 'store'])
                ->middleware('subscriber.permission:insurance.eligibility')
                ->name('insurance.eligibility');

            Route::get('customers/lookup', [CustomerController::class, 'lookup'])
                ->middleware('subscriber.permission:customers.view')
                ->name('customers.lookup');
            Route::get('customers', [CustomerController::class, 'index'])
                ->middleware('subscriber.permission:customers.view')
                ->name('customers.index');
            Route::post('customers', [CustomerController::class, 'store'])
                ->middleware('subscriber.permission:customers.manage')
                ->name('customers.store');
            Route::get('customers/{customer}', [CustomerController::class, 'show'])
                ->middleware('subscriber.permission:customers.view')
                ->name('customers.show');
            Route::put('customers/{customer}', [CustomerController::class, 'update'])
                ->middleware('subscriber.permission:customers.manage')
                ->name('customers.update');
            Route::delete('customers/{customer}', [CustomerController::class, 'destroy'])
                ->middleware('subscriber.permission:customers.manage')
                ->name('customers.destroy');
            Route::post('customers/{customer}/eligibility', [InsuranceEligibilityController::class, 'forCustomer'])
                ->middleware('subscriber.permission:insurance.eligibility')
                ->name('customers.eligibility');

            Route::get('categories', [CategoryController::class, 'index'])
                ->middleware('subscriber.permission:inventory.view')
                ->name('categories.index');
            Route::post('categories', [CategoryController::class, 'store'])
                ->middleware('subscriber.permission:inventory.manage')
                ->name('categories.store');
            Route::get('categories/{category}', [CategoryController::class, 'show'])
                ->middleware('subscriber.permission:inventory.view')
                ->name('categories.show');
            Route::put('categories/{category}', [CategoryController::class, 'update'])
                ->middleware('subscriber.permission:inventory.manage')
                ->name('categories.update');
            Route::delete('categories/{category}', [CategoryController::class, 'destroy'])
                ->middleware('subscriber.permission:inventory.manage')
                ->name('categories.destroy');

            Route::get('inventory', [InventoryController::class, 'index'])
                ->middleware('subscriber.permission:inventory.view')
                ->name('inventory.index');

            Route::get('suppliers', [SupplierController::class, 'index'])
                ->middleware('subscriber.permission:inventory.view')
                ->name('suppliers.index');
            Route::post('suppliers', [SupplierController::class, 'store'])
                ->middleware('subscriber.permission:inventory.receive')
                ->name('suppliers.store');

            Route::post('stock/receipts', [StockReceiptController::class, 'store'])
                ->middleware('subscriber.permission:inventory.receive')
                ->name('stock.receipts.store');
            Route::get('stock/receipts/{receipt}', [StockReceiptController::class, 'show'])
                ->middleware('subscriber.permission:inventory.view')
                ->name('stock.receipts.show');

            Route::get('purchases', [PurchaseController::class, 'index'])
                ->middleware('subscriber.permission:purchases.view')
                ->name('purchases.index');
            Route::post('purchases', [PurchaseController::class, 'store'])
                ->middleware('subscriber.permission:purchases.manage')
                ->name('purchases.store');
            Route::middleware('subscriber.permission:purchases.manage')->group(function (): void {
                Route::get('purchases/lines/template', [PurchaseLineImportController::class, 'template'])->name('purchases.lines.template');
                Route::get('purchases/lines/template.csv', [PurchaseLineImportController::class, 'templateCsv'])->name('purchases.lines.template-csv');
                Route::post('purchases/lines/parse', [PurchaseLineImportController::class, 'parse'])->name('purchases.lines.parse');
            });
            Route::get('purchases/{purchase}', [PurchaseController::class, 'show'])
                ->middleware('subscriber.permission:purchases.view')
                ->name('purchases.show');
            Route::put('purchases/{purchase}', [PurchaseController::class, 'update'])
                ->middleware('subscriber.permission:purchases.manage')
                ->name('purchases.update');
            Route::delete('purchases/{purchase}', [PurchaseController::class, 'destroy'])
                ->middleware('subscriber.permission:purchases.manage')
                ->name('purchases.destroy');
            Route::post('purchases/{purchase}/post', [PurchaseController::class, 'post'])
                ->middleware('subscriber.permission:purchases.manage')
                ->name('purchases.post');
            Route::post('purchases/{purchase}/payments', [PurchaseController::class, 'pay'])
                ->middleware('subscriber.permission:purchases.pay')
                ->name('purchases.payments.store');
            Route::post('purchases/{purchase}/returns', [PurchaseReturnController::class, 'store'])
                ->middleware('subscriber.permission:purchases.manage')
                ->name('purchases.returns.store');
            Route::get('purchase-returns', [PurchaseReturnController::class, 'index'])
                ->middleware('subscriber.permission:purchases.view')
                ->name('purchase-returns.index');
            Route::get('purchase-returns/{purchaseReturn}', [PurchaseReturnController::class, 'show'])
                ->middleware('subscriber.permission:purchases.view')
                ->name('purchase-returns.show');

            Route::get('expenses/categories', [ExpenseController::class, 'categories'])
                ->middleware('subscriber.permission:expenses.view')
                ->name('expenses.categories');
            Route::get('expenses', [ExpenseController::class, 'index'])
                ->middleware('subscriber.permission:expenses.view')
                ->name('expenses.index');
            Route::post('expenses', [ExpenseController::class, 'store'])
                ->middleware('subscriber.permission:expenses.manage')
                ->name('expenses.store');
            Route::get('expenses/{expense}', [ExpenseController::class, 'show'])
                ->middleware('subscriber.permission:expenses.view')
                ->name('expenses.show');
            Route::put('expenses/{expense}', [ExpenseController::class, 'update'])
                ->middleware('subscriber.permission:expenses.manage')
                ->name('expenses.update');
            Route::delete('expenses/{expense}', [ExpenseController::class, 'destroy'])
                ->middleware('subscriber.permission:expenses.manage')
                ->name('expenses.destroy');

            Route::get('treasury', [TreasuryController::class, 'index'])
                ->middleware('subscriber.permission:treasury.view')
                ->name('treasury.index');
            Route::post('treasury/entries', [TreasuryController::class, 'storeEntry'])
                ->middleware('subscriber.permission:treasury.manage')
                ->name('treasury.entries.store');
            Route::put('treasury/entries/{treasuryEntry}', [TreasuryController::class, 'updateEntry'])
                ->middleware('subscriber.permission:treasury.manage')
                ->name('treasury.entries.update');
            Route::delete('treasury/entries/{treasuryEntry}', [TreasuryController::class, 'destroyEntry'])
                ->middleware('subscriber.permission:treasury.manage')
                ->name('treasury.entries.destroy');
            Route::post('treasury/provider-settlements', [TreasuryController::class, 'storeSettlement'])
                ->middleware('subscriber.permission:treasury.manage')
                ->name('treasury.provider-settlements.store');
            Route::post('treasury/provider-settlements/{providerSettlement}/void', [TreasuryController::class, 'voidSettlement'])
                ->middleware('subscriber.permission:treasury.manage')
                ->name('treasury.provider-settlements.void');
            // Accounting actions tab: shown to purchases.pay holders, and its data needs reports.profit.
            Route::middleware(['subscriber.permission:purchases.pay', 'subscriber.permission:reports.profit'])->group(function (): void {
                Route::get('treasury/card-settlements', [CardSettlementController::class, 'index'])
                    ->name('treasury.card-settlements.index');
                Route::post('treasury/card-settlements', [CardSettlementController::class, 'store'])
                    ->name('treasury.card-settlements.store');
                Route::post('treasury/card-settlements/{cardSettlement}/void', [CardSettlementController::class, 'void'])
                    ->name('treasury.card-settlements.void');
                Route::get('payroll', [PayrollController::class, 'index'])
                    ->name('payroll.index');
                Route::get('payroll/preview', [PayrollController::class, 'preview'])
                    ->name('payroll.preview');
                Route::post('payroll', [PayrollController::class, 'store'])
                    ->name('payroll.store');
                Route::post('payroll/{payrollRun}/pay', [PayrollController::class, 'pay'])
                    ->name('payroll.pay');
                Route::post('payroll/{payrollRun}/cancel', [PayrollController::class, 'cancel'])
                    ->name('payroll.cancel');
                Route::get('payroll/advances', [PayrollController::class, 'advances'])
                    ->name('payroll.advances.index');
                Route::post('payroll/advances', [PayrollController::class, 'storeAdvance'])
                    ->name('payroll.advances.store');
                Route::post('payroll/advances/{employeeAdvance}/void', [PayrollController::class, 'voidAdvance'])
                    ->name('payroll.advances.void');
                Route::get('fixed-assets', [FixedAssetController::class, 'index'])
                    ->name('fixed-assets.index');
                Route::post('fixed-assets', [FixedAssetController::class, 'store'])
                    ->name('fixed-assets.store');
                Route::get('fixed-assets/depreciation', [FixedAssetController::class, 'depreciation'])
                    ->name('fixed-assets.depreciation.index');
                Route::get('fixed-assets/depreciation/preview', [FixedAssetController::class, 'previewDepreciation'])
                    ->name('fixed-assets.depreciation.preview');
                Route::post('fixed-assets/depreciation', [FixedAssetController::class, 'storeDepreciation'])
                    ->name('fixed-assets.depreciation.store');
                Route::post('fixed-assets/depreciation/{depreciationRun}/cancel', [FixedAssetController::class, 'cancelDepreciation'])
                    ->name('fixed-assets.depreciation.cancel');
                Route::post('fixed-assets/{fixedAsset}/void', [FixedAssetController::class, 'void'])
                    ->name('fixed-assets.void');
                Route::post('fixed-assets/{fixedAsset}/dispose', [FixedAssetController::class, 'dispose'])
                    ->name('fixed-assets.dispose');
                Route::post('fixed-assets/{fixedAsset}/cancel-disposal', [FixedAssetController::class, 'cancelDisposal'])
                    ->name('fixed-assets.cancel-disposal');
            });
            Route::post('treasury/period-lock', [TreasuryController::class, 'lockPeriod'])
                ->middleware('subscriber.permission:settings.manage')
                ->name('treasury.period-lock');

            Route::get('journal', [JournalController::class, 'index'])
                ->middleware('subscriber.permission:journal.view')
                ->name('journal.index');
            Route::get('journal/auto', [AutoJournalController::class, 'show'])
                ->middleware('subscriber.permission:journal.view')
                ->name('journal.auto.show');
            Route::post('journal/auto/start', [AutoJournalController::class, 'start'])
                ->middleware('subscriber.permission:settings.manage')
                ->name('journal.auto.start');
            Route::get('journal/statements/{statement}', [FinancialStatementController::class, 'show'])
                ->whereIn('statement', FinancialStatementService::STATEMENTS)
                ->middleware('subscriber.permission:journal.view')
                ->name('journal.statements.show');
            Route::get('journal/statements/{statement}/export', [FinancialStatementController::class, 'export'])
                ->whereIn('statement', FinancialStatementService::STATEMENTS)
                ->middleware('subscriber.permission:journal.view')
                ->name('journal.statements.export');
            Route::get('journal/fiscal-years', [FiscalYearController::class, 'index'])
                ->middleware(['subscriber.permission:purchases.pay', 'subscriber.permission:reports.profit'])
                ->name('journal.fiscal-years.index');
            Route::get('journal/fiscal-years/preview', [FiscalYearController::class, 'preview'])
                ->middleware(['subscriber.permission:purchases.pay', 'subscriber.permission:reports.profit'])
                ->name('journal.fiscal-years.preview');
            Route::post('journal/fiscal-years', [FiscalYearController::class, 'store'])
                ->middleware('subscriber.permission:settings.manage')
                ->name('journal.fiscal-years.store');
            Route::post('journal/fiscal-years/{fiscalYearClosing}/reopen', [FiscalYearController::class, 'reopen'])
                ->middleware('subscriber.permission:settings.manage')
                ->name('journal.fiscal-years.reopen');
            Route::get('journal/vat-returns', [VatReturnController::class, 'index'])
                ->middleware(['subscriber.permission:purchases.pay', 'subscriber.permission:reports.profit'])
                ->name('journal.vat-returns.index');
            Route::get('journal/vat-returns/preview', [VatReturnController::class, 'preview'])
                ->middleware(['subscriber.permission:purchases.pay', 'subscriber.permission:reports.profit'])
                ->name('journal.vat-returns.preview');
            Route::post('journal/vat-returns', [VatReturnController::class, 'store'])
                ->middleware('subscriber.permission:settings.manage')
                ->name('journal.vat-returns.store');
            Route::post('journal/vat-returns/{vatReturn}/pay', [VatReturnController::class, 'pay'])
                ->middleware('subscriber.permission:settings.manage')
                ->name('journal.vat-returns.pay');
            Route::post('journal/vat-returns/{vatReturn}/cancel', [VatReturnController::class, 'cancel'])
                ->middleware('subscriber.permission:settings.manage')
                ->name('journal.vat-returns.cancel');
            Route::get('journal/templates', [JournalTemplateController::class, 'index'])
                ->middleware('subscriber.permission:journal.view')
                ->name('journal.templates.index');
            Route::post('journal/templates', [JournalTemplateController::class, 'store'])
                ->middleware('subscriber.permission:journal.manage')
                ->name('journal.templates.store');
            Route::put('journal/templates/{journalTemplate}', [JournalTemplateController::class, 'update'])
                ->middleware('subscriber.permission:journal.manage')
                ->name('journal.templates.update');
            Route::delete('journal/templates/{journalTemplate}', [JournalTemplateController::class, 'destroy'])
                ->middleware('subscriber.permission:journal.manage')
                ->name('journal.templates.destroy');
            Route::get('journal/bank-reconciliations', [BankReconciliationController::class, 'index'])
                ->middleware('subscriber.permission:journal.view')
                ->name('journal.bank-reconciliations.index');
            Route::post('journal/bank-reconciliations', [BankReconciliationController::class, 'store'])
                ->middleware('subscriber.permission:journal.manage')
                ->name('journal.bank-reconciliations.store');
            Route::get('journal/bank-reconciliations/{bankReconciliation}', [BankReconciliationController::class, 'show'])
                ->middleware('subscriber.permission:journal.view')
                ->name('journal.bank-reconciliations.show');
            Route::delete('journal/bank-reconciliations/{bankReconciliation}', [BankReconciliationController::class, 'destroy'])
                ->middleware('subscriber.permission:journal.manage')
                ->name('journal.bank-reconciliations.destroy');
            Route::post('journal/bank-reconciliations/{bankReconciliation}/auto-match', [BankReconciliationController::class, 'autoMatch'])
                ->middleware('subscriber.permission:journal.manage')
                ->name('journal.bank-reconciliations.auto-match');
            Route::post('journal/bank-reconciliations/{bankReconciliation}/match', [BankReconciliationController::class, 'match'])
                ->middleware('subscriber.permission:journal.manage')
                ->name('journal.bank-reconciliations.match');
            Route::post('journal/bank-reconciliations/{bankReconciliation}/unmatch', [BankReconciliationController::class, 'unmatch'])
                ->middleware('subscriber.permission:journal.manage')
                ->name('journal.bank-reconciliations.unmatch');
            Route::post('journal/bank-reconciliations/{bankReconciliation}/clear', [BankReconciliationController::class, 'clear'])
                ->middleware('subscriber.permission:journal.manage')
                ->name('journal.bank-reconciliations.clear');
            Route::post('journal/bank-reconciliations/{bankReconciliation}/unclear', [BankReconciliationController::class, 'unclear'])
                ->middleware('subscriber.permission:journal.manage')
                ->name('journal.bank-reconciliations.unclear');
            Route::post('journal/bank-reconciliations/{bankReconciliation}/close', [BankReconciliationController::class, 'close'])
                ->middleware('subscriber.permission:journal.manage')
                ->name('journal.bank-reconciliations.close');
            Route::post('journal/bank-reconciliations/{bankReconciliation}/reopen', [BankReconciliationController::class, 'reopen'])
                ->middleware('subscriber.permission:journal.manage')
                ->name('journal.bank-reconciliations.reopen');
            Route::get('journal/ledger', [JournalController::class, 'ledger'])
                ->middleware('subscriber.permission:journal.view')
                ->name('journal.ledger');
            Route::get('journal/accounts', [JournalController::class, 'accounts'])
                ->middleware('subscriber.permission:journal.view')
                ->name('journal.accounts.index');
            Route::post('journal/accounts', [JournalController::class, 'storeAccount'])
                ->middleware('subscriber.permission:journal.manage')
                ->name('journal.accounts.store');
            Route::put('journal/accounts/{ledgerAccount}', [JournalController::class, 'updateAccount'])
                ->middleware('subscriber.permission:journal.manage')
                ->name('journal.accounts.update');
            Route::post('journal/entries', [JournalController::class, 'storeEntry'])
                ->middleware('subscriber.permission:journal.manage')
                ->name('journal.entries.store');
            Route::get('journal/entries/{journalEntry}', [JournalController::class, 'showEntry'])
                ->middleware('subscriber.permission:journal.view')
                ->name('journal.entries.show');
            Route::post('journal/entries/{journalEntry}/void', [JournalController::class, 'voidEntry'])
                ->middleware('subscriber.permission:journal.manage')
                ->name('journal.entries.void');

            Route::middleware('subscriber.permission:inventory.import')->group(function (): void {
                Route::get('products/import/template', [ProductImportController::class, 'template'])->name('products.import.template');
                Route::get('products/import/template.csv', [ProductImportController::class, 'templateCsv'])->name('products.import.template-csv');
                Route::post('products/import', [ProductImportController::class, 'store'])->name('products.import.store');
                Route::get('imports/{import}', [ProductImportController::class, 'show'])->name('imports.show');
                Route::post('imports/{import}/confirm', [ProductImportController::class, 'confirm'])->name('imports.confirm');
            });

            Route::get('transfers', [TransferController::class, 'index'])
                ->middleware('subscriber.permission:inventory.view')
                ->name('transfers.index');
            Route::post('transfers', [TransferController::class, 'store'])
                ->middleware('subscriber.permission:transfers.create')
                ->name('transfers.store');
            Route::get('transfers/branches', [TransferController::class, 'branches'])
                ->middleware('subscriber.permission:transfers.create')
                ->name('transfers.branches');
            Route::get('transfers/{transfer}', [TransferController::class, 'show'])
                ->middleware('subscriber.permission:inventory.view')
                ->name('transfers.show');
            Route::post('transfers/{transfer}/receive', [TransferController::class, 'receive'])
                ->middleware('subscriber.permission:transfers.receive')
                ->name('transfers.receive');
            Route::post('transfers/{transfer}/cancel', [TransferController::class, 'cancel'])
                ->middleware('subscriber.permission:transfers.create')
                ->name('transfers.cancel');

            Route::middleware(['subscriber.permission:inventory.manage', 'subscriber.permission:inventory.view_cost'])->group(function (): void {
                Route::get('products/unknown-cost', [ProductCostController::class, 'unknown'])->name('products.unknown-cost');
                Route::get('products/cost-assignments', [ProductCostController::class, 'index'])->name('products.cost-assignments.index');
                Route::post('products/cost-assignments/{productCostAssignment}/cancel', [ProductCostController::class, 'cancel'])->name('products.cost-assignments.cancel');
                Route::post('products/{product}/cost-assignments', [ProductCostController::class, 'store'])->name('products.cost-assignments.store');
            });

            Route::get('products', [ProductController::class, 'index'])
                ->middleware('subscriber.permission:inventory.view')
                ->name('products.index');
            Route::post('products', [ProductController::class, 'store'])
                ->middleware('subscriber.permission:inventory.manage')
                ->name('products.store');
            Route::get('products/{product}', [ProductController::class, 'show'])
                ->middleware('subscriber.permission:inventory.view')
                ->name('products.show');
            Route::put('products/{product}', [ProductController::class, 'update'])
                ->middleware('subscriber.permission:inventory.manage')
                ->name('products.update');
            Route::post('products/{product}/stock', [ProductStockController::class, 'store'])
                ->middleware('subscriber.permission:inventory.count')
                ->name('products.stock.store');

            // POS pickers stay open for any authenticated active user.
            Route::get('pos/products', [PosProductController::class, 'index'])->name('pos.products.index');
            Route::get('pos/customers', [PosCustomerController::class, 'index'])->name('pos.customers.index');
            Route::get('pos/sellers', [PosSellerController::class, 'index'])->name('pos.sellers.index');

            Route::post('sales', [SaleController::class, 'store'])
                ->middleware('subscriber.permission:sales.create')
                ->name('sales.store');
            Route::middleware('subscriber.permission:sales.hold')->group(function (): void {
                Route::get('sales/holds', [SaleHoldController::class, 'index'])->name('sales.holds.index');
                Route::post('sales/holds', [SaleHoldController::class, 'store'])->name('sales.holds.store');
                Route::delete('sales/holds/{hold}', [SaleHoldController::class, 'destroy'])->name('sales.holds.destroy');
            });

            Route::get('invoices', [InvoiceController::class, 'index'])
                ->middleware('subscriber.permission:invoices.view')
                ->name('invoices.index');
            Route::get('invoices/{invoice}', [InvoiceController::class, 'show'])
                ->middleware('subscriber.permission:invoices.view')
                ->name('invoices.show');
            Route::get('invoices/{invoice}/print', [DocumentController::class, 'invoice'])
                ->middleware('subscriber.permission:invoices.reprint')
                ->name('invoices.print');
            Route::post('invoices/{invoice}/send', [InvoiceController::class, 'send'])
                ->middleware('subscriber.permission:invoices.reprint')
                ->name('invoices.send');
            Route::get('invoices/{invoice}/return', [InvoiceController::class, 'returnContext'])
                ->middleware('subscriber.permission:returns.create')
                ->name('invoices.return');
            Route::get('invoices/{invoice}/credit-notes', [InvoiceController::class, 'creditNotes'])
                ->middleware('subscriber.permission:invoices.view')
                ->name('invoices.credit-notes.index');
            Route::post('invoices/{invoice}/credit-notes', [InvoiceController::class, 'storeCreditNote'])
                ->middleware('subscriber.permission:returns.create')
                ->name('invoices.credit-notes.store');
            Route::post('invoices/{invoice}/debit-notes', [InvoiceController::class, 'storeDebitNote'])
                ->middleware('subscriber.permission:invoices.debit_note')
                ->name('invoices.debit-notes.store');

            Route::get('staff-schedules', [StaffScheduleController::class, 'index'])
                ->middleware('subscriber.permission:appointments.view')
                ->name('staff-schedules.index');
            Route::post('staff-schedules', [StaffScheduleController::class, 'store'])
                ->middleware('subscriber.permission:appointments.manage')
                ->name('staff-schedules.store');
            Route::put('staff-schedules/{schedule}', [StaffScheduleController::class, 'update'])
                ->middleware('subscriber.permission:appointments.manage')
                ->name('staff-schedules.update');
            Route::delete('staff-schedules/{schedule}', [StaffScheduleController::class, 'destroy'])
                ->middleware('subscriber.permission:appointments.manage')
                ->name('staff-schedules.destroy');
        });
    });
