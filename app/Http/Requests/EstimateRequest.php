<?php

namespace App\Http\Requests;

/**
 * Same inputs as a generation, but the prompt may still be empty while the
 * user is typing.
 */
class EstimateRequest extends ImageRequest
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'prompt' => ['nullable', 'string', 'max:4000'],
        ];
    }
}
