<?php

use App\Http\Controllers\ProfileController;
use App\Http\Controllers\WarehouseController;
use Illuminate\Support\Facades\Route;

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
});

require __DIR__.'/auth.php';
