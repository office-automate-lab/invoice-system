<?php

declare(strict_types=1);

namespace App\Domain;

final class TaxResult
{
    /**
     * @param list<int> $lineAmounts 明細金額 (円)
     * @param array<int,array{taxable:int,tax:int,gross:int}> $summaries 税率 => 対象額(税抜)・税額・税込額
     */
    public function __construct(
        public readonly array $lineAmounts,
        public readonly array $summaries,
        public readonly int $subtotal,
        public readonly int $taxTotal,
        public readonly int $total,
    ) {
    }

    /** @return array<string,mixed> */
    public function toArray(): array
    {
        $summaries = [];
        foreach ($this->summaries as $rate => $s) {
            $summaries[(string) $rate] = $s;
        }
        return [
            'line_amounts' => $this->lineAmounts,
            'summaries' => $summaries,
            'subtotal' => $this->subtotal,
            'tax_total' => $this->taxTotal,
            'total' => $this->total,
        ];
    }
}
