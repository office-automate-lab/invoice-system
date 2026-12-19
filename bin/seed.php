<?php

declare(strict_types=1);

/**
 * デモ用の架空データを投入する。
 *   php bin/seed.php             … DB が空のときだけ投入 (データがあれば何もしない)
 *   php bin/seed.php --if-empty  … 同上 (コンテナ起動時に使用)
 *   php bin/seed.php --fresh     … すべてのテーブルを削除して作り直してから投入 (デモ環境のリセット)
 */
require __DIR__ . '/bootstrap.php';

use App\Core\Database;
use App\Support\DemoSeeder;

$pdo = Database::connection();
Database::migrate($pdo);

if (in_array('--fresh', $argv, true)) {
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
    foreach (['payments', 'document_tax_summaries', 'document_lines', 'document_sequences', 'documents', 'items', 'clients',
              'company_profiles', 'users', 'organizations'] as $table) {
        $pdo->exec("DROP TABLE IF EXISTS {$table}");
    }
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
    Database::migrate($pdo);
    echo "[seed] すべてのテーブルを作り直しました\n";
}

$seeder = new DemoSeeder($pdo, date('Y-m-d'));
if (!$seeder->isEmpty()) {
    echo "[seed] データが既にあるため、サンプルデータは投入しません (作り直す場合は --fresh)\n";
    exit(0);
}
$result = $seeder->run();
echo '[seed] サンプルデータを投入しました: ' . json_encode($result, JSON_UNESCAPED_UNICODE) . "\n";
echo '[seed] ログイン: ' . DemoSeeder::ADMIN_EMAIL . ' / ' . DemoSeeder::PASSWORD . " (管理者)\n";
