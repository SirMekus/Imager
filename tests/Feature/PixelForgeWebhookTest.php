<?php

namespace Tests\Feature;

use App\Data\GenerationResult;
use App\Enums\ImageProvider;
use App\Enums\ImageStatus;
use App\Events\WebhookEvent as WebhookReceived;
use App\Listeners\WebhookEventListener;
use App\Models\ImageLog;
use App\Models\User;
use App\Models\WebhookEvent;
use App\Services\GenerationService;
use Illuminate\Events\CallQueuedListener;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class PixelForgeWebhookTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'whsec_test';

    private ImageLog $log;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Http::preventStrayRequests();
        Http::fake(['pf.test/images/*' => Http::response(base64_decode(StoreGeneratedImageTest::PNG), 200, ['Content-Type' => 'image/png'])]);
        config(['services.pixel_forge.secret_key' => self::SECRET]);

        $this->log = ImageLog::create([
            'user_id' => User::factory()->create()->id,
            'reference' => 'ref-1',
            'provider' => ImageProvider::PIXEL_FORGE,
            'prompt' => 'A lighthouse',
            'size' => '1024x1024',
            'quality' => 'medium',
            'estimated_cost_min' => 1,
            'estimated_cost' => 2,
            'status' => ImageStatus::PENDING,
            // image_tag deliberately null: the webhook may beat the POST response.
        ]);
    }

    private function event(string $id, string $type, array $generation = []): array
    {
        return [
            'id' => $id,
            'object' => 'event',
            'type' => $type,
            'created_at' => '2026-12-08T10:00:00Z',
            'data' => ['object' => GenerationTest::generation(['metadata' => ['reference' => 'ref-1']] + $generation)],
        ];
    }

    private function succeeded(): array
    {
        return GenerationTest::succeeded();
    }

    private function send(array $event, ?string $secret = null, ?int $timestamp = null): TestResponse
    {
        $body = json_encode($event);
        $t = $timestamp ?? time();
        $sig = hash_hmac('sha256', $t.'.'.$body, $secret ?? self::SECRET);

        return $this->call('POST', '/webhook/pixel-forge', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_PIXELFORGE_SIGNATURE' => "t={$t},v1={$sig}",
            'HTTP_PIXELFORGE_EVENT_ID' => $event['id'],
            'HTTP_PIXELFORGE_EVENT_TYPE' => $event['type'],
        ], $body);
    }

    public function test_rejects_bad_signature(): void
    {
        $this->send($this->event('evt_1', 'generation.processing', ['status' => 'processing']), 'whsec_wrong')
            ->assertStatus(400);
        $this->assertDatabaseCount('webhook_events', 0);
    }

    public function test_rejects_stale_timestamp(): void
    {
        $tolerance = (int) config('services.pixel_forge.webhook_tolerance');

        $this->send($this->event('evt_1', 'generation.processing', ['status' => 'processing']), null, time() - $tolerance - 1)
            ->assertStatus(400);
    }

    public function test_rejects_missing_signature(): void
    {
        $this->postJson('/webhook/pixel-forge', $this->event('evt_1', 'ping'))->assertStatus(400);
    }

    public function test_succeeded_records_actual_cost_and_image(): void
    {
        $this->send($this->event('evt_1', 'generation.succeeded', $this->succeeded()))->assertOk();

        $log = $this->log->fresh();
        $this->assertSame(ImageStatus::SUCCEEDED, $log->status);
        $this->assertSame('gen_123', $log->image_tag); // learned from the webhook
        $this->assertSame(169_080_000, $log->provider_cost);
        $this->assertSame(211_350_000, $log->actual_cost);
        $this->assertSame('https://pf.test/images/gen_123.png', $log->image);
    }

    public function test_duplicate_delivery_is_recorded_once(): void
    {
        $event = $this->event('evt_1', 'generation.succeeded', $this->succeeded());
        $this->send($event)->assertOk();
        $this->send($event)->assertOk();

        $this->assertDatabaseCount('webhook_events', 1);
        $this->assertSame(211_350_000, $this->log->fresh()->actual_cost);
    }

    public function test_terminal_state_is_never_recosted_by_a_different_event(): void
    {
        $this->send($this->event('evt_1', 'generation.succeeded', $this->succeeded()))->assertOk();

        // A second, distinct succeeded event (e.g. dashboard resend) with different usage.
        $other = $this->succeeded();
        $other['usage']['reasoning_tokens'] = 9999;
        $this->send($this->event('evt_2', 'generation.succeeded', $other))->assertOk();

        $this->assertSame(211_350_000, $this->log->fresh()->actual_cost);
    }

    public function test_out_of_order_events_do_not_regress_status(): void
    {
        $this->send($this->event('evt_2', 'generation.succeeded', $this->succeeded()))->assertOk();
        $this->send($this->event('evt_1', 'generation.processing', ['status' => 'processing', 'started_at' => '2026-12-08T10:00:02Z']))->assertOk();

        $log = $this->log->fresh();
        $this->assertSame(ImageStatus::SUCCEEDED, $log->status);
        $this->assertSame(211_350_000, $log->actual_cost);
    }

    public function test_failed_after_succeeded_is_ignored_and_vice_versa(): void
    {
        $this->send($this->event('evt_1', 'generation.failed', [
            'status' => 'failed', 'error' => ['code' => 'generation_failed', 'message' => 'No image'],
        ]))->assertOk();
        $this->send($this->event('evt_2', 'generation.succeeded', $this->succeeded()))->assertOk();

        $log = $this->log->fresh();
        $this->assertSame(ImageStatus::FAILED, $log->status);
        $this->assertSame(0, $log->actual_cost);
        $this->assertSame(0, $log->provider_cost);
        $this->assertSame('No image', $log->error['message']);
    }

    public function test_processing_moves_queued_forward(): void
    {
        $this->send($this->event('evt_1', 'generation.processing', ['status' => 'processing']))->assertOk();

        $this->assertSame(ImageStatus::PROCESSING, $this->log->fresh()->status);
        $this->assertNull($this->log->fresh()->actual_cost);
    }

    public function test_ping_and_unknown_generations_are_acknowledged(): void
    {
        $this->send(['id' => 'evt_ping', 'object' => 'event', 'type' => 'ping', 'data' => []])->assertOk();

        $unknown = $this->event('evt_9', 'generation.succeeded', $this->succeeded());
        $unknown['data']['object']['metadata'] = [];
        $unknown['data']['object']['id'] = 'gen_other';
        $this->send($unknown)->assertOk();

        $this->assertSame(2, WebhookEvent::count());
        $this->assertSame(ImageStatus::PENDING, $this->log->fresh()->status);
    }

    public function test_webhook_is_not_subject_to_csrf_or_session(): void
    {
        $response = $this->send($this->event('evt_1', 'generation.processing', ['status' => 'processing']));
        $response->assertOk();
        $this->assertEmpty($response->headers->getCookies());
    }

    public function test_unknown_gateway_is_not_found(): void
    {
        $this->call('POST', '/webhook/nope', [], [], [], ['CONTENT_TYPE' => 'application/json'], '{}')
            ->assertNotFound();
    }

    public function test_webhook_arriving_before_submit_response_is_kept(): void
    {
        // Webhook moves the pending log forward before our POST returned...
        $this->send($this->event('evt_1', 'generation.processing', ['status' => 'processing']))->assertOk();

        // ...then the (older) queued submit response is applied: no regression.
        $service = app(GenerationService::class);
        $service->apply($this->log, new GenerationResult('gen_123', ImageStatus::QUEUED, 'ref-1'));

        $this->assertSame(ImageStatus::PROCESSING, $this->log->fresh()->status);
    }

    public function test_controller_only_dispatches_and_acknowledges(): void
    {
        Event::fake([WebhookReceived::class]);

        $this->send($this->event('evt_1', 'generation.succeeded', $this->succeeded()))
            ->assertOk();

        Event::assertDispatched(WebhookReceived::class, fn (WebhookReceived $e) => $e->gateway === 'pixel-forge'
            && $e->payload['id'] === 'evt_1');
        // Nothing processed inline.
        $this->assertDatabaseCount('webhook_events', 0);
        $this->assertSame(ImageStatus::PENDING, $this->log->fresh()->status);
    }

    public function test_listener_is_queued(): void
    {
        Queue::fake();

        $this->send($this->event('evt_1', 'generation.processing', ['status' => 'processing']))->assertOk();

        Queue::assertPushed(CallQueuedListener::class, fn (CallQueuedListener $job) => $job->class === WebhookEventListener::class);
    }

    public function test_bad_signature_is_never_queued(): void
    {
        Event::fake([WebhookReceived::class]);

        $this->send($this->event('evt_1', 'generation.processing', ['status' => 'processing']), 'whsec_wrong')
            ->assertStatus(400);

        Event::assertNotDispatched(WebhookReceived::class);
    }

    public function test_malformed_payload_is_dropped_without_retrying(): void
    {
        $this->send(['type' => 'generation.succeeded'] + ['id' => null])->assertOk();

        $this->assertDatabaseCount('webhook_events', 0);
    }
}
