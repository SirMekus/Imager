<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Money is held as integer nanodollars (1 USD = 1_000_000_000 nano).
 *
 * Pixelforge prices are fractions of a cent and its usage report uses
 * nine decimal places, so nanodollars represent every provider cost exactly.
 * Decimal strings are converted with bcmath; floats are never used for money.
 */
final class Money
{
    public const SCALE = 9;

    public const NANO_PER_USD = 1_000_000_000;

    /** "0.046125000" -> 46125000 */
    public static function toNano(string $usd): int
    {
        if (! is_numeric($usd)) {
            throw new \InvalidArgumentException("Not a decimal amount: {$usd}");
        }

        return (int) bcmul($usd, (string) self::NANO_PER_USD, 0);
    }

    /**
     * 46125000 -> "0.046125000"
     *
     * @return numeric-string
     */
    public static function toUsd(int $nano): string
    {
        return bcdiv((string) $nano, (string) self::NANO_PER_USD, self::SCALE);
    }

    /**
     * Apply a markup in basis points, rounding *up* to the next nanodollar
     * so we never undercharge by a rounding error.
     */
    public static function applyMarkup(int $nano, int $basisPoints): int
    {
        $numerator = $nano * (10_000 + $basisPoints);

        return intdiv($numerator + 9_999, 10_000);
    }
}
