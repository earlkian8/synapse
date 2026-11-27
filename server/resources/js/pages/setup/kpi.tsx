import { Head, usePage } from '@inertiajs/react';
import { ClipboardCheck } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { SetupGuideModal } from '@/features/kpi-config/components/guided-setup/setup-guide-modal';
import { KpiManager } from '@/features/kpi-config/components/kpi-manager';
import { setupProgress, stepsDone } from '@/features/kpi-config/setup-steps';
import type { GuideStepKey } from '@/features/kpi-config/setup-steps';
import type { KpiSetupPageProps } from '@/features/kpi-config/types';
import { performanceRoutes } from '@/features/performance/routes';

export default function SetupKpi() {
    const props = usePage<KpiSetupPageProps>().props;
    const [guide, setGuide] = useState<{
        open: boolean;
        step?: GuideStepKey;
    }>({ open: false });

    const done = stepsDone(setupProgress(props));
    const openGuide = (step?: GuideStepKey) => setGuide({ open: true, step });

    return (
        <>
            <Head title="Performance framework" />

            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <div className="flex max-w-2xl flex-col gap-1">
                        <h1 className="text-xl font-semibold tracking-tight">
                            Performance framework
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            How this company reviews its people, in four parts:
                            the scales things are rated on, the criteria you
                            measure, the frameworks that put them together, and
                            the cycles appraisals run in.
                        </p>
                    </div>
                    {props.can.manage && (
                        <Button
                            variant={done < 4 ? 'default' : 'outline'}
                            onClick={() => openGuide()}
                        >
                            <ClipboardCheck className="size-4" />
                            {done < 4
                                ? `Guided setup · ${done} of 4 ready`
                                : 'Guided setup'}
                        </Button>
                    )}
                </div>

                <KpiManager {...props} onGuide={openGuide} />
            </div>

            <SetupGuideModal
                open={guide.open}
                onOpenChange={(open) =>
                    setGuide((current) => ({ ...current, open }))
                }
                setup={props}
                initialStep={guide.step}
                launchHref={performanceRoutes.index}
            />
        </>
    );
}

SetupKpi.layout = {
    breadcrumbs: [
        { title: 'Company Setup', href: '/setup/departments' },
        { title: 'Performance framework', href: '/setup/kpi' },
    ],
};
