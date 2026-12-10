{{-- A payslip (ADR 0118), drawn by PayrollDocuments from PayslipPresenter's shape. --}}
@php
    $money = fn ($value) => ($value < 0 ? '−' : '').'₱'.number_format(abs((float) $value), 2);
    $qty = fn ($line) => $line['quantity'] === null ? '' : rtrim(rtrim(number_format($line['quantity'], 2), '0'), '.').' '.($line['unit'] === 'hours' ? 'h' : ($line['unit'] === 'days' ? 'd' : ''));
    $e = $slip['employee'];
    $run = $slip['run'];
    $f = $slip['figures'];
    $c = $slip['contributions'];
    $earnings = $slip['earnings'];
    $deductions = $slip['deductions'];
    $rows = max(count($earnings), count($deductions));
    $employerShare = ($c['sss']['employer'] ?? 0) + ($c['sss']['ec'] ?? 0) + ($c['philhealth']['employer'] ?? 0) + ($c['pagibig']['employer'] ?? 0);
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Payslip — {{ $e['name'] ?? '' }} — {{ $run['reference'] }}</title>
    @include('documents.styles')
    <style>
        @page { margin: 16mm 16mm 18mm 16mm; }
        body { font-size: 9pt; }
        .head { width: 100%; border-collapse: collapse; margin-bottom: 12px; }
        .head td { padding: 0; vertical-align: top; }
        h1 { font-size: 17pt; margin: 0; }
        .period { font-size: 10pt; }
        .person { width: 100%; border-collapse: collapse; margin-bottom: 12px; border-top: 1px solid #c9d1e0; border-bottom: 1px solid #c9d1e0; }
        .person td { padding: 6px 10px 6px 0; vertical-align: top; width: 25%; }
        .label { display: block; color: #6b7a95; font-size: 7pt; }
        .ledger { width: 100%; border-collapse: collapse; }
        .ledger > tbody > tr > td { width: 50%; vertical-align: top; padding: 0; }
        .ledger > tbody > tr > td:first-child { padding-right: 10px; }
        .lines { width: 100%; border-collapse: collapse; }
        .lines th { text-align: left; font-size: 7.5pt; color: #24365c; border-bottom: 1.5px solid #0F2044; padding: 3px 0; }
        .lines td { padding: 3.5px 0; border-bottom: 1px solid #e3e8f1; font-size: 8.5pt; vertical-align: top; }
        .lines .q { width: 44px; text-align: right; color: #4a5a78; padding-right: 6px; }
        .lines .a { width: 78px; text-align: right; }
        .lines .total td { border-bottom: none; border-top: 1.5px solid #0F2044; font-weight: bold; padding-top: 5px; }
        .neg { color: #8a2432; }
        .net { width: 100%; border-collapse: collapse; margin-top: 14px; border: 1.5px solid #0ABFBF; }
        .net td { padding: 9px 12px; vertical-align: middle; }
        .net .figure { text-align: right; font-size: 17pt; font-weight: bold; }
        .facts { width: 100%; border-collapse: collapse; margin-top: 14px; }
        .facts td { padding: 2px 14px 2px 0; font-size: 7.5pt; vertical-align: top; color: #4a5a78; }
        .facts strong { color: #0F2044; }
    </style>
</head>
<body>
    @include('documents.letterhead')

    <table class="head">
        <tr>
            <td>
                <h1>Payslip</h1>
                <div class="period">{{ $run['kind'] === 'regular' ? 'Pay period' : $run['kind_label'] }}: {{ $run['period_label'] }}</div>
            </td>
            <td style="text-align:right" class="muted">
                {{ $run['reference'] }}<br>
                Paid {{ \Carbon\CarbonImmutable::parse($run['pay_date'])->format('F j, Y') }}
            </td>
        </tr>
    </table>

    <table class="person">
        <tr>
            <td><span class="label">Employee</span><strong>{{ $e['name'] ?? '' }}</strong><br>{{ $e['employee_no'] ?? '' }}</td>
            <td><span class="label">Position</span>{{ $e['position'] ?? '—' }}<br><span class="muted">{{ $e['department'] ?? '' }}</span></td>
            <td>
                <span class="label">Rate</span>
                {{ $money($slip['rate']) }} {{ $slip['pay_basis'] === 'daily' ? 'a day' : 'a month' }}<br>
                <span class="muted">{{ $money($slip['daily_rate']) }} a day, {{ $money($slip['hourly_rate']) }} an hour</span>
            </td>
            <td>
                <span class="label">TIN / SSS / PhilHealth / Pag-IBIG</span>
                {{ $e['tin'] ?: '—' }}<br>{{ $e['sss_no'] ?: '—' }}<br>{{ $e['philhealth_no'] ?: '—' }}<br>{{ $e['pagibig_no'] ?: '—' }}
            </td>
        </tr>
    </table>

    <table class="ledger">
        <tr>
            <td>
                <table class="lines">
                    <tr><th>Earnings</th><th class="q"></th><th class="a" style="text-align:right">Amount</th></tr>
                    @foreach ($earnings as $line)
                        <tr>
                            <td>{{ $line['label'] }}</td>
                            <td class="q">{{ $qty($line) }}</td>
                            <td class="a {{ $line['amount'] < 0 ? 'neg' : '' }}">{{ $money($line['amount']) }}</td>
                        </tr>
                    @endforeach
                    <tr class="total"><td>Gross pay</td><td class="q"></td><td class="a">{{ $money($slip['gross']) }}</td></tr>
                </table>
            </td>
            <td>
                <table class="lines">
                    <tr><th>Deductions</th><th class="q"></th><th class="a" style="text-align:right">Amount</th></tr>
                    @forelse ($deductions as $line)
                        <tr><td>{{ $line['label'] }}</td><td class="q"></td><td class="a">{{ $money($line['amount']) }}</td></tr>
                    @empty
                        <tr><td class="muted">None</td><td class="q"></td><td class="a"></td></tr>
                    @endforelse
                    <tr class="total"><td>Total deductions</td><td class="q"></td><td class="a">{{ $money($slip['total_deductions']) }}</td></tr>
                </table>
            </td>
        </tr>
    </table>

    <table class="net">
        <tr>
            <td>
                <strong>Net pay</strong><br>
                <span class="muted small">
                    @if (!empty($e['bank_account_no']))
                        Credited to {{ $e['bank_name'] ?: 'the account' }} ending {{ substr(preg_replace('/\s+/', '', $e['bank_account_no']), -4) }}
                    @else
                        Paid in cash or by cheque
                    @endif
                </span>
            </td>
            <td class="figure">{{ $money($slip['net']) }}</td>
        </tr>
    </table>

    <table class="facts">
        <tr>
            @if ($run['kind'] !== 'thirteenth_month')
                <td>
                    <strong>Days</strong><br>
                    Worked {{ $f['days_worked'] ?? 0 }}
                    @if (($f['absences'] ?? 0) > 0), absent {{ $f['absences'] }}@endif
                    @if (($f['paid_leave_days'] ?? 0) > 0), paid leave {{ $f['paid_leave_days'] }}@endif
                    @if (($f['unpaid_leave_days'] ?? 0) > 0), unpaid leave {{ $f['unpaid_leave_days'] }}@endif
                </td>
                <td>
                    <strong>Minutes</strong><br>
                    Late {{ $f['late_minutes'] ?? 0 }}, undertime {{ $f['undertime_minutes'] ?? 0 }}, overtime {{ $f['overtime_minutes'] ?? 0 }}, night {{ $f['night_minutes'] ?? 0 }}
                </td>
            @else
                <td>
                    <strong>13th month</strong><br>
                    A twelfth of {{ $money($f['thirteenth_month']['basic_earned'] ?? 0) }} basic pay earned
                    @if (($f['thirteenth_month']['already_paid'] ?? 0) > 0), less {{ $money($f['thirteenth_month']['already_paid']) }} already paid @endif
                </td>
            @endif
            <td>
                <strong>Taxable pay</strong><br>{{ $money($slip['taxable']) }}
            </td>
            @if ($employerShare > 0)
                <td>
                    <strong>Your employer also paid</strong><br>
                    SSS {{ $money(($c['sss']['employer'] ?? 0) + ($c['sss']['ec'] ?? 0)) }}, PhilHealth {{ $money($c['philhealth']['employer'] ?? 0) }}, Pag-IBIG {{ $money($c['pagibig']['employer'] ?? 0) }}
                </td>
            @endif
        </tr>
    </table>

    <div class="footer">
        Confidential. This payslip was generated by {{ $company['name'] }}'s payroll and needs no signature. Questions about it go to HR.
    </div>
</body>
</html>
