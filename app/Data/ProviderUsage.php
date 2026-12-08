<?php

declare(strict_types=1);

namespace App\Data;

use App\Enums\Currency;

/**
 * What a provider says it charged us, per UTC day.
 */
final readonly class ProviderUsage
{
    /**
     * @param  array<string, array{generations:int, cost:int}>  $days  keyed by Y-m-d; cost in nano units of $currency
     */
    public function __construct(
        public Currency $currency,
        public array $days,
    ) {}
}
