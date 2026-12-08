<?php

declare(strict_types=1);

namespace App\Data;

use App\Enums\ImageStatus;
use Carbon\CarbonImmutable;

/**
 * A provider's view of a generation, normalised to one shape. Every
 * ImageGenerator returns this, so the rest of the app never touches a
 * provider's raw payload.
 */
final readonly class GenerationResult
{
    /**
     * @param  string|null  $reference  our reference echoed back by the provider, if it supports metadata
     * @param  int|null  $providerCost  what the provider charges us, in nano units of the provider's currency; set once the cost is final
     * @param  array<string, int>  $usage  provider usage counters, kept for auditing
     * @param  array<string, mixed>  $meta  any other provider details worth keeping (e.g. rates)
     */
    public function __construct(
        public string $providerId,
        public ImageStatus $status,
        public ?string $reference = null,
        public ?string $imageUrl = null,
        public ?CarbonImmutable $imageExpiresAt = null,
        public ?int $providerCost = null,
        public array $usage = [],
        public array $meta = [],
        public ?string $errorCode = null,
        public ?string $errorMessage = null,
        public ?CarbonImmutable $startedAt = null,
        public ?CarbonImmutable $completedAt = null,
    ) {}
}
