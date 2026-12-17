<?php

use App\Models\Employee;
use App\Models\Organization;
use App\Models\PayrollRun;
use App\Support\Payroll\PayrollDocuments;
use App\Support\Payroll\PayrollSpreadsheets;
use App\Support\Payroll\TimeRecords;
use App\Support\Tenancy;
use Carbon\CarbonImmutable;
use Illuminate\Testing\TestResponse;
use PhpOffice\PhpSpreadsheet\IOFactory;

/*
| ADR 0122 — daily time records: everybody's days for a pay period, read from
| the attendance Payroll pays from, on screen and as a PDF or Excel file.
|
| A Mon–Fri 08:00–17:00 worker in Manila, the week of Mon 2026-09-14:
|   Mon  in 08:05, lunch 12:00–13:00, out 17:00  (5 minutes late)
|   Tue  in 08:00, out 17:00, no lunch punched
|   Wed  nothing                                  (absent)
|   Thu  in 08:00, lunch 12:00–13:00, out 16:30  (30 minutes under)
|   Fri  in 08:00, out 12:00                      (a morning)
|   Sat, Sun                                      (rest days)
| "Today" is the Monday after, so every day has happened.
*/

const TR_FROM = '2026-09-14';
const TR_TO = '2026-09-20';

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-09-21 09:00', 'Asia/Manila'));
});

function trHr(): void
{
    actingAsUserWith(['payroll.view', 'payroll.manage']);
}

function trWeek(array $attributes = []): Employee
{
    $employee = dayShiftWorker();
    $employee->forceFill(['first_name' => 'Maria', 'middle_name' => null, 'suffix' => null, 'last_name' => 'Santos', 'employee_no' => 'EMP-0042', 'basic_salary' => 30000, 'pay_basis' => 'monthly', 'date_hired' => '2024-01-15', ...$attributes])->save();

    workedDay($employee, '2026-09-14', ['time_in' => '08:05', 'break_start' => '12:00', 'break_end' => '13:00', 'time_out' => '17:00']);
    workedDay($employee, '2026-09-15', ['time_in' => '08:00', 'time_out' => '17:00']);
    workedDay($employee, '2026-09-17', ['time_in' => '08:00', 'break_start' => '12:00', 'break_end' => '13:00', 'time_out' => '16:30']);
    workedDay($employee, '2026-09-18', ['time_in' => '08:00', 'time_out' => '12:00']);

    return $employee->refresh();
}

test('a DTR places each day’s times in the morning and the afternoon, from the attendance Payroll pays from', function () {
    $employee = trWeek();
    $card = app(TimeRecords::class)->forEmployee($employee, TR_FROM, TR_TO);
    [$mon, $tue, $wed, $thu, $fri, $sat] = $card['days'];
    $at = fn (?array $time): ?string => $time['at'] ?? null;

    expect(array_map($at, $mon['times']))->toBe(['am_in' => '08:05', 'am_out' => '12:00', 'pm_in' => '13:00', 'pm_out' => '17:00'])
        ->and($mon['late_minutes'])->toBe(5)
        ->and(array_map($at, $tue['times']))->toBe(['am_in' => '08:00', 'am_out' => null, 'pm_in' => null, 'pm_out' => '17:00'])
        ->and($wed['status'])->toBe('absent')
        ->and($wed['remarks'])->toBe('Absent')
        ->and(array_map($at, $wed['times']))->toBe(['am_in' => null, 'am_out' => null, 'pm_in' => null, 'pm_out' => null])
        ->and($thu['undertime_minutes'])->toBe(30)
        ->and(array_map($at, $thu['times']))->toBe(['am_in' => '08:00', 'am_out' => '12:00', 'pm_in' => '13:00', 'pm_out' => '16:30'])
        ->and(array_map($at, $fri['times']))->toBe(['am_in' => '08:00', 'am_out' => '12:00', 'pm_in' => null, 'pm_out' => null])
        ->and($sat['status'])->toBe('day_off')
        ->and($sat['remarks'])->toBe('Rest day')
        ->and($mon['remarks'])->toContain('Entered by HR')
        ->and($card['schedule'])->toBe('8:00 AM–5:00 PM')
        ->and($card['employee']['employee_no'])->toBe('EMP-0042');

    // The totals are the days' own minutes, as Payroll reads them.
    $records = $employee->attendanceRecords()->whereBetween('work_date', [TR_FROM, TR_TO])->get();

    expect($card['totals'])->toMatchArray([
        'absences' => 1,
        'rest_days' => 2,
        'late_days' => 1,
        'late_minutes' => (int) $records->sum('late_minutes'),
        'undertime_minutes' => (int) $records->sum('undertime_minutes'),
        'worked_minutes' => (int) $records->sum('worked_minutes'),
    ])->and($card['totals']['days_present'])->toBe(4);
});

test('HR reads everybody’s DTR on screen, and opens one person’s days', function () {
    trHr();
    $employee = trWeek();

    $this->get('/payroll/time-records?from='.TR_FROM.'&to='.TR_TO."&employee={$employee->id}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('payroll/time-records')
            ->where('period.from', TR_FROM)
            ->where('period.to', TR_TO)
            ->where('period.label', 'Sep 14 – 20, 2026')
            ->has('people.data', 1)
            ->where('people.data.0.employee.name', $employee->full_name)
            ->where('people.data.0.totals.absences', 1)
            ->has('people.data.0.statuses', 7)
            ->where('stats.late', 1)
            ->where('selected.days.0.times.am_in.at', '08:05')
            ->where('selected.days.3.times.pm_out.at', '16:30'));
});

test('today, clocked in and not out yet, is still going, not a missed clock-out', function () {
    trHr();
    $employee = trWeek();
    workedDay($employee, '2026-09-21', ['time_in' => '08:02']);
    $query = '/payroll/time-records?from='.TR_FROM.'&to=2026-09-21';

    $card = app(TimeRecords::class)->forEmployee($employee, TR_FROM, '2026-09-21');
    $today = collect($card['days'])->last();

    expect($today['status'])->toBe('incomplete')
        ->and($today['is_open'])->toBeTrue()
        ->and($today['remarks'])->toContain('Still clocked in')
        ->and($today['remarks'])->not->toContain('No clock-out')
        ->and($today['times']['am_in']['at'])->toBe('08:02')
        ->and($card['totals']['incomplete_days'])->toBe(0);
    $this->get($query)->assertInertia(fn ($page) => $page->where('stats.incomplete', 0));

    // The next morning it is a clock-out that was missed.
    $this->travelTo(CarbonImmutable::parse('2026-09-22 09:00', 'Asia/Manila'));
    $card = app(TimeRecords::class)->forEmployee($employee, TR_FROM, '2026-09-21');
    $yesterday = collect($card['days'])->last();

    expect($yesterday['is_open'])->toBeFalse()
        ->and($yesterday['remarks'])->toContain('No clock-out')
        ->and($card['totals']['incomplete_days'])->toBe(1);
    $this->get($query)->assertInertia(fn ($page) => $page->where('stats.incomplete', 1));
});

test('dates that make no period fall back to the pay schedule’s current one', function () {
    trHr();

    foreach (['from=2026-02-31&to=2026-03-01', 'from=2026-09-20&to=2026-09-01', 'from=2026-01-01&to=2026-06-30', ''] as $query) {
        $this->get("/payroll/time-records?{$query}")->assertInertia(fn ($page) => $page
            ->where('period.from', '2026-09-16')
            ->where('period.to', '2026-09-30'));
    }
});

test('one person’s DTR downloads as a PDF and as Excel', function () {
    trHr();
    $employee = trWeek();

    $pdf = $this->get("/payroll/time-records/{$employee->id}.pdf?from=".TR_FROM.'&to='.TR_TO);
    $pdf->assertOk()->assertHeader('Content-Type', 'application/pdf');
    expect(str_starts_with($pdf->getContent(), '%PDF'))->toBeTrue()
        ->and($pdf->headers->get('Content-Disposition'))->toContain('dtr-emp-0042-2026-09-14-to-2026-09-20.pdf');

    $xlsx = $this->get("/payroll/time-records/{$employee->id}.xlsx?from=".TR_FROM.'&to='.TR_TO);
    $xlsx->assertOk();
    expect($xlsx->headers->get('Content-Type'))->toContain('spreadsheetml');
});

test('the Excel DTR keeps times and durations as numbers, laid out like the paper', function () {
    $employee = trWeek();
    $cards = app(TimeRecords::class)->for(collect([$employee]), TR_FROM, TR_TO);

    $path = tempnam(sys_get_temp_dir(), 'dtr').'.xlsx';
    $response = TestResponse::fromBaseResponse(app(PayrollSpreadsheets::class)->timeRecordsXlsx($cards, TR_FROM, TR_TO, 'dtr.xlsx'));
    file_put_contents($path, $response->streamedContent());
    $book = IOFactory::load($path);
    @unlink($path);

    $summary = $book->getSheetByName('Summary');
    $sheet = $book->getSheet(1);

    expect($summary->getCell('A4')->getValue())->toBe($employee->full_name)
        ->and($summary->getCell('F4')->getValue())->toBe(1)
        ->and($sheet->getTitle())->toBe($employee->full_name)
        ->and($sheet->getCell('A1')->getValue())->toBe('Daily Time Record')
        ->and($sheet->getCell('C7')->getValue())->toBe('Morning')
        ->and($sheet->getCell('E7')->getValue())->toBe('Afternoon')
        // Monday is row 9: 08:05 in, 12:00 out, 13:00 in, 17:00 out.
        ->and(round($sheet->getCell('C9')->getValue() * 1440))->toBe(485.0)
        ->and(round($sheet->getCell('D9')->getValue() * 1440))->toBe(720.0)
        ->and(round($sheet->getCell('E9')->getValue() * 1440))->toBe(780.0)
        ->and(round($sheet->getCell('F9')->getValue() * 1440))->toBe(1020.0)
        ->and($sheet->getCell('C9')->getStyle()->getNumberFormat()->getFormatCode())->toBe('h:mm AM/PM')
        ->and(round($sheet->getCell('H9')->getValue() * 1440))->toBe(5.0)
        ->and($sheet->getCell('L11')->getValue())->toBe('Absent')
        ->and($sheet->getCell('L14')->getValue())->toBe('Rest day')
        ->and($sheet->getCell('A16')->getValue())->toBe('Total');
});

test('the printed DTR reads as the paper does', function () {
    $employee = trWeek();
    $cards = app(TimeRecords::class)->for(collect([$employee]), TR_FROM, TR_TO);

    $html = view('documents.time-record', [
        'cards' => $cards,
        'period' => TimeRecords::periodLabel(TR_FROM, TR_TO),
        'generated' => 'September 21, 2026',
        'company' => ['name' => 'Acme', 'legal_name' => 'Acme Inc.', 'address' => null, 'phone' => null, 'email' => null, 'logo' => null, 'signatory_name' => 'Ana Cruz', 'signatory_title' => 'HR Manager'],
    ])->render();

    expect($html)->toContain('Daily Time Record')
        ->toContain('Sep 14 – 20, 2026')
        ->toContain('8:05 AM')
        ->toContain('4:30 PM')
        ->toContain('Maria Santos')
        ->toContain('EMP-0042')
        ->toContain('I certify on my honor')
        ->toContain('Ana Cruz')
        ->toContain('Verified as to the prescribed office hours, HR Manager');

    // The whole document renders as a PDF.
    expect(str_starts_with(app(PayrollDocuments::class)->timeRecords($cards, TR_FROM, TR_TO), '%PDF'))->toBeTrue();
});

test('everybody’s DTRs download in one file, and a run’s for its people and dates', function () {
    actingAsUserWith(['payroll.view', 'payroll.manage', 'payroll.approve']);
    $employee = trWeek();
    trWeek(['first_name' => 'Jose', 'last_name' => 'Reyes', 'employee_no' => 'EMP-0043']);

    $this->get('/payroll/time-records/export.pdf?from='.TR_FROM.'&to='.TR_TO)->assertOk()->assertHeader('Content-Type', 'application/pdf');

    $xlsx = $this->get('/payroll/time-records/export.xlsx?from='.TR_FROM.'&to='.TR_TO);
    $path = tempnam(sys_get_temp_dir(), 'dtr').'.xlsx';
    file_put_contents($path, $xlsx->streamedContent());
    expect(IOFactory::load($path)->getSheetCount())->toBe(3);
    @unlink($path);

    $this->post('/payroll/runs', ['kind' => 'regular', 'period_start' => TR_FROM, 'period_end' => TR_TO, 'pay_date' => '2026-09-25', 'employee_ids' => [$employee->id]])->assertRedirect();
    $run = PayrollRun::query()->latest('id')->firstOrFail();

    $this->get("/payroll/runs/{$run->hashid}/time-records.pdf")
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf');
    expect($this->get("/payroll/runs/{$run->hashid}/time-records.xlsx")->headers->get('Content-Disposition'))
        ->toContain(strtolower($run->reference).'-dtr.xlsx');
});

test('a period is checked before anything is written', function () {
    trHr();
    $employee = trWeek();

    $this->get("/payroll/time-records/{$employee->id}.pdf?from=2026-09-20&to=2026-09-14")->assertSessionHasErrors('to');
    $this->get("/payroll/time-records/{$employee->id}.pdf?from=2026-01-01&to=2026-06-30")->assertSessionHasErrors('to');
    $this->get("/payroll/time-records/{$employee->id}.xlsx")->assertSessionHasErrors(['from', 'to']);
});

test('time records are HR’s: nobody else reads them, and nobody reads another company’s', function () {
    actingAsUserWith(['payroll.view-own']);
    $employee = trWeek();

    $this->get('/payroll/time-records')->assertForbidden();
    $this->get("/payroll/time-records/{$employee->id}.pdf?from=".TR_FROM.'&to='.TR_TO)->assertForbidden();
    $this->get('/payroll/time-records/export.xlsx?from='.TR_FROM.'&to='.TR_TO)->assertForbidden();

    $theirs = app(Tenancy::class)->runFor(Organization::factory()->create(), fn () => Employee::factory()->create());

    trHr();
    $this->get("/payroll/time-records/{$theirs->id}.pdf?from=".TR_FROM.'&to='.TR_TO)->assertNotFound();
});
