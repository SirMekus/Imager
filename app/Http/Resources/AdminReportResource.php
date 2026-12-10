<?php

namespace App\Http\Resources;

use App\Enums\Currency;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The report from AdminReport::build(), with display text for its amounts.
 *
 * @property array<string, mixed> $resource
 */
class AdminReportResource extends JsonResource
{
    /** @var string|null */
    public static $wrap = null;

    /** Keys holding nano-unit amounts. */
    private const MONEY = ['charged', 'provider_cost', 'profit', 'purchased', 'recorded_cost', 'reported_cost', 'difference'];

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $report = $this->resource;
        $format = fn (array $line): array => $this->withFormatted($line, Currency::from($report['currency']));

        return [
            ...$report,
            'totals' => $format($report['totals']),
            'daily' => array_map($format, $report['daily']),
            'users' => array_map($format, $report['users']),
            'reconciliation' => array_map(fn (array $entry): array => [
                ...$entry,
                'days' => array_map($format, $entry['days']),
                'totals' => $entry['totals'] === null ? null : $format($entry['totals']),
            ], $report['reconciliation']),
        ];
    }

    /**
     * @param  array<string, mixed>  $line
     * @return array<string, mixed>
     */
    private function withFormatted(array $line, Currency $currency): array
    {
        $formatted = [];
        foreach (self::MONEY as $key) {
            if (array_key_exists($key, $line)) {
                $formatted[$key] = Money::format($line[$key], $currency);
            }
        }

        return [...$line, 'formatted' => $formatted];
    }
}
