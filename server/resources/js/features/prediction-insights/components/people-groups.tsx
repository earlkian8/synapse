import { ChevronRight } from 'lucide-react';
import { useState } from 'react';
import { PersonAvatar } from '@/components/person-avatar';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';
import { count } from '../lib';

/** One group a result can fall in, as the page presents it: what to do comes with it. */
export type GroupCopy<K extends string> = {
    key: K;
    /** Its official name ("High risk"). */
    label: string;
    /** What to do about the people in it ("Talk to them this week"). */
    todo: string;
    /** What being in it means, over its list. */
    meaning: string;
    /** Background class of its mark. */
    fill: string;
};

export type GroupedPerson<K extends string> = {
    id: number;
    group: K;
    employee: {
        full_name: string;
        initials: string;
        employee_no: string;
        photo: string | null;
        position: string | null;
        department: string | null;
    } | null;
    /** The one thing to know about them, as a sentence (none for someone settled). */
    line: string;
};

/** How many of a group are listed before "Show all". */
const PREVIEW = 8;

/**
 * The groups as a summary and a filter in one (ADR 0108): how many people are in each
 * and what that asks of the reader. Choosing one lists only its people; choosing it
 * again lists everyone.
 */
export function GroupTiles<K extends string>({
    groups,
    people,
    selected,
    onSelect,
}: {
    groups: readonly GroupCopy<K>[];
    people: GroupedPerson<K>[];
    selected: K | null;
    onSelect: (key: K | null) => void;
}) {
    return (
        <div className="grid gap-2.5 sm:grid-cols-3">
            {groups.map((group) => {
                const on = selected === group.key;
                const size = people.filter((p) => p.group === group.key).length;

                return (
                    <button
                        key={group.key}
                        type="button"
                        aria-pressed={on}
                        onClick={() => onSelect(on ? null : group.key)}
                        className={cn(
                            'flex items-center gap-x-4 gap-y-1 rounded-xl border bg-card px-4 py-3 text-left transition-colors hover:bg-muted/40 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none sm:flex-col sm:items-start sm:py-4',
                            on
                                ? 'border-foreground ring-1 ring-foreground'
                                : 'border-sidebar-border/70 dark:border-sidebar-border',
                        )}
                    >
                        <span className="flex min-w-0 flex-1 items-center gap-2 text-sm font-medium sm:flex-none">
                            <span
                                aria-hidden
                                className={cn(
                                    'size-2.5 shrink-0 rounded-full',
                                    group.fill,
                                )}
                            />
                            {group.label}
                        </span>
                        <span className="order-last flex items-baseline gap-1.5 sm:order-none">
                            <span className="text-2xl leading-none font-semibold tracking-tight">
                                {size.toLocaleString()}
                            </span>
                            <span className="hidden text-sm text-muted-foreground sm:inline">
                                {size === 1 ? 'person' : 'people'}
                            </span>
                        </span>
                        <span className="text-right text-sm text-muted-foreground sm:text-left">
                            {group.todo}
                        </span>
                    </button>
                );
            })}
        </div>
    );
}

/**
 * The people, group by group, the most pressing group first, each with one plain
 * sentence. A long group starts with the top of it: nobody can act on a hundred
 * people, and the order already says who comes first.
 */
export function PeopleGroups<K extends string>({
    groups,
    people,
    selected,
    searching,
    onOpen,
}: {
    groups: readonly GroupCopy<K>[];
    /** Already filtered by the search, in the run's order. */
    people: GroupedPerson<K>[];
    selected: K | null;
    /** A search shows every match, however many. */
    searching: boolean;
    onOpen: (id: number) => void;
}) {
    const shown = groups
        .filter((g) => selected === null || g.key === selected)
        .map((group) => ({
            group,
            rows: people.filter((p) => p.group === group.key),
        }))
        .filter((g) => g.rows.length > 0);

    if (shown.length === 0) {
        return (
            <p className="rounded-xl border border-dashed border-sidebar-border/70 px-4 py-10 text-center text-sm text-muted-foreground dark:border-sidebar-border">
                {searching
                    ? 'No one by that name here.'
                    : 'No one is in this group.'}
            </p>
        );
    }

    return (
        <div className="flex flex-col gap-6">
            {shown.map(({ group, rows }) => (
                <GroupSection
                    key={group.key}
                    group={group}
                    rows={rows}
                    all={searching}
                    onOpen={onOpen}
                />
            ))}
        </div>
    );
}

function GroupSection<K extends string>({
    group,
    rows,
    all,
    onOpen,
}: {
    group: GroupCopy<K>;
    rows: GroupedPerson<K>[];
    all: boolean;
    onOpen: (id: number) => void;
}) {
    const [expanded, setExpanded] = useState(false);
    const listed = all || expanded ? rows : rows.slice(0, PREVIEW);
    const hidden = rows.length - listed.length;

    return (
        <section
            aria-label={group.label}
            className="overflow-hidden rounded-xl border border-sidebar-border/70 bg-card dark:border-sidebar-border"
        >
            <header className="flex flex-col gap-0.5 border-b border-border bg-muted/30 px-4 py-3">
                <h2 className="flex items-center gap-2 text-sm font-semibold">
                    <span
                        aria-hidden
                        className={cn('size-2.5 rounded-full', group.fill)}
                    />
                    {group.label}
                    <span className="font-normal text-muted-foreground tabular-nums">
                        {count(rows.length, 'person', 'people')}
                    </span>
                </h2>
                <p className="text-sm text-muted-foreground">{group.meaning}</p>
            </header>
            <ul className="divide-y divide-border">
                {listed.map((person) => (
                    <PersonRow
                        key={person.id}
                        person={person}
                        onOpen={() => onOpen(person.id)}
                    />
                ))}
            </ul>
            {(hidden > 0 || (expanded && rows.length > PREVIEW && !all)) && (
                <div className="border-t border-border px-4 py-2">
                    <Button
                        variant="ghost"
                        size="sm"
                        className="-ml-2 text-muted-foreground"
                        onClick={() => setExpanded(!expanded)}
                    >
                        {expanded
                            ? 'Show fewer'
                            : `Show all ${rows.length.toLocaleString()}`}
                    </Button>
                </div>
            )}
        </section>
    );
}

function PersonRow<K extends string>({
    person,
    onOpen,
}: {
    person: GroupedPerson<K>;
    onOpen: () => void;
}) {
    const { employee } = person;
    const place = [
        employee?.position ?? employee?.employee_no,
        employee?.department,
    ].filter(Boolean);

    return (
        <li>
            <button
                type="button"
                onClick={onOpen}
                className="flex w-full items-center gap-3 px-4 py-3 text-left transition-colors hover:bg-muted/50 focus-visible:bg-muted/50 focus-visible:outline-none"
            >
                <PersonAvatar
                    name={employee?.full_name ?? 'Unknown'}
                    initials={employee?.initials ?? '?'}
                    photo={employee?.photo}
                    className="size-9 self-start md:self-center"
                />
                <div className="grid min-w-0 flex-1 gap-x-6 gap-y-0.5 md:grid-cols-[minmax(0,17rem)_minmax(0,1fr)] md:items-center">
                    <div className="min-w-0">
                        <p className="truncate text-sm font-medium">
                            {employee?.full_name ?? 'Unknown employee'}
                        </p>
                        <p className="truncate text-xs text-muted-foreground">
                            {place.join(', ') || '—'}
                        </p>
                    </div>
                    {person.line && (
                        <p className="text-sm text-foreground/80">
                            {person.line}
                        </p>
                    )}
                </div>
                <ChevronRight className="size-4 shrink-0 text-muted-foreground" />
            </button>
        </li>
    );
}
