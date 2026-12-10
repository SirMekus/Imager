<?php

namespace Tests\Feature;

use App\Data\GenerationResult;
use App\Enums\ImageProvider;
use App\Enums\ImageStatus;
use App\Enums\MediaCollection;
use App\Jobs\StoreGeneratedImage;
use App\Models\ImageLog;
use App\Models\User;
use App\Services\GenerationService;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Spatie\MediaLibrary\MediaCollections\Exceptions\FileCannotBeAdded;
use Tests\TestCase;

class StoreGeneratedImageTest extends TestCase
{
    use RefreshDatabase;

    /** A 1x1 PNG. */
    public const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.pixel_forge.url' => 'https://pf.test/v1', 'services.pixel_forge.key' => 'sk_test']);
        // The real local disk (with its signed 'serve' route), rooted in a
        // throwaway directory. Storage::fake() can't serve signed URLs.
        config(['filesystems.disks.local.root' => $this->diskRoot()]);
        Storage::forgetDisk('local');
        Http::preventStrayRequests();
        $this->user = User::factory()->create();
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->diskRoot());
        parent::tearDown();
    }

    private function diskRoot(): string
    {
        return storage_path('framework/testing/disks/local-signed');
    }

    private function png(): PromiseInterface
    {
        return Http::response(base64_decode(self::PNG), 200, ['Content-Type' => 'image/png']);
    }

    private function succeededLog(array $overrides = []): ImageLog
    {
        return ImageLog::create([
            'user_id' => $this->user->id,
            'reference' => 'b6d1c6c4-0000-4000-8000-00000000000a',
            'image_tag' => 'gen_123',
            'provider' => ImageProvider::PIXEL_FORGE,
            'prompt' => 'A lighthouse',
            'size' => '1024x1024',
            'quality' => 'medium',
            'status' => ImageStatus::SUCCEEDED,
            'image' => 'https://pf.test/images/gen_123.png?sig=old',
            'image_expires_at' => now()->addDay(),
            'completed_at' => now(),
            ...$overrides,
        ]);
    }

    public function test_stores_the_image_in_the_media_collection_on_the_private_disk(): void
    {
        Http::fake(['pf.test/images/*' => $this->png()]);
        $log = $this->succeededLog();

        StoreGeneratedImage::dispatchSync($log);

        $media = $log->fresh()->storedImage();
        $this->assertNotNull($media);
        $this->assertSame(MediaCollection::IMAGE->value, $media->collection_name);
        $this->assertSame('local', $media->disk);
        $this->assertMatchesRegularExpression('/^gen_123-[A-Za-z0-9]{10}\.png$/', $media->file_name); // CustomFileNamer
        $this->assertSame('image/png', $media->mime_type);
        Storage::disk('local')->assertExists($media->getPathRelativeToRoot());
    }

    public function test_stores_on_the_disk_chosen_by_media_disk(): void
    {
        // Production sets MEDIA_DISK=wasmer (the S3-compatible volume).
        config(['media-library.disk_name' => 'wasmer']);
        Storage::fake('wasmer');
        Http::fake(['pf.test/images/*' => $this->png()]);
        $log = $this->succeededLog();

        StoreGeneratedImage::dispatchSync($log);

        $media = $log->fresh()->storedImage();
        $this->assertSame('wasmer', $media->disk);
        Storage::disk('wasmer')->assertExists($media->getPathRelativeToRoot());
        Storage::disk('local')->assertMissing($media->getPathRelativeToRoot());
    }

    public function test_is_idempotent(): void
    {
        Http::fake(['pf.test/images/*' => $this->png()]);
        $log = $this->succeededLog();

        StoreGeneratedImage::dispatchSync($log);
        StoreGeneratedImage::dispatchSync($log);

        $this->assertCount(1, $log->fresh()->getMedia(MediaCollection::IMAGE->value));
        Http::assertSentCount(1);
    }

    public function test_refreshes_an_expired_provider_link_once(): void
    {
        Http::fake([
            'pf.test/images/gen_123.png?sig=old' => Http::response('expired', 403),
            'pf.test/v1/generations/gen_123' => Http::response(GenerationTest::generation([
                ...GenerationTest::succeeded(),
                'image_url' => 'https://pf.test/images/gen_123.png?sig=new',
            ])),
            'pf.test/images/gen_123.png?sig=new' => $this->png(),
        ]);
        $log = $this->succeededLog();

        StoreGeneratedImage::dispatchSync($log);

        $this->assertNotNull($log->fresh()->storedImage());
        $this->assertSame('https://pf.test/images/gen_123.png?sig=new', $log->fresh()->image);
    }

    public function test_rejects_non_image_responses(): void
    {
        Http::fake(['pf.test/images/*' => Http::response('<html>', 200, ['Content-Type' => 'text/html'])]);
        $log = $this->succeededLog();

        $this->expectException(FileCannotBeAdded::class);
        try {
            StoreGeneratedImage::dispatchSync($log);
        } finally {
            $this->assertNull($log->fresh()->storedImage());
        }
    }

    public function test_skips_generations_that_did_not_succeed(): void
    {
        Http::fake();
        $log = $this->succeededLog(['status' => ImageStatus::PROCESSING]);

        StoreGeneratedImage::dispatchSync($log);

        Http::assertNothingSent();
    }

    public function test_succeeding_queues_the_download(): void
    {
        Queue::fake();
        $log = $this->succeededLog(['status' => ImageStatus::PROCESSING, 'image' => null]);

        app(GenerationService::class)->apply($log, new GenerationResult(
            'gen_123', ImageStatus::SUCCEEDED, $log->reference, 'https://pf.test/images/gen_123.png', now()->addDay(), 1000,
        ));

        Queue::assertPushed(StoreGeneratedImage::class, fn ($job) => $job->log->is($log));
    }

    private function storedLog(): ImageLog
    {
        Http::fake(['pf.test/images/*' => $this->png()]);
        $log = $this->succeededLog();
        StoreGeneratedImage::dispatchSync($log);

        return $log->fresh();
    }

    public function test_resource_exposes_a_signed_expiring_url_that_works_without_login(): void
    {
        $log = $this->storedLog();

        $url = $log->storedImageUrl();
        $this->assertStringContainsString('expires=', $url);
        $this->assertStringContainsString('signature=', $url);

        $this->actingAs($this->user)->get(route('generations.show', $log))
            ->assertInertia(fn ($page) => $page
                ->where('generation.image_stored', true)
                ->where('generation.image_expired', false)
                ->where('generation.image_url', $url));

        auth()->logout();
        $this->get($url)->assertOk();
    }

    public function test_unsigned_or_tampered_urls_are_rejected(): void
    {
        $log = $this->storedLog();
        $url = $log->storedImageUrl();

        $this->get(strtok($url, '?'))->assertForbidden();
        $this->get(preg_replace('/signature=\w+/', 'signature=forged', $url))->assertForbidden();
    }

    public function test_signed_url_expires(): void
    {
        $log = $this->storedLog();
        $url = $log->storedImageUrl();

        $this->travel(3)->hours(); // past the 1-2 hour window
        $this->get($url)->assertForbidden();
    }

    public function test_signed_url_is_stable_between_refreshes(): void
    {
        $log = $this->storedLog();

        $first = $log->storedImageUrl();
        $this->travel(3)->seconds();

        $this->assertSame($first, $log->fresh()->storedImageUrl());
    }

    public function test_falls_back_to_provider_link_until_stored(): void
    {
        $log = $this->succeededLog();

        $this->actingAs($this->user)->get(route('generations.show', $log))
            ->assertInertia(fn ($page) => $page
                ->where('generation.image_stored', false)
                ->where('generation.image_url', $log->image));
        $this->assertNull($log->storedImageUrl());
    }

    public function test_sync_command_backfills_missing_images(): void
    {
        Queue::fake();
        $log = $this->succeededLog();
        ImageLog::whereKey($log->id)->update(['updated_at' => now()->subMinutes(5)]);
        // Link already expired: nothing left to download.
        $this->succeededLog([
            'reference' => 'b6d1c6c4-0000-4000-8000-00000000000b', 'image_tag' => 'gen_old', 'completed_at' => now()->subDays(2), 'image_expires_at' => now()->subDay(),
        ]);

        $this->artisan('generations:sync')->assertSuccessful();

        Queue::assertPushed(StoreGeneratedImage::class, 1);
        Queue::assertPushed(StoreGeneratedImage::class, fn ($job) => $job->log->is($log));
    }
}
