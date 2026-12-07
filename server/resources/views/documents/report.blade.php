{{-- A report as a printed register (ADR 0114) — drawn by PdfReportWriter. --}}
@php
    /** @var \App\Support\Reports\Exports\ReportExport $export */
    $columns = $export->columns;
    $count = $export->rows->count();
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $export->title }}</title>
    @include('documents.styles')
    <style>
        /* Tighter than a letter: a register is read for its table. */
        @page { margin: 14mm 12mm 18mm 12mm; }
        body { font-size: 8.5pt; }
        .rule { margin: 8px 0 12px; }
        h1 { font-size: 16pt; margin: 0 0 2px; }
        .lede { font-size: 8.5pt; color: #4a5a78; margin: 0 0 10px; }

        .covers { width: 100%; border-collapse: collapse; margin: 0 0 10px; }
        .covers td { padding: 0 18px 4px 0; vertical-align: top; font-size: 8.5pt; }
        .covers .label { display: block; color: #6b7a95; font-size: 7pt; }

        .totals { width: 100%; border-collapse: collapse; margin: 0 0 12px; background: #eef9f9; border-left: 3px solid #0ABFBF; }
        .totals td { padding: 6px 12px 6px 10px; vertical-align: top; }
        .totals .label { display: block; color: #4a5a78; font-size: 7pt; }
        .totals .value { font-size: 11pt; font-weight: bold; }

        .charts { width: 100%; border-collapse: collapse; margin: 0 0 12px; }
        .charts > tbody > tr > td { width: 50%; vertical-align: top; padding: 0 12px 10px 0; }
        .chart-title { font-weight: bold; font-size: 8pt; color: #24365c; margin-bottom: 4px; }
        .points { width: 100%; border-collapse: collapse; }
        .points td { padding: 1.5px 0; font-size: 7.5pt; vertical-align: middle; }
        .points .name { width: 38%; padding-right: 6px; }
        .points .figure { width: 16%; text-align: right; padding-left: 6px; color: #24365c; }
        .track { height: 7px; background: #eef2f8; }
        .fill { height: 7px; }
        .proportion { width: 100%; border-collapse: collapse; margin-bottom: 4px; }
        .proportion td { height: 9px; padding: 0; }
        .swatch { display: inline-block; width: 7px; height: 7px; margin-right: 4px; }

        table.register { width: 100%; border-collapse: collapse; table-layout: fixed; }
        table.register thead { display: table-header-group; }
        table.register th { text-align: left; font-size: 7.5pt; font-weight: bold; color: #0F2044; padding: 5px 6px; border-bottom: 1.5px solid #0F2044; }
        table.register td { padding: 4px 6px; border-bottom: 0.5px solid #d7deea; vertical-align: top; word-wrap: break-word; }
        table.register tr { page-break-inside: avoid; }
        table.register tr.even td { background: #f6f8fb; }
        table.register .num { text-align: right; }
        table.register .index { width: 22px; text-align: right; color: #8a96ad; }
        table.register .badge { font-weight: bold; color: #24365c; }
        .empty { padding: 18px 0; text-align: center; color: #6b7a95; border-bottom: 0.5px solid #d7deea; }

        .sign { width: 100%; border-collapse: collapse; margin-top: 26px; page-break-inside: avoid; }
        .sign td { width: 50%; padding: 30px 28px 0 0; vertical-align: top; }
        .sign .name { font-weight: bold; font-size: 9pt; }
        .sign .line { border-top: 1px solid #0F2044; padding-top: 3px; font-size: 7.5pt; color: #4a5a78; }
    </style>
</head>
<body>
    @if ($pdf['letterhead'] && $company)
        @include('documents.letterhead')
    @endif

    <h1>{{ $export->title }}</h1>
    <p class="lede">
        @if ($export->title !== $export->report->name()){{ $export->report->name() }}. @endif{{ $export->report->description() }}
    </p>

    @if ($pdf['filters'])
        <table class="covers">
            <tr>
                @foreach ($export->filters as $filter)
                    <td><span class="label">{{ $filter['label'] }}</span>{{ $filter['value'] }}</td>
                @endforeach
                <td><span class="label">Rows</span>{{ number_format($count) }}</td>
                <td><span class="label">Generated</span>{{ $export->generatedAt->format('M j, Y g:i A') }} by {{ $export->generatedBy }}</td>
            </tr>
        </table>
    @endif

    @if ($pdf['summary'] && $export->summary !== [])
        <table class="totals">
            <tr>
                @foreach ($export->summary as $stat)
                    <td><span class="label">{{ $stat['label'] }}</span><span class="value">{{ $stat['value'] }}</span></td>
                @endforeach
            </tr>
        </table>
    @endif

    @if ($charts !== [])
        <table class="charts">
            @foreach (array_chunk($charts, 2) as $pair)
                <tr>
                    @foreach ($pair as $chart)
                        <td>
                            <div class="chart-title">{{ $chart['title'] }}</div>
                            @if ($chart['donut'])
                                <table class="proportion">
                                    <tr>
                                        @foreach ($chart['points'] as $point)
                                            @if ($point['width'] > 0)
                                                <td style="width: {{ $point['width'] }}%; background: {{ $point['color'] }};"></td>
                                            @endif
                                        @endforeach
                                    </tr>
                                </table>
                                <table class="points">
                                    @foreach ($chart['points'] as $point)
                                        <tr>
                                            <td class="name"><span class="swatch" style="background: {{ $point['color'] }};"></span>{{ $point['label'] }}</td>
                                            <td></td>
                                            <td class="figure">{{ number_format((float) $point['value']) }} ({{ $point['share'] }})</td>
                                        </tr>
                                    @endforeach
                                </table>
                            @else
                                <table class="points">
                                    @foreach ($chart['points'] as $point)
                                        <tr>
                                            <td class="name">{{ $point['label'] }}</td>
                                            <td><div class="track"><div class="fill" style="width: {{ $point['width'] }}%; background: {{ $point['color'] }};"></div></div></td>
                                            <td class="figure">{{ is_float($point['value']) ? number_format($point['value'], 1) : number_format((float) $point['value']) }}</td>
                                        </tr>
                                    @endforeach
                                </table>
                            @endif
                        </td>
                    @endforeach
                    @if (count($pair) === 1)
                        <td></td>
                    @endif
                </tr>
            @endforeach
        </table>
    @endif

    {{-- A run of fixed-width tables that read as one: see PdfReportWriter::ROWS_PER_TABLE. --}}
    @php
        $span = count($columns) + ($pdf['row_numbers'] ? 1 : 0);
        $line = 0;
    @endphp
    @forelse ($chunks as $chunk)
        <table class="register">
            <colgroup>
                @if ($pdf['row_numbers'])
                    <col style="width: 26px;">
                @endif
                @foreach ($widths as $width)
                    <col style="width: {{ $width }}%;">
                @endforeach
            </colgroup>
            @if ($loop->first)
                <thead>
                    <tr>
                        @if ($pdf['row_numbers'])
                            <th class="index">#</th>
                        @endif
                        @foreach ($columns as $column)
                            <th class="{{ ($column['align'] ?? 'left') === 'right' ? 'num' : '' }}">{{ $column['label'] }}</th>
                        @endforeach
                    </tr>
                </thead>
            @endif
            <tbody>
                @foreach ($chunk as $row)
                    @php $line++; @endphp
                    <tr class="{{ $line % 2 === 0 ? 'even' : '' }}">
                        @if ($pdf['row_numbers'])
                            <td class="index">{{ $line }}</td>
                        @endif
                        @foreach ($columns as $column)
                            @php
                                $value = $row[$column['key']] ?? '';
                                $type = $column['type'] ?? 'text';
                            @endphp
                            <td class="{{ ($column['align'] ?? 'left') === 'right' ? 'num' : '' }} {{ $type === 'badge' ? 'badge' : '' }}">
                                @if ($value === '' || $value === null)
                                    —
                                @elseif ($type === 'number' && is_numeric($value))
                                    {{ is_float($value) && floor($value) !== $value ? number_format($value, 1) : number_format((float) $value) }}
                                @else
                                    {{ $value }}
                                @endif
                            </td>
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
    @empty
        <table class="register">
            <thead>
                <tr>
                    @if ($pdf['row_numbers'])
                        <th class="index">#</th>
                    @endif
                    @foreach ($columns as $column)
                        <th class="{{ ($column['align'] ?? 'left') === 'right' ? 'num' : '' }}">{{ $column['label'] }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td class="empty" colspan="{{ $span }}">No rows match these filters.</td>
                </tr>
            </tbody>
        </table>
    @endforelse

    @if ($pdf['signature'])
        <table class="sign">
            <tr>
                <td>
                    <div class="name">{{ $export->generatedBy }}</div>
                    <div class="line">Prepared by</div>
                </td>
                <td>
                    <div class="name">{{ $company['signatory_name'] ?? '' }}&nbsp;</div>
                    <div class="line">Noted by{{ ! empty($company['signatory_title']) ? ', '.$company['signatory_title'] : '' }}</div>
                </td>
            </tr>
        </table>
    @endif
</body>
</html>
