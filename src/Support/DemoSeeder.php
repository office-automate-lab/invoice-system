<?php

declare(strict_types=1);

namespace App\Support;

use App\Core\ImageUpload;
use App\Domain\DocumentInput;
use App\Domain\DocumentType;
use App\Pdf\PdfRenderer;
use App\Repository\ClientRepository;
use App\Repository\CompanyRepository;
use App\Repository\ItemRepository;
use App\Repository\UserRepository;
use App\Service\DocumentService;
use PDO;

/**
 * デモ用の架空データを投入する。社名・人名・住所・電話番号・登録番号はすべて架空。
 * - 電話番号は 0000 で始まる未使用番号、メールは example.com / example.jp (予約ドメイン)
 * - 登録番号 T1234567890123 は架空 (法人番号の検査用数字の規則に合わない番号を選んでいる)
 * 乱数シードを固定しているので、同じ日付で実行すれば同じデータになる。
 */
final class DemoSeeder
{
    public const PASSWORD = 'demo-pass-2026';
    public const ADMIN_EMAIL = 'admin@example.com';
    public const MEMBER_EMAIL = 'staff@example.com';
    public const OTHER_ORG_EMAIL = 'other@example.com';

    private DocumentService $service;
    /** @var array<string,int> */
    public array $showcase = [];

    public function __construct(private PDO $pdo, private string $today)
    {
        $this->service = DocumentService::make($pdo);
    }

    public function isEmpty(): bool
    {
        return (int) $this->pdo->query('SELECT COUNT(*) FROM organizations')->fetchColumn() === 0;
    }

    /** @return array<string,int> 作成件数 */
    public function run(): array
    {
        mt_srand(20261219);
        $orgId = $this->createOrganization('デモ事業者');
        $users = new UserRepository($this->pdo);
        $adminId = $users->create($orgId, self::ADMIN_EMAIL, '管理者 デモ', self::PASSWORD, 'admin');
        $users->create($orgId, self::MEMBER_EMAIL, '担当者 デモ', self::PASSWORD, 'member');
        $this->createCompany($orgId);
        $itemIds = $this->createItems($orgId);
        $clientIds = $this->createClients($orgId);
        $count = $this->createDocuments($orgId, $adminId, $clientIds, $itemIds);
        $this->createShowcase($orgId, $adminId, $clientIds);

        // 他事業者 (アクセス権限の確認用)。デモ事業者からは見えない
        $otherOrg = $this->createOrganization('別事業者 (権限テスト用)');
        $otherUser = $users->create($otherOrg, self::OTHER_ORG_EMAIL, '別事業者 ユーザー', self::PASSWORD, 'admin');
        (new CompanyRepository($this->pdo))->update($otherOrg, ['company_name' => 'サンプル別事業者株式会社']);
        $otherClient = (new ClientRepository($this->pdo))->create($otherOrg, $this->client('別事業者の取引先 サンプル', 'ベツジギョウシャ', 9));
        $id = $this->service->createDraft($otherOrg, $otherUser, $this->input(DocumentType::Invoice, $otherClient, '別事業者の請求書', $this->today, [
            ['機密の作業', '1', '式', '100000', '10'],
        ]));
        $this->service->issue($otherOrg, $id);
        $this->showcase['other_org_invoice'] = $id;

        return ['organizations' => 2, 'clients' => count($clientIds) + 1, 'items' => count($itemIds), 'documents' => $count + 1];
    }

    private function createOrganization(string $name): int
    {
        $st = $this->pdo->prepare('INSERT INTO organizations (name) VALUES (:name)');
        $st->execute(['name' => $name]);
        return (int) $this->pdo->lastInsertId();
    }

    private function createCompany(int $orgId): void
    {
        $repo = new CompanyRepository($this->pdo);
        $repo->update($orgId, [
            'company_name' => 'サンプルオフィス株式会社',
            'trade_name' => '',
            'representative' => '代表取締役 見本 一郎',
            'postal_code' => '000-0000',
            'address1' => '東京都架空区見本町1-2-3',
            'address2' => 'サンプルビル 5F',
            'tel' => '03-0000-0000',
            'fax' => '',
            'email' => 'billing@example.com',
            'website' => 'https://www.example.com',
            'registration_number' => 'T1234567890123',
            'show_registration_number' => 1,
            'show_tax_breakdown' => 1,
            'show_reduced_rate_mark' => 1,
            'bank_name' => 'サンプル銀行',
            'bank_branch' => '見本支店',
            'bank_account_type' => '普通',
            'bank_account_number' => '0000000',
            'bank_account_holder' => 'サンプルオフィス（カ',
            'rounding_mode' => 'floor',
            'price_mode' => 'exclusive',
            'payment_terms_days' => 30,
            'quote_valid_days' => 30,
            'default_note' => "お振込手数料は貴社にてご負担くださいますようお願い申し上げます。\n※本書の社名・住所・登録番号はすべて架空のデモデータです。",
        ]);
        foreach (['logo', 'seal'] as $kind) {
            $tmp = $this->makeImage($kind);
            if ($tmp === null) {
                continue;
            }
            $path = ImageUpload::store(['error' => UPLOAD_ERR_OK, 'tmp_name' => $tmp, 'size' => filesize($tmp)], $orgId, $kind, false);
            $repo->setImage($orgId, $kind, $path);
            @unlink($tmp);
        }
    }

    /** デモ用のロゴと印影を GD で描く (外部の画像素材を使わない) */
    private function makeImage(string $kind): ?string
    {
        if (!function_exists('imagecreatetruecolor')) {
            return null;
        }
        $font = (new PdfRenderer())->fontDir();
        $fontFile = $font !== null ? $font . '/' . PdfRenderer::FONT_BOLD : null;
        if ($fontFile !== null && !is_file($fontFile)) {
            $fontFile = $font . '/' . PdfRenderer::FONT_REGULAR;
        }
        if ($kind === 'logo') {
            // 文字幅を測ってから画像の幅を決める (フォントによって文字が切れないように)
            $width = 640;
            if ($fontFile !== null) {
                $box = imagettfbbox(44, 0, $fontFile, 'SAMPLE OFFICE');
                $width = max($width, 135 + ($box[2] - $box[0]) + 20);
            }
            $im = imagecreatetruecolor($width, 140);
            imagesavealpha($im, true);
            imagefill($im, 0, 0, imagecolorallocatealpha($im, 255, 255, 255, 127));
            $navy = imagecolorallocate($im, 19, 41, 75);
            $blue = imagecolorallocate($im, 47, 116, 216);
            imagefilledrectangle($im, 10, 20, 110, 120, $blue);
            imagefilledpolygon($im, [10, 120, 110, 20, 110, 120], $navy);
            if ($fontFile !== null) {
                imagettftext($im, 44, 0, 135, 85, $navy, $fontFile, 'SAMPLE OFFICE');
                imagettftext($im, 18, 0, 138, 118, $blue, $fontFile, 'Fictional demo company');
            } else {
                imagestring($im, 5, 135, 60, 'SAMPLE OFFICE', $navy);
            }
        } else {
            $im = imagecreatetruecolor(300, 300);
            imagesavealpha($im, true);
            imagefill($im, 0, 0, imagecolorallocatealpha($im, 255, 255, 255, 127));
            $red = imagecolorallocatealpha($im, 200, 30, 30, 20);
            imagesetthickness($im, 12);
            imagerectangle($im, 14, 14, 286, 286, $red);
            imagesetthickness($im, 4);
            imagerectangle($im, 34, 34, 266, 266, $red);
            if ($fontFile !== null) {
                // 「見本之印」を 2 × 2 で配置 (右上から縦書きの順)
                imagettftext($im, 86, 0, 160, 140, $red, $fontFile, '見');
                imagettftext($im, 86, 0, 160, 252, $red, $fontFile, '本');
                imagettftext($im, 86, 0, 48, 140, $red, $fontFile, '之');
                imagettftext($im, 86, 0, 48, 252, $red, $fontFile, '印');
            } else {
                imagestring($im, 5, 110, 140, 'SAMPLE', $red);
            }
        }
        $tmp = tempnam(sys_get_temp_dir(), 'img');
        imagepng($im, $tmp);
        imagedestroy($im);
        return $tmp;
    }

    /** @return list<int> */
    private function createItems(int $orgId): array
    {
        $repo = new ItemRepository($this->pdo);
        $items = [
            ['WEB-001', 'Web サイト制作 (トップページ)', '式', '180000.00', 10],
            ['WEB-002', 'Web サイト制作 (下層ページ)', 'ページ', '25000.00', 10],
            ['WEB-010', 'サイト保守 (月額)', '月', '15000.00', 10],
            ['DSN-001', 'ロゴデザイン', '式', '80000.00', 10],
            ['DSN-002', 'チラシデザイン (A4 両面)', '式', '45000.00', 10],
            ['CNS-001', '業務改善コンサルティング', '時間', '12000.00', 10],
            ['SYS-001', '業務システム開発', '人日', '50000.00', 10],
            ['PRT-001', '名刺印刷 (100 枚)', '箱', '2980.00', 10],
            ['FD-001', '会議用お弁当', '個', '980.00', 8],
            ['FD-002', 'コーヒー豆 (業務用 1kg)', '袋', '3240.00', 8],
            ['FD-003', 'ペットボトル茶 (24 本)', 'ケース', '2380.00', 8],
            ['EXP-001', '立替交通費', '式', '0.00', 0],
            ['DSC-001', '値引き', '式', '-5000.00', 10],
        ];
        $ids = [];
        foreach ($items as [$code, $name, $unit, $price, $rate]) {
            $ids[] = $repo->create($orgId, [
                'code' => $code, 'name' => $name, 'unit' => $unit, 'unit_price' => $price,
                'tax_rate' => $rate, 'note' => '', 'is_active' => 1,
            ]);
        }
        return $ids;
    }

    /** @return list<int> */
    private function createClients(int $orgId): array
    {
        $repo = new ClientRepository($this->pdo);
        $names = [
            ['株式会社サンプル商事', 'サンプルショウジ'],
            ['サンプル食品株式会社', 'サンプルショクヒン'],
            ['合同会社サンプルラボ', 'サンプルラボ'],
            ['サンプル建設株式会社', 'サンプルケンセツ'],
            ['株式会社見本テック', 'ミホンテック'],
            ['見本デザイン事務所', 'ミホンデザインジムショ'],
            ['一般社団法人サンプル協会', 'サンプルキョウカイ'],
            ['見本 花子', 'ミホン ハナコ'],
        ];
        $ids = [];
        foreach ($names as $i => [$name, $kana]) {
            $ids[] = $repo->create($orgId, $this->client($name, $kana, $i + 1, $i === 7 ? '様' : '御中'));
        }
        return $ids;
    }

    /** @return array<string,string> */
    private function client(string $name, string $kana, int $n, string $honorific = '御中'): array
    {
        return [
            'name' => $name,
            'name_kana' => $kana,
            'honorific' => $honorific,
            'department' => $honorific === '御中' ? '経理部' : '',
            'contact_person' => $honorific === '御中' ? '見本 担当' . $n : '',
            'postal_code' => sprintf('000-%04d', $n),
            'address1' => '東京都架空区見本町' . $n . '-' . ($n + 1) . '-' . ($n + 2),
            'address2' => $n % 2 === 0 ? 'サンプルタワー ' . $n . 'F' : '',
            'tel' => sprintf('03-0000-%04d', $n),
            'email' => 'client' . $n . '@example.jp',
            'note' => '架空の取引先です。',
        ];
    }

    /**
     * 過去 12 か月分の書類を作る。見積 → 請求の変換、入金 (一部入金・期限超過を含む) も作る。
     * @param list<int> $clientIds @param list<int> $itemIds
     */
    private function createDocuments(int $orgId, int $userId, array $clientIds, array $itemIds): int
    {
        $items = array_values(array_filter(
            (new ItemRepository($this->pdo))->search($orgId),
            static fn ($i) => (float) $i['unit_price'] > 0
        ));
        $today = new \DateTimeImmutable($this->today);
        $plans = [];
        for ($m = 11; $m >= 0; $m--) {
            $monthStart = $today->modify('first day of this month')->modify("-{$m} months");
            $daysInMonth = (int) $monthStart->format('t');
            $count = mt_rand(3, 5);
            for ($k = 0; $k < $count; $k++) {
                $day = mt_rand(1, $daysInMonth);
                $date = $monthStart->modify('+' . ($day - 1) . ' days');
                if ($date > $today) {
                    $date = $today;
                }
                $plans[] = ['date' => $date->format('Y-m-d'), 'client' => $clientIds[mt_rand(0, count($clientIds) - 2)]];
            }
        }
        usort($plans, static fn ($a, $b) => strcmp($a['date'], $b['date']));

        $created = 0;
        foreach ($plans as $i => $plan) {
            $lines = [];
            $n = mt_rand(1, 4);
            for ($j = 0; $j < $n; $j++) {
                $item = $items[mt_rand(0, count($items) - 1)];
                $qty = in_array($item['unit'], ['時間', '人日', '個', 'ページ'], true) ? (string) mt_rand(2, 20) : (string) mt_rand(1, 3);
                $lines[] = [$item['name'], $qty, $item['unit'], rtrim(rtrim($item['unit_price'], '0'), '.'), (string) $item['tax_rate'], (string) $item['id']];
            }
            $title = $lines[0][0] . ($n > 1 ? ' ほか' : '');

            // 3 件に 1 件は見積書から変換した請求書にする
            if ($i % 3 === 0) {
                $quoteDate = (new \DateTimeImmutable($plan['date']))->modify('-10 days')->format('Y-m-d');
                $quoteId = $this->service->createDraft($orgId, $userId, $this->input(DocumentType::Quote, $plan['client'], $title, $quoteDate, $lines));
                $this->service->issue($orgId, $quoteId);
                $invoiceId = $this->service->convert($orgId, $userId, $quoteId, DocumentType::Invoice, $plan['date']);
                $created += 2;
            } else {
                $invoiceId = $this->service->createDraft($orgId, $userId, $this->input(DocumentType::Invoice, $plan['client'], $title, $plan['date'], $lines));
                $created++;
            }
            $this->service->issue($orgId, $invoiceId);

            // 入金: 期限が過ぎたものは 9 割入金済み、残りは期限超過。期限内は一部を入金済み・一部入金に
            $doc = $this->pdo->query('SELECT total, due_date FROM documents WHERE id = ' . (int) $invoiceId)->fetch();
            $due = $doc['due_date'];
            $total = (int) $doc['total'];
            $r = mt_rand(1, 100);
            if ($due < $this->today && $r <= 90) {
                $paidOn = min($this->today, (new \DateTimeImmutable($due))->modify('-' . mt_rand(0, 6) . ' days')->format('Y-m-d'));
                $this->service->addPayment($orgId, $userId, $invoiceId, $paidOn, $total, 'bank', '');
            } elseif ($due >= $this->today && $r <= 25 && $plan['date'] < $this->today) {
                $this->service->addPayment($orgId, $userId, $invoiceId, $this->today, intdiv($total, 2), 'bank', '一部入金');
            }
        }
        return $created;
    }

    /** README・サンプル PDF で使う代表的な書類 @param list<int> $clientIds */
    private function createShowcase(int $orgId, int $userId, array $clientIds): void
    {
        $today = $this->today;
        $lastWeek = (new \DateTimeImmutable($today))->modify('-7 days')->format('Y-m-d');

        // 1) 見積書 → 請求書 → 入金 → 領収書 の一連の流れ (10% と 8% の混在)
        $lines = [
            ['ケータリング企画・運営', '1', '式', '120000', '10'],
            ['会議用お弁当', '35', '個', '980', '8'],
            ['ペットボトル茶 (24 本)', '3', 'ケース', '2380', '8'],
            ['会場装飾', '1', '式', '33333', '10'],
            ['立替交通費', '1', '式', '4620', '0'],
        ];
        $quote = $this->service->createDraft($orgId, $userId, $this->input(DocumentType::Quote, $clientIds[1], '社内イベント ケータリング一式', $lastWeek, $lines,
            ['notes' => "本見積の有効期限内にご発注ください。\n軽減税率対象の飲食料品を含みます。"]));
        $this->service->issue($orgId, $quote);
        $invoice = $this->service->convert($orgId, $userId, $quote, DocumentType::Invoice, $today);
        $this->service->issue($orgId, $invoice);
        $total = (int) $this->pdo->query('SELECT total FROM documents WHERE id = ' . (int) $invoice)->fetchColumn();
        $this->service->addPayment($orgId, $userId, $invoice, $today, $total, 'bank', '');
        $receipt = $this->service->convert($orgId, $userId, $invoice, DocumentType::Receipt, $today);
        $this->service->issue($orgId, $receipt);
        $delivery = $this->service->convert($orgId, $userId, $quote, DocumentType::Delivery, $today);
        $this->service->issue($orgId, $delivery);
        $this->showcase += ['quote' => $quote, 'invoice' => $invoice, 'receipt' => $receipt, 'delivery' => $delivery];

        // 2) 改ページ確認用: 明細 75 行の請求書
        $many = [];
        for ($i = 1; $i <= 75; $i++) {
            $many[] = [sprintf('部品 No.%03d 加工費 (サンプル)', $i), (string) (($i % 5) + 1), '個', (string) (1000 + $i * 37), $i % 4 === 0 ? '8' : '10'];
        }
        $long = $this->service->createDraft($orgId, $userId, $this->input(DocumentType::Invoice, $clientIds[3], '部品加工費 2026年分 (明細 75 行)', $lastWeek, $many));
        $this->service->issue($orgId, $long);
        $this->showcase['long_invoice'] = $long;

        // 3) 税込単価・四捨五入の請求書
        $incl = $this->service->createDraft($orgId, $userId, $this->input(DocumentType::Invoice, $clientIds[7], 'デザイン講座 受講料', $lastWeek, [
            ['デザイン講座 (全 3 回)', '1', '式', '33000', '10'],
            ['教材費', '1', '冊', '2000', '10'],
            ['焼き菓子セット', '2', '箱', '1250', '8'],
        ], ['price_mode' => 'inclusive', 'rounding_mode' => 'round']));
        $this->service->issue($orgId, $incl);
        $this->showcase['inclusive_invoice'] = $incl;

        // 4) 下書き と 取消済み
        $this->showcase['draft'] = $this->service->createDraft($orgId, $userId, $this->input(DocumentType::Invoice, $clientIds[2], '業務システム開発 (下書き)', $today, [
            ['業務システム開発', '10', '人日', '50000', '10'],
        ]));
        $canceled = $this->service->createDraft($orgId, $userId, $this->input(DocumentType::Invoice, $clientIds[4], '誤って発行した請求書', $lastWeek, [
            ['サイト保守 (月額)', '1', '月', '15000', '10'],
        ]));
        $this->service->issue($orgId, $canceled);
        $this->service->cancel($orgId, $canceled);
        $this->showcase['canceled'] = $canceled;
    }

    /**
     * @param list<array{0:string,1:string,2:string,3:string,4:string,5?:string}> $lines 品名・数量・単位・単価・税率・商品ID
     * @param array<string,string> $extra
     */
    private function input(DocumentType $type, int $clientId, string $title, string $date, array $lines, array $extra = []): DocumentInput
    {
        $company = (new CompanyRepository($this->pdo))->get((int) $this->pdo->query(
            'SELECT organization_id FROM clients WHERE id = ' . $clientId
        )->fetchColumn());
        $post = $extra + [
            'client_id' => (string) $clientId,
            'title' => $title,
            'issue_date' => $date,
            'due_date' => DocumentService::addDays($date, (int) ($company['payment_terms_days'] ?? 30)),
            'valid_until' => DocumentService::addDays($date, 30),
            'delivery_date' => $date,
            'receipt_purpose' => 'お品代として',
            'price_mode' => 'exclusive',
            'rounding_mode' => 'floor',
            'notes' => $type === DocumentType::Invoice ? (string) ($company['default_note'] ?? '') : '',
            'lines' => array_map(static fn ($l) => [
                'description' => $l[0], 'quantity' => $l[1], 'unit' => $l[2], 'unit_price' => $l[3], 'tax_rate' => $l[4], 'item_id' => $l[5] ?? '',
            ], $lines),
        ];
        $in = DocumentInput::fromPost($type, $post);
        if (!$in->isValid()) {
            throw new \RuntimeException('シードデータが不正です: ' . implode(' / ', $in->errors));
        }
        return $in;
    }
}
