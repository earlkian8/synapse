<?php

namespace App\Http\Controllers\Setup;

use App\Http\Controllers\Controller;
use App\Http\Requests\Payroll\PayItemTypeRequest;
use App\Http\Requests\Payroll\PayrollSettingsRequest;
use App\Models\PayItemType;
use App\Queries\PayrollScreens;
use App\Support\Payroll\PaySetup;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Company Setup → Payroll (ADR 0118): the pay schedule, the rate factors, the
 * premiums, the contribution and tax tables, and the kinds of allowance and
 * deduction. Seeing needs `setup.payroll.view`, changing
 * `setup.payroll.manage`. A change reaches runs generated (or drafts
 * recomputed) after it, never a payslip already approved.
 */
class PayrollSettingsController extends Controller
{
    public function __construct(private readonly PaySetup $setup) {}

    public function index(Request $request, PayrollScreens $screens): Response
    {
        return Inertia::render('setup/payroll', $screens->settings($request));
    }

    public function update(PayrollSettingsRequest $request): RedirectResponse
    {
        $this->setup->saveSettings($request->validated());

        return $this->done('Payroll settings saved. Runs generated from now on use them; recompute a draft to bring it up to date.');
    }

    public function storeType(PayItemTypeRequest $request): RedirectResponse
    {
        $type = $this->setup->saveType(null, $request->validated());

        return $this->done("{$type->name} added.");
    }

    public function standard(): RedirectResponse
    {
        $added = $this->setup->addStandardTypes();

        return $this->done($added > 0 ? "Added {$added} standard ".str('kind')->plural($added).'.' : 'You have every standard kind already.');
    }

    public function updateType(PayItemTypeRequest $request, PayItemType $payItemType): RedirectResponse
    {
        $this->setup->saveType($payItemType, $request->validated());

        return $this->done("{$payItemType->name} saved.");
    }

    public function destroyType(PayItemType $payItemType): RedirectResponse
    {
        $this->setup->archiveType($payItemType);

        return $this->done("{$payItemType->name} archived. People who have it keep it until it is removed from them.");
    }

    private function done(string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return back();
    }
}
