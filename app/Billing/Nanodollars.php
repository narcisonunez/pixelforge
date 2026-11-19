<?php

namespace App\Billing;

use InvalidArgumentException;

final class Nanodollars
{
    public const PER_DOLLAR = 1_000_000_000;

    public static function fromDecimal(string $usd): int
    {
        if (! preg_match('/^(-?)(\d+)(?:\.(\d{1,9}))?$/', trim($usd), $matches)) {
            throw new InvalidArgumentException("Not a dollar amount with at most 9 decimals: [{$usd}].");
        }

        $nanos = (int) $matches[2] * self::PER_DOLLAR + (int) str_pad($matches[3] ?? '', 9, '0');

        return $matches[1] === '-' ? -$nanos : $nanos;
    }

    public static function fromDollars(int $dollars): int
    {
        return $dollars * self::PER_DOLLAR;
    }

    public static function toDecimal(int $nanos): string
    {
        $sign = $nanos < 0 ? '-' : '';
        $nanos = abs($nanos);

        return sprintf('%s%d.%09d', $sign, intdiv($nanos, self::PER_DOLLAR), $nanos % self::PER_DOLLAR);
    }
}
