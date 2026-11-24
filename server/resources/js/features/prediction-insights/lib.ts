/**
 * Shared wording for the predictive screens (Attrition Risk, Promotion Readiness,
 * Performance Forecast — ADRs 0098, 0108). Everything here is worded for someone who
 * has never met a model: a share is "about 3 in 10", a wait is "2 years and 7
 * months", an effect is "big".
 */

/**
 * The two directions a reason can push a result, and how each is drawn. Teal is the
 * favourable side, rose the unfavourable one: a pair checked for colour-blind
 * separation (deuteranopia ΔE 10) in light and dark mode, which the app's
 * emerald/rose tier pair is not. They colour marks only, never text, and every mark
 * also carries an arrow and a word.
 */
export const POLARITY = {
    favourable: {
        fill: 'bg-teal-600',
        ink: 'text-teal-600 dark:text-teal-500',
    },
    unfavourable: {
        fill: 'bg-rose-600 dark:bg-rose-500',
        ink: 'text-rose-600 dark:text-rose-500',
    },
} as const;

/** A signed number of points, e.g. "+14", "−3", "+0.5". */
export function formatPoints(points: number, digits = 0): string {
    const rounded = Number(Math.abs(points).toFixed(digits));

    if (rounded === 0) {
        return '±0';
    }

    return `${points >= 0 ? '+' : '−'}${rounded.toFixed(digits)}`;
}

/** A 0–1 share as a whole percentage, e.g. "53%". */
export function formatShare(share: number): string {
    return `${Math.round(share * 100)}%`;
}

/**
 * A 0–1 share as people picture it: "about 3 in 10". Counting people is read more
 * reliably than a percentage, and it says out loud that the figure is rough.
 */
export function outOfTen(share: number): string {
    if (share < 0.05) {
        return 'fewer than 1 in 20';
    }

    if (share >= 0.95) {
        return 'almost 10 in 10';
    }

    return `about ${Math.round(share * 10)} in 10`;
}

/**
 * Two shares of people worded so they can be compared: both out of ten, or both as
 * percentages when they would round to the same count and the difference be lost.
 * The first is ready for its verb ("about 3 in 10 people", "34% of people").
 */
export function comparedShares(own: number, usual: number): [string, string] {
    return Math.round(own * 10) === Math.round(usual * 10)
        ? [`${formatShare(own)} of people`, formatShare(usual)]
        : [`${outOfTen(own)} people`, outOfTen(usual)];
}

/**
 * Whole people out of ten for shares that sum to one or less: each gets its whole
 * part, and any left to hand out go to the largest remainders, so three shares of a
 * whole always make exactly ten.
 */
export function wholePeople(shares: number[]): number[] {
    const raw = shares.map((s) => Math.max(0, s) * 10);
    const counts = raw.map(Math.floor);
    const total = Math.min(10, Math.round(raw.reduce((a, b) => a + b, 0)));
    const byRemainder = raw
        .map((r, i) => ({ i, rest: r - Math.floor(r) }))
        .sort((a, b) => b.rest - a.rest);
    let left = total - counts.reduce((a, b) => a + b, 0);

    for (const { i } of byRemainder) {
        if (left <= 0) {
            break;
        }

        counts[i] += 1;
        left -= 1;
    }

    return counts;
}

/** "2 years and 7 months", "8 months", "less than a month". */
export function yearsInWords(value: number | string): string {
    const months = Math.max(0, Math.round(Number(value) * 12));
    const y = Math.floor(months / 12);
    const m = months % 12;
    const parts = [
        y > 0 ? `${y} ${y === 1 ? 'year' : 'years'}` : '',
        m > 0 ? `${m} ${m === 1 ? 'month' : 'months'}` : '',
    ].filter(Boolean);

    return parts.length > 0 ? parts.join(' and ') : 'less than a month';
}

/**
 * A score as a whole number — with a decimal when rounding alone would carry it into
 * the next group ("59.6", not "60", for someone below a target that starts at 60).
 */
export function wholeScore(value: number, cuts: number[]): string {
    const rounded = Math.round(value);

    return cuts.some((cut) => value < cut && rounded >= cut)
        ? (Math.floor(value * 10) / 10).toFixed(1)
        : String(rounded);
}

/** "1 day" / "3 days". */
export function count(n: number, one: string, many = `${one}s`): string {
    return `${n.toLocaleString()} ${n === 1 ? one : many}`;
}

/** The same text with a capital first letter. */
export function capitalise(text: string): string {
    return text.charAt(0).toUpperCase() + text.slice(1);
}

/**
 * For a breakdown dialog's `onOpenAutoFocus`: focus the dialog itself rather than its
 * first chart mark, whose tooltip would otherwise open on its own. Tab still walks
 * every mark from there.
 */
export function focusDialogItself(event: Event): void {
    event.preventDefault();
    (event.currentTarget as HTMLElement | null)?.focus();
}

/** A date as the breakdowns write it: "Oct 3" this year, "Oct 3, 2025" before. */
export function shortDate(iso: string | null): string {
    if (!iso) {
        return '—';
    }

    const date = new Date(iso);
    const sameYear = date.getFullYear() === new Date().getFullYear();

    return date.toLocaleDateString(undefined, {
        month: 'short',
        day: 'numeric',
        ...(sameYear ? {} : { year: 'numeric' }),
    });
}

/**
 * The result before today's in a person's history (oldest first), when there is one.
 */
export function previousCheck<H>(history: H[]): H | null {
    return history.length < 2 ? null : history[history.length - 2];
}

/**
 * Where today's group stands against the previous check, as a note — null when there
 * is no earlier check or the group is the same. A move of a few points inside a group
 * is not news: nobody could act on it.
 */
export function levelChange(
    history: { tier: string; at: string | null }[],
    current: string,
    labels: Record<string, string>,
): string | null {
    const before = previousCheck(history);

    return before === null || before.tier === current
        ? null
        : `This has changed. At the check before (${shortDate(before.at)}) it was ${labels[before.tier] ?? before.tier}.`;
}

/**
 * The chance a next rating reaches `threshold`, reading a forecast's range as a
 * normal spread around it (the range holds `coverage` of outcomes). A rough guide
 * that joins two models, so the page calls it "about".
 */
export function chanceOfReaching(
    forecast: number,
    low: number,
    high: number,
    threshold: number,
    coverage = 0.8,
): number {
    // z for the two-sided coverage (0.8 → 1.2816).
    const z = inverseNormal(0.5 + coverage / 2);
    const sd = Math.max(0.5, (high - low) / (2 * z));

    return 1 - normalCdf((threshold - forecast) / sd);
}

function normalCdf(x: number): number {
    // Abramowitz & Stegun 7.1.26, accurate to ~1e-7.
    const t = 1 / (1 + (0.3275911 * Math.abs(x)) / Math.SQRT2);
    const y =
        1 -
        ((((1.061405429 * t - 1.453152027) * t + 1.421413741) * t -
            0.284496736) *
            t +
            0.254829592) *
            t *
            Math.exp(-(x * x) / 2);

    return x >= 0 ? (1 + y) / 2 : (1 - y) / 2;
}

function inverseNormal(p: number): number {
    // Bisection on the CDF: exact enough for a page and never out of range.
    let lo = -8;
    let hi = 8;

    for (let i = 0; i < 60; i++) {
        const mid = (lo + hi) / 2;

        if (normalCdf(mid) < p) {
            lo = mid;
        } else {
            hi = mid;
        }
    }

    return (lo + hi) / 2;
}

/** A chance as people say it: "about 1 in 3", "very likely", "unlikely". */
export function chanceWords(p: number): string {
    if (p >= 0.9) {
        return 'very likely';
    }

    if (p <= 0.07) {
        return 'unlikely';
    }

    const n = Math.round(1 / p);

    return p >= 0.6 ? outOfTen(p) : `about 1 in ${n}`;
}

/** How long ago, as people say it: "just now", "3 hours ago", "Sep 15, 2025". */
export function formatRelative(iso: string | null): string {
    if (!iso) {
        return '—';
    }

    const minutes = Math.round((Date.now() - new Date(iso).getTime()) / 60_000);

    if (minutes < 1) {
        return 'just now';
    }

    if (minutes < 60) {
        return `${count(minutes, 'minute')} ago`;
    }

    const hours = Math.round(minutes / 60);

    if (hours < 24) {
        return `${count(hours, 'hour')} ago`;
    }

    const days = Math.round(hours / 24);

    return days < 30
        ? `${count(days, 'day')} ago`
        : new Date(iso).toLocaleDateString(undefined, {
              month: 'short',
              day: 'numeric',
              year: 'numeric',
          });
}

/** Whole days since an ISO time (0 for a missing one). */
export function daysSince(iso: string | null): number {
    return iso
        ? Math.floor((Date.now() - new Date(iso).getTime()) / 86_400_000)
        : 0;
}

/**
 * The person a link asks to open (`?person=<employee id>`), among a run's scores —
 * how one predictive screen opens a person on another (ADR 0099).
 */
export function personFromUrl<T extends { employee: { id: number } | null }>(
    scores: T[] | undefined,
): T | null {
    if (typeof window === 'undefined' || !scores) {
        return null;
    }

    const id = Number(
        new URLSearchParams(window.location.search).get('person'),
    );

    return id > 0 ? (scores.find((s) => s.employee?.id === id) ?? null) : null;
}

/** Drop `?person=` once the breakdown it opened is closed, so a reload does not reopen it. */
export function forgetPersonInUrl(): void {
    if (typeof window === 'undefined') {
        return;
    }

    const url = new URL(window.location.href);

    if (url.searchParams.has('person')) {
        url.searchParams.delete('person');
        window.history.replaceState(window.history.state, '', url);
    }
}
