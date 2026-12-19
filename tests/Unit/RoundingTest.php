<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Domain\Rounding;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RoundingTest extends TestCase
{
    /** @return list<array{Rounding,int,int,int}> */
    public static function cases(): array
    {
        return [
            // 方法, 分子, 分母, 期待値
            [Rounding::Floor, 15, 10, 1], [Rounding::Round, 15, 10, 2], [Rounding::Ceil, 15, 10, 2],
            [Rounding::Floor, 14, 10, 1], [Rounding::Round, 14, 10, 1], [Rounding::Ceil, 14, 10, 2],
            [Rounding::Floor, 20, 10, 2], [Rounding::Round, 20, 10, 2], [Rounding::Ceil, 20, 10, 2],
            [Rounding::Floor, 0, 10, 0], [Rounding::Round, 0, 10, 0], [Rounding::Ceil, 0, 10, 0],
            // マイナスは絶対値で丸めて符号を戻す
            [Rounding::Floor, -15, 10, -1], [Rounding::Round, -15, 10, -2], [Rounding::Ceil, -15, 10, -2],
            [Rounding::Floor, -14, 10, -1], [Rounding::Round, -14, 10, -1], [Rounding::Ceil, -11, 10, -2],
            // 税込の内税計算: 1000 × 10 / 110 = 90.909…
            [Rounding::Floor, 10000, 110, 90], [Rounding::Round, 10000, 110, 91], [Rounding::Ceil, 10000, 110, 91],
            // 8% 内税: 1080 × 8 / 108 = 80 (割り切れる)
            [Rounding::Floor, 8640, 108, 80], [Rounding::Round, 8640, 108, 80], [Rounding::Ceil, 8640, 108, 80],
            // 分母が奇数 (x.5 ちょうどにならない)
            [Rounding::Round, 5, 3, 2], [Rounding::Round, 4, 3, 1],
        ];
    }

    #[DataProvider('cases')]
    public function testDivide(Rounding $mode, int $num, int $den, int $expected): void
    {
        self::assertSame($expected, $mode->divide($num, $den));
    }

    public function testZeroDenominatorIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Rounding::Floor->divide(1, 0);
    }

    public function testLabels(): void
    {
        self::assertSame('切り捨て', Rounding::Floor->label());
        self::assertSame('四捨五入', Rounding::Round->label());
        self::assertSame('切り上げ', Rounding::Ceil->label());
    }
}
