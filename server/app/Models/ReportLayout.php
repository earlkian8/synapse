<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\HasHashid;
use App\Support\Reports\Layouts\LayoutSettings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A saved layout of one report (ADR 0114): its columns, their order and
 * headings, its sort, and how its PDF, Excel and CSV files are made. `settings`
 * is never used as stored: it is read through {@see LayoutSettings::from()}
 * against the report, so a column the report no longer has is dropped.
 *
 * Kept by whoever saved it (`user_id`). A shared layout is offered to everybody
 * in the company who may run the report; only its keeper, or somebody who may
 * share layouts, may change it.
 */
class ReportLayout extends Model
{
    use BelongsToOrganization, HasHashid;

    protected $fillable = [
        'organization_id',
        'user_id',
        'report_key',
        'name',
        'shared',
        'settings',
    ];

    protected $attributes = [
        'shared' => false,
    ];

    protected function casts(): array
    {
        return [
            'shared' => 'boolean',
            'settings' => 'array',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * The layouts of a report the user may use: their own and the shared ones.
     *
     * @param  Builder<ReportLayout>  $query
     */
    public function scopeVisibleTo(Builder $query, User $user, string $reportKey): void
    {
        $query
            ->where('report_key', $reportKey)
            ->where(fn (Builder $visible) => $visible
                ->where('user_id', $user->id)
                ->orWhere('shared', true));
    }

    /** Whether the user may rename, change, share or remove this layout. */
    public function isEditableBy(User $user): bool
    {
        if ($this->user_id === $user->id) {
            return true;
        }

        return $this->shared && $user->hasPermissionTo('reports.share-layouts');
    }
}
