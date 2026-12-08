<?php

namespace App\Models;

use App\Enums\Currency;
use App\Enums\ImageQuality;
use App\Enums\ImageStatus;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;

class ImageLog extends Model
{
    protected function casts(): array
    {
        return [
            'meta' => 'array',
            'status' => ImageStatus::class,
            'currency' => Currency::class,
            'quality' => ImageQuality::class
        ];
    }
    public function estimatedCost(): Attribute
    {
        return Attribute::make(
            get: fn ($value) => $value / 100 ,
            set: fn ($value) => $value * 100,
        );
    }

    public function actualCost(): Attribute
    {
        return Attribute::make(
            get: fn ($value) => $value / 100 ,
            set: fn ($value) => $value * 100,
        );
    }
}
