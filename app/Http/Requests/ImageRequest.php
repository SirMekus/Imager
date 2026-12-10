<?php

namespace App\Http\Requests;

use App\Data\ImagePrompt;
use App\Enums\ImageProvider;
use App\Enums\ImageQuality;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ImageRequest extends FormRequest
{
    /** Sizes offered in the UI. */
    public const SIZES = ['1024x1024', '1536x1024', '1024x1536'];

    /** Shortest prompt that can be priced or generated (after trimming). */
    public const MIN_PROMPT_LENGTH = 3;

    public const MAX_REFERENCE_IMAGES = 4;

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        // Drop blank reference rows the form may send.
        $refs = array_values(array_filter(
            array_map(fn ($u) => is_string($u) ? trim($u) : $u, (array) $this->input('reference_images', [])),
            fn ($u) => $u !== '' && $u !== null,
        ));

        $this->merge([
            'prompt' => is_string($this->input('prompt')) ? trim($this->input('prompt')) : $this->input('prompt'),
            'reference_images' => $refs,
        ]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'prompt' => ['required', 'string', 'min:'.self::MIN_PROMPT_LENGTH, 'max:4000'],
            'size' => ['required', 'string', Rule::in(self::SIZES)],
            'quality' => ['required', 'string', Rule::enum(ImageQuality::class)],
            'reference_images' => ['array', 'max:'.self::MAX_REFERENCE_IMAGES],
            'reference_images.*' => ['url:http,https', 'max:2048'],
            // Optional: the controller falls back to the default provider.
            'provider' => ['nullable', 'string', Rule::enum(ImageProvider::class)],
        ];
    }

    public function messages(): array
    {
        return [
            'reference_images.*.url' => 'Each reference image must be a valid http(s) URL.',
            'reference_images.max' => 'You can add at most '.self::MAX_REFERENCE_IMAGES.' reference images.',
        ];
    }

    public function toPrompt(): ImagePrompt
    {
        return new ImagePrompt(
            (string) $this->validated('prompt', ''),
            (string) $this->validated('size'),
            (string) $this->validated('quality'),
            array_values((array) $this->validated('reference_images', [])),
        );
    }
}
