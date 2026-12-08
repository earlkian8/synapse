<?php

namespace App\Support\Attendance;

use App\Support\Files\Uploads;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * The photo taken with a punch: a phone's selfie, or the snapshot from a kiosk or
 * a QR station (ADR 0040, 0103).
 *
 * The uploads disk does not throw (config/filesystems.php), so a storage bucket
 * that refuses a file makes `store()` return `false`. Written to the punch as it
 * came, that `false` was saved as the path "0". The punch then had a photo that
 * didn't exist, and it met a policy's selfie requirement with nothing (ADR 0116).
 * A photo that can't be kept is now a refusal of the photo alone, on the `photo`
 * field. Whoever sent it can send the punch again without it, and the server's
 * log says the storage is failing.
 */
final class PunchPhotos
{
    public const FOLDER = 'attendance/punches';

    /**
     * How a punch's form request words a photo it turns away. A file larger than
     * PHP accepts never reaches the rules, and Laravel would only say it "failed to
     * upload".
     *
     * @var array<string, string>
     */
    public const MESSAGES = [
        'photo.uploaded' => 'The photo didn’t upload. It may be too large.',
        'photo.max' => 'The photo is too large. It can be up to 5 MB.',
        'photo.image' => 'The photo isn’t an image the server can read.',
    ];

    /** Where the photo was kept, or null when the punch came without one. */
    public static function store(?UploadedFile $photo): ?string
    {
        if ($photo === null) {
            return null;
        }

        $path = $photo->store(self::FOLDER, Uploads::DISK);

        if (! is_string($path) || $path === '') {
            Log::warning('A punch photo could not be stored.', ['disk' => Uploads::DISK, 'bytes' => $photo->getSize()]);

            throw ValidationException::withMessages([
                'photo' => 'The photo couldn’t be saved on the server.',
            ]);
        }

        return $path;
    }

    /** A refused punch keeps no photo. */
    public static function forget(?string $path): void
    {
        if ($path !== null) {
            Uploads::disk()->delete($path);
        }
    }
}
