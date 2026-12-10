<?php

declare(strict_types=1);

namespace App\Services;

use App\Data\ProviderUsage;
use App\Enums\CreditTransactionType;
use App\Enums\ImageProvider;
use App\Enums\ImageStatus;
use App\Factory\ImageMaker;
use App\Interfaces\ReportsUsage;
use App\Models\CreditTransaction;
use App\Models\ImageLog;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Operator report: what users were charged, what providers charged us, and the
 * difference, per UTC day and per user. All amounts are integer nano units of
 * the credit currency (USD).
 *
 * A generation counts on the UTC day it completed (the provider's completed_at),
 * which is how Pixelforge buckets GET /v1/usage, so the two can be compared
 * day by day. Failed generations cost nothing and are left out.
 */
class AdminReport
{
    /** Provider usage is cached briefly so reloading the page doesn't hammer the API. */
    private const USAGE_CACHE_SECONDS = 60;

    /**
     * @return array<string, mixed>
     */
    public function build(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $from = $from->utc()->startOfDay();
        $to = $to->utc()->startOfDay();
        $currency = Credits::CURRENCY;

        $succeeded = ImageLog::query()
            ->where('status', ImageStatus::SUCCEEDED)
            ->where('currency', $currency)
            ->where('completed_at', '>=', $from)
            ->where('completed_at', '<', $to->addDay());

        $daily = $this->emptyDays($from, $to);
        $rows = (clone $succeeded)
            ->selectRaw('DATE(completed_at) as day, COUNT(*) as generations, SUM(actual_cost) as charged, SUM(provider_cost) as provider_cost')
            ->groupByRaw('DATE(completed_at)')
            ->get();
        foreach ($rows as $row) {
            $day = (string) $row->getAttribute('day');
            $daily[$day] = $this->line(
                (int) $row->getAttribute('generations'),
                (int) $row->getAttribute('charged'),
                (int) $row->getAttribute('provider_cost'),
            ) + ['date' => $day];
        }

        $users = (clone $succeeded)
            ->join('users', 'users.id', '=', 'image_logs.user_id')
            ->selectRaw('users.id as user_id, users.name, users.email, COUNT(*) as generations, SUM(image_logs.actual_cost) as charged, SUM(image_logs.provider_cost) as provider_cost')
            ->groupBy('users.id', 'users.name', 'users.email')
            ->orderByDesc('charged')
            ->get()
            ->map(fn ($row) => [
                'id' => (int) $row->getAttribute('user_id'),
                'name' => (string) $row->getAttribute('name'),
                'email' => (string) $row->getAttribute('email'),
            ] + $this->line(
                (int) $row->getAttribute('generations'),
                (int) $row->getAttribute('charged'),
                (int) $row->getAttribute('provider_cost'),
            ))
            ->all();

        $totals = $this->line(0, 0, 0);
        foreach ($daily as $day) {
            $totals = $this->line(
                $totals['generations'] + $day['generations'],
                $totals['charged'] + $day['charged'],
                $totals['provider_cost'] + $day['provider_cost'],
            );
        }

        $purchased = (int) CreditTransaction::query()
            ->where('type', CreditTransactionType::PURCHASE)
            ->where('created_at', '>=', $from)
            ->where('created_at', '<', $to->addDay())
            ->sum('amount');

        return [
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'currency' => $currency->value,
            'totals' => $totals + ['purchased' => $purchased],
            'daily' => array_values($daily),
            'users' => $users,
            'reconciliation' => $this->reconcile($from, $to),
        ];
    }

    /**
     * Compare our recorded provider cost with each provider's own usage report.
     *
     * @return list<array<string, mixed>>
     */
    private function reconcile(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $out = [];

        foreach (ImageProvider::cases() as $provider) {
            $generator = ImageMaker::init($provider);
            if (! $generator instanceof ReportsUsage) {
                continue;
            }

            $local = $this->localProviderCosts($provider, $from, $to);
            $entry = ['provider' => $provider->value, 'available' => false, 'error' => null, 'days' => [], 'totals' => null];

            if ($from->diffInDays($to) + 1 > $generator->maxUsageDays()) {
                $out[] = ['error' => "The provider reports at most {$generator->maxUsageDays()} days at a time."] + $entry;

                continue;
            }

            try {
                // Cached as a plain array: the cache won't unserialize objects.
                $usage = ProviderUsage::fromArray(Cache::remember(
                    "usage:v2:{$provider->value}:{$from->toDateString()}:{$to->toDateString()}",
                    self::USAGE_CACHE_SECONDS,
                    fn () => $generator->dailyUsage($from->toDateString(), $to->toDateString())->toArray(),
                ));
            } catch (Throwable $e) {
                Log::warning('Provider usage report failed', ['provider' => $provider->value, 'error' => $e->getMessage()]);
                $out[] = ['error' => 'The provider usage report could not be loaded. Try again shortly.'] + $entry;

                continue;
            }

            if ($usage->currency !== Credits::CURRENCY) {
                $out[] = ['error' => "The provider reports usage in {$usage->currency->value}."] + $entry;

                continue;
            }

            $days = [];
            foreach (array_keys($this->emptyDays($from, $to)) as $day) {
                $ours = $local[$day] ?? ['generations' => 0, 'cost' => 0];
                $theirs = $usage->days[$day] ?? ['generations' => 0, 'cost' => 0];
                $days[] = [
                    'date' => $day,
                    'recorded_generations' => $ours['generations'],
                    'recorded_cost' => $ours['cost'],
                    'reported_generations' => $theirs['generations'],
                    'reported_cost' => $theirs['cost'],
                    'difference' => $theirs['cost'] - $ours['cost'],
                ];
            }

            $recorded = array_sum(array_column($days, 'recorded_cost'));
            $reported = array_sum(array_column($days, 'reported_cost'));

            $out[] = [
                'available' => true,
                'days' => $days,
                'totals' => [
                    'recorded_generations' => array_sum(array_column($days, 'recorded_generations')),
                    'recorded_cost' => $recorded,
                    'reported_generations' => array_sum(array_column($days, 'reported_generations')),
                    'reported_cost' => $reported,
                    'difference' => $reported - $recorded,
                ],
            ] + $entry;
        }

        return $out;
    }

    /**
     * @return array<string, array{generations:int, cost:int}>
     */
    private function localProviderCosts(ImageProvider $provider, CarbonImmutable $from, CarbonImmutable $to): array
    {
        return ImageLog::query()
            ->where('provider', $provider)
            ->where('status', ImageStatus::SUCCEEDED)
            ->where('completed_at', '>=', $from)
            ->where('completed_at', '<', $to->addDay())
            ->selectRaw('DATE(completed_at) as day, COUNT(*) as generations, SUM(provider_cost) as cost')
            ->groupByRaw('DATE(completed_at)')
            ->get()
            ->mapWithKeys(fn ($row) => [(string) $row->getAttribute('day') => [
                'generations' => (int) $row->getAttribute('generations'),
                'cost' => (int) $row->getAttribute('cost'),
            ]])
            ->all();
    }

    /**
     * @return array<string, array{generations:int, charged:int, provider_cost:int, profit:int, date:string}>
     */
    private function emptyDays(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $days = [];
        foreach (CarbonPeriod::create($from, $to) as $day) {
            $date = $day->toDateString();
            $days[$date] = $this->line(0, 0, 0) + ['date' => $date];
        }

        return $days;
    }

    /**
     * @return array{generations:int, charged:int, provider_cost:int, profit:int}
     */
    private function line(int $generations, int $charged, int $providerCost): array
    {
        return [
            'generations' => $generations,
            'charged' => $charged,
            'provider_cost' => $providerCost,
            'profit' => $charged - $providerCost,
        ];
    }
}
