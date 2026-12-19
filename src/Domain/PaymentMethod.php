<?php

declare(strict_types=1);

namespace App\Domain;

enum PaymentMethod: string
{
    case Bank = 'bank';
    case Cash = 'cash';
    case Card = 'card';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Bank => '銀行振込',
            self::Cash => '現金',
            self::Card => 'カード',
            self::Other => 'その他',
        };
    }
}
