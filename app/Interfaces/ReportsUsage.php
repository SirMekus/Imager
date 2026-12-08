<?php

declare(strict_types=1);

namespace App\Interfaces;

use App\Data\ProviderUsage;
use App\Exceptions\ImageGenerationException;

/**
 * A provider that can report its own billed usage, for reconciliation.
 */
interface ReportsUsage
{
    /** Longest range one call may cover, in days (inclusive). */
    public function maxUsageDays(): int;

    /**
     * Daily usage between two UTC dates (Y-m-d, inclusive).
     *
     * @throws ImageGenerationException
     */
    public function dailyUsage(string $startDate, string $endDate): ProviderUsage;
}
