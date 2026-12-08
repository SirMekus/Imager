<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Data\CostEstimate;
use App\Data\GenerationResult;
use App\Data\ImagePrompt;
use App\Data\ProviderEvent;
use App\Data\ProviderUsage;
use App\Enums\Currency;
use App\Enums\ImageProvider;
use App\Enums\ImageStatus;
use App\Exceptions\ImageGenerationException;
use App\Interfaces\ImageGenerator;
use App\Interfaces\ReportsUsage;
use App\Interfaces\WebhookHandler;
use App\Services\GenerationService;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

/**
 * Pixelforge (https://pixelforge.promptedit.dev/docs). Everything specific to
 * Pixelforge — payload shapes, token pricing, error codes, webhook signatures —
 * stays in this class; it only hands normalised DTOs to the rest of the app.
 */
class PixelForge implements ImageGenerator, ReportsUsage, WebhookHandler
{
    private const TOKEN_TYPES = ['input_text_tokens', 'input_image_tokens', 'output_tokens', 'reasoning_tokens'];

    /**
     * Used only if GET /v1/pricing is unreachable. Values from the published docs.
     */
    public const FALLBACK_PRICING = [
        'object' => 'pricing',
        'currency' => 'usd',
        'unit' => 'per_1m_tokens',
        'rates' => [
            'input_text_tokens' => '5.00',
            'input_image_tokens' => '10.00',
            'output_tokens' => '40.00',
            'reasoning_tokens' => '12.50',
        ],
        'tokens' => [
            'characters_per_text_token' => 4,
            'text_token_variance' => 0.15,
            'per_reference_image' => 765,
            'output' => [
                'low' => ['1024x1024' => 280, '1536x1024' => 420, '1024x1536' => 420],
                'medium' => ['1024x1024' => 1100, '1536x1024' => 1650, '1024x1536' => 1650],
                'high' => ['1024x1024' => 4300, '1536x1024' => 6450, '1024x1536' => 6450],
            ],
            'reasoning' => [
                'low' => ['min' => 0, 'max' => 500],
                'medium' => ['min' => 200, 'max' => 2000],
                'high' => ['min' => 1000, 'max' => 8000],
            ],
        ],
    ];

    /*
    |--------------------------------------------------------------------------
    | ImageGenerator
    |--------------------------------------------------------------------------
    */

    public function generate(ImagePrompt $prompt, string $reference): GenerationResult
    {
        $body = array_filter([
            'prompt' => $prompt->prompt,
            'size' => $prompt->size,
            'quality' => $prompt->quality,
            'reference_images' => $prompt->referenceImages ?: null,
            // Echoed back on the generation and every webhook, so a webhook that
            // beats this response can still be matched to our record.
            'metadata' => ['reference' => $reference],
        ], fn ($v) => $v !== null);

        try {
            // One attempt only. Idempotency-Key = our reference, so if the user
            // tries again Pixelforge returns the same generation instead of a new one.
            $response = $this->client()
                ->withHeaders(['Idempotency-Key' => $reference])
                ->post('generations', $body);
        } catch (ConnectionException $e) {
            Log::warning('Pixelforge connection failed', ['error' => $e->getMessage()]);

            throw new ImageGenerationException('We could not reach the image service. Please try again.', 'connection_error', true);
        }

        if (! $response->successful()) {
            throw $this->toException($response);
        }

        return $this->toResult((array) $response->json());
    }

    public function fetch(string $providerId): GenerationResult
    {
        try {
            $response = $this->client()->get('generations/'.rawurlencode($providerId));
        } catch (ConnectionException $e) {
            throw new ImageGenerationException('We could not reach the image service.', 'connection_error', true);
        }

        if (! $response->successful()) {
            throw $this->toException($response);
        }

        return $this->toResult((array) $response->json());
    }

    public function estimate(ImagePrompt $prompt): CostEstimate
    {
        $pricing = $this->pricing();
        $tokens = $pricing['tokens'];

        $chars = mb_strlen($prompt->prompt, 'UTF-8');
        $text = (int) ceil($chars / max(1, (int) $tokens['characters_per_text_token']));
        $variance = (float) $tokens['text_token_variance'];
        $output = (int) ($tokens['output'][$prompt->quality][$prompt->size] ?? 0);
        $images = count($prompt->referenceImages) * (int) $tokens['per_reference_image'];
        $reasoning = $tokens['reasoning'][$prompt->quality] ?? ['min' => 0, 'max' => 0];

        // Text tokens are within ±variance of chars/4 and reasoning tokens within a
        // per-quality range; both are only known after completion.
        $ranges = [
            'input_text_tokens' => ['Prompt text', (int) floor($text * (1 - $variance)), (int) ceil($text * (1 + $variance))],
            'input_image_tokens' => ['Reference images', $images, $images],
            'output_tokens' => ['Image output', $output, $output],
            'reasoning_tokens' => ['Reasoning', (int) $reasoning['min'], (int) $reasoning['max']],
        ];

        $lines = [];
        $min = $max = [];
        foreach ($ranges as $type => [$label, $lo, $hi]) {
            $min[$type] = $lo;
            $max[$type] = $hi;
            if ($hi === 0) {
                continue;
            }
            $lines[] = [
                'label' => $label,
                'detail' => ($lo === $hi ? number_format($lo) : number_format($lo).'–'.number_format($hi)).' tokens',
                'min' => $this->cost([$type => $lo], $pricing['rates']),
                'max' => $this->cost([$type => $hi], $pricing['rates']),
            ];
        }

        return new CostEstimate(
            $this->cost($min, $pricing['rates']),
            $this->cost($max, $pricing['rates']),
            Currency::from(strtoupper((string) ($pricing['currency'] ?? 'usd'))),
            $lines,
        );
    }

    /*
    |--------------------------------------------------------------------------
    | WebhookHandler
    |--------------------------------------------------------------------------
    */

    public function verify(Request $request): void
    {
        $secret = (string) config('services.pixel_forge.secret_key');
        if ($secret === '') {
            throw new HttpException(500, 'Webhook secret is not configured.');
        }

        // Pixelforge-Signature: t=<unix>,v1=<hex HMAC-SHA256(secret, "<t>.<raw body>")>
        $header = (string) $request->header('Pixelforge-Signature', '');
        $timestamp = null;
        $signatures = [];
        foreach (explode(',', $header) as $part) {
            [$key, $value] = array_pad(explode('=', trim($part), 2), 2, '');
            if ($key === 't' && ctype_digit($value)) {
                $timestamp = (int) $value;
            } elseif ($key === 'v1' && $value !== '') {
                $signatures[] = $value;
            }
        }

        if ($timestamp === null || $signatures === []) {
            throw new HttpException(400, 'Malformed signature header.');
        }

        $tolerance = (int) config('services.pixel_forge.webhook_tolerance', 300);
        if (abs(time() - $timestamp) > $tolerance) {
            throw new HttpException(400, 'Signature timestamp outside tolerance.');
        }

        $expected = hash_hmac('sha256', $timestamp.'.'.$request->getContent(), $secret);
        foreach ($signatures as $signature) {
            if (hash_equals($expected, strtolower($signature))) {
                return;
            }
        }

        throw new HttpException(400, 'Invalid signature.');
    }

    /**
     * Pixelforge events: generation.processing|succeeded|failed carry the full
     * generation object; ping carries nothing we act on.
     */
    public function handleWebhook(array $payload): void
    {
        if (! is_string($payload['id'] ?? null) || ! is_string($payload['type'] ?? null)) {
            Log::warning('Malformed Pixelforge webhook ignored', ['payload' => $payload]);

            return; // retrying won't fix a malformed payload
        }

        $object = $payload['data']['object'] ?? null;
        $generation = str_starts_with($payload['type'], 'generation.') && is_array($object) && is_string($object['id'] ?? null)
            ? $this->toResult($object)
            : null;

        app(GenerationService::class)->recordWebhook(
            ImageProvider::PIXEL_FORGE,
            new ProviderEvent($payload['id'], $payload['type'], $generation, $payload),
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Pixelforge-specific helpers
    |--------------------------------------------------------------------------
    */

    /**
     * Pixelforge's price list, cached for an hour.
     *
     * @return array<string, mixed>
     */
    public function pricing(): array
    {
        return Cache::remember('pixelforge.pricing', now()->addHour(), function () {
            try {
                $response = Http::baseUrl($this->baseUrl())->acceptJson()->timeout(5)->get('pricing');

                if ($response->successful() && isset($response['rates'], $response['tokens'])) {
                    return $response->json();
                }
            } catch (Throwable $e) {
                Log::warning('Pixelforge pricing unavailable, using fallback', ['error' => $e->getMessage()]);
            }

            return self::FALLBACK_PRICING;
        });
    }

    /**
     * Daily usage report (GET /v1/usage), for reconciling provider costs.
     *
     * @return array<string, mixed>
     */
    public function usage(string $startDate, string $endDate): array
    {
        try {
            $response = $this->client()->get('usage', ['start_date' => $startDate, 'end_date' => $endDate]);
        } catch (ConnectionException $e) {
            throw new ImageGenerationException('We could not reach the image service.', 'connection_error', true);
        }

        if (! $response->successful()) {
            throw $this->toException($response);
        }

        return (array) $response->json();
    }

    public function maxUsageDays(): int
    {
        return 92;
    }

    /**
     * /v1/usage normalised: buckets are UTC days by completion time, and
     * cost_usd has 9 decimal places, so nano units are exact.
     */
    public function dailyUsage(string $startDate, string $endDate): ProviderUsage
    {
        $days = [];
        foreach ((array) ($this->usage($startDate, $endDate)['data'] ?? []) as $row) {
            if (! is_array($row) || ! isset($row['date'])) {
                continue;
            }
            $days[(string) $row['date']] = [
                'generations' => (int) ($row['generations'] ?? 0),
                'cost' => Money::toNano((string) ($row['cost_usd'] ?? '0')),
            ];
        }

        return new ProviderUsage(Currency::USD, $days);
    }

    /**
     * Exact cost in nanodollars: sum(tokens * rate per 1M) / 1_000_000.
     * Pixelforge never rounds and reports 9 decimal places, so this is exact.
     *
     * @param  array<string, int|string|null>  $usage
     * @param  array<string, mixed>  $rates
     */
    public function cost(array $usage, array $rates): int
    {
        $total = '0';
        foreach (self::TOKEN_TYPES as $type) {
            $tokens = (string) (int) ($usage[$type] ?? 0);
            $rate = (string) ($rates[$type] ?? '0');
            if (! is_numeric($rate)) {
                throw new InvalidArgumentException("Invalid rate for {$type}: {$rate}");
            }
            $total = bcadd($total, bcdiv(bcmul($tokens, $rate, 12), '1000000', 12), 12);
        }

        return (int) bcadd(bcmul($total, (string) Money::NANO_PER_UNIT, 3), '0.5', 0);
    }

    /**
     * Map a Pixelforge generation object onto our normalised shape.
     *
     * @param  array<string, mixed>  $g
     */
    private function toResult(array $g): GenerationResult
    {
        $status = ImageStatus::tryFrom((string) ($g['status'] ?? '')) ?? ImageStatus::QUEUED;
        $usage = array_map('intval', array_intersect_key((array) ($g['usage'] ?? []), array_flip(self::TOKEN_TYPES)));
        $rates = (array) ($g['rates'] ?? []);

        // Only succeeded generations are billed, at the rates frozen on the generation.
        $cost = match ($status) {
            ImageStatus::SUCCEEDED => $this->cost($usage, $rates),
            ImageStatus::FAILED => 0,
            default => null,
        };

        $reference = $g['metadata']['reference'] ?? null;

        return new GenerationResult(
            providerId: (string) $g['id'],
            status: $status,
            reference: is_string($reference) ? $reference : null,
            imageUrl: $g['image_url'] ?? null,
            imageExpiresAt: $this->time($g['image_url_expires_at'] ?? null),
            providerCost: $cost,
            usage: $usage,
            meta: ['rates' => $rates],
            errorCode: $g['error']['code'] ?? null,
            errorMessage: $g['error']['message'] ?? null,
            startedAt: $this->time($g['started_at'] ?? null),
            completedAt: $this->time($g['completed_at'] ?? null),
        );
    }

    private function toException(Response $response): ImageGenerationException
    {
        $error = (array) $response->json('error', []);
        $code = (string) ($error['code'] ?? 'http_'.$response->status());

        Log::warning('Pixelforge API error', [
            'status' => $response->status(),
            'code' => $code,
            'message' => $error['message'] ?? null,
        ]);

        [$message, $retryable] = match ($code) {
            'content_policy_violation' => ['Your prompt was rejected by the content policy. Please change it and generate again.', false],
            'validation_failed' => [(string) ($error['message'] ?? 'The request was invalid.'), false],
            'idempotency_key_reused' => ['This request conflicts with an earlier one. Please start a new generation.', false],
            'concurrency_limit_exceeded' => ['Too many images are generating right now. Please try again in a few seconds.', true],
            'rate_limit_exceeded' => ['We are receiving too many requests. Please try again in a minute.', true],
            'daily_limit_exceeded' => ['The daily generation limit has been reached. Please try again tomorrow.', true],
            'overloaded' => ['The image service is busy. Please try again shortly.', true],
            default => ['The image service is unavailable right now. Please try again.', true],
        };

        return new ImageGenerationException($message, $code, $retryable);
    }

    private function client(): PendingRequest
    {
        return Http::baseUrl($this->baseUrl())
            ->withToken((string) config('services.pixel_forge.key'))
            ->acceptJson()
            ->asJson()
            ->timeout((int) config('services.pixel_forge.timeout', 20));
    }

    private function baseUrl(): string
    {
        return rtrim((string) config('services.pixel_forge.url'), '/').'/';
    }

    private function time(mixed $value): ?CarbonImmutable
    {
        return is_string($value) && $value !== '' ? CarbonImmutable::parse($value) : null;
    }
}
