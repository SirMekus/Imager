<?php

namespace Tests\Feature;

use App\Enums\CreditTransactionType;
use App\Enums\ImageStatus;
use App\Models\CreditTransaction;
use App\Models\ImageLog;
use App\Models\User;
use App\Repositories\PixelForge;
use App\Services\Credits;
use App\Services\GenerationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class CreditsTest extends TestCase
{
    use RefreshDatabase;

    private const VALID = [
        'prompt' => 'A lighthouse on a cliff at dawn',
        'size' => '1024x1024',
        'quality' => 'medium',
    ];

    /** Actual user price of GenerationTest::succeeded() (provider 0.16908 + 25%). */
    private const ACTUAL = 211_350_000;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Http::preventStrayRequests();
        config(['services.pixel_forge.url' => 'https://pf.test/v1', 'services.pixel_forge.key' => 'sk_test']);
        Http::fake([
            'pf.test/images/*' => Http::response(base64_decode(StoreGeneratedImageTest::PNG), 200, ['Content-Type' => 'image/png']),
            'pf.test/v1/pricing' => Http::response(PixelForge::FALLBACK_PRICING),
        ]);
    }

    /**
     * Stubs for submitting (POST) and fetching gen_123. Earlier Http::fake
     * stubs win, so each test registers these once.
     */
    private function fakeGenerations(?\Closure $submit = null, ?array $fetched = null): void
    {
        Http::fake([
            'pf.test/v1/generations' => $submit
                ?? fn (Request $r) => Http::response(GenerationTest::generation(['metadata' => $r['metadata']]), 202),
            'pf.test/v1/generations/gen_123' => Http::response(
                GenerationTest::generation($fetched ?? GenerationTest::succeeded()),
            ),
        ]);
    }

    private function providerError(string $code, int $status): \Closure
    {
        return fn () => Http::response(['error' => ['type' => 'x', 'code' => $code, 'message' => $code]], $status);
    }

    private function maxPrice(User $user): int
    {
        return $this->actingAs($user)
            ->postJson(route('generations.estimate'), self::VALID)
            ->assertOk()
            ->json('max');
    }

    private function credits(): Credits
    {
        return app(Credits::class);
    }

    public function test_generating_is_blocked_when_the_user_cannot_afford_the_maximum_price(): void
    {
        $this->fakeGenerations();
        $user = User::factory()->withCredits('0.05')->create();

        $this->actingAs($user)
            ->from(route('generations.create'))
            ->post(route('generations.store'), self::VALID)
            ->assertRedirect(route('generations.create'))
            ->assertSessionHasErrors('credits');

        $this->assertSame(0, ImageLog::count());
        Http::assertNotSent(fn (Request $r) => $r->url() === 'https://pf.test/v1/generations');
    }

    public function test_a_user_with_no_credits_cannot_generate(): void
    {
        $this->fakeGenerations();
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('generations.store'), self::VALID)->assertSessionHasErrors('credits');
        $this->assertSame(0, ImageLog::count());
    }

    public function test_submitting_holds_the_maximum_price_until_the_image_finishes(): void
    {
        $this->fakeGenerations();
        $user = User::factory()->withCredits('10.00')->create();
        $max = $this->maxPrice($user);

        $this->actingAs($user)->post(route('generations.store'), self::VALID)->assertRedirect();

        $log = ImageLog::sole();
        $this->assertSame(ImageStatus::QUEUED, $log->status);
        $this->assertSame($max, $log->reserved_cost);
        $this->assertSame([
            'balance' => 10_000_000_000,
            'reserved' => $max,
            'available' => 10_000_000_000 - $max,
            'currency' => 'USD',
        ], Arr::except($this->credits()->summary($user->fresh()), 'formatted'));
    }

    public function test_reservations_stop_parallel_generations_overspending(): void
    {
        $this->fakeGenerations();
        $user = User::factory()->create();
        $max = $this->maxPrice($user);
        // Enough for one image at its maximum price, not two.
        $this->credits()->purchase($user, $max + $max - 1, (string) Str::uuid());

        $this->actingAs($user)->post(route('generations.store'), self::VALID)->assertSessionHasNoErrors();
        $this->actingAs($user)->post(route('generations.store'), self::VALID)->assertSessionHasErrors('credits');

        $this->assertSame(1, ImageLog::count());
    }

    public function test_success_charges_the_actual_cost_exactly_once(): void
    {
        $this->fakeGenerations();
        $user = User::factory()->withCredits('10.00')->create();
        $this->actingAs($user)->post(route('generations.store'), self::VALID);
        $log = ImageLog::sole();

        $generations = app(GenerationService::class);
        $generations->sync($log);
        $generations->sync($log->fresh()); // a duplicate update must not charge again

        $log->refresh();
        $this->assertSame(ImageStatus::SUCCEEDED, $log->status);
        $this->assertSame(self::ACTUAL, $log->actual_cost);
        $this->assertSame(0, $log->reserved_cost);

        $charge = CreditTransaction::query()->where('type', CreditTransactionType::CHARGE)->sole();
        $this->assertSame(-self::ACTUAL, $charge->amount);
        $this->assertSame($log->id, $charge->image_log_id);
        $this->assertSame(10_000_000_000 - self::ACTUAL, $charge->balance_after);

        $user->refresh();
        $this->assertSame(10_000_000_000 - self::ACTUAL, $user->credit_balance);
        $this->assertSame($user->credit_balance, $this->credits()->available($user));
    }

    public function test_failure_releases_the_hold_and_charges_nothing(): void
    {
        $this->fakeGenerations(fetched: [
            'status' => 'failed',
            'error' => ['code' => 'content_policy_violation', 'message' => 'Rejected'],
            'completed_at' => '2026-12-08T10:00:10Z',
        ]);
        $user = User::factory()->withCredits('10.00')->create();
        $this->actingAs($user)->post(route('generations.store'), self::VALID);

        app(GenerationService::class)->sync(ImageLog::sole());

        $log = ImageLog::sole();
        $this->assertSame(ImageStatus::FAILED, $log->status);
        $this->assertSame(0, $log->reserved_cost);
        $this->assertSame(0, CreditTransaction::query()->where('type', CreditTransactionType::CHARGE)->count());
        $this->assertSame(10_000_000_000, $this->credits()->available($user->fresh()));
    }

    public function test_a_rejected_submission_releases_the_hold(): void
    {
        $this->fakeGenerations($this->providerError('content_policy_violation', 400));
        $user = User::factory()->withCredits('10.00')->create();

        $this->actingAs($user)->post(route('generations.store'), self::VALID);

        $this->assertSame(0, ImageLog::sole()->reserved_cost);
        $this->assertSame(10_000_000_000, $this->credits()->available($user->fresh()));
    }

    public function test_try_again_is_refused_when_credits_ran_out(): void
    {
        $this->fakeGenerations($this->providerError('server_error', 503));
        $user = User::factory()->withCredits('1.00')->create();
        $this->actingAs($user)->post(route('generations.store'), self::VALID);
        $log = ImageLog::sole();
        $this->assertSame(0, $log->reserved_cost);

        // Spend the balance elsewhere before retrying.
        $user->forceFill(['credit_balance' => 0])->save();

        $this->actingAs($user)->post(route('generations.submit', $log))
            ->assertRedirect(route('generations.show', $log))
            ->assertInertiaFlash('toast.type', 'error');

        $this->assertSame(ImageStatus::PENDING, $log->fresh()->status);
        $this->assertSame(1, collect(Http::recorded())->filter(fn ($pair) => $pair[0]->url() === 'https://pf.test/v1/generations')->count());
    }

    public function test_buying_credits_adds_to_the_balance(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->from(route('credits.index'))
            ->post(route('credits.store'), ['amount' => '12.50', 'key' => (string) Str::uuid()])
            ->assertRedirect(route('credits.index'))
            ->assertSessionHasNoErrors();

        $this->assertSame(12_500_000_000, $user->fresh()->credit_balance);
        $purchase = CreditTransaction::sole();
        $this->assertSame(CreditTransactionType::PURCHASE, $purchase->type);
        $this->assertSame(12_500_000_000, $purchase->balance_after);
    }

    public function test_a_resubmitted_purchase_is_recorded_once(): void
    {
        $user = User::factory()->create();
        $payload = ['amount' => '5.00', 'key' => (string) Str::uuid()];

        $this->actingAs($user)->post(route('credits.store'), $payload);
        $this->actingAs($user)->post(route('credits.store'), $payload);

        $this->assertSame(5_000_000_000, $user->fresh()->credit_balance);
        $this->assertSame(1, CreditTransaction::count());
    }

    public function test_purchase_amount_is_validated(): void
    {
        $user = User::factory()->create();

        foreach (['0.50', '500.01', '-5', '1.234', 'ten', ''] as $amount) {
            $this->actingAs($user)
                ->post(route('credits.store'), ['amount' => $amount, 'key' => (string) Str::uuid()])
                ->assertSessionHasErrors('amount');
        }
        $this->actingAs($user)->post(route('credits.store'), ['amount' => '5'])->assertSessionHasErrors('key');

        $this->assertSame(0, CreditTransaction::count());
    }

    public function test_credits_page_shows_balance_and_ledger(): void
    {
        $user = User::factory()->withCredits('3.00')->create();

        $this->actingAs($user)->get(route('credits.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('credits/Index')
                ->where('credits.balance', 3_000_000_000)
                ->where('credits.available', 3_000_000_000)
                ->where('credits.formatted.available', '$3.00')
                ->where('presets.0', ['amount' => '5.00', 'formatted' => '$5.00'])
                ->where('transactions.data.0.formatted', ['amount' => '+$3.00', 'balance_after' => '$3.00'])
                ->has('purchaseKey')
                ->has('transactions.data', 1)
                ->where('transactions.data.0.type', 'purchase')
                ->where('transactions.data.0.amount', 3_000_000_000));
    }
}
