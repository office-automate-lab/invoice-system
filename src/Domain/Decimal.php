<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * 小数を「10^scale 倍した整数」に変換する。金額計算で浮動小数点誤差を出さないため。
 *   Decimal::parse('1,234.5', 2)  → 123450
 *   Decimal::parse('１２３', 2)    → 12300 (全角数字も可)
 *   Decimal::parse('1.234', 2)    → null (小数桁が多すぎる)
 */
final class Decimal
{
    public static function parse(mixed $input, int $scale = 2): ?int
    {
        if (is_int($input)) {
            return $input * (10 ** $scale);
        }
        if (!is_string($input) && !is_float($input)) {
            return null;
        }
        $s = is_float($input) ? sprintf('%.' . $scale . 'F', $input) : $input;
        $s = mb_convert_kana(trim($s), 'n', 'UTF-8');
        $s = str_replace([',', '，', ' ', '¥', '￥'], '', $s);
        $s = str_replace(['－', '−', 'ー'], '-', $s);
        $s = str_replace('．', '.', $s);
        if (!preg_match('/^(-?)(\d{1,15})(?:\.(\d+))?$/', $s, $m)) {
            return null;
        }
        $frac = $m[3] ?? '';
        if (strlen(rtrim($frac, '0')) > $scale) {
            return null;
        }
        $frac = str_pad(substr($frac, 0, $scale), $scale, '0');
        $value = (int) ($m[2] . $frac);
        return $m[1] === '-' ? -$value : $value;
    }

    /** 整数 (10^scale 倍) を DB 保存用の文字列に戻す: 123450, 2 → "1234.50" */
    public static function format(int $scaled, int $scale = 2): string
    {
        $sign = $scaled < 0 ? '-' : '';
        $abs = (string) abs($scaled);
        $abs = str_pad($abs, $scale + 1, '0', STR_PAD_LEFT);
        return $sign . substr($abs, 0, -$scale) . '.' . substr($abs, -$scale);
    }
}
