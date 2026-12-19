<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Domain\DocumentInput;
use App\Domain\DocumentType;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** 書類フォームの検証 (異常値の入力を含む) */
final class DocumentInputTest extends TestCase
{
    /** @param array<string,mixed> $override @param list<array<string,string>>|null $lines */
    private static function post(array $override = [], ?array $lines = null): array
    {
        return $override + [
            'client_id' => '1',
            'title' => '件名',
            'issue_date' => '2026-04-01',
            'due_date' => '2026-04-30',
            'valid_until' => '2026-04-30',
            'delivery_date' => '2026-04-01',
            'receipt_purpose' => 'お品代として',
            'price_mode' => 'exclusive',
            'rounding_mode' => 'floor',
            'notes' => '',
            'lines' => $lines ?? [['description' => '作業費', 'quantity' => '2', 'unit' => '時間', 'unit_price' => '5000', 'tax_rate' => '10']],
        ];
    }

    public function testValidInvoice(): void
    {
        $in = DocumentInput::fromPost(DocumentType::Invoice, self::post());
        self::assertTrue($in->isValid(), implode(',', $in->errors));
        self::assertSame(11000, $in->result->total);
        self::assertSame('2.00', $in->lines[0]['quantity']);
        self::assertSame('5000.00', $in->lines[0]['unit_price']);
        self::assertSame(10000, $in->lines[0]['amount']);
    }

    public function testFullWidthNumbersAndCommasAreAccepted(): void
    {
        $in = DocumentInput::fromPost(DocumentType::Invoice, self::post([], [
            ['description' => '作業費', 'quantity' => '３', 'unit' => '', 'unit_price' => '１，２００', 'tax_rate' => '10'],
        ]));
        self::assertTrue($in->isValid());
        self::assertSame(3600, $in->lines[0]['amount']);
    }

    public function testBlankRowsAreIgnored(): void
    {
        $lines = [
            ['description' => '', 'quantity' => '', 'unit' => '', 'unit_price' => '', 'tax_rate' => '10'],
            ['description' => '作業費', 'quantity' => '1', 'unit' => '', 'unit_price' => '100', 'tax_rate' => '10'],
            ['description' => '', 'quantity' => '', 'unit' => '個', 'unit_price' => '', 'tax_rate' => '8'],
        ];
        $in = DocumentInput::fromPost(DocumentType::Invoice, self::post([], $lines));
        self::assertTrue($in->isValid());
        self::assertCount(1, $in->lines);
        self::assertSame(1, $in->lines[0]['line_no']);
    }

    /** @return array<string,array{array<string,mixed>, ?list<array<string,string>>, string}> */
    public static function invalidCases(): array
    {
        $line = static fn (array $o) => [$o + ['description' => '作業費', 'quantity' => '1', 'unit' => '', 'unit_price' => '100', 'tax_rate' => '10']];
        return [
            '取引先が未選択' => [['client_id' => ''], null, 'client_id'],
            '取引先 ID が数字でない' => [['client_id' => "1 OR 1=1"], null, 'client_id'],
            '発行日が空' => [['issue_date' => ''], null, 'issue_date'],
            '存在しない日付 (2/30)' => [['issue_date' => '2026-02-30'], null, 'issue_date'],
            '日付の形式が違う' => [['issue_date' => '2026/04/01'], null, 'issue_date'],
            '範囲外の年' => [['issue_date' => '1999-12-31'], null, 'issue_date'],
            '支払期限が発行日より前' => [['due_date' => '2026-03-31'], null, 'due_date'],
            '支払期限が空 (請求書は必須)' => [['due_date' => ''], null, 'due_date'],
            '税区分が不正' => [['price_mode' => 'both'], null, 'price_mode'],
            '端数処理が不正' => [['rounding_mode' => 'bankers'], null, 'rounding_mode'],
            '件名が 201 文字' => [['title' => str_repeat('あ', 201)], null, 'title'],
            '備考が 2001 文字' => [['notes' => str_repeat('a', 2001)], null, 'notes'],
            '明細がない' => [[], [], 'lines'],
            '品名が空' => [[], $line(['description' => '']), 'lines.0.description'],
            '品名が 201 文字' => [[], $line(['description' => str_repeat('品', 201)]), 'lines.0.description'],
            '数量が 0' => [[], $line(['quantity' => '0']), 'lines.0.quantity'],
            '数量がマイナス' => [[], $line(['quantity' => '-1']), 'lines.0.quantity'],
            '数量が上限超え' => [[], $line(['quantity' => '100000']), 'lines.0.quantity'],
            '数量が文字' => [[], $line(['quantity' => 'たくさん']), 'lines.0.quantity'],
            '数量の小数が 3 桁' => [[], $line(['quantity' => '1.234']), 'lines.0.quantity'],
            '単価が文字' => [[], $line(['unit_price' => 'abc']), 'lines.0.unit_price'],
            '単価が上限超え' => [[], $line(['unit_price' => '100000000']), 'lines.0.unit_price'],
            '単価が下限超え' => [[], $line(['unit_price' => '-100000000']), 'lines.0.unit_price'],
            '単価が空' => [[], $line(['unit_price' => '']), 'lines.0.unit_price'],
            '単価が指数表記' => [[], $line(['unit_price' => '1e5']), 'lines.0.unit_price'],
            '税率が 5%' => [[], $line(['tax_rate' => '5']), 'lines.0.tax_rate'],
            '単位が 11 文字' => [[], $line(['unit' => str_repeat('個', 11)]), 'lines.0.unit'],
            '合計がマイナス' => [[], $line(['unit_price' => '-100']), 'lines'],
        ];
    }

    /** @param array<string,mixed> $override @param list<array<string,string>>|null $lines */
    #[DataProvider('invalidCases')]
    public function testInvalidInputIsRejected(array $override, ?array $lines, string $errorKey): void
    {
        $in = DocumentInput::fromPost(DocumentType::Invoice, self::post($override, $lines));
        self::assertFalse($in->isValid());
        self::assertArrayHasKey($errorKey, $in->errors, '実際のエラー: ' . json_encode($in->errors, JSON_UNESCAPED_UNICODE));
    }

    public function testTotalOverLimitIsRejected(): void
    {
        $lines = array_fill(0, 2, ['description' => '高額', 'quantity' => '99999.99', 'unit' => '', 'unit_price' => '99999999.99', 'tax_rate' => '10']);
        $in = DocumentInput::fromPost(DocumentType::Invoice, self::post([], $lines));
        self::assertArrayHasKey('lines', $in->errors);
        self::assertStringContainsString('上限', $in->errors['lines']);
    }

    public function testTooManyLinesIsRejected(): void
    {
        $lines = array_fill(0, 201, ['description' => '行', 'quantity' => '1', 'unit' => '', 'unit_price' => '1', 'tax_rate' => '10']);
        $in = DocumentInput::fromPost(DocumentType::Invoice, self::post([], $lines));
        self::assertArrayHasKey('lines', $in->errors);
        self::assertStringContainsString('200行まで', $in->errors['lines']);
    }

    public function testExactly200LinesIsAccepted(): void
    {
        $lines = array_fill(0, 200, ['description' => '行', 'quantity' => '1', 'unit' => '', 'unit_price' => '1', 'tax_rate' => '10']);
        $in = DocumentInput::fromPost(DocumentType::Invoice, self::post([], $lines));
        self::assertTrue($in->isValid());
        self::assertSame(220, $in->result->total);
    }

    public function testNonArrayInputDoesNotCrash(): void
    {
        $in = DocumentInput::fromPost(DocumentType::Invoice, ['client_id' => ['x'], 'lines' => 'not-an-array', 'issue_date' => ['2026-01-01']]);
        self::assertFalse($in->isValid());
        self::assertArrayHasKey('client_id', $in->errors);
        self::assertArrayHasKey('lines', $in->errors);
    }

    public function testControlCharactersAreRemoved(): void
    {
        $in = DocumentInput::fromPost(DocumentType::Invoice, self::post(['title' => "件名\x00\x07テスト"]));
        self::assertSame('件名テスト', $in->header['title']);
    }

    public function testHtmlIsKeptAsTextAndEscapedOnOutput(): void
    {
        $in = DocumentInput::fromPost(DocumentType::Invoice, self::post(['title' => '<script>alert(1)</script>']));
        self::assertTrue($in->isValid());
        self::assertSame('<script>alert(1)</script>', $in->header['title']);
        self::assertSame('&lt;script&gt;alert(1)&lt;/script&gt;', e($in->header['title']));
    }

    public function testReceiptRequiresPurposeAndIgnoresDueDate(): void
    {
        $in = DocumentInput::fromPost(DocumentType::Receipt, self::post(['receipt_purpose' => '', 'due_date' => 'invalid']));
        self::assertArrayHasKey('receipt_purpose', $in->errors);
        self::assertArrayNotHasKey('due_date', $in->errors);
        self::assertNull($in->header['due_date']);
    }

    public function testQuoteValidUntilBeforeIssueDate(): void
    {
        $in = DocumentInput::fromPost(DocumentType::Quote, self::post(['valid_until' => '2026-03-01']));
        self::assertArrayHasKey('valid_until', $in->errors);
        $ok = DocumentInput::fromPost(DocumentType::Quote, self::post(['valid_until' => '']));
        self::assertTrue($ok->isValid());
    }
}
