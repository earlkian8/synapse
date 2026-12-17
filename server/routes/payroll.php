<?php

use App\Http\Controllers\Payroll\MyPayslipController;
use App\Http\Controllers\Payroll\PayProfileController;
use App\Http\Controllers\Payroll\PayrollController;
use App\Http\Controllers\Payroll\PayrollRunController;
use App\Http\Controllers\Payroll\PayslipController;
use App\Http\Controllers\Payroll\RemittanceController;
use App\Http\Controllers\Payroll\TimeRecordController;
use Illuminate\Support\Facades\Route;

/*
| Payroll (ADR 0118) — pay worked out from the time records, one run at a time:
| generated in one go, recomputed and adjusted as a draft, approved (locked),
| released to the people it pays, or voided. HR sees with `payroll.view`,
| changes drafts and pay setup with `payroll.manage`, and approves, releases and
| voids with `payroll.approve`; everyone reads their own released payslips with
| `payroll.view-own`. HR also reads everybody's daily time records (ADR 0122)
| with `payroll.view`. Runs and payslips are addressed by hashid. Literal
| segments are declared before the wildcards.
*/
Route::middleware(['auth', 'verified'])
    ->prefix('payroll')
    ->name('payroll.')
    ->group(function () {
        Route::get('/', PayrollController::class)->name('index');

        // My payslips.
        Route::middleware('can:payroll.view-own')->prefix('me')->name('me.')->group(function () {
            Route::get('/', [MyPayslipController::class, 'index'])->name('index');
            Route::get('{payslip}', [MyPayslipController::class, 'show'])->name('show');
            Route::get('{payslip}/payslip.pdf', [MyPayslipController::class, 'pdf'])->name('pdf');
        });

        // Generating a run, and what can change while it is a draft.
        Route::middleware('can:payroll.manage')->group(function () {
            Route::post('runs', [PayrollRunController::class, 'store'])->middleware('throttle:20,1')->name('runs.store');
            Route::post('runs/{payrollRun}/recompute', [PayrollRunController::class, 'recompute'])->middleware('throttle:30,1')->name('runs.recompute');
            Route::post('runs/{payrollRun}/people', [PayrollRunController::class, 'addPeople'])->name('runs.people');
            Route::delete('runs/{payrollRun}', [PayrollRunController::class, 'destroy'])->name('runs.destroy');
            Route::post('payslips/{payslip}/recompute', [PayslipController::class, 'recompute'])->name('payslips.recompute');
            Route::delete('payslips/{payslip}', [PayslipController::class, 'destroy'])->name('payslips.destroy');
            Route::post('payslips/{payslip}/lines', [PayslipController::class, 'storeLine'])->name('payslips.lines.store');
            Route::delete('lines/{payslipLine}', [PayslipController::class, 'destroyLine'])->name('lines.destroy');

            // Each person's standing pay items and loans.
            Route::post('people/{employee}/items', [PayProfileController::class, 'storeItem'])->name('people.items.store');
            Route::put('items/{employeePayItem}', [PayProfileController::class, 'updateItem'])->name('items.update');
            Route::delete('items/{employeePayItem}', [PayProfileController::class, 'destroyItem'])->name('items.destroy');
            Route::post('people/{employee}/loans', [PayProfileController::class, 'storeLoan'])->name('people.loans.store');
            Route::patch('loans/{employeeLoan}', [PayProfileController::class, 'updateLoan'])->name('loans.update');
            Route::delete('loans/{employeeLoan}', [PayProfileController::class, 'destroyLoan'])->name('loans.destroy');
        });

        // Approving, releasing and voiding.
        Route::middleware('can:payroll.approve')->group(function () {
            Route::patch('runs/{payrollRun}/approve', [PayrollRunController::class, 'approve'])->name('runs.approve');
            Route::patch('runs/{payrollRun}/reopen', [PayrollRunController::class, 'reopen'])->name('runs.reopen');
            Route::patch('runs/{payrollRun}/release', [PayrollRunController::class, 'release'])->name('runs.release');
            Route::patch('runs/{payrollRun}/void', [PayrollRunController::class, 'void'])->name('runs.void');
        });

        // HR's side: the runs, the registers, the people and the remittances.
        Route::middleware('can:payroll.view')->group(function () {
            Route::get('runs', [PayrollRunController::class, 'index'])->name('runs.index');
            Route::get('runs/{payrollRun}', [PayrollRunController::class, 'show'])->name('runs.show');
            Route::get('runs/{payrollRun}/register.{format}', [PayrollRunController::class, 'register'])->whereIn('format', ['xlsx', 'csv', 'pdf'])->name('runs.register');
            Route::get('runs/{payrollRun}/bank.csv', [PayrollRunController::class, 'bank'])->name('runs.bank');
            Route::get('runs/{payrollRun}/payslips.zip', [PayrollRunController::class, 'payslips'])->middleware('throttle:10,1')->name('runs.payslips');
            Route::get('payslips/{payslip}/payslip.pdf', [PayslipController::class, 'pdf'])->name('payslips.pdf');
            Route::get('people', [PayProfileController::class, 'index'])->name('people.index');
            Route::get('runs/{payrollRun}/time-records.{format}', [TimeRecordController::class, 'run'])->whereIn('format', ['pdf', 'xlsx'])->middleware('throttle:10,1')->name('runs.time-records');
            Route::get('remittances', [RemittanceController::class, 'index'])->name('remittances.index');
            Route::get('remittances/{month}.xlsx', [RemittanceController::class, 'workbook'])->where('month', '\d{4}-(0[1-9]|1[0-2])')->name('remittances.workbook');
            Route::get('remittances/{month}/{agency}.csv', [RemittanceController::class, 'csv'])->where('month', '\d{4}-(0[1-9]|1[0-2])')->whereIn('agency', ['sss', 'philhealth', 'pagibig', 'tax'])->name('remittances.csv');

            // Daily time records (ADR 0122): on screen, and as PDF or Excel.
            Route::get('time-records', [TimeRecordController::class, 'index'])->name('time-records.index');
            Route::get('time-records/export.{format}', [TimeRecordController::class, 'export'])->whereIn('format', ['pdf', 'xlsx'])->middleware('throttle:20,1')->name('time-records.export');
            Route::get('time-records/{employee}.{format}', [TimeRecordController::class, 'employee'])->whereNumber('employee')->whereIn('format', ['pdf', 'xlsx'])->middleware('throttle:60,1')->name('time-records.employee');
        });
    });
