<?php

declare(strict_types=1);

namespace App\Enums;

enum UserRole: string
{
    /** Everyone who signs up. */
    case REGULAR = 'regular';

    /** Operators: can see the admin spend report. */
    case ADMIN = 'admin';
}
