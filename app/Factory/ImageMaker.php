<?php

namespace App\Factory;

use App\Enums\ImageProvider;
use App\Interfaces\ImageGenerator;
use App\Repositories\PixelForge;

/**
 * Picks the image generator for a provider.
 */
class ImageMaker
{
    public static function init(ImageProvider|string $platform): ImageGenerator
    {
        $provider = $platform instanceof ImageProvider ? $platform : ImageProvider::from($platform);

        return match ($provider) {
            ImageProvider::PIXEL_FORGE => app(PixelForge::class),
            // more image providers can be added here
        };
    }
}
