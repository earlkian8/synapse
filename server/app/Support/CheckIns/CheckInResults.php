<?php

namespace App\Support\CheckIns;

use App\Models\CheckIn;
use App\Models\Department;
use App\Models\Employee;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * What HR may know from check-ins (ADR 0102): results for groups, never a person.
 *
 * **Read over a window** (ADR 0120): a day, a week, two weeks, a month or a quarter,
 * whatever the rhythm. A check-in belongs to the window its period starts in.
 *
 * **Each person counts once.** Within a window, a person's answers are averaged
 * first, then the group's people are. Somebody who checks in every day weighs no
 * more than somebody who checks in once, and the bar below counts people, not
 * answers — five answers from one person are not a group of five.
 *
 * **A group is shown only with at least {@see self::MIN_GROUP} people.** Below
 * that, a group's average says too much about each person in it. The mood and the
 * five other measures are held to it separately: under a rhythm shorter than a
 * month the five come only with a person's first check-in of the month, so a week
 * can show a team's mood without enough of them having said how engaged they are.
 *
 * **Hidden groups cannot be worked out by subtraction.** The company's result is
 * shown, and so are the departments that clear the bar, so a single hidden
 * department would be the company minus the rest. Hidden departments are therefore
 * pooled into "Other teams", shown as one group only when the pool itself has
 * {@see self::MIN_GROUP} people. When the pool has some people but fewer, the
 * smallest shown department is hidden into it too, until the pool clears the bar
 * or nothing is left to show — complementary suppression, as statistical offices
 * do. The five measures are pooled the same way, starting from the mood's pool, so
 * a department shows them only when it shows its mood.
 *
 * Every figure is a count, a share or a mean over a group. Nothing here returns a
 * row, an employee or an answer.
 */
final class CheckInResults
{
    /** The fewest people a group's results are shown for. Not configurable. */
    public const MIN_GROUP = 5;

    /** The measures only a full check-in answers. */
    private const FULL_MEASURES = ['satisfaction', 'engagement', 'leave_share'];

    /**
     * One window's results: the company's, then each department's.
     *
     * @return array{window: string, period: string, period_end: string, period_label: string, company: array<string, mixed>, departments: list<array<string, mixed>>, others: array<string, mixed>|null}
     */
    public function period(CarbonImmutable $start, string $window = CheckInRhythm::MONTHLY): array
    {
        $start = CheckInRhythm::startOf($window, $start);
        $end = CheckInRhythm::endOf($window, $start);
        $people = $this->people($start, $end);
        $active = Employee::query()->where('employment_status', 'active')->count();
        $headcounts = Employee::query()->where('employment_status', 'active')
            ->selectRaw('department_id, count(*) as people')->groupBy('department_id')
            ->pluck('people', 'department_id');

        $byDepartment = $people->groupBy(fn (array $person): string => (string) ($person['department_id'] ?? ''));
        [$shown, $pool] = $this->suppress($byDepartment);

        // The five measures, from the full check-ins of the departments that show
        // their mood; the rest start in the pool, which grows as the mood's did.
        $fullOf = fn (Collection $group): Collection => $group->where('full', true)->values();
        [$fullShown, $fullPool] = $this->suppress(
            collect($shown)->map($fullOf),
            $fullOf($pool),
        );

        $names = Department::query()->whereIn('id', array_filter(array_keys($shown)))->pluck('name', 'id');

        $departments = [];
        foreach ($shown as $id => $group) {
            $departments[] = [
                'id' => $id === '' ? null : (int) $id,
                'name' => $id === '' ? 'No department' : ($names[$id] ?? 'Department'),
                // `pluck` keys the people with no department by ''.
                'people' => (int) ($headcounts[$id] ?? 0),
            ] + $this->summarise($group, $fullOf($group), fullAllowed: isset($fullShown[$id]));
        }
        usort($departments, fn (array $a, array $b): int => strcmp($a['name'], $b['name']));

        return [
            'window' => $window,
            'period' => $start->toDateString(),
            'period_end' => $end->toDateString(),
            'period_label' => CheckInRhythm::label($window, $start),
            'company' => ['people' => $active] + $this->summarise($people, $fullOf($people)),
            'departments' => $departments,
            'others' => $pool->isEmpty() && $fullPool->isEmpty() ? null : $this->summarise($pool, $fullPool, always: true) + [
                // The teams pooled for their mood, and those pooled for the five measures alone.
                'teams' => $byDepartment->count() - count($shown) + count(array_diff_key($shown, $fullShown)),
            ],
        ];
    }

    /**
     * The company's results window by window, oldest first, ending with the one
     * `$through` falls in.
     *
     * @return list<array<string, mixed>>
     */
    public function trend(CarbonImmutable $through, string $window = CheckInRhythm::MONTHLY, ?int $count = null): array
    {
        $windows = array_reverse(CheckInRhythm::recent($window, $through, $count ?? CheckInRhythm::span($window)));
        $from = $windows[0];
        $to = CheckInRhythm::endOf($window, end($windows));
        $rows = $this->rows($from, $to);

        return array_map(function (CarbonImmutable $start) use ($window, $rows): array {
            $end = CheckInRhythm::endOf($window, $start);
            $people = $this->collapse($rows->filter(fn (array $row): bool => $row['period'] >= $start->toDateString() && $row['period'] <= $end->toDateString()));

            return [
                'period' => $start->toDateString(),
                'period_label' => CheckInRhythm::label($window, $start),
                'short_label' => CheckInRhythm::shortLabel($window, $start),
            ] + $this->summarise($people, $people->where('full', true)->values());
        }, $windows);
    }

    /**
     * Each department's most recent shown result within the last `$months` months
     * (newest first) — what the attrition model reads as the climate around a person
     * (ADR 0102). Read over calendar months whatever the rhythm (ADR 0120), and only
     * where the month showed all three of mood, engagement and the share thinking of
     * leaving, under the same rules as the screen, so the model is never given a
     * figure HR could not already see.
     *
     * @return array<int, array{period: string, mood: float, engagement: float, leave_share: float, answers: int}>
     */
    public function teamClimate(int $months = 3): array
    {
        $climate = [];

        foreach (CheckInRhythm::recent(CheckInRhythm::MONTHLY, CheckInPeriod::today(), $months) as $month) {
            foreach ($this->period($month)['departments'] as $department) {
                if ($department['id'] === null || isset($climate[$department['id']]) || ! $department['shown'] || ! ($department['full_shown'] ?? false)) {
                    continue;
                }

                $climate[$department['id']] = [
                    'period' => $month->toDateString(),
                    'mood' => $department['mood'],
                    'engagement' => $department['engagement'],
                    'leave_share' => $department['leave_share'],
                    'answers' => $department['answers'],
                ];
            }
        }

        return $climate;
    }

    /**
     * A group's figures — or only how many people answered, when they are too few
     * to show. The five measures come from `$full`, the group's people who gave
     * them, held to the same bar, and shown only when `$fullAllowed` (a department
     * whose five were pooled keeps its count and no more). With `$always`, the
     * five are summarised even when the mood is too few to show: the pool, whose
     * five may include teams that show their mood.
     *
     * @param  Collection<int, array<string, mixed>>  $people
     * @param  Collection<int, array<string, mixed>>  $full
     * @return array<string, mixed>
     */
    private function summarise(Collection $people, Collection $full, bool $fullAllowed = true, bool $always = false): array
    {
        $answers = $people->count();

        if ($answers < self::MIN_GROUP && ! $always) {
            return ['answers' => $answers, 'shown' => false];
        }

        $summary = $answers < self::MIN_GROUP
            ? ['answers' => $answers, 'shown' => false]
            : [
                'answers' => $answers,
                'shown' => true,
                'mood' => round((float) $people->avg('mood'), 2),
                // How many people's mood rounds to each step, 1 (rough) to 5 (great).
                'moods' => array_map(fn (int $m): int => $people->filter(fn (array $p): bool => (int) round($p['mood']) === $m)->count(), range(1, 5)),
            ];

        $fullAnswers = $full->count();
        $summary['full_answers'] = $fullAnswers;
        $summary['full_shown'] = $fullAllowed && $fullAnswers >= self::MIN_GROUP;

        if ($summary['full_shown']) {
            $summary['satisfaction'] = round((float) $full->avg('satisfaction'), 2);
            $summary['engagement'] = round((float) $full->avg('engagement'), 2);
            $summary['leave_share'] = round($full->filter(fn (array $p): bool => $p['leave_thoughts'] >= CheckInQuestions::LEAVE_THOUGHTS_OFTEN)->count() / $fullAnswers, 4);
        }

        return $summary;
    }

    /**
     * Split groups into those shown and the pooled rest, so that no hidden group can
     * be recovered as a difference (see the class comment). `$pool` is what is
     * already hidden before these groups are looked at.
     *
     * @param  Collection<string, Collection<int, array<string, mixed>>>  $groups
     * @param  Collection<int, array<string, mixed>>|null  $pool
     * @return array{0: array<string, Collection<int, array<string, mixed>>>, 1: Collection<int, array<string, mixed>>}
     */
    private function suppress(Collection $groups, ?Collection $pool = null): array
    {
        $shown = $groups->filter(fn (Collection $g): bool => $g->count() >= self::MIN_GROUP)->sortBy(fn (Collection $g): int => $g->count());
        $pool = ($pool ?? collect())->concat($groups->reject(fn (Collection $g): bool => $g->count() >= self::MIN_GROUP)->flatten(1));

        while ($pool->isNotEmpty() && $pool->count() < self::MIN_GROUP && $shown->isNotEmpty()) {
            $smallest = $shown->keys()->first();
            $pool = $pool->concat($shown->pull($smallest));
        }

        // Nothing left shown means the company figure alone covers the pool: fine.
        return [$shown->all(), $pool->values()];
    }

    /**
     * The people who answered within a window, each once: their mood averaged over
     * every check-in, the five measures over their full ones, and the department of
     * their latest. The employee id is used to tell people apart and goes no
     * further.
     *
     * @return Collection<int, array{department_id: int|null, mood: float, full: bool, satisfaction: float|null, engagement: float|null, leave_thoughts: float|null}>
     */
    private function people(CarbonImmutable $from, CarbonImmutable $through): Collection
    {
        return $this->collapse($this->rows($from, $through));
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $rows
     * @return Collection<int, array{department_id: int|null, mood: float, full: bool, satisfaction: float|null, engagement: float|null, leave_thoughts: float|null}>
     */
    private function collapse(Collection $rows): Collection
    {
        return $rows->groupBy('employee_id')->map(function (Collection $own): array {
            $full = $own->where('full', true);
            $latest = $own->sortBy('submitted_at')->last();

            return [
                'department_id' => $latest['department_id'],
                'mood' => (float) $own->avg('mood'),
                'full' => $full->isNotEmpty(),
                'satisfaction' => $full->isEmpty() ? null : (float) $full->avg('satisfaction'),
                'engagement' => $full->isEmpty() ? null : (float) $full->avg(fn (array $r): float => ($r['energy'] + $r['enthusiasm'] + $r['immersion']) / 3),
                'leave_thoughts' => $full->isEmpty() ? null : (float) $full->avg('leave_thoughts'),
            ];
        })->values();
    }

    /**
     * The check-ins whose periods start in a range, as plain arrays (no names, no
     * notes). The employee id only groups a person's own answers.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function rows(CarbonImmutable $from, CarbonImmutable $through): Collection
    {
        return CheckIn::query()
            ->whereBetween('period', [$from->toDateString(), $through->toDateString()])
            ->get(['employee_id', 'period', 'full', 'department_id', 'mood', 'satisfaction', 'energy', 'enthusiasm', 'immersion', 'leave_thoughts', 'submitted_at'])
            ->map(fn (CheckIn $c): array => [
                'employee_id' => $c->employee_id,
                'period' => $c->period->toDateString(),
                'full' => (bool) $c->full,
                'department_id' => $c->department_id,
                'mood' => $c->mood,
                'satisfaction' => $c->satisfaction,
                'energy' => $c->energy,
                'enthusiasm' => $c->enthusiasm,
                'immersion' => $c->immersion,
                'leave_thoughts' => $c->leave_thoughts,
                'submitted_at' => $c->submitted_at?->toIso8601String(),
            ]);
    }
}
