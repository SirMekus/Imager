<?php

namespace App\Models;

use App\Enums\Currency;
use App\Enums\ImageProvider;
use App\Enums\ImageQuality;
use App\Enums\ImageStatus;
use App\Enums\MediaCollection;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * One image generation request. Money columns are integer nano units
 * (1/1_000_000_000) of the currency in `currency`.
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
 * @property int $reserved_cost
 * @property Currency $currency
 * @property array<string, int>|null $usage
 * @property array{code?:string, message?:string}|null $error
 * @property string|null $image
 * @property CarbonImmutable|null $image_expires_at
 * @property CarbonImmutable|null $started_at
 * @property CarbonImmutable|null $completed_at
 * @property CarbonImmutable|null $last_synced_at
 * @property array<string, mixed>|null $meta
 * @property-read string $formatted_estimated_cost_min
 * @property-read string $formatted_estimated_cost
 * @property-read string $formatted_provider_cost
 * @property-read string $formatted_actual_cost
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
            'reserved_cost' => 'integer',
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
     * Generated images are kept on the private disk. They are only reachable
     * through signed, expiring URLs (see storedImageUrl()).
     */
    public function registerMediaCollections(): void
    {
        $this->addMediaCollection(MediaCollection::IMAGE->value)
            ->singleFile()
            // Private either way: 'local' (signed serve route) in development,
            // the Wasmer volume over S3 in production (MEDIA_DISK).
            ->useDisk(config('media-library.disk_name'))
            ->acceptsMimeTypes(['image/png', 'image/jpeg', 'image/webp']);
    }

    /** The locally stored copy of the generated image, if downloaded yet. */
    public function storedImage(): ?Media
    {
        return $this->getFirstMedia(MediaCollection::IMAGE->value);
    }

    /**
     * A signed, expiring URL for the stored image, or null if it hasn't been
     * downloaded yet. On the local disk it's Laravel's signed serve route; on
     * an S3 disk (the Wasmer volume) it's a presigned link.
     *
     * The expiry is rounded up to a fixed window so the URL stays identical
     * between page refreshes (the UI polls), letting the browser cache the
     * image. It is always valid for at least one full window.
     */
    public function storedImageUrl(): ?string
    {
        $media = $this->storedImage();
        if ($media === null) {
            return null;
        }

        $window = max(1, (int) config('media-library.temporary_url_default_lifetime')) * 60;
        $expires = (intdiv(now()->getTimestamp(), $window) + 2) * $window;

        return $media->getTemporaryUrl(CarbonImmutable::createFromTimestamp($expires));
    }

    // Display text for the costs, such as "$0.06979375". Named apart from the
    // columns, which must stay raw nano units: billing calculates with them.

    /** @return Attribute<string, never> */
    protected function formattedEstimatedCostMin(): Attribute
    {
        return Attribute::get(fn (): string => Money::format($this->estimated_cost_min, $this->currency));
    }

    /** @return Attribute<string, never> */
    protected function formattedEstimatedCost(): Attribute
    {
        return Attribute::get(fn (): string => Money::format($this->estimated_cost, $this->currency));
    }

    /** @return Attribute<string, never> */
    protected function formattedProviderCost(): Attribute
    {
        return Attribute::get(fn (): string => Money::format($this->provider_cost, $this->currency));
    }

    /** @return Attribute<string, never> */
    protected function formattedActualCost(): Attribute
    {
        return Attribute::get(fn (): string => Money::format($this->actual_cost, $this->currency));
    }
}
