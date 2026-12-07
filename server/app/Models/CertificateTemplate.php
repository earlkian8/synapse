<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\HasHashid;
use App\Support\Certificates\CertificateCatalogue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A company's design for one kind of certificate (ADR 0111): training, award or
 * employment. `design` is how it looks — layout, colours, fonts, page, frame,
 * background and extras; `content` is what it says — its title, the line before
 * the name, the body with its merge fields, the small print and who signs.
 * Both are read through {@see CertificateCatalogue::design()} and
 * {@see CertificateCatalogue::content()}, so a design saved before a setting
 * existed still prints with that setting's default.
 *
 * One design of each kind can be the company's default; a training program or
 * an award type can choose another. Archivable: a program or type that chose an
 * archived design prints with the default again.
 */
class CertificateTemplate extends Model
{
    use BelongsToOrganization, HasHashid, SoftDeletes;

    protected $fillable = [
        'organization_id',
        'kind',
        'name',
        'design',
        'content',
        'is_default',
        'created_by',
    ];

    protected $attributes = [
        'is_default' => false,
    ];

    protected function casts(): array
    {
        return [
            'design' => 'array',
            'content' => 'array',
            'is_default' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * The training programs that print with this design.
     *
     * @return HasMany<TrainingProgram, $this>
     */
    public function trainingPrograms(): HasMany
    {
        return $this->hasMany(TrainingProgram::class);
    }

    /**
     * The award types that print with this design.
     *
     * @return HasMany<AwardType, $this>
     */
    public function awardTypes(): HasMany
    {
        return $this->hasMany(AwardType::class);
    }

    /**
     * @param  Builder<CertificateTemplate>  $query
     */
    public function scopeOfKind(Builder $query, string $kind): void
    {
        $query->where('kind', $kind);
    }

    /**
     * The default first, then by name — the library's order.
     *
     * @param  Builder<CertificateTemplate>  $query
     */
    public function scopeLibraryOrder(Builder $query): void
    {
        $query->orderByDesc('is_default')->orderBy('name')->orderBy('id');
    }
}
