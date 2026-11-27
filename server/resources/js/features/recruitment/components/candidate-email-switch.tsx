import { Mail, MailX } from 'lucide-react';
import { useId } from 'react';
import { Switch } from '@/components/ui/switch';
import { cn } from '@/lib/utils';
import { useCandidateEmailing } from '../candidate-email';

type Props = {
    firstName: string | null | undefined;
    email: string | null | undefined;
    checked: boolean;
    onChange: (checked: boolean) => void;
};

/**
 * Whether the moves made from the candidate modal email the candidate
 * (ADR 0109). On by default each time a candidate is opened; when the posting
 * has emails off, or there is no address, it says so instead of offering a
 * switch that would do nothing.
 */
export function CandidateEmailSwitch({
    firstName,
    email,
    checked,
    onChange,
}: Props) {
    const { enabled } = useCandidateEmailing();
    const id = useId();

    if (!enabled || !email) {
        return (
            <p className="flex items-center gap-2 rounded-lg border border-dashed border-border px-3 py-2 text-xs text-muted-foreground">
                <MailX className="size-3.5 shrink-0" />
                {!enabled
                    ? 'Candidate emails are off for this posting, so moves are not emailed.'
                    : 'No email address on file, so moves are not emailed.'}
            </p>
        );
    }

    return (
        <div className="flex items-center justify-between gap-3 rounded-lg border border-border px-3 py-2">
            <label
                htmlFor={id}
                className="flex min-w-0 cursor-pointer items-start gap-2"
            >
                <Mail
                    className={cn(
                        'mt-0.5 size-3.5 shrink-0',
                        checked ? 'text-[#0ABFBF]' : 'text-muted-foreground',
                    )}
                />
                <span className="min-w-0">
                    <span className="block text-xs font-medium">
                        Email {firstName || 'the candidate'} as you move them
                    </span>
                    <span className="block truncate text-[11px] text-muted-foreground">
                        {checked
                            ? `To ${email}, at each stage set to email candidates.`
                            : 'Moves, hiring and rejecting from here stay quiet.'}
                    </span>
                </span>
            </label>
            <Switch
                id={id}
                checked={checked}
                onCheckedChange={onChange}
                className="shrink-0"
            />
        </div>
    );
}
