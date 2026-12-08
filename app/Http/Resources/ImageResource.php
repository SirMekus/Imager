<?php

namespace App\Http\Resources;

use App\Models\ImageLog;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * An ImageLog as the front end sees it. Money fields are integer nano units
 * (1/1_000_000_000) of `currency`.
 *
 * @mixin ImageLog
 */
class ImageResource extends JsonResource
{
    /**
     * A single generation is sent as a flat object (no "data" key).
     * Paginated collections still come as {data, links, meta}.
     *
     * @var string|null
     */
    public static $wrap = null;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $storedUrl = $this->storedImageUrl();

        return [
            'id' => $this->id,
            'reference' => $this->reference,
            'prompt' => $this->prompt,
            'size' => $this->size,
            'quality' => $this->quality->value,
            'reference_images' => $this->reference_url ?? [],
            'provider' => $this->provider->value,
            'status' => $this->status->value,
            'can_retry' => $this->canRetry(),
            'currency' => $this->currency->value,
            'estimated_cost_min' => $this->estimated_cost_min,
            'estimated_cost' => $this->estimated_cost,
            'actual_cost' => $this->actual_cost,
            // Prefer our stored copy (signed, expiring link); fall back to the provider link until it's downloaded.
            'image_url' => $storedUrl ?? $this->image,
            'image_stored' => $storedUrl !== null,
            'image_expired' => $storedUrl === null && ($this->image_expires_at?->isPast() ?? false),
            'error' => $this->error['message'] ?? null,
            'created_at' => $this->created_at->toIso8601String(),
            'completed_at' => $this->completed_at?->toIso8601String(),
        ];
    }
}
