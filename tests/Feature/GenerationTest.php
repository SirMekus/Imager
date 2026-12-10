<?php

namespace Tests\Feature;

use App\Data\ImagePrompt;
use App\Enums\Currency;
use App\Enums\ImageProvider;
use App\Enums\ImageStatus;
use App\Factory\ImageMaker;
use App\Models\ImageLog;
use App\Models\User;
use App\Repositories\PixelForge;
use App\Services\GenerationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class GenerationTest extends TestCase
{
    use RefreshDatabase;

    private const VALID = [
        'prompt' => 'A lighthouse on a cliff at dawn',
        'size' => '1024x1024',
        'quality' => 'medium',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Http::preventStrayRequests();
        Http::fake(['pf.test/images/*' => Http::response(base64_decode(StoreGeneratedImageTest::PNG), 200, ['Content-Type' => 'image/png'])]);
        config(['services.pixel_forge.url' => 'https://pf.test/v1', 'services.pixel_forge.key' => 'sk_test']);
    }

    /**
     * A Pixelforge generation object, as the API returns it.
     *
     * @return array<string, mixed>
     */
    public static function generation(array $overrides = []): array
    {
        return array_replace([
            'id' => 'gen_123',
            'object' => 'generation',
            'status' => 'queued',
            'prompt' => 'A lighthouse',
            'size' => '1024x1024',
            'quality' => 'medium',
            'reference_images' => [],
            'metadata' => [],
            'image_url' => null,
            'image_url_expires_at' => null,
            'usage' => null,
            'rates' => PixelForge::FALLBACK_PRICING['rates'],
            'error' => null,
            'created_at' => '2026-12-08T10:00:00Z',
            'started_at' => null,
            'completed_at' => null,
        ], $overrides);
    }

    /** @return array<string, mixed> */
    public static function succeeded(): array
    {
        return [
            'status' => 'succeeded',
            'image_url' => 'https://pf.test/images/gen_123.png',
            'image_url_expires_at' => '2026-12-09T10:00:30Z',
            'started_at' => '2026-12-08T10:00:02Z',
            'completed_at' => '2026-12-08T10:00:30Z',
            'usage' => ['input_text_tokens' => 41, 'input_image_tokens' => 0, 'output_tokens' => 3300, 'reasoning_tokens' => 2950, 'total_tokens' => 6291],
        ];
    }

    /** @param array<string, mixed>|\Closure $create */
    private function fakePixelForge(array|\Closure $create): void
    {
        Http::fake([
            'pf.test/v1/pricing' => Http::response(PixelForge::FALLBACK_PRICING),
            'pf.test/v1/generations' => $create,
        ]);
    }

    private function accepted(): \Closure
    {
        return fn (Request $r) => Http::response(self::generation(['metadata' => $r['metadata']]), 202);
    }

    private function error(string $code, int $status): \Closure
    {
        return fn () => Http::response(['error' => ['type' => 'x', 'code' => $code, 'message' => $code]], $status);
    }

    public function test_guests_cannot_generate(): void
    {
        $this->get(route('generations.create'))->assertRedirect(route('login'));
        $this->post(route('generations.store'), self::VALID)->assertRedirect(route('login'));
    }

    public function test_factory_resolves_the_default_provider(): void
    {
        $this->assertInstanceOf(PixelForge::class, ImageMaker::init(ImageProvider::PIXEL_FORGE));
        $this->assertInstanceOf(PixelForge::class, ImageMaker::init('pixel-forge'));
    }

    public function test_estimate_endpoint_returns_user_price_range(): void
    {
        $this->fakePixelForge($this->accepted());

        // Docs worked example: high, 1536x1024, 400 chars, 2 refs => provider max $0.373875.
        $this->actingAs(User::factory()->withCredits()->create())
            ->postJson(route('generations.estimate'), [
                'prompt' => str_repeat('a', 400),
                'size' => '1536x1024',
                'quality' => 'high',
                'reference_images' => ['https://example.com/a.png', 'https://example.com/b.png'],
            ])
            ->assertOk()
            ->assertJsonPath('max', 467_343_750) // * 1.25
            ->assertJsonPath('currency', 'USD')
            ->assertJsonPath('formatted.max', '$0.46734375')
            ->assertJsonCount(4, 'lines');
    }

    public function test_prompts_under_three_characters_are_rejected(): void
    {
        Http::fake();
        $this->actingAs(User::factory()->withCredits()->create());

        foreach (['', '   ', 'ab', ' ab '] as $prompt) {
            $this->postJson(route('generations.estimate'), [...self::VALID, 'prompt' => $prompt])
                ->assertJsonValidationErrors('prompt');
            $this->post(route('generations.store'), [...self::VALID, 'prompt' => $prompt])
                ->assertSessionHasErrors('prompt');
        }

        $this->assertDatabaseCount('image_logs', 0);
        Http::assertNothingSent();
    }

    public function test_a_three_character_prompt_can_be_priced(): void
    {
        $this->fakePixelForge($this->accepted());

        $this->actingAs(User::factory()->withCredits()->create())
            ->postJson(route('generations.estimate'), [...self::VALID, 'prompt' => 'cat'])
            ->assertOk()
            ->assertJsonStructure(['min', 'max', 'lines']);
    }

    public function test_submitting_redirects_to_the_show_page(): void
    {
        $user = User::factory()->withCredits()->create();
        $this->fakePixelForge($this->accepted());

        $response = $this->actingAs($user)->post(route('generations.store'), [
            ...self::VALID,
            'reference_images' => ['https://example.com/a.png', ''],
        ]);

        $log = ImageLog::sole();
        $response->assertRedirect(route('generations.show', $log));
        $this->assertSame(ImageProvider::PIXEL_FORGE, $log->provider); // default applied
        $this->assertSame(Currency::USD, $log->currency); // from the provider's pricing
        $this->assertSame(ImageStatus::QUEUED, $log->status);
        $this->assertSame('gen_123', $log->image_tag);
        $this->assertSame(['https://example.com/a.png'], $log->reference_url);
        $this->assertGreaterThan(0, $log->estimated_cost);
        $this->assertNull($log->actual_cost);

        Http::assertSent(fn (Request $r) => $r->url() === 'https://pf.test/v1/generations'
            && $r->header('Idempotency-Key')[0] === $log->reference
            && $r['metadata'] === ['reference' => $log->reference]
            && $r->hasHeader('Authorization', 'Bearer sk_test'));
    }

    public function test_unknown_provider_is_rejected(): void
    {
        Http::fake();

        $this->actingAs(User::factory()->withCredits()->create())
            ->post(route('generations.store'), [...self::VALID, 'provider' => 'nope'])
            ->assertSessionHasErrors('provider');

        $this->assertDatabaseCount('image_logs', 0);
    }

    public function test_validation_rejects_bad_input(): void
    {
        Http::fake();

        $this->actingAs(User::factory()->withCredits()->create())->post(route('generations.store'), [
            'prompt' => '',
            'size' => '256x256',
            'quality' => 'ultra',
            'reference_images' => ['not-a-url'],
        ])->assertSessionHasErrors(['prompt', 'size', 'quality', 'reference_images.0']);

        $this->assertDatabaseCount('image_logs', 0);
        Http::assertNothingSent();
    }

    public function test_retryable_error_keeps_it_pending_with_one_attempt_only(): void
    {
        $this->fakePixelForge($this->error('overloaded', 503));

        $this->actingAs(User::factory()->withCredits()->create())
            ->post(route('generations.store'), self::VALID)
            ->assertRedirect();

        $log = ImageLog::sole();
        $this->assertSame(ImageStatus::PENDING, $log->status);
        $this->assertTrue($log->canRetry());
        $this->assertSame('overloaded', $log->error['code']);
        $this->assertNull($log->actual_cost);
        Http::assertSentCount(2); // pricing + exactly one create attempt
    }

    public function test_try_again_resubmits_with_the_same_reference(): void
    {
        $user = User::factory()->withCredits()->create();
        Http::fake([
            'pf.test/v1/pricing' => Http::response(PixelForge::FALLBACK_PRICING),
            'pf.test/v1/generations' => Http::sequence()
                ->push(['error' => ['code' => 'concurrency_limit_exceeded', 'message' => 'busy']], 429)
                ->push(self::generation(), 202),
        ]);

        $this->actingAs($user)->post(route('generations.store'), self::VALID);
        $log = ImageLog::sole();

        $this->actingAs($user)
            ->post(route('generations.submit', $log))
            ->assertRedirect(route('generations.show', $log));

        $log->refresh();
        $this->assertSame(ImageStatus::QUEUED, $log->status);
        $this->assertNull($log->error);

        $keys = Http::recorded(fn (Request $r) => str_ends_with($r->url(), '/generations'))
            ->map(fn ($pair) => $pair[0]->header('Idempotency-Key')[0]);
        $this->assertSame([$log->reference, $log->reference], $keys->values()->all());
    }

    public function test_try_again_is_a_no_op_once_accepted(): void
    {
        $user = User::factory()->withCredits()->create();
        $this->fakePixelForge($this->accepted());
        $this->actingAs($user)->post(route('generations.store'), self::VALID);

        $this->actingAs($user)->post(route('generations.submit', ImageLog::sole()));

        Http::assertSentCount(2); // pricing + the original create only
    }

    public function test_rejected_prompt_fails_at_no_cost(): void
    {
        $this->fakePixelForge($this->error('content_policy_violation', 400));

        $this->actingAs(User::factory()->withCredits()->create())->post(route('generations.store'), [
            ...self::VALID, 'prompt' => 'something [blocked]',
        ]);

        $log = ImageLog::sole();
        $this->assertSame(ImageStatus::FAILED, $log->status);
        $this->assertFalse($log->canRetry());
        $this->assertSame(0, $log->actual_cost);
    }

    public function test_show_page_reads_the_record_and_never_calls_the_provider(): void
    {
        $user = User::factory()->withCredits()->create();
        $log = $this->inFlightLog($user);
        Http::fake(['pf.test/v1/generations/gen_123' => Http::response(self::generation(self::succeeded()))]);

        $this->actingAs($user)->get(route('generations.show', $log))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('generations/Show')
                ->where('generation.status', 'processing')
                ->where('generation.actual_cost', null)
                ->missing('generation.data'));
        Http::assertNothingSent();

        // The webhook (or the generations:sync fallback) updates the record;
        // the page's next reload shows it.
        app(GenerationService::class)->sync($log);

        $this->actingAs($user)->get(route('generations.show', $log))
            ->assertInertia(fn ($page) => $page
                ->where('generation.status', 'succeeded')
                ->where('generation.actual_cost', 211_350_000)
                ->where('generation.currency', 'USD')
                ->where('generation.can_retry', false));
        Http::assertSentCount(2); // the sync's fetch and the image download; none from the pages
    }

    public function test_history_lists_generations_from_the_records_only(): void
    {
        $user = User::factory()->withCredits()->create();
        $this->inFlightLog($user);
        Http::fake();

        $this->actingAs($user)->get(route('generations.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('generations/Index')
                ->where('generations.data.0.status', 'processing')
                ->where('generations.meta.current_page', 1)
                ->where('generations.meta.total', 1)
                ->has('generations.links.next')
                ->where('hasInFlight', true)
                ->where('totals.spent', []));
        Http::assertNothingSent();
    }

    public function test_users_cannot_see_or_retry_others_generations(): void
    {
        $log = $this->inFlightLog(User::factory()->withCredits()->create());
        $intruder = User::factory()->withCredits()->create();
        Http::fake();

        $this->actingAs($intruder)->get(route('generations.show', $log))->assertNotFound();
        $this->actingAs($intruder)->post(route('generations.submit', $log))->assertNotFound();
        $this->actingAs($intruder)->get(route('generations.index'))
            ->assertInertia(fn ($page) => $page->has('generations.data', 0));
        Http::assertNothingSent();
    }

    public function test_provider_estimate_is_exposed_through_the_interface(): void
    {
        Http::fake(['pf.test/v1/pricing' => Http::response(PixelForge::FALLBACK_PRICING)]);

        $estimate = ImageMaker::init(ImageProvider::PIXEL_FORGE)
            ->estimate(new ImagePrompt(str_repeat('a', 400), '1536x1024', 'high', ['a', 'b']));

        $this->assertSame(373_875_000, $estimate->max);
        $this->assertLessThan($estimate->max, $estimate->min);
    }

    private function inFlightLog(User $user): ImageLog
    {
        $log = ImageLog::create([
            'user_id' => $user->id, 'reference' => 'b6d1c6c4-0000-4000-8000-000000000001', 'image_tag' => 'gen_123',
            'prompt' => 'x', 'size' => '1024x1024', 'quality' => 'medium',
            'estimated_cost' => 1, 'status' => ImageStatus::PROCESSING,
        ]);
        ImageLog::whereKey($log->id)->update(['updated_at' => now()->subMinute()]);

        return $log->fresh();
    }
}
