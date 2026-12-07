<?php

namespace App\Support\Certificates;

/**
 * A certificate on the company's own artwork (ADR 0111): the whole page is
 * one picture made elsewhere, and what changes from one certificate to the
 * next is set in boxes the company placed on it.
 *
 * A box is kept in percent of the page, so it stays where it was put when the
 * paper changes. Here it becomes millimetres, and what goes in it is fitted:
 * a text is set at its size or smaller, never larger, until it fits its box
 * (a name on one line, the rest wrapped), so a long name or citation cannot
 * run over the artwork. The page also clips each box, in case the estimate
 * falls short.
 *
 * The estimate measures words by each kind of face's average letter width
 * (see {@see CertificateSheet::LETTER_WIDTH}), which suits the bundled faces.
 */
final class CertificateArtwork
{
    /** The smallest a text is set at to fit, in points. */
    private const MIN_PT = 4.0;

    /** Each step down while fitting. */
    private const STEP = 0.95;

    /** The share of a box's width a line is allowed to fill. */
    private const MEASURE = 0.94;

    /** How much wider bold letters run. */
    private const BOLD_WIDTH = 1.07;

    /** A word space, in ems. */
    private const SPACE = 0.28;

    /** Line heights, as multiples of the size. */
    private const LINE = ['title' => 1.12, 'name' => 1.2, 'body' => 1.4, 'default' => 1.3];

    /** Space between paragraphs, in ems. */
    private const PARAGRAPH_GAP = 0.45;

    /** The widest one signature is set, in millimetres: one signatory does not sign across the page. */
    private const MAX_SIGNATURE = 70;

    /** The white margin around a QR code, in millimetres. */
    private const QR_PAD = 1.2;

    /**
     * Each element shown, placed in millimetres and fitted.
     *
     * @param  array<string, mixed>  $sheet  What {@see CertificateSheet::build()} worked out for the page.
     * @return list<array<string, mixed>>
     */
    public static function place(PrintableCertificate $certificate, array $sheet, bool $screen): array
    {
        $design = $certificate->design;
        $elements = $design['artwork']['elements'];
        $w = (float) $sheet['w'];
        $h = (float) $sheet['h'];
        $placed = [];

        foreach (CertificateCatalogue::ARTWORK_ELEMENTS as $key => $meta) {
            $el = $elements[$key];

            if (! $el['show']) {
                continue;
            }

            $box = [
                'key' => $key,
                'left' => self::r($el['x'] / 100 * $w),
                'top' => self::r($el['y'] / 100 * $h),
                'width' => self::r($el['w'] / 100 * $w),
                'height' => self::r($el['h'] / 100 * $h),
                'align' => $el['align'],
                'valign' => $el['valign'],
                'color' => $el['color'],
            ];

            $item = match ($key) {
                'logo' => self::logo($box, $sheet['logo'] ?? null),
                'qr' => $design['show']['qr'] ? self::qr($box, $el, $certificate, $screen) : null,
                'signatures' => self::signatures($box, $el, $sheet['signatories'], $screen),
                'name' => self::text($box, $el, $sheet['name'] === '' ? [] : [e($sheet['name'])], 'name', $screen, nowrap: true),
                'title' => self::text($box, $el, self::lines($sheet['title']), 'title', $screen),
                'subtitle' => self::text($box, $el, self::lines($sheet['subtitle']), 'default', $screen),
                'body' => self::text($box, $el, $sheet['paragraphs'], 'body', $screen),
                'footer' => self::text($box, $el, self::lines($sheet['footer']), 'default', $screen),
                'details' => self::text($box, $el, self::details($sheet['meta']), 'default', $screen),
                default => null,
            };

            if ($item !== null) {
                $placed[] = $item;
            }
        }

        return $placed;
    }

    /**
     * The faces the shown elements are set in.
     *
     * @param  array<string, mixed>  $design
     * @return list<string>
     */
    public static function fonts(array $design): array
    {
        return array_values(array_unique(array_map(
            fn (array $el): string => $el['font'],
            array_filter($design['artwork']['elements'], fn (array $el): bool => $el['show']),
        )));
    }

    /**
     * A text, set at its size or the largest smaller size at which it fits.
     *
     * @param  array<string, mixed>  $box
     * @param  array<string, mixed>  $el
     * @param  list<string>  $paragraphs  HTML, escaped.
     * @return array<string, mixed>|null
     */
    private static function text(array $box, array $el, array $paragraphs, string $role, bool $screen, bool $nowrap = false): ?array
    {
        if ($paragraphs === []) {
            return null;
        }

        $category = CertificateCatalogue::FONTS[$el['font']]['category'];
        $line = self::LINE[$role] ?? self::LINE['default'];
        $plain = array_map(self::plain(...), $paragraphs);

        $pt = self::fit(
            fn (float $size): bool => self::height($plain, $box['width'], $size, $category, $el['bold'], $line, $nowrap) <= $box['height'],
            (float) $el['size'],
        );

        return [
            ...$box,
            'type' => 'text',
            'paragraphs' => $paragraphs,
            'nowrap' => $nowrap,
            'font' => CertificateFonts::stack($el['font']),
            'bold' => $el['bold'],
            'pt' => self::r($pt),
            'lh' => round($line * CertificateSheet::lineFactor($el['font'], $screen), 3),
            'gap' => self::r(self::PARAGRAPH_GAP * $pt * CertificateSheet::PT),
        ];
    }

    /**
     * The signatories side by side, each in an equal share of the box (up to
     * {@see self::MAX_SIGNATURE}), the row aligned as the box is: room above
     * the line for the signature, the name and title below it.
     *
     * @param  array<string, mixed>  $box
     * @param  array<string, mixed>  $el
     * @param  list<array{name: string, title: string, signature: ?string}>  $signatories
     * @return array<string, mixed>|null
     */
    private static function signatures(array $box, array $el, array $signatories, bool $screen): ?array
    {
        $count = count($signatories);

        if ($count === 0) {
            return null;
        }

        $category = CertificateCatalogue::FONTS[$el['font']]['category'];
        $cell = min(self::MAX_SIGNATURE, $box['width'] / $count);
        $row = $cell * $count;
        $measure = max(4, $cell - 4);
        $nameLine = self::LINE['default'];
        $longest = max(array_map(fn (array $s): int => max(mb_strlen(self::plain($s['name'])), (int) ceil(mb_strlen(self::plain($s['title'])) * 0.85)), $signatories));

        // The words under the line take at most half the box, and each name one line.
        $words = fn (float $pt): float => $pt * CertificateSheet::PT * ($nameLine + 0.85 * $nameLine) + 1.6;
        $pt = self::fit(
            fn (float $size): bool => $words($size) <= $box['height'] * 0.55
                && $longest * $size * CertificateSheet::PT * CertificateSheet::LETTER_WIDTH[$category] * self::BOLD_WIDTH <= $measure,
            (float) $el['size'],
        );

        // The signature's room: what is left above the words, no taller than a signature is wide.
        $ink = min($box['height'] - $words($pt) - 0.4, $measure / 2.4);
        $ink = $ink < 4 ? 0.0 : $ink;
        $lineFactor = CertificateSheet::lineFactor($el['font'], $screen);

        return [
            ...$box,
            'type' => 'signatures',
            'cell' => self::r($cell),
            'row' => self::r($row),
            'offset' => self::r(match ($box['align']) {
                'left' => 0,
                'right' => $box['width'] - $row,
                default => ($box['width'] - $row) / 2,
            }),
            'signatories' => $signatories,
            'font' => CertificateFonts::stack($el['font']),
            'pt' => self::r($pt),
            'titlePt' => self::r($pt * 0.85),
            'lh' => round($nameLine * $lineFactor, 3),
            'ink' => self::r($ink),
            'rule' => CertificateColors::mix($el['color'], '#FFFFFF', 0.35),
        ];
    }

    /**
     * The QR code with, under it when there is room, its code and where to
     * check it — set as one group in the box.
     *
     * @param  array<string, mixed>  $box
     * @param  array<string, mixed>  $el
     * @return array<string, mixed>
     */
    private static function qr(array $box, array $el, PrintableCertificate $certificate, bool $screen): array
    {
        $code = $certificate->code ?? CertificateVerifications::SAMPLE;
        $address = (string) preg_replace('#^https?://#', '', route('certificates.verify.index'));
        $category = CertificateCatalogue::FONTS[$el['font']]['category'];
        $line = self::LINE['default'];

        // The caption fits the box's width on one line each, or is left off.
        $longest = max(mb_strlen($address), mb_strlen('Code '.CertificateVerifications::display($code)));
        $pt = min((float) $el['size'], $box['width'] * self::MEASURE / ($longest * CertificateSheet::LETTER_WIDTH[$category] * CertificateSheet::PT));
        $captionHeight = 2 * $pt * CertificateSheet::PT * $line + 1;
        $caption = $pt >= self::MIN_PT && $box['height'] - $captionHeight >= 10;

        $size = min($box['width'], $caption ? $box['height'] - $captionHeight : $box['height']);
        $group = $size + ($caption ? $captionHeight : 0);

        $left = match ($box['align']) {
            'left' => $box['left'],
            'right' => $box['left'] + $box['width'] - $size,
            default => $box['left'] + ($box['width'] - $size) / 2,
        };
        $top = match ($box['valign']) {
            'top' => $box['top'],
            'bottom' => $box['top'] + $box['height'] - $group,
            default => $box['top'] + ($box['height'] - $group) / 2,
        };

        // A QR code reads only dark on light: the element's colour when it is dark enough.
        $dark = CertificateColors::luminance($el['color']) < 0.3 ? $el['color'] : '#111111';

        return [
            ...$box,
            'type' => 'qr',
            'image' => CertificateOrnaments::qr(CertificateVerifications::url($code), $dark),
            'qrLeft' => self::r($left),
            'qrTop' => self::r($top),
            'qrSize' => self::r($size),
            'qrImage' => self::r(max(1, $size - 2 * self::QR_PAD)),
            'caption' => $caption ? [
                'top' => self::r($top + $size + 1),
                'code' => CertificateVerifications::display($code),
                'address' => $address,
                'font' => CertificateFonts::stack($el['font']),
                'pt' => self::r($pt),
                'lh' => round($line * CertificateSheet::lineFactor($el['font'], $screen), 3),
            ] : null,
        ];
    }

    /**
     * The company's logo, as large as fits the box, kept in proportion.
     *
     * @param  array<string, mixed>  $box
     * @return array<string, mixed>|null
     */
    private static function logo(array $box, ?string $logo): ?array
    {
        if ($logo === null) {
            return null;
        }

        $size = self::pictureSize($logo);
        $aspect = $size === null ? 1.0 : $size['width'] / max(1, $size['height']);
        $width = min($box['width'], $box['height'] * $aspect);
        $height = $width / $aspect;

        return [
            ...$box,
            'type' => 'logo',
            'src' => $logo,
            'imgLeft' => self::r(match ($box['align']) {
                'left' => $box['left'],
                'right' => $box['left'] + $box['width'] - $width,
                default => $box['left'] + ($box['width'] - $width) / 2,
            }),
            'imgTop' => self::r(match ($box['valign']) {
                'top' => $box['top'],
                'bottom' => $box['top'] + $box['height'] - $height,
                default => $box['top'] + ($box['height'] - $height) / 2,
            }),
            'imgWidth' => self::r($width),
            'imgHeight' => self::r($height),
        ];
    }

    /**
     * The number and dates, a line each: the label, then the value in bold.
     *
     * @param  list<array{label: string, value: string}>  $meta
     * @return list<string>
     */
    private static function details(array $meta): array
    {
        if ($meta === []) {
            return [];
        }

        return [implode('<br>', array_map(
            fn (array $item): string => e($item['label']).' <strong>'.e($item['value']).'</strong>',
            $meta,
        ))];
    }

    /**
     * A single line of HTML as a paragraph list, empty when it says nothing.
     *
     * @return list<string>
     */
    private static function lines(string $html): array
    {
        return trim(strip_tags($html)) === '' ? [] : [$html];
    }

    /**
     * The largest size from `$start` down at which `$fits` holds.
     *
     * @param  callable(float): bool  $fits
     */
    private static function fit(callable $fits, float $start): float
    {
        for ($size = $start; $size > self::MIN_PT; $size *= self::STEP) {
            if ($fits($size)) {
                return $size;
            }
        }

        return self::MIN_PT;
    }

    /**
     * How tall paragraphs are when set in a width, in millimetres — or, for a
     * text that keeps to one line, infinitely tall when it does not fit across.
     *
     * @param  list<string>  $paragraphs  Plain text; a line break is "\n".
     */
    private static function height(array $paragraphs, float $width, float $pt, string $category, bool $bold, float $line, bool $nowrap): float
    {
        $em = $pt * CertificateSheet::PT;
        $letter = $em * CertificateSheet::LETTER_WIDTH[$category] * ($bold ? self::BOLD_WIDTH : 1);
        $measure = $width * self::MEASURE;
        $lines = 0;

        foreach ($paragraphs as $paragraph) {
            foreach (explode("\n", $paragraph) as $text) {
                if ($nowrap) {
                    if (mb_strlen($text) * $letter > $measure) {
                        return INF;
                    }

                    $lines++;

                    continue;
                }

                $lines += self::wrap($text, $measure, $letter, $em * self::SPACE);
            }
        }

        $gaps = max(0, count($paragraphs) - 1) * self::PARAGRAPH_GAP * $em;

        return $lines * $em * $line + $gaps;
    }

    /** How many lines a text wraps to, word by word. */
    private static function wrap(string $text, float $measure, float $letter, float $space): int
    {
        $words = preg_split('/\s+/u', trim($text), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        if ($words === []) {
            return 1;
        }

        $lines = 1;
        $run = 0.0;

        foreach ($words as $word) {
            $length = mb_strlen($word) * $letter;

            // A word longer than the line breaks across lines of its own.
            if ($length > $measure) {
                $lines += ($run > 0 ? 1 : 0) + (int) floor($length / $measure);
                $run = fmod($length, $measure);

                continue;
            }

            if ($run > 0 && $run + $space + $length > $measure) {
                $lines++;
                $run = $length;
            } else {
                $run += ($run > 0 ? $space : 0) + $length;
            }
        }

        return $lines;
    }

    /** HTML as the plain text it reads as, a line break kept as "\n". */
    private static function plain(string $html): string
    {
        $text = (string) preg_replace('#<br\s*/?>#i', "\n", $html);

        return html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    /**
     * A data URI picture's size in pixels.
     *
     * @return array{width: int, height: int}|null
     */
    private static function pictureSize(string $uri): ?array
    {
        if (! preg_match('#^data:[^;]+;base64,(.+)$#s', $uri, $m)) {
            return null;
        }

        $info = @getimagesizefromstring((string) base64_decode($m[1], true));

        return $info === false ? null : ['width' => (int) $info[0], 'height' => (int) $info[1]];
    }

    private static function r(float $value): float
    {
        return round($value, 2);
    }
}
