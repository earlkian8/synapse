<?php

use App\Support\Payroll\TimeRecords;

/*
| ADR 0122 — how a day's punches land in the DTR's four columns. Minutes are
| counted from the work date's midnight: 480 is 8:00 AM, 1020 is 5:00 PM.
*/

function trPunches(array $pairs): array
{
    return array_map(fn (array $p): array => ['type' => $p[0], 'minute' => $p[1]], $pairs);
}

test('punches become the stretches on the clock, a break ending one and starting the next', function () {
    expect(TimeRecords::sessions(trPunches([
        ['clock_in', 485], ['break_start', 720], ['break_end', 780], ['clock_out', 1020],
    ])))->toBe([[485, 720], [780, 1020]]);
});

test('a day still open has a stretch with no end, and a punch out of turn is passed over', function () {
    expect(TimeRecords::sessions(trPunches([['clock_in', 480], ['clock_in', 490]])))->toBe([[480, null]])
        ->and(TimeRecords::sessions(trPunches([['clock_out', 470], ['clock_in', 480], ['clock_out', 600]])))->toBe([[480, 600]]);
});

test('a day with times but no punches is one stretch from its clock-in to its clock-out', function () {
    expect(TimeRecords::sessions([], 480, 1020))->toBe([[480, 1020]])
        ->and(TimeRecords::sessions([]))->toBe([]);
});

test('a lunch break splits the day into its morning and its afternoon', function () {
    expect(TimeRecords::split([[485, 720], [780, 1020]], 750))->toBe([
        'am_in' => 485, 'am_out' => 720, 'pm_in' => 780, 'pm_out' => 1020, 'breaks' => [],
    ]);
});

test('a day worked straight through arrives in the morning and leaves in the afternoon', function () {
    expect(TimeRecords::split([[480, 1020]], 750))->toBe([
        'am_in' => 480, 'am_out' => null, 'pm_in' => null, 'pm_out' => 1020, 'breaks' => [],
    ]);
});

test('a morning half day stays in the morning, an afternoon one in the afternoon', function () {
    expect(TimeRecords::split([[480, 720]], 750))->toMatchArray(['am_in' => 480, 'am_out' => 720, 'pm_in' => null, 'pm_out' => null])
        ->and(TimeRecords::split([[780, 1020]], 750))->toMatchArray(['am_in' => null, 'am_out' => null, 'pm_in' => 780, 'pm_out' => 1020]);
});

test('the break nearest the split is lunch; a coffee break is named instead', function () {
    $split = TimeRecords::split([[480, 600], [615, 720], [780, 1020]], 750);

    expect($split)->toMatchArray(['am_in' => 480, 'am_out' => 720, 'pm_in' => 780, 'pm_out' => 1020])
        ->and($split['breaks'])->toBe([[600, 615]]);
});

test('a forgotten clock-out leaves the afternoon departure empty', function () {
    expect(TimeRecords::split([[480, 720], [780, null]], 750))->toMatchArray(['am_out' => 720, 'pm_in' => 780, 'pm_out' => null])
        ->and(TimeRecords::split([[480, null]], 750))->toMatchArray(['am_in' => 480, 'pm_out' => null]);
});

test('the split is the middle of the lunch gap, the middle of a one-piece shift, or noon', function () {
    expect(TimeRecords::splitPoint([[480, 720], [780, 1020]]))->toBe(750)
        ->and(TimeRecords::splitPoint([[480, 1020]]))->toBe(750)
        ->and(TimeRecords::splitPoint([]))->toBe(720);
});

test('a night shift runs on into the next day, and its times carry the day', function () {
    $shift = TimeRecords::shiftSegments([['start' => '22:00', 'end' => '06:00']]);

    expect($shift)->toBe([[1320, 1800]])
        ->and(TimeRecords::splitPoint($shift))->toBe(1560)
        ->and(TimeRecords::shiftSegments([['start' => '20:00', 'end' => '23:00'], ['start' => '00:00', 'end' => '04:00']]))->toBe([[1200, 1380], [1440, 1680]])
        ->and(TimeRecords::clock(1800))->toBe(['at' => '06:00', 'day_offset' => 1, 'minute' => 1800])
        ->and(TimeRecords::clock(-30))->toBe(['at' => '23:30', 'day_offset' => -1, 'minute' => -30]);
});

test('times read as a person would write them', function () {
    expect(TimeRecords::twelveHour(485))->toBe('8:05 AM')
        ->and(TimeRecords::twelveHour(720))->toBe('12:00 PM')
        ->and(TimeRecords::twelveHour(0))->toBe('12:00 AM')
        ->and(TimeRecords::twelveHour(1800))->toBe('6:00 AM')
        ->and(TimeRecords::duration(485))->toBe('8:05')
        ->and(TimeRecords::duration(0))->toBe('');
});
