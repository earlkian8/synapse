<?php

namespace App\Support\Certificates;

/**
 * The words of a certificate design, filled in (ADR 0111).
 *
 * A text says `{{field}}` where the record's value goes, `**…**` for bold and
 * `*…*` for italic; in the body a blank line starts a new paragraph and a single
 * line break stays one. Everything is escaped — what HR typed and what the
 * record holds alike — and a value is never read as markup, so a name with an
 * asterisk in it prints as it is. A field with no value prints nothing, and a
 * paragraph left empty by that is dropped rather than printed blank.
 */
final class CertificateText
{
    /** `{{ field }}`, spaces allowed inside the braces. */
    public const FIELD = '/\{\{\s*([a-z_]+)\s*\}\}/';

    /**
     * One line of text as HTML.
     *
     * @param  array<string, string|null>  $values
     */
    public static function line(string $text, array $values): string
    {
        return self::render(str_replace("\n", ' ', $text), $values);
    }

    /**
     * A text of paragraphs as a list of HTML paragraphs, the empty ones left out.
     *
     * @param  array<string, string|null>  $values
     * @return list<string>
     */
    public static function paragraphs(string $text, array $values): array
    {
        $paragraphs = preg_split('/\n\s*\n/', str_replace("\r\n", "\n", trim($text))) ?: [];

        return array_values(array_filter(
            array_map(fn (string $p): string => self::render(trim($p), $values, breaks: true), $paragraphs),
            fn (string $html): bool => trim(strip_tags(str_replace('&nbsp;', ' ', $html))) !== '',
        ));
    }

    /**
     * The fields a text names that are not in `$known`.
     *
     * @param  list<string>  $known
     * @return list<string>
     */
    public static function unknownFields(string $text, array $known): array
    {
        preg_match_all(self::FIELD, $text, $matches);

        return array_values(array_unique(array_diff($matches[1], $known)));
    }

    /**
     * @param  array<string, string|null>  $values
     */
    private static function render(string $text, array $values, bool $breaks = false): string
    {
        // Set each field aside behind a marker no one can type, so the markup
        // below never reaches into a value.
        $slots = [];
        $text = (string) preg_replace_callback(self::FIELD, function (array $m) use (&$slots, $values): string {
            $slots[] = e(trim((string) ($values[$m[1]] ?? '')));

            return "\u{E000}".(count($slots) - 1)."\u{E001}";
        }, $text);

        $html = e($text);
        $html = (string) preg_replace('/\*\*(.+?)\*\*/su', '<strong>$1</strong>', $html);
        $html = (string) preg_replace('/(?<![\*\w])\*(?!\s)(.+?)(?<!\s)\*(?![\*\w])/su', '<em>$1</em>', $html);

        if ($breaks) {
            $html = str_replace("\n", '<br>', $html);
        }

        $html = (string) preg_replace_callback("/\u{E000}(\\d+)\u{E001}/u", fn (array $m): string => $slots[(int) $m[1]] ?? '', $html);

        // Markup that only wrapped a field with no value.
        $html = (string) preg_replace('#<(strong|em)>\s*</\1>#u', '', $html);

        // Spaces doubled by a field with no value.
        return trim((string) preg_replace('/ {2,}/', ' ', $html));
    }
}
