<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Config;
use App\Core\Database;
use App\Domain\DocumentInput;
use App\Domain\DocumentType;
use App\Repository\ClientRepository;
use App\Repository\CompanyRepository;
use App\Repository\UserRepository;
use PDO;
use PHPUnit\Framework\TestCase;

/**
 * テスト用データベース (DB_TEST_NAME) を使う結合テストの基底クラス。
 * 各テストの前にテーブルを作り直すので、本番用 DB には触れない。
 */
abstract class DatabaseTestCase extends TestCase
{
    protected PDO $pdo;

    protected function setUp(): void
    {
        $name = Config::get('DB_TEST_NAME', 'invoice_test');
        if ($name === Config::get('DB_NAME')) {
            self::fail('DB_TEST_NAME が DB_NAME と同じです。本番データを消さないため中止します。');
        }
        try {
            $this->pdo = Database::connect($name);
        } catch (\PDOException $e) {
            self::markTestSkipped('テスト用 DB に接続できません: ' . $e->getMessage());
        }
        $this->pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        foreach ($this->pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $table) {
            $this->pdo->exec('DROP TABLE `' . str_replace('`', '', (string) $table) . '`');
        }
        $this->pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
        Database::migrate($this->pdo);
        Database::setConnection($this->pdo);
    }

    protected function tearDown(): void
    {
        Database::setConnection(null);
    }

    /** @return array{org:int,user:int,client:int} */
    protected function createTenant(string $name): array
    {
        $this->pdo->prepare('INSERT INTO organizations (name) VALUES (?)')->execute([$name]);
        $org = (int) $this->pdo->lastInsertId();
        $user = (new UserRepository($this->pdo))->create($org, strtolower(bin2hex(random_bytes(4))) . '@example.com', 'テスト', 'test-pass-123', 'admin');
        (new CompanyRepository($this->pdo))->update($org, [
            'company_name' => $name . ' 株式会社', 'registration_number' => 'T1234567890123', 'address1' => '東京都架空区1-1',
            'bank_name' => 'サンプル銀行', 'payment_terms_days' => 30,
        ]);
        $client = (new ClientRepository($this->pdo))->create($org, [
            'name' => $name . 'の取引先', 'name_kana' => '', 'honorific' => '御中', 'department' => '', 'contact_person' => '',
            'postal_code' => '000-0001', 'address1' => '東京都架空区2-2', 'address2' => '', 'tel' => '', 'email' => '', 'note' => '',
        ]);
        return ['org' => $org, 'user' => $user, 'client' => $client];
    }

    /** @param list<array{string,string,string,string}> $lines 品名・数量・単価・税率 */
    protected function input(DocumentType $type, int $clientId, string $date = '2026-04-01', array $lines = [['作業費', '1', '10000', '10']], array $extra = []): DocumentInput
    {
        $in = DocumentInput::fromPost($type, $extra + [
            'client_id' => (string) $clientId, 'title' => 'テスト', 'issue_date' => $date,
            'due_date' => (new \DateTimeImmutable($date))->modify('+30 days')->format('Y-m-d'),
            'receipt_purpose' => 'お品代として', 'price_mode' => 'exclusive', 'rounding_mode' => 'floor', 'notes' => '',
            'lines' => array_map(static fn ($l) => ['description' => $l[0], 'quantity' => $l[1], 'unit' => '式', 'unit_price' => $l[2], 'tax_rate' => $l[3]], $lines),
        ]);
        self::assertTrue($in->isValid(), json_encode($in->errors, JSON_UNESCAPED_UNICODE));
        return $in;
    }
}
