<?php

declare(strict_types=1);

namespace App\Core;

/**
 * 入力検証。エラーは「項目名 => メッセージ」で集め、画面で項目の下に表示する。
 * 値は検証前に normalize されたものを渡す想定 (全角数字 → 半角 など)。
 */
final class Validator
{
    /** @var array<string,string> */
    private array $errors = [];

    /** @param array<string,mixed> $data */
    public function __construct(private array $data)
    {
    }

    /** 前後の空白・制御文字を除き、全角英数字を半角にする */
    public static function text(mixed $value): string
    {
        if (!is_string($value)) {
            return '';
        }
        $value = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $value) ?? '';
        return trim(str_replace("\r\n", "\n", $value));
    }

    /** 電話番号・郵便番号・口座番号向け: 全角数字とハイフン類を半角にする */
    public static function digits(mixed $value): string
    {
        $s = mb_convert_kana(self::text($value), 'as', 'UTF-8');
        return str_replace(['ー', '－', '―', '‐', '−'], '-', $s);
    }

    public function value(string $field): string
    {
        $v = $this->data[$field] ?? '';
        return is_string($v) ? $v : '';
    }

    public function required(string $field, string $label): self
    {
        if ($this->value($field) === '') {
            $this->add($field, "{$label}を入力してください。");
        }
        return $this;
    }

    public function maxLength(string $field, int $max, string $label): self
    {
        if (mb_strlen($this->value($field)) > $max) {
            $this->add($field, "{$label}は{$max}文字以内で入力してください。");
        }
        return $this;
    }

    public function email(string $field, string $label = 'メールアドレス'): self
    {
        $v = $this->value($field);
        if ($v !== '' && (filter_var($v, FILTER_VALIDATE_EMAIL) === false || strlen($v) > 190)) {
            $this->add($field, "{$label}の形式が正しくありません。");
        }
        return $this;
    }

    public function postalCode(string $field): self
    {
        $v = $this->value($field);
        if ($v !== '' && !preg_match('/^\d{3}-?\d{4}$/', $v)) {
            $this->add($field, '郵便番号は 123-4567 の形式で入力してください。');
        }
        return $this;
    }

    public function tel(string $field, string $label = '電話番号'): self
    {
        $v = $this->value($field);
        if ($v !== '' && !preg_match('/^[0-9+][0-9-]{8,18}$/', $v)) {
            $this->add($field, "{$label}は数字とハイフンで入力してください (例: 03-0000-0000)。");
        }
        return $this;
    }

    public function date(string $field, string $label, bool $required = true): self
    {
        $v = $this->value($field);
        if ($v === '') {
            if ($required) {
                $this->add($field, "{$label}を入力してください。");
            }
            return $this;
        }
        if (!self::isValidDate($v)) {
            $this->add($field, "{$label}は正しい日付で入力してください。");
        }
        return $this;
    }

    public function in(string $field, array $allowed, string $label): self
    {
        if (!in_array($this->value($field), array_map('strval', $allowed), true)) {
            $this->add($field, "{$label}の選択が正しくありません。");
        }
        return $this;
    }

    /** 整数 (min〜max) */
    public function integer(string $field, int $min, int $max, string $label): self
    {
        $v = $this->value($field);
        if (!preg_match('/^-?\d+$/', $v) || (int) $v < $min || (int) $v > $max) {
            $this->add($field, "{$label}は{$min}〜{$max}の整数で入力してください。");
        }
        return $this;
    }

    public function regex(string $field, string $pattern, string $message): self
    {
        $v = $this->value($field);
        if ($v !== '' && !preg_match($pattern, $v)) {
            $this->add($field, $message);
        }
        return $this;
    }

    public function add(string $field, string $message): void
    {
        $this->errors[$field] ??= $message;
    }

    public function fails(): bool
    {
        return $this->errors !== [];
    }

    /** @return array<string,string> */
    public function errors(): array
    {
        return $this->errors;
    }

    public static function isValidDate(string $v): bool
    {
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $v, $m)) {
            return false;
        }
        return checkdate((int) $m[2], (int) $m[3], (int) $m[1]) && (int) $m[1] >= 2000 && (int) $m[1] <= 2099;
    }
}
