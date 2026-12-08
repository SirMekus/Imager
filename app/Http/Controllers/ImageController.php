<?php

namespace App\Http\Controllers;

use App\Enums\ImageProvider;
use App\Enums\ImageQuality;
use App\Enums\ImageStatus;
use App\Exceptions\ImageGenerationException;
use App\Exceptions\InsufficientCreditsException;
use App\Http\Requests\EstimateRequest;
use App\Http\Requests\ImageRequest;
use App\Http\Resources\ImageResource;
use App\Models\ImageLog;
use App\Services\GenerationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class ImageController extends Controller
{
    /** Used when a request doesn't name a provider. */
    private const DEFAULT_PROVIDER = ImageProvider::PIXEL_FORGE;

    /** In-flight generations not updated for this long get polled when viewed. */
    private const SYNC_AFTER_SECONDS = 10;

    public function __construct(private readonly GenerationService $generations) {}

    /**
     * Generation history with live status.
     */
    public function index(Request $request): Response
    {
        $user = $request->user();

        $this->syncStale($user->imageLogs()->inFlight()->get());

        return Inertia::render('generations/Index', [
            'generations' => ImageResource::collection($user->imageLogs()->with('media')->latest('id')->paginate(12)),
            'hasInFlight' => $user->imageLogs()->inFlight()->exists(),
            // One total per currency: amounts in different currencies never add up.
            'totals' => [
                'spent' => $user->imageLogs()
                    ->whereNotNull('actual_cost')
                    ->selectRaw('currency, SUM(actual_cost) as amount')
                    ->groupBy('currency')
                    ->orderBy('currency')
                    ->get()
                    ->map(fn ($row) => ['currency' => $row->currency->value, 'amount' => (int) $row->getAttribute('amount')])
                    ->all(),
            ],
        ]);
    }

    /**
     * Prompt form. The cost estimate is fetched live from estimate().
     */
    public function create(): Response
    {
        return Inertia::render('generations/Create', [
            'sizes' => ImageRequest::SIZES,
            'qualities' => ImageQuality::values(),
            'maxReferenceImages' => ImageRequest::MAX_REFERENCE_IMAGES,
        ]);
    }

    /**
     * Price range for the form's current values, from the selected provider.
     */
    public function estimate(EstimateRequest $request): JsonResponse
    {
        return response()->json(
            $this->generations->estimate($this->provider($request), $request->toPrompt()),
        );
    }

    /**
     * Record the generation (creating its reference), submit it once, and show it.
     */
    public function store(ImageRequest $request): RedirectResponse
    {
        try {
            $log = $this->generations->create($request->user(), $this->provider($request), $request->toPrompt());
        } catch (InsufficientCreditsException $e) {
            // Nothing was created; send the user back to the form with their input.
            throw ValidationException::withMessages(['credits' => $e->getMessage()]);
        }

        return $this->submitAndShow($log);
    }

    /**
     * Try again after a failed submission. Re-uses the log's reference as the
     * idempotency key, so the provider can never create a duplicate.
     */
    public function submit(Request $request, ImageLog $imageLog): RedirectResponse
    {
        return $this->submitAndShow($imageLog);
    }

    /**
     * Summary of one generation, with live status.
     */
    public function show(Request $request, ImageLog $imageLog): Response
    {
        $this->syncStale([$imageLog]);

        return Inertia::render('generations/Show', [
            'generation' => new ImageResource($imageLog->refresh()),
        ]);
    }

    private function submitAndShow(ImageLog $log): RedirectResponse
    {
        try {
            $this->generations->submit($log);
            Inertia::flash('toast', ['type' => 'success', 'message' => 'Generation started.']);
        } catch (ImageGenerationException|InsufficientCreditsException $e) {
            Inertia::flash('toast', ['type' => 'error', 'message' => $e->getMessage()]);
        }

        return to_route('generations.show', $log);
    }

    /**
     * The request may name a provider; otherwise use the default. The factory
     * resolves the implementation from this value.
     */
    private function provider(ImageRequest $request): ImageProvider
    {
        $value = $request->validated('provider') ?? self::DEFAULT_PROVIDER->value;

        return ImageProvider::from($value);
    }

    /**
     * Poll the provider for in-flight generations that haven't been updated
     * recently. Webhooks are the primary channel; this covers missed or
     * undeliverable ones (Pixelforge cannot deliver to localhost, for example).
     *
     * @param  iterable<ImageLog>  $logs
     */
    private function syncStale(iterable $logs): void
    {
        foreach ($logs as $log) {
            if (! $log->image_tag || ! in_array($log->status, ImageStatus::inFlight(), true)) {
                continue;
            }
            $last = $log->last_synced_at ?? $log->updated_at;
            if ($last && $last->diffInSeconds(now()) < self::SYNC_AFTER_SECONDS) {
                continue;
            }
            // Throttle across concurrent requests/tabs.
            if (! Cache::add('generation-sync:'.$log->id, true, self::SYNC_AFTER_SECONDS)) {
                continue;
            }
            try {
                $this->generations->sync($log);
            } catch (Throwable $e) {
                Log::warning('Generation sync failed', ['log' => $log->id, 'error' => $e->getMessage()]);
            }
        }
    }
}
