<?php

namespace App\Services;

use App\Enums\ImageProvider;
use App\Interfaces\WebhookHandler;
use App\Repositories\PixelForge;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class WebhookService
{
    public static function init(string $service): WebhookHandler
    {
        return match (ImageProvider::tryFrom($service)) {
            ImageProvider::PIXEL_FORGE => app(PixelForge::class),
            default => throw new NotFoundHttpException('Webhook service not supported: '.$service),
        };
    }
}
