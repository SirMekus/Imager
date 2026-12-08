<?php

declare(strict_types=1);

namespace App\Enums;
enum Currency: string
{
    case NGN = 'NGN';
    case USD = 'USD';

    public function symbol(): string
    {
        return match ($this) {
            self::NGN => '₦',
            self::USD => '$',
            default => '₦'
        };
    }
}
