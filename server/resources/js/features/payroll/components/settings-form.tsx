import { useForm } from '@inertiajs/react';
import { Plus, RotateCcw, Trash2 } from 'lucide-react';
import type { ReactNode } from 'react';
import { FormField } from '@/components/form-field';
import { FormSelect } from '@/components/form-select';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { cn } from '@/lib/utils';
import { calendarDate, money } from '../constants';
import { payrollRoutes } from '../routes';
import type { PayrollSettings, SettingsPageProps } from '../types';

const FREQUENCIES: {
    value: PayrollSettings['frequency'];
    label: string;
    hint: string;
}[] = [
    { value: 'semi_monthly', label: 'Twice a month', hint: '24 runs a year' },
    { value: 'monthly', label: 'Monthly', hint: '12 runs a year' },
    { value: 'weekly', label: 'Weekly', hint: '52 runs a year' },
];

const WEEKDAYS = [
    'Monday',
    'Tuesday',
    'Wednesday',
    'Thursday',
    'Friday',
    'Saturday',
    'Sunday',
];

const DAYS_PER_YEAR = [
    { value: '261', label: '261, five days a week' },
    { value: '262', label: '262, five days a week, leap year' },
    { value: '313', label: '313, six days a week' },
    { value: '314', label: '314, six days a week, leap year' },
    { value: '365', label: '365, every day (paid rest days)' },
];

const PREMIUMS: { key: string; label: string; hint: string }[] = [
    { key: 'overtime', label: 'Overtime, ordinary day', hint: 'Art. 87: 125%' },
    {
        key: 'overtime_special',
        label: 'Overtime, on a rest day or holiday',
        hint: 'Plus 30% of that day’s rate',
    },
    { key: 'rest_day', label: 'Work on a rest day', hint: 'Art. 93: 130%' },
    { key: 'special_day', label: 'Work on a special day', hint: '130%' },
    {
        key: 'special_rest_day',
        label: 'Special day that is a rest day',
        hint: '150%',
    },
    {
        key: 'regular_holiday',
        label: 'Work on a regular holiday',
        hint: 'Art. 94: 200%',
    },
    {
        key: 'regular_holiday_rest_day',
        label: 'Regular holiday that is a rest day',
        hint: '260%',
    },
    {
        key: 'night_differential',
        label: 'Night differential',
        hint: 'Art. 86: 10% more, 10 pm to 6 am',
    },
];

type StatField = { key: string; label: string; percent?: boolean };

const STATUTORY: {
    key: 'sss' | 'philhealth' | 'pagibig';
    label: string;
    fields: StatField[];
}[] = [
    {
        key: 'sss',
        label: 'SSS',
        fields: [
            { key: 'employee_rate', label: 'Employee rate', percent: true },
            { key: 'employer_rate', label: 'Employer rate', percent: true },
            { key: 'min_credit', label: 'Lowest salary credit' },
            { key: 'max_credit', label: 'Highest salary credit' },
            { key: 'credit_step', label: 'Credit step' },
            { key: 'mpf_above', label: 'MPF on credit above' },
            { key: 'ec_low', label: 'EC, lower' },
            { key: 'ec_high', label: 'EC, higher' },
            { key: 'ec_high_from', label: 'Higher EC from credit' },
        ],
    },
    {
        key: 'philhealth',
        label: 'PhilHealth',
        fields: [
            {
                key: 'rate',
                label: 'Premium rate, shared equally',
                percent: true,
            },
            { key: 'floor', label: 'Salary floor' },
            { key: 'ceiling', label: 'Salary ceiling' },
        ],
    },
    {
        key: 'pagibig',
        label: 'Pag-IBIG',
        fields: [
            { key: 'employee_rate', label: 'Employee rate', percent: true },
            {
                key: 'employee_rate_low',
                label: 'Employee rate, low earners',
                percent: true,
            },
            { key: 'low_up_to', label: 'Low earners up to' },
            { key: 'employer_rate', label: 'Employer rate', percent: true },
            { key: 'max_compensation', label: 'Compensation ceiling' },
        ],
    },
];

/** A fraction shown as a percentage, without floating-point dust. */
const pct = (fraction: number) =>
    Number.parseFloat((fraction * 100).toFixed(4));
const fraction = (value: string) => (value === '' ? 0 : Number(value) / 100);

/**
 * Company Setup → Payroll Settings (ADR 0118): when people are paid, how a
 * day's and an hour's pay are worked out, the premiums, the contribution tables
 * and the tax table. Each run keeps the settings it was worked out with, so a
 * change here applies from the next run generated or recomputed.
 */
export function SettingsForm({
    settings,
    defaults,
    current_period,
    leave_types,
    can,
}: Pick<
    SettingsPageProps,
    'settings' | 'defaults' | 'current_period' | 'leave_types' | 'can'
>) {
    const form = useForm<PayrollSettings>(settings);
    const { data, setData, errors } = form;
    const readOnly = !can.manage;
    const err = errors as Record<string, string | undefined>;

    const submit = (event: React.FormEvent) => {
        event.preventDefault();
        form.put(payrollRoutes.settings, {
            preserveScroll: true,
            onSuccess: () => form.setDefaults(),
        });
    };

    const example = 30000;
    const daily = (example * 12) / (data.days_per_year || 261);

    return (
        <form onSubmit={submit} className="space-y-4">
            <fieldset disabled={readOnly} className="space-y-4">
                <Card
                    title="Pay schedule"
                    description="How often people are paid, where each period ends, and when pay goes out."
                >
                    <div
                        role="radiogroup"
                        aria-label="How often"
                        className="grid gap-2 sm:grid-cols-3"
                    >
                        {FREQUENCIES.map((f) => (
                            <button
                                key={f.value}
                                type="button"
                                role="radio"
                                aria-checked={data.frequency === f.value}
                                onClick={() => setData('frequency', f.value)}
                                className={cn(
                                    'rounded-lg border px-3 py-2 text-left transition-colors disabled:cursor-not-allowed',
                                    data.frequency === f.value
                                        ? 'border-[#0ABFBF] bg-[#0ABFBF]/[0.06]'
                                        : 'border-border hover:bg-muted/50',
                                )}
                            >
                                <span className="block text-sm font-medium">
                                    {f.label}
                                </span>
                                <span className="block text-xs text-muted-foreground">
                                    {f.hint}
                                </span>
                            </button>
                        ))}
                    </div>

                    <div className="grid gap-4 sm:grid-cols-3">
                        {data.frequency === 'semi_monthly' && (
                            <FormField
                                label="First period ends on day"
                                error={errors.first_cutoff_day}
                                hint="The second runs to the month’s end."
                            >
                                <Input
                                    type="number"
                                    min={1}
                                    max={27}
                                    value={data.first_cutoff_day}
                                    onChange={(e) =>
                                        setData(
                                            'first_cutoff_day',
                                            Number(e.target.value),
                                        )
                                    }
                                />
                            </FormField>
                        )}
                        {data.frequency === 'weekly' && (
                            <FormField
                                label="The week ends on"
                                error={errors.week_ends_on}
                            >
                                <FormSelect
                                    value={String(data.week_ends_on)}
                                    onChange={(v) =>
                                        setData('week_ends_on', Number(v))
                                    }
                                    options={WEEKDAYS.map((d, i) => ({
                                        value: String(i + 1),
                                        label: d,
                                    }))}
                                />
                            </FormField>
                        )}
                        <FormField
                            label="Paid this many days after"
                            error={errors.pay_day_lag}
                            hint="0 pays on the period’s last day."
                        >
                            <Input
                                type="number"
                                min={0}
                                max={31}
                                value={data.pay_day_lag}
                                onChange={(e) =>
                                    setData(
                                        'pay_day_lag',
                                        Number(e.target.value),
                                    )
                                }
                            />
                        </FormField>
                        <FormField
                            label="SSS, PhilHealth, Pag-IBIG"
                            error={errors.contribution_timing}
                        >
                            <FormSelect
                                value={data.contribution_timing}
                                onChange={(v) =>
                                    setData(
                                        'contribution_timing',
                                        v as PayrollSettings['contribution_timing'],
                                    )
                                }
                                options={[
                                    {
                                        value: 'split',
                                        label: 'Split across the month’s runs',
                                    },
                                    {
                                        value: 'last',
                                        label: 'All on the month’s last run',
                                    },
                                ]}
                                disabled={
                                    readOnly || data.frequency === 'monthly'
                                }
                            />
                        </FormField>
                    </div>
                    <p className="text-sm text-muted-foreground">
                        With the settings saved, this period runs{' '}
                        {calendarDate(current_period.start)} to{' '}
                        {calendarDate(current_period.end)} and is paid{' '}
                        {calendarDate(current_period.pay_date)}.
                    </p>
                </Card>

                <Card
                    title="A day’s and an hour’s pay"
                    description="How a monthly rate becomes a daily and an hourly one, for absences, lateness, overtime and premiums."
                >
                    <div className="grid gap-4 sm:grid-cols-2">
                        <FormField
                            label="Working days a year"
                            error={errors.days_per_year}
                        >
                            <FormSelect
                                value={String(data.days_per_year)}
                                onChange={(v) =>
                                    setData('days_per_year', Number(v))
                                }
                                options={
                                    DAYS_PER_YEAR.some(
                                        (d) =>
                                            d.value ===
                                            String(data.days_per_year),
                                    )
                                        ? DAYS_PER_YEAR
                                        : [
                                              {
                                                  value: String(
                                                      data.days_per_year,
                                                  ),
                                                  label: String(
                                                      data.days_per_year,
                                                  ),
                                              },
                                              ...DAYS_PER_YEAR,
                                          ]
                                }
                            />
                        </FormField>
                        <FormField
                            label="Hours a day"
                            error={errors.hours_per_day}
                        >
                            <Input
                                type="number"
                                min={1}
                                max={24}
                                step="0.5"
                                value={data.hours_per_day}
                                onChange={(e) =>
                                    setData(
                                        'hours_per_day',
                                        Number(e.target.value),
                                    )
                                }
                            />
                        </FormField>
                    </div>
                    <p className="text-sm text-muted-foreground">
                        A {money(example)} monthly rate is {money(daily)} a day
                        and {money(daily / (data.hours_per_day || 8))} an hour.
                    </p>
                </Card>

                <Card
                    title="Premiums"
                    description="As a percentage of the hourly rate, by the Labor Code. Raise any your company pays above the minimum."
                >
                    <div className="grid gap-x-6 gap-y-4 sm:grid-cols-2">
                        {PREMIUMS.map((p) => (
                            <FormField
                                key={p.key}
                                label={p.label}
                                hint={p.hint}
                                error={err[`premiums.${p.key}`]}
                            >
                                <PercentInput
                                    value={data.premiums[p.key] ?? 0}
                                    onChange={(v) =>
                                        setData('premiums', {
                                            ...data.premiums,
                                            [p.key]: v,
                                        })
                                    }
                                />
                            </FormField>
                        ))}
                    </div>
                </Card>

                <Card
                    title="Contributions"
                    description="The 2025 tables. Change them when SSS, PhilHealth or Pag-IBIG publish new ones."
                >
                    <div className="space-y-5">
                        {STATUTORY.map((agency) => (
                            <div key={agency.key}>
                                <h3 className="mb-2 text-sm font-semibold">
                                    {agency.label}
                                </h3>
                                <div className="grid gap-3 sm:grid-cols-3">
                                    {agency.fields.map((field) => {
                                        const value =
                                            data.statutory[agency.key]?.[
                                                field.key
                                            ] ?? 0;
                                        const set = (v: number) =>
                                            setData('statutory', {
                                                ...data.statutory,
                                                [agency.key]: {
                                                    ...data.statutory[
                                                        agency.key
                                                    ],
                                                    [field.key]: v,
                                                },
                                            });

                                        return (
                                            <FormField
                                                key={field.key}
                                                label={field.label}
                                                error={
                                                    err[
                                                        `statutory.${agency.key}.${field.key}`
                                                    ]
                                                }
                                            >
                                                {field.percent ? (
                                                    <PercentInput
                                                        value={value}
                                                        onChange={set}
                                                    />
                                                ) : (
                                                    <Input
                                                        type="number"
                                                        min={0}
                                                        step="0.01"
                                                        value={value}
                                                        onChange={(e) =>
                                                            set(
                                                                Number(
                                                                    e.target
                                                                        .value,
                                                                ),
                                                            )
                                                        }
                                                    />
                                                )}
                                            </FormField>
                                        );
                                    })}
                                </div>
                            </div>
                        ))}
                    </div>
                </Card>

                <Card
                    title="Withholding tax"
                    description="The yearly table (TRAIN, from 2023). Tax on a year’s taxable pay is the base plus the rate on what is over the bracket; each run withholds its share."
                >
                    <div className="overflow-x-auto">
                        <table className="w-full text-sm">
                            <thead>
                                <tr className="text-left text-xs text-muted-foreground">
                                    <th className="pb-2 font-medium">
                                        Taxable pay over
                                    </th>
                                    <th className="pb-2 font-medium">
                                        Base tax
                                    </th>
                                    <th className="pb-2 font-medium">
                                        Rate on the excess
                                    </th>
                                    <th className="w-10" />
                                </tr>
                            </thead>
                            <tbody>
                                {data.tax_table.map((row, i) => {
                                    const set = (
                                        key: 'over' | 'base' | 'rate',
                                        v: number,
                                    ) =>
                                        setData(
                                            'tax_table',
                                            data.tax_table.map((r, j) =>
                                                j === i
                                                    ? { ...r, [key]: v }
                                                    : r,
                                            ),
                                        );

                                    return (
                                        <tr key={i}>
                                            <td className="py-1 pr-3">
                                                <Input
                                                    type="number"
                                                    min={0}
                                                    aria-label={`Bracket ${i + 1}, over`}
                                                    value={row.over}
                                                    onChange={(e) =>
                                                        set(
                                                            'over',
                                                            Number(
                                                                e.target.value,
                                                            ),
                                                        )
                                                    }
                                                />
                                            </td>
                                            <td className="py-1 pr-3">
                                                <Input
                                                    type="number"
                                                    min={0}
                                                    aria-label={`Bracket ${i + 1}, base`}
                                                    value={row.base}
                                                    onChange={(e) =>
                                                        set(
                                                            'base',
                                                            Number(
                                                                e.target.value,
                                                            ),
                                                        )
                                                    }
                                                />
                                            </td>
                                            <td className="py-1 pr-3">
                                                <PercentInput
                                                    aria-label={`Bracket ${i + 1}, rate`}
                                                    value={row.rate}
                                                    onChange={(v) =>
                                                        set('rate', v)
                                                    }
                                                />
                                            </td>
                                            <td className="py-1">
                                                {data.tax_table.length > 1 &&
                                                    !readOnly && (
                                                        <button
                                                            type="button"
                                                            onClick={() =>
                                                                setData(
                                                                    'tax_table',
                                                                    data.tax_table.filter(
                                                                        (
                                                                            _,
                                                                            j,
                                                                        ) =>
                                                                            j !==
                                                                            i,
                                                                    ),
                                                                )
                                                            }
                                                            aria-label={`Remove bracket ${i + 1}`}
                                                            className="rounded p-1.5 text-muted-foreground hover:bg-muted hover:text-foreground"
                                                        >
                                                            <Trash2 className="size-4" />
                                                        </button>
                                                    )}
                                            </td>
                                        </tr>
                                    );
                                })}
                            </tbody>
                        </table>
                    </div>
                    <InputError message={errors.tax_table} />
                    {!readOnly && data.tax_table.length < 12 && (
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            onClick={() => {
                                const last =
                                    data.tax_table[data.tax_table.length - 1];

                                setData('tax_table', [
                                    ...data.tax_table,
                                    {
                                        over: (last?.over ?? 0) + 1,
                                        base: 0,
                                        rate: 0,
                                    },
                                ]);
                            }}
                        >
                            <Plus className="size-4" />
                            Add a bracket
                        </Button>
                    )}
                </Card>

                <Card
                    title="13th month and final pay"
                    description="What is tax-free, and the leave paid out in cash when someone leaves."
                >
                    <FormField
                        label="13th month and other benefits, tax-free up to"
                        error={errors.thirteenth_month_exempt}
                        hint="₱90,000 a year since 2018 (RA 10963)."
                        className="max-w-xs"
                    >
                        <Input
                            type="number"
                            min={0}
                            step="1000"
                            value={data.thirteenth_month_exempt}
                            onChange={(e) =>
                                setData(
                                    'thirteenth_month_exempt',
                                    Number(e.target.value),
                                )
                            }
                        />
                    </FormField>
                    <FormField
                        label="Leave converted to cash at final pay"
                        group
                        error={errors.convertible_leave}
                        hint="Service incentive leave must be (Labor Code Art. 95); the rest is company policy."
                    >
                        {leave_types.length === 0 ? (
                            <p className="text-sm text-muted-foreground">
                                No paid leave types with a code yet.
                            </p>
                        ) : (
                            <div className="grid gap-2 sm:grid-cols-2">
                                {leave_types.map((type) => {
                                    const on = data.convertible_leave.includes(
                                        type.code,
                                    );

                                    return (
                                        <label
                                            key={type.code}
                                            className="flex cursor-pointer items-center gap-2.5 rounded-lg border border-border px-3 py-2 text-sm"
                                        >
                                            <Checkbox
                                                checked={on}
                                                onCheckedChange={(v) =>
                                                    setData(
                                                        'convertible_leave',
                                                        v === true
                                                            ? [
                                                                  ...data.convertible_leave,
                                                                  type.code,
                                                              ]
                                                            : data.convertible_leave.filter(
                                                                  (c) =>
                                                                      c !==
                                                                      type.code,
                                                              ),
                                                    )
                                                }
                                            />
                                            <span className="flex-1">
                                                {type.name}
                                            </span>
                                            <span className="text-xs text-muted-foreground">
                                                {type.code}
                                            </span>
                                        </label>
                                    );
                                })}
                            </div>
                        )}
                    </FormField>
                </Card>
            </fieldset>

            {can.manage && (
                <div className="sticky bottom-0 z-10 -mx-4 flex flex-wrap items-center justify-between gap-3 border-t border-border bg-background/95 px-4 py-3 backdrop-blur md:-mx-6 md:px-6">
                    <p className="text-sm text-muted-foreground">
                        {form.isDirty
                            ? 'Unsaved changes. They apply to runs generated or recomputed after saving.'
                            : 'Runs keep the settings they were worked out with.'}
                    </p>
                    <div className="flex gap-2">
                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            onClick={() => form.setData(defaults)}
                        >
                            <RotateCcw className="size-4" />
                            Use the standard rates
                        </Button>
                        <Button
                            type="submit"
                            size="sm"
                            disabled={form.processing || !form.isDirty}
                        >
                            {form.processing && <Spinner />}
                            Save settings
                        </Button>
                    </div>
                </div>
            )}
        </form>
    );
}

function Card({
    title,
    description,
    children,
}: {
    title: string;
    description: string;
    children: ReactNode;
}) {
    return (
        <section className="rounded-xl border border-sidebar-border/70 bg-card dark:border-sidebar-border">
            <div className="border-b border-border px-4 py-3 sm:px-5">
                <h2 className="text-sm font-semibold">{title}</h2>
                <p className="text-sm text-muted-foreground">{description}</p>
            </div>
            <div className="space-y-4 px-4 py-4 sm:px-5">{children}</div>
        </section>
    );
}

function PercentInput({
    value,
    onChange,
    ...props
}: {
    value: number;
    onChange: (fraction: number) => void;
    'aria-label'?: string;
    id?: string;
    'aria-describedby'?: string;
    'aria-invalid'?: boolean;
}) {
    return (
        <div className="relative">
            <Input
                {...props}
                type="number"
                min={0}
                step="0.01"
                value={pct(value)}
                onChange={(e) => onChange(fraction(e.target.value))}
                className="pr-8"
            />
            <span className="pointer-events-none absolute top-1/2 right-3 -translate-y-1/2 text-sm text-muted-foreground">
                %
            </span>
        </div>
    );
}
