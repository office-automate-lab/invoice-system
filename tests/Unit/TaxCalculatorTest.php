<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Domain\Decimal;
use App\Domain\PriceMode;
use App\Domain\Rounding;
use App\Domain\TaxCalculator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** 税計算・端数処理。期待値は tests/fixtures/tax-cases.json (JS 側のテストと共通) */
final class TaxCalculatorTest extends TestCase
{
    /** @return array<string,array{array<string,mixed>}> */
    public static function cases(): array
    {
        $fixture = json_decode((string) file_get_contents(__DIR__ . '/../fixtures/tax-cases.json'), true, 32, JSON_THROW_ON_ERROR);
        $out = [];
        foreach ($fixture['cases'] as $case) {
            $out[$case['name']] = [$case];
        }
        return $out;
    }

    /** @param array<string,mixed> $case */
    #[DataProvider('cases')]
    public function testFixtureCase(array $case): void
    {
        $lines = array_map(static fn ($l) => [
            'unit_price' => Decimal::parse($l['unit_price'], 2),
            'quantity' => Decimal::parse($l['quantity'], 2),
            'tax_rate' => $l['tax_rate'],
        ], $case['lines']);
        $r = (new TaxCalculator())->calculate($lines, PriceMode::from($case['price_mode']), Rounding::from($case['rounding']));
        $e = $case['expected'];

        self::assertSame($e['line_amounts'], $r->lineAmounts, '明細金額');
        self::assertCount(count($e['summaries']), $r->summaries, '税率区分の数');
        foreach ($e['summaries'] as $rate => $s) {
            self::assertSame($s['taxable'], $r->summaries[(int) $rate]['taxable'], "{$rate}% 対象額");
            self::assertSame($s['tax'], $r->summaries[(int) $rate]['tax'], "{$rate}% 消費税");
        }
        self::assertSame($e['subtotal'], $r->subtotal, '小計');
        self::assertSame($e['tax_total'], $r->taxTotal, '消費税合計');
        self::assertSame($e['total'], $r->total, '合計');
    }

    public function testSummariesAreOrderedTenEightZero(): void
    {
        $r = (new TaxCalculator())->calculate([
            ['unit_price' => 100, 'quantity' => 100, 'tax_rate' => 0],
            ['unit_price' => 100, 'quantity' => 100, 'tax_rate' => 8],
            ['unit_price' => 100, 'quantity' => 100, 'tax_rate' => 10],
        ], PriceMode::Exclusive, Rounding::Floor);
        self::assertSame([10, 8, 0], array_keys($r->summaries));
    }

    public function testInvalidTaxRateIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        (new TaxCalculator())->calculate([['unit_price' => 100, 'quantity' => 100, 'tax_rate' => 5]], PriceMode::Exclusive, Rounding::Floor);
    }

    public function testEmptyLinesGiveZero(): void
    {
        $r = (new TaxCalculator())->calculate([], PriceMode::Exclusive, Rounding::Floor);
        self::assertSame(0, $r->total);
        self::assertSame([], $r->summaries);
    }
}
