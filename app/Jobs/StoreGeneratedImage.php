<?php

namespace App\Jobs;

use App\Enums\ImageStatus;
use App\Enums\MediaCollection;
use App\Exceptions\ImageGenerationException;
use App\Factory\ImageMaker;
use App\Models\ImageLog;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Spatie\MediaLibrary\MediaCollections\Exceptions\UnreachableUrl;
use Throwable;

/**
 * Copies a succeeded generation's image from the provider into the media
 * library, so it outlives the provider's expiring link.
 */
class StoreGeneratedImage implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 4;

    /** @var list<int> */
    public array $backoff = [10, 60, 300];

    public function __construct(public ImageLog $log) {}

    /** One download per generation at a time (webhooks and polling can both trigger it). */
    public function uniqueId(): string
    {
        return (string) $this->log->id;
    }

    public function handle(): void
    {
        $log = $this->log->fresh();
        if ($log === null || $log->status !== ImageStatus::SUCCEEDED || ! $log->image || $log->storedImage()) {
            return;
        }

        try {
            $adder = $log->addMediaFromUrl($log->image);
        } catch (UnreachableUrl $e) {
            // Signed provider links expire: ask the provider for a fresh one, once.
            $adder = $log->addMediaFromUrl($this->freshUrl($log) ?? throw $e);
        }

        // File names come from CustomFileNamer (config media-library.file_namer).
        // The collection only accepts images, so anything else is rejected here.
        $adder
            ->withCustomProperties(['provider' => $log->provider->value, 'provider_id' => $log->image_tag])
            ->toMediaCollection(MediaCollection::IMAGE->value);
    }

    public function failed(Throwable $e): void
    {
        // The provider link still works until it expires; the history page
        // falls back to it, and generations:sync will try again.
        Log::warning('Storing generated image failed', ['log' => $this->log->id, 'error' => $e->getMessage()]);
    }

    private function freshUrl(ImageLog $log): ?string
    {
        if (! $log->image_tag) {
            return null;
        }

        try {
            $url = ImageMaker::init($log->provider)->fetch($log->image_tag)->imageUrl;
        } catch (ImageGenerationException) {
            return null;
        }

        if ($url) {
            $log->forceFill(['image' => $url])->save();
        }

        return $url;
    }
}
