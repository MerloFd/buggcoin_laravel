<?php

use App\Http\Controllers\BankController;
use App\Http\Controllers\BudgetController;
use App\Http\Controllers\CommitmentsController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ManualEntryController;
use App\Http\Controllers\ReconciliationController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\TransactionController;
use Illuminate\Support\Facades\Route;

// Single-user app: no public landing page. Guests are sent to login by the auth middleware.
Route::redirect('/', '/dashboard')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::put('budget', [BudgetController::class, 'update'])->name('budget.update');
    Route::get('commitments', [CommitmentsController::class, 'index'])->name('commitments.index');

    Route::get('transactions', [TransactionController::class, 'index'])->name('transactions.index');
    Route::get('search', SearchController::class)->name('search');
    Route::post('transactions', [ManualEntryController::class, 'store'])->name('transactions.store');
    Route::patch('transactions/{transaction}', [ManualEntryController::class, 'update'])->name('transactions.update');
    Route::delete('transactions/{transaction}', [ManualEntryController::class, 'destroy'])->name('transactions.destroy');

    Route::post('reconciliations/{reconciliation}/accept', [ReconciliationController::class, 'accept'])->name('reconciliations.accept');
    Route::post('reconciliations/{reconciliation}/reject', [ReconciliationController::class, 'reject'])->name('reconciliations.reject');

    Route::get('banks', [BankController::class, 'index'])->name('banks.index');
    Route::post('banks', [BankController::class, 'store'])->name('banks.store');
    Route::post('banks/sync', [BankController::class, 'syncAll'])->name('banks.sync-all');
    Route::patch('banks/{bankConnection}', [BankController::class, 'update'])->name('banks.update');
    Route::post('banks/{bankConnection}/sync', [BankController::class, 'sync'])->name('banks.sync');
});

require __DIR__.'/settings.php';
