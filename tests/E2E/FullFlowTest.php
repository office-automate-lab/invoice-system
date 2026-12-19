<?php

declare(strict_types=1);

namespace Tests\E2E;

use App\Core\Config;
use App\Core\Database;
use App\Support\DemoSeeder;
use PHPUnit\Framework\TestCase;

/**
 * 起動中のサーバーに HTTP でアクセスし、画面と同じ操作を通しで行う (composer test:e2e)。
 *   取引先登録 → 見積書発行 → 請求書へ変換・発行 → 入金登録 → 領収書発行 → PDF 取得
 * あわせて CSRF・XSS・他事業者の書類へのアクセス・異常値入力・不正ファイルを確認する。
 * 注意: デモ用 DB (DB_NAME) にデータを追加する。
 */
final class FullFlowTest extends TestCase
{
    private string $base;
    private string $cookieJar;

    protected function setUp(): void
    {
        $this->base = rtrim(Config::get('APP_URL', 'http://localhost') ?? 'http://localhost', '/');
        $this->cookieJar = tempnam(sys_get_temp_dir(), 'e2e');
        $probe = @file_get_contents($this->base . '/login');
        if ($probe === false) {
            self::markTestSkipped("サーバー {$this->base} に接続できません");
        }
    }

    protected function tearDown(): void
    {
        @unlink($this->cookieJar);
    }

    /** @return array{status:int, headers:string, body:string, location:?string} */
    private function request(string $method, string $path, array $fields = [], bool $multipart = false): array
    {
        $ch = curl_init($this->base . $path);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_COOKIEJAR => $this->cookieJar,
            CURLOPT_COOKIEFILE => $this->cookieJar,
            CURLOPT_CUSTOMREQUEST => $method,
        ]);
        if ($method === 'POST') {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $multipart ? $fields : http_build_query($fields));
        }
        $raw = (string) curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $headerSize = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        curl_close($ch);
        $headers = substr($raw, 0, $headerSize);
        preg_match('/^Location:\s*(\S+)/mi', $headers, $m);
        return ['status' => $status, 'headers' => $headers, 'body' => substr($raw, $headerSize), 'location' => $m[1] ?? null];
    }

    private function token(string $path): string
    {
        $res = $this->request('GET', $path);
        self::assertSame(200, $res['status'], "GET {$path}");
        self::assertMatchesRegularExpression('/name="_token" value="([0-9a-f]{64})"/', $res['body']);
        preg_match('/name="_token" value="([0-9a-f]{64})"/', $res['body'], $m);
        return $m[1];
    }

    private function idFrom(?string $location, string $pattern): int
    {
        self::assertNotNull($location);
        self::assertMatchesRegularExpression($pattern, $location);
        preg_match($pattern, $location, $m);
        return (int) $m[1];
    }

    /** @return array<string,string> */
    private static function lines(): array
    {
        return [
            'lines[0][description]' => '会議用お弁当', 'lines[0][quantity]' => '35', 'lines[0][unit]' => '個',
            'lines[0][unit_price]' => '980', 'lines[0][tax_rate]' => '8', 'lines[0][item_id]' => '',
            'lines[1][description]' => 'イベント運営費', 'lines[1][quantity]' => '1', 'lines[1][unit]' => '式',
            'lines[1][unit_price]' => '120,000', 'lines[1][tax_rate]' => '10', 'lines[1][item_id]' => '',
        ];
    }

    public function testFullBusinessFlowThroughHttp(): void
    {
        // ログイン前は保護されたページに入れない
        self::assertSame('/login', $this->request('GET', '/')['location']);

        // ログイン (誤ったパスワード → 422、正しいパスワード → ダッシュボード)
        $token = $this->token('/login');
        $bad = $this->request('POST', '/login', ['_token' => $token, 'email' => DemoSeeder::ADMIN_EMAIL, 'password' => 'wrong-password-1']);
        self::assertSame(422, $bad['status']);
        self::assertStringContainsString('メールアドレスまたはパスワードが正しくありません', $bad['body']);
        $login = $this->request('POST', '/login', ['_token' => $token, 'email' => DemoSeeder::ADMIN_EMAIL, 'password' => DemoSeeder::PASSWORD]);
        self::assertSame('/', $login['location'], 'ログイン成功');
        $dashboard = $this->request('GET', '/');
        self::assertSame(200, $dashboard['status']);
        self::assertStringContainsString('今月の請求金額', $dashboard['body']);

        // CSRF トークンのない POST は拒否 (419)
        self::assertSame(419, $this->request('POST', '/clients', ['name' => 'CSRF'])['status']);

        // 1. 架空の取引先を登録 (名前に HTML を含めて XSS 対策を確認)
        $token = $this->token('/clients/new');
        $res = $this->request('POST', '/clients', [
            '_token' => $token, 'name' => 'E2E架空商店<script>alert(1)</script>', 'name_kana' => 'いーつーいー',
            'honorific' => '御中', 'postal_code' => '０００１２３４', 'address1' => '東京都架空区1-2-3', 'tel' => '03-0000-9999',
            'email' => 'E2E@Example.com',
        ]);
        $clientId = $this->idFrom($res['location'], '#^/clients/(\d+)$#');
        $page = $this->request('GET', "/clients/{$clientId}")['body'];
        self::assertStringContainsString('E2E架空商店&lt;script&gt;alert(1)&lt;/script&gt;', $page, 'HTML はエスケープして表示');
        self::assertStringNotContainsString('<script>alert(1)</script>', $page);
        self::assertStringContainsString('000-1234', $page, '全角の郵便番号を整形');
        self::assertStringContainsString('イーツーイー', $page, 'フリガナはカタカナに統一');

        // 異常値: 数量が文字・単価の小数 3 桁 → 422 とエラー表示、保存されない
        $token = $this->token('/documents/new?type=quote');
        $invalid = $this->request('POST', '/documents', ['_token' => $token, 'doc_type' => 'quote', 'client_id' => (string) $clientId,
            'issue_date' => date('Y-m-d'), 'price_mode' => 'exclusive', 'rounding_mode' => 'floor', 'action' => 'draft',
            'lines[0][description]' => '不正', 'lines[0][quantity]' => 'abc', 'lines[0][unit_price]' => '1.234', 'lines[0][tax_rate]' => '10']);
        self::assertSame(422, $invalid['status']);
        self::assertStringContainsString('1行目: 数量は数値', $invalid['body']);
        self::assertStringContainsString('1行目: 単価は数値', $invalid['body']);

        // 2. 見積書を作成して発行
        $res = $this->request('POST', '/documents', ['_token' => $token, 'doc_type' => 'quote', 'client_id' => (string) $clientId,
            'title' => 'E2E イベント一式', 'issue_date' => date('Y-m-d'), 'valid_until' => date('Y-m-d', strtotime('+30 days')),
            'price_mode' => 'exclusive', 'rounding_mode' => 'floor', 'notes' => '', 'action' => 'issue'] + self::lines());
        $quoteId = $this->idFrom($res['location'], '#^/documents/(\d+)$#');
        $quotePage = $this->request('GET', "/documents/{$quoteId}")['body'];
        self::assertMatchesRegularExpression('/Q-\d{4}-\d{4}/', $quotePage);
        self::assertStringContainsString('¥169,044', $quotePage, '34,300 + 2,744 + 120,000 + 12,000 = 169,044');

        // 3. 請求書へ変換 → 下書きの編集画面 → 発行
        $res = $this->request('POST', "/documents/{$quoteId}/convert", ['_token' => $token, 'to' => 'invoice']);
        $invoiceId = $this->idFrom($res['location'], '#^/documents/(\d+)/edit$#');
        $edit = $this->request('GET', "/documents/{$invoiceId}/edit")['body'];
        self::assertStringContainsString('会議用お弁当', $edit);
        preg_match('/name="due_date" value="([\d-]+)"/', $edit, $due);
        $res = $this->request('POST', "/documents/{$invoiceId}", ['_token' => $token, 'doc_type' => 'invoice', 'client_id' => (string) $clientId,
            'title' => 'E2E イベント一式', 'issue_date' => date('Y-m-d'), 'due_date' => $due[1], 'price_mode' => 'exclusive',
            'rounding_mode' => 'floor', 'notes' => '', 'action' => 'issue'] + self::lines());
        self::assertSame("/documents/{$invoiceId}", $res['location']);
        $invoicePage = $this->request('GET', "/documents/{$invoiceId}")['body'];
        self::assertMatchesRegularExpression('/INV-\d{4}-\d{4}/', $invoicePage);
        self::assertStringContainsString('未入金', $invoicePage);

        // 発行済みの書類は編集できない
        $editIssued = $this->request('GET', "/documents/{$invoiceId}/edit");
        self::assertSame("/documents/{$invoiceId}", $editIssued['location']);

        // 4. 入金登録 (未来日・過大な金額は拒否 → 正しい入金)
        $this->request('POST', "/documents/{$invoiceId}/payments", ['_token' => $token, 'paid_on' => date('Y-m-d', strtotime('+1 day')), 'amount' => '1000', 'method' => 'bank']);
        self::assertStringContainsString('未来の日付は指定できません', $this->request('GET', "/documents/{$invoiceId}")['body']);
        $this->request('POST', "/documents/{$invoiceId}/payments", ['_token' => $token, 'paid_on' => date('Y-m-d'), 'amount' => '999999', 'method' => 'bank']);
        self::assertStringContainsString('入金額が未入金額', $this->request('GET', "/documents/{$invoiceId}")['body']);
        $this->request('POST', "/documents/{$invoiceId}/payments", ['_token' => $token, 'paid_on' => date('Y-m-d'), 'amount' => '169,044', 'method' => 'bank']);
        $paidPage = $this->request('GET', "/documents/{$invoiceId}")['body'];
        self::assertStringContainsString('169,044 円の入金を登録しました', $paidPage);
        self::assertStringContainsString('入金済み', $paidPage);

        // 5. 領収書を作成して発行
        $res = $this->request('POST', "/documents/{$invoiceId}/convert", ['_token' => $token, 'to' => 'receipt']);
        $receiptId = $this->idFrom($res['location'], '#^/documents/(\d+)/edit$#');
        $res = $this->request('POST', "/documents/{$receiptId}/issue", ['_token' => $token]);
        self::assertSame("/documents/{$receiptId}", $res['location']);
        self::assertMatchesRegularExpression('/R-\d{4}-\d{4}/', $this->request('GET', "/documents/{$receiptId}")['body']);

        // 6. PDF (A4・日本語ファイル名)
        foreach ([$quoteId, $invoiceId, $receiptId] as $id) {
            $pdf = $this->request('GET', "/documents/{$id}/pdf?download=1");
            self::assertSame(200, $pdf['status']);
            self::assertStringStartsWith('%PDF-', $pdf['body']);
            self::assertMatchesRegularExpression('#Content-Type:\s*application/pdf#i', $pdf['headers']);
            self::assertMatchesRegularExpression("#Content-Disposition:\s*attachment;.*filename\*=UTF-8''#i", $pdf['headers']);
        }

        // 7. CSV 出力 (BOM 付き、HTML は数式化・実行されない)
        $csv = $this->request('GET', "/documents/export?client_id={$clientId}");
        self::assertStringStartsWith("\xEF\xBB\xBF", $csv['body']);
        self::assertSame(4, substr_count($csv['body'], "\r\n"), '見出し + 見積書・請求書・領収書');

        // 8. 他事業者の書類は 404、管理者以外の画面ガード
        $st = Database::connection()->prepare("SELECT id FROM documents WHERE title = '別事業者の請求書' LIMIT 1");
        $st->execute();
        $otherId = (int) $st->fetchColumn();
        self::assertGreaterThan(0, $otherId);
        self::assertSame(404, $this->request('GET', "/documents/{$otherId}")['status']);
        self::assertSame(404, $this->request('GET', "/documents/{$otherId}/pdf")['status']);
        self::assertSame(404, $this->request('POST', "/documents/{$otherId}/cancel", ['_token' => $token])['status']);

        // 9. 不正なファイルのアップロードは拒否
        $fake = tempnam(sys_get_temp_dir(), 'up');
        file_put_contents($fake, "<?php echo 'not an image';");
        $this->request('POST', '/settings/company/image', ['_token' => $token, 'kind' => 'logo',
            'image' => new \CURLFile($fake, 'image/png', 'logo.png')], true);
        @unlink($fake);
        self::assertStringContainsString('PNG または JPEG の画像を選択してください', $this->request('GET', '/settings/company')['body']);

        // 10. セキュリティヘッダー
        $headers = $this->request('GET', '/')['headers'];
        self::assertMatchesRegularExpression("/Content-Security-Policy:.*script-src 'self'/i", $headers);
        self::assertMatchesRegularExpression('/X-Content-Type-Options:\s*nosniff/i', $headers);

        // 11. ログアウト後は入れない
        $this->request('POST', '/logout', ['_token' => $token]);
        self::assertSame('/login', $this->request('GET', "/documents/{$invoiceId}")['location']);
    }

    public function testMemberCannotOpenAdminSettings(): void
    {
        $token = $this->token('/login');
        $this->request('POST', '/login', ['_token' => $token, 'email' => DemoSeeder::MEMBER_EMAIL, 'password' => DemoSeeder::PASSWORD]);
        self::assertSame(403, $this->request('GET', '/settings/company')['status']);
        self::assertSame(403, $this->request('GET', '/settings/users')['status']);
        self::assertSame(200, $this->request('GET', '/documents')['status']);
    }
}
