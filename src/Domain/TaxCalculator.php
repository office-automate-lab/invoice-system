<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * 金額計算 (サーバー側の正)。画面側 public/assets/js/calc.js も同じ規則で計算する。
 *
 * 1. 明細金額 = 単価 × 数量 を端数処理 (円未満)
 * 2. 税率ごとに明細金額を合計
 * 3. 税率ごとに 1 回だけ消費税を端数処理 (インボイス制度: 1 書類・1 税率につき 1 回)
 *    税抜: 税 = 合計 × 税率 / 100
 *    税込: 税 = 合計 × 税率 / (100 + 税率)、対象額(税抜) = 合計 − 税
 */
final class TaxCalculator
{
    public const RATES = [10, 8, 0];
    public const REDUCED_RATE = 8;

    /** 入力の上限 (異常値の判定にも使う) */
    public const MAX_UNIT_PRICE = 9_999_999_999;  // 99,999,999.99 円 (0.01 円単位)
    public const MAX_QUANTITY = 9_999_999;         // 99,999.99 (0.01 単位)
    public const MAX_LINES = 200;
    public const MAX_TOTAL = 999_999_999_999;      // 9,999 億円

    /**
     * @param list<array{unit_price:int, quantity:int, tax_rate:int}> $lines
     *        unit_price は 0.01 円単位、quantity は 0.01 単位の整数
     */
    public function calculate(array $lines, PriceMode $mode, Rounding $rounding): TaxResult
    {
        $lineAmounts = [];
        $byRate = [];
        foreach ($lines as $i => $line) {
            $rate = (int) $line['tax_rate'];
            if (!in_array($rate, self::RATES, true)) {
                throw new \InvalidArgumentException("税率が不正です (明細 " . ($i + 1) . ")");
            }
            // 単価(1/100 円) × 数量(1/100) = 1/10000 円単位 → 円に丸める
            $amount = $rounding->divide((int) $line['unit_price'] * (int) $line['quantity'], 10_000);
            $lineAmounts[] = $amount;
            $byRate[$rate] = ($byRate[$rate] ?? 0) + $amount;
        }

        $summaries = [];
        $subtotal = 0;
        $taxTotal = 0;
        foreach (self::RATES as $rate) {
            if (!array_key_exists($rate, $byRate)) {
                continue;
            }
            $sum = $byRate[$rate];
            if ($mode === PriceMode::Exclusive) {
                $tax = $rounding->divide($sum * $rate, 100);
                $taxable = $sum;
            } else {
                $tax = $rounding->divide($sum * $rate, 100 + $rate);
                $taxable = $sum - $tax;
            }
            $summaries[$rate] = ['taxable' => $taxable, 'tax' => $tax, 'gross' => $taxable + $tax];
            $subtotal += $taxable;
            $taxTotal += $tax;
        }

        return new TaxResult($lineAmounts, $summaries, $subtotal, $taxTotal, $subtotal + $taxTotal);
    }
}
