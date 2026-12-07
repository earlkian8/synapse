<?php

namespace App\Support\Certificates;

/**
 * Colour arithmetic for certificates (ADR 0111). The PDF renderer reads neither
 * CSS variables nor colour functions reliably, so the softer tones a page needs
 * — a muted line of text, a faint rule — are worked out here as plain hex.
 */
final class CertificateColors
{
    /**
     * @return array{0: int, 1: int, 2: int}
     */
    public static function channels(string $hex): array
    {
        $hex = ltrim($hex, '#');

        return [(int) hexdec(substr($hex, 0, 2)), (int) hexdec(substr($hex, 2, 2)), (int) hexdec(substr($hex, 4, 2))];
    }

    /**
     * `$from` taken `$amount` (0–1) of the way towards `$to`.
     */
    public static function mix(string $from, string $to, float $amount): string
    {
        $a = self::channels($from);
        $b = self::channels($to);

        return sprintf(
            '#%02X%02X%02X',
            (int) round($a[0] + ($b[0] - $a[0]) * $amount),
            (int) round($a[1] + ($b[1] - $a[1]) * $amount),
            (int) round($a[2] + ($b[2] - $a[2]) * $amount),
        );
    }

    /** Relative luminance, 0 (black) to 1 (white). */
    public static function luminance(string $hex): float
    {
        [$r, $g, $b] = array_map(function (int $c): float {
            $c /= 255;

            return $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        }, self::channels($hex));

        return 0.2126 * $r + 0.7152 * $g + 0.0722 * $b;
    }

    /**
     * Whichever of two colours reads better on a background.
     */
    public static function readable(string $background, string $light, string $dark): string
    {
        return self::contrast($background, $light) >= self::contrast($background, $dark) ? $light : $dark;
    }

    public static function contrast(string $a, string $b): float
    {
        $la = self::luminance($a);
        $lb = self::luminance($b);

        return (max($la, $lb) + 0.05) / (min($la, $lb) + 0.05);
    }
}
