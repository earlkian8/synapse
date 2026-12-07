import { ImageUp, Loader2 } from 'lucide-react';
import { useRef, useState } from 'react';
import type { KeyboardEvent, PointerEvent } from 'react';
import { cn } from '@/lib/utils';
import type {
    ArtworkBox,
    ArtworkElementKey,
    ArtworkElements,
    Catalogue,
} from '../types';
import type { ArtworkControls } from './editor/types';

type Handle = 'n' | 's' | 'e' | 'w' | 'ne' | 'nw' | 'se' | 'sw';
type Mode = 'move' | Handle;

type Drag = {
    key: ArtworkElementKey;
    mode: Mode;
    pointer: number;
    origin: { x: number; y: number };
    start: ArtworkBox;
    box: ArtworkBox;
    guides: { x: number | null; y: number | null };
    moved: boolean;
};

const HANDLES: Handle[] = ['nw', 'n', 'ne', 'e', 'se', 's', 'sw', 'w'];

const HANDLE_PLACE: Record<Handle, string> = {
    nw: '-top-1.5 -left-1.5 cursor-nwse-resize',
    n: '-top-1.5 left-1/2 -ml-1.5 cursor-ns-resize',
    ne: '-top-1.5 -right-1.5 cursor-nesw-resize',
    e: 'top-1/2 -mt-1.5 -right-1.5 cursor-ew-resize',
    se: '-bottom-1.5 -right-1.5 cursor-nwse-resize',
    s: '-bottom-1.5 left-1/2 -ml-1.5 cursor-ns-resize',
    sw: '-bottom-1.5 -left-1.5 cursor-nesw-resize',
    w: 'top-1/2 -mt-1.5 -left-1.5 cursor-ew-resize',
};

/** How near, in screen pixels, an edge comes before it snaps to a guide. */
const SNAP_PX = 6;

/** Arrow-key steps, in percent of the page. */
const STEP = 0.5;
const BIG_STEP = 2;

const round = (n: number) => Math.round(n * 100) / 100;
const clamp = (n: number, low: number, high: number) =>
    Math.max(low, Math.min(high, n));

/**
 * The boxes the company places on its own artwork, laid over the page as it
 * prints (ADR 0111). A box is dragged to move it and by its handles to size
 * it; its edges and middle snap to the middle of the page and to the other
 * boxes, with a guide shown while they do (hold Alt to place freely). A box
 * picked can be nudged with the arrow keys — Shift for bigger steps, Alt to
 * size it instead.
 *
 * A box moves under the pointer at once; the page itself is drawn again by
 * the server a moment after it is let go, since the server is what fits the
 * words into it.
 */
export function ArtworkCanvas({
    elements,
    catalogue,
    page,
    selected,
    onSelect,
    onChange,
    labels,
    empty,
    artwork,
    hasImage,
    disabled,
}: {
    elements: ArtworkElements;
    catalogue: Catalogue['artwork'];
    /** The page's size in millimetres. */
    page: { width: number; height: number };
    selected: ArtworkElementKey | null;
    onSelect: (key: ArtworkElementKey | null) => void;
    onChange: (key: ArtworkElementKey, box: ArtworkBox) => void;
    labels: Record<ArtworkElementKey, string>;
    /** Elements shown that would print nothing yet. */
    empty: Partial<Record<ArtworkElementKey, boolean>>;
    artwork: ArtworkControls;
    hasImage: boolean;
    disabled: boolean;
}) {
    const surface = useRef<HTMLDivElement>(null);
    const [drag, setDrag] = useState<Drag | null>(null);
    const [dropping, setDropping] = useState(false);
    const min = catalogue.min_box;
    const shown = catalogue.elements.filter((e) => elements[e.key].show);

    const boxOf = (key: ArtworkElementKey): ArtworkBox => {
        if (drag?.key === key) {
            return drag.box;
        }

        const { x, y, w, h } = elements[key];

        return { x, y, w, h };
    };

    /** Where the other boxes' edges and middles are, and the page's middle. */
    const targets = (key: ArtworkElementKey) => {
        const xs = [50];
        const ys = [50];

        for (const other of shown) {
            if (other.key === key) {
                continue;
            }

            const b = elements[other.key];
            xs.push(b.x, b.x + b.w / 2, b.x + b.w);
            ys.push(b.y, b.y + b.h / 2, b.y + b.h);
        }

        return { xs, ys };
    };

    /** The nearest guide within reach of any of `points`, and how far to move to it. */
    const nearest = (points: number[], lines: number[], reach: number) => {
        let best: { shift: number; line: number } | null = null;

        for (const point of points) {
            for (const line of lines) {
                const shift = line - point;

                if (
                    Math.abs(shift) <= reach &&
                    (!best || Math.abs(shift) < Math.abs(best.shift))
                ) {
                    best = { shift, line };
                }
            }
        }

        return best;
    };

    const begin = (event: PointerEvent, key: ArtworkElementKey, mode: Mode) => {
        if (disabled || event.button !== 0 || !surface.current) {
            return;
        }

        event.preventDefault();
        event.stopPropagation();
        onSelect(key);
        surface.current.setPointerCapture(event.pointerId);

        const start = boxOf(key);
        setDrag({
            key,
            mode,
            pointer: event.pointerId,
            origin: { x: event.clientX, y: event.clientY },
            start,
            box: start,
            guides: { x: null, y: null },
            moved: false,
        });
    };

    const follow = (event: PointerEvent) => {
        if (!drag || event.pointerId !== drag.pointer || !surface.current) {
            return;
        }

        const rect = surface.current.getBoundingClientRect();
        const dx = ((event.clientX - drag.origin.x) / rect.width) * 100;
        const dy = ((event.clientY - drag.origin.y) / rect.height) * 100;
        const reachX = (SNAP_PX / rect.width) * 100;
        const reachY = (SNAP_PX / rect.height) * 100;
        const snap = !event.altKey;
        const { xs, ys } = targets(drag.key);
        const s = drag.start;
        let { x, y, w, h } = s;
        let guideX: number | null = null;
        let guideY: number | null = null;

        if (drag.mode === 'move') {
            x = clamp(s.x + dx, 0, 100 - s.w);
            y = clamp(s.y + dy, 0, 100 - s.h);

            if (snap) {
                const sx = nearest([x, x + w / 2, x + w], xs, reachX);
                const sy = nearest([y, y + h / 2, y + h], ys, reachY);

                if (sx) {
                    x = clamp(x + sx.shift, 0, 100 - w);
                    guideX = sx.line;
                }

                if (sy) {
                    y = clamp(y + sy.shift, 0, 100 - h);
                    guideY = sy.line;
                }
            }
        } else {
            const mode = drag.mode;
            const right = s.x + s.w;
            const bottom = s.y + s.h;

            if (mode.includes('w')) {
                let left = clamp(s.x + dx, 0, right - min);
                const sx = snap ? nearest([left], xs, reachX) : null;

                if (sx) {
                    left = clamp(left + sx.shift, 0, right - min);
                    guideX = sx.line;
                }

                x = left;
                w = right - left;
            }

            if (mode.includes('e')) {
                let edge = clamp(right + dx, s.x + min, 100);
                const sx = snap ? nearest([edge], xs, reachX) : null;

                if (sx) {
                    edge = clamp(edge + sx.shift, s.x + min, 100);
                    guideX = sx.line;
                }

                w = edge - s.x;
            }

            if (mode.includes('n')) {
                let top = clamp(s.y + dy, 0, bottom - min);
                const sy = snap ? nearest([top], ys, reachY) : null;

                if (sy) {
                    top = clamp(top + sy.shift, 0, bottom - min);
                    guideY = sy.line;
                }

                y = top;
                h = bottom - top;
            }

            if (mode.includes('s')) {
                let edge = clamp(bottom + dy, s.y + min, 100);
                const sy = snap ? nearest([edge], ys, reachY) : null;

                if (sy) {
                    edge = clamp(edge + sy.shift, s.y + min, 100);
                    guideY = sy.line;
                }

                h = edge - s.y;
            }
        }

        setDrag({
            ...drag,
            box: { x: round(x), y: round(y), w: round(w), h: round(h) },
            guides: { x: guideX, y: guideY },
            moved:
                drag.moved ||
                Math.abs(event.clientX - drag.origin.x) > 2 ||
                Math.abs(event.clientY - drag.origin.y) > 2,
        });
    };

    const end = (event: PointerEvent) => {
        if (!drag || event.pointerId !== drag.pointer) {
            return;
        }

        surface.current?.releasePointerCapture(event.pointerId);

        if (drag.moved) {
            onChange(drag.key, drag.box);
        }

        setDrag(null);
    };

    const nudge = (event: KeyboardEvent, key: ArtworkElementKey) => {
        if (disabled) {
            return;
        }

        if (event.key === 'Escape') {
            onSelect(null);
            (event.currentTarget as HTMLElement).blur();

            return;
        }

        const arrows: Record<string, [number, number]> = {
            ArrowLeft: [-1, 0],
            ArrowRight: [1, 0],
            ArrowUp: [0, -1],
            ArrowDown: [0, 1],
        };
        const arrow = arrows[event.key];

        if (!arrow) {
            return;
        }

        event.preventDefault();
        onSelect(key);

        const step = event.shiftKey ? BIG_STEP : STEP;
        const b = boxOf(key);
        const [ax, ay] = arrow;

        onChange(
            key,
            event.altKey
                ? {
                      ...b,
                      w: round(clamp(b.w + ax * step, min, 100 - b.x)),
                      h: round(clamp(b.h + ay * step, min, 100 - b.y)),
                  }
                : {
                      ...b,
                      x: round(clamp(b.x + ax * step, 0, 100 - b.w)),
                      y: round(clamp(b.y + ay * step, 0, 100 - b.h)),
                  },
        );
    };

    const mm = (percent: number, of: number) =>
        Math.round((percent / 100) * of);

    return (
        <div
            ref={surface}
            className={cn(
                'absolute inset-0 touch-none select-none',
                drag && 'cursor-grabbing',
            )}
            onPointerDown={(event) => {
                if (event.target === event.currentTarget) {
                    onSelect(null);
                }
            }}
            onPointerMove={follow}
            onPointerUp={end}
            onPointerCancel={end}
            onDragOver={(event) => {
                if (disabled || artwork.uploading) {
                    return;
                }

                event.preventDefault();
                setDropping(true);
            }}
            onDragLeave={(event) => {
                if (event.target === event.currentTarget) {
                    setDropping(false);
                }
            }}
            onDrop={(event) => {
                event.preventDefault();
                setDropping(false);

                const file = event.dataTransfer.files[0];

                if (file && !disabled) {
                    artwork.upload(file);
                }
            }}
        >
            {/* The guides an edge snapped to. */}
            {drag?.guides.x != null && (
                <span
                    className="pointer-events-none absolute inset-y-0 w-px bg-fuchsia-500"
                    style={{ left: `${drag.guides.x}%` }}
                />
            )}
            {drag?.guides.y != null && (
                <span
                    className="pointer-events-none absolute inset-x-0 h-px bg-fuchsia-500"
                    style={{ top: `${drag.guides.y}%` }}
                />
            )}

            {shown.map(({ key }) => {
                const box = boxOf(key);
                const picked = selected === key;
                const dragging = drag?.key === key;
                const nothing = empty[key] === true;

                return (
                    <div
                        key={key}
                        role="button"
                        tabIndex={disabled ? -1 : 0}
                        aria-label={`${labels[key]}: ${mm(box.w, page.width)} by ${mm(box.h, page.height)} millimetres. Drag to move; arrow keys move it, Shift for larger steps, Alt to resize.`}
                        aria-pressed={picked}
                        onPointerDown={(event) => begin(event, key, 'move')}
                        onKeyDown={(event) => nudge(event, key)}
                        onFocus={() => onSelect(key)}
                        className={cn(
                            'group/box absolute outline-offset-0 focus-visible:outline-2',
                            disabled ? 'cursor-default' : 'cursor-move',
                            picked
                                ? 'z-20 bg-sky-500/[0.06] outline-2 outline-sky-500 outline-solid'
                                : 'z-10 outline-1 outline-sky-500/70 outline-dashed hover:bg-sky-500/[0.05] hover:outline-solid',
                            nothing && !picked && 'outline-sky-500/40',
                        )}
                        style={{
                            left: `${box.x}%`,
                            top: `${box.y}%`,
                            width: `${box.w}%`,
                            height: `${box.h}%`,
                        }}
                    >
                        <span
                            className={cn(
                                'pointer-events-none absolute left-0 rounded-[3px] px-1.5 py-px text-[10px] leading-4 font-medium whitespace-nowrap',
                                box.y < 4 ? 'top-0.5 left-0.5' : '-top-[18px]',
                                picked
                                    ? 'bg-sky-500 text-white'
                                    : 'bg-sky-500/85 text-white opacity-0 group-hover/box:opacity-100',
                                (picked || nothing) && 'opacity-100',
                                nothing && !picked && 'bg-sky-500/50',
                            )}
                        >
                            {labels[key]}
                            {dragging && (
                                <span className="ml-1.5 tabular-nums opacity-80">
                                    {mm(box.w, page.width)} ×{' '}
                                    {mm(box.h, page.height)} mm
                                </span>
                            )}
                            {nothing && !dragging && (
                                <span className="ml-1 opacity-80">
                                    · nothing to show
                                </span>
                            )}
                        </span>

                        {picked &&
                            !disabled &&
                            HANDLES.map((handle) => (
                                <span
                                    key={handle}
                                    aria-hidden
                                    onPointerDown={(event) =>
                                        begin(event, key, handle)
                                    }
                                    className={cn(
                                        'absolute size-3 rounded-[2px] border border-sky-600 bg-white shadow-sm',
                                        HANDLE_PLACE[handle],
                                    )}
                                />
                            ))}
                    </div>
                );
            })}

            {(!hasImage || dropping) && !disabled && (
                <div className="pointer-events-none absolute inset-0 z-30 flex items-center justify-center p-6">
                    <div
                        className={cn(
                            'pointer-events-auto flex max-w-sm flex-col items-center gap-3 rounded-xl border border-dashed bg-background/95 px-8 py-7 text-center shadow-lg backdrop-blur transition-colors',
                            dropping
                                ? 'border-sky-500 ring-4 ring-sky-500/20'
                                : 'border-border',
                        )}
                    >
                        {artwork.uploading ? (
                            <Loader2 className="size-6 animate-spin text-muted-foreground" />
                        ) : (
                            <ImageUp className="size-6 text-muted-foreground" />
                        )}
                        <div className="flex flex-col gap-1">
                            <p className="text-sm font-semibold">
                                {artwork.uploading
                                    ? 'Preparing your artwork for print…'
                                    : dropping
                                      ? 'Drop it to put it on the page'
                                      : 'Bring your own certificate'}
                            </p>
                            {!artwork.uploading && !dropping && (
                                <p className="text-xs text-muted-foreground">
                                    Drop the finished design here as one
                                    picture, with blank space for the name and
                                    the words. The boxes show where those go.
                                </p>
                            )}
                        </div>
                        {!artwork.uploading && !dropping && (
                            <label className="inline-flex h-8 cursor-pointer items-center gap-1.5 rounded-md bg-primary px-3 text-xs font-medium text-primary-foreground shadow-xs transition-colors focus-within:ring-2 focus-within:ring-ring hover:bg-primary/90">
                                <ImageUp className="size-3.5" />
                                Choose artwork
                                <input
                                    type="file"
                                    accept="image/png,image/jpeg,image/webp"
                                    className="sr-only"
                                    onChange={(event) => {
                                        const file = event.target.files?.[0];

                                        if (file) {
                                            artwork.upload(file);
                                        }

                                        event.target.value = '';
                                    }}
                                />
                            </label>
                        )}
                        {artwork.error && (
                            <p className="text-xs text-destructive">
                                {artwork.error}
                            </p>
                        )}
                    </div>
                </div>
            )}
        </div>
    );
}
