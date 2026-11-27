<?php

namespace App\Support\Performance;

use App\Models\KpiCriterion;
use App\Models\RatingScale;
use App\Models\ReviewTemplate;
use App\Support\Setup\SetupBlueprints;
use Illuminate\Support\Collection;

/**
 * The performance starter library (ADR 0110): the rating scales, criteria and
 * ready-made appraisal frameworks a company can take instead of writing its own.
 *
 * One reading of {@see SetupBlueprints} and {@see RatingScales::library()} for
 * every surface that offers them: the company setup wizard, Company Setup's
 * Performance framework screen and the guided setup on Performance Management.
 * Each entry says whether the company already has one of that name, so an offer
 * it took reads "Added" rather than being made twice.
 */
class PerformanceLibrary
{
    /**
     * The whole library, as the guided setup offers it.
     *
     * @return array{scales: list<array<string, mixed>>, criteria: list<array<string, mixed>>, frameworks: list<array<string, mixed>>}
     */
    public static function forClient(): array
    {
        $scales = self::names(RatingScale::query()->pluck('name'));
        $criteria = self::names(KpiCriterion::query()->pluck('name'));
        $frameworks = self::names(ReviewTemplate::query()->pluck('name'));

        return [
            'scales' => array_map(fn (array $scale): array => [
                'name' => $scale['name'],
                'description' => $scale['description'],
                'type' => $scale['type'],
                'min' => (float) $scale['min'],
                'max' => (float) $scale['max'],
                'step' => (float) $scale['step'],
                'levels' => $scale['levels'],
                'descriptor' => RatingScales::descriptor($scale),
                'installed' => $scales->contains(mb_strtolower($scale['name'])),
            ], RatingScales::library()),

            'criteria' => array_map(fn (array $criterion): array => $criterion + [
                'scale_descriptor' => self::descriptorOf($criterion['scale']),
                'installed' => $criteria->contains(mb_strtolower($criterion['name'])),
            ], self::criteria()),

            'frameworks' => array_map(fn (array $framework): array => $framework + [
                'installed' => $frameworks->contains(mb_strtolower($framework['name'])),
            ], self::frameworks()),
        ];
    }

    /**
     * The ready-made frameworks with each line resolved to the criterion it
     * measures, so a client shows a framework's actual contents rather than a
     * count, and the criteria stay defined in exactly one place. The criterion's
     * own key rides along, so a framework opened up to change it starts from
     * lines that are still catalogue-backed.
     *
     * @return list<array<string, mixed>>
     */
    public static function frameworks(): array
    {
        $catalogue = SetupBlueprints::criteria();

        return array_map(function (array $framework) use ($catalogue): array {
            $framework['items'] = array_map(fn (array $item): array => [
                'criterion' => $item['criterion'],
                'section' => $item['section'],
                'weight' => $item['weight'],
                'name' => $catalogue[$item['criterion']]['name'],
                'description' => $catalogue[$item['criterion']]['description'],
                'scale' => $catalogue[$item['criterion']]['scale'],
            ], $framework['items']);

            return $framework;
        }, SetupBlueprints::frameworks());
    }

    /**
     * The criteria as a list, each keyed by what the server resolves it back to:
     * a criterion is chosen, not typed.
     *
     * @return list<array{key: string, name: string, description: string, weight: float, scale: string}>
     */
    public static function criteria(): array
    {
        return array_values(array_map(
            fn (string $key, array $criterion): array => ['key' => $key] + $criterion,
            array_keys(SetupBlueprints::criteria()),
            SetupBlueprints::criteria(),
        ));
    }

    /** "1–5", "5 levels" — a library scale in three words. */
    private static function descriptorOf(string $scale): ?string
    {
        $definition = SetupBlueprints::scale($scale);

        return $definition === null ? null : RatingScales::descriptor($definition);
    }

    /**
     * @param  Collection<int, string>  $names
     * @return Collection<int, string>
     */
    private static function names(Collection $names): Collection
    {
        return $names->map(fn (string $name): string => mb_strtolower(trim($name)));
    }
}
