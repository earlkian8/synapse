<?php

namespace App\Support\Certificates;

use BaconQrCode\Renderer\Color\Rgb;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\Fill;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

/**
 * The drawn parts of a certificate (ADR 0111) — corner flourishes, the rule
 * under a title, a laurel, a seal, angled shapes and the QR code — as SVG data
 * URIs in the design's own colours.
 *
 * Drawn here rather than shipped as pictures so a colour change reaches them,
 * and kept to plain paths, polygons and circles with no transforms, which the
 * PDF renderer and every browser draw the same way. Each is placed with an
 * `<img>`: the page lays them out like any picture.
 */
final class CertificateOrnaments
{
    /**
     * A corner flourish: a bracket of two rules ending in a diamond. `$corner` is
     * tl, tr, bl or br; the drawing is mirrored to suit.
     */
    public static function corner(string $color, string $corner): string
    {
        $flipX = str_ends_with($corner, 'r');
        $flipY = str_starts_with($corner, 'b');
        $p = fn (float $x, float $y): string => self::n($flipX ? 100 - $x : $x).' '.self::n($flipY ? 100 - $y : $y);

        $svg = '<path d="M'.$p(6, 70).' L'.$p(6, 6).' L'.$p(70, 6).'" fill="none" stroke="'.$color.'" stroke-width="2.4"/>'
            .'<path d="M'.$p(15, 46).' L'.$p(15, 15).' L'.$p(46, 15).'" fill="none" stroke="'.$color.'" stroke-width="1"/>'
            .'<path d="M'.$p(6, 70).' L'.$p(6, 84).'" stroke="'.$color.'" stroke-width="0.8"/>'
            .'<path d="M'.$p(70, 6).' L'.$p(84, 6).'" stroke="'.$color.'" stroke-width="0.8"/>'
            .'<polygon points="'.$p(15, 9).' '.$p(21, 15).' '.$p(15, 21).' '.$p(9, 15).'" fill="'.$color.'"/>'
            .'<circle cx="'.self::n($flipX ? 76 : 24).'" cy="'.self::n($flipY ? 76 : 24).'" r="2.2" fill="'.$color.'"/>'
            .'<circle cx="'.self::n($flipX ? 94 : 6).'" cy="'.self::n($flipY ? 12 : 88).'" r="1.6" fill="'.$color.'"/>'
            .'<circle cx="'.self::n($flipX ? 12 : 88).'" cy="'.self::n($flipY ? 94 : 6).'" r="1.6" fill="'.$color.'"/>';

        return self::uri($svg, 100, 100);
    }

    /** The rule under a title: two lines meeting at a diamond. */
    public static function divider(string $color): string
    {
        $svg = '<path d="M0 6 L48 6" stroke="'.$color.'" stroke-width="0.9"/>'
            .'<path d="M72 6 L120 6" stroke="'.$color.'" stroke-width="0.9"/>'
            .'<circle cx="52.5" cy="6" r="1.3" fill="'.$color.'"/>'
            .'<circle cx="67.5" cy="6" r="1.3" fill="'.$color.'"/>'
            .'<polygon points="60 1.5 64.5 6 60 10.5 55.5 6" fill="'.$color.'"/>';

        return self::uri($svg, 120, 12);
    }

    /**
     * A laurel: two branches rising from a tie at the foot, leaves along each,
     * open at the top for whatever sits inside it.
     */
    public static function laurel(string $color): string
    {
        $cx = 100.0;
        $cy = 52.0;
        $r = 62.0;
        $shapes = '';

        foreach ([false, true] as $mirror) {
            $x = fn (float $value): float => $mirror ? 200 - $value : $value;
            $stem = [];

            for ($deg = 96; $deg <= 222; $deg += 6) {
                $t = deg2rad($deg);
                $stem[] = self::n($x($cx + $r * cos($t))).' '.self::n($cy + $r * sin($t));
            }

            $shapes .= '<path d="M'.implode(' L', $stem).'" fill="none" stroke="'.$color.'" stroke-width="1.6"/>';

            $i = 0;

            for ($deg = 104; $deg <= 214; $deg += 11, $i++) {
                $t = deg2rad($deg);
                $base = [$cx + $r * cos($t), $cy + $r * sin($t)];
                // Along the stem (towards its tip), turned out or in by turns.
                $tangent = [sin($t), -cos($t)];
                $normal = [cos($t), sin($t)];
                $side = $i % 2 === 0 ? 1 : -1;
                $length = 15 - ($deg - 104) / 22;
                $dir = self::unit([$tangent[0] + 0.75 * $side * $normal[0], $tangent[1] + 0.75 * $side * $normal[1]]);
                $tip = [$base[0] + $dir[0] * $length, $base[1] + $dir[1] * $length];
                $mid = [($base[0] + $tip[0]) / 2, ($base[1] + $tip[1]) / 2];
                $perp = [-$dir[1] * $length * 0.32, $dir[0] * $length * 0.32];

                $shapes .= '<path d="M'.self::n($x($base[0])).' '.self::n($base[1])
                    .' Q'.self::n($x($mid[0] + $perp[0])).' '.self::n($mid[1] + $perp[1]).' '.self::n($x($tip[0])).' '.self::n($tip[1])
                    .' Q'.self::n($x($mid[0] - $perp[0])).' '.self::n($mid[1] - $perp[1]).' '.self::n($x($base[0])).' '.self::n($base[1])
                    .' Z" fill="'.$color.'"/>';
            }
        }

        // The tie where the branches cross.
        $shapes .= '<circle cx="100" cy="'.self::n($cy + $r).'" r="2.6" fill="'.$color.'"/>';

        return self::uri($shapes, 200, 120);
    }

    /**
     * A seal: a rosette with a ring inside it. Its words are set over it by the
     * page, in the design's own face.
     */
    public static function seal(string $color, string $ring): string
    {
        $points = [];

        for ($i = 0; $i < 48; $i++) {
            $t = deg2rad($i * 7.5);
            $radius = $i % 2 === 0 ? 50 : 45.5;
            $points[] = self::n(50 + $radius * cos($t)).' '.self::n(50 + $radius * sin($t));
        }

        $svg = '<polygon points="'.implode(' ', $points).'" fill="'.$color.'"/>'
            .'<circle cx="50" cy="50" r="39" fill="none" stroke="'.$ring.'" stroke-width="1.4"/>'
            .'<circle cx="50" cy="50" r="35.5" fill="none" stroke="'.$ring.'" stroke-width="0.6"/>';

        return self::uri($svg, 100, 100);
    }

    /**
     * The angled shapes of the Geometric layout for one top corner: a large
     * triangle in the main colour, a smaller one in the accent over it, and a
     * thin accent stripe along its edge.
     */
    public static function angles(string $primary, string $accent, bool $right): string
    {
        $p = fn (float $x, float $y): string => self::n($right ? 120 - $x : $x).' '.self::n($y);

        $svg = '<polygon points="'.$p(0, 0).' '.$p(100, 0).' '.$p(0, 100).'" fill="'.$primary.'"/>'
            .'<polygon points="'.$p(0, 0).' '.$p(52, 0).' '.$p(0, 52).'" fill="'.$accent.'"/>'
            .'<polygon points="'.$p(106, 0).' '.$p(110, 0).' '.$p(0, 110).' '.$p(0, 106).'" fill="'.$accent.'"/>';

        return self::uri($svg, 120, 120);
    }

    /**
     * The QR code for a link, dark on light so it scans on any paper.
     */
    public static function qr(string $url, string $dark, string $light = '#FFFFFF'): string
    {
        $style = new RendererStyle(240, 0, null, null, Fill::uniformColor(self::rgb($light), self::rgb($dark)));
        $svg = (new Writer(new ImageRenderer($style, new SvgImageBackEnd)))->writeString($url);

        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }

    private static function uri(string $shapes, int $width, int $height): string
    {
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="'.$width.'" height="'.$height.'" viewBox="0 0 '.$width.' '.$height.'">'.$shapes.'</svg>';

        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }

    private static function rgb(string $hex): Rgb
    {
        [$r, $g, $b] = CertificateColors::channels($hex);

        return new Rgb($r, $g, $b);
    }

    /**
     * @param  array{0: float, 1: float}  $v
     * @return array{0: float, 1: float}
     */
    private static function unit(array $v): array
    {
        $length = sqrt($v[0] ** 2 + $v[1] ** 2) ?: 1.0;

        return [$v[0] / $length, $v[1] / $length];
    }

    private static function n(float $value): string
    {
        return rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.');
    }
}
