<?php

namespace Tests\Unit;

use App\Enums\Currency;
use App\Support\Money;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class MoneyTest extends TestCase
{
    /** @return array<string, array{int|null, string}> */
    public static function amounts(): array
    {
        return [
            'unknown' => [null, '—'],
            'zero' => [0, '$0.00'],
            'whole' => [5_000_000_000, '$5.00'],
            'one decimal' => [12_500_000_000, '$12.50'],
            'fraction of a cent' => [69_793_750, '$0.06979375'],
            'one nano unit' => [1, '$0.000000001'],
            'thousands' => [1_234_567_890_000_000, '$1,234,567.89'],
            'negative' => [-69_793_750, '-$0.06979375'],
        ];
    }

    #[DataProvider('amounts')]
    public function test_amounts_are_formatted_exactly(?int $nano, string $expected): void
    {
        $this->assertSame($expected, Money::format($nano, Currency::USD));
    }

    public function test_the_currency_decides_the_symbol(): void
    {
        $this->assertSame('₦1,500.00', Money::format(1_500_000_000_000, Currency::NGN));
    }

    public function test_ranges(): void
    {
        $this->assertSame('$0.05 – $0.08', Money::formatRange(50_000_000, 80_000_000, Currency::USD));
        $this->assertSame('$0.05', Money::formatRange(50_000_000, 50_000_000, Currency::USD));
    }
}
