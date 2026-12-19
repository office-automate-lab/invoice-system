<?php

declare(strict_types=1);

// CLI スクリプト共通の準備
if (PHP_SAPI !== 'cli') {
    exit(1);
}
require dirname(__DIR__) . '/vendor/autoload.php';
date_default_timezone_set(App\Core\Config::get('APP_TIMEZONE', 'Asia/Tokyo') ?? 'Asia/Tokyo');
mb_internal_encoding('UTF-8');
