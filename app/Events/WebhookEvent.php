<?php

namespace App\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * A provider webhook whose signature has been verified, waiting to be
 * processed. Carries plain data only, so it serialises cleanly onto the queue;
 * the provider's handler is resolved again when the listener runs.
 */
class WebhookEvent
{
    use Dispatchable;

    /**
     * @param  array<string, mixed>  $payload  the decoded webhook body
     * @param  string  $gateway  provider key, e.g. "pixel-forge" (see ImageProvider)
     */
    public function __construct(
        public array $payload,
        public string $gateway,
    ) {}
}
