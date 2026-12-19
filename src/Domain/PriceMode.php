<?php

declare(strict_types=1);

namespace App\Domain;

/** 単価が税抜か税込か */
enum PriceMode: string
{
    case Exclusive = 'exclusive';
    case Inclusive = 'inclusive';

    public function label(): string
    {
        return $this === self::Exclusive ? '税抜' : '税込';
    }
}
