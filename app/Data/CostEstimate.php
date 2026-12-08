<?php

declare(strict_types=1);

namespace App\Data;

use App\Enums\Currency;

/**
 * A provider's cost range for a prompt, in nano units of $currency
 * (provider cost, before markup).
 */
final readonly class CostEstimate
{
    /**
     * @param  list<array{label:string, detail:string, min:int, max:int}>  $lines  optional breakdown
     */
    public function __construct(
        public int $min,
        public int $max,
        public Currency $currency,
        public array $lines = [],
    ) {}
}
