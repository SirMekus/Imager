<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

/**
 * The user's available credit doesn't cover a generation's maximum price.
 * Amounts are nano units of the credit currency.
 */
class InsufficientCreditsException extends RuntimeException
{
    public function __construct(
        public readonly int $required,
        public readonly int $available,
    ) {
        parent::__construct('You do not have enough credits for this image. Please buy more credits and try again.');
    }
}
