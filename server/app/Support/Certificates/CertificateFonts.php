<?php

namespace App\Support\Certificates;

/**
 * The faces a certificate is set in (ADR 0111), as `@font-face` rules and the
 * stacks that name them.
 *
 * The bundled faces live in `public/fonts/certificates`: the PDF reads them from
 * disk (the folder is inside the renderer's reach), a browser fetches them from
 * the same folder over HTTP. Every family declares all four styles, mapping a
 * missing bold or italic to its nearest face, because the PDF renderer would
 * otherwise draw the missing style in a different typeface altogether.
 */
final class CertificateFonts
{
    /** Where the bundled faces are, on disk. */
    public static function directory(): string
    {
        return str_replace('\\', '/', public_path('fonts/certificates'));
    }

    /**
     * The `@font-face` rules for the faces a design uses.
     *
     * @param  list<string>  $keys
     */
    public static function faces(array $keys, bool $screen): string
    {
        $base = $screen ? '/fonts/certificates' : self::directory();
        $css = '';

        foreach (array_unique($keys) as $key) {
            $files = CertificateCatalogue::FONTS[$key]['files'] ?? null;

            if ($files === null) {
                continue;
            }

            foreach (['normal' => ['normal', 'normal'], 'bold' => ['bold', 'normal'], 'italic' => ['normal', 'italic'], 'bold_italic' => ['bold', 'italic']] as $style => [$weight, $slant]) {
                $css .= "@font-face { font-family: 'cert-{$key}'; font-weight: {$weight}; font-style: {$slant}; "
                    ."src: url(\"{$base}/{$files[$style]}.ttf\") format('truetype'); }\n";
            }
        }

        return $css;
    }

    /** The CSS font stack for a face, falling back to the built-in face of its kind. */
    public static function stack(string $key): string
    {
        $font = CertificateCatalogue::FONTS[$key] ?? CertificateCatalogue::FONTS['dejavu-serif'];
        $fallback = $font['category'] === 'sans' ? "'DejaVu Sans', sans-serif" : "'DejaVu Serif', serif";

        return isset($font['files']) ? "'cert-{$key}', {$fallback}" : "'{$font['system']}', {$fallback}";
    }
}
