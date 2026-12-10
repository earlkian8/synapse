<?php

namespace App\Http\Controllers\Payroll;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * One entry for Payroll (ADR 0118): HR lands on the runs, everybody else on
 * their own payslips.
 */
class PayrollController extends Controller
{
    public function __invoke(Request $request): RedirectResponse
    {
        $user = $request->user();

        return match (true) {
            $user->can('payroll.view') => to_route('payroll.runs.index'),
            $user->can('payroll.view-own') => to_route('payroll.me.index'),
            default => abort(403),
        };
    }
}
