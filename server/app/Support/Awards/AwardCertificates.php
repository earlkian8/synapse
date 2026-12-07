<?php

namespace App\Support\Awards;

use App\Models\EmployeeAward;
use App\Models\User;
use App\Support\ActivityLogger;

/**
 * An award's certificate (ADR 0111). Every award comes with one unless its type
 * says otherwise. It is numbered the first time it is issued —
 * `AW-{year awarded}-{award}` — and that number is kept, so every copy of it
 * carries the same one, and the first issue is what the audit trail records:
 * the way a Certificate of Employment is issued.
 */
final class AwardCertificates
{
    /**
     * Whether the award comes with a certificate: its type issues them.
     */
    public static function available(EmployeeAward $award): bool
    {
        $award->loadMissing('awardType');

        return (bool) $award->awardType?->issues_certificate;
    }

    /**
     * Whether a user may open an award's certificate: whoever can see the
     * awards, and its own recipient.
     */
    public static function viewableBy(EmployeeAward $award, User $user): bool
    {
        if ($user->can('awards.view')) {
            return true;
        }

        return $user->can('awards.participate')
            && $award->employee_id !== null
            && $award->employee_id === $user->employee()->value('id');
    }

    /**
     * Number the certificate the first time it is issued, and record that.
     */
    public function issue(EmployeeAward $award, ?User $by = null, string $channel = ''): void
    {
        if ($award->certificate_no !== null) {
            return;
        }

        $award->loadMissing(['employee', 'awardType']);
        $year = $award->awarded_on?->year ?? now()->year;

        $award->forceFill([
            'certificate_no' => sprintf('AW-%d-%05d', $year, $award->id),
            'certificate_issued_at' => now(),
        ])->saveQuietly();

        $name = $award->employee?->full_name ?? 'an employee';
        $type = $award->awardType?->name ?? 'an award';

        ActivityLogger::log(
            event: 'created',
            description: "Issued the {$type} certificate ({$award->certificate_no}) for {$name}"
                .($by !== null && $by->id === $award->employee?->user_id ? ' at their request' : '').$channel,
            subject: $award->awardType,
            logName: 'awards',
            subjectLabel: $type,
        );
    }
}
