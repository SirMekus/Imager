<?php

namespace App\Models;

use App\Enums\Currency;
use App\Enums\ImageProvider;
use App\Enums\ImageQuality;
use App\Enums\ImageStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

/**
 * One image generation request. Money columns are integer nanodollars.
 *
 * @property int $id
 * @property int $user_id
 * @property string $reference
 * @property string|null $image_tag
 * @property ImageProvider $provider
 * @property string $prompt
 * @property string $size
 * @property ImageQuality $quality
 * @property list<string>|null $reference_url
 * @property ImageStatus $status
 * @property int $estimated_cost_min
 * @property int $estimated_cost
 * @property int|null $provider_cost
 * @property int|null $actual_cost
 * @property Currency $currency
 * @property array<string, int>|null $usage
 * @property array{code?:string, message?:string}|null $error
 * @property string|null $image
 * @property CarbonImmutable|null $image_expires_at
 * @property CarbonImmutable|null $started_at
 * @property CarbonImmutable|null $completed_at
 * @property CarbonImmutable|null $last_synced_at
 * @property array<string, mixed>|null $meta
 * @property CarbonImmutable $created_at
 */
class ImageLog extends Model implements HasMedia
{
    use InteractsWithMedia;

    protected $guarded = ['id'];

    /** URLs use our reference (a UUID) rather than the sequential id. */
    public function getRouteKeyName(): string
    {
        return 'reference';
    }

    protected function casts(): array
    {
        return [
            'reference_url' => 'array',
            'usage' => 'array',
            'error' => 'array',
            'meta' => 'array',
            'status' => ImageStatus::class,
            'currency' => Currency::class,
            'quality' => ImageQuality::class,
            'provider' => ImageProvider::class,
            'estimated_cost_min' => 'integer',
            'estimated_cost' => 'integer',
            'provider_cost' => 'integer',
            'actual_cost' => 'integer',
            'image_expires_at' => 'datetime',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
            'last_synced_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Accepted by the provider and still running.
     *
     * @param  Builder<ImageLog>  $query
     */
    public function scopeInFlight(Builder $query): void
    {
        $query->whereIn('status', ImageStatus::inFlight());
    }

    /** Not yet accepted by the provider; the user may submit it again with the same reference. */
    public function canRetry(): bool
    {
        return $this->status === ImageStatus::PENDING;
    }

    /**
     * @return array<string, mixed>
     */
    public function toFrontend(): array
    {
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
            'estimated_cost_min' => $this->estimated_cost_min,
            'estimated_cost' => $this->estimated_cost,
            'actual_cost' => $this->actual_cost,
            'image_url' => $this->image,
            'image_expired' => $this->image_expires_at?->isPast() ?? false,
            'error' => $this->error['message'] ?? null,
            'created_at' => $this->created_at->toIso8601String(),
            'completed_at' => $this->completed_at?->toIso8601String(),
        ];
    }
}
