<?php

declare(strict_types=1);

namespace App\Enums;

enum MediaCollection: string
{
    case IMAGE = 'image'; // a generation's output image
    // more image categories can be added here
}
