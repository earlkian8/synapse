{{-- A run's payroll register (ADR 0118), drawn by PayrollDocuments from PayrollRegister. --}}
@php
    $money = fn ($value) => $value == 0 ? '—' : ($value < 0 ? '−' : '').number_format(abs((float) $value), 2);
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Payroll register — {{ $run->reference }}</title>
    @include('documents.styles')
    <style>
        @page { margin: 12mm 10mm 16mm 10mm; }
        body { font-size: 7.5pt; }
        .rule { margin: 6px 0 10px; }
        h1 { font-size: 15pt; margin: 0 0 2px; }
        .lede { font-size: 8.5pt; color: #4a5a78; margin: 0 0 10px; }
        .totals { width: 100%; border-collapse: collapse; margin: 0 0 10px; background: #eef9f9; border-left: 3px solid #0ABFBF; }
        .totals td { padding: 5px 12px 5px 10px; vertical-align: top; }
        .totals .label { display: block; color: #4a5a78; font-size: 7pt; }
        .totals .value { font-size: 10.5pt; font-weight: bold; }
        table.grid th, table.grid td { padding: 3px 4px; }
        table.grid th { font-size: 6.5pt; }
        table.grid td.m, table.grid th.m { text-align: right; white-space: nowrap; }
        table.grid tfoot td { font-weight: bold; background: #eef2f8; }
        .strong { font-weight: bold; }
    </style>
</head>
<body>
    @include('documents.letterhead')

    <h1>Payroll register</h1>
    <p class="lede">
        {{ $run->reference }}, {{ $run->kindLabel() }} for {{ $run->periodLabel() }}, paid {{ $run->pay_date->format('F j, Y') }}.
        @if ($run->status !== 'released') <strong>{{ ucfirst($run->status) }}{{ $run->status === 'draft' ? ': the figures may still change' : '' }}.</strong> @endif
    </p>

    <table class="totals">
        <tr>
            <td><span class="label">People</span><span class="value">{{ $run->employee_count }}</span></td>
            <td><span class="label">Gross pay</span><span class="value">₱{{ number_format((float) $run->gross, 2) }}</span></td>
            <td><span class="label">Deductions</span><span class="value">₱{{ number_format((float) $run->deductions, 2) }}</span></td>
            <td><span class="label">Net pay</span><span class="value">₱{{ number_format((float) $run->net, 2) }}</span></td>
            <td><span class="label">Employer share</span><span class="value">₱{{ number_format((float) $run->employer_cost, 2) }}</span></td>
        </tr>
    </table>

    <table class="grid">
        <thead>
            <tr>
                @foreach ($columns as $column)
                    <th class="{{ $column['money'] ? 'm' : '' }}">{{ $column['label'] }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @foreach ($rows as $row)
                <tr>
                    @foreach ($columns as $column)
                        <td class="{{ $column['money'] ? 'm' : '' }} {{ $column['key'] === 'net' ? 'strong' : '' }}">
                            {{ $column['money'] ? $money($row[$column['key']]) : $row[$column['key']] }}
                        </td>
                    @endforeach
                </tr>
            @endforeach
        </tbody>
        <tfoot>
            <tr>
                @foreach ($columns as $index => $column)
                    <td class="{{ $column['money'] ? 'm' : '' }}">{{ $column['money'] ? $money($totals[$column['key']] ?? 0) : ($index === 0 ? 'Total' : '') }}</td>
                @endforeach
            </tr>
        </tfoot>
    </table>

    <div class="footer">
        {{ $company['name'] }}, payroll register {{ $run->reference }}. Confidential: pay is private to each person.
    </div>
</body>
</html>
