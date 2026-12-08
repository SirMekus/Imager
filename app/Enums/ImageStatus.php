<?php

declare(strict_types=1);

namespace App\Enums;

enum ImageStatus: string
{
    /** Recorded locally, not yet accepted by the provider (or the last attempt failed and can be retried). */
    case PENDING = 'pending';
    case QUEUED = 'queued';
    case PROCESSING = 'processing';
    case SUCCEEDED = 'succeeded';
    case FAILED = 'failed';

    /**
     * Position in the lifecycle pending -> queued -> processing -> succeeded|failed.
     * A generation only ever moves to a strictly higher rank, which is what
     * makes out-of-order webhooks harmless.
     */
    public function rank(): int
    {
        return match ($this) {
            self::PENDING => 0,
            self::QUEUED => 1,
            self::PROCESSING => 2,
            self::SUCCEEDED, self::FAILED => 3,
        };
    }

    public function isTerminal(): bool
    {
        return $this === self::SUCCEEDED || $this === self::FAILED;
    }

    public function canTransitionTo(self $next): bool
    {
        return $next->rank() > $this->rank();
    }

    /**
     * Accepted by the provider and still running: worth polling for updates.
     *
     * @return list<self>
     */
    public static function inFlight(): array
    {
        return [self::QUEUED, self::PROCESSING];
    }
}
