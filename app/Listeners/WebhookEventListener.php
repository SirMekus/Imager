<?php

namespace App\Listeners;

use App\Events\WebhookEvent;
use App\Services\WebhookService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Processes verified webhooks off the request cycle. Each provider handles
 * its own payload via WebhookHandler::handleWebhook().
 */
class WebhookEventListener implements ShouldQueue
{
    use InteractsWithQueue;

    public int $tries = 5;

    /** @var list<int> seconds between attempts */
    public array $backoff = [30, 60, 120, 300, 600];

    public function handle(WebhookEvent $event): void
    {
        WebhookService::init($event->gateway)->handleWebhook($event->payload);
    }

    public function failed(WebhookEvent $event, Throwable $e): void
    {
        // The provider already got its 200, so it won't resend. Polling
        // (generations:sync) will still bring the generation up to date.
        Log::error('Webhook processing failed', [
            'gateway' => $event->gateway,
            'event' => $event->payload['id'] ?? null,
            'error' => $e->getMessage(),
        ]);
    }
}
