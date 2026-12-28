<?php

use App\Http\Controllers\Inventory\AllocationController;
use App\Http\Controllers\Inventory\BatchController;
use Illuminate\Support\Facades\Route;

// Everyone signed in with a role can view batches.
Route::middleware(['auth', 'role:admin,warehouse_staff,procurement_officer,approver,auditor'])
    ->group(function () {
        Route::get('/batches', [BatchController::class, 'index'])->name('batches.index');
    });

// Only Admin and Warehouse Staff can record or change batches.
Route::middleware(['auth', 'role:admin,warehouse_staff'])
    ->group(function () {
        Route::get('/batches/create', [BatchController::class, 'create'])->name('batches.create');
        Route::post('/batches', [BatchController::class, 'store'])->name('batches.store');
        Route::patch('/batches/{batch}/quarantine', [BatchController::class, 'quarantine'])->name('batches.quarantine');
        Route::patch('/batches/{batch}/release', [BatchController::class, 'release'])->name('batches.release');

        
        // Feature 16: issue stock using FIFO or FEFO.
        Route::get('/allocations/create', [AllocationController::class, 'create'])->name('allocations.create');
        Route::get('/allocations/preview', [AllocationController::class, 'preview'])->name('allocations.preview');
        Route::post('/allocations', [AllocationController::class, 'store'])->name('allocations.store');
    });