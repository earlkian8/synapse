import { Head, router, usePage } from '@inertiajs/react';
import {
    DoorOpen,
    Eye,
    Gauge,
    MessageSquareHeart,
    ShieldCheck,
    Sparkles,
    Users,
} from 'lucide-react';
import { useState } from 'react';
import { PageBody, PageHeader, StatTiles } from '@/components/data-table';
import type { StatTile } from '@/components/data-table/stat-tiles';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Switch } from '@/components/ui/switch';
import { CheckInsNav } from '@/features/check-ins/components/check-ins-nav';
import { DepartmentResults } from '@/features/check-ins/components/department-results';
import {
    MeasureTrend,
    MoodTrend,
} from '@/features/check-ins/components/mood-charts';
import { MoodFace } from '@/features/check-ins/components/mood-face';
import {
    formatMean,
    formatShare,
    rhythmWord,
} from '@/features/check-ins/constants';
import { checkInRoutes } from '@/features/check-ins/routes';
import type { ResultsPageProps, Rhythm } from '@/features/check-ins/types';
import { BreakdownSection } from '@/features/prediction-insights/components/breakdown-dialog';

/** The trend's span in words, by window. */
const TREND_TITLES: Record<Rhythm, string> = {
    daily: 'Mood over the last two weeks',
    weekly: 'Mood over the last 12 weeks',
    fortnightly: 'Mood over the last six months',
    monthly: 'Mood over the year',
    quarterly: 'Mood over the last two years',
};

/**
 * Team results (ADR 0102): how a window — a day, a week, a month or a quarter, as
 * the company's rhythm allows (ADR 0120) — felt across the company and in each
 * department, and the company over the windows before it: mood, job satisfaction,
 * engagement and how many often think about leaving. Each person counts once in a
 * window, and only groups of five or more people are shown; nothing here can be
 * traced to one person. HR with `check-ins.manage` sets how often the company checks
 * in, and turns check-ins and the quarterly questions on or off.
 */
export default function CheckInResultsPage() {
    const {
        results,
        trend,
        window: shownWindow,
        windows,
        periods,
        min_group,
        enabled,
        pulse_enabled,
        rhythm,
        rhythms,
        can,
    } = usePage<ResultsPageProps>().props;
    const company = results.company;
    const fullShown = company.full_shown === true;
    const [saving, setSaving] = useState(false);
    const unit = rhythmWord(shownWindow);

    const tiles: StatTile[] = [
        {
            key: 'answered',
            label: 'Answered',
            value: company.answers,
            hint: `of ${company.people} · ${company.people > 0 ? Math.round((company.answers / company.people) * 100) : 0}%`,
            icon: Users,
            accent: 'slate',
        },
        {
            key: 'mood',
            label: 'Mood',
            value: company.shown ? (
                <span className="inline-flex items-center gap-2">
                    <MoodFace mood={company.mood ?? null} size={22} />
                    {formatMean(company.mood)}
                </span>
            ) : (
                '—'
            ),
            hint: company.shown ? 'of 5' : undefined,
            icon: MessageSquareHeart,
            accent: 'indigo',
        },
        {
            key: 'engagement',
            label: 'Engagement',
            value: fullShown ? formatMean(company.engagement) : '—',
            hint: fullShown ? 'of 6' : undefined,
            icon: Sparkles,
            accent: 'amber',
        },
        {
            key: 'leaving',
            label: 'Leaving',
            value: fullShown ? formatShare(company.leave_share) : '—',
            hint: fullShown ? 'often' : undefined,
            icon: DoorOpen,
            accent: 'rose',
        },
    ];

    // Each control saves its own setting; the quarterly questions ride on the
    // check-in, so they wait while it is off (ADR 0115).
    const save = (
        setting:
            'check_ins_enabled' | 'check_in_pulse_enabled' | 'check_in_rhythm',
        value: boolean | Rhythm,
    ) => {
        setSaving(true);
        router.post(
            checkInRoutes.settings,
            { [setting]: value },
            { preserveScroll: true, onFinish: () => setSaving(false) },
        );
    };

    const open = (nextWindow: string, period?: string) =>
        router.get(
            checkInRoutes.results(nextWindow, period),
            {},
            { preserveScroll: true },
        );

    return (
        <>
            <Head title="Check-in results" />
            <PageBody>
                <PageHeader
                    title="Check-in results"
                    description={`How ${results.period_label} felt. Each person counts once, and only groups of ${min_group} or more people are shown.`}
                    actions={<CheckInsNav current="results" />}
                />

                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div className="flex flex-wrap items-center gap-2">
                        {windows.length > 1 && (
                            <Select value={shownWindow} onValueChange={open}>
                                <SelectTrigger
                                    className="w-32"
                                    aria-label="Read results by"
                                >
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    {windows.map((w) => (
                                        <SelectItem
                                            key={w.value}
                                            value={w.value}
                                        >
                                            By {w.label.toLowerCase()}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        )}
                        <Select
                            value={results.period}
                            onValueChange={(period) =>
                                open(shownWindow, period)
                            }
                        >
                            <SelectTrigger
                                className="w-60"
                                aria-label={`Which ${unit}`}
                            >
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                {periods.map((p) => (
                                    <SelectItem key={p.value} value={p.value}>
                                        {p.label}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </div>

                    {can.manage ? (
                        <div className="flex flex-wrap items-center gap-x-5 gap-y-2">
                            <div className="flex items-center gap-2.5">
                                <Label
                                    htmlFor="check-in-rhythm"
                                    className="text-sm"
                                >
                                    Check in
                                </Label>
                                <Select
                                    value={rhythm}
                                    disabled={saving || !enabled}
                                    onValueChange={(next) =>
                                        save('check_in_rhythm', next as Rhythm)
                                    }
                                >
                                    <SelectTrigger
                                        id="check-in-rhythm"
                                        className="w-40"
                                        aria-describedby="check-in-rhythm-hint"
                                    >
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {rhythms.map((r) => (
                                            <SelectItem
                                                key={r.value}
                                                value={r.value}
                                            >
                                                {r.label.toLowerCase()}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                <span
                                    id="check-in-rhythm-hint"
                                    className="sr-only"
                                >
                                    Monthly and quarterly check-ins ask all six
                                    questions. More often, the six come with
                                    each person's first check-in of the month
                                    and the rest ask only the mood. A daily
                                    check-in opens on each person's working
                                    days.
                                </span>
                            </div>
                            <div className="flex items-center gap-2.5">
                                <Switch
                                    id="check-ins-enabled"
                                    checked={enabled}
                                    disabled={saving}
                                    onCheckedChange={(on) =>
                                        save('check_ins_enabled', on)
                                    }
                                />
                                <Label
                                    htmlFor="check-ins-enabled"
                                    className="text-sm"
                                >
                                    Check-ins {enabled ? 'on' : 'off'}
                                </Label>
                            </div>
                            <div className="flex items-center gap-2.5">
                                <Switch
                                    id="check-in-pulse-enabled"
                                    checked={enabled && pulse_enabled}
                                    disabled={saving || !enabled}
                                    onCheckedChange={(on) =>
                                        save('check_in_pulse_enabled', on)
                                    }
                                    aria-describedby="check-in-pulse-hint"
                                />
                                <Label
                                    htmlFor="check-in-pulse-enabled"
                                    className="text-sm"
                                >
                                    Quarterly questions{' '}
                                    {enabled && pulse_enabled ? 'on' : 'off'}
                                </Label>
                                <span
                                    id="check-in-pulse-hint"
                                    className="sr-only"
                                >
                                    Eight questions once a quarter that feed
                                    each person's attrition-risk reading. Asked
                                    only while check-ins are on, with a check-in
                                    that asks all six questions.
                                </span>
                            </div>
                        </div>
                    ) : (
                        <p className="text-sm text-muted-foreground">
                            {enabled
                                ? `People check in ${rhythms.find((r) => r.value === rhythm)?.label.toLowerCase() ?? 'every month'}.`
                                : 'Check-ins are turned off.'}
                        </p>
                    )}
                </div>

                <StatTiles tiles={tiles} />

                {!company.shown && (
                    <p className="flex items-start gap-2 rounded-xl border border-dashed border-border px-4 py-3 text-sm text-muted-foreground">
                        <ShieldCheck
                            className="mt-0.5 size-4 shrink-0"
                            aria-hidden
                        />
                        {company.answers === 0
                            ? `No one has answered for ${results.period_label} yet.`
                            : `${company.answers} ${company.answers === 1 ? 'person has' : 'people have'} answered so far. Results appear at ${min_group}, so no one's answers can be picked out.`}
                    </p>
                )}

                {company.shown && !fullShown && (
                    <p className="flex items-start gap-2 rounded-xl border border-dashed border-border px-4 py-3 text-sm text-muted-foreground">
                        <ShieldCheck
                            className="mt-0.5 size-4 shrink-0"
                            aria-hidden
                        />
                        {`Satisfaction, engagement and thoughts of leaving come from each person's first check-in of the month, and fewer than ${min_group} people gave it in this ${unit}. Read the month to see them.`}
                    </p>
                )}

                <div className="flex flex-col gap-4">
                    <BreakdownSection
                        title={TREND_TITLES[shownWindow]}
                        description={`How everyone's moods split, ${unit} by ${unit}. An outlined ${unit} had fewer than five people.`}
                    >
                        <MoodTrend points={trend} selected={results.period} />
                    </BreakdownSection>

                    <div className="grid gap-3 md:grid-cols-3">
                        <MeasureTrend
                            title="Job satisfaction"
                            points={trend}
                            value={(p) => p.satisfaction}
                            domain={[1, 5]}
                            ticks={[1, 3, 5]}
                            format={(v) => v.toFixed(1)}
                        />
                        <MeasureTrend
                            title="Engagement"
                            points={trend}
                            value={(p) => p.engagement}
                            domain={[0, 6]}
                            ticks={[0, 3, 6]}
                            format={(v) => v.toFixed(1)}
                        />
                        <MeasureTrend
                            title="Often think of leaving"
                            points={trend}
                            value={(p) => p.leave_share}
                            domain={[0, 1]}
                            ticks={[0, 0.5, 1]}
                            format={(v) => `${Math.round(v * 100)}%`}
                        />
                    </div>
                </div>

                <BreakdownSection
                    title={`By team, ${results.period_label}`}
                    description="Sorted by name. A team shows once five of its people have answered; smaller ones are pooled, and when even the pool is small the next-smallest team joins it, so a hidden team can't be worked out from the others."
                >
                    <DepartmentResults results={results} minGroup={min_group} />
                </BreakdownSection>

                <section className="grid gap-3 rounded-2xl border border-sidebar-border/70 p-5 text-sm sm:grid-cols-3 dark:border-sidebar-border">
                    <div className="flex items-start gap-3 sm:col-span-3">
                        <Gauge
                            className="mt-0.5 size-4 shrink-0 text-muted-foreground"
                            aria-hidden
                        />
                        <p className="text-muted-foreground">
                            <span className="font-medium text-foreground">
                                What the numbers are.
                            </span>{' '}
                            Mood and satisfaction run 1 to 5. Engagement is the
                            three-item Utrecht Work Engagement Scale, 0 (never)
                            to 6 (every day). "Often think of leaving" is the
                            share answering often or always to "How often have
                            you considered leaving your job?" — one of the
                            strongest published signs that people will. A team's
                            latest shown month also feeds the attrition model
                            your company trains on its own records, never
                            anyone's own answers. In any window each person
                            counts once, their answers averaged, so checking in
                            more often never weighs more.
                        </p>
                    </div>
                    <div className="flex items-start gap-3 sm:col-span-3">
                        <Eye
                            className="mt-0.5 size-4 shrink-0 text-muted-foreground"
                            aria-hidden
                        />
                        <p className="text-muted-foreground">
                            <span className="font-medium text-foreground">
                                The quarterly questions.
                            </span>{' '}
                            {enabled && pulse_enabled
                                ? 'Once a quarter, the check-in also asks eight questions about how the job feels: job security, work–life balance, exhaustion, physical strain, commitment, promotion, the work environment and training.'
                                : 'When turned on, the check-in also asks eight questions once a quarter about how the job feels: job security, work–life balance, exhaustion, physical strain, commitment, promotion, the work environment and training.'}{' '}
                            They are not confidential, and people are told so
                            before answering: each person's answers go into
                            their own attrition-risk reading, which shows the
                            answers that moved it. Every question can be
                            skipped. They are never shown on this page, and
                            never exported.
                        </p>
                    </div>
                </section>
            </PageBody>
        </>
    );
}

CheckInResultsPage.layout = {
    breadcrumbs: [
        { title: 'Check-ins', href: '/check-ins' },
        { title: 'Team results', href: '/check-ins/results' },
    ],
};
