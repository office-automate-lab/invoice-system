<?php

declare(strict_types=1);

namespace Tests\Pdf;

use App\Domain\DocumentInput;
use App\Domain\DocumentType;
use App\Pdf\PdfRenderer;
use App\Pdf\PdfResult;
use PHPUnit\Framework\TestCase;
use Smalot\PdfParser\Parser;

/** PDF 出力: A4・日本語フォント・改ページ・税率区分の表示 (DB 不要) */
final class PdfRenderTest extends TestCase
{
    private const COMPANY = [
        'company_name' => 'サンプルオフィス株式会社', 'trade_name' => '', 'representative' => '', 'postal_code' => '000-0000',
        'address1' => '東京都架空区見本町1-2-3', 'address2' => '', 'tel' => '03-0000-0000', 'fax' => '', 'email' => '',
        'registration_number' => 'T1234567890123', 'show_registration_number' => 1, 'show_tax_breakdown' => 1,
        'show_reduced_rate_mark' => 1, 'bank_name' => 'サンプル銀行', 'bank_branch' => '見本支店', 'bank_account_type' => '普通',
        'bank_account_number' => '0000000', 'bank_account_holder' => 'サンプルオフィス（カ', 'logo_path' => null, 'seal_path' => null,
    ];
    private const CLIENT = ['name' => '株式会社サンプル商事', 'honorific' => '御中', 'department' => '経理部', 'contact_person' => '',
        'postal_code' => '000-0001', 'address1' => '東京都架空区1-1', 'address2' => ''];

    /** @param list<array{string,string,string,string}> $lines */
    private function render(DocumentType $type, array $lines, string $status = 'issued', array $company = self::COMPANY): PdfResult
    {
        $in = DocumentInput::fromPost($type, [
            'client_id' => '1', 'title' => '改ページの確認', 'issue_date' => '2026-04-01', 'due_date' => '2026-04-30',
            'receipt_purpose' => 'お品代として', 'price_mode' => 'exclusive', 'rounding_mode' => 'floor', 'notes' => "備考の1行目\n備考の2行目",
            'lines' => array_map(static fn ($l) => ['description' => $l[0], 'quantity' => $l[1], 'unit' => '個', 'unit_price' => $l[2], 'tax_rate' => $l[3]], $lines),
        ]);
        self::assertTrue($in->isValid(), json_encode($in->errors, JSON_UNESCAPED_UNICODE));
        $summaries = [];
        foreach ($in->result->summaries as $rate => $s) {
            $summaries[] = ['tax_rate' => $rate, 'taxable_amount' => $s['taxable'], 'tax_amount' => $s['tax']];
        }
        $doc = $in->header + ['id' => 1, 'status' => $status, 'doc_number' => $status === 'draft' ? null : 'INV-2026-0001',
            'subtotal' => $in->result->subtotal, 'tax_total' => $in->result->taxTotal, 'total' => $in->result->total];
        return (new PdfRenderer())->render($doc, $in->lines, $summaries, $company, self::CLIENT);
    }

    /** @return list<string> ページごとのテキスト */
    private function pages(PdfResult $r): array
    {
        $pdf = (new Parser())->parseContent($r->content);
        return array_map(static fn ($p) => preg_replace('/\s+/u', '', $p->getText()), $pdf->getPages());
    }

    /** @return list<array{string,string,string,string}> */
    private static function lines(int $n): array
    {
        $out = [];
        for ($i = 1; $i <= $n; $i++) {
            $out[] = [sprintf('明細%03d 日本語の品名テスト', $i), '1', (string) (1000 + $i), $i % 4 === 0 ? '8' : '10'];
        }
        return $out;
    }

    public function testSinglePageA4WithJapaneseFont(): void
    {
        $r = $this->render(DocumentType::Invoice, [['作業費', '1', '10000', '10'], ['お弁当', '3', '980', '8']]);
        self::assertStringStartsWith('%PDF-', $r->content);
        self::assertSame(1, $r->pageCount);
        // A4 = 595.28 × 841.89 pt
        self::assertMatchesRegularExpression('#/MediaBox\s*\[\s*0(\.0+)?\s+0(\.0+)?\s+595\.\d+\s+841\.\d+\s*\]#', $r->content);
        self::assertStringContainsString($r->embeddedJapaneseFont ? 'BIZUDPGothic' : 'Sun-ExtA', $r->content, 'フォントを埋め込んでいる');

        $text = $this->pages($r)[0];
        foreach (['請求書', '株式会社サンプル商事', '御中', '登録番号：T1234567890123', '10%対象', '8%対象(軽減税率)',
                     '¥1,000', '¥235', 'お振込先', 'サンプル銀行', '※は軽減税率(8%)対象です', '備考の2行目'] as $needle) {
            self::assertStringContainsString($needle, $text, "「{$needle}」が文字化けせずに出力される");
        }
    }

    public function testPageBreakRepeatsHeaderAndKeepsTotalsOnLastPage(): void
    {
        $r = $this->render(DocumentType::Invoice, self::lines(75));
        self::assertGreaterThanOrEqual(3, $r->pageCount, '75 行は複数ページ');
        $pages = $this->pages($r);
        self::assertCount($r->pageCount, $pages);
        foreach ($pages as $i => $text) {
            if (str_contains($text, '明細')) {
                self::assertStringContainsString('品名・内容', $text, ($i + 1) . 'ページ目に見出し行がある');
            }
            self::assertStringContainsString(($i + 1) . '/' . $r->pageCount, $text, 'ページ番号');
        }
        // すべての明細が出力され、欠けていない
        $all = implode('', $pages);
        for ($n = 1; $n <= 75; $n++) {
            self::assertStringContainsString(sprintf('明細%03d', $n), $all);
        }
        // 合計欄は最後のページだけ
        $last = end($pages);
        self::assertStringContainsString('合計(税込)', $last);
        foreach (array_slice($pages, 0, -1) as $text) {
            self::assertStringNotContainsString('小計(税抜)', $text);
        }
    }

    public function testMaximumLinesRender(): void
    {
        $r = $this->render(DocumentType::Invoice, self::lines(200));
        self::assertGreaterThanOrEqual(6, $r->pageCount);
        self::assertStringContainsString('明細200', implode('', $this->pages($r)));
    }

    public function testDraftHasWatermarkAndNoNumber(): void
    {
        $r = $this->render(DocumentType::Quote, [['作業費', '1', '10000', '10']], 'draft');
        $text = $this->pages($r)[0];
        self::assertStringContainsString('(未採番)', $text);
        self::assertStringContainsString('下書き', $text);
    }

    public function testInvoiceItemsCanBeHidden(): void
    {
        $company = ['show_registration_number' => 0, 'show_tax_breakdown' => 0, 'show_reduced_rate_mark' => 0] + self::COMPANY;
        $text = $this->pages($this->render(DocumentType::Invoice, [['お弁当', '1', '980', '8']], 'issued', $company))[0];
        self::assertStringNotContainsString('登録番号', $text);
        self::assertStringNotContainsString('税率区分', $text);
        self::assertStringNotContainsString('※', $text);
    }

    public function testReceiptShowsStampBoxOver50000(): void
    {
        $small = $this->pages($this->render(DocumentType::Receipt, [['商品', '1', '49999', '10']]))[0];
        $large = $this->pages($this->render(DocumentType::Receipt, [['商品', '1', '50000', '10']]))[0];
        self::assertStringContainsString('領収書', $large);
        self::assertStringContainsString('但し', $large);
        self::assertStringNotContainsString('収入印紙', $small);
        self::assertStringContainsString('収入印紙', $large);
    }

    public function testHtmlInDataIsEscapedInPdf(): void
    {
        $text = $this->pages($this->render(DocumentType::Invoice, [['<b>太字</b>&<i>', '1', '100', '10']]))[0];
        self::assertStringContainsString('<b>太字</b>&<i>', $text, 'タグとして解釈されず文字として出る');
    }
}
