<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Repository\DocumentRepository;
use App\Repository\UserRepository;
use App\Support\DemoSeeder;

final class AuthAndSeedTest extends DatabaseTestCase
{
    public function testPasswordIsHashedAndLockoutAfterFiveFailures(): void
    {
        $t = $this->createTenant('事業者A');
        $users = new UserRepository($this->pdo);
        $row = $this->pdo->query('SELECT * FROM users WHERE id = ' . $t['user'])->fetch();
        self::assertStringNotContainsString('test-pass-123', $row['password_hash']);
        self::assertTrue(password_verify('test-pass-123', $row['password_hash']));
        self::assertStringStartsWith('$2y$', $row['password_hash'], 'bcrypt');

        for ($i = 1; $i <= 4; $i++) {
            $users->recordFailure($t['user']);
        }
        self::assertNull($users->findByEmail($row['email'])['locked_until'], '4 回まではロックしない');
        $users->recordFailure($t['user']);
        $locked = $users->findByEmail($row['email']);
        self::assertSame(5, (int) $locked['failed_login_count']);
        self::assertNotNull($locked['locked_until'], '5 回目でロック');
        self::assertGreaterThan(date('Y-m-d H:i:s', time() + 14 * 60), $locked['locked_until']);

        $users->recordSuccess($t['user'], null);
        self::assertNull($users->findByEmail($row['email'])['locked_until']);
    }

    public function testDemoSeederCreatesConsistentData(): void
    {
        $today = date('Y-m-d');
        $seeder = new DemoSeeder($this->pdo, $today);
        self::assertTrue($seeder->isEmpty());
        $seeder->run();
        self::assertFalse($seeder->isEmpty());

        // 入金合計と paid_amount が一致し、残額を超える入金がない
        $mismatch = $this->pdo->query(
            'SELECT COUNT(*) FROM documents d LEFT JOIN (SELECT document_id, SUM(amount) s FROM payments GROUP BY document_id) p
             ON p.document_id = d.id WHERE COALESCE(p.s, 0) <> d.paid_amount OR d.paid_amount > d.total'
        )->fetchColumn();
        self::assertSame(0, (int) $mismatch);

        // 発行済み書類はすべて番号付き、下書きは番号なし
        self::assertSame(0, (int) $this->pdo->query("SELECT COUNT(*) FROM documents WHERE status <> 'draft' AND doc_number IS NULL")->fetchColumn());
        self::assertSame(0, (int) $this->pdo->query("SELECT COUNT(*) FROM documents WHERE status = 'draft' AND doc_number IS NOT NULL")->fetchColumn());

        // 明細 75 行の書類がある
        $docs = new DocumentRepository($this->pdo);
        $org = (int) $this->pdo->query("SELECT organization_id FROM users WHERE email = 'admin@example.com'")->fetchColumn();
        self::assertCount(75, $docs->lines($seeder->showcase['long_invoice']));

        // デモ事業者からは別事業者の書類が見えない
        self::assertNull($docs->find($org, $seeder->showcase['other_org_invoice']));
        self::assertNotEmpty($docs->search($org, ['payment' => 'overdue'], $today), '期限超過の請求書がある');
    }
}
