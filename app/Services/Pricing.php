<?php

declare(strict_types=1);

namespace App\Services;

use App\Support\Money;

/**
 * What we charge users. Provider-agnostic: providers report their own cost
 * in nano units of their currency and we add our markup on top.
 */
class Pricing
{
    public function __construct(private readonly int $markupBps) {}

    public function userPrice(int $providerCostNano): int
    {
        return Money::applyMarkup($providerCostNano, $this->markupBps);
    }

    public function markupBps(): int
    {
        return $this->markupBps;
    }
}
