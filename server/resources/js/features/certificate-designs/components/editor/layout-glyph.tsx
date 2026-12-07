import type { DesignColors, LayoutKey } from '../../types';

/**
 * A small sketch of a layout in the design's own colours: where the title,
 * the name and the signatures sit, and what dresses the page. Not the page
 * itself — the preview beside the editor is that — but enough to tell the six
 * apart at a glance.
 */
export function LayoutGlyph({
    layout,
    colors,
}: {
    layout: LayoutKey;
    colors: DesignColors;
}) {
    const { primary, accent, paper, ink } = colors;
    const portrait = layout === 'letter';
    const w = portrait ? 42 : 60;
    const h = portrait ? 60 : 42;
    const line = (
        x: number,
        y: number,
        width: number,
        color = ink,
        height = 1.6,
    ) => (
        <rect
            x={x}
            y={y}
            width={width}
            height={height}
            rx={height / 2}
            fill={color}
        />
    );
    const centred = (y: number, width: number, color = ink, height = 1.6) =>
        line((w - width) / 2, y, width, color, height);
    const signs = (y: number) => (
        <>
            {line(10, y, 12, ink, 0.8)}
            {line(38, y, 12, ink, 0.8)}
        </>
    );

    return (
        <svg
            viewBox={`0 0 ${w} ${h}`}
            className="h-full w-auto"
            aria-hidden
            focusable="false"
        >
            {layout === 'gala' ? (
                <>
                    <rect width={w} height={h} fill={primary} />
                    <rect
                        x={2.5}
                        y={2.5}
                        width={w - 5}
                        height={h - 5}
                        fill="none"
                        stroke={accent}
                        strokeWidth={0.7}
                    />
                    <circle
                        cx={w / 2}
                        cy={10}
                        r={4}
                        fill="none"
                        stroke={accent}
                        strokeWidth={0.9}
                    />
                    {centred(17, 26, accent, 2.4)}
                    {centred(24, 34, paper, 3)}
                    {centred(30, 22, paper, 1)}
                    {line(10, 36, 12, accent, 0.8)}
                    {line(38, 36, 12, accent, 0.8)}
                </>
            ) : (
                <>
                    <rect width={w} height={h} fill={paper} />
                    {layout === 'heritage' && (
                        <>
                            <rect
                                x={2}
                                y={2}
                                width={w - 4}
                                height={h - 4}
                                fill="none"
                                stroke={primary}
                                strokeWidth={0.9}
                            />
                            <rect
                                x={3.6}
                                y={3.6}
                                width={w - 7.2}
                                height={h - 7.2}
                                fill="none"
                                stroke={accent}
                                strokeWidth={0.4}
                            />
                            {centred(9, 30, primary, 2.6)}
                            {centred(14, 10, accent, 0.8)}
                            {centred(21, 34, primary, 3)}
                            {centred(27, 26, ink, 1)}
                            <circle
                                cx={w / 2}
                                cy={35}
                                r={3}
                                fill="none"
                                stroke={accent}
                                strokeWidth={0.8}
                            />
                            {signs(35)}
                        </>
                    )}
                    {layout === 'modern' && (
                        <>
                            <rect width={19} height={h} fill={primary} />
                            <rect x={19} width={1.2} height={h} fill={accent} />
                            {line(4, 8, 8, paper, 3)}
                            {line(4, 16, 11, paper, 2)}
                            {line(4, 20, 8, paper, 2)}
                            {line(25, 12, 16, ink, 1)}
                            {line(25, 17, 28, primary, 3.2)}
                            {line(25, 24, 26, ink, 1)}
                            {line(25, 27, 20, ink, 1)}
                            {line(25, 35, 11, ink, 0.8)}
                            {line(41, 35, 11, ink, 0.8)}
                        </>
                    )}
                    {layout === 'geometric' && (
                        <>
                            <polygon points={`0,0 22,0 0,16`} fill={primary} />
                            <polygon
                                points={`0,0 12,0 0,24`}
                                fill={accent}
                                opacity={0.85}
                            />
                            <polygon
                                points={`${w},0 ${w - 22},0 ${w},16`}
                                fill={primary}
                            />
                            <polygon
                                points={`${w},0 ${w - 12},0 ${w},24`}
                                fill={accent}
                                opacity={0.85}
                            />
                            {centred(12, 26, primary, 2.6)}
                            {centred(20, 34, ink, 3)}
                            {centred(26, 24, ink, 1)}
                            {signs(34)}
                            <rect
                                y={h - 2}
                                width={w}
                                height={2}
                                fill={primary}
                            />
                        </>
                    )}
                    {layout === 'minimal' && (
                        <>
                            {line(6, 6, 6, primary, 3)}
                            {line(6, 15, 22, ink, 1)}
                            {line(6, 20, 40, ink, 4)}
                            {line(6, 27, 30, ink, 1)}
                            {line(6, 31, 12, ink, 0.8)}
                            {line(22, 31, 12, ink, 0.8)}
                            {line(6, 35.5, w - 12, accent, 0.4)}
                            {line(6, 37.5, 10, ink, 0.8)}
                            {line(w - 16, 37.5, 10, ink, 0.8)}
                        </>
                    )}
                    {layout === 'letter' && (
                        <>
                            {line(5, 5, 6, primary, 3)}
                            {line(14, 5.6, 14, ink, 1.2)}
                            {line(5, 10, w - 10, accent, 0.5)}
                            {centred(15, 22, primary, 2.4)}
                            {centred(19, 6, accent, 0.8)}
                            {[24, 27, 30, 33, 36, 41, 44].map((y, i) => (
                                <g key={y}>
                                    {line(
                                        5,
                                        y,
                                        i === 6 ? 20 : w - 10,
                                        ink,
                                        0.8,
                                    )}
                                </g>
                            ))}
                            {line(5, 52, 13, ink, 0.8)}
                        </>
                    )}
                </>
            )}
        </svg>
    );
}
