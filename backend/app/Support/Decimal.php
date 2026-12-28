<?php

namespace App\Support;

/**
 * Exact decimal maths on numeric strings, rounding half away from zero.
 */
class Decimal
{
    public static function round(string $value, int $scale): string
    {
        return bcadd(bcround($value, $scale), '0', $scale);
    }

    public static function multiply(string $a, string $b, int $scale): string
    {
        return self::round(bcmul($a, $b, 10), $scale);
    }

    public static function divide(string $a, string $b, int $scale): string
    {
        return self::round(bcdiv($a, $b, 10), $scale);
    }
}
