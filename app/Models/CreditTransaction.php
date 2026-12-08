<?php

namespace App\Models;

use App\Enums\CreditTransactionType;
use App\Enums\Currency;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One line of a user's credit ledger. Amounts are integer nano units of
 * `currency`; positive adds credit, negative spends it. Rows are never
 * updated or deleted.
 *
 * @property int $id
 * @property int $user_id
 * @property CreditTransactionType $type
 * @property int $amount
 * @property int $balance_after
 * @property Currency $currency
 * @property int|null $image_log_id
 * @property string $reference
 * @property string|null $description
 * @property CarbonImmutable $created_at
 */
class CreditTransaction extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'type' => CreditTransactionType::class,
            'currency' => Currency::class,
            'amount' => 'integer',
            'balance_after' => 'integer',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<ImageLog, $this> */
    public function imageLog(): BelongsTo
    {
        return $this->belongsTo(ImageLog::class);
    }
}
