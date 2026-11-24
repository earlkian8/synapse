import { Head, usePage } from '@inertiajs/react';
import { Medal } from 'lucide-react';
import { useState } from 'react';
import { UnassessedList } from '@/features/model-graduation/components/unassessed-list';
import { PredictionPage } from '@/features/prediction-insights/components/prediction-page';
import {
    forgetPersonInUrl,
    personFromUrl,
} from '@/features/prediction-insights/lib';
import {
    deleteRun,
    runAssessment,
    viewRun,
} from '@/features/promotion-readiness/api';
import { EmployeeDetailDialog } from '@/features/promotion-readiness/components/employee-detail-dialog';
import { READINESS_GROUPS } from '@/features/promotion-readiness/constants';
import { mainReason } from '@/features/promotion-readiness/explain';
import type {
    PromotionReadinessPageProps,
    ReadinessScore,
} from '@/features/promotion-readiness/types';

export default function PromotionReadiness() {
    const { run, runs, service, can, graduation } =
        usePage<PromotionReadinessPageProps>().props;
    // A link from another predictive screen can open one person (ADR 0099).
    const [detail, setDetail] = useState<ReadinessScore | null>(() =>
        personFromUrl(run?.scores),
    );
    const scores = run?.scores ?? [];

    return (
        <>
            <Head title="Promotion Readiness" />

            <PredictionPage
                title="Promotion Readiness"
                icon={Medal}
                description="Whose appraisals look like those of people who were promoted, and what the others need next."
                noun="assessment"
                done="assessed"
                reportHref="/reports?report=promotion-readiness"
                helpHref="/help/analytics/promotion-readiness"
                run={run}
                runs={runs}
                connected={service.connected}
                canManage={can.manage}
                graduation={graduation}
                groups={READINESS_GROUPS}
                people={scores.map((score) => ({
                    id: score.id,
                    group: score.tier,
                    employee: score.employee,
                    line: mainReason(score),
                }))}
                onOpen={(id) =>
                    setDetail(scores.find((s) => s.id === id) ?? null)
                }
                onRun={runAssessment}
                onViewRun={viewRun}
                onDeleteRun={deleteRun}
                emptyText="Run an assessment to see whose appraisals support a promotion. It reads completed appraisals and changes nothing on anyone’s record."
                reminder="These results help make sure nobody ready is overlooked. They only read appraisals, and the decision is always yours."
                footer={
                    run && (
                        <UnassessedList
                            unassessed={run.unassessed}
                            noun="assessed"
                        />
                    )
                }
            />

            {run && (
                <EmployeeDetailDialog
                    score={detail}
                    run={run}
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

PromotionReadiness.layout = {
    breadcrumbs: [
        { title: 'Analytics', href: '/analytics/promotion-readiness' },
        {
            title: 'Promotion Readiness',
            href: '/analytics/promotion-readiness',
        },
    ],
};
