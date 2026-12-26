<?php

use App\Http\Controllers\Control\AuditController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\WarehouseController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\MasterData\ProductController;
use App\Http\Controllers\MasterData\WarehouseController;
use App\Http\Controllers\Inventory\TransferController;

Route::get('/', function () {
    return view('welcome');
});

Route::get('/dashboard', function () {
    return view('dashboard');
})->middleware(['auth', 'verified'])->name('dashboard');

Route::middleware('auth')->group(function () {
    // Multi-Warehouse Management
    Route::get('/warehouses', [WarehouseController::class, 'index'])->name('warehouses.index');
    Route::post('/warehouses', [WarehouseController::class, 'store'])->name('warehouses.store');

    // Inventory Ledger
    Route::get('/ledger', [WarehouseController::class, 'ledger'])->name('ledger.index');
    Route::post('/ledger', [WarehouseController::class, 'postLedger'])->name('ledger.store');
    Route::patch('/ledger/{id}/attempt-update', [WarehouseController::class, 'attemptUpdate'])->name('ledger.attemptUpdate');

    // Profile
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
// Audit log
Route::get('/audit-log', [AuditController::class, 'index'])->name('audit.index');

// Product viewing
Route::middleware('role:admin,warehouse_staff,procurement_officer,approver,auditor')
    ->group(function () {
        Route::get('/products', [ProductController::class, 'index'])
            ->name('products.index');
    });

// Product management
Route::middleware('role:admin,warehouse_staff,procurement_officer')
    ->group(function () {

        Route::get('/products/create', [ProductController::class, 'create'])
            ->name('products.create');

        Route::post('/products', [ProductController::class, 'store'])
            ->name('products.store');

        Route::get('/products/{product}/edit', [ProductController::class, 'edit'])
            ->name('products.edit');

        Route::put('/products/{product}', [ProductController::class, 'update'])
            ->name('products.update');

        Route::patch('/products/{product}/deactivate', [ProductController::class, 'deactivate'])
            ->name('products.deactivate');

        Route::patch('/products/{product}/activate', [ProductController::class, 'activate'])
            ->name('products.activate');
    });
Route::get('/warehouses', [WarehouseController::class, 'index'])
    ->name('warehouses.index');

Route::get('/warehouses/create', [WarehouseController::class, 'create'])
    ->name('warehouses.create');

Route::post('/warehouses', [WarehouseController::class, 'store'])
    ->name('warehouses.store');

Route::get('/warehouses/{warehouse}', [WarehouseController::class, 'show'])
    ->name('warehouses.show');

Route::post('/warehouses/{warehouse}/opening-stock', [WarehouseController::class, 'addOpeningStock'])
    ->name('warehouses.opening-stock');
    // Warehouse Stock Transfer
    Route::middleware('role:admin,warehouse_staff')->group(function () {

        Route::resource('transfers', TransferController::class)
            ->only(['create', 'store']);

        Route::patch('/transfers/{transfer}/dispatch', [TransferController::class, 'dispatch'])
            ->name('transfers.dispatch');

        Route::patch('/transfers/{transfer}/receive', [TransferController::class, 'receive'])
            ->name('transfers.receive');

        Route::patch('/transfers/{transfer}/cancel', [TransferController::class, 'cancel'])
            ->name('transfers.cancel');
    });

    Route::middleware('role:admin,warehouse_staff,procurement_officer,approver,auditor')
        ->group(function () {

            Route::resource('transfers', TransferController::class)
                ->only(['index', 'show']);
        });

});

require __DIR__.'/batches.php';

require __DIR__.'/procurement.php';

require __DIR__.'/auth.php';
