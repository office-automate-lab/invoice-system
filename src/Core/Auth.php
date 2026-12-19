<?php

declare(strict_types=1);

namespace App\Core;

/**
 * ログイン中のユーザー情報。セッションには user_id だけを持ち、
 * 毎リクエスト DB から読み直す (権限変更・削除を即時反映するため)。
 */
final class Auth
{
    /** @var array<string,mixed>|null */
    private static ?array $user = null;

    /** @param array<string,mixed>|null $user */
    public static function setUser(?array $user): void
    {
        self::$user = $user;
    }

    /** @return array<string,mixed>|null */
    public static function user(): ?array
    {
        return self::$user;
    }

    public static function check(): bool
    {
        return self::$user !== null;
    }

    public static function id(): int
    {
        return (int) (self::$user['id'] ?? 0);
    }

    /** データの分離単位。すべての SQL はこの値で絞り込む。 */
    public static function orgId(): int
    {
        $id = (int) (self::$user['organization_id'] ?? 0);
        if ($id <= 0) {
            throw new HttpException(403);
        }
        return $id;
    }

    public static function isAdmin(): bool
    {
        return (self::$user['role'] ?? '') === 'admin';
    }

    public static function login(int $userId): void
    {
        Session::regenerate();
        Csrf::rotate();
        $_SESSION['user_id'] = $userId;
        $_SESSION['login_at'] = time();
    }

    public static function logout(): void
    {
        self::$user = null;
        Session::destroy();
    }

    public static function sessionUserId(): ?int
    {
        $id = $_SESSION['user_id'] ?? null;
        return is_int($id) ? $id : null;
    }
}
