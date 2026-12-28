<?php

use App\Http\Controllers\Inventory\AlertController;
use App\Http\Controllers\Inventory\ReorderController;
use App\Http\Controllers\Inventory\StockAvailabilityController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function () {
    Route::middleware('role:admin,warehouse_staff,procurement_officer,approver,senior_manager,auditor')->group(function () {
        Route::get('/stock-availability', [StockAvailabilityController::class, 'index'])->name('stock-availability.index');
        Route::post('/stock-availability/check', [StockAvailabilityController::class, 'check'])->name('stock-availability.check');
    });

    Route::middleware('role:admin,warehouse_staff,procurement_officer')->group(function () {
        Route::get('/reorder-rules/create', [AlertController::class, 'rulesCreate'])->name('reorder-rules.create');
        Route::post('/reorder-rules', [AlertController::class, 'rulesStore'])->name('reorder-rules.store');
        Route::get('/reorder-rules/{reorderRule}/edit', [AlertController::class, 'rulesEdit'])->name('reorder-rules.edit');
        Route::put('/reorder-rules/{reorderRule}', [AlertController::class, 'rulesUpdate'])->name('reorder-rules.update');
        Route::delete('/reorder-rules/{reorderRule}', [AlertController::class, 'rulesDestroy'])->name('reorder-rules.destroy');
    });

    Route::middleware('role:admin,warehouse_staff,procurement_officer,approver,senior_manager,auditor')->group(function () {
        Route::get('/alerts', [AlertController::class, 'index'])->name('alerts.index');
        Route::get('/reorder-rules', [AlertController::class, 'rulesIndex'])->name('reorder-rules.index');
        Route::get('/reorder-planning', [ReorderController::class, 'index'])->name('reorder-planning.index');
    });

    // Feature 6: only people who manage purchase orders can turn a suggestion into a draft.
    Route::middleware('role:admin,procurement_officer')
        ->post('/reorder-planning/{reorderRule}/draft', [ReorderController::class, 'store'])->name('reorder-planning.store');
});
