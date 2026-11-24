import { Head, usePage } from '@inertiajs/react';
import { LineChart } from 'lucide-react';
import { useState } from 'react';
import { UnassessedList } from '@/features/model-graduation/components/unassessed-list';
import {
    deleteRun,
    runForecast,
    viewRun,
} from '@/features/performance-forecast/api';
import { EmployeeDetailDialog } from '@/features/performance-forecast/components/employee-detail-dialog';
import { TrackRecordCard } from '@/features/performance-forecast/components/track-record';
import { BAND_GROUPS } from '@/features/performance-forecast/constants';
import { mainReason } from '@/features/performance-forecast/explain';
import type {
    ForecastScore,
    PerformanceForecastPageProps,
} from '@/features/performance-forecast/types';
import { PredictionPage } from '@/features/prediction-insights/components/prediction-page';
import {
    forgetPersonInUrl,
    personFromUrl,
} from '@/features/prediction-insights/lib';

/** The bands in the order they need attention. */
const GROUPS = [...BAND_GROUPS].reverse();

export default function PerformanceForecast() {
    const { run, runs, track_record, service, can, graduation } =
        usePage<PerformanceForecastPageProps>().props;
    // A link from another predictive screen can open one person (ADR 0099).
    const [detail, setDetail] = useState<ForecastScore | null>(() =>
        personFromUrl(run?.forecasts),
    );
    // Whoever may need help comes first: lowest first, until the ones doing very well.
    const forecasts = [...(run?.forecasts ?? [])].sort((a, b) =>
        a.band === 'exceeds' && b.band === 'exceeds'
            ? b.predicted_rating - a.predicted_rating
            : a.predicted_rating - b.predicted_rating,
    );
    const period = run?.target_period?.name ?? null;

    return (
        <>
            <Head title="Performance Forecast" />

            <PredictionPage
                title="Performance Forecast"
                icon={LineChart}
                description="How each person’s next appraisal is likely to go, so you can plan support early."
                noun="forecast"
                done="forecast"
                reportHref="/reports?report=performance-forecast"
                helpHref="/help/analytics/performance-forecast"
                run={run}
                runs={runs}
                connected={service.connected}
                canManage={can.manage}
                graduation={graduation}
                groups={GROUPS}
                people={forecasts.map((score) => ({
                    id: score.id,
                    group: score.band,
                    employee: score.employee,
                    line: mainReason(score),
                }))}
                onOpen={(id) =>
                    setDetail(forecasts.find((s) => s.id === id) ?? null)
                }
                onRun={runForecast}
                onViewRun={viewRun}
                onDeleteRun={deleteRun}
                aside={period ? `, for ${period}` : ''}
                emptyText="Run a forecast to see how each person’s next appraisal is likely to go. It reads their latest completed appraisal and changes nothing on their record."
                reminder="A forecast is for planning. Each appraisal is still decided on the scorecard."
                footer={
                    run && (
                        <>
                            <TrackRecordCard
                                record={track_record}
                                periodName={period}
                                scoredBy={run.scored_by}
                            />
                            <UnassessedList
                                unassessed={run.unassessed}
                                noun="forecast"
                            />
                        </>
                    )
                }
            />

            {run && (
                <EmployeeDetailDialog
                    score={detail}
                    run={run}
                    actual={
                        detail?.employee
                            ? (track_record?.actuals[detail.employee.id] ??
                              null)
                            : null
                    }
                    periodName={period}
                    onOpenChange={(open) => {
                        if (!open) {
                            setDetail(null);
                            forgetPersonInUrl();
                        }
                    }}
                />
            )}
        </>
    );
}

PerformanceForecast.layout = {
    breadcrumbs: [
        { title: 'Analytics', href: '/analytics/performance-forecast' },
        {
            title: 'Performance Forecast',
            href: '/analytics/performance-forecast',
        },
    ],
};
