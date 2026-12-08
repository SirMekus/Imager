<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

/**
 * A provider call failed. Providers translate their own errors into this so
 * callers only need to know: what to tell the user, and whether trying again
 * (with the same reference / idempotency key) can help.
 */
class ImageGenerationException extends RuntimeException
{
    /**
     * @param  string  $message  safe to show to the user
     * @param  string  $errorCode  provider error code, for logs and records
     * @param  bool  $retryable  false when the same request will always fail (e.g. content policy)
     */
    public function __construct(
        string $message,
        public readonly string $errorCode,
        public readonly bool $retryable,
    ) {
        parent::__construct($message);
    }
}
