<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\CreditTransactionType;
use App\Enums\Currency;
use App\Exceptions\InsufficientCreditsException;
use App\Models\CreditTransaction;
use App\Models\ImageLog;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * User credit balances. Credits are US dollars, held as integer nano units.
 *
 * - The ledger (credit_transactions) is the source of truth; users.credit_balance
 *   is its running total, updated in the same transaction as each row.
 * - Every ledger row has a unique reference, so a purchase or a charge can
 *   never be recorded twice.
 * - While a generation is submitted or running, its maximum estimated price is
 *   reserved (image_logs.reserved_cost). Available = balance - reservations.
 *
 * Lock order is always: user row, then image log row.
 */
class Credits
{
    public const CURRENCY = Currency::USD;

    /**
     * Lock a user's row for the rest of the current transaction. All balance
     * checks and changes happen under this lock.
     */
    public function lockUser(int $userId): User
    {
        $this->assertInTransaction();

        return User::query()->lockForUpdate()->findOrFail($userId);
    }

    public function reserved(User $user): int
    {
        return (int) ImageLog::query()->where('user_id', $user->id)->sum('reserved_cost');
    }

    public function available(User $user): int
    {
        return $user->credit_balance - $this->reserved($user);
    }

    /**
     * @return array{balance:int, reserved:int, available:int, currency:string, formatted:array{balance:string, reserved:string, available:string}}
     */
    public function summary(User $user): array
    {
        $reserved = $this->reserved($user);
        $available = $user->credit_balance - $reserved;

        return [
            'balance' => $user->credit_balance,
            'reserved' => $reserved,
            'available' => $available,
            'currency' => self::CURRENCY->value,
            'formatted' => [
                'balance' => Money::format($user->credit_balance, self::CURRENCY),
                'reserved' => Money::format($reserved, self::CURRENCY),
                'available' => Money::format($available, self::CURRENCY),
            ],
        ];
    }

    /**
     * @throws InsufficientCreditsException
     */
    public function ensureCanAfford(User $lockedUser, int $amount, Currency $currency): void
    {
        $this->assertCreditCurrency($currency);

        $available = $this->available($lockedUser);
        if ($amount > $available) {
            throw new InsufficientCreditsException($amount, $available);
        }
    }

    /**
     * Hold `$amount` for a generation (replacing any hold it already has).
     *
     * @throws InsufficientCreditsException
     */
    public function reserve(User $lockedUser, ImageLog $lockedLog, int $amount): void
    {
        $this->assertCreditCurrency($lockedLog->currency);

        // Its own current hold is about to be replaced, so it doesn't count against it.
        $available = $this->available($lockedUser) + $lockedLog->reserved_cost;
        if ($amount > $available) {
            throw new InsufficientCreditsException($amount, $available);
        }

        $lockedLog->reserved_cost = $amount;
        $lockedLog->save();
    }

    /**
     * Add bought credits. Idempotent per `$key` (e.g. a double-clicked button).
     */
    public function purchase(User $user, int $amount, string $key): CreditTransaction
    {
        if ($amount <= 0) {
            throw new LogicException('Purchase amount must be positive.');
        }

        return DB::transaction(fn () => $this->record(
            $this->lockUser($user->id),
            CreditTransactionType::PURCHASE,
            $amount,
            'purchase:'.$key,
            null,
            'Bought credits',
        ));
    }

    /**
     * Charge a succeeded generation its actual cost. Idempotent per generation.
     * Call inside the transaction that marks it succeeded, with the user locked.
     */
    public function charge(User $lockedUser, ImageLog $log): ?CreditTransaction
    {
        if ($log->actual_cost === null || $log->actual_cost === 0) {
            return null;
        }
        $this->assertCreditCurrency($log->currency);

        return $this->record(
            $lockedUser,
            CreditTransactionType::CHARGE,
            -$log->actual_cost,
            'charge:'.$log->reference,
            $log,
            'Image generation',
        );
    }

    private function record(
        User $lockedUser,
        CreditTransactionType $type,
        int $amount,
        string $reference,
        ?ImageLog $log,
        string $description,
    ): CreditTransaction {
        $this->assertInTransaction();

        $existing = CreditTransaction::query()->where('reference', $reference)->first();
        if ($existing) {
            return $existing;
        }

        $balance = $lockedUser->credit_balance + $amount;

        $transaction = CreditTransaction::create([
            'user_id' => $lockedUser->id,
            'type' => $type,
            'amount' => $amount,
            'balance_after' => $balance,
            'currency' => self::CURRENCY,
            'image_log_id' => $log?->id,
            'reference' => $reference,
            'description' => $description,
        ]);

        $lockedUser->forceFill(['credit_balance' => $balance])->save();

        return $transaction;
    }

    private function assertCreditCurrency(Currency $currency): void
    {
        if ($currency !== self::CURRENCY) {
            throw new LogicException('Credits are in '.self::CURRENCY->value."; cannot bill in {$currency->value}.");
        }
    }

    private function assertInTransaction(): void
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Credit operations must run inside a database transaction.');
        }
    }
}
