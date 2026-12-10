<?php

namespace App\Http\Controllers\Payroll;

use App\Http\Controllers\Controller;
use App\Http\Requests\Payroll\EmployeeLoanRequest;
use App\Http\Requests\Payroll\EmployeePayItemRequest;
use App\Models\Employee;
use App\Models\EmployeeLoan;
use App\Models\EmployeePayItem;
use App\Queries\PayrollScreens;
use App\Support\Payroll\PayrollException;
use App\Support\Payroll\PaySetup;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Payroll → People (ADR 0118): who is paid what basis and rate, and each
 * person's standing allowances, deductions and loans. Seeing needs
 * `payroll.view`; changing `payroll.manage`. The rate and basis themselves are
 * the employee record's (ADR 0019), changed there.
 */
class PayProfileController extends Controller
{
    public function __construct(
        private readonly PaySetup $setup,
        private readonly PayrollScreens $screens,
    ) {}

    public function index(Request $request): Response
    {
        return Inertia::render('payroll/people', $this->screens->people($request));
    }

    public function storeItem(EmployeePayItemRequest $request, Employee $employee): RedirectResponse
    {
        $this->setup->addItem($employee, $request->validated(), $request->user());

        return $this->done('Pay item added. It is paid from the next run that covers its dates.');
    }

    public function updateItem(EmployeePayItemRequest $request, EmployeePayItem $employeePayItem): RedirectResponse
    {
        $this->setup->updateItem($employeePayItem, $request->validated());

        return $this->done('Pay item saved.');
    }

    public function destroyItem(EmployeePayItem $employeePayItem): RedirectResponse
    {
        $this->setup->removeItem($employeePayItem);

        return $this->done('Pay item removed. Payslips already made keep it.');
    }

    public function storeLoan(EmployeeLoanRequest $request, Employee $employee): RedirectResponse
    {
        $this->setup->addLoan($employee, $request->validated(), $request->user());

        return $this->done('Loan recorded. Each run deducts the amortization until it is repaid.');
    }

    public function updateLoan(EmployeeLoanRequest $request, EmployeeLoan $employeeLoan): RedirectResponse
    {
        try {
            $this->setup->updateLoan($employeeLoan, $request->validated());
        } catch (PayrollException $e) {
            Inertia::flash('toast', ['type' => 'warning', 'message' => $e->getMessage()]);

            return back();
        }

        return $this->done('Loan saved.');
    }

    public function destroyLoan(EmployeeLoan $employeeLoan): RedirectResponse
    {
        try {
            $this->setup->removeLoan($employeeLoan);
        } catch (PayrollException $e) {
            Inertia::flash('toast', ['type' => 'warning', 'message' => $e->getMessage()]);

            return back();
        }

        return $this->done('Loan removed.');
    }

    private function done(string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return back();
    }
}
