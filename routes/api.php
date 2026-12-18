<?php

use App\Http\Controllers\Api\ActivityLogController;
use App\Http\Controllers\Api\Auth\AuthController;
use App\Http\Controllers\Api\BrandController;
use App\Http\Controllers\Api\CategoryController;
use App\Http\Controllers\Api\CustomerController;
use App\Http\Controllers\Api\DailyClosingController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\DatabaseController;
use App\Http\Controllers\Api\DpkadReconciliationController;
use App\Http\Controllers\Api\DpkadSyncController;
use App\Http\Controllers\Api\FinancialController;
use App\Http\Controllers\Api\ImportTransactionController;
use App\Http\Controllers\Api\InventoryController;
use App\Http\Controllers\Api\MasterController;
use App\Http\Controllers\Api\OrderController;
use App\Http\Controllers\Api\ProcurementController;
use App\Http\Controllers\Api\ProductController;
use App\Http\Controllers\Api\ProfileController;
use App\Http\Controllers\Api\PromotionController;
use App\Http\Controllers\Api\PublicMenuController;
use App\Http\Controllers\Api\PurchaseController;
use App\Http\Controllers\Api\ReportController;
use App\Http\Controllers\Api\ReturnController;
use App\Http\Controllers\Api\RoleController;
use App\Http\Controllers\Api\ShiftController;
use App\Http\Controllers\Api\SupplierController;
use App\Http\Controllers\Api\TenantController;
use App\Http\Controllers\Api\UnitController;
use App\Http\Controllers\Api\UserController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "api" middleware group. Make something great!
|
*/

Route::prefix('v1')->name('api.v1.')->group(function () {
    // Public Menu
    Route::get('/catalog', [PublicMenuController::class, 'products']);
    Route::post('/save-order', [PublicMenuController::class, 'storeOrder'])
        ->middleware('throttle:10,1');

    // Auth Routes
    Route::prefix('auth')->group(function () {
        Route::post('/register', [AuthController::class, 'register'])
            ->middleware('throttle:5,1')
            ->name('auth.register');
        Route::post('/login', [AuthController::class, 'login'])
            ->middleware('throttle:login')
            ->name('auth.login');
        Route::post('/forgot-password', [AuthController::class, 'forgotPassword'])
            ->middleware('throttle:6,1')
            ->name('auth.forgot-password');

        // Protected Auth Routes
        Route::middleware('auth:sanctum')->group(function () {
            Route::get('/me', [AuthController::class, 'me'])->name('auth.me');
            Route::post('/logout', [AuthController::class, 'logout'])->name('auth.logout');
        });
    });

    // Protected Business Routes
    Route::middleware('auth:sanctum')->group(function () {

        // --- DASHBOARD ---
        Route::get('/dashboard/stats', [DashboardController::class, 'stats'])
            ->middleware('permission:view-dashboard|view-dashboard-stats');

        // --- MASTER DATA ---
        Route::get('/master/options', [MasterController::class, 'options'])
            ->middleware('permission:view-master-data|view-products|view-categories');
        Route::get('/products/init', [MasterController::class, 'initProducts'])
            ->middleware('permission:view-products');

        Route::apiResource('categories', CategoryController::class)->only(['index', 'show'])
            ->middleware('permission:view-categories');
        Route::apiResource('categories', CategoryController::class)->only(['store'])
            ->middleware('permission:create-categories');
        Route::apiResource('categories', CategoryController::class)->only(['update'])
            ->middleware('permission:edit-categories');
        Route::apiResource('categories', CategoryController::class)->only(['destroy'])
            ->middleware('permission:delete-categories');

        Route::apiResource('brands', BrandController::class)->only(['index', 'show'])
            ->middleware('permission:view-categories|view-master-data');
        Route::apiResource('brands', BrandController::class)->only(['store'])
            ->middleware('permission:create-categories|create-master-data');
        Route::apiResource('brands', BrandController::class)->only(['update'])
            ->middleware('permission:edit-categories|edit-master-data');
        Route::apiResource('brands', BrandController::class)->only(['destroy'])
            ->middleware('permission:delete-categories|delete-master-data');

        Route::apiResource('units', UnitController::class)->only(['index', 'show'])
            ->middleware('permission:view-units');
        Route::apiResource('units', UnitController::class)->only(['store'])
            ->middleware('permission:create-units');
        Route::apiResource('units', UnitController::class)->only(['update'])
            ->middleware('permission:edit-units');
        Route::apiResource('units', UnitController::class)->only(['destroy'])
            ->middleware('permission:delete-units');

        Route::get('/products/next-code', [ProductController::class, 'getNextCode'])
            ->middleware('permission:view-products');
        Route::get('/products/template', [ProductController::class, 'downloadTemplate'])
            ->middleware('permission:view-products');
        Route::get('/products/export', [ProductController::class, 'export'])
            ->middleware('permission:view-products');
        Route::post('/products/import', [ProductController::class, 'import'])
            ->middleware('permission:create-products');
        Route::apiResource('products', ProductController::class)->only(['index', 'show'])
            ->middleware('permission:view-products');
        Route::apiResource('products', ProductController::class)->only(['store'])
            ->middleware('permission:create-products');
        Route::apiResource('products', ProductController::class)->only(['update'])
            ->middleware('permission:edit-products');
        Route::apiResource('products', ProductController::class)->only(['destroy'])
            ->middleware('permission:delete-products');

        Route::apiResource('suppliers', SupplierController::class)->only(['index', 'show'])
            ->middleware('permission:view-suppliers');
        Route::apiResource('suppliers', SupplierController::class)->only(['store'])
            ->middleware('permission:create-suppliers');
        Route::apiResource('suppliers', SupplierController::class)->only(['update'])
            ->middleware('permission:edit-suppliers');
        Route::apiResource('suppliers', SupplierController::class)->only(['destroy'])
            ->middleware('permission:delete-suppliers');

        Route::apiResource('customers', CustomerController::class)->only(['index', 'show'])
            ->middleware('permission:view-customers');
        Route::apiResource('customers', CustomerController::class)->only(['store'])
            ->middleware('permission:create-customers');
        Route::apiResource('customers', CustomerController::class)->only(['update'])
            ->middleware('permission:edit-customers');
        Route::apiResource('customers', CustomerController::class)->only(['destroy'])
            ->middleware('permission:delete-customers');

        Route::apiResource('promotions', PromotionController::class)->only(['index'])
            ->middleware('permission:view-promotions');
        Route::apiResource('promotions', PromotionController::class)->only(['store'])
            ->middleware('permission:create-promotions');
        Route::apiResource('promotions', PromotionController::class)->only(['update'])
            ->middleware('permission:edit-promotions');
        Route::apiResource('promotions', PromotionController::class)->only(['destroy'])
            ->middleware('permission:delete-promotions');

        // --- INVENTORY & STOCK ---
        Route::get('/inventory/stocks', [InventoryController::class, 'stockLevels'])->middleware('permission:view-stocks')->name('inventory.index');
        Route::get('/inventory/movements', [InventoryController::class, 'movements'])->middleware('permission:view-stock-movements')->name('inventory.movements');
        Route::get('/inventory/movements/{product}', [InventoryController::class, 'movementDetail'])->middleware('permission:view-stock-movements')->name('inventory.movementDetail');
        Route::post('/inventory/adjustments', [InventoryController::class, 'adjust'])->middleware('permission:process-inventory-adjustments|create-stock-adjustment')->name('inventory.adjust');
        Route::get('/inventory/adjustments', [InventoryController::class, 'adjustmentHistory'])->middleware('permission:view-stock-adjustments')->name('inventory.adjustmentHistory');
        Route::get('/inventory/adjustments/{adjustment}', [InventoryController::class, 'showAdjustment'])->middleware('permission:view-stock-adjustments')->name('inventory.showAdjustment');
        Route::get('/inventory/recommendations', [ProcurementController::class, 'recommendations'])->middleware('permission:view-procurement|view-inventory-recommendations');
        Route::get('/inventory/alerts', [ProcurementController::class, 'alerts'])->middleware('permission:view-inventory-alerts');

        // --- SALES (KASIR) ---
        Route::get('/shifts/current', [ShiftController::class, 'current'])->middleware('permission:view-shifts|manage-shifts');
        Route::post('/shifts/open', [ShiftController::class, 'open'])->middleware('permission:manage-shifts');
        Route::post('/shifts/close', [ShiftController::class, 'close'])->middleware('permission:manage-shifts');
        Route::get('/shifts/{id}/report', [ShiftController::class, 'downloadReport'])->middleware('permission:view-shifts|manage-shifts');
        Route::apiResource('shifts', ShiftController::class)->only(['index', 'show'])->middleware('permission:view-shifts|manage-shifts');

        // Import transactions (defined before wildcards to prevent 404 route precedence conflict)
        Route::post('/orders/import', [ImportTransactionController::class, 'import'])->middleware('permission:create-orders|create-order');
        Route::get('/orders/import/summary', [ImportTransactionController::class, 'getSummary'])->middleware('permission:view-orders');
        Route::delete('/orders/import/clear', [ImportTransactionController::class, 'clearStaging'])->middleware('permission:create-orders|create-order');
        Route::delete('/orders/import/empty-records', [ImportTransactionController::class, 'deleteEmptyRecords'])->middleware('permission:create-orders|create-order');
        Route::delete('/orders/import/mismatched-records', [ImportTransactionController::class, 'deleteMismatchedRecords'])->middleware('permission:create-orders|create-order');
        Route::post('/orders/import/confirm', [ImportTransactionController::class, 'confirmImport'])->middleware('permission:create-orders|create-order');

        Route::get('/orders/{order}/receipt', [OrderController::class, 'downloadReceipt'])->middleware('permission:view-orders|view-order-receipt');
        Route::patch('/orders/{order}/status', [OrderController::class, 'updateStatus'])->middleware('permission:edit-order|create-orders|create-order');
        Route::apiResource('orders', OrderController::class)->only(['index', 'show'])->middleware('permission:view-orders');
        Route::apiResource('orders', OrderController::class)->only(['store'])->middleware('permission:create-orders|create-order|view-pos');
        Route::get('/orders/pending/{token}', [PublicMenuController::class, 'fetchOrder'])->middleware('permission:view-pos|create-orders|create-order');

        // --- PURCHASING ---
        Route::get('/purchases/{purchase}/pdf', [PurchaseController::class, 'downloadPdf'])->middleware('permission:view-purchases|view-purchase-pdf');
        Route::apiResource('purchases', PurchaseController::class)->only(['index', 'show'])->middleware('permission:view-purchases');
        Route::apiResource('purchases', PurchaseController::class)->only(['store'])->middleware('permission:create-purchases');

        // --- FINANCIAL & CLOSING ---
        Route::get('/finance/accounts', [FinancialController::class, 'accounts'])->middleware('permission:view-accounts|manage-accounts');
        Route::post('/finance/accounts', [FinancialController::class, 'storeAccount'])->middleware('permission:manage-accounts');
        Route::put('/finance/accounts/{account}', [FinancialController::class, 'updateAccount'])->middleware('permission:manage-accounts');
        Route::delete('/finance/accounts/{account}', [FinancialController::class, 'destroyAccount'])->middleware('permission:manage-accounts');
        Route::get('/finance/transactions', [FinancialController::class, 'transactions'])->middleware('permission:view-transactions|view-finance-transactions');
        Route::post('/finance/transactions', [FinancialController::class, 'storeTransaction'])->middleware('permission:create-finance-transactions|create-expense|create-income');
        Route::get('/finance/expense-categories', [FinancialController::class, 'expenseCategories'])->middleware('permission:view-transactions|view-finance-categories');
        Route::get('/finance/income-categories', [FinancialController::class, 'incomeCategories'])->middleware('permission:view-transactions|view-finance-categories');

        // --- RETURNS ---
        Route::get('/returns/search', [ReturnController::class, 'search'])->middleware('permission:view-sales-returns|view-purchase-returns|process-returns');
        Route::post('/returns/orders', [ReturnController::class, 'storeOrderReturn'])->middleware('permission:process-returns');
        Route::post('/returns/purchases', [ReturnController::class, 'storePurchaseReturn'])->middleware('permission:process-returns');

        Route::get('/daily-closings/{id}/report', [DailyClosingController::class, 'downloadReport'])->middleware('permission:view-closings|manage-daily-closings');
        Route::apiResource('daily-closings', DailyClosingController::class)->only(['index', 'show'])->middleware('permission:view-closings|manage-daily-closings');
        Route::apiResource('daily-closings', DailyClosingController::class)->only(['store'])->middleware('permission:manage-daily-closings');

        // --- SETTINGS & USERS ---
        Route::middleware('permission:view-business-profile|manage-tenant-settings')->group(function () {
            Route::get('/settings/tenant', [TenantController::class, 'show']);
            Route::get('/settings/printer', [TenantController::class, 'showPrinterSettings']);
            Route::get('/settings/printer/scan', [TenantController::class, 'scanReadyPrinters']);
        });
        Route::middleware('permission:manage-tenant-settings')->group(function () {
            Route::post('/settings/tenant', [TenantController::class, 'update']);
            Route::put('/settings/printer', [TenantController::class, 'updatePrinterSettings']);
            Route::put('/settings/printer/kitchen', [TenantController::class, 'updateKitchenPrinterSettings']);
            Route::post('/settings/printer/test', [TenantController::class, 'testPrinter']);
        });
        Route::middleware('permission:view-profile')->group(function () {
            Route::get('/profile', [ProfileController::class, 'show']);
            Route::put('/profile', [ProfileController::class, 'update']);
            Route::put('/profile/password', [ProfileController::class, 'updatePassword']);
        });
        Route::get('/permissions', [UserController::class, 'permissions'])->middleware('permission:manage-users|manage-roles');
        Route::get('/roles/list', [UserController::class, 'roles'])->middleware('permission:manage-users|manage-roles');

        Route::middleware('permission:manage-roles')->group(function () {
            Route::apiResource('roles', RoleController::class);
        });

        Route::middleware('permission:manage-users')->group(function () {
            Route::apiResource('users', UserController::class);
        });

        // --- REPORTS ---
        Route::prefix('reports')->middleware('permission:view-reports')->group(function () {
            Route::get('/summary', [ReportController::class, 'summary']);
            Route::get('/daily-chart', [ReportController::class, 'dailyChart']);
            Route::get('/top-products', [ReportController::class, 'topProducts']);
            Route::get('/transactions', [ReportController::class, 'transactions']);
            Route::get('/purchases', [ReportController::class, 'purchases']);
            Route::get('/sales-returns', [ReportController::class, 'salesReturns']);
            Route::get('/purchase-returns', [ReportController::class, 'purchaseReturns']);
            Route::get('/export/excel', [ReportController::class, 'exportExcel']);
            Route::get('/export/sales', [ReportController::class, 'exportExcelSales']);
            Route::get('/export/sales-detail', [ReportController::class, 'exportExcelSalesDetail']);
            Route::get('/export/sales-shift', [ReportController::class, 'exportExcelSalesShift']);
            Route::get('/export/pdf', [ReportController::class, 'exportPdf']);
            Route::get('/export/tax-excel', [ReportController::class, 'exportExcelTax']);
            Route::get('/export/tax-pdf', [ReportController::class, 'exportPdfTax']);

            Route::get('/tax', [ReportController::class, 'taxReport']);
            Route::get('/tax-fixed', [ReportController::class, 'taxFixedReport']);
            Route::get('/export/tax-fixed-excel', [ReportController::class, 'exportExcelTaxFixed']);
            Route::get('/export/tax-fixed-pdf', [ReportController::class, 'exportPdfTaxFixed']);
            Route::get('/audit-logs', [ActivityLogController::class, 'index']);
            Route::get('/audit-logs/{activity}', [ActivityLogController::class, 'show']);

            // DPKAD Sync & Reconciliation
            Route::post('/sync-dpkad', [DpkadSyncController::class, 'sync'])
                ->middleware('permission:sync-dpkad');
            Route::get('/reconciliation', [DpkadReconciliationController::class, 'index']);
            Route::post('/reconciliation/sync', [DpkadReconciliationController::class, 'sync'])
                ->middleware('permission:sync-dpkad');
        });
        // Database Backup & Restore
        Route::get('/database/export', [DatabaseController::class, 'export'])
            ->middleware('permission:manage-tenant-settings');
        Route::post('/database/import', [DatabaseController::class, 'import'])
            ->middleware('permission:manage-tenant-settings');
    });
});
