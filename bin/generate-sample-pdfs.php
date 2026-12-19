<?php

declare(strict_types=1);

/**
 * サンプル PDF 一式を samples/pdf/ に書き出す (seed 投入後に実行)。
 *   php bin/generate-sample-pdfs.php
 */
require __DIR__ . '/bootstrap.php';

use App\Core\Config;
use App\Core\Database;
use App\Pdf\DocumentPdf;
use App\Support\DemoSeeder;

$pdo = Database::connection();
$st = $pdo->prepare('SELECT organization_id FROM users WHERE email = :email');
$st->execute(['email' => DemoSeeder::ADMIN_EMAIL]);
$orgId = (int) $st->fetchColumn();
if ($orgId === 0) {
    fwrite(STDERR, "デモデータがありません。先に php bin/seed.php を実行してください。\n");
    exit(1);
}

$find = static function (string $type, string $title, string $status = 'issued') use ($pdo, $orgId): int {
    $st = $pdo->prepare('SELECT id FROM documents WHERE organization_id = :org AND doc_type = :type AND title LIKE :title AND status = :status ORDER BY id DESC LIMIT 1');
    $st->execute(['org' => $orgId, 'type' => $type, 'title' => $title . '%', 'status' => $status]);
    return (int) $st->fetchColumn();
};

$targets = [
    '01_見積書.pdf' => $find('quote', '社内イベント ケータリング一式'),
    '02_請求書_10%と8%の混在.pdf' => $find('invoice', '社内イベント ケータリング一式'),
    '03_納品書.pdf' => $find('delivery', '社内イベント ケータリング一式'),
    '04_領収書.pdf' => $find('receipt', '社内イベント ケータリング一式'),
    '05_請求書_明細75行_改ページ.pdf' => $find('invoice', '部品加工費'),
    '06_請求書_税込単価_四捨五入.pdf' => $find('invoice', 'デザイン講座'),
    '07_請求書_下書き透かし.pdf' => $find('invoice', '業務システム開発 (下書き)', 'draft'),
    '08_請求書_取消透かし.pdf' => $find('invoice', '誤って発行した請求書', 'canceled'),
];

$dir = Config::rootPath('samples/pdf');
if (!is_dir($dir)) {
    mkdir($dir, 0775, true);
}
$renderer = new DocumentPdf($pdo);
foreach ($targets as $file => $id) {
    if ($id === 0) {
        fwrite(STDERR, "[skip] {$file}: 対象の書類が見つかりません\n");
        continue;
    }
    [$result, $doc] = $renderer->render($orgId, $id);
    file_put_contents($dir . '/' . $file, $result->content);
    printf("[pdf] %-36s %s  %d ページ  %s KB  日本語フォント埋め込み: %s\n",
        $file, $doc['doc_number'] ?? '(下書き)', $result->pageCount, number_format(strlen($result->content) / 1024, 1),
        $result->embeddedJapaneseFont ? 'BIZ UDPゴシック' : '同梱フォント (Sun-ExtA)');
}
