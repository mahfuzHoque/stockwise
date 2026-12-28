<?php

use App\Http\Controllers\Control\StocktakeController;
use Illuminate\Support\Facades\Route;

// Feature 17: only Admin and Warehouse Staff can count.
Route::middleware(['auth', 'role:admin,warehouse_staff'])
    ->group(function () {
        Route::get('/stocktakes/create', [StocktakeController::class, 'create'])->name('stocktakes.create');
        Route::post('/stocktakes', [StocktakeController::class, 'store'])->name('stocktakes.store');
        Route::put('/stocktakes/{stocktake}', [StocktakeController::class, 'update'])->name('stocktakes.update');
    });

// Approvers and auditors can look, but not change anything.
Route::middleware(['auth', 'role:admin,warehouse_staff,approver,auditor'])
    ->group(function () {
        Route::get('/stocktakes', [StocktakeController::class, 'index'])->name('stocktakes.index');
        Route::get('/stocktakes/{stocktake}', [StocktakeController::class, 'show'])->name('stocktakes.show');
    });
    