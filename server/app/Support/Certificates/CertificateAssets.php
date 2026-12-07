<?php

namespace App\Support\Certificates;

use App\Support\Files\UploadAccess;
use App\Support\Files\Uploads;
use App\Support\Tenancy;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

/**
 * The pictures a certificate design carries (ADR 0111): a signature for each
 * signatory and a background for the page.
 *
 * They live on the private uploads disk under `certificate-designs/{company}/`,
 * so the path itself says whose they are: a design only ever points at its own
 * company's pictures ({@see self::owned()}), and only people who may see the
 * company's designs can open one ({@see UploadAccess}). They are uploaded as
 * they are picked, so the preview can show them before the design is saved; a
 * picture no saved design points at any more is deleted when its design is
 * saved or deleted ({@see self::prune()}).
 *
 * On a certificate they are embedded, never linked — a background cropped to
 * the page's shape, so the PDF renderer, which cannot crop, still fills the
 * page without stretching it.
 */
final class CertificateAssets
{
    public const FOLDER = 'certificate-designs';

    /** The kinds of picture a design takes. */
    public const PURPOSES = ['signature', 'background'];

    /** Raster types the PDF renderer draws. */
    public const MIMES = ['image/png', 'image/jpeg', 'image/webp'];

    /** The longest side a background is embedded at, in pixels. */
    private const BACKGROUND_PIXELS = 2400;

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
        $paths = [$design['background']['image'] ?? null];

        foreach ((array) ($content['signatories'] ?? []) as $signatory) {
            $paths[] = is_array($signatory) ? ($signatory['signature'] ?? null) : null;
        }

        return array_values(array_unique(array_filter($paths, fn ($p): bool => is_string($p) && $p !== '')));
    }

    /**
     * A picture as a data URI, or null when it is missing, too large or not an
     * image the renderer draws. With `$aspect` (width ÷ height) it is cropped
     * from the centre to that shape and scaled down — how a background fills
     * the page.
     */
    public static function embed(?string $path, ?float $aspect = null): ?string
    {
        if ($path === null || ! self::owned($path)) {
            return null;
        }

        try {
            $disk = Uploads::disk();

            if (! $disk->exists($path) || $disk->size($path) > 4 * 1024 * 1024) {
                return null;
            }

            $mime = $disk->mimeType($path);
            $bytes = (string) $disk->get($path);

            if (! in_array($mime, self::MIMES, true)) {
                return null;
            }

            if ($aspect !== null && function_exists('imagecreatefromstring')) {
                $cropped = self::cover($bytes, $aspect);

                if ($cropped !== null) {
                    return 'data:image/jpeg;base64,'.base64_encode($cropped);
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
     * Crop to the shape from the centre and scale down, as a JPEG.
     */
    private static function cover(string $bytes, float $aspect): ?string
    {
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

        $scale = min(1, self::BACKGROUND_PIXELS / max($cropWidth, $cropHeight));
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
        imagejpeg($canvas, null, 86);

        return (string) ob_get_clean();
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
