<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A received provider webhook. The unique (provider, event_id) index is the
 * dedupe guarantee: an event can only ever be processed once.
 */
class WebhookEvent extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['payload' => 'array'];
    }
}
