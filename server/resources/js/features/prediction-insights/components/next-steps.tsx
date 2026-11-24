import { Link } from '@inertiajs/react';
import { ArrowUpRight } from 'lucide-react';
import type { NextStep } from '../types';

/**
 * What to do, each with the reason on record behind it, so a suggestion can be
 * weighed rather than followed. A conversation lists questions worth asking, in the
 * words they could be asked in; a step another screen can take links to it.
 */
export function NextSteps({ steps }: { steps: NextStep[] }) {
    if (steps.length === 0) {
        return (
            <p className="text-sm text-muted-foreground">
                Nothing needs doing now.
            </p>
        );
    }

    return (
        <ul className="flex flex-col divide-y divide-border rounded-xl border border-sidebar-border/70 dark:border-sidebar-border">
            {steps.map((step) => (
                <li key={step.key} className="flex flex-col gap-1 px-4 py-3">
                    <p className="text-sm font-medium">{step.title}</p>
                    <p className="text-sm leading-relaxed text-muted-foreground">
                        {step.because}
                    </p>
                    {step.prompts && step.prompts.length > 0 && (
                        <div className="mt-1.5 flex flex-col gap-1.5 border-l-2 border-[#0ABFBF]/60 pl-3">
                            <span className="text-xs text-muted-foreground">
                                You could ask
                            </span>
                            {step.prompts.map((prompt) => (
                                <p key={prompt} className="text-sm">
                                    “{prompt}”
                                </p>
                            ))}
                        </div>
                    )}
                    {step.link && (
                        <Link
                            href={step.link.href}
                            className="mt-0.5 inline-flex w-fit items-center gap-0.5 rounded-sm text-sm font-medium text-[#078a8a] hover:underline focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none dark:text-[#0ABFBF]"
                        >
                            {step.link.label}
                            <ArrowUpRight className="size-3.5" />
                        </Link>
                    )}
                </li>
            ))}
        </ul>
    );
}
