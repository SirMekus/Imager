<?php

namespace App\Http\Resources;

use App\Models\CreditTransaction;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A ledger line. Amounts are integer nano units of `currency`; `formatted`
 * has the text to show for them.
 *
 * @mixin CreditTransaction
 */
class CreditTransactionResource extends JsonResource
{
    public static $wrap = null;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type->value,
            'amount' => $this->amount,
            'balance_after' => $this->balance_after,
            'formatted' => [
                'amount' => ($this->amount > 0 ? '+' : '').Money::format($this->amount, $this->currency),
                'balance_after' => Money::format($this->balance_after, $this->currency),
            ],
            'currency' => $this->currency->value,
            'description' => $this->description,
            'generation' => $this->imageLog
                ? ['reference' => $this->imageLog->reference, 'prompt' => $this->imageLog->prompt]
                : null,
            'created_at' => $this->created_at->toIso8601String(),
        ];
    }
}
