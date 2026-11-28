<?php

use App\Http\Controllers\AdminReportController;
use App\Http\Controllers\CreditTransactionController;
use App\Http\Controllers\GenerationController;
use App\Http\Controllers\GenerationEstimateController;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'Home')->middleware('guest')->name('home');

Route::middleware('auth')->group(function (): void {
    Route::post('generations/estimate', GenerationEstimateController::class)->name('generations.estimate');
    Route::resource('generations', GenerationController::class)
        ->only(['index', 'store', 'destroy'])
        ->middlewareFor('destroy', 'can:cancel,generation');
    Route::resource('credits', CreditTransactionController::class)->only(['index', 'store']);
    Route::get('admin/report', AdminReportController::class)->middleware('can:admin')->name('admin.report');
});
