<?php

namespace App\Support\Reports\Layouts;

use App\Models\ReportLayout;
use App\Models\ReportLayoutDefault;
use App\Models\User;
use App\Support\ActivityLogger;
use App\Support\Hashid;
use App\Support\Reports\Report;
use Illuminate\Support\Collection;

/**
 * The saved layouts of the reports (ADR 0114) and which one a run uses.
 *
 * A run's layout comes from the URL, so a link reopens exactly what was on
 * screen and an export matches it:
 *
 * - `layout` names a saved layout the user may use (its hashid), or `standard`
 *   for the report as designed; with neither, the user's default for the
 *   report, else the standard layout;
 * - `view` carries a layout being tried out — the saved one with changes, not
 *   yet kept — as JSON. It is read like any stored layout, through
 *   {@see LayoutSettings::from()}.
 *
 * Saving, sharing, removing and choosing a default all come through here and
 * are recorded in the activity log.
 */
class ReportLayouts
{
    /** The longest `view` read from a URL; a layout of every column fits well inside. */
    private const MAX_VIEW = 8000;

    /**
     * The layouts of a report the user may use: their own first, then those
     * shared with the company, each by name.
     *
     * @return Collection<int, ReportLayout>
     */
    public function visibleTo(User $user, Report $report): Collection
    {
        return ReportLayout::query()
            ->visibleTo($user, $report->key())
            ->with('owner:id,first_name,middle_name,last_name,suffix')
            ->get()
            ->sortBy(fn (ReportLayout $layout): string => ($layout->user_id === $user->id ? '0' : '1').mb_strtolower($layout->name))
            ->values();
    }

    /** A layout of the report the user may use, by its hashid. */
    public function find(User $user, Report $report, string $hashid): ?ReportLayout
    {
        $id = Hashid::decode($hashid);

        return $id === null
            ? null
            : ReportLayout::query()->visibleTo($user, $report->key())->whereKey($id)->first();
    }

    /** The layout the user's report opens on, while they may still use it. */
    public function defaultFor(User $user, Report $report): ?ReportLayout
    {
        $layout = $this->defaultRecord($user, $report)?->layout;

        return $layout !== null && ($layout->user_id === $user->id || $layout->shared) ? $layout : null;
    }

    /**
     * The layout a run uses, the saved layout it starts from, and whether it has
     * been changed from that since.
     *
     * @param  array<string, mixed>  $query
     * @return array{settings: LayoutSettings, layout: ReportLayout|null, modified: bool}
     */
    public function resolve(User $user, Report $report, array $query): array
    {
        $requested = $query['layout'] ?? null;

        $layout = match (true) {
            $requested === 'standard' => null,
            is_string($requested) && $requested !== '' => $this->find($user, $report, $requested),
            default => $this->defaultFor($user, $report),
        };

        $base = $layout !== null
            ? LayoutSettings::from($report, $layout->settings)
            : LayoutSettings::standard($report);

        $view = $this->decode($query['view'] ?? null);

        if ($view === null) {
            return ['settings' => $base, 'layout' => $layout, 'modified' => false];
        }

        $settings = LayoutSettings::from($report, $view);

        return ['settings' => $settings, 'layout' => $layout, 'modified' => ! $settings->equals($base)];
    }

    /**
     * Keep a new layout, and make it the user's default when asked.
     *
     * @param  array<string, mixed>  $settings
     */
    public function create(User $user, Report $report, string $name, bool $shared, array $settings, bool $makeDefault): ReportLayout
    {
        $layout = ReportLayout::create([
            'user_id' => $user->id,
            'report_key' => $report->key(),
            'name' => $name,
            'shared' => $shared,
            'settings' => LayoutSettings::from($report, $settings)->toArray(),
        ]);

        $this->log('created', "Saved the {$report->name()} layout \"{$name}\"".($shared ? ' for the whole company' : ''), $layout, $report);

        if ($makeDefault) {
            $this->setDefault($user, $report, $layout);
        }

        return $layout;
    }

    /**
     * Rename, re-share or change a layout. A layout taken back from the company
     * stops being anybody else's default.
     *
     * @param  array{name?: string, shared?: bool, settings?: array<string, mixed>}  $changes
     */
    public function update(ReportLayout $layout, Report $report, array $changes): ReportLayout
    {
        $wasShared = $layout->shared;

        $layout->fill(array_filter([
            'name' => $changes['name'] ?? null,
            'shared' => isset($changes['shared']) ? (bool) $changes['shared'] : null,
            'settings' => isset($changes['settings']) ? LayoutSettings::from($report, $changes['settings'])->toArray() : null,
        ], fn (mixed $value): bool => $value !== null))->save();

        if ($wasShared && ! $layout->shared) {
            ReportLayoutDefault::query()
                ->where('report_layout_id', $layout->id)
                ->where('user_id', '!=', $layout->user_id)
                ->delete();
        }

        $this->log('updated', "Updated the {$report->name()} layout \"{$layout->name}\"".match (true) {
            ! $wasShared && $layout->shared => ' and shared it with the company',
            $wasShared && ! $layout->shared => ' and stopped sharing it',
            default => '',
        }, $layout, $report);

        return $layout;
    }

    public function delete(ReportLayout $layout, Report $report): void
    {
        $this->log('deleted', "Removed the {$report->name()} layout \"{$layout->name}\"", $layout, $report);

        $layout->delete();
    }

    /** Open the user's report on a layout from now on — or, given none, on the standard one. */
    public function setDefault(User $user, Report $report, ?ReportLayout $layout): void
    {
        if ($layout === null) {
            $this->defaultRecord($user, $report)?->delete();

            return;
        }

        ReportLayoutDefault::query()->updateOrCreate(
            ['user_id' => $user->id, 'report_key' => $report->key()],
            ['report_layout_id' => $layout->id],
        );
    }

    /**
     * What the workspace needs to show and edit the run's layout, and to offer
     * the others.
     *
     * @param  array{settings: LayoutSettings, layout: ReportLayout|null, modified: bool}  $resolved
     * @return array<string, mixed>
     */
    public function present(User $user, Report $report, array $resolved): array
    {
        $default = $this->defaultFor($user, $report);
        $current = $resolved['layout'];

        return [
            'layout' => [
                'id' => $current?->hashid,
                'name' => $current?->name,
                'shared' => (bool) $current?->shared,
                'can_edit' => $current !== null && $current->isEditableBy($user),
                'modified' => $resolved['modified'],
                'settings' => $resolved['settings']->toArray(),
            ],
            'standard_layout' => LayoutSettings::standard($report)->toArray(),
            'layouts' => $this->visibleTo($user, $report)
                ->map(fn (ReportLayout $layout): array => [
                    'id' => $layout->hashid,
                    'name' => $layout->name,
                    'shared' => $layout->shared,
                    'mine' => $layout->user_id === $user->id,
                    'owner' => $layout->owner?->full_name,
                    'can_edit' => $layout->isEditableBy($user),
                    'is_default' => $default?->is($layout) ?? false,
                ])
                ->all(),
            'default_layout' => $default?->hashid,
            'can_share_layouts' => $user->hasPermissionTo('reports.share-layouts'),
        ];
    }

    private function defaultRecord(User $user, Report $report): ?ReportLayoutDefault
    {
        return ReportLayoutDefault::query()
            ->with('layout')
            ->where('user_id', $user->id)
            ->where('report_key', $report->key())
            ->first();
    }

    /**
     * A `view` from the URL: a JSON object, bounded, or nothing.
     *
     * @return array<string, mixed>|null
     */
    private function decode(mixed $view): ?array
    {
        if (! is_string($view) || $view === '' || strlen($view) > self::MAX_VIEW) {
            return null;
        }

        $decoded = json_decode($view, true);

        return is_array($decoded) ? $decoded : null;
    }

    private function log(string $event, string $description, ReportLayout $layout, Report $report): void
    {
        ActivityLogger::log(
            event: $event,
            description: $description,
            subject: $layout,
            properties: ['report' => $report->key()],
            logName: 'reports',
            subjectLabel: $layout->name,
        );
    }
}
