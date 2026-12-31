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

    /**
     * @param  iterable<int|string, mixed>  $values
     */
    public static function sum(iterable $values, int $scale = 2): string
    {
        $total = bcadd('0', '0', $scale);

        foreach ($values as $value) {
            $total = bcadd($total, (string) $value, $scale);
        }

        return $total;
    }
}
