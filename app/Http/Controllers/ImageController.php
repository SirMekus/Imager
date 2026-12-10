<?php

namespace App\Http\Controllers;

use App\Enums\ImageProvider;
use App\Enums\ImageQuality;
use App\Exceptions\ImageGenerationException;
use App\Exceptions\InsufficientCreditsException;
use App\Http\Requests\ImageRequest;
use App\Http\Resources\EstimateResource;
use App\Http\Resources\ImageResource;
use App\Models\ImageLog;
use App\Services\GenerationService;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ImageController extends Controller
{
    /** Used when a request doesn't name a provider. */
    private const DEFAULT_PROVIDER = ImageProvider::PIXEL_FORGE;

    public function __construct(private readonly GenerationService $generations) {}

    /**
     * Generation history. Statuses come from our own records, which webhooks
     * (and the generations:sync fallback) keep up to date; viewing a page
     * never calls the provider.
     */
    public function index(Request $request): Response
    {
        $user = $request->user();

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
                    ->map(fn ($row) => [
                        'currency' => $row->currency->value,
                        'amount' => (int) $row->getAttribute('amount'),
                        'formatted' => Money::format((int) $row->getAttribute('amount'), $row->currency),
                    ])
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
            'minPromptLength' => ImageRequest::MIN_PROMPT_LENGTH,
            'maxReferenceImages' => ImageRequest::MAX_REFERENCE_IMAGES,
        ]);
    }

    /**
     * Price range for the form's current values, from the selected provider.
     */
    public function estimate(ImageRequest $request): EstimateResource
    {
        return new EstimateResource(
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
     * Summary of one generation, read from our own record. The page reloads
     * it while in flight, so a webhook's update shows up without a refresh.
     */
    public function show(ImageLog $imageLog): Response
    {
        return Inertia::render('generations/Show', [
            'generation' => new ImageResource($imageLog),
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
}
