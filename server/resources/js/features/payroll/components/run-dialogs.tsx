import { useForm } from '@inertiajs/react';
import { Ban, UserPlus } from 'lucide-react';
import { FormField } from '@/components/form-field';
import InputError from '@/components/input-error';
import {
    Modal,
    ModalBody,
    ModalContent,
    ModalFooter,
    ModalHeader,
    ModalIcon,
} from '@/components/modal';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { payrollRoutes } from '../routes';
import type { RunDetail, RunPageProps } from '../types';
import { PersonPicker } from './person-picker';

const TEXTAREA =
    'flex w-full resize-y rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs outline-none placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-2 focus-visible:ring-ring/30 aria-invalid:border-destructive aria-invalid:ring-destructive/20';

/** Void a run, with the reason on record. */
export function VoidRunDialog({
    run,
    open,
    onOpenChange,
}: {
    run: RunDetail;
    open: boolean;
    onOpenChange: (open: boolean) => void;
}) {
    const { data, setData, patch, processing, errors, reset } = useForm({
        reason: '',
    });

    const submit = (event: React.FormEvent) => {
        event.preventDefault();

        patch(payrollRoutes.void(run.hashid), {
            preserveScroll: true,
            onSuccess: () => {
                reset();
                onOpenChange(false);
            },
        });
    };

    return (
        <Modal open={open} onOpenChange={onOpenChange}>
            <ModalContent size="md">
                <ModalHeader
                    icon={
                        <ModalIcon>
                            <Ban />
                        </ModalIcon>
                    }
                    title={`Void ${run.reference}?`}
                    description={
                        run.status === 'released'
                            ? 'Its payslips are taken back from employees, loan repayments in it no longer count, and the people in it can be paid again for these dates.'
                            : 'Nothing in it will count, and the people in it can be paid again for these dates.'
                    }
                />
                <form
                    onSubmit={submit}
                    className="flex min-h-0 flex-1 flex-col"
                >
                    <ModalBody>
                        <FormField
                            label="Why it is being voided"
                            required
                            error={errors.reason}
                            hint="Kept on the run and in the activity log. At least 10 characters."
                        >
                            <textarea
                                rows={3}
                                value={data.reason}
                                onChange={(e) =>
                                    setData('reason', e.target.value)
                                }
                                placeholder="Wrong cut-off dates: generated for Nov 1–15 instead of Nov 16–30"
                                className={TEXTAREA}
                                maxLength={500}
                            />
                        </FormField>
                    </ModalBody>
                    <ModalFooter>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => onOpenChange(false)}
                            disabled={processing}
                        >
                            Keep it
                        </Button>
                        <Button
                            type="submit"
                            variant="destructive"
                            disabled={
                                processing || data.reason.trim().length < 10
                            }
                        >
                            {processing && <Spinner />}
                            Void run
                        </Button>
                    </ModalFooter>
                </form>
            </ModalContent>
        </Modal>
    );
}

/** Add people who were left out to a draft run. */
export function AddPeopleDialog({
    run,
    people,
    open,
    onOpenChange,
}: {
    run: RunDetail;
    people: RunPageProps['addable'];
    open: boolean;
    onOpenChange: (open: boolean) => void;
}) {
    const { data, setData, post, processing, errors, reset } = useForm({
        employee_ids: [] as number[],
    });

    const submit = (event: React.FormEvent) => {
        event.preventDefault();

        post(payrollRoutes.addPeople(run.hashid), {
            preserveScroll: true,
            onSuccess: () => {
                reset();
                onOpenChange(false);
            },
        });
    };

    return (
        <Modal open={open} onOpenChange={onOpenChange}>
            <ModalContent size="lg">
                <ModalHeader
                    icon={
                        <ModalIcon>
                            <UserPlus />
                        </ModalIcon>
                    }
                    title="Add people to this run"
                    description="Everyone employed in the period with a salary who is not in the run yet. Their payslips are worked out the same way."
                />
                <form
                    onSubmit={submit}
                    className="flex min-h-0 flex-1 flex-col"
                >
                    <ModalBody className="space-y-2">
                        {people.length === 0 ? (
                            <p className="rounded-lg border border-dashed border-border px-3 py-6 text-center text-sm text-muted-foreground">
                                Everyone who could be paid for this period is
                                already in the run.
                            </p>
                        ) : (
                            <PersonPicker
                                people={people}
                                selected={data.employee_ids}
                                onChange={(ids) => setData('employee_ids', ids)}
                                height="h-80"
                            />
                        )}
                        <InputError message={errors.employee_ids} />
                    </ModalBody>
                    <ModalFooter>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => onOpenChange(false)}
                            disabled={processing}
                        >
                            Cancel
                        </Button>
                        <Button
                            type="submit"
                            disabled={
                                processing || data.employee_ids.length === 0
                            }
                        >
                            {processing && <Spinner />}
                            Add{' '}
                            {data.employee_ids.length > 0 &&
                                `${data.employee_ids.length} `}
                            to run
                        </Button>
                    </ModalFooter>
                </form>
            </ModalContent>
        </Modal>
    );
}
