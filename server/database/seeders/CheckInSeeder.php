<?php

namespace Database\Seeders;

use App\Models\CheckIn;
use App\Models\CheckInPulse;
use App\Models\Employee;
use App\Support\CheckIns\CheckInPeriod;
use App\Support\CheckIns\CheckInPulseQuestions;
use App\Support\CheckIns\CheckInRhythm;
use App\Support\OrganizationClock;
use App\Support\Tenancy;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;

/**
 * Demo mood check-ins (ADR 0102): a year of monthly answers, so the results screen,
 * its trend and the year of faces have something to read. Each department has its
 * own climate and drift (one steadily brighter, one sinking), each person varies
 * around it, and about one in four skip a month. This month is part-answered, and
 * the mobile demo employee still has theirs to do, so the Home prompt shows. Written
 * directly, as a past month would have been: no notification is sent. Idempotent.
 *
 * The quarterly questions (ADR 0115) for last quarter and this one, leaning with each
 * team's climate: about three in four answered last quarter and half so far this
 * quarter, now and then skipping a question. The mobile demo employee has this
 * quarter's still to answer, so their check-in asks them.
 */
class CheckInSeeder extends Seeder
{
    public function run(): void
    {
        if (CheckIn::query()->exists()) {
            return;
        }

        mt_srand(1102);
        // A year of monthly check-ins: the demo company keeps the default rhythm.
        $periods = array_reverse(CheckInRhythm::recent(CheckInRhythm::MONTHLY, CheckInPeriod::today(), 12));
        $current = CheckInPeriod::month();
        $employees = Employee::query()->where('employment_status', 'active')->get(['id', 'department_id', 'email']);

        // Each department: where its mood sits, and which way it is going.
        $climate = $employees->pluck('department_id')->unique()->mapWithKeys(fn (?int $id): array => [
            (string) $id => ['base' => 2.9 + mt_rand(0, 110) / 100, 'drift' => (mt_rand(-6, 6)) / 100],
        ]);

        $rows = [];
        foreach ($periods as $month => $period) {
            $isCurrent = $period->equalTo($current);

            foreach ($employees as $employee) {
                $skip = $isCurrent ? 45 : 25;
                if (mt_rand(1, 100) <= $skip || ($isCurrent && $employee->email === DatabaseSeeder::MOBILE_EMPLOYEE_EMAIL)) {
                    continue;
                }

                $team = $climate[(string) $employee->department_id];
                $mood = $this->clamp($team['base'] + $team['drift'] * $month + $this->noise(0.9), 1, 5);
                // The other answers lean with the mood, never exactly.
                $engagement = $this->clamp(($mood - 1) * 1.3 + 0.8 + $this->noise(1.0), 0, 6);
                $rows[] = [
                    'organization_id' => app(Tenancy::class)->id(),
                    'employee_id' => $employee->id,
                    'department_id' => $employee->department_id,
                    'period' => $period->toDateString(),
                    'mood' => $mood,
                    'satisfaction' => $this->clamp($mood + $this->noise(0.8), 1, 5),
                    'energy' => $this->clamp($engagement + $this->noise(0.7), 0, 6),
                    'enthusiasm' => $this->clamp($engagement + $this->noise(0.6), 0, 6),
                    'immersion' => $this->clamp($engagement + $this->noise(0.8), 0, 6),
                    'leave_thoughts' => $this->clamp(6 - $mood + $this->noise(0.9), 1, 5),
                    'note' => null,
                    'submitted_at' => $period->addDays(mt_rand(0, $isCurrent ? max(0, (int) now()->format('j') - 1) : 25))->setTime(mt_rand(8, 21), mt_rand(0, 59)),
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
            }
        }

        foreach (array_chunk($rows, 500) as $chunk) {
            CheckIn::query()->insert($chunk);
        }

        $this->pulses($employees, $climate);
    }

    /**
     * @param  iterable<Employee>  $employees
     * @param  Collection<string, array{base: float, drift: float}>  $climate
     */
    private function pulses(iterable $employees, $climate): void
    {
        $quarter = CheckInPeriod::quarter();
        $today = CarbonImmutable::parse(OrganizationClock::today());
        $rows = [];

        foreach ([$quarter->subMonthsNoOverflow(3), $quarter] as $q) {
            $isCurrent = $q->equalTo($quarter);

            foreach ($employees as $employee) {
                if (mt_rand(1, 100) <= ($isCurrent ? 50 : 25) || ($isCurrent && $employee->email === DatabaseSeeder::MOBILE_EMPLOYEE_EMAIL)) {
                    continue;
                }

                // How the job feels to them: their team's mood, and their own.
                $feel = $climate[(string) $employee->department_id]['base'] + $this->noise(1.2);
                $low = fn (float $spread): int => $this->clamp((5 - $feel) / 2 + $this->noise($spread), 0, 2);
                $high = fn (float $spread): int => $this->clamp(($feel - 1) / 2 + $this->noise($spread), 0, 2);
                $answers = [
                    'job_security' => (int) ($feel + $this->noise(1.0) > 3.2),
                    'work_life_balance' => $high(0.8),
                    'exhaustion' => $low(0.8),
                    'physical_stress' => $low(1.1),
                    'commitment' => $high(0.7),
                    'deserved_promotion' => (int) ($feel + $this->noise(1.2) > 3.4),
                    'environment_satisfaction' => $high(0.9),
                    'training_useful' => (int) (mt_rand(1, 100) <= 70),
                ];
                // Now and then a question is skipped.
                foreach (CheckInPulseQuestions::keys() as $key) {
                    if (mt_rand(1, 100) <= 5) {
                        $answers[$key] = null;
                    }
                }

                $answered = $isCurrent ? $q->addDays(mt_rand(0, max(0, (int) $q->diffInDays($today)))) : $q->addDays(mt_rand(0, 80));
                $rows[] = $answers + [
                    'organization_id' => app(Tenancy::class)->id(),
                    'employee_id' => $employee->id,
                    'quarter' => $q->toDateString(),
                    'period' => $answered->startOfMonth()->toDateString(),
                    'submitted_at' => $answered->setTime(mt_rand(8, 21), mt_rand(0, 59)),
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
            }
        }

        foreach (array_chunk($rows, 500) as $chunk) {
            CheckInPulse::query()->insert($chunk);
        }
    }

    private function noise(float $spread): float
    {
        return (mt_rand(-100, 100) / 100) * $spread;
    }

    private function clamp(float $value, int $min, int $max): int
    {
        return (int) max($min, min($max, round($value)));
    }
}
