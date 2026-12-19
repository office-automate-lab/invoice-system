<?php

declare(strict_types=1);

namespace App\Domain;

enum DocumentStatus: string
{
    case Draft = 'draft';
    case Issued = 'issued';
    case Canceled = 'canceled';

    public function label(): string
    {
        return match ($this) {
            self::Draft => '下書き',
            self::Issued => '発行済み',
            self::Canceled => '取消',
        };
    }
}
