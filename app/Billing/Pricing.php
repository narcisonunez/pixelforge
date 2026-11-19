<?php

namespace App\Billing;

final class Pricing
{
    private const TOKENS_PER_RATE_UNIT = 1_000_000;

    public static function providerCost(TokenUsage $usage, Rates $rates): int
    {
        $perMillionTokens = $usage->inputText * $rates->inputText
            + $usage->inputImage * $rates->inputImage
            + $usage->output * $rates->output
            + $usage->reasoning * $rates->reasoning;

        return self::divideRoundingUp($perMillionTokens, self::TOKENS_PER_RATE_UNIT);
    }

    public static function priceWithMarkup(int $providerCost, int $markupPercent): int
    {
        return self::divideRoundingUp($providerCost * (100 + $markupPercent), 100);
    }

    private static function divideRoundingUp(int $dividend, int $divisor): int
    {
        return intdiv($dividend + $divisor - 1, $divisor);
    }
}
