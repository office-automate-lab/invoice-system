<?php

declare(strict_types=1);

namespace App\Domain;

enum DocumentType: string
{
    case Quote = 'quote';
    case Invoice = 'invoice';
    case Delivery = 'delivery';
    case Receipt = 'receipt';

    public function label(): string
    {
        return match ($this) {
            self::Quote => '見積書',
            self::Invoice => '請求書',
            self::Delivery => '納品書',
            self::Receipt => '領収書',
        };
    }

    /** 書類番号の接頭辞 */
    public function prefix(): string
    {
        return match ($this) {
            self::Quote => 'Q',
            self::Invoice => 'INV',
            self::Delivery => 'D',
            self::Receipt => 'R',
        };
    }

    /** PDF の金額欄の見出し */
    public function amountLabel(): string
    {
        return match ($this) {
            self::Quote => 'お見積金額',
            self::Invoice => 'ご請求金額',
            self::Delivery => '合計金額',
            self::Receipt => '金額',
        };
    }

    /** この書類から変換して作れる書類 */
    public function convertibleTo(): array
    {
        return match ($this) {
            self::Quote => [self::Invoice, self::Delivery],
            self::Invoice => [self::Delivery, self::Receipt],
            self::Delivery => [self::Invoice],
            self::Receipt => [],
        };
    }

    public static function tryFromString(mixed $value): ?self
    {
        return is_string($value) ? self::tryFrom($value) : null;
    }
}
