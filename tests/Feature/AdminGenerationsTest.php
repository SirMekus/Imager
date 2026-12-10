<?php

namespace Tests\Feature;

use App\Enums\Currency;
use App\Enums\ImageProvider;
use App\Enums\ImageStatus;
use App\Models\ImageLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AdminGenerationsTest extends TestCase
{
    use RefreshDatabase;

    /** @param array<string, mixed> $overrides */
    private function generation(User $user, array $overrides = []): ImageLog
    {
        return ImageLog::create([
            'user_id' => $user->id,
            'reference' => (string) Str::uuid(),
            'provider' => ImageProvider::PIXEL_FORGE,
            'prompt' => 'A lighthouse at dusk',
            'size' => '1024x1024',
            'quality' => 'medium',
            'currency' => Currency::USD,
            'estimated_cost_min' => 50_000_000,
            'estimated_cost' => 80_000_000,
            'status' => ImageStatus::SUCCEEDED,
            'provider_cost' => 55_835_000,
            'actual_cost' => 69_793_750,
            'image_tag' => 'gen_'.Str::random(10),
            'usage' => ['output_tokens' => 4160, 'input_text_tokens' => 12],
            'completed_at' => now(),
            ...$overrides,
        ]);
    }

    public function test_only_admins_can_open_the_pages(): void
    {
        $log = $this->generation(User::factory()->create());

        $this->get(route('admin.generations.index'))->assertRedirect(route('login'));

        $this->actingAs(User::factory()->create());
        $this->get(route('admin.generations.index'))->assertForbidden();
        $this->get(route('admin.generations.show', $log))->assertForbidden();
    }

    public function test_admins_see_every_users_generations_with_costs_and_owner(): void
    {
        $alice = User::factory()->create(['name' => 'Alice']);
        $bob = User::factory()->create(['name' => 'Bob']);
        $this->generation($alice);
        $this->generation($bob, ['prompt' => 'A red fox']);

        $this->actingAs(User::factory()->admin()->create())
            ->get(route('admin.generations.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/generations/Index')
                ->has('generations.data', 2)
                ->where('generations.meta.total', 2)
                ->where('generations.data.0.user.name', 'Bob')
                ->where('generations.data.1.user.name', 'Alice')
                ->where('generations.data.1.provider_cost', 55_835_000)
                ->where('generations.data.1.actual_cost', 69_793_750)
                ->where('generations.data.1.profit', 13_958_750)
                ->where('generations.data.1.formatted', [
                    'estimated_cost_min' => '$0.05',
                    'estimated_cost' => '$0.08',
                    'estimated_range' => '$0.05 – $0.08',
                    'actual_cost' => '$0.06979375',
                    'provider_cost' => '$0.055835',
                    'profit' => '$0.01395875',
                ]));
    }

    public function test_filters_by_status_and_search(): void
    {
        $alice = User::factory()->create(['name' => 'Alice', 'email' => 'alice@example.com']);
        $bob = User::factory()->create(['name' => 'Bob']);
        $failed = $this->generation($alice, ['status' => ImageStatus::FAILED, 'actual_cost' => 0, 'provider_cost' => 0]);
        $this->generation($bob, ['prompt' => 'A red fox in snow']);
        $this->actingAs(User::factory()->admin()->create());

        $count = fn (array $query, int $expected) => $this->get(route('admin.generations.index', $query))
            ->assertInertia(fn (Assert $page) => $page->has('generations.data', $expected));

        $count(['status' => 'failed'], 1);
        $count(['status' => 'succeeded'], 1);
        $count(['search' => 'fox'], 1);
        $count(['search' => 'alice@example'], 1);
        $count(['search' => $failed->reference], 1);
        $count(['search' => 'fox', 'status' => 'failed'], 0);
        $count(['search' => '100%'], 0);

        $this->get(route('admin.generations.index', ['status' => 'nonsense']))->assertSessionHasErrors('status');
    }

    public function test_the_detail_page_shows_admin_only_details_and_no_retry(): void
    {
        $owner = User::factory()->create(['name' => 'Alice', 'email' => 'alice@example.com']);
        $pending = $this->generation($owner, [
            'status' => ImageStatus::PENDING,
            'actual_cost' => null,
            'provider_cost' => null,
            'completed_at' => null,
            'image_tag' => 'gen_abc123',
            'error' => ['code' => 'connection_error', 'message' => 'We could not reach the image service.'],
        ]);

        $this->actingAs(User::factory()->admin()->create())
            ->get(route('admin.generations.show', $pending))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/generations/Show')
                ->where('generation.user.email', 'alice@example.com')
                ->where('generation.provider_reference', 'gen_abc123')
                ->where('generation.usage.output_tokens', 4160)
                ->where('generation.error_code', 'connection_error')
                ->where('generation.profit', null)
                ->where('generation.formatted.profit', '—')
                ->where('generation.can_retry', false));
    }

    public function test_admins_still_cannot_generate_or_retry(): void
    {
        $pending = $this->generation(User::factory()->create(), ['status' => ImageStatus::PENDING]);
        $this->actingAs(User::factory()->admin()->create());

        $this->get(route('generations.create'))->assertRedirect(route('admin.report'));
        $this->post(route('generations.store'), ['prompt' => 'x'])->assertRedirect(route('admin.report'));
        $this->post(route('generations.submit', $pending))->assertRedirect(route('admin.report'));
        $this->assertSame(ImageStatus::PENDING, $pending->fresh()->status);
    }

    public function test_the_link_is_shared_only_with_admins(): void
    {
        $this->actingAs(User::factory()->create())->get(route('credits.index'))
            ->assertInertia(fn (Assert $page) => $page->where('auth.can.viewAllGenerations', false));
        $this->actingAs(User::factory()->admin()->create())->get(route('admin.generations.index'))
            ->assertInertia(fn (Assert $page) => $page->where('auth.can.viewAllGenerations', true));
    }
}
