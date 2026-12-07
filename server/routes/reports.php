<?php

use App\Http\Controllers\Report\ReportController;
use App\Http\Controllers\Report\ReportLayoutController;
use Illuminate\Support\Facades\Route;

/*
 * Reports — audit-oriented, parameterised views over the active organisation's data.
 * The hub is open to any authenticated user; each report re-authorises against its own
 * permission (see ReportController), so the catalogue only shows what the user may run.
 */
Route::middleware(['auth', 'verified'])
    ->prefix('reports')
    ->name('reports.')
    ->group(function () {
        Route::get('/', [ReportController::class, 'index'])->name('index');
        Route::post('{report}/insights', [ReportController::class, 'insights'])->name('insights');
        Route::get('{report}/export', [ReportController::class, 'export'])->name('export');

        // Layouts (ADR 0114): how a report's columns, sort and files are laid out.
        Route::post('{report}/layouts', [ReportLayoutController::class, 'store'])->name('layouts.store');
        Route::put('{report}/layouts/{layout}', [ReportLayoutController::class, 'update'])->name('layouts.update');
        Route::delete('{report}/layouts/{layout}', [ReportLayoutController::class, 'destroy'])->name('layouts.destroy');
        Route::put('{report}/default-layout', [ReportLayoutController::class, 'default'])->name('layouts.default');
    });
