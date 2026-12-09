<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\AccountingPeriodController;
use App\Http\Controllers\AccountMappingController;
use App\Http\Controllers\Admin\ProjectController as AdminProjectController;
use App\Http\Controllers\Admin\UserController as AdminUserController;
use App\Http\Controllers\AgentJobController;
use App\Http\Controllers\AgentPairingController;
use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\Auth\PasswordController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Auth\ProfileController;
use App\Http\Controllers\Auth\SessionController;
use App\Http\Controllers\BarcodeController;
use App\Http\Controllers\BooksController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\CustomerPaymentController;
use App\Http\Controllers\CustomerReturnController;
use App\Http\Controllers\CustomerStatementController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DeliveryController;
use App\Http\Controllers\ErrorLogController;
use App\Http\Controllers\ExchangeRateController;
use App\Http\Controllers\ExpenseCategoryController;
use App\Http\Controllers\ExpenseController;
use App\Http\Controllers\HealthController;
use App\Http\Controllers\JournalEntryController;
use App\Http\Controllers\LocationController;
use App\Http\Controllers\PackagingController;
use App\Http\Controllers\PayableController;
use App\Http\Controllers\PlanillaImportController;
use App\Http\Controllers\PrintAgentController;
use App\Http\Controllers\PrinterController;
use App\Http\Controllers\PrintJobController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\ProjectBackupController;
use App\Http\Controllers\ProjectController;
use App\Http\Controllers\ProjectMemberController;
use App\Http\Controllers\ProjectsComparisonController;
use App\Http\Controllers\ProjectSettingsController;
use App\Http\Controllers\PurchaseController;
use App\Http\Controllers\ReceivableController;
use App\Http\Controllers\RecurringExpenseController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SaleController;
use App\Http\Controllers\ShrinkageController;
use App\Http\Controllers\ShrinkageReasonController;
use App\Http\Controllers\StatsAccessController;
use App\Http\Controllers\StockController;
use App\Http\Controllers\StockCountController;
use App\Http\Controllers\StockExpiryController;
use App\Http\Controllers\StockKardexController;
use App\Http\Controllers\StockTransferController;
use App\Http\Controllers\SupplierController;
use App\Http\Controllers\SupplierPaymentController;
use App\Http\Controllers\SupplierStatementController;
use App\Http\Controllers\UnitController;
use App\Http\Controllers\WarehouseController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API routes
|--------------------------------------------------------------------------
|
| Every route here is served under the /api prefix. Business routes are
| grouped by project (/api/projects/{project}/...) once project isolation
| (ATB-0.9) exists.
|
*/

Route::get('/health', HealthController::class)->name('health');

// Installation-level routes: only the platform administrator.
Route::prefix('admin')
    ->middleware(['session.password', 'auth:sanctum', 'user.active', 'platform.admin'])
    ->group(function (): void {
        Route::get('/error-log', ErrorLogController::class)->name('admin.error-log');

        Route::get('/users', [AdminUserController::class, 'index'])->name('admin.users.index');
        Route::post('/users/{user}/deactivate', [AdminUserController::class, 'deactivate'])->name('admin.users.deactivate');
        Route::post('/users/{user}/activate', [AdminUserController::class, 'activate'])->name('admin.users.activate');

        Route::get('/projects', [AdminProjectController::class, 'index'])->name('admin.projects.index');
        Route::post('/projects', [AdminProjectController::class, 'store'])->name('admin.projects.store');
        Route::get('/projects/{project}', [AdminProjectController::class, 'show'])->name('admin.projects.show');
        Route::patch('/projects/{project}', [AdminProjectController::class, 'update'])->name('admin.projects.update');
        Route::post('/projects/{project}/archive', [AdminProjectController::class, 'archive'])->name('admin.projects.archive');
        Route::post('/projects/{project}/restore', [AdminProjectController::class, 'restore'])->name('admin.projects.restore');
    });

// What a print agent calls with its bearer token, not a session (ATB-13.14).
Route::middleware(['agent.token', 'throttle:240,1'])->prefix('agent')->group(function () {
    Route::get('/heartbeat', [AgentJobController::class, 'heartbeat']);
    Route::get('/jobs/next', [AgentJobController::class, 'next']);
    Route::get('/jobs/{job}/pdf', [AgentJobController::class, 'pdf'])->whereNumber('job');
    Route::post('/jobs/{job}/printed', [AgentJobController::class, 'printed'])->whereNumber('job');
    Route::post('/jobs/{job}/failed', [AgentJobController::class, 'failed'])->whereNumber('job');
});
// A print agent trades its pairing code for its token (ATB-13.13). No session: the code is the proof.
Route::post('/agent/pair', AgentPairingController::class)->middleware('throttle:10,1')->name('agent.pair');

Route::post('/login', [SessionController::class, 'store'])->name('login');
Route::post('/forgot-password', [PasswordResetController::class, 'sendLink'])
    ->middleware('throttle:5,1')->name('password.email');
Route::post('/reset-password', [PasswordResetController::class, 'reset'])
    ->middleware('throttle:10,1')->name('password.store');

Route::middleware(['session.password', 'auth:sanctum', 'user.active'])->group(function (): void {
    Route::post('/logout', [SessionController::class, 'destroy'])->name('logout');
    Route::get('/user', [SessionController::class, 'show'])->name('user');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    // The user's projects side by side, only those where they may see reports (ATB-12.4).
    Route::get('/reports/projects-comparison', ProjectsComparisonController::class)->name('reports.projects-comparison');
    Route::put('/profile/password', [PasswordController::class, 'update'])->name('profile.password');
});

// Project defaults (ATB-2.6): the platform admin or the admin of that project changes them.
Route::patch('projects/{project}/settings', [ProjectSettingsController::class, 'update'])
    ->middleware(['session.password', 'auth:sanctum', 'user.active', 'project.manager'])
    ->name('projects.settings.update');

// Setting the USD rate of a day (ATB-2.7): the project admin or the platform admin.
Route::put('projects/{project}/exchange-rates/{date}', [ExchangeRateController::class, 'update'])
    ->middleware(['session.password', 'auth:sanctum', 'user.active', 'project.manager'])
    ->where('date', '\d{4}-\d{2}-\d{2}')
    ->name('projects.exchange-rates.update');

// Who belongs to a project (ATB-2.2): the platform admin or the admin of that project only.
Route::prefix('projects/{project}/members')
    ->middleware(['session.password', 'auth:sanctum', 'user.active', 'project.manager'])
    ->group(function (): void {
        Route::get('/', [ProjectMemberController::class, 'index'])->name('projects.members.index');
        Route::post('/', [ProjectMemberController::class, 'store'])->name('projects.members.store');
        Route::patch('/{user}', [ProjectMemberController::class, 'update'])->name('projects.members.update');
        Route::delete('/{user}', [ProjectMemberController::class, 'destroy'])->name('projects.members.destroy');
    });

// Who sees which statistics category (ATB-14.1): the same people manage it.
Route::prefix('projects/{project}/stats-access')
    ->middleware(['session.password', 'auth:sanctum', 'user.active', 'project.manager'])
    ->group(function (): void {
        Route::get('/', [StatsAccessController::class, 'index'])->name('projects.stats-access.index');
        Route::put('/{user}', [StatsAccessController::class, 'update'])->name('projects.stats-access.update');
    });

// Everything a project owns lives under /api/projects/{project}: the middleware lets members in
// and sets the current project, which the models use to filter and stamp project_id (ADR 0007).
Route::prefix('projects/{project}')
    ->middleware(['session.password', 'auth:sanctum', 'user.active', 'project.member'])
    ->group(function (): void {
        Route::get('/', [ProjectController::class, 'show'])->name('projects.show');
        Route::get('/settings', [ProjectSettingsController::class, 'show'])->name('projects.settings.show');
        Route::get('/audit-log', [AuditLogController::class, 'index'])->middleware('can:audit.view')->name('projects.audit-log.index');
        Route::get('/audit-log/options', [AuditLogController::class, 'options'])->middleware('can:audit.view')->name('projects.audit-log.options');
        Route::get('/categories', [CategoryController::class, 'index'])->middleware('can:categories.view')->name('projects.categories.index');
        Route::post('/categories', [CategoryController::class, 'store'])->middleware('can:categories.create')->name('projects.categories.store');
        Route::patch('/categories/{category}', [CategoryController::class, 'update'])->middleware('can:categories.update')->name('projects.categories.update');
        Route::delete('/categories/{category}', [CategoryController::class, 'destroy'])->middleware('can:categories.delete')->name('projects.categories.destroy');
        Route::get('/units', [UnitController::class, 'index'])->middleware('can:units.view')->name('projects.units.index');
        Route::post('/units', [UnitController::class, 'store'])->middleware('can:units.create')->name('projects.units.store');
        Route::patch('/units/{unit}', [UnitController::class, 'update'])->middleware('can:units.update')->name('projects.units.update');
        Route::delete('/units/{unit}', [UnitController::class, 'destroy'])->middleware('can:units.delete')->name('projects.units.destroy');
        Route::get('/products', [ProductController::class, 'index'])->middleware('can:products.view')->name('projects.products.index');
        Route::post('/products', [ProductController::class, 'store'])->middleware('can:products.create')->name('projects.products.store');
        Route::get('/products/{product}', [ProductController::class, 'show'])->middleware('can:products.view')->name('projects.products.show');
        Route::patch('/products/{product}', [ProductController::class, 'update'])->middleware('can:products.update')->name('projects.products.update');
        Route::get('/products/{product}/pricing', [ProductController::class, 'pricing'])->middleware('can:cost.view')->name('projects.products.pricing');
        Route::get('/products/{product}/price-history', [ProductController::class, 'priceHistory'])->middleware('can:audit.view')->name('projects.products.price-history');
        Route::get('/products/{product}/photo', [ProductController::class, 'photo'])->middleware('can:products.view')->name('projects.products.photo');
        Route::post('/products/{product}/photo', [ProductController::class, 'storePhoto'])->middleware('can:products.update')->name('projects.products.photo.store');
        Route::delete('/products/{product}/photo', [ProductController::class, 'destroyPhoto'])->middleware('can:products.update')->name('projects.products.photo.destroy');
        Route::post('/products/{product}/barcodes', [BarcodeController::class, 'store'])->middleware('can:products.update')->name('projects.products.barcodes.store');
        Route::delete('/products/{product}/barcodes/{barcode}', [BarcodeController::class, 'destroy'])->middleware('can:products.update')->name('projects.products.barcodes.destroy');
        Route::get('/barcode-lookup', [BarcodeController::class, 'lookup'])->middleware('can:products.view')->name('projects.barcodes.lookup');
        Route::post('/products/{product}/packagings', [PackagingController::class, 'store'])->middleware('can:products.update')->name('projects.products.packagings.store');
        Route::patch('/products/{product}/packagings/{packaging}', [PackagingController::class, 'update'])->middleware('can:products.update')->name('projects.products.packagings.update');
        Route::delete('/products/{product}/packagings/{packaging}', [PackagingController::class, 'destroy'])->middleware('can:products.update')->name('projects.products.packagings.destroy');
        Route::delete('/products/{product}', [ProductController::class, 'destroy'])->middleware('can:products.delete')->name('projects.products.destroy');
        Route::get('/suppliers', [SupplierController::class, 'index'])->middleware('can:suppliers.view')->name('projects.suppliers.index');
        Route::post('/suppliers', [SupplierController::class, 'store'])->middleware('can:suppliers.create')->name('projects.suppliers.store');
        Route::get('/suppliers/{supplier}', [SupplierController::class, 'show'])->middleware('can:suppliers.view')->name('projects.suppliers.show');
        Route::patch('/suppliers/{supplier}', [SupplierController::class, 'update'])->middleware('can:suppliers.update')->name('projects.suppliers.update');
        Route::delete('/suppliers/{supplier}', [SupplierController::class, 'destroy'])->middleware('can:suppliers.delete')->name('projects.suppliers.destroy');
        Route::get('/customers', [CustomerController::class, 'index'])->middleware('can:customers.view')->name('projects.customers.index');
        Route::post('/customers', [CustomerController::class, 'store'])->middleware('can:customers.create')->name('projects.customers.store');
        Route::get('/customers/{customer}', [CustomerController::class, 'show'])->middleware('can:customers.view')->name('projects.customers.show');
        Route::patch('/customers/{customer}', [CustomerController::class, 'update'])->middleware('can:customers.update')->name('projects.customers.update');
        Route::delete('/customers/{customer}', [CustomerController::class, 'destroy'])->middleware('can:customers.delete')->name('projects.customers.destroy');
        Route::get('/stock', [StockController::class, 'index'])->middleware('can:stock.view')->name('projects.stock.index');
        Route::get('/stock/transfers', [StockTransferController::class, 'index'])->middleware('can:stock.view')->name('projects.stock.transfers.index');
        Route::post('/stock/transfers', [StockTransferController::class, 'store'])->middleware('can:stock.transfer')->name('projects.stock.transfers.store');
        Route::post('/stock/shipments', [StockTransferController::class, 'ship'])->middleware('can:stock.transfer')->name('projects.stock.shipments.store');
        Route::post('/stock/transfers/{transfer}/receive', [StockTransferController::class, 'receive'])->middleware('can:stock.transfer')->name('projects.stock.transfers.receive');
        Route::post('/stock/transfers/{transfer}/void', [StockTransferController::class, 'void'])->middleware('can:stock.transfer')->name('projects.stock.transfers.void');
        Route::delete('/stock/transfers/{transfer}', [StockTransferController::class, 'destroy'])->middleware('can:stock.delete')->name('projects.stock.transfers.destroy');
        Route::post('/stock/transfers/{transfer}/cancel', [StockTransferController::class, 'cancel'])->middleware('can:stock.transfer')->name('projects.stock.transfers.cancel');
        Route::get('/stock/counts/sheet', [StockCountController::class, 'sheet'])->middleware('can:stock.count')->name('projects.stock.counts.sheet');
        Route::get('/stock/counts', [StockCountController::class, 'index'])->middleware('can:stock.count')->name('projects.stock.counts.index');
        Route::post('/stock/counts', [StockCountController::class, 'store'])->middleware('can:stock.count')->name('projects.stock.counts.store');
        Route::get('/stock/expiry', [StockExpiryController::class, 'index'])->middleware('can:stock.view')->name('projects.stock.expiry');
        Route::get('/stock/shrinkages', [ShrinkageController::class, 'index'])->middleware('can:stock.view')->name('projects.stock.shrinkages.index');
        Route::post('/stock/shrinkages', [ShrinkageController::class, 'store'])->middleware('can:stock.shrink')->name('projects.stock.shrinkages.store');
        Route::post('/stock/shrinkages/{shrinkage}/void', [ShrinkageController::class, 'void'])->middleware('can:stock.shrink')->name('projects.stock.shrinkages.void');
        Route::delete('/stock/shrinkages/{shrinkage}', [ShrinkageController::class, 'destroy'])->middleware('can:stock.delete')->name('projects.stock.shrinkages.destroy');
        Route::get('/shrinkage-reasons', [ShrinkageReasonController::class, 'index'])->middleware('can:shrinkage_reasons.view')->name('projects.shrinkage-reasons.index');
        Route::post('/shrinkage-reasons', [ShrinkageReasonController::class, 'store'])->middleware('can:shrinkage_reasons.create')->name('projects.shrinkage-reasons.store');
        Route::patch('/shrinkage-reasons/{shrinkageReason}', [ShrinkageReasonController::class, 'update'])->middleware('can:shrinkage_reasons.update')->name('projects.shrinkage-reasons.update');
        Route::delete('/shrinkage-reasons/{shrinkageReason}', [ShrinkageReasonController::class, 'destroy'])->middleware('can:shrinkage_reasons.delete')->name('projects.shrinkage-reasons.destroy');
        Route::get('/sales', [SaleController::class, 'index'])->middleware('can:sales.view')->name('projects.sales.index');
        Route::post('/sales', [SaleController::class, 'store'])->middleware('can:sales.create')->name('projects.sales.store');
        Route::post('/sales/preview', [SaleController::class, 'preview'])->middleware('can:sales.create')->name('projects.sales.preview');
        Route::put('/sales/{sale}/correct', [SaleController::class, 'correct'])->middleware('can:sales.correct')->name('projects.sales.correct');
        Route::post('/sales/{sale}/void', [SaleController::class, 'void'])->middleware('can:sales.void')->name('projects.sales.void');
        Route::delete('/sales/{sale}', [SaleController::class, 'destroy'])->middleware('can:sales.delete')->name('projects.sales.destroy');

        // Goods a customer brings back (ATB-8.4).
        Route::get('/customer-returns', [CustomerReturnController::class, 'index'])->middleware('can:sale_returns.view')->name('projects.customer-returns.index');
        Route::get('/customer-returns/{customerReturn}', [CustomerReturnController::class, 'show'])->middleware('can:sale_returns.view')->name('projects.customer-returns.show');
        Route::get('/sales/{sale}/returnable', [CustomerReturnController::class, 'returnable'])->middleware('can:sale_returns.create')->name('projects.sales.returnable');
        Route::post('/sales/{sale}/returns', [CustomerReturnController::class, 'store'])->middleware('can:sale_returns.create')->name('projects.sales.returns.store');
        Route::get('/sales/{sale}/deliveries', [DeliveryController::class, 'index'])->middleware('can:sales.view')->name('projects.sales.deliveries.index');
        Route::post('/sales/{sale}/deliveries', [DeliveryController::class, 'store'])->middleware('can:sales.create')->name('projects.sales.deliveries.store');
        Route::post('/sales/{sale}/deliveries/{delivery}/retry', [DeliveryController::class, 'retry'])->middleware('can:sales.create')->name('projects.sales.deliveries.retry');
        Route::get('/printers', [PrinterController::class, 'index'])->middleware('can:sales.create')->name('projects.printers.index');
        Route::put('/printers/default', [PrinterController::class, 'setDefault'])->middleware('can:sales.create')->name('projects.printers.default');
        Route::get('/sales/{sale}/print-jobs', [PrintJobController::class, 'index'])->middleware('can:sales.view')->name('projects.sales.print-jobs.index');
        Route::post('/sales/{sale}/print-jobs', [PrintJobController::class, 'store'])->middleware('can:sales.create')->name('projects.sales.print-jobs.store');
        Route::get('/sales/{sale}/pdf', [SaleController::class, 'pdf'])->middleware('can:sales.view')->name('projects.sales.pdf');
        Route::get('/sales/{sale}', [SaleController::class, 'show'])->middleware('can:sales.view')->name('projects.sales.show');
        Route::get('/stock/products/{product}/kardex', [StockKardexController::class, 'show'])->middleware('can:stock.view')->name('projects.stock.kardex');
        Route::get('/stock/products/{product}', [StockController::class, 'show'])->middleware('can:stock.view')->name('projects.stock.show');
        Route::get('/warehouses', [WarehouseController::class, 'index'])->name('projects.warehouses.index');
        Route::post('/warehouses', [WarehouseController::class, 'store'])->middleware('can:warehouses.manage')->name('projects.warehouses.store');
        Route::put('/warehouses/mine', [WarehouseController::class, 'choose'])->name('projects.warehouses.choose');
        Route::patch('/warehouses/{warehouse}', [WarehouseController::class, 'update'])->middleware('can:warehouses.manage')->name('projects.warehouses.update');
        Route::delete('/warehouses/{warehouse}', [WarehouseController::class, 'destroy'])->middleware('can:warehouses.manage')->name('projects.warehouses.destroy');
        Route::get('/locations', [LocationController::class, 'index'])->name('projects.locations.index');
        Route::post('/locations', [LocationController::class, 'store'])->middleware('can:locations.manage')->name('projects.locations.store');
        Route::patch('/locations/{location}', [LocationController::class, 'update'])->middleware('can:locations.manage')->name('projects.locations.update');
        Route::delete('/locations/{location}', [LocationController::class, 'destroy'])->middleware('can:locations.manage')->name('projects.locations.destroy');
        // Chart of accounts (ATB-16.1): only the admin reads and keeps the books.
        Route::get('/print-agents', [PrintAgentController::class, 'index'])->middleware('can:printers.manage')->name('projects.print-agents.index');
        Route::post('/print-agents', [PrintAgentController::class, 'store'])->middleware('can:printers.manage')->name('projects.print-agents.store');
        Route::patch('/print-agents/{printAgent}', [PrintAgentController::class, 'update'])->middleware('can:printers.manage')->name('projects.print-agents.update');
        Route::post('/print-agents/{printAgent}/code', [PrintAgentController::class, 'renewCode'])->middleware('can:printers.manage')->name('projects.print-agents.code');
        Route::post('/print-agents/{printAgent}/revoke', [PrintAgentController::class, 'revoke'])->middleware('can:printers.manage')->name('projects.print-agents.revoke');
        Route::get('/accounts', [AccountController::class, 'index'])->middleware('can:accounts.view')->name('projects.accounts.index');
        Route::post('/accounts', [AccountController::class, 'store'])->middleware('can:accounts.manage')->name('projects.accounts.store');
        Route::patch('/accounts/{account}', [AccountController::class, 'update'])->middleware('can:accounts.manage')->name('projects.accounts.update');
        Route::delete('/accounts/{account}', [AccountController::class, 'destroy'])->middleware('can:accounts.manage')->name('projects.accounts.destroy');
        // Manual entries of the books (ATB-16.4).
        Route::get('/journal-entries', [JournalEntryController::class, 'index'])->middleware('can:accounts.view')->name('projects.journal-entries.index');
        Route::post('/journal-entries', [JournalEntryController::class, 'store'])->middleware('can:accounts.manage')->name('projects.journal-entries.store');
        Route::post('/journal-entries/{entry}/reverse', [JournalEntryController::class, 'reverse'])->middleware('can:accounts.manage')->whereNumber('entry')->name('projects.journal-entries.reverse');
        // Closing months of the books (ATB-16.6).
        Route::get('/accounting-periods', [AccountingPeriodController::class, 'index'])->middleware('can:accounts.view')->name('projects.accounting-periods.index');
        Route::post('/accounting-periods', [AccountingPeriodController::class, 'store'])->middleware('can:accounts.manage')->name('projects.accounting-periods.store');
        Route::delete('/accounting-periods/{month}', [AccountingPeriodController::class, 'destroy'])->middleware('can:accounts.manage')->name('projects.accounting-periods.destroy');
        // The books: journal, ledger and trial balance (ATB-16.7).
        Route::get('/books/journal', [BooksController::class, 'journal'])->middleware('can:accounts.view')->name('projects.books.journal');
        Route::get('/books/ledger', [BooksController::class, 'ledger'])->middleware('can:accounts.view')->name('projects.books.ledger');
        Route::get('/books/trial-balance', [BooksController::class, 'trialBalance'])->middleware('can:accounts.view')->name('projects.books.trial-balance');
        Route::get('/books/income-statement', [BooksController::class, 'incomeStatement'])->middleware('can:accounts.view')->name('projects.books.income-statement');
        Route::get('/books/balance-sheet', [BooksController::class, 'balanceSheet'])->middleware('can:accounts.view')->name('projects.books.balance-sheet');
        Route::get('/books/reconciliations', [BooksController::class, 'reconciliations'])->middleware('can:accounts.view')->name('projects.books.reconciliations');
        Route::get('/account-mappings', [AccountMappingController::class, 'index'])->middleware('can:accounts.view')->name('projects.account-mappings.index');
        Route::put('/account-mappings/{role}', [AccountMappingController::class, 'update'])->middleware('can:accounts.manage')->name('projects.account-mappings.update');
        Route::get('/expense-categories', [ExpenseCategoryController::class, 'index'])->middleware('can:expense_categories.view')->name('projects.expense-categories.index');
        Route::post('/expense-categories', [ExpenseCategoryController::class, 'store'])->middleware('can:expense_categories.create')->name('projects.expense-categories.store');
        Route::patch('/expense-categories/{expenseCategory}', [ExpenseCategoryController::class, 'update'])->middleware('can:expense_categories.update')->name('projects.expense-categories.update');
        Route::delete('/expense-categories/{expenseCategory}', [ExpenseCategoryController::class, 'destroy'])->middleware('can:expense_categories.delete')->name('projects.expense-categories.destroy');
        Route::get('/purchases', [PurchaseController::class, 'index'])->middleware('can:purchases.view')->name('projects.purchases.index');
        Route::post('/purchases', [PurchaseController::class, 'store'])->middleware('can:purchases.create')->name('projects.purchases.store');
        Route::get('/purchases/{purchase}', [PurchaseController::class, 'show'])->middleware('can:purchases.view')->name('projects.purchases.show');
        Route::put('/purchases/{purchase}', [PurchaseController::class, 'update'])->middleware('can:purchases.update')->name('projects.purchases.update');
        Route::post('/purchases/{purchase}/confirm', [PurchaseController::class, 'confirm'])->middleware('can:purchases.update')->name('projects.purchases.confirm');
        Route::put('/purchases/{purchase}/correct', [PurchaseController::class, 'correct'])->middleware('can:purchases.correct')->name('projects.purchases.correct');
        Route::post('/purchases/{purchase}/void', [PurchaseController::class, 'void'])->middleware('can:purchases.void')->name('projects.purchases.void');
        Route::delete('/purchases/{purchase}', [PurchaseController::class, 'destroy'])->middleware('can:purchases.delete')->name('projects.purchases.destroy');
        Route::get('/customer-payments', [CustomerPaymentController::class, 'index'])->middleware('can:customer_payments.view')->name('projects.customer-payments.index');
        Route::post('/customer-payments', [CustomerPaymentController::class, 'store'])->middleware('can:customer_payments.create')->name('projects.customer-payments.store');
        Route::post('/customer-payments/{customer_payment}/void', [CustomerPaymentController::class, 'void'])->middleware('can:customer_payments.void')->name('projects.customer-payments.void');
        Route::delete('/customer-payments/{customer_payment}', [CustomerPaymentController::class, 'destroy'])->middleware('can:customer_payments.delete')->name('projects.customer-payments.destroy');
        Route::get('/customer-payments/{customer_payment}', [CustomerPaymentController::class, 'show'])->middleware('can:customer_payments.view')->name('projects.customer-payments.show');
        Route::get('/dashboard', [DashboardController::class, 'show'])->name('projects.dashboard');
        Route::get('/dashboard/{category}/{key}', [DashboardController::class, 'detail'])->name('projects.dashboard.detail');
        Route::get('/reports/purchase-profitability', [ReportController::class, 'purchaseProfitability'])->middleware('can:reports.view')->name('projects.reports.purchase-profitability');
        Route::get('/reports/product-profitability', [ReportController::class, 'productProfitability'])->middleware('can:reports.view')->name('projects.reports.product-profitability');
        Route::get('/reports/sales-by-period', [ReportController::class, 'salesByPeriod'])->middleware('can:reports.view')->name('projects.reports.sales-by-period');
        Route::get('/reports/inventory-valuation', [ReportController::class, 'inventoryValuation'])->middleware('can:reports.view')->name('projects.reports.inventory-valuation');
        Route::get('/receivables', [ReceivableController::class, 'index'])->middleware('can:receivables.view')->name('projects.receivables.index');
        Route::get('/receivables/aging', [ReceivableController::class, 'aging'])->middleware('can:receivables.view')->name('projects.receivables.aging');
        Route::get('/customers/{customer}/statement', CustomerStatementController::class)->middleware('can:receivables.view')->name('projects.customers.statement');
        Route::get('/receivables/{sale}', [ReceivableController::class, 'show'])->middleware('can:receivables.view')->name('projects.receivables.show');
        Route::patch('/receivables/{sale}', [ReceivableController::class, 'update'])->middleware('can:receivables.correct')->name('projects.receivables.update');
        Route::get('/payables', [PayableController::class, 'index'])->middleware('can:payables.view')->name('projects.payables.index');
        Route::get('/payables/aging', [PayableController::class, 'aging'])->middleware('can:payables.view')->name('projects.payables.aging');
        Route::get('/suppliers/{supplier}/statement', SupplierStatementController::class)->middleware('can:payables.view')->name('projects.suppliers.statement');
        Route::get('/payables/{payable}', [PayableController::class, 'show'])->middleware('can:payables.view')->name('projects.payables.show');
        Route::patch('/payables/{payable}', [PayableController::class, 'update'])->middleware('can:payables.correct')->name('projects.payables.update');
        Route::get('/supplier-payments', [SupplierPaymentController::class, 'index'])->middleware('can:supplier_payments.view')->name('projects.supplier-payments.index');
        Route::post('/supplier-payments', [SupplierPaymentController::class, 'store'])->middleware('can:supplier_payments.create')->name('projects.supplier-payments.store');
        Route::post('/supplier-payments/{supplier_payment}/void', [SupplierPaymentController::class, 'void'])->middleware('can:supplier_payments.void')->name('projects.supplier-payments.void');
        Route::delete('/supplier-payments/{supplier_payment}', [SupplierPaymentController::class, 'destroy'])->middleware('can:supplier_payments.delete')->name('projects.supplier-payments.destroy');
        Route::get('/supplier-payments/{supplier_payment}', [SupplierPaymentController::class, 'show'])->middleware('can:supplier_payments.view')->name('projects.supplier-payments.show');
        Route::get('/expenses', [ExpenseController::class, 'index'])->middleware('can:expenses.view')->name('projects.expenses.index');
        Route::post('/expenses', [ExpenseController::class, 'store'])->middleware('can:expenses.create')->name('projects.expenses.store');
        Route::get('/expenses/{expense}', [ExpenseController::class, 'show'])->middleware('can:expenses.view')->name('projects.expenses.show');
        Route::patch('/expenses/{expense}', [ExpenseController::class, 'update'])->middleware('can:expenses.update')->name('projects.expenses.update');
        Route::post('/expenses/{expense}/confirm', [ExpenseController::class, 'confirm'])->middleware('can:expenses.update')->name('projects.expenses.confirm');
        Route::post('/expenses/{expense}/void', [ExpenseController::class, 'void'])->middleware('can:expenses.void')->name('projects.expenses.void');
        Route::delete('/expenses/{expense}', [ExpenseController::class, 'destroy'])->middleware('can:expenses.delete')->name('projects.expenses.destroy');

        // Monthly expenses that become drafts by themselves (ATB-5.9).
        Route::get('/recurring-expenses', [RecurringExpenseController::class, 'index'])->middleware('can:recurring_expenses.manage')->name('projects.recurring-expenses.index');
        Route::post('/recurring-expenses', [RecurringExpenseController::class, 'store'])->middleware('can:recurring_expenses.manage')->name('projects.recurring-expenses.store');
        Route::patch('/recurring-expenses/{recurringExpense}', [RecurringExpenseController::class, 'update'])->middleware('can:recurring_expenses.manage')->name('projects.recurring-expenses.update');
        Route::delete('/recurring-expenses/{recurringExpense}', [RecurringExpenseController::class, 'destroy'])->middleware('can:recurring_expenses.manage')->name('projects.recurring-expenses.destroy');
        Route::get('/exchange-rates', [ExchangeRateController::class, 'index'])->name('projects.exchange-rates.index');
        Route::get('/exchange-rates/today', [ExchangeRateController::class, 'today'])->name('projects.exchange-rates.today');
        Route::get('/backup', ProjectBackupController::class)->name('projects.backup');
        Route::post('/import/planilla', PlanillaImportController::class)->middleware('throttle:10,1')->name('projects.import.planilla');
    });
