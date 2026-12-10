<?php

namespace App\Http\Controllers;

use App\Http\Requests\PurchaseCreditsRequest;
use App\Http\Resources\CreditTransactionResource;
use App\Services\Credits;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class CreditController extends Controller
{
    public function __construct(private readonly Credits $credits) {}

    /**
     * Balance, buy credits, and the ledger.
     */
    public function index(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('credits/Index', [
            'presets' => array_map(fn (string $amount): array => [
                'amount' => $amount,
                'formatted' => $this->formatted($amount),
            ], PurchaseCreditsRequest::PRESETS),
            'limits' => [
                'min' => $this->formatted(PurchaseCreditsRequest::MIN),
                'max' => $this->formatted(PurchaseCreditsRequest::MAX),
            ],
            // Idempotency key for the next purchase. A resubmitted form reuses it, so
            // it buys once; after a purchase the page reloads with a fresh key.
            'purchaseKey' => (string) Str::uuid(),
            'transactions' => CreditTransactionResource::collection(
                $user->creditTransactions()->with('imageLog')->latest('id')->paginate(20),
            ),
        ]);
    }

    /**
     * Fake purchase: no payment is taken, credits are simply added.
     */
    public function store(PurchaseCreditsRequest $request): RedirectResponse
    {
        $this->credits->purchase(
            $request->user(),
            $request->amountInNano(),
            (string) $request->validated('key'),
        );

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Added $'.$request->validated('amount').' in credits.',
        ]);

        return back(fallback: route('credits.index'));
    }

    /** "5.00" -> "$5.00" */
    private function formatted(string $amount): string
    {
        return Money::format(Money::toNano($amount), Credits::CURRENCY);
    }
}
