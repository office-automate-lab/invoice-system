<?php

declare(strict_types=1);

namespace App\Domain;

/** 端数処理の方法。マイナスは絶対値で丸めて符号を戻す (切り捨て = 0 方向)。 */
enum Rounding: string
{
    case Floor = 'floor';
    case Round = 'round';
    case Ceil = 'ceil';

    public function label(): string
    {
        return match ($this) {
            self::Floor => '切り捨て',
            self::Round => '四捨五入',
            self::Ceil => '切り上げ',
        };
    }

    /** 整数の割り算 numerator / denominator を、この方法で整数に丸める (浮動小数点を使わない) */
    public function divide(int $numerator, int $denominator): int
    {
        if ($denominator <= 0) {
            throw new \InvalidArgumentException('denominator must be positive');
        }
        $sign = $numerator < 0 ? -1 : 1;
        $abs = abs($numerator);
        $q = match ($this) {
            self::Floor => intdiv($abs, $denominator),
            self::Ceil => intdiv($abs + $denominator - 1, $denominator),
            self::Round => intdiv(2 * $abs + $denominator, 2 * $denominator),
        };
        return $sign * $q;
    }
}
