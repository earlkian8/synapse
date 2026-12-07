<?php

namespace App\Support\Certificates;

use App\Support\Files\UploadAccess;
use App\Support\Files\Uploads;
use App\Support\Tenancy;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * The pictures a certificate design carries (ADR 0111): a signature for each
 * signatory, a background for the page, and — for a design on the company's
 * own artwork — the artwork itself, the whole page as one picture.
 *
 * They live on the private uploads disk under `certificate-designs/{company}/`,
 * so the path itself says whose they are: a design only ever points at its own
 * company's pictures ({@see self::owned()}), and only people who may see the
 * company's designs can open one ({@see UploadAccess}). They are uploaded as
 * they are picked, so the preview can show them before the design is saved; a
 * picture no saved design points at any more is deleted when its design is
 * saved or deleted ({@see self::prune()}).
 *
 * On a certificate they are embedded, never linked — a background or artwork
 * cropped to the page's shape, so the PDF renderer, which cannot crop, still
 * fills the page without stretching it. A crop is kept for a while, since the
 * live preview asks for the same one on every change.
 */
final class CertificateAssets
{
    public const FOLDER = 'certificate-designs';

    /** The kinds of picture a design takes. */
    public const PURPOSES = ['signature', 'background', 'artwork'];

    /** Raster types the PDF renderer draws. */
    public const MIMES = ['image/png', 'image/jpeg', 'image/webp'];

    /** The longest side a background is embedded at, in pixels. */
    public const BACKGROUND_PIXELS = 2400;

    /**
     * The longest side artwork is kept and printed at: A4 at 300 dots to the
     * inch. More would only make the PDF heavier.
     */
    public const ARTWORK_PIXELS = 3508;

    /** The longest side a page-sized picture is shown at on screen. */
    public const SCREEN_PIXELS = 1800;

    /** The largest picture embedded, in bytes. */
    private const MAX_EMBED_BYTES = 12 * 1024 * 1024;

    /** How long a crop is kept for the preview. */
    private const CROP_TTL_DAYS = 7;

    /**
     * Store a picture for the current company's designs and return its path.
     */
    public static function store(UploadedFile $file): string
    {
        $extension = match ($file->getMimeType()) {
            'image/png' => 'png',
            'image/webp' => 'webp',
            default => 'jpg',
        };

        return (string) $file->storeAs(self::folder(), Str::uuid()->toString().'.'.$extension, Uploads::DISK);
    }

    /**
     * Store a company's artwork — a whole certificate as one picture — ready
     * to print: flattened onto white, scaled down to {@see self::ARTWORK_PIXELS}
     * on its longest side, and kept as a JPEG, which the PDF renderer embeds
     * as it is. Returns its path and its size in pixels, or null when the file
     * cannot be read as a picture.
     *
     * @return array{path: string, width: int, height: int}|null
     */
    public static function storeArtwork(UploadedFile $file): ?array
    {
        // A large picture is decoded whole; give it the room to be.
        $limit = (string) ini_get('memory_limit');
        if ($limit !== '-1' && self::bytes($limit) < 768 * 1024 * 1024) {
            @ini_set('memory_limit', '768M');
        }

        $source = function_exists('imagecreatefromstring') ? @imagecreatefromstring((string) $file->get()) : false;

        if ($source === false) {
            return null;
        }

        $width = imagesx($source);
        $height = imagesy($source);
        $scale = min(1, self::ARTWORK_PIXELS / max($width, $height));
        $outWidth = max(1, (int) round($width * $scale));
        $outHeight = max(1, (int) round($height * $scale));

        $canvas = imagecreatetruecolor($outWidth, $outHeight);
        imagefill($canvas, 0, 0, imagecolorallocate($canvas, 255, 255, 255));
        imagecopyresampled($canvas, $source, 0, 0, 0, 0, $outWidth, $outHeight, $width, $height);
        imagedestroy($source);

        ob_start();
        imagejpeg($canvas, null, 90);
        $bytes = (string) ob_get_clean();
        imagedestroy($canvas);

        $path = self::folder().'/'.Str::uuid()->toString().'.jpg';
        Uploads::disk()->put($path, $bytes);

        return ['path' => $path, 'width' => $outWidth, 'height' => $outHeight];
    }

    /**
     * A picture's size in pixels, or null when it cannot be read.
     *
     * @return array{width: int, height: int}|null
     */
    public static function dimensions(string $path): ?array
    {
        if (! self::owned($path)) {
            return null;
        }

        try {
            $info = @getimagesizefromstring((string) Uploads::disk()->get($path));
        } catch (\Throwable) {
            return null;
        }

        return $info === false ? null : ['width' => (int) $info[0], 'height' => (int) $info[1]];
    }

    /**
     * Whether a path is one of the current company's design pictures.
     */
    public static function owned(string $path): bool
    {
        $folder = self::folder();

        return Uploads::servable($path)
            && str_starts_with($path, $folder.'/')
            && ! str_contains(substr($path, strlen($folder) + 1), '/');
    }

    /**
     * Delete the company's pictures that were left behind: in `$before` (what a
     * design pointed at) but now pointed at by no design of the company.
     *
     * @param  list<string>  $before
     * @param  list<string>  $inUse  Every picture the company's designs still point at.
     */
    public static function prune(array $before, array $inUse): void
    {
        foreach (array_diff($before, $inUse) as $path) {
            if (self::owned($path)) {
                Uploads::disk()->delete($path);
            }
        }
    }

    /**
     * The pictures a design's settings and words point at.
     *
     * @param  array<string, mixed>|null  $design
     * @param  array<string, mixed>|null  $content
     * @return list<string>
     */
    public static function referenced(?array $design, ?array $content): array
    {
        $paths = [$design['background']['image'] ?? null, $design['artwork']['image'] ?? null];

        foreach ((array) ($content['signatories'] ?? []) as $signatory) {
            $paths[] = is_array($signatory) ? ($signatory['signature'] ?? null) : null;
        }

        return array_values(array_unique(array_filter($paths, fn ($p): bool => is_string($p) && $p !== '')));
    }

    /**
     * A picture as a data URI, or null when it is missing, too large or not an
     * image the renderer draws. With `$aspect` (width ÷ height) it is cropped
     * from the centre to that shape and scaled to at most `$pixels` on its
     * longest side — how a background or artwork fills the page.
     */
    public static function embed(?string $path, ?float $aspect = null, int $pixels = self::BACKGROUND_PIXELS): ?string
    {
        if ($path === null || ! self::owned($path)) {
            return null;
        }

        $key = $aspect === null ? null : 'certificate-crop:'.sha1($path.'|'.round($aspect, 4).'|'.$pixels);
        $cached = $key === null ? null : Cache::get($key);

        if (is_string($cached)) {
            return $cached;
        }

        try {
            $disk = Uploads::disk();

            if (! $disk->exists($path) || $disk->size($path) > self::MAX_EMBED_BYTES) {
                return null;
            }

            $mime = $disk->mimeType($path);
            $bytes = (string) $disk->get($path);

            if (! in_array($mime, self::MIMES, true)) {
                return null;
            }

            if ($aspect !== null && function_exists('imagecreatefromstring')) {
                $cropped = self::cover($bytes, $mime, $aspect, $pixels);

                if ($cropped !== null) {
                    $uri = 'data:image/jpeg;base64,'.base64_encode($cropped);
                    self::remember($key, $uri);

                    return $uri;
                }
            }

            // A WebP cannot be drawn by the PDF renderer: re-encode it.
            if ($mime === 'image/webp') {
                $png = self::reencode($bytes);

                return $png === null ? null : 'data:image/png;base64,'.base64_encode($png);
            }

            return 'data:'.$mime.';base64,'.base64_encode($bytes);
        } catch (\Throwable) {
            return null;
        }
    }

    private static function folder(): string
    {
        return self::FOLDER.'/'.(int) app(Tenancy::class)->id();
    }

    /**
     * Keep a crop for the preview. A cache that cannot take it only means the
     * next drawing crops again.
     */
    private static function remember(?string $key, string $uri): void
    {
        if ($key === null) {
            return;
        }

        try {
            Cache::put($key, $uri, now()->addDays(self::CROP_TTL_DAYS));
        } catch (\Throwable) {
            // Not kept; nothing is lost.
        }
    }

    /**
     * Crop to the shape from the centre and scale down, as a JPEG. A JPEG that
     * is already the shape and no larger than asked for is returned as it is,
     * rather than losing a little each time it is encoded again.
     */
    private static function cover(string $bytes, ?string $mime, float $aspect, int $pixels): ?string
    {
        $info = @getimagesizefromstring($bytes);

        if ($info !== false && $mime === 'image/jpeg' && max($info[0], $info[1]) <= $pixels
            && abs($info[0] / max(1, $info[1]) - $aspect) < 0.002) {
            return $bytes;
        }

        $source = @imagecreatefromstring($bytes);

        if ($source === false) {
            return null;
        }

        $width = imagesx($source);
        $height = imagesy($source);

        if ($width / $height > $aspect) {
            $cropWidth = (int) round($height * $aspect);
            $cropHeight = $height;
        } else {
            $cropWidth = $width;
            $cropHeight = (int) round($width / $aspect);
        }

        $scale = min(1, $pixels / max($cropWidth, $cropHeight));
        $outWidth = max(1, (int) round($cropWidth * $scale));
        $outHeight = max(1, (int) round($cropHeight * $scale));

        $canvas = imagecreatetruecolor($outWidth, $outHeight);
        imagefill($canvas, 0, 0, imagecolorallocate($canvas, 255, 255, 255));
        imagecopyresampled(
            $canvas, $source, 0, 0,
            (int) floor(($width - $cropWidth) / 2), (int) floor(($height - $cropHeight) / 2),
            $outWidth, $outHeight, $cropWidth, $cropHeight,
        );

        ob_start();
        imagejpeg($canvas, null, 88);

        return (string) ob_get_clean();
    }

    /** "512M" → bytes. */
    private static function bytes(string $value): int
    {
        $number = (int) $value;

        return match (strtolower(substr(trim($value), -1))) {
            'g' => $number * 1024 ** 3,
            'm' => $number * 1024 ** 2,
            'k' => $number * 1024,
            default => $number,
        };
    }

    private static function reencode(string $bytes): ?string
    {
        $image = function_exists('imagecreatefromstring') ? @imagecreatefromstring($bytes) : false;

        if ($image === false) {
            return null;
        }

        imagesavealpha($image, true);
        ob_start();
        imagepng($image);

        return (string) ob_get_clean();
    }
}
