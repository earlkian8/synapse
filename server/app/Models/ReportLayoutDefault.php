<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The layout a person's report opens on (ADR 0114) — one per person per
 * report, their own layout or a shared one. Goes when the layout goes.
 */
class ReportLayoutDefault extends Model
{
    use BelongsToOrganization;

    protected $fillable = [
        'organization_id',
        'user_id',
        'report_key',
        'report_layout_id',
    ];

    /**
     * @return BelongsTo<ReportLayout, $this>
     */
    public function layout(): BelongsTo
    {
        return $this->belongsTo(ReportLayout::class, 'report_layout_id');
    }
}
