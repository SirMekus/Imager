<?php

declare(strict_types=1);

namespace App\Interfaces;

use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;

interface WebhookHandler
{
    /**
     * Check the request is authentic. Runs synchronously in the controller,
     * since signatures cover the raw body and headers.
     *
     * @throws HttpException when the request is not authentic
     */
    public function verify(Request $request): void;

    /**
     * Process a verified webhook payload. Runs on the queue; must be safe to
     * call more than once with the same payload (providers retry and
     * duplicate deliveries).
     *
     * @param  array<string, mixed>  $payload
     */
    public function handleWebhook(array $payload): void;
}
