<?php

declare(strict_types=1);

namespace App\Data;

/**
 * A provider's cost range for a prompt, in nanodollars (provider cost, before markup).
 */
final readonly class CostEstimate
{
    /**
     * @param  list<array{label:string, detail:string, min:int, max:int}>  $lines  optional breakdown
     */
    public function __construct(
        public int $min,
        public int $max,
        public array $lines = [],
    ) {}
}
