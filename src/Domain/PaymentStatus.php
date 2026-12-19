<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * 請求書の入金ステータス。保存せず、入金合計・支払期限・今日の日付から毎回判定する。
 */
enum PaymentStatus: string
{
    case Unpaid = 'unpaid';
    case Partial = 'partial';
    case Paid = 'paid';
    case Overdue = 'overdue';

    public function label(): string
    {
        return match ($this) {
            self::Unpaid => '未入金',
            self::Partial => '一部入金',
            self::Paid => '入金済み',
            self::Overdue => '期限超過',
        };
    }

    public static function determine(int $total, int $paid, ?string $dueDate, string $today): self
    {
        if ($paid >= $total) {
            return self::Paid;
        }
        if ($dueDate !== null && $dueDate !== '' && $dueDate < $today) {
            return self::Overdue;
        }
        return $paid > 0 ? self::Partial : self::Unpaid;
    }
}
