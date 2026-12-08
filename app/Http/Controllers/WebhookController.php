<?php

namespace App\Http\Controllers;

use App\Events\WebhookEvent as WebhookReceived;
use App\Services\WebhookService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WebhookController extends Controller
{
    /**
     * Acknowledge fast; the work happens in WebhookEventListener (queued).
     *
     * The signature is checked here because it is computed over the raw
     * request body and headers, which the queued listener won't have. It's a
     * cheap in-memory check, and forged requests never reach the queue.
     */
    public function __invoke(Request $request, string $gateway): JsonResponse
    {
        $handler = WebhookService::init($gateway);

        $handler->verify($request);

        $payload = $request->json()->all();

        event(new WebhookReceived($payload, $gateway));

        return response()->json(['received' => true]);
    }
}
