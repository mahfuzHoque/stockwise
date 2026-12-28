<?php

use App\Http\Controllers\Control\AdjustmentController;
use App\Http\Controllers\Control\StocktakeController;
use Illuminate\Support\Facades\Route;

// Only Admin and Warehouse Staff can count (17) and submit adjustments (18).
Route::middleware(['auth', 'role:admin,warehouse_staff'])
    ->group(function () {
        Route::get('/stocktakes/create', [StocktakeController::class, 'create'])->name('stocktakes.create');
        Route::post('/stocktakes', [StocktakeController::class, 'store'])->name('stocktakes.store');
        Route::put('/stocktakes/{stocktake}', [StocktakeController::class, 'update'])->name('stocktakes.update');

        Route::get('/stocktakes/{stocktake}/adjustments/create', [AdjustmentController::class, 'create'])->name('adjustments.create');
        Route::post('/stocktakes/{stocktake}/adjustments', [AdjustmentController::class, 'store'])->name('adjustments.store');
    });

// Feature 18: only Admin and Approver can decide.
Route::middleware(['auth', 'role:admin,approver'])
    ->group(function () {
        Route::patch('/adjustments/{adjustment}/approve', [AdjustmentController::class, 'approve'])->name('adjustments.approve');
        Route::patch('/adjustments/{adjustment}/reject', [AdjustmentController::class, 'reject'])->name('adjustments.reject');
    });

// Approvers and auditors can look at counts and adjustments.
Route::middleware(['auth', 'role:admin,warehouse_staff,approver,auditor'])
    ->group(function () {
        Route::get('/stocktakes', [StocktakeController::class, 'index'])->name('stocktakes.index');
        Route::get('/stocktakes/{stocktake}', [StocktakeController::class, 'show'])->name('stocktakes.show');

        Route::get('/adjustments', [AdjustmentController::class, 'index'])->name('adjustments.index');
        Route::get('/adjustments/{adjustment}', [AdjustmentController::class, 'show'])->name('adjustments.show');
    });