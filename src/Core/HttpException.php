<?php

declare(strict_types=1);

namespace App\Core;

/** 404 / 403 / 419 などを表す例外。フロントコントローラーがエラーページに変換する。 */
final class HttpException extends \RuntimeException
{
    public function __construct(public readonly int $status, string $message = '')
    {
        parent::__construct($message !== '' ? $message : self::defaultMessage($status), $status);
    }

    public static function notFound(): self
    {
        return new self(404);
    }

    public static function forbidden(): self
    {
        return new self(403);
    }

    private static function defaultMessage(int $status): string
    {
        return match ($status) {
            403 => 'この操作を行う権限がありません。',
            404 => 'ページまたはデータが見つかりません。',
            405 => '許可されていない操作です。',
            419 => '画面の有効期限が切れました。もう一度操作してください。',
            default => 'エラーが発生しました。',
        };
    }
}
