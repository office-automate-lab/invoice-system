<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Csv;
use App\Core\Response;
use App\Core\Router;
use App\Core\HttpException;
use App\Core\Validator;
use App\Domain\DocumentType;
use App\Domain\PaymentStatus;
use PHPUnit\Framework\TestCase;

/** 入金ステータス・CSV・検証・ルーター・ヘルパー */
final class SupportTest extends TestCase
{
    public function testPaymentStatus(): void
    {
        $today = '2026-05-10';
        self::assertSame(PaymentStatus::Paid, PaymentStatus::determine(1000, 1000, '2026-05-01', $today));
        self::assertSame(PaymentStatus::Paid, PaymentStatus::determine(0, 0, null, $today), '0 円の請求書は入金済み扱い');
        self::assertSame(PaymentStatus::Overdue, PaymentStatus::determine(1000, 0, '2026-05-09', $today));
        self::assertSame(PaymentStatus::Overdue, PaymentStatus::determine(1000, 500, '2026-05-09', $today), '一部入金でも期限を過ぎたら期限超過');
        self::assertSame(PaymentStatus::Unpaid, PaymentStatus::determine(1000, 0, '2026-05-10', $today), '期限当日はまだ超過ではない');
        self::assertSame(PaymentStatus::Partial, PaymentStatus::determine(1000, 400, '2026-05-31', $today));
    }

    public function testCsvEscapesFormulaInjection(): void
    {
        $csv = Csv::build(['名前', '金額'], [['=HYPERLINK("http://evil")', -1200], ['@SUM(A1)', '+81'], ['普通の"値"', '-5000']]);
        self::assertStringStartsWith("\xEF\xBB\xBF", $csv, 'Excel 用の BOM');
        self::assertStringContainsString('"\'=HYPERLINK(""http://evil"")","-1200"', $csv);
        self::assertStringContainsString('"\'@SUM(A1)","\'+81"', $csv);
        self::assertStringContainsString('"普通の""値""","-5000"', $csv, '数値のマイナスはそのまま');
        self::assertStringEndsWith("\r\n", $csv);
    }

    public function testValidatorRules(): void
    {
        $v = new Validator(['email' => 'bad@', 'tel' => '03-0000-0000', 'tel2' => 'abc', 'zip' => '1234567', 'zip2' => '12-34']);
        $v->email('email')->tel('tel')->tel('tel2')->postalCode('zip')->postalCode('zip2');
        self::assertSame(['email', 'tel2', 'zip2'], array_keys($v->errors()));
        self::assertSame('03-0000-0000', Validator::digits('０３－００００－００００'));
        self::assertFalse(Validator::isValidDate('2026-13-01'));
        self::assertTrue(Validator::isValidDate('2028-02-29'));
        self::assertFalse(Validator::isValidDate('2026-02-29'));
    }

    public function testRouterMatchesOnlyNumericIds(): void
    {
        $r = new Router();
        $r->get('/documents/{id}', ['C', 'show']);
        [, $params] = $r->match('GET', '/documents/42');
        self::assertSame(['id' => '42'], $params);
        try {
            $r->match('GET', '/documents/42%20OR%201=1');
            self::fail('数字以外の ID に一致してはいけない');
        } catch (HttpException $e) {
            self::assertSame(404, $e->status);
        }
        try {
            $r->match('POST', '/documents/42');
            self::fail('メソッド違いは 405');
        } catch (HttpException $e) {
            self::assertSame(405, $e->status);
        }
    }

    public function testHelpers(): void
    {
        self::assertSame('&lt;b&gt;&quot;x&quot;&amp;&apos;', e('<b>"x"&\''));
        self::assertSame('¥1,234', yen(1234));
        self::assertSame('-¥500', yen(-500));
        self::assertSame('1.5', decimal_display('1.50'));
        self::assertSame('1,200', decimal_display('1200.00'));
        self::assertSame('-33.33', decimal_display('-33.33'));
        self::assertSame('2026年4月1日', jdate('2026-04-01'));
    }

    public function testFileResponseFilenames(): void
    {
        $header = static function (string $name): string {
            $headers = Response::file('x', 'application/pdf', $name)->headers;
            return $headers['Content-Disposition'];
        };
        $jp = $header('請求書_INV-2026-0054_株式会社見本トレーディング.pdf');
        self::assertStringStartsWith('attachment; filename="INV-2026-0054.pdf"; ', $jp);
        self::assertStringContainsString("filename*=UTF-8''%E8%AB%8B%E6%B1%82%E6%9B%B8_INV-2026-0054_", $jp);
        self::assertStringContainsString('filename="download.csv"', $header('取引先一覧.csv'));
    }

    public function testDocumentTypeConversions(): void
    {
        self::assertSame([DocumentType::Invoice, DocumentType::Delivery], DocumentType::Quote->convertibleTo());
        self::assertContains(DocumentType::Receipt, DocumentType::Invoice->convertibleTo());
        self::assertSame([], DocumentType::Receipt->convertibleTo());
        self::assertSame('INV', DocumentType::Invoice->prefix());
    }
}
