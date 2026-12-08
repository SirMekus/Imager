<?php

declare(strict_types=1);

namespace App\Interfaces;

use App\Data\ProviderEvent;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;

interface WebhookHandler
{
    /**
     * @throws HttpException when the request is not authentic
     */
    public function verify(Request $request): void;

    /**
     * Parse a verified webhook into a normalised event.
     *
     * @throws HttpException when the payload is malformed
     */
    public function parse(Request $request): ProviderEvent;
}
