import { Search } from 'lucide-react';
import { useMemo, useState } from 'react';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { cn } from '@/lib/utils';

export type PickablePerson = {
    id: number;
    name: string;
    employee_no: string | null;
    department: string | null;
    /** Why this person cannot be picked, if they cannot. */
    unavailable?: string | null;
};

/**
 * A searchable checklist of people, with "select all shown" — so a run can be
 * for everyone in a search ("all of Sales") as easily as for one person.
 */
export function PersonPicker({
    people,
    selected,
    onChange,
    height = 'h-64',
}: {
    people: PickablePerson[];
    selected: number[];
    onChange: (ids: number[]) => void;
    height?: string;
}) {
    const [query, setQuery] = useState('');
    const chosen = useMemo(() => new Set(selected), [selected]);

    const shown = useMemo(() => {
        const q = query.trim().toLowerCase();

        return q
            ? people.filter((p) =>
                  [p.name, p.employee_no ?? '', p.department ?? '']
                      .join(' ')
                      .toLowerCase()
                      .includes(q),
              )
            : people;
    }, [people, query]);

    const pickable = shown.filter((p) => !p.unavailable);
    const allShown =
        pickable.length > 0 && pickable.every((p) => chosen.has(p.id));

    const toggle = (id: number, on: boolean) =>
        onChange(
            on ? [...selected, id] : selected.filter((other) => other !== id),
        );

    const toggleShown = () => {
        const ids = new Set(pickable.map((p) => p.id));

        onChange(
            allShown
                ? selected.filter((id) => !ids.has(id))
                : [...new Set([...selected, ...ids])],
        );
    };

    return (
        <div className="overflow-hidden rounded-lg border border-border">
            <div className="flex items-center gap-2 border-b border-border px-3 py-2">
                <Search className="size-4 shrink-0 text-muted-foreground" />
                <Input
                    value={query}
                    onChange={(e) => setQuery(e.target.value)}
                    placeholder="Search a name, number or department"
                    aria-label="Search people"
                    className="h-7 border-0 px-0 shadow-none focus-visible:ring-0"
                />
            </div>
            <label className="flex cursor-pointer items-center gap-2.5 border-b border-border bg-muted/40 px-3 py-1.5 text-xs font-medium text-muted-foreground">
                <Checkbox
                    checked={allShown}
                    onCheckedChange={toggleShown}
                    disabled={pickable.length === 0}
                />
                {query ? 'Everyone shown' : 'Everyone'} ({pickable.length})
                <span className="ml-auto tabular-nums">
                    {selected.length} chosen
                </span>
            </label>
            <ul className={cn('overflow-y-auto overscroll-contain', height)}>
                {shown.length === 0 && (
                    <li className="px-3 py-6 text-center text-sm text-muted-foreground">
                        Nobody matches “{query}”.
                    </li>
                )}
                {shown.map((person) => (
                    <li key={person.id}>
                        <label
                            className={cn(
                                'flex items-center gap-2.5 px-3 py-1.5 text-sm',
                                person.unavailable
                                    ? 'cursor-not-allowed opacity-60'
                                    : 'cursor-pointer hover:bg-muted/50',
                            )}
                        >
                            <Checkbox
                                checked={chosen.has(person.id)}
                                disabled={!!person.unavailable}
                                onCheckedChange={(on) =>
                                    toggle(person.id, on === true)
                                }
                            />
                            <span className="min-w-0 flex-1 truncate">
                                {person.name}
                                <span className="ml-1.5 text-xs text-muted-foreground">
                                    {[person.employee_no, person.department]
                                        .filter(Boolean)
                                        .join(', ')}
                                </span>
                            </span>
                            {person.unavailable && (
                                <span className="shrink-0 text-xs text-muted-foreground">
                                    {person.unavailable}
                                </span>
                            )}
                        </label>
                    </li>
                ))}
            </ul>
        </div>
    );
}
