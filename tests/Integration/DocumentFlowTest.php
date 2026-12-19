<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Domain\DocumentType;
use App\Domain\PaymentStatus;
use App\Repository\CompanyRepository;
use App\Repository\DashboardRepository;
use App\Repository\DocumentRepository;
use App\Service\DocumentService;

/** 見積書 → 請求書 → 入金 → 領収書 の一連の流れと、業務ルール・権限チェック (MySQL を使用) */
final class DocumentFlowTest extends DatabaseTestCase
{
    public function testQuoteToInvoiceToPaymentToReceipt(): void
    {
        $t = $this->createTenant('事業者A');
        $svc = DocumentService::make($this->pdo);
        $docs = new DocumentRepository($this->pdo);
        $this->pdo->prepare('INSERT INTO company_profiles (organization_id, default_note) VALUES (?, ?)
            ON DUPLICATE KEY UPDATE default_note = VALUES(default_note)')->execute([$t['org'], '振込手数料はご負担ください。']);

        // 見積書 (10% と 8% の混在)
        $quote = $svc->createDraft($t['org'], $t['user'], $this->input(DocumentType::Quote, $t['client'], '2026-04-01', [
            ['作業費', '1', '120000', '10'],
            ['お弁当', '35', '980', '8'],
        ], ['notes' => '有効期限内にご発注ください。']));
        self::assertNull($docs->find($t['org'], $quote)['doc_number'], '下書きは未採番');
        self::assertSame('Q-2026-0001', $svc->issue($t['org'], $quote));

        // 納品書への変換: 見積書の備考 (有効期限など) は引き継がない
        $delivery = $svc->convert($t['org'], $t['user'], $quote, DocumentType::Delivery, '2026-04-05');
        self::assertSame('', (string) $docs->find($t['org'], $delivery)['notes']);
        self::assertCount(2, $docs->lines($delivery));

        // 請求書へ変換 → 発行
        $invoice = $svc->convert($t['org'], $t['user'], $quote, DocumentType::Invoice, '2026-04-10');
        $inv = $docs->find($t['org'], $invoice);
        self::assertSame('draft', $inv['status']);
        self::assertSame($quote, (int) $inv['source_document_id']);
        self::assertSame('2026-05-10', $inv['due_date'], '支払期限 = 発行日 + 30 日');
        self::assertSame(120000 + 12000 + 34300 + 2744, (int) $inv['total']);
        self::assertCount(2, $docs->lines($invoice));
        self::assertSame('振込手数料はご負担ください。', $inv['notes'], '請求書には既定の備考が入る');
        self::assertSame('INV-2026-0001', $svc->issue($t['org'], $invoice));

        // 領収書は入金済みになるまで作れない
        try {
            $svc->convert($t['org'], $t['user'], $invoice, DocumentType::Receipt, '2026-04-20');
            self::fail('未入金の請求書から領収書を作れてはいけない');
        } catch (\DomainException $e) {
            self::assertStringContainsString('入金済み', $e->getMessage());
        }

        // 一部入金 → 残額を超える入金は拒否 → 残額を入金
        $total = (int) $inv['total'];
        $svc->addPayment($t['org'], $t['user'], $invoice, '2026-04-20', 100000, 'bank', '');
        $inv = $docs->find($t['org'], $invoice);
        self::assertSame(100000, (int) $inv['paid_amount']);
        self::assertSame(PaymentStatus::Partial, PaymentStatus::determine($total, 100000, $inv['due_date'], '2026-04-21'));
        try {
            $svc->addPayment($t['org'], $t['user'], $invoice, '2026-04-21', $total, 'bank', '');
            self::fail('過大な入金は拒否する');
        } catch (\DomainException $e) {
            self::assertStringContainsString('未入金額', $e->getMessage());
        }
        $svc->addPayment($t['org'], $t['user'], $invoice, '2026-04-25', $total - 100000, 'bank', '');
        self::assertSame($total, (int) $docs->find($t['org'], $invoice)['paid_amount']);

        // 領収書: 日付は最後の入金日、金額・税率区分は請求書と同じ
        $receipt = $svc->convert($t['org'], $t['user'], $invoice, DocumentType::Receipt, '2026-04-30');
        $rec = $docs->find($t['org'], $receipt);
        self::assertSame('2026-04-25', $rec['issue_date']);
        self::assertSame($total, (int) $rec['total']);
        self::assertSame('', (string) $rec['notes'], '請求書向けの備考は領収書に引き継がない');
        self::assertSame('R-2026-0001', $svc->issue($t['org'], $receipt));
        $summaries = $docs->taxSummaries($receipt);
        self::assertSame([10, 8], array_map(static fn ($s) => (int) $s['tax_rate'], $summaries));
        self::assertSame([12000, 2744], array_map(static fn ($s) => (int) $s['tax_amount'], $summaries));

        // 入金がある請求書は取消できない
        $this->expectException(\DomainException::class);
        $svc->cancel($t['org'], $invoice);
    }

    public function testNumberingIsSequentialPerTypeAndYear(): void
    {
        $t = $this->createTenant('事業者A');
        $svc = DocumentService::make($this->pdo);
        $numbers = [];
        foreach (['2026-01-05', '2026-02-01', '2027-01-01', '2026-12-31'] as $date) {
            $id = $svc->createDraft($t['org'], $t['user'], $this->input(DocumentType::Invoice, $t['client'], $date));
            $numbers[] = $svc->issue($t['org'], $id);
        }
        $quote = $svc->createDraft($t['org'], $t['user'], $this->input(DocumentType::Quote, $t['client'], '2026-03-01'));
        $numbers[] = $svc->issue($t['org'], $quote);
        self::assertSame(['INV-2026-0001', 'INV-2026-0002', 'INV-2027-0001', 'INV-2026-0003', 'Q-2026-0001'], $numbers);

        // 下書きを削除しても欠番は出ない (採番は発行時)
        $draft = $svc->createDraft($t['org'], $t['user'], $this->input(DocumentType::Invoice, $t['client'], '2026-06-01'));
        $svc->deleteDraft($t['org'], $draft);
        $next = $svc->createDraft($t['org'], $t['user'], $this->input(DocumentType::Invoice, $t['client'], '2026-06-02'));
        self::assertSame('INV-2026-0004', $svc->issue($t['org'], $next));
    }

    public function testNumberingIsSeparatedByOrganization(): void
    {
        $a = $this->createTenant('事業者A');
        $b = $this->createTenant('事業者B');
        $svc = DocumentService::make($this->pdo);
        $ida = $svc->createDraft($a['org'], $a['user'], $this->input(DocumentType::Invoice, $a['client']));
        $idb = $svc->createDraft($b['org'], $b['user'], $this->input(DocumentType::Invoice, $b['client']));
        self::assertSame('INV-2026-0001', $svc->issue($a['org'], $ida));
        self::assertSame('INV-2026-0001', $svc->issue($b['org'], $idb));
    }

    public function testIssuedDocumentIsImmutable(): void
    {
        $t = $this->createTenant('事業者A');
        $svc = DocumentService::make($this->pdo);
        $id = $svc->createDraft($t['org'], $t['user'], $this->input(DocumentType::Invoice, $t['client']));
        $svc->issue($t['org'], $id);

        foreach ([
            '編集' => fn () => $svc->updateDraft($t['org'], $id, $this->input(DocumentType::Invoice, $t['client'], '2026-04-01', [['変更', '1', '1', '10']])),
            '再発行' => fn () => $svc->issue($t['org'], $id),
            '削除' => fn () => $svc->deleteDraft($t['org'], $id),
        ] as $label => $action) {
            try {
                $action();
                self::fail("発行済み書類の{$label}が成功してはいけない");
            } catch (\DomainException) {
                self::assertSame(10000, (int) (new DocumentRepository($this->pdo))->lines($id)[0]['amount'], $label);
            }
        }

        // 取消 → 取消済みからの変換はできない
        $svc->cancel($t['org'], $id);
        self::assertSame('canceled', (new DocumentRepository($this->pdo))->find($t['org'], $id)['status']);
        $this->expectException(\DomainException::class);
        $svc->convert($t['org'], $t['user'], $id, DocumentType::Delivery, '2026-04-02');
    }

    public function testSnapshotKeepsIssuedDocumentUnchanged(): void
    {
        $t = $this->createTenant('事業者A');
        $svc = DocumentService::make($this->pdo);
        $id = $svc->createDraft($t['org'], $t['user'], $this->input(DocumentType::Invoice, $t['client']));
        $svc->issue($t['org'], $id);
        (new CompanyRepository($this->pdo))->update($t['org'], ['company_name' => '社名変更後', 'registration_number' => 'T9999999999999']);
        $snapshot = json_decode((string) (new DocumentRepository($this->pdo))->find($t['org'], $id)['company_snapshot'], true);
        self::assertSame('事業者A 株式会社', $snapshot['company_name']);
        self::assertSame('T1234567890123', $snapshot['registration_number']);

        // 取引先の名称・住所を変えても、発行済みの書類の宛先は変わらない
        $this->pdo->prepare('UPDATE clients SET name = ?, address1 = ? WHERE id = ?')->execute(['取引先名変更後', '変更後の住所', $t['client']]);
        $client = json_decode((string) (new DocumentRepository($this->pdo))->find($t['org'], $id)['client_snapshot'], true);
        self::assertSame('事業者Aの取引先', $client['name']);
        self::assertSame('東京都架空区2-2', $client['address1']);
    }

    public function testOtherOrganizationCannotAccessDocuments(): void
    {
        $a = $this->createTenant('事業者A');
        $b = $this->createTenant('事業者B');
        $svc = DocumentService::make($this->pdo);
        $docs = new DocumentRepository($this->pdo);
        $id = $svc->createDraft($a['org'], $a['user'], $this->input(DocumentType::Invoice, $a['client']));

        self::assertNull($docs->find($b['org'], $id), '他事業者の書類は見つからない (画面では 404)');
        self::assertSame([], $docs->search($b['org'], [], '2026-04-01'));
        foreach ([
            fn () => $svc->issue($b['org'], $id),
            fn () => $svc->deleteDraft($b['org'], $id),
            fn () => $svc->duplicate($b['org'], $b['user'], $id, '2026-04-01'),
            fn () => $svc->addPayment($b['org'], $b['user'], $id, '2026-04-01', 1, 'bank', ''),
            // 他事業者の取引先を指定した書類も作れない
            fn () => $svc->createDraft($b['org'], $b['user'], $this->input(DocumentType::Invoice, $a['client'])),
        ] as $i => $action) {
            try {
                $action();
                self::fail("他事業者の操作 #{$i} が成功してはいけない");
            } catch (\DomainException $e) {
                self::assertStringContainsString('見つかりません', $e->getMessage());
            }
        }
        self::assertSame('draft', $docs->find($a['org'], $id)['status']);
    }

    public function testDuplicateCreatesNewDraft(): void
    {
        $t = $this->createTenant('事業者A');
        $svc = DocumentService::make($this->pdo);
        $docs = new DocumentRepository($this->pdo);
        $id = $svc->createDraft($t['org'], $t['user'], $this->input(DocumentType::Invoice, $t['client'], '2026-04-01', [['A', '2', '1500', '10'], ['B', '1', '980', '8']]));
        $svc->issue($t['org'], $id);
        $copy = $svc->duplicate($t['org'], $t['user'], $id, '2026-05-01');
        $c = $docs->find($t['org'], $copy);
        self::assertSame('draft', $c['status']);
        self::assertSame('2026-05-01', $c['issue_date']);
        self::assertSame($docs->find($t['org'], $id)['total'], $c['total']);
        self::assertCount(2, $docs->lines($copy));
    }

    public function testDeletingPaymentRestoresOutstanding(): void
    {
        $t = $this->createTenant('事業者A');
        $svc = DocumentService::make($this->pdo);
        $docs = new DocumentRepository($this->pdo);
        $id = $svc->createDraft($t['org'], $t['user'], $this->input(DocumentType::Invoice, $t['client']));
        $svc->issue($t['org'], $id);
        $pid = $svc->addPayment($t['org'], $t['user'], $id, '2026-04-02', 11000, 'bank', '');
        self::assertSame(11000, (int) $docs->find($t['org'], $id)['paid_amount']);
        $svc->deletePayment($t['org'], $pid);
        self::assertSame(0, (int) $docs->find($t['org'], $id)['paid_amount']);

        // 不正な入金額
        foreach ([0, -1] as $amount) {
            try {
                $svc->addPayment($t['org'], $t['user'], $id, '2026-04-02', $amount, 'bank', '');
                self::fail('0 円以下の入金は拒否');
            } catch (\DomainException) {
                self::assertTrue(true);
            }
        }
    }

    public function testDraftInvoiceCannotReceivePayment(): void
    {
        $t = $this->createTenant('事業者A');
        $svc = DocumentService::make($this->pdo);
        $id = $svc->createDraft($t['org'], $t['user'], $this->input(DocumentType::Invoice, $t['client']));
        $this->expectException(\DomainException::class);
        $svc->addPayment($t['org'], $t['user'], $id, '2026-04-02', 100, 'bank', '');
    }

    public function testSearchFiltersAndDashboard(): void
    {
        $t = $this->createTenant('事業者A');
        $svc = DocumentService::make($this->pdo);
        $docs = new DocumentRepository($this->pdo);
        $mk = function (string $date, string $price) use ($svc, $t): int {
            $id = $svc->createDraft($t['org'], $t['user'], $this->input(DocumentType::Invoice, $t['client'], $date, [['作業', '1', $price, '10']]));
            $svc->issue($t['org'], $id);
            return $id;
        };
        $paid = $mk('2026-03-01', '10000');      // 11,000 入金済み
        $overdue = $mk('2026-03-05', '20000');   // 22,000 期限 4/4 → 期限超過
        $partial = $mk('2026-04-10', '30000');   // 33,000 一部入金 (期限 5/10)
        $unpaid = $mk('2026-04-12', '40000');    // 44,000 未入金
        $svc->addPayment($t['org'], $t['user'], $paid, '2026-03-20', 11000, 'bank', '');
        $svc->addPayment($t['org'], $t['user'], $partial, '2026-04-15', 3000, 'bank', '');
        $today = '2026-04-20';

        $ids = static fn (array $rows) => array_map(static fn ($r) => (int) $r['id'], $rows);
        self::assertSame([$paid], $ids($docs->search($t['org'], ['payment' => 'paid'], $today)));
        self::assertSame([$overdue], $ids($docs->search($t['org'], ['payment' => 'overdue'], $today)));
        self::assertSame([$partial], $ids($docs->search($t['org'], ['payment' => 'partial'], $today)));
        self::assertSame([$unpaid], $ids($docs->search($t['org'], ['payment' => 'unpaid'], $today)));
        self::assertCount(3, $docs->search($t['org'], ['payment' => 'outstanding'], $today));
        self::assertCount(2, $docs->search($t['org'], ['date_from' => '2026-04-01', 'date_to' => '2026-04-30'], $today));
        self::assertCount(1, $docs->search($t['org'], ['keyword' => 'INV-2026-0003'], $today));
        self::assertCount(4, $docs->search($t['org'], ['keyword' => '事業者A'], $today), '取引先名で検索');
        self::assertCount(0, $docs->search($t['org'], ['keyword' => "' OR 1=1 --"], $today), 'SQL 文字列は単なる文字として扱う');
        self::assertCount(4, $docs->search($t['org'], ['sort' => 'id; DROP TABLE documents'], $today), '不正な並び順は既定値');

        $agg = $docs->aggregate($t['org'], ['payment' => 'outstanding'], $today);
        self::assertSame(22000 + 30000 + 44000, $agg['outstanding']);

        // 一覧の合計は発行済みだけ (下書き・取消は件数には入るが金額には入れない)
        $svc->createDraft($t['org'], $t['user'], $this->input(DocumentType::Invoice, $t['client'], '2026-04-18', [['下書き', '1', '90000', '10']]));
        $canceled = $mk('2026-04-19', '80000');
        $svc->cancel($t['org'], $canceled);
        $all = $docs->aggregate($t['org'], ['type' => 'invoice'], $today);
        self::assertSame(6, $all['count']);
        self::assertSame(11000 + 22000 + 33000 + 44000, $all['total']);

        $kpi = (new DashboardRepository($this->pdo))->kpis($t['org'], '2026-04-01', '2026-04-30', $today);
        self::assertSame(33000 + 44000, $kpi['invoiced'], '今月の請求金額');
        self::assertSame(3000, $kpi['received'], '今月の入金額');
        self::assertSame(96000, $kpi['outstanding'], '未入金額');
        self::assertSame(1, $kpi['overdue_count'], '期限超過件数');
        self::assertSame(22000, $kpi['overdue_amount']);

        $monthly = (new DashboardRepository($this->pdo))->monthly($t['org'], '2026-03-01', 2);
        self::assertSame([
            ['month' => '2026-03', 'invoiced' => 33000, 'received' => 11000],
            ['month' => '2026-04', 'invoiced' => 77000, 'received' => 3000],
        ], $monthly);
        $ranking = (new DashboardRepository($this->pdo))->clientRanking($t['org'], '2026-01-01');
        self::assertSame(110000, (int) $ranking[0]['amount']);
    }
}
