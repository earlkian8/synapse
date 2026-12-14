import { Eye } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { monthName } from '../constants';
import type { PulseKey, PulseOverview } from '../types';

/**
 * This quarter's questions as the person left them (ADR 0115): what they answered,
 * or that they put them off, and whether they can still be changed. They change
 * only with the check-in they were given with, so the one way in is that check-in;
 * once its period has passed the card says when they are asked next. They come
 * only with a check-in that asks all six (ADR 0120).
 */
export function PulseCard({
    pulse,
    asking,
    onOpen,
}: {
    pulse: PulseOverview;
    /** Whether this period's check-in is open on the page right now. */
    asking: boolean;
    /** Opens this period's check-in, where the quarterly questions are. */
    onOpen: () => void;
}) {
    const current = pulse.current;
    const next = monthName(pulse.next_quarter);

    let body: string;
    let action: string | null = null;

    if (current && current.answered > 0) {
        body = `You answered ${current.answered} of ${pulse.questions.length} on ${new Date(current.submitted_at).toLocaleDateString(undefined, { month: 'long', day: 'numeric' })}.`;
        action = pulse.ask ? 'Change them' : null;
    } else if (current) {
        body = `You put them off this quarter. They are asked again in ${next}.`;
        action = pulse.ask ? 'Answer them after all' : null;
    } else if (asking && pulse.ask) {
        body =
            'They come after this check-in’s questions. You can answer them, skip any, or put them off.';
    } else if (pulse.ask) {
        body = 'Not answered yet. They are asked with this check-in.';
        action = 'Answer them';
    } else {
        body =
            'Not answered yet. They come with a check-in that asks all six questions: your first of each month.';
    }

    return (
        <section className="flex flex-col gap-3 rounded-2xl border-2 border-dashed border-foreground/20 p-5">
            <div className="flex flex-col gap-1">
                <h2 className="flex items-center gap-2 text-sm font-semibold">
                    <Eye className="size-4" aria-hidden />
                    {pulse.quarter_label} questions
                </h2>
                <p className="text-sm text-muted-foreground">{body}</p>
            </div>

            {current && current.answered > 0 && (
                <dl className="flex flex-col gap-1.5 text-sm">
                    {pulse.questions.map((q) => {
                        const value = current.answers[q.key];
                        const label =
                            value === null
                                ? null
                                : q.options.find((o) => o.value === value)
                                      ?.label;

                        return (
                            <div
                                key={q.key}
                                className="flex items-baseline justify-between gap-3"
                            >
                                <dt className="min-w-0 truncate text-muted-foreground">
                                    {SHORT[q.key]}
                                </dt>
                                <dd
                                    className={
                                        label
                                            ? 'shrink-0 font-medium'
                                            : 'shrink-0 text-muted-foreground'
                                    }
                                >
                                    {label ?? 'Skipped'}
                                </dd>
                            </div>
                        );
                    })}
                </dl>
            )}

            {current && current.answered > 0 && !pulse.ask && (
                <p className="text-xs text-muted-foreground">
                    Asked again in {next}.
                </p>
            )}

            {action && !asking && (
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    className="self-start"
                    onClick={onOpen}
                >
                    {action}
                </Button>
            )}
        </section>
    );
}

/** Each question in a few words, for the card's narrow column. */
const SHORT: Record<PulseKey, string> = {
    job_security: 'Job security',
    work_life_balance: 'Balancing work and life',
    exhaustion: 'Mental exhaustion',
    physical_stress: 'Physical strain',
    commitment: 'Commitment',
    deserved_promotion: 'The promotion you deserve',
    environment_satisfaction: 'Work environment',
    training_useful: 'Training helped',
};
