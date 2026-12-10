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

    /**
     * Plain-array form for the cache. The cache refuses to unserialize
     * objects (config/cache.php, serializable_classes), and enums are
     * objects too, so the currency is stored as its code.
     *
     * @return array{currency: string, days: array<string, array{generations:int, cost:int}>}
     */
    public function toArray(): array
    {
        return ['currency' => $this->currency->value, 'days' => $this->days];
    }

    /**
     * @param  array{currency: string, days: array<string, array{generations:int, cost:int}>}  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(Currency::from($data['currency']), $data['days']);
    }
}
