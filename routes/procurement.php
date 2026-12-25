<?php

use App\Http\Controllers\MasterData\SupplierController;
use App\Http\Controllers\Procurement\ApprovalThresholdController;
use App\Http\Controllers\Procurement\BudgetController;
use App\Http\Controllers\Procurement\PurchaseOrderController;
use App\Http\Middleware\EnsurePurchaseOrdersReady;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Supplier, purchase order and budget routes
|--------------------------------------------------------------------------
| Loaded from routes/web.php. Role names match App\Enums\Role values.
| WRITE groups are registered before READ groups so /suppliers/create is
| matched before /suppliers/{supplier}.
*/

Route::middleware('auth')->group(function () {

    // ---------------- Feature 7: Suppliers ----------------

    // Admin + Procurement Officer: create / edit / activate / link products
    Route::middleware('role:admin,procurement_officer')->group(function () {
        Route::resource('suppliers', SupplierController::class)->only(['create', 'store', 'edit', 'update']);

        Route::patch('suppliers/{supplier}/activate', [SupplierController::class, 'activate'])->name('suppliers.activate');
        Route::patch('suppliers/{supplier}/deactivate', [SupplierController::class, 'deactivate'])->name('suppliers.deactivate');

        Route::post('suppliers/{supplier}/products', [SupplierController::class, 'linkProduct'])->name('suppliers.products.store');
        Route::patch('suppliers/{supplier}/products/{product}', [SupplierController::class, 'updateProductPrice'])->name('suppliers.products.update');
        Route::delete('suppliers/{supplier}/products/{product}', [SupplierController::class, 'unlinkProduct'])->name('suppliers.products.destroy');
    });

    // Admin + Procurement Officer + Auditor (read-only)
    Route::middleware('role:admin,procurement_officer,auditor')->group(function () {
        Route::resource('suppliers', SupplierController::class)->only(['index', 'show']);
    });

    // Feature 9. Register /create before the order detail route.
    Route::middleware(['role:admin,procurement_officer', EnsurePurchaseOrdersReady::class])->group(function () {
        Route::resource('purchase-orders', PurchaseOrderController::class)
            ->only(['create', 'store', 'edit', 'update']);
    });

    Route::middleware(['role:admin,procurement_officer,approver,auditor', EnsurePurchaseOrdersReady::class])->group(function () {
        Route::resource('purchase-orders', PurchaseOrderController::class)->only(['index', 'show']);
    });

    // ---------------- Feature 22: Budget control ----------------

    // Admin + Approver: create / edit / (de)activate budgets, configure thresholds
    Route::middleware('role:admin,approver')->group(function () {
        Route::resource('budgets', BudgetController::class)->only(['create', 'store', 'edit', 'update']);
        Route::patch('budgets/{budget}/activate', [BudgetController::class, 'activate'])->name('budgets.activate');
        Route::patch('budgets/{budget}/deactivate', [BudgetController::class, 'deactivate'])->name('budgets.deactivate');

        Route::resource('approval-thresholds', ApprovalThresholdController::class)
            ->only(['store', 'edit', 'update', 'destroy']);
    });

    // Anyone who may look at budgets (adds Procurement Officer + Auditor)
    Route::middleware('role:admin,approver,procurement_officer,auditor')->group(function () {
        Route::get('budgets/overview', [BudgetController::class, 'overview'])->name('budgets.overview');
        Route::get('budgets', [BudgetController::class, 'index'])->name('budgets.index');
        Route::get('approval-thresholds', [ApprovalThresholdController::class, 'index'])->name('approval-thresholds.index');
    });
});
