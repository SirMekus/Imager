<?php

namespace App\Console\Commands;

use App\Enums\ImageStatus;
use App\Enums\MediaCollection;
use App\Jobs\StoreGeneratedImage;
use App\Models\ImageLog;
use App\Services\GenerationService;
use Carbon\CarbonInterface;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

/**
 * Fallback for missed webhooks: polls Pixelforge for generations that have
 * been in flight without news for a while.
 */
#[Signature('generations:sync {--older-than=60 : Only sync logs not updated in this many seconds}')]
#[Description('Reconcile in-flight generations with their provider')]
class SyncGenerations extends Command
{
    public function handle(GenerationService $generations): int
    {
        $cutoff = now()->subSeconds((int) $this->option('older-than'));

        $logs = ImageLog::query()
            ->inFlight()
            ->whereNotNull('image_tag')
            ->where(fn ($q) => $q->whereNull('last_synced_at')->orWhere('last_synced_at', '<', $cutoff))
            ->where('updated_at', '<', $cutoff)
            ->oldest('id')
            ->limit(50)
            ->get();

        foreach ($logs as $log) {
            try {
                $synced = $generations->sync($log);
                $this->line("#{$log->id} {$log->status->value} -> {$synced->status->value}");
            } catch (Throwable $e) {
                $this->warn("#{$log->id} failed: {$e->getMessage()}");
            }
        }

        $this->backfillImages($cutoff);

        return self::SUCCESS;
    }

    /**
     * Re-queue downloads for succeeded generations whose image never got
     * stored, while the provider link is still valid. A refreshed link keeps
     * the same expiry, so nothing can be recovered after image_expires_at.
     */
    private function backfillImages(CarbonInterface $cutoff): void
    {
        ImageLog::query()
            ->where('status', ImageStatus::SUCCEEDED)
            ->whereNotNull('image')
            ->where('image_expires_at', '>', now())
            ->where('updated_at', '<', $cutoff)
            ->whereDoesntHave('media', fn ($q) => $q->where('collection_name', MediaCollection::IMAGE->value))
            ->limit(50)
            ->each(function (ImageLog $log) {
                StoreGeneratedImage::dispatch($log);
                $this->line("#{$log->id} image download queued");
            });
    }
}
