import { PersonAvatar } from '@/components/person-avatar';
import { cn } from '@/lib/utils';
import type { Level } from '../types';
import { useRevealed } from '../use-revealed';

/**
 * Where one person stands (ADR 0108): the three groups side by side, with the person
 * standing on the one they are in. It replaces a bare number out of a hundred — a
 * reader sees which group, and whether it is the middle of it or the edge, without
 * being told what the number means. A forecast also shows how far its result could
 * reach on either side.
 */
export function LevelScale<K extends string>({
    levels,
    current,
    value,
    range,
    person,
    noun,
}: {
    levels: readonly Level<K>[];
    current: K;
    /** 0–100; on a scale whose cuts are unknown, the middle of their group. */
    value: number;
    range?: { low: number; high: number } | null;
    person: { full_name: string; initials: string; photo: string | null };
    /** What the scale measures, for screen readers ("risk of leaving"). */
    noun: string;
}) {
    const revealed = useRevealed();
    // Keep the whole avatar on the scale at either end.
    const at = Math.min(96.5, Math.max(3.5, value));
    const label = levels.find((l) => l.key === current)?.label ?? current;

    return (
        <figure
            className="flex flex-col"
            aria-label={`${person.full_name}: ${noun} ${label}`}
        >
            <div className="relative h-11" aria-hidden>
                <div
                    className="absolute bottom-0 flex -translate-x-1/2 flex-col items-center transition-[left] duration-700 ease-out motion-reduce:transition-none"
                    style={{ left: `${revealed ? at : 3.5}%` }}
                >
                    <PersonAvatar
                        name={person.full_name}
                        initials={person.initials}
                        photo={person.photo}
                        className="size-8 rounded-full ring-2 ring-card"
                        fallbackClassName="rounded-full"
                    />
                    <span className="h-2.5 w-0.5 rounded-full bg-foreground" />
                </div>
            </div>

            <div className="relative flex gap-[3px]" aria-hidden>
                {levels.map((level) => (
                    <span
                        key={level.key}
                        className={cn(
                            'h-3 first:rounded-l-full last:rounded-r-full',
                            level.fill,
                            level.key !== current && 'opacity-25',
                        )}
                        style={{
                            flexGrow: level.to - level.from,
                            flexBasis: 0,
                        }}
                    />
                ))}
            </div>

            {range && (
                <div className="relative mt-1.5 h-2" aria-hidden>
                    <span
                        className="absolute inset-y-0 border-x-2 border-foreground/50 before:absolute before:inset-x-0 before:top-1/2 before:h-0.5 before:-translate-y-1/2 before:bg-foreground/50"
                        style={{
                            left: `${range.low}%`,
                            width: `${range.high - range.low}%`,
                        }}
                    />
                </div>
            )}

            <figcaption className="mt-1.5 flex gap-[3px] text-xs">
                {levels.map((level) => (
                    <span
                        key={level.key}
                        className={cn(
                            'min-w-0 text-center',
                            level.key === current
                                ? 'font-semibold text-foreground'
                                : 'text-foreground/70',
                        )}
                        style={{
                            flexGrow: level.to - level.from,
                            flexBasis: 0,
                        }}
                    >
                        {level.label}
                    </span>
                ))}
            </figcaption>
        </figure>
    );
}
