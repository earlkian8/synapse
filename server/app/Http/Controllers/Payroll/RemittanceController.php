<?php

namespace App\Http\Controllers\Payroll;

use App\Http\Controllers\Controller;
use App\Queries\PayrollScreens;
use App\Support\Payroll\PayrollSpreadsheets;
use App\Support\Payroll\Remittances;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Payroll → Remittances (ADR 0118): a month's SSS, PhilHealth and Pag-IBIG
 * contributions and the tax withheld, from its released runs — on screen, as a
 * workbook of every list, or one agency's list as CSV. `payroll.view`.
 */
class RemittanceController extends Controller
{
    public function __construct(private readonly Remittances $remittances) {}

    public function index(Request $request, PayrollScreens $screens): Response
    {
        return Inertia::render('payroll/remittances', $screens->remittances($request, $this->remittances));
    }

    public function workbook(string $month, PayrollSpreadsheets $sheets): StreamedResponse
    {
        $date = CarbonImmutable::parse("{$month}-01");

        return $sheets->remittancesXlsx($date, $this->remittances->forMonth($date));
    }

    public function csv(string $month, string $agency, PayrollSpreadsheets $sheets): StreamedResponse
    {
        $date = CarbonImmutable::parse("{$month}-01");

        return $sheets->remittanceCsv($date, $this->remittances->forMonth($date), $agency);
    }
}
