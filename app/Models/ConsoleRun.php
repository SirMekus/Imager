<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One artisan command run from the admin console page.
 *
 * @property int $id
 * @property int|null $user_id
 * @property string $command
 * @property int $exit_code
 * @property string $output
 * @property int $duration_ms
 * @property CarbonImmutable $created_at
 * @property-read User|null $user
 */
class ConsoleRun extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'exit_code' => 'integer',
            'duration_ms' => 'integer',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function succeeded(): bool
    {
        return $this->exit_code === 0;
    }
}
