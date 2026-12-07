<?php

namespace App\Support\Reports;

use App\Models\User;
use App\Support\Reports\Reports\AttendanceSummaryReport;
use App\Support\Reports\Reports\AttritionRiskReport;
use App\Support\Reports\Reports\AuditTrailReport;
use App\Support\Reports\Reports\EmployeeMasterlistReport;
use App\Support\Reports\Reports\HeadcountSummaryReport;
use App\Support\Reports\Reports\LeaveLedgerReport;
use App\Support\Reports\Reports\PerformanceForecastReport;
use App\Support\Reports\Reports\PromotionReadinessReport;
use App\Support\Reports\Reports\RecruitmentPipelineReport;
use App\Support\Reports\Reports\WorkforceMovementReport;
use Illuminate\Support\Collection;

/**
 * The catalogue of every report in the system. Resolves report instances through the
 * container (so their query-class dependencies are injected) and filters them to those
 * the signed-in user is permitted to see.
 */
class ReportRegistry
{
    /**
     * Every report, in hub display order.
     *
     * @var list<class-string<Report>>
     */
    private const REPORTS = [
        EmployeeMasterlistReport::class,
        HeadcountSummaryReport::class,
        WorkforceMovementReport::class,
        AttendanceSummaryReport::class,
        LeaveLedgerReport::class,
        RecruitmentPipelineReport::class,
        AttritionRiskReport::class,
        PromotionReadinessReport::class,
        PerformanceForecastReport::class,
        AuditTrailReport::class,
    ];

    /**
     * All reports, keyed by their slug.
     *
     * @return Collection<string, Report>
     */
    public function all(): Collection
    {
        return collect(self::REPORTS)
            ->map(fn (string $class): Report => app($class))
            ->keyBy(fn (Report $report): string => $report->key());
    }

    /**
     * Resolve a report by slug, or null when it does not exist.
     */
    public function find(string $key): ?Report
    {
        return $this->all()->get($key);
    }

    /**
     * A report the user may run, by slug — 404 when there is none, 403 when it
     * is not theirs to run. Every report route comes through here.
     */
    public function authorizedFor(User $user, string $key): Report
    {
        $report = $this->find($key);

        abort_if($report === null, 404);
        abort_unless($user->hasPermissionTo($report->permission()), 403);

        return $report;
    }

    /**
     * The reports the given user may view, in hub order.
     *
     * @return Collection<int, Report>
     */
    public function forUser(User $user): Collection
    {
        return $this->all()
            ->filter(fn (Report $report): bool => $user->hasPermissionTo($report->permission()))
            ->values();
    }
}
