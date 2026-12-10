<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\Currency;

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
     * The text to show for an amount: exact, never rounded, with at least two
     * decimals and other trailing zeros dropped. 69793750 -> "$0.06979375".
     * An unknown amount (null) is shown as a dash.
     */
    public static function format(?int $nano, Currency $currency): string
    {
        if ($nano === null) {
            return '—';
        }

        $abs = abs($nano);
        $whole = number_format(intdiv($abs, self::NANO_PER_UNIT));
        $fraction = str_pad((string) ($abs % self::NANO_PER_UNIT), self::SCALE, '0', STR_PAD_LEFT);
        $fraction = str_pad(rtrim($fraction, '0'), 2, '0');

        return ($nano < 0 ? '-' : '').$currency->symbol().$whole.'.'.$fraction;
    }

    /** "$0.05 – $0.08", or a single amount when both ends match. */
    public static function formatRange(int $min, int $max, Currency $currency): string
    {
        return $min === $max
            ? self::format($min, $currency)
            : self::format($min, $currency).' – '.self::format($max, $currency);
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
