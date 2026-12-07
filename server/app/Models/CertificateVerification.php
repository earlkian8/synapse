<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Support\Certificates\CertificateVerifications;
use Illuminate\Database\Eloquent\Model;

/**
 * The code printed on a certificate, and in its QR code (ADR 0111), with the
 * record it stands for: a training certificate, an award or an exit's
 * Certificate of Employment (`kind` + `subject_id`). Given the first time the
 * certificate is printed, and kept when the record is withdrawn, so checking
 * it then says so. See {@see CertificateVerifications}.
 */
class CertificateVerification extends Model
{
    use BelongsToOrganization;

    public const UPDATED_AT = null;

    protected $fillable = [
        'organization_id',
        'code',
        'kind',
        'subject_id',
    ];

    protected function casts(): array
    {
        return [
            'subject_id' => 'integer',
        ];
    }
}
