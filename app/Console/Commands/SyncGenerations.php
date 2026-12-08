<?php

namespace App\Console\Commands;

use App\Models\ImageLog;
use App\Services\GenerationService;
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

        return self::SUCCESS;
    }
}
