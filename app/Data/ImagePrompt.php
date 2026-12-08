<?php

declare(strict_types=1);

namespace App\Data;

/**
 * What the user asked for, independent of any provider.
 */
final readonly class ImagePrompt
{
    /**
     * @param  list<string>  $referenceImages
     */
    public function __construct(
        public string $prompt,
        public string $size,
        public string $quality,
        public array $referenceImages = [],
    ) {}
}
