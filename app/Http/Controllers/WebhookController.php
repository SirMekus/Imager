<?php

namespace App\Http\Controllers;

use App\Enums\ImageProvider;
use App\Models\WebhookEvent;
use App\Services\GenerationService;
use App\Services\WebhookService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class WebhookController extends Controller
{
    public function __invoke(Request $request, string $gateway, GenerationService $generations): Response
    {
        $handler = WebhookService::init($gateway);
        $provider = ImageProvider::from($gateway);

        $handler->verify($request);
        $event = $handler->parse($request);

        // Recording the event and applying it happen in one transaction: if
        // applying fails, the event row rolls back too and the provider's retry
        // is processed normally. A duplicate delivery inserts nothing and is a no-op.
        DB::transaction(function () use ($provider, $event, $generations) {
            $inserted = WebhookEvent::query()->insertOrIgnore([
                'provider' => $provider->value,
                'event_id' => $event->id,
                'type' => $event->type,
                'generation_id' => $event->generation?->providerId,
                'payload' => json_encode($event->payload),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            if ($inserted === 0) {
                Log::info('Duplicate webhook ignored', ['provider' => $provider->value, 'event' => $event->id]);

                return;
            }

            if ($event->generation === null) {
                return; // e.g. ping
            }

            $log = $generations->findFor($provider, $event->generation);
            if ($log === null) {
                Log::warning('Webhook for unknown generation', ['provider' => $provider->value, 'generation' => $event->generation->providerId]);

                return;
            }

            $generations->apply($log, $event->generation);
        });

        return response()->noContent();
    }
}
