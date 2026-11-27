<?php

namespace App\Support\Setup;

use App\Models\AttendancePolicy;
use App\Models\AwardType;
use App\Models\Department;
use App\Models\Holiday;
use App\Models\KpiCriterion;
use App\Models\LeaveType;
use App\Models\OffboardingProgram;
use App\Models\OnboardingProgram;
use App\Models\RatingScale;
use App\Models\RecruitmentPipeline;
use App\Models\ReviewTemplate;
use App\Models\WorkSchedule;
use App\Support\Attendance\AttendancePolicySettings;
use App\Support\Attendance\SchedulePatternWriter;
use App\Support\Tenancy;
use Illuminate\Support\Facades\DB;

/**
 * Writes what a company settled on in the setup wizard into its tenant.
 *
 * Everything here takes a definition from {@see SetupDefinition} rather than a
 * blueprint key or a request body, so adopting one of the offers and designing
 * something from nothing land through exactly the same code — which is what
 * makes a bespoke pipeline a first-class pipeline rather than a lesser one.
 *
 * Every method is idempotent against what the company already has: a code or a
 * name that exists is left alone rather than duplicated, so re-running a wizard
 * step (a double submit, a second owner walking it) cannot produce two
 * "Vacation Leave"s. That also means a company that half-configured a module by
 * hand can still finish the rest here.
 *
 * The tenant is whatever `BelongsToOrganization` stamps, so callers bind it the
 * usual way and never pass an organisation in.
 */
class SetupInstaller
{
    /**
     * Create the given departments, each with the positions it was defined
     * with. Returns how many of each were new — the counts the wizard reports
     * back. A department that already exists is left alone, its positions too.
     *
     * @param  list<array{name: string, code: string, description: string|null, positions?: list<string>}>  $definitions
     * @return array{departments: int, positions: int}
     */
    public static function departments(array $definitions): array
    {
        $created = ['departments' => 0, 'positions' => 0];

        foreach ($definitions as $definition) {
            // The per-tenant unique index on `code` ignores archived rows, so ask
            // the same question it does rather than `firstOrCreate` on a value a
            // trashed department may still hold.
            if (Department::where('code', $definition['code'])->exists()) {
                continue;
            }

            $department = Department::create([
                'name' => $definition['name'],
                'code' => $definition['code'],
                'description' => $definition['description'],
            ]);

            $created['departments']++;

            foreach ($definition['positions'] ?? [] as $title) {
                $department->positions()->create(['title' => $title]);
                $created['positions']++;
            }
        }

        return $created;
    }

    /**
     * Create the given kinds of leave, each with the entitlement and policy it
     * was defined with.
     *
     * @param  list<array<string, mixed>>  $definitions
     */
    public static function leaveTypes(array $definitions): int
    {
        $created = 0;

        foreach ($definitions as $definition) {
            if (LeaveType::where('code', $definition['code'])->exists()) {
                continue;
            }

            LeaveType::create([
                'name' => $definition['name'],
                'code' => $definition['code'],
                'description' => $definition['description'],
                'color' => $definition['color'],
                'default_days' => $definition['default_days'],
                'is_paid' => $definition['is_paid'],
                'allow_half_day' => $definition['allow_half_day'],
                'requires_approval' => $definition['requires_approval'],
                'is_active' => true,
            ]);

            $created++;
        }

        return $created;
    }

    /**
     * Put the given holidays on the company calendar. A holiday already there by
     * name is left alone — the company may have moved it to the date a
     * proclamation named.
     *
     * @param  list<array{name: string, date: string, type: string, is_recurring: bool}>  $definitions
     */
    public static function holidays(array $definitions): int
    {
        $created = 0;

        foreach ($definitions as $definition) {
            if (Holiday::where('name', $definition['name'])->exists()) {
                continue;
            }

            Holiday::create($definition);

            $created++;
        }

        return $created;
    }

    /**
     * Create the given award types.
     *
     * @param  list<array{name: string, description: string, color: string}>  $definitions
     */
    public static function awardTypes(array $definitions): int
    {
        $created = 0;

        foreach ($definitions as $definition) {
            if (AwardType::where('name', $definition['name'])->exists()) {
                continue;
            }

            AwardType::create([...$definition, 'is_active' => true]);

            $created++;
        }

        return $created;
    }

    /**
     * Create an onboarding checklist. The first one a company has is its default,
     * so a hire made before anything else is configured still starts with it.
     * One already carrying the name is returned rather than duplicated.
     *
     * @param  array{name: string, description: string, tasks: list<array{title: string, category: string, due_offset_days: int}>}  $definition
     */
    public static function onboardingProgram(array $definition): OnboardingProgram
    {
        return DB::transaction(function () use ($definition): OnboardingProgram {
            $existing = OnboardingProgram::where('name', $definition['name'])->first();

            if ($existing !== null) {
                return $existing;
            }

            $program = OnboardingProgram::create([
                'name' => $definition['name'],
                'description' => $definition['description'],
                'is_default' => ! OnboardingProgram::query()->where('is_default', true)->exists(),
                'is_active' => true,
            ]);

            $program->enforceSingleDefault();
            $program->syncBlueprint($definition['tasks']);

            return $program;
        });
    }

    /**
     * Create an exit clearance. Each item is routed to the department carrying its
     * code — `__own__` means the leaver's own — and one whose department the
     * company does not have yet is left unrouted, which the template editor shows
     * and lets HR fix. The first template is the default, as with onboarding.
     *
     * @param  array{name: string, description: string, items: list<array{item: string, department: string}>}  $definition
     */
    public static function offboardingProgram(array $definition): OffboardingProgram
    {
        return DB::transaction(function () use ($definition): OffboardingProgram {
            $existing = OffboardingProgram::where('name', $definition['name'])->first();

            if ($existing !== null) {
                return $existing;
            }

            $isDefault = ! OffboardingProgram::query()->where('is_default', true)->exists();

            $program = OffboardingProgram::create([
                'name' => $definition['name'],
                'description' => $definition['description'],
                'is_default' => $isDefault,
                'is_active' => true,
            ]);

            $byCode = Department::query()
                ->get(['id', 'code'])
                ->keyBy(fn (Department $department): string => strtoupper((string) $department->code));

            foreach ($definition['items'] as $index => $item) {
                $own = $item['department'] === '__own__';

                $program->items()->create([
                    'item' => $item['item'],
                    'department_id' => $own ? null : $byCode->get(strtoupper($item['department']))?->id,
                    'use_employee_department' => $own,
                    'sort_order' => $index,
                ]);
            }

            return $program;
        });
    }

    /**
     * Create a hiring process. The first pipeline a company has is always its
     * default — nothing else could resolve a posting's pipeline (see
     * {@see RecruitmentPipeline}).
     *
     * @param  array{name: string, stages: list<array{name: string, kind: string}>}  $definition
     */
    public static function pipeline(array $definition): RecruitmentPipeline
    {
        return DB::transaction(function () use ($definition): RecruitmentPipeline {
            $pipeline = RecruitmentPipeline::create([
                'name' => $definition['name'],
                'is_default' => ! RecruitmentPipeline::query()->exists(),
            ]);

            $pipeline->enforceSingleDefault();
            $pipeline->syncStages($definition['stages']);

            return $pipeline;
        });
    }

    /**
     * Create the attendance policy the company chose and, when it asked for one,
     * the schedule most of its people work (ADR 0038).
     *
     * The first policy a company has becomes its default, so the rules it just
     * picked apply from its first punch. A policy or schedule already carrying the
     * name is reused rather than duplicated; a schedule becomes the company's
     * default hours only when it has none yet.
     *
     * @param  array{policy: array{name: string, preset_key: string, description: string, settings: array<string, mixed>}, schedule: array{name: string, start: string, end: string, days: list<string>}|null}  $definition
     * @return array{policy: AttendancePolicy, schedule: WorkSchedule|null}
     */
    public static function attendance(array $definition): array
    {
        return DB::transaction(function () use ($definition): array {
            $policy = AttendancePolicy::where('name', $definition['policy']['name'])->first();

            if ($policy === null) {
                $policy = AttendancePolicy::create([
                    ...$definition['policy'],
                    'settings_version' => AttendancePolicySettings::VERSION,
                    'is_default' => ! AttendancePolicy::query()->where('is_default', true)->exists(),
                ]);
            }

            $schedule = null;

            if ($definition['schedule'] !== null) {
                $schedule = WorkSchedule::where('name', $definition['schedule']['name'])->first()
                    ?? self::weeklySchedule($definition['schedule']);

                $organization = app(Tenancy::class)->organization();

                if ($organization !== null && $organization->default_work_schedule_id === null) {
                    $organization->forceFill(['default_work_schedule_id' => $schedule->id])->save();
                }
            }

            return ['policy' => $policy, 'schedule' => $schedule];
        });
    }

    /**
     * A plain weekly schedule — the same hours on each working day — written
     * through the pattern writer the schedule editor uses.
     *
     * @param  array{name: string, start: string, end: string, days: list<string>}  $definition
     */
    private static function weeklySchedule(array $definition): WorkSchedule
    {
        $schedule = WorkSchedule::create([
            'name' => $definition['name'],
            'type' => 'fixed',
            'cycle_length_days' => WorkSchedule::WEEKLY_CYCLE_LENGTH,
            'grace_minutes' => 0,
        ]);

        $start = (int) substr($definition['start'], 0, 2) * 60 + (int) substr($definition['start'], 3, 2);
        $end = (int) substr($definition['end'], 0, 2) * 60 + (int) substr($definition['end'], 3, 2);
        $span = $end > $start ? $end - $start : 1440 - $start + $end;

        app(SchedulePatternWriter::class)->write($schedule, array_map(fn (string $day): array => [
            'is_rest_day' => ! in_array($day, $definition['days'], true),
            'segments' => [['start' => $definition['start'], 'end' => $definition['end']]],
            // A day of nine hours or more carries an hour's lunch, as the historical
            // 08:00–17:00, eight-hour default did.
            'required_minutes' => $span >= 540 ? $span - 60 : $span,
        ], ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun']));

        return $schedule->refresh();
    }

    /**
     * Create an appraisal framework: the instruments it measures on, the
     * criteria catalogue it draws from, and the framework itself with its
     * sections, items and rating model.
     *
     * Scales and criteria are resolved by name, so a second framework that also
     * measures "Communication" reuses the catalogue entry rather than splitting
     * the company's vocabulary in two. A criterion the company wrote for itself
     * joins that catalogue on the same terms as one it adopted — in the wizard,
     * writing a criterion *is* how the catalogue gets built.
     *
     * @param  array<string, mixed>  $definition
     */
    public static function framework(array $definition): ReviewTemplate
    {
        return DB::transaction(function () use ($definition): ReviewTemplate {
            // 1. The instruments — only the ones this framework actually measures on.
            $needed = [$definition['scale']];

            foreach ($definition['items'] as $item) {
                $needed[] = $item['scale'];
            }

            $scales = [];

            foreach (array_unique($needed) as $scaleName) {
                $scales[$scaleName] = self::scale($scaleName, isDefault: $scaleName === $definition['scale']);
            }

            // 2. The criteria catalogue entries the framework draws from.
            $criteria = [];
            $order = KpiCriterion::max('sort_order') ?? 0;

            foreach ($definition['items'] as $item) {
                if (isset($criteria[$item['name']])) {
                    continue;
                }

                $criteria[$item['name']] = KpiCriterion::firstOrCreate(
                    ['name' => $item['name']],
                    [
                        'description' => $item['description'],
                        'weight' => $item['weight'],
                        'rating_scale_id' => $scales[$item['scale']]->id,
                        'is_active' => true,
                        'sort_order' => ++$order,
                    ],
                );
            }

            // 3. The framework. A company's first framework is its default, so an
            //    appraisal opened before anything else is configured resolves one.
            $template = ReviewTemplate::create([
                'name' => $definition['name'],
                'description' => $definition['description'],
                'rating_scale_id' => $scales[$definition['scale']]->id,
                'sections' => $definition['sections'],
                'bands' => $definition['bands'],
                'result_display' => $definition['result_display'],
                'applies_to' => 'all',
                'applies_to_values' => null,
                'is_default' => ! ReviewTemplate::query()->exists(),
                'is_active' => true,
            ]);

            if ($template->is_default) {
                ReviewTemplate::query()->whereKeyNot($template->id)->update(['is_default' => false]);
            }

            // 4. Its lines. `rating_scale_id` is left null so each line follows the
            //    criterion's own scale rather than pinning a copy of it — the same
            //    thing the framework editor does when a line comes from the catalogue.
            $template->items()->createMany(
                array_map(fn (array $item, int $index): array => [
                    'kpi_criterion_id' => $criteria[$item['name']]->id,
                    'rating_scale_id' => null,
                    'section_key' => $item['section'],
                    'name' => $item['name'],
                    'description' => $item['description'],
                    'weight' => $item['weight'],
                    'sort_order' => $index,
                ], $definition['items'], array_keys($definition['items']))
            );

            return $template;
        });
    }

    /**
     * Rating scales from the shared library, by name, each created only if the
     * company has none of that name (ADR 0110). The first scale a company has
     * becomes its default.
     *
     * @param  list<string>  $names
     * @return list<RatingScale>
     */
    public static function scales(array $names): array
    {
        return DB::transaction(fn (): array => array_map(
            fn (string $name): RatingScale => self::scale($name, isDefault: true),
            array_values(array_unique($names)),
        ));
    }

    /**
     * Criteria from the shared catalogue, by key, each with the scale it is
     * measured on (ADR 0110). A criterion the company already has under that name
     * is left as it is — they may have reworded its meaning.
     *
     * @param  list<string>  $keys
     * @return list<KpiCriterion>
     */
    public static function criteria(array $keys): array
    {
        return DB::transaction(function () use ($keys): array {
            $order = KpiCriterion::max('sort_order') ?? 0;
            $criteria = [];

            foreach (array_values(array_unique($keys)) as $key) {
                $definition = SetupBlueprints::criterion($key);

                if ($definition === null) {
                    continue;
                }

                $scale = self::scale($definition['scale'], isDefault: true);

                $criteria[] = KpiCriterion::firstOrCreate(
                    ['name' => $definition['name']],
                    [
                        'description' => $definition['description'],
                        'weight' => $definition['weight'],
                        'rating_scale_id' => $scale->id,
                        'is_active' => true,
                        'sort_order' => ++$order,
                    ],
                );
            }

            return $criteria;
        });
    }

    /**
     * A rating scale from the shared library, created only if the company has not
     * already defined one under that name.
     */
    private static function scale(string $name, bool $isDefault): RatingScale
    {
        $existing = RatingScale::where('name', $name)->first();

        if ($existing !== null) {
            return $existing;
        }

        $definition = SetupBlueprints::scale($name);

        return RatingScale::create([
            'name' => $definition['name'],
            'description' => $definition['description'],
            'type' => $definition['type'],
            'min' => $definition['min'],
            'max' => $definition['max'],
            'step' => $definition['step'],
            'levels' => $definition['levels'],
            // The library's own `is_default` describes the library, not this
            // company — the scale the chosen framework measures on is the one
            // that should be pre-selected here.
            'is_default' => $isDefault && ! RatingScale::where('is_default', true)->exists(),
        ]);
    }
}
