import { Mail, MoveRight, UserRoundCheck, XCircle } from 'lucide-react';
import { useState } from 'react';
import { RowMenuTrigger } from '@/components/data-table';
import {
    DropdownMenu,
    DropdownMenuCheckboxItem,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuSub,
    DropdownMenuSubContent,
    DropdownMenuSubTrigger,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { emailBlocker, useCandidateEmailing } from '../candidate-email';
import type {
    Application,
    PipelineStage,
    RecruitmentPermissions,
} from '../types';

type Props = {
    application: Application;
    /** The posting's open-kind stages, in order. */
    openStages: PipelineStage[];
    can: RecruitmentPermissions;
    onMove: (
        application: Application,
        stageId: number,
        notify?: boolean,
    ) => void;
    onHire: (application: Application) => void;
    onReject: (application: Application) => void;
    align?: 'start' | 'end';
    triggerClassName?: string;
};

/**
 * The Move / Hire / Reject menu for a non-terminal application. Shared by the
 * board card and the pipeline table so both expose the same actions. Callers
 * guard terminal (won/lost) applications — this renders nothing useful for
 * them.
 *
 * "Move to…" marks the stages whose move emails the candidate (ADR 0109) and
 * carries a switch to move them quietly this once; it is back on the next time
 * the menu opens.
 */
export function ApplicationActionsMenu({
    application,
    openStages,
    can,
    onMove,
    onHire,
    onReject,
    align = 'end',
    triggerClassName,
}: Props) {
    const emailing = useCandidateEmailing();
    const [notify, setNotify] = useState(true);
    const canHire = can.hire && application.stage_kind === 'open';

    const targets = openStages.filter((s) => s.id !== application.stage_id);
    const emails = new Set(
        targets
            .filter((s) => emailBlocker(emailing, application, s) === null)
            .map((s) => s.id),
    );

    return (
        <DropdownMenu onOpenChange={(open) => !open && setNotify(true)}>
            <DropdownMenuTrigger asChild>
                <RowMenuTrigger
                    label={`Actions for ${application.applicant?.full_name ?? 'this application'}`}
                    className={triggerClassName}
                />
            </DropdownMenuTrigger>
            <DropdownMenuContent align={align} className="w-48">
                {can.managePipeline && (
                    <DropdownMenuSub>
                        <DropdownMenuSubTrigger>
                            <MoveRight className="size-4" />
                            Move to…
                        </DropdownMenuSubTrigger>
                        <DropdownMenuSubContent className="min-w-52">
                            {targets.map((s) => (
                                <DropdownMenuItem
                                    key={s.id}
                                    onSelect={() =>
                                        onMove(application, s.id, notify)
                                    }
                                >
                                    {s.name}
                                    {emails.has(s.id) && notify && (
                                        <Mail
                                            className="ml-auto size-3.5 text-muted-foreground"
                                            aria-label="Emails the candidate"
                                        />
                                    )}
                                </DropdownMenuItem>
                            ))}
                            {emails.size > 0 && (
                                <>
                                    <DropdownMenuSeparator />
                                    <DropdownMenuCheckboxItem
                                        checked={notify}
                                        onCheckedChange={(value) =>
                                            setNotify(value === true)
                                        }
                                        // Keep the menu open: this is a setting
                                        // for the move picked next.
                                        onSelect={(event) =>
                                            event.preventDefault()
                                        }
                                        className="text-xs"
                                    >
                                        Email the candidate
                                    </DropdownMenuCheckboxItem>
                                </>
                            )}
                        </DropdownMenuSubContent>
                    </DropdownMenuSub>
                )}
                {canHire && (
                    <DropdownMenuItem onSelect={() => onHire(application)}>
                        <UserRoundCheck className="size-4" />
                        Hire
                    </DropdownMenuItem>
                )}
                {can.managePipeline && (
                    <>
                        <DropdownMenuSeparator />
                        <DropdownMenuItem
                            variant="destructive"
                            onSelect={() => onReject(application)}
                        >
                            <XCircle className="size-4" />
                            Reject
                        </DropdownMenuItem>
                    </>
                )}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
