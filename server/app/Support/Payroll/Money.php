<?php

namespace App\Support\Payroll;

/**
 * Pesos and centavos (ADR 0118). Every amount on a payslip line is rounded to
 * the centavo, half up, when the line is made; totals are sums of rounded lines,
 * so a payslip always adds up to what it shows.
 */
final class Money
{
    public static function round(float $amount): float
    {
        $rounded = round($amount, 2, PHP_ROUND_HALF_UP);

        // No "-0.00" on a payslip.
        return $rounded == 0.0 ? 0.0 : $rounded;
    }

    /**
     * @param  iterable<float|int|string|null>  $amounts
     */
    public static function sum(iterable $amounts): float
    {
        $cents = 0;

        foreach ($amounts as $amount) {
            $cents += (int) round((float) $amount * 100);
        }

        return self::round($cents / 100);
    }

    /** "₱12,345.67", "−₱250.00". */
    public static function format(float $amount): string
    {
        return ($amount < 0 ? '−' : '').'₱'.number_format(abs($amount), 2);
    }
}
