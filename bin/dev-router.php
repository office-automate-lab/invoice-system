<?php

declare(strict_types=1);

/**
 * Docker を使わずに PHP の組み込みサーバーで動かすときのルーター (開発・確認用)。
 *   php -S 127.0.0.1:8080 -t public bin/dev-router.php
 * 実在する CSS/JS などはそのまま返し、それ以外は public/index.php に渡す。
 */
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$file = realpath(__DIR__ . '/../public' . $path);
$public = realpath(__DIR__ . '/../public');
if ($path !== '/' && $file !== false && is_file($file) && str_starts_with($file, $public) && !str_ends_with($file, '.php')) {
    return false;
}
require __DIR__ . '/../public/index.php';
