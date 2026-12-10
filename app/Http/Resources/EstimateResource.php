<?php

namespace App\Http\Resources;

use App\Enums\Currency;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A price range from GenerationService::estimate(), with display text.
 *
 * @property array{min:int, max:int, currency:string, lines:list<array{label:string, detail:string, min:int, max:int}>} $resource
 */
class EstimateResource extends JsonResource
{
    /** @var string|null */
    public static $wrap = null;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $estimate = $this->resource;
        $currency = Currency::from($estimate['currency']);

        return [
            ...$estimate,
            'lines' => array_map(fn (array $line): array => [
                ...$line,
                'formatted' => ['range' => Money::formatRange($line['min'], $line['max'], $currency)],
            ], $estimate['lines']),
            'formatted' => [
                'max' => Money::format($estimate['max'], $currency),
                'range' => Money::formatRange($estimate['min'], $estimate['max'], $currency),
            ],
        ];
    }
}
