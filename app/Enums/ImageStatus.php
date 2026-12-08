<?php

declare(strict_types=1);

namespace App\Enums;
enum ImageStatus: string
{
    case QUEUED = 'queued';
    case PROCESSING = 'processing';
    case SUCCEEDED = 'succeeded';
    case FAILED = 'failed';
}
