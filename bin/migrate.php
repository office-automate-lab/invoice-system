<?php

declare(strict_types=1);

/**
 * データベース定義 (database/schema.sql) を適用する。何度実行しても既存データは消えない。
 *   php bin/migrate.php            … 本番用 DB
 *   php bin/migrate.php --test     … テスト用 DB
 */
require __DIR__ . '/bootstrap.php';

use App\Core\Config;
use App\Core\Database;

$dbName = in_array('--test', $argv, true) ? Config::get('DB_TEST_NAME', 'invoice_test') : Config::get('DB_NAME', 'invoice');

// DB コンテナの起動直後は接続できないことがあるので、少し待つ
$pdo = null;
for ($i = 1; $i <= 30; $i++) {
    try {
        $pdo = Database::connect($dbName);
        break;
    } catch (PDOException $e) {
        if ($i === 30) {
            fwrite(STDERR, "[migrate] DB に接続できません: {$e->getMessage()}\n");
            exit(1);
        }
        sleep(2);
    }
}
Database::migrate($pdo);
echo "[migrate] {$dbName}: schema OK\n";
