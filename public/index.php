<?php

declare(strict_types=1);

/**
 * フロントコントローラー。すべてのリクエストはここを通る。
 */
require dirname(__DIR__) . '/vendor/autoload.php';

// セキュリティ関連のヘッダー (インラインスクリプトは CSP で禁止)
header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data: blob:; "
    . "frame-src 'self'; object-src 'self'; frame-ancestors 'self'; base-uri 'self'; form-action 'self'");
header_remove('X-Powered-By'); // PHP のバージョンを知らせない (php.ini の expose_php が On の環境向け)
header('X-Frame-Options: SAMEORIGIN');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header('Permissions-Policy: camera=(), microphone=(), geolocation=()');

(new App\App())->handle(App\Core\Request::fromGlobals())->send();
