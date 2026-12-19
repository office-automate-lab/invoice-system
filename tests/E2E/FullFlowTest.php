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

        // 正しい画像は Web サーバーの権限で保存できる (Docker でフォルダーの所有者がずれていないか)。最後にデモのロゴに戻す
        $pdo = Database::connection();
        $orgSt = $pdo->prepare('SELECT organization_id FROM users WHERE email = ?');
        $orgSt->execute([DemoSeeder::ADMIN_EMAIL]);
        $orgId = (int) $orgSt->fetchColumn();
        $logoSt = $pdo->prepare('SELECT logo_path FROM company_profiles WHERE organization_id = ?');
        $logoSt->execute([$orgId]);
        $demoLogo = $logoSt->fetchColumn();
        $png = tempnam(sys_get_temp_dir(), 'up');
        $img = imagecreatetruecolor(120, 40);
        imagefill($img, 0, 0, imagecolorallocate($img, 30, 60, 120));
        imagepng($img, $png);
        imagedestroy($img);
        $this->request('POST', '/settings/company/image', ['_token' => $token, 'kind' => 'logo',
            'image' => new \CURLFile($png, 'image/png', 'logo.png')], true);
        @unlink($png);
        self::assertStringContainsString('ロゴ画像を登録しました', $this->request('GET', '/settings/company')['body']);
        $logo = $this->request('GET', '/company-image/logo');
        self::assertSame(200, $logo['status']);
        self::assertStringStartsWith("\x89PNG", $logo['body']);
        $pdo->prepare('UPDATE company_profiles SET logo_path = ? WHERE organization_id = ?')->execute([$demoLogo === false ? null : $demoLogo, $orgId]);

        // 10. セキュリティヘッダー
        $headers = $this->request('GET', '/')['headers'];
        self::assertMatchesRegularExpression("/Content-Security-Policy:.*script-src 'self'/i", $headers);
        self::assertMatchesRegularExpression('/X-Content-Type-Options:\s*nosniff/i', $headers);
        self::assertStringNotContainsStringIgnoringCase('X-Powered-By', $headers, 'PHP のバージョンを出さない');

        // 11. ログアウト後は入れない
        $this->request('POST', '/logout', ['_token' => $token]);
        self::assertSame('/login', $this->request('GET', "/documents/{$invoiceId}")['location']);
    }

    private function login(string $email, string $password): array
    {
        $token = $this->token('/login');
        return $this->request('POST', '/login', ['_token' => $token, 'email' => $email, 'password' => $password]);
    }

    public function testManagementScreensAndAccountSecurity(): void
    {
        // セッション Cookie は HttpOnly・SameSite=Lax。ログインでセッション ID が変わる (セッション固定攻撃の対策)
        $sessionId = function (): string {
            preg_match('/\tINVSESSID\t(\S+)/', (string) file_get_contents($this->cookieJar), $m);
            return $m[1] ?? '';
        };
        $token = $this->token('/login');
        $before = $sessionId();
        self::assertNotSame('', $before);
        $login = $this->request('POST', '/login', ['_token' => $token, 'email' => DemoSeeder::ADMIN_EMAIL, 'password' => DemoSeeder::PASSWORD]);
        self::assertSame('/', $login['location']);
        self::assertNotSame($before, $sessionId(), 'ログイン後は別のセッション ID');
        self::assertMatchesRegularExpression('/^Set-Cookie:[^\r\n]*HttpOnly/mi', $login['headers']);
        self::assertMatchesRegularExpression('/^Set-Cookie:[^\r\n]*SameSite=Lax/mi', $login['headers']);
        $token = $this->token('/items/new');
        $suffix = bin2hex(random_bytes(3));

        // 商品: 登録 → 一覧に表示 → 不正な単価は 422 → 削除
        $res = $this->request('POST', '/items', ['_token' => $token, 'code' => "E2E-{$suffix}", 'name' => "E2E商品{$suffix}",
            'unit' => '個', 'unit_price' => '１,２００', 'tax_rate' => '8', 'is_active' => '1']);
        self::assertSame('/items', $res['location']);
        $list = $this->request('GET', '/items')['body'];
        self::assertStringContainsString("E2E商品{$suffix}", $list);
        self::assertStringContainsString('1,200', $list, '全角・カンマ付きの単価を数値として保存');
        self::assertSame(422, $this->request('POST', '/items', ['_token' => $token, 'name' => 'x', 'unit_price' => '1.234', 'tax_rate' => '10'])['status']);
        self::assertSame(422, $this->request('POST', '/items', ['_token' => $token, 'name' => 'x', 'unit_price' => '100', 'tax_rate' => '5'])['status']);
        preg_match('#E2E商品' . $suffix . '.*?/items/(\d+)/edit#s', $list, $m);
        $itemId = (int) ($m[1] ?? 0);
        self::assertGreaterThan(0, $itemId, '登録した商品の ID');
        self::assertSame('/items', $this->request('POST', "/items/{$itemId}/delete", ['_token' => $token])['location']);
        $after = $this->request('GET', '/items')['body'];
        self::assertStringContainsString("「E2E商品{$suffix}」を削除しました", $after);
        self::assertStringNotContainsString("/items/{$itemId}/edit", $after);

        // 取引先: 書類作成画面からの登録は作成画面へ戻る。許可していない戻り先は無視する
        $back = $this->request('POST', '/clients', ['_token' => $token, 'name' => "E2E戻り先{$suffix}", 'honorific' => '御中',
            'return_to' => '/documents/new?type=invoice']);
        self::assertMatchesRegularExpression('#^/documents/new\?type=invoice&client_id=\d+$#', (string) $back['location']);
        $evil = $this->request('POST', '/clients', ['_token' => $token, 'name' => "E2E外部{$suffix}", 'honorific' => '御中',
            'return_to' => 'https://evil.example/']);
        $evilId = $this->idFrom($evil['location'], '#^/clients/(\d+)$#');

        // 取引先: 書類のない取引先は削除できる。書類がある取引先は削除できない
        self::assertSame('/clients', $this->request('POST', "/clients/{$evilId}/delete", ['_token' => $token])['location']);
        self::assertSame(404, $this->request('GET', "/clients/{$evilId}")['status']);
        $st = Database::connection()->prepare("SELECT client_id FROM documents WHERE status = 'issued' AND title = '社内イベント ケータリング一式' LIMIT 1");
        $st->execute();
        $usedClient = (int) $st->fetchColumn();
        self::assertSame("/clients/{$usedClient}", $this->request('POST', "/clients/{$usedClient}/delete", ['_token' => $token])['location']);
        self::assertStringContainsString('書類がある取引先は削除できません', $this->request('GET', "/clients/{$usedClient}")['body']);

        // 保存前の PDF プレビュー
        $preview = $this->request('POST', '/documents/preview', ['_token' => $token, 'doc_type' => 'invoice', 'client_id' => (string) $usedClient,
            'issue_date' => date('Y-m-d'), 'due_date' => date('Y-m-d', strtotime('+30 days')), 'price_mode' => 'exclusive',
            'rounding_mode' => 'floor'] + self::lines());
        self::assertSame(200, $preview['status']);
        self::assertStringStartsWith('%PDF-', $preview['body']);

        // ユーザー追加 (弱いパスワードは拒否) → そのユーザーでパスワード変更
        $email = "e2e-{$suffix}@example.com";
        $token = $this->token('/settings/users');
        self::assertSame(422, $this->request('POST', '/settings/users', ['_token' => $token, 'name' => 'E2E', 'email' => $email, 'role' => 'member', 'password' => 'short'])['status']);
        self::assertSame('/settings/users', $this->request('POST', '/settings/users', ['_token' => $token, 'name' => 'E2E 利用者', 'email' => $email, 'role' => 'member', 'password' => 'first-pass-123'])['location']);
        $adminJar = $this->cookieJar;
        $this->cookieJar = tempnam(sys_get_temp_dir(), 'e2e');
        self::assertSame('/', $this->login($email, 'first-pass-123')['location']);
        $token = $this->token('/account/password');
        self::assertSame(422, $this->request('POST', '/account/password', ['_token' => $token, 'current_password' => 'wrong-pass-123',
            'new_password' => 'second-pass-456', 'new_password_confirmation' => 'second-pass-456'])['status']);
        self::assertSame('/', $this->request('POST', '/account/password', ['_token' => $token, 'current_password' => 'first-pass-123',
            'new_password' => 'second-pass-456', 'new_password_confirmation' => 'second-pass-456'])['location']);
        $this->request('POST', '/logout', ['_token' => $token]);

        // 5 回続けて失敗するとロック → 正しいパスワードでも入れない → 管理者が解除 → 入れる
        for ($i = 0; $i < 5; $i++) {
            self::assertSame(422, $this->login($email, 'wrong-pass-999')['status']);
        }
        $locked = $this->login($email, 'second-pass-456');
        self::assertSame(422, $locked['status']);
        self::assertStringContainsString('一時的にロックしています', $locked['body']);
        @unlink($this->cookieJar);
        $this->cookieJar = $adminJar;
        $st = Database::connection()->prepare('SELECT id FROM users WHERE email = ?');
        $st->execute([$email]);
        $userId = (int) $st->fetchColumn();
        $token = $this->token('/settings/users');
        self::assertSame('/settings/users', $this->request('POST', "/settings/users/{$userId}/unlock", ['_token' => $token])['location']);
        $this->cookieJar = tempnam(sys_get_temp_dir(), 'e2e');
        self::assertSame('/', $this->login($email, 'second-pass-456')['location'], 'ロック解除後は新しいパスワードで入れる');
        @unlink($this->cookieJar);
        $this->cookieJar = $adminJar;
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
