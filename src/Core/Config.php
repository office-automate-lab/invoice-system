<?php

declare(strict_types=1);

namespace App\Core;

/**
 * 設定値は環境変数から読む (DB 接続情報をコードに書かないため)。
 * Docker では docker-compose.yml の env_file (.env) から渡される。
 * Docker を使わない場合は、プロジェクト直下の .env を簡易的に読み込む。
 */
final class Config
{
    private static bool $loaded = false;

    public static function get(string $key, ?string $default = null): ?string
    {
        self::loadDotEnv();
        $value = getenv($key);
        if ($value === false || $value === '') {
            return $default;
        }
        return $value;
    }

    public static function bool(string $key, bool $default = false): bool
    {
        $v = self::get($key);
        return $v === null ? $default : in_array(strtolower($v), ['1', 'true', 'on', 'yes'], true);
    }

    public static function rootPath(string $path = ''): string
    {
        $root = dirname(__DIR__, 2);
        return $path === '' ? $root : $root . '/' . ltrim($path, '/');
    }

    /** .env を読み込む (既に環境変数がある項目は上書きしない) */
    private static function loadDotEnv(): void
    {
        if (self::$loaded) {
            return;
        }
        self::$loaded = true;
        $file = self::rootPath('.env');
        if (!is_file($file)) {
            return;
        }
        foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) {
                continue;
            }
            [$k, $v] = array_map('trim', explode('=', $line, 2));
            $v = trim($v, "\"'");
            if ($k !== '' && getenv($k) === false) {
                putenv("{$k}={$v}");
            }
        }
    }
}
