import { Mail, MailX, PenLine, RotateCcw } from 'lucide-react';
import { useId, useRef, useState } from 'react';
import InputError from '@/components/input-error';
import { Switch } from '@/components/ui/switch';
import { cn } from '@/lib/utils';
import { EMAIL_MOMENT_LABELS } from '../constants';
import type { CandidateEmailMoment, CandidateEmailSettings } from '../types';

type Props = {
    /** "Stage 3" — names the controls for assistive tech. */
    position: string;
    moment: CandidateEmailMoment;
    notify: boolean;
    message: string;
    settings: CandidateEmailSettings;
    error?: string;
    onChange: (patch: {
        notify_applicant?: boolean;
        applicant_message?: string;
    }) => void;
};

/**
 * One stage's email to candidates (ADR 0109): whether reaching it sends one,
 * and — on request — the stage's own words in place of the standard ones,
 * which show as the placeholder so HR always sees what will go out.
 */
export function StageEmailSettings({
    position,
    moment,
    notify,
    message,
    settings,
    error,
    onChange,
}: Props) {
    const custom = message.trim() !== '';
    const [editing, setEditing] = useState(custom || Boolean(error));
    const textareaId = useId();
    const textarea = useRef<HTMLTextAreaElement>(null);

    /** Put a placeholder where the cursor is, or at the end. */
    const insert = (token: string) => {
        const field = textarea.current;
        const start = field?.selectionStart ?? message.length;
        const end = field?.selectionEnd ?? message.length;
        const next = message.slice(0, start) + token + message.slice(end);

        onChange({ applicant_message: next.slice(0, settings.max) });

        requestAnimationFrame(() => {
            field?.focus();
            field?.setSelectionRange(
                start + token.length,
                start + token.length,
            );
        });
    };

    return (
        <div className="space-y-2 border-t border-dashed border-border pt-2">
            <div className="flex flex-wrap items-center gap-x-3 gap-y-1.5">
                <Switch
                    checked={notify}
                    onCheckedChange={(value) =>
                        onChange({ notify_applicant: value })
                    }
                    aria-label={`${position}: email the candidate`}
                />
                <span
                    className={cn(
                        'inline-flex items-center gap-1.5 text-xs',
                        notify ? 'text-foreground' : 'text-muted-foreground',
                    )}
                >
                    {notify ? (
                        <Mail className="size-3.5 text-[#0ABFBF]" />
                    ) : (
                        <MailX className="size-3.5" />
                    )}
                    {notify
                        ? `Emails the candidate · ${EMAIL_MOMENT_LABELS[moment]}`
                        : 'No email to the candidate'}
                </span>

                {notify && (
                    <button
                        type="button"
                        onClick={() => setEditing((open) => !open)}
                        aria-expanded={editing}
                        aria-controls={textareaId}
                        className="ml-auto inline-flex items-center gap-1 rounded-sm text-xs font-medium text-[#0ABFBF] hover:underline focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                    >
                        <PenLine className="size-3" />
                        {editing
                            ? 'Hide message'
                            : custom
                              ? 'Edit message'
                              : 'Write your own'}
                    </button>
                )}
                {notify && custom && !editing && (
                    <span className="rounded-full bg-[#0ABFBF]/10 px-1.5 py-0.5 text-[10px] font-medium text-[#0ABFBF]">
                        Own wording
                    </span>
                )}
            </div>

            {notify && editing && (
                <div className="space-y-1.5">
                    <textarea
                        id={textareaId}
                        ref={textarea}
                        value={message}
                        onChange={(e) =>
                            onChange({ applicant_message: e.target.value })
                        }
                        rows={4}
                        maxLength={settings.max}
                        placeholder={settings.defaults[moment]}
                        aria-label={`${position}: message to the candidate`}
                        aria-invalid={error ? true : undefined}
                        className="flex w-full resize-y rounded-md border border-input bg-background px-3 py-2 text-sm shadow-xs outline-none placeholder:text-muted-foreground/80 focus-visible:border-ring focus-visible:ring-2 focus-visible:ring-ring/30 aria-invalid:border-destructive"
                    />
                    <InputError message={error} role="alert" />

                    <div className="flex flex-wrap items-center gap-1.5 text-[11px] text-muted-foreground">
                        <span>Insert:</span>
                        {settings.placeholders.map((token) => (
                            <button
                                key={token}
                                type="button"
                                onClick={() => insert(token)}
                                className="rounded-md border border-border bg-background px-1.5 py-0.5 font-mono text-[10.5px] text-foreground hover:border-[#0ABFBF]/50 hover:bg-[#0ABFBF]/5 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                            >
                                {token}
                            </button>
                        ))}
                        <span className="ml-auto tabular-nums">
                            {message.length}/{settings.max}
                        </span>
                    </div>

                    <p className="flex flex-wrap items-center gap-x-2 text-[11px] text-muted-foreground">
                        {custom
                            ? 'Your words replace the standard message. A blank line starts a new paragraph.'
                            : 'Left blank, the standard message shown above is sent.'}
                        {custom && (
                            <button
                                type="button"
                                onClick={() =>
                                    onChange({ applicant_message: '' })
                                }
                                className="inline-flex items-center gap-1 font-medium text-foreground hover:underline"
                            >
                                <RotateCcw className="size-3" />
                                Use the standard message
                            </button>
                        )}
                    </p>
                </div>
            )}
        </div>
    );
}
