{{-- Daily time records (ADR 0122), drawn by PayrollDocuments from TimeRecords: a page per person. --}}
@php
    $time = function (?array $t): string {
        if ($t === null) {
            return '';
        }

        $offset = $t['day_offset'] === 0 ? '' : '<sup>'.($t['day_offset'] > 0 ? '+' : '−').abs($t['day_offset']).'</sup>';

        return e(\App\Support\Payroll\TimeRecords::twelveHour($t['minute'])).$offset;
    };
    $hm = fn (int $minutes): string => \App\Support\Payroll\TimeRecords::duration($minutes);
    $plural = fn (int $n, string $word): string => $n.' '.($n === 1 ? $word : str($word)->plural());
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Daily time record — {{ $period }}</title>
    @include('documents.styles')
    <style>
        @page { margin: 9mm 11mm 9mm 11mm; }
        body { font-size: 7.5pt; line-height: 1.25; }
        .rule { margin: 4px 0 6px; }
        .letterhead-name { font-size: 11.5pt; }
        .letterhead-logo img { max-width: 40px; max-height: 40px; }
        .letterhead-logo { width: 48px; }
        .card { page-break-after: always; }
        .card.last { page-break-after: auto; }

        .head { width: 100%; border-collapse: collapse; margin-bottom: 4px; }
        .head td { padding: 0; vertical-align: bottom; }
        h1 { font-size: 14pt; margin: 0; }
        .period { text-align: right; font-size: 9pt; font-weight: bold; }
        .period span { display: block; font-size: 7pt; font-weight: normal; color: #4a5a78; }

        .person { width: 100%; border-collapse: collapse; margin-bottom: 6px; border-top: 1px solid #c9d1e0; border-bottom: 1px solid #c9d1e0; }
        .person td { padding: 3px 8px 3px 0; vertical-align: top; line-height: 1.2; }
        .label { display: block; color: #6b7a95; font-size: 6.5pt; }
        .person strong { font-size: 9pt; }

        table.dtr { width: 100%; border-collapse: collapse; }
        table.dtr th, table.dtr td { border: 0.75px solid #c9d1e0; padding: 1.3px 3px; vertical-align: middle; line-height: 1.12; }
        table.dtr th { background: #eef2f8; color: #24365c; font-size: 6.5pt; font-weight: bold; text-align: center; padding: 2px 3px; }
        table.dtr th.group { border-bottom-color: #9fb0cc; }
        table.dtr td.t, table.dtr td.n { text-align: right; white-space: nowrap; }
        table.dtr td.t { width: 10%; }
        table.dtr td.n { width: 5.8%; }
        table.dtr td.d { width: 6.6%; white-space: nowrap; }
        table.dtr td.d .wd { color: #6b7a95; font-size: 6.5pt; }
        table.dtr td.r { font-size: 6.4pt; color: #24365c; }
        table.dtr sup { font-size: 5pt; color: #6b7a95; }
        tr.off td { background: #f4f6fa; color: #6b7a95; }
        tr.future td { color: #a3afc4; }
        td.absent { color: #8a2432 !important; font-weight: bold; }
        td.flag { color: #8a4b00; }
        table.dtr tfoot td { font-weight: bold; background: #eef2f8; border-top: 1.25px solid #0F2044; }

        .summary { width: 100%; border-collapse: collapse; margin-top: 5px; }
        .summary td { padding: 2px 10px 2px 0; vertical-align: top; font-size: 7pt; color: #4a5a78; line-height: 1.2; }
        .summary strong { display: block; font-size: 9pt; color: #0F2044; }

        .certify { margin: 7px 0 0; font-size: 7pt; color: #24365c; }
        .signatures { width: 100%; border-collapse: collapse; margin-top: 20px; }
        .signatures td { width: 50%; padding: 0 18px 0 0; vertical-align: top; font-size: 7pt; color: #4a5a78; }
        .signatures .line { border-top: 1px solid #0F2044; padding-top: 3px; }
        .signatures .who { color: #0F2044; font-weight: bold; font-size: 7.6pt; }
        .note { margin: 6px 0 0; font-size: 6.2pt; color: #6b7a95; line-height: 1.25; }
    </style>
</head>
<body>
@foreach ($cards as $card)
    @php
        $e = $card['employee'];
        $t = $card['totals'];
    @endphp
    <div class="card {{ $loop->last ? 'last' : '' }}">
        @include('documents.letterhead')

        <table class="head">
            <tr>
                <td><h1>Daily Time Record</h1></td>
                <td class="period">{{ $period }}<span>{{ $plural(count($card['days']), 'day') }}</span></td>
            </tr>
        </table>

        <table class="person">
            <tr>
                <td style="width:34%"><span class="label">Name</span><strong>{{ $e['name'] }}</strong></td>
                <td style="width:16%"><span class="label">Employee no.</span>{{ $e['employee_no'] ?: '—' }}</td>
                <td style="width:22%"><span class="label">Department and position</span>{{ $e['department'] ?: '—' }}@if ($e['position'])<br>{{ $e['position'] }}@endif</td>
                <td style="width:28%"><span class="label">Regular hours</span>{{ $card['schedule'] ?? 'No shift set' }}</td>
            </tr>
        </table>

        <table class="dtr">
            <thead>
                <tr>
                    <th rowspan="2">Day</th>
                    <th colspan="2" class="group">Morning</th>
                    <th colspan="2" class="group">Afternoon</th>
                    <th colspan="4" class="group">Hours and minutes</th>
                    <th rowspan="2">Remarks</th>
                </tr>
                <tr>
                    <th>Arrival</th>
                    <th>Departure</th>
                    <th>Arrival</th>
                    <th>Departure</th>
                    <th>Worked</th>
                    <th>Late</th>
                    <th>Under&shy;time</th>
                    <th>Over&shy;time</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($card['days'] as $day)
                    @php
                        $off = in_array($day['status'], ['day_off', 'holiday'], true);
                    @endphp
                    <tr class="{{ $day['is_future'] ? 'future' : ($off ? 'off' : '') }}">
                        <td class="d">{{ $day['day'] }} <span class="wd">{{ $day['weekday'] }}</span></td>
                        <td class="t">{!! $time($day['times']['am_in']) !!}</td>
                        <td class="t">{!! $time($day['times']['am_out']) !!}</td>
                        <td class="t">{!! $time($day['times']['pm_in']) !!}</td>
                        <td class="t">{!! $time($day['times']['pm_out']) !!}</td>
                        <td class="n">{{ $hm($day['worked_minutes']) }}</td>
                        <td class="n {{ $day['late_minutes'] > 0 ? 'flag' : '' }}">{{ $hm($day['late_minutes']) }}</td>
                        <td class="n {{ $day['undertime_minutes'] > 0 ? 'flag' : '' }}">{{ $hm($day['undertime_minutes']) }}</td>
                        <td class="n">{{ $hm($day['overtime_minutes']) }}</td>
                        <td class="r {{ $day['status'] === 'absent' ? 'absent' : '' }}">{{ $day['is_future'] ? 'Not yet' : $day['remarks'] }}</td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="5">Total</td>
                    <td class="n">{{ $hm($t['worked_minutes']) ?: '0:00' }}</td>
                    <td class="n">{{ $hm($t['late_minutes']) ?: '0:00' }}</td>
                    <td class="n">{{ $hm($t['undertime_minutes']) ?: '0:00' }}</td>
                    <td class="n">{{ $hm($t['overtime_minutes']) ?: '0:00' }}</td>
                    <td></td>
                </tr>
            </tfoot>
        </table>

        <table class="summary">
            <tr>
                <td><strong>{{ $t['days_present'] }}</strong>{{ $t['days_present'] === 1 ? 'day' : 'days' }} present</td>
                <td><strong>{{ $t['absences'] }}</strong>{{ $t['absences'] === 1 ? 'absence' : 'absences' }}</td>
                <td><strong>{{ $t['leave_days'] }}</strong>{{ $t['leave_days'] === 1 ? 'day' : 'days' }} on leave</td>
                <td><strong>{{ $t['late_days'] }}</strong>{{ $t['late_days'] === 1 ? 'time' : 'times' }} late</td>
                <td><strong>{{ $hm($t['approved_overtime_minutes']) ?: '0:00' }}</strong>overtime approved{{ $t['overtime_minutes'] > $t['approved_overtime_minutes'] ? ', of '.$hm($t['overtime_minutes']) : '' }}</td>
                @if ($t['incomplete_days'] > 0)
                    <td><strong>{{ $t['incomplete_days'] }}</strong>without a clock-out</td>
                @endif
            </tr>
        </table>

        <p class="certify">
            I certify on my honor that the above is a true and correct report of the hours of work performed,
            a record of which was made daily at the time of arrival and departure from the office.
        </p>

        <table class="signatures">
            <tr>
                <td>
                    <div class="line"><span class="who">{{ $e['name'] }}</span><br>Employee's signature</div>
                </td>
                <td>
                    <div class="line">
                        <span class="who">{{ $company['signatory_name'] ?: ' ' }}</span><br>
                        Verified as to the prescribed office hours{{ $company['signatory_title'] ? ', '.$company['signatory_title'] : '' }}
                    </div>
                </td>
            </tr>
        </table>

        <p class="note">
            Morning and afternoon are the two halves of the shift, split at its lunch break (at noon when there is no shift).
            Times are on {{ $card['timezone'] ? 'the '.$card['timezone'].' clock' : 'the company’s clock' }}; a small +1 marks a time on the next day.
            Worked, late, undertime and overtime are hours and minutes, as attendance recorded them.
            Generated by {{ $company['name'] }} on {{ $generated }}.
        </p>
    </div>
@endforeach
</body>
</html>
