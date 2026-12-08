<?php

declare(strict_types=1);

namespace App\Interfaces;

use App\Data\CostEstimate;
use App\Data\GenerationResult;
use App\Data\ImagePrompt;
use App\Exceptions\ImageGenerationException;

interface ImageGenerator
{
    /**
     * Submit a generation exactly once (no internal retries). `$reference` is
     * our id for the request: providers must use it for idempotency, so
     * resubmitting the same reference never creates a second generation.
     *
     * @throws ImageGenerationException
     */
    public function generate(ImagePrompt $prompt, string $reference): GenerationResult;

    /**
     * Current state of a generation, by the provider's id.
     *
     * @throws ImageGenerationException
     */
    public function fetch(string $providerId): GenerationResult;

    /**
     * Provider cost range for a prompt, before it is submitted.
     */
    public function estimate(ImagePrompt $prompt): CostEstimate;
}
