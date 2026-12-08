<?php

declare(strict_types=1);

namespace App\Enums;

use App\Traits\CreatesArrayFromValues;

enum ImageQuality: string
{
    use CreatesArrayFromValues;
    case HIGH = 'high';
    case MEDIUM = 'medium';
    case LOW = 'low';
}
