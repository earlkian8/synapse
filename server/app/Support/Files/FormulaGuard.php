<?php

namespace App\Support\Files;

/**
 * Keeps text a spreadsheet would run as a formula from running ("CSV
 * injection"). An applicant names themselves on the public careers page; typed
 * as `=HYPERLINK(...)`, that name must open in Excel as the text it is.
 *
 * Shared by every CSV the system writes — the data export's and the reports'.
 */
final class FormulaGuard
{
    /** Characters that make a spreadsheet treat a cell as a formula. */
    public const PREFIXES = ['=', '+', '-', '@', "\t", "\r"];

    /** The text, with a leading apostrophe when it would otherwise be a formula. Numbers pass: -5 is -5. */
    public static function text(string $value): string
    {
        if ($value !== '' && in_array($value[0], self::PREFIXES, true) && ! is_numeric($value)) {
            return "'".$value;
        }

        return $value;
    }
}
