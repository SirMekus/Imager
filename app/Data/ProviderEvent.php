<?php

declare(strict_types=1);

namespace App\Data;

/**
 * A verified, parsed provider webhook.
 */
final readonly class ProviderEvent
{
    /**
     * @param  array<string, mixed>  $payload  raw event, stored for auditing
     */
    public function __construct(
        public string $id,
        public string $type,
        public ?GenerationResult $generation,
        public array $payload,
    ) {}
}
