<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Domain\Decimal;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class DecimalTest extends TestCase
{
    /** @return array<string,array{string,int,?int}> */
    public static function parseCases(): array
    {
        $fixture = json_decode((string) file_get_contents(__DIR__ . '/../fixtures/tax-cases.json'), true, 32, JSON_THROW_ON_ERROR);
        $out = [];
        foreach ($fixture['parse_cases'] as [$input, $scale, $expected]) {
            $out["\"{$input}\" scale {$scale}"] = [$input, $scale, $expected];
        }
        return $out;
    }

    #[DataProvider('parseCases')]
    public function testParse(string $input, int $scale, ?int $expected): void
    {
        self::assertSame($expected, Decimal::parse($input, $scale));
    }

    public function testParseRejectsNonString(): void
    {
        self::assertNull(Decimal::parse(['1'], 2));
        self::assertNull(Decimal::parse(null, 2));
    }

    public function testFormat(): void
    {
        self::assertSame('1234.50', Decimal::format(123450));
        self::assertSame('0.05', Decimal::format(5));
        self::assertSame('-0.50', Decimal::format(-50));
        self::assertSame('0.00', Decimal::format(0));
        self::assertSame('99999999.99', Decimal::format(9_999_999_999));
    }
}
