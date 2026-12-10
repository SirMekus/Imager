<?php

declare(strict_types=1);

namespace App\Traits;

trait CreatesArrayFromValues
{
    abstract public static function cases(): array;

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /** @return array<string, string> */
    public static function transform(): array
    {
        $paymentTypes = [];
        foreach (self::cases() as $case) {
            $paymentTypes[$case->value] = str_replace('_', ' ', ucfirst($case->value));
        }

        return $paymentTypes;
    }
}
