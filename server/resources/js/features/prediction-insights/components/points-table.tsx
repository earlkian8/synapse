import { DataTable, TableCard } from '@/components/data-table';
import {
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { cn } from '@/lib/utils';
import { formatPoints } from '../lib';
import type { PointsRow } from '../types';

/**
 * How a score adds up, as a sum anyone can check (ADR 0108): where everyone starts,
 * what each thing on the record adds or takes away, and the total. The points are
 * exact Shapley contributions (ADR 0098), so the column really does add up; effects
 * too small to list one by one are shown together, so it still does.
 */
export function PointsTable({
    start,
    rows,
    end,
}: {
    start: { label: string; value: number };
    rows: PointsRow[];
    end: { label: string; value: number };
}) {
    const rest =
        end.value -
        start.value -
        rows.reduce((sum, row) => sum + row.points, 0);

    return (
        <TableCard>
            <DataTable>
                <TableHeader>
                    <TableRow>
                        <TableHead>What was looked at</TableHead>
                        <TableHead className="hidden sm:table-cell">
                            On their record
                        </TableHead>
                        <TableHead className="hidden sm:table-cell">
                            Usual
                        </TableHead>
                        <TableHead className="text-right">Points</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <Line label={start.label} value={Math.round(start.value)} />
                    {rows.map((row) => (
                        <TableRow key={row.key}>
                            <TableCell className="align-top whitespace-normal">
                                <span className="text-sm">{row.label}</span>
                                <span className="block text-xs text-muted-foreground sm:hidden">
                                    {row.value}
                                    {row.usual ? ` (usual: ${row.usual})` : ''}
                                </span>
                                {row.note && (
                                    <span className="block text-xs leading-relaxed text-muted-foreground">
                                        {row.note}
                                    </span>
                                )}
                            </TableCell>
                            <TableCell className="hidden align-top text-sm whitespace-normal sm:table-cell">
                                {row.value}
                            </TableCell>
                            <TableCell className="hidden align-top text-sm whitespace-normal text-muted-foreground sm:table-cell">
                                {row.usual ?? '—'}
                            </TableCell>
                            <TableCell className="text-right align-top text-sm font-medium tabular-nums">
                                {formatPoints(row.points)}
                            </TableCell>
                        </TableRow>
                    ))}
                    {Math.abs(rest) >= 0.5 && (
                        <Line
                            label="Everything else, together"
                            value={formatPoints(rest)}
                        />
                    )}
                    <Line
                        label={end.label}
                        value={Math.round(end.value)}
                        total
                    />
                </TableBody>
            </DataTable>
        </TableCard>
    );
}

function Line({
    label,
    value,
    total = false,
}: {
    label: string;
    value: number | string;
    total?: boolean;
}) {
    return (
        <TableRow className={cn(total && 'bg-muted/40 hover:bg-muted/40')}>
            <TableCell
                className={cn(
                    'text-sm whitespace-normal',
                    total ? 'font-semibold' : 'text-muted-foreground',
                )}
            >
                {label}
            </TableCell>
            <TableCell className="hidden sm:table-cell" />
            <TableCell className="hidden sm:table-cell" />
            <TableCell
                className={cn(
                    'text-right text-sm tabular-nums',
                    total && 'font-semibold',
                )}
            >
                {value}
            </TableCell>
        </TableRow>
    );
}
