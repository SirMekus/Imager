<?php

declare(strict_types=1);

namespace App\Enums;

use App\Traits\CreatesArrayFromValues;

enum ImageProvider: string
{
    use CreatesArrayFromValues;
    case PIXEL_FORGE = 'pixel-forge';
    // more image providers can be added here provided they have their image class implemented
}
