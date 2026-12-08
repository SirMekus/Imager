<?php

namespace Tests\Unit;

use App\Repositories\PixelForge;
use App\Support\Money;
use PHPUnit\Framework\TestCase;

class PixelForgePricingTest extends TestCase
{
    public function test_cost_matches_pixelforge_usage_example(): void
    {
        // From the docs' GET /v1/usage example: cost_usd "0.169080000".
        $cost = (new PixelForge)->cost([
            'input_text_tokens' => 41,
            'input_image_tokens' => 0,
            'output_tokens' => 3300,
            'reasoning_tokens' => 2950,
        ], PixelForge::FALLBACK_PRICING['rates']);

        $this->assertSame(Money::toNano('0.169080000'), $cost);
        $this->assertSame('0.169080000', Money::toDecimal($cost));
    }

    public function test_sub_cent_costs_are_exact(): void
    {
        // One text token at $5.00 / 1M = $0.000005.
        $this->assertSame(5_000, (new PixelForge)->cost(['input_text_tokens' => 1], PixelForge::FALLBACK_PRICING['rates']));
    }

    public function test_markup_rounds_up_to_the_nano_unit(): void
    {
        $this->assertSame(211_350_000, Money::applyMarkup(169_080_000, 2500));
        $this->assertSame(2, Money::applyMarkup(1, 2500)); // 1.25 -> 2, never undercharge
        $this->assertSame(0, Money::applyMarkup(0, 2500));
    }
}
