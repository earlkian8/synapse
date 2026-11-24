import { CircleAlert } from 'lucide-react';

/**
 * Says the one thing an HR user needs to know about the prediction service: that it
 * is briefly unavailable and why the Run button is disabled. Nothing is rendered
 * while it is working — a healthy service is not news, and the model behind it is an
 * implementation detail nobody using these screens is meant to reason about.
 */
export function ServiceBanner({
    connected,
    noun,
}: {
    connected: boolean;
    /** What a run gives: "assessment" or "forecast". */
    noun: string;
}) {
    if (connected) {
        return null;
    }

    return (
        <div className="flex items-start gap-2.5 rounded-xl border border-amber-500/30 bg-amber-500/10 px-4 py-3 text-sm">
            <CircleAlert className="mt-0.5 size-4 shrink-0 text-amber-600 dark:text-amber-400" />
            <div className="flex flex-col gap-0.5">
                <p className="font-medium text-amber-800 dark:text-amber-300">
                    A new {noun} can’t be run right now
                </p>
                <p className="text-amber-800/80 dark:text-amber-300/80">
                    Earlier results are still shown. Try again shortly, or
                    contact your system administrator if this continues.
                </p>
            </div>
        </div>
    );
}
