<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Money is held as integer nano units: 1/1_000_000_000 of the currency's
 * major unit (1 USD = 1_000_000_000). The currency itself is stored alongside
 * the amount (e.g. image_logs.currency); this class never assumes one.
 *
 * Provider prices are fractions of a cent and Pixelforge reports nine decimal
 * places, so nano units represent every provider cost exactly. Decimal
 * strings are converted with bcmath; floats are never used for money.
 */
final class Money
{
    public const SCALE = 9;

    public const NANO_PER_UNIT = 1_000_000_000;

    /** "0.046125000" -> 46125000 */
    public static function toNano(string $amount): int
    {
        if (! is_numeric($amount)) {
            throw new \InvalidArgumentException("Not a decimal amount: {$amount}");
        }

        return (int) bcmul($amount, (string) self::NANO_PER_UNIT, 0);
    }

    /**
     * 46125000 -> "0.046125000"
     *
     * @return numeric-string
     */
    public static function toDecimal(int $nano): string
    {
        return bcdiv((string) $nano, (string) self::NANO_PER_UNIT, self::SCALE);
    }

    /**
     * Apply a markup in basis points, rounding *up* to the next nano unit
     * so we never undercharge by a rounding error.
     */
    public static function applyMarkup(int $nano, int $basisPoints): int
    {
        $numerator = $nano * (10_000 + $basisPoints);

        return intdiv($numerator + 9_999, 10_000);
    }
}
