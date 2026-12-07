import { Head, usePage } from '@inertiajs/react';
import { TrendingDown } from 'lucide-react';
import { useState } from 'react';
import {
    deleteRun,
    runAssessment,
    viewRun,
} from '@/features/attrition-risk/api';
import { EmployeeDetailDialog } from '@/features/attrition-risk/components/employee-detail-dialog';
import { RISK_GROUPS } from '@/features/attrition-risk/constants';
import { mainReason } from '@/features/attrition-risk/explain';
import type {
    AttritionRiskPageProps,
    RiskScore,
} from '@/features/attrition-risk/types';
import { PredictionPage } from '@/features/prediction-insights/components/prediction-page';
import {
    forgetPersonInUrl,
    personFromUrl,
} from '@/features/prediction-insights/lib';

export default function AttritionRisk() {
    const { run, runs, service, can, graduation } =
        usePage<AttritionRiskPageProps>().props;
    // A link from another predictive screen can open one person (ADR 0099).
    const [detail, setDetail] = useState<RiskScore | null>(() =>
        personFromUrl(run?.scores),
    );
    const scores = run?.scores ?? [];

    return (
        <>
            <Head title="Attrition Risk" />

            <PredictionPage
                title="Attrition Risk"
                icon={TrendingDown}
                description="Who may be thinking of leaving, and why, so you can talk with them early."
                noun="assessment"
                done="assessed"
                reportHref="/reports?report=attrition-risk"
                helpHref="/help/analytics/attrition-risk"
                run={run}
                runs={runs}
                connected={service.connected}
                canManage={can.manage}
                graduation={graduation}
                groups={RISK_GROUPS}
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
                emptyText="Run an assessment to see who may be thinking of leaving. It reads everyone’s time here, their training and their answers to the quarterly check-in questions, and changes nothing on their records."
                reminder="These results tell you who to talk to first. They are never a reason to discipline anyone or hold them back, and the decision is always yours."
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

AttritionRisk.layout = {
    breadcrumbs: [
        { title: 'Analytics', href: '/analytics/attrition' },
        {
            title: 'Attrition Risk',
            href: '/analytics/attrition',
        },
    ],
};
