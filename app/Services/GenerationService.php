<?php

declare(strict_types=1);

namespace App\Services;

use App\Data\GenerationResult;
use App\Data\ImagePrompt;
use App\Data\ProviderEvent;
use App\Enums\Currency;
use App\Enums\ImageProvider;
use App\Enums\ImageStatus;
use App\Exceptions\ImageGenerationException;
use App\Factory\ImageMaker;
use App\Jobs\StoreGeneratedImage;
use App\Models\ImageLog;
use App\Models\User;
use App\Models\WebhookEvent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Owns the lifecycle of an ImageLog, independent of the provider.
 *
 * Every source of truth — the submit response, webhooks, and polling — funnels
 * through apply(), which only moves a generation forward and records cost
 * exactly once, when it first reaches a terminal state.
 */
class GenerationService
{
    public function __construct(private readonly Pricing $pricing) {}

    /**
     * User-facing price range (markup included) for a prompt, in nano units
     * of the provider's currency.
     *
     * @return array{min:int, max:int, currency:string, lines: list<array{label:string, detail:string, min:int, max:int}>}
     */
    public function estimate(ImageProvider $provider, ImagePrompt $prompt): array
    {
        $estimate = ImageMaker::init($provider)->estimate($prompt);

        return [
            'min' => $this->pricing->userPrice($estimate->min),
            'max' => $this->pricing->userPrice($estimate->max),
            'currency' => $estimate->currency->value,
            'lines' => array_map(fn (array $line) => [
                ...$line,
                'min' => $this->pricing->userPrice($line['min']),
                'max' => $this->pricing->userPrice($line['max']),
            ], $estimate->lines),
        ];
    }

    /**
     * Record the request with its own reference before anything is sent. The
     * reference is the idempotency key for every submission attempt.
     */
    public function create(User $user, ImageProvider $provider, ImagePrompt $prompt): ImageLog
    {
        $estimate = $this->estimate($provider, $prompt);

        return ImageLog::create([
            'user_id' => $user->id,
            'reference' => (string) Str::uuid(),
            'provider' => $provider,
            'prompt' => $prompt->prompt,
            'size' => $prompt->size,
            'quality' => $prompt->quality,
            'reference_url' => $prompt->referenceImages,
            'status' => ImageStatus::PENDING,
            'estimated_cost_min' => $estimate['min'],
            'estimated_cost' => $estimate['max'],
            // Costs are recorded in the currency the provider prices in.
            'currency' => Currency::from($estimate['currency']),
        ]);
    }

    /**
     * Send a pending log to its provider — one attempt, no retries. If it
     * fails with a retryable error the log stays pending and the user can try
     * again; the same reference guarantees no duplicate generation.
     *
     * @throws ImageGenerationException
     */
    public function submit(ImageLog $log): ImageLog
    {
        if (! $log->canRetry()) {
            return $log;
        }

        try {
            $result = ImageMaker::init($log->provider)->generate($this->promptFor($log), $log->reference);
        } catch (ImageGenerationException $e) {
            $this->recordSubmitError($log, $e);

            throw $e;
        }

        return $this->apply($log, $result);
    }

    /**
     * Bring a log in line with the provider's view of it. Idempotent and
     * order-independent: stale or repeated states are ignored.
     */
    public function apply(ImageLog $log, GenerationResult $result): ImageLog
    {
        return DB::transaction(function () use ($log, $result) {
            /** @var ImageLog $log */
            $log = ImageLog::query()->lockForUpdate()->findOrFail($log->id);

            $log->image_tag ??= $result->providerId;
            $log->started_at ??= $result->startedAt;
            $log->last_synced_at = now();

            if ($log->status === ImageStatus::SUCCEEDED && $result->status === ImageStatus::SUCCEEDED && $result->imageUrl) {
                // Seen again (duplicate or re-fetch): only the image link may be
                // refreshed. Cost is never recomputed.
                $log->image = $result->imageUrl;
                $log->image_expires_at = $result->imageExpiresAt ?? $log->image_expires_at;
            }

            if ($log->status->canTransitionTo($result->status)) {
                $log->status = $result->status;
                if ($log->error && ! $result->status->isTerminal()) {
                    $log->error = null; // accepted: clear the earlier submission error
                }

                if ($result->status === ImageStatus::SUCCEEDED) {
                    $providerCost = $result->providerCost ?? 0;
                    $log->provider_cost = $providerCost;
                    $log->actual_cost = $this->pricing->userPrice($providerCost);
                    $log->usage = $result->usage;
                    $log->meta = [...($log->meta ?? []), ...$result->meta];
                    $log->image = $result->imageUrl;
                    $log->image_expires_at = $result->imageExpiresAt;
                    $log->completed_at = $result->completedAt ?? now();
                    $log->error = null;

                    // Keep our own copy before the provider link expires. Dispatched
                    // after commit so the job sees the saved row.
                    StoreGeneratedImage::dispatch($log)->afterCommit();
                } elseif ($result->status === ImageStatus::FAILED) {
                    // Failed generations are never billed.
                    $log->provider_cost = 0;
                    $log->actual_cost = 0;
                    $log->error = [
                        'code' => $result->errorCode ?? 'generation_failed',
                        'message' => $result->errorMessage ?? 'The image could not be generated.',
                    ];
                    $log->completed_at = $result->completedAt ?? now();
                }
            }

            $log->save();

            return $log;
        });
    }

    /**
     * Poll the provider for an in-flight generation (fallback for missed webhooks).
     */
    public function sync(ImageLog $log): ImageLog
    {
        if (! $log->image_tag || ! in_array($log->status, ImageStatus::inFlight(), true)) {
            return $log;
        }

        try {
            $result = ImageMaker::init($log->provider)->fetch($log->image_tag);
        } catch (ImageGenerationException $e) {
            $log->forceFill(['last_synced_at' => now()])->save();
            Log::info('Generation sync deferred', ['log' => $log->id, 'code' => $e->errorCode]);

            return $log;
        }

        return $this->apply($log, $result);
    }

    /**
     * Record a provider webhook exactly once and apply it.
     *
     * The event row and the state change share a transaction: if applying
     * fails, the row rolls back and the queued retry processes it normally.
     * A duplicate delivery inserts nothing and is a no-op.
     */
    public function recordWebhook(ImageProvider $provider, ProviderEvent $event): void
    {
        DB::transaction(function () use ($provider, $event) {
            $inserted = WebhookEvent::query()->insertOrIgnore([
                'provider' => $provider->value,
                'event_id' => $event->id,
                'type' => $event->type,
                'generation_id' => $event->generation?->providerId,
                'payload' => json_encode($event->payload),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            if ($inserted === 0) {
                Log::info('Duplicate webhook ignored', ['provider' => $provider->value, 'event' => $event->id]);

                return;
            }

            if ($event->generation === null) {
                return; // e.g. ping
            }

            $log = $this->findFor($provider, $event->generation);
            if ($log === null) {
                Log::warning('Webhook for unknown generation', ['provider' => $provider->value, 'generation' => $event->generation->providerId]);

                return;
            }

            $this->apply($log, $event->generation);
        });
    }

    /**
     * Locate the local log a provider result belongs to.
     */
    public function findFor(ImageProvider $provider, GenerationResult $result): ?ImageLog
    {
        $query = ImageLog::query()->where('provider', $provider);

        if ($result->reference !== null) {
            $log = (clone $query)->where('reference', $result->reference)->first();
            if ($log) {
                return $log;
            }
        }

        return $query->where('image_tag', $result->providerId)->first();
    }

    private function promptFor(ImageLog $log): ImagePrompt
    {
        return new ImagePrompt($log->prompt, $log->size, $log->quality->value, $log->reference_url ?? []);
    }

    private function recordSubmitError(ImageLog $log, ImageGenerationException $e): void
    {
        DB::transaction(function () use ($log, $e) {
            $fresh = ImageLog::query()->lockForUpdate()->findOrFail($log->id);
            // A webhook may have advanced it meanwhile; never overwrite that.
            if (! $fresh->canRetry()) {
                return;
            }

            $fresh->error = ['code' => $e->errorCode, 'message' => $e->getMessage()];
            if (! $e->retryable) {
                // The provider refused outright: nothing was created or billed.
                $fresh->status = ImageStatus::FAILED;
                $fresh->provider_cost = 0;
                $fresh->actual_cost = 0;
                $fresh->completed_at = now();
            }
            $fresh->save();
        });

        $log->refresh();
    }
}
