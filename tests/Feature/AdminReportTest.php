<?php

namespace Tests\Feature;

use App\Enums\Currency;
use App\Enums\ImageProvider;
use App\Enums\ImageStatus;
use App\Enums\UserRole;
use App\Models\ImageLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class AdminReportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config(['services.pixel_forge.url' => 'https://pf.test/v1', 'services.pixel_forge.key' => 'sk_test']);
        $this->travelTo('2026-12-08 15:00:00');
    }

    private function log(User $user, string $completedAt, int $providerCost, ImageStatus $status = ImageStatus::SUCCEEDED): ImageLog
    {
        return ImageLog::create([
            'user_id' => $user->id,
            'reference' => (string) Str::uuid(),
            'provider' => ImageProvider::PIXEL_FORGE,
            'prompt' => 'x',
            'size' => '1024x1024',
            'quality' => 'medium',
            'currency' => Currency::USD,
            'estimated_cost' => 1,
            'status' => $status,
            'provider_cost' => $status === ImageStatus::SUCCEEDED ? $providerCost : 0,
            'actual_cost' => $status === ImageStatus::SUCCEEDED ? intdiv($providerCost * 5, 4) : 0,
            'completed_at' => $completedAt,
        ]);
    }

    /** @param array<string, array{0:int, 1:string}> $days date => [generations, cost_usd] */
    private function fakeUsage(array $days): void
    {
        Http::fake(['pf.test/v1/usage*' => function (Request $r) use ($days) {
            $data = [];
            for ($d = $r['start_date']; $d <= $r['end_date']; $d = date('Y-m-d', strtotime($d.' +1 day'))) {
                [$n, $cost] = $days[$d] ?? [0, '0.000000000'];
                $data[] = ['date' => $d, 'generations' => $n, 'input_text_tokens' => 0, 'input_image_tokens' => 0, 'output_tokens' => 0, 'reasoning_tokens' => 0, 'cost_usd' => $cost];
            }

            return Http::response(['object' => 'usage', 'start_date' => $r['start_date'], 'end_date' => $r['end_date'], 'data' => $data]);
        }]);
    }

    public function test_only_admins_can_see_the_report(): void
    {
        $this->fakeUsage([]);

        $this->actingAs(User::factory()->create())->get(route('admin.report'))->assertForbidden();
        $this->actingAs(User::factory()->admin()->create())->get(route('admin.report'))->assertOk();
    }

    public function test_admin_link_is_shared_only_with_admins(): void
    {
        $this->fakeUsage([]);

        $this->actingAs(User::factory()->create())->get(route('credits.index'))
            ->assertInertia(fn ($page) => $page->where('auth.can.viewAdminReport', false));
        $this->actingAs(User::factory()->admin()->create())->get(route('admin.report'))
            ->assertInertia(fn ($page) => $page
                ->where('auth.can.viewAdminReport', true)
                ->where('credits', null));
    }

    public function test_log_viewer_link_is_shared_only_with_admins(): void
    {
        $this->fakeUsage([]);

        $this->actingAs(User::factory()->create())->get(route('credits.index'))
            ->assertInertia(fn ($page) => $page->where('logViewerUrl', null));
        $this->actingAs(User::factory()->admin()->create())->get(route('admin.report'))
            ->assertInertia(fn ($page) => $page->where('logViewerUrl', route('log-viewer.index')));

        config(['log-viewer.enabled' => false]);
        $this->get(route('admin.report'))
            ->assertInertia(fn ($page) => $page->where('logViewerUrl', null));
    }

    public function test_admins_can_open_the_log_viewer_and_regular_users_cannot(): void
    {
        $this->actingAs(User::factory()->create())->get(route('log-viewer.index'))->assertForbidden();
        $this->actingAs(User::factory()->admin()->create())->get(route('log-viewer.index'))->assertOk();
    }

    public function test_dashboard_sends_each_role_to_its_home(): void
    {
        $this->actingAs(User::factory()->create())->get(route('dashboard'))
            ->assertRedirect(route('generations.create'));
        $this->actingAs(User::factory()->admin()->create())->get(route('dashboard'))
            ->assertRedirect(route('admin.report'));
    }

    public function test_admins_only_get_the_report(): void
    {
        $admin = User::factory()->admin()->create();
        $log = $this->log(User::factory()->create(), '2026-12-08 10:00:00', 1);

        foreach ([
            route('generations.create'),
            route('generations.index'),
            route('generations.show', $log),
            route('credits.index'),
        ] as $url) {
            $this->actingAs($admin)->get($url)->assertRedirect(route('admin.report'));
        }

        $this->actingAs($admin)->post(route('generations.store'), ['prompt' => 'x'])->assertRedirect(route('admin.report'));
        $this->actingAs($admin)->post(route('credits.store'), ['amount' => '5'])->assertRedirect(route('admin.report'));
        $this->actingAs($admin)->postJson(route('generations.estimate'), [])->assertForbidden();

        $this->assertSame(1, ImageLog::count());
        $this->assertSame(0, $admin->creditTransactions()->count());
        $this->actingAs($admin)->get(route('profile.edit'))->assertOk();
    }

    public function test_report_totals_per_day_and_per_user_and_reconciles_with_provider_usage(): void
    {
        $alice = User::factory()->create(['name' => 'Alice']);
        $bob = User::factory()->create(['name' => 'Bob']);

        $this->log($alice, '2026-12-07 23:59:59', 55_835_000);
        $this->log($alice, '2026-12-08 00:00:00', 169_080_000);
        $this->log($bob, '2026-12-08 10:00:00', 100_000_001);
        $this->log($bob, '2026-12-08 11:00:00', 999, ImageStatus::FAILED); // free, not counted
        $this->log($bob, '2026-11-01 11:00:00', 5_000_000); // outside the range

        $this->fakeUsage([
            '2026-12-07' => [1, '0.055835000'],
            '2026-12-08' => [2, '0.269080001'],
        ]);

        $this->actingAs(User::factory()->admin()->create())
            ->get(route('admin.report', ['from' => '2026-12-06', 'to' => '2026-12-08']))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('admin/Report')
                ->where('report.from', '2026-12-06')
                ->where('report.to', '2026-12-08')
                ->where('report.currency', 'USD')
                ->where('report.totals.generations', 3)
                ->where('report.totals.provider_cost', 324_915_001)
                ->where('report.totals.charged', 406_143_751)
                ->where('report.totals.profit', 81_228_750)
                ->where('report.totals.formatted.profit', '$0.08122875')
                ->has('report.daily', 3)
                ->where('report.daily.0', ['date' => '2026-12-06', 'generations' => 0, 'charged' => 0, 'provider_cost' => 0, 'profit' => 0, 'formatted' => ['charged' => '$0.00', 'provider_cost' => '$0.00', 'profit' => '$0.00']])
                ->where('report.daily.1.provider_cost', 55_835_000)
                ->where('report.daily.1.charged', 69_793_750)
                ->where('report.daily.2.generations', 2)
                ->where('report.daily.2.provider_cost', 269_080_001)
                ->has('report.users', 2)
                ->where('report.users.0.name', 'Alice')
                ->where('report.users.0.generations', 2)
                ->where('report.users.0.charged', 69_793_750 + 211_350_000)
                ->where('report.users.1.name', 'Bob')
                ->where('report.users.1.profit', 125_000_001 - 100_000_001)
                ->where('report.reconciliation.0.provider', 'pixel-forge')
                ->where('report.reconciliation.0.available', true)
                ->where('report.reconciliation.0.totals.recorded_cost', 324_915_001)
                ->where('report.reconciliation.0.totals.reported_cost', 324_915_001)
                ->where('report.reconciliation.0.totals.difference', 0));

        Http::assertSent(fn (Request $r) => str_starts_with($r->url(), 'https://pf.test/v1/usage')
            && $r['start_date'] === '2026-12-06' && $r['end_date'] === '2026-12-08');
    }

    public function test_reconciliation_shows_a_mismatch_per_day(): void
    {
        $this->log(User::factory()->create(), '2026-12-08 10:00:00', 55_835_000);
        $this->fakeUsage(['2026-12-08' => [2, '0.111670000']]); // one we never heard back about

        $this->actingAs(User::factory()->admin()->create())
            ->get(route('admin.report', ['from' => '2026-12-08', 'to' => '2026-12-08']))
            ->assertInertia(fn ($page) => $page
                ->where('report.reconciliation.0.days.0.recorded_generations', 1)
                ->where('report.reconciliation.0.days.0.reported_generations', 2)
                ->where('report.reconciliation.0.days.0.difference', 55_835_000)
                ->where('report.reconciliation.0.totals.difference', 55_835_000));
    }

    public function test_provider_usage_survives_a_cache_store_that_serializes(): void
    {
        // The array store used in tests never serializes, which hid a bug:
        // stores like database refuse to unserialize objects, so a cached
        // ProviderUsage came back as __PHP_Incomplete_Class.
        config(['cache.default' => 'database']);
        $this->log(User::factory()->create(), '2026-12-08 10:00:00', 55_835_000);
        $this->fakeUsage(['2026-12-08' => [1, '0.055835000']]);
        $admin = User::factory()->admin()->create();
        $url = route('admin.report', ['from' => '2026-12-08', 'to' => '2026-12-08']);

        foreach (['first request fills the cache', 'second request reads it'] as $_) {
            $this->actingAs($admin)->get($url)
                ->assertOk()
                ->assertInertia(fn ($page) => $page
                    ->where('report.reconciliation.0.available', true)
                    ->where('report.reconciliation.0.totals.reported_cost', 55_835_000)
                    ->where('report.reconciliation.0.totals.difference', 0));
        }

        Http::assertSentCount(1);
    }

    public function test_report_still_renders_when_provider_usage_is_unavailable(): void
    {
        $this->log(User::factory()->create(), '2026-12-08 10:00:00', 55_835_000);
        Http::fake(['pf.test/v1/usage*' => Http::response(['error' => ['type' => 'x', 'code' => 'server_error', 'message' => 'down']], 503)]);

        $this->actingAs(User::factory()->admin()->create())
            ->get(route('admin.report'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('report.totals.provider_cost', 55_835_000)
                ->where('report.reconciliation.0.available', false)
                ->whereType('report.reconciliation.0.error', 'string'));
    }

    public function test_range_defaults_to_30_days_and_is_capped_at_92(): void
    {
        $this->fakeUsage([]);
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get(route('admin.report'))
            ->assertInertia(fn ($page) => $page
                ->where('report.from', '2026-11-09')
                ->where('report.to', '2026-12-08')
                ->has('report.daily', 30));

        $this->actingAs($admin)->get(route('admin.report', ['from' => '2026-01-01', 'to' => '2026-12-08']))
            ->assertInertia(fn ($page) => $page
                ->where('report.from', '2026-09-08')
                ->has('report.daily', 92));

        $this->actingAs($admin)->get(route('admin.report', ['from' => '2026-12-08', 'to' => '2026-12-01']))
            ->assertSessionHasErrors('to');
    }

    public function test_admin_command_grants_and_revokes_access(): void
    {
        $user = User::factory()->create(['email' => 'ops@example.com']);

        $this->artisan('user:admin', ['email' => 'ops@example.com'])->assertSuccessful();
        $this->assertSame(UserRole::ADMIN, $user->fresh()->role);

        $this->artisan('user:admin', ['email' => 'ops@example.com', '--revoke' => true])->assertSuccessful();
        $this->assertSame(UserRole::REGULAR, $user->fresh()->role);

        $this->artisan('user:admin', ['email' => 'nobody@example.com'])->assertFailed();
    }
}
