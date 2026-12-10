<?php

namespace App\Http\Resources;

use App\Models\ImageLog;
use App\Support\Money;
use Illuminate\Http\Request;

/**
 * A generation as an admin sees it: everything the owner sees, plus who
 * made it and the details users never see (what the provider charged us,
 * our profit, token usage, the provider's own id and the raw error code).
 *
 * @mixin ImageLog
 */
class AdminImageResource extends ImageResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $charged = $this->actual_cost;
        $providerCost = $this->provider_cost;
        $profit = $charged !== null && $providerCost !== null ? $charged - $providerCost : null;
        $base = parent::toArray($request);

        return [
            ...$base,
            // Admins never retry someone else's generation.
            'can_retry' => false,
            'user' => $this->user === null ? null : [
                'id' => $this->user->id,
                'name' => $this->user->name,
                'email' => $this->user->email,
            ],
            'provider_cost' => $providerCost,
            'profit' => $profit,
            'formatted' => [
                ...$base['formatted'],
                'provider_cost' => $this->formatted_provider_cost,
                'profit' => Money::format($profit, $this->currency),
            ],
            'provider_reference' => $this->image_tag,
            'usage' => $this->usage ?? [],
            'error_code' => $this->error['code'] ?? null,
            'started_at' => $this->started_at?->toIso8601String(),
            'last_synced_at' => $this->last_synced_at?->toIso8601String(),
        ];
    }
}
