<?php

declare(strict_types=1);

namespace App\Pdf;

use App\Core\Config;
use App\Core\ImageUpload;
use App\Core\View;
use App\Domain\DocumentType;
use Mpdf\Config\ConfigVariables;
use Mpdf\Config\FontVariables;
use Mpdf\Mpdf;

/**
 * 帳票 PDF の生成 (A4 縦)。
 * 日本語は TrueType フォント (BIZ UDPゴシック) を埋め込んで文字化けを防ぐ。
 * フォントが見つからない環境では mPDF 同梱の CJK フォント (Sun-ExtA) を使う。
 */
final class PdfRenderer
{
    public const FONT_REGULAR = 'BIZUDPGothic-Regular.ttf';
    public const FONT_BOLD = 'BIZUDPGothic-Bold.ttf';

    private static ?string $fontDir = null;
    private static bool $fontSearched = false;

    /**
     * @param array<string,mixed> $doc       documents の行 (client_name を含む)
     * @param list<array<string,mixed>> $lines
     * @param list<array<string,mixed>> $taxSummaries
     * @param array<string,mixed> $company   自社情報 (発行済みならスナップショット)
     * @param array<string,mixed> $client    取引先情報 (発行済みならスナップショット)
     */
    public function render(array $doc, array $lines, array $taxSummaries, array $company, array $client): PdfResult
    {
        $type = DocumentType::from($doc['doc_type']);
        $mpdf = $this->createMpdf();
        $mpdf->SetTitle($type->label() . ' ' . ($doc['doc_number'] ?? ''));
        $mpdf->SetAuthor((string) (($company['company_name'] ?? '') ?: ($company['trade_name'] ?? '')));
        $mpdf->SetCreator('Invoice System');

        $hasLogo = $this->loadImage($mpdf, 'logo', $company['logo_path'] ?? null);
        $hasSeal = $this->loadImage($mpdf, 'seal', $company['seal_path'] ?? null);

        if (($doc['status'] ?? 'draft') !== 'issued') {
            $mpdf->SetWatermarkText(($doc['status'] ?? '') === 'canceled' ? '取消' : '下書き', 0.08);
            $mpdf->showWatermarkText = true;
            $mpdf->watermark_font = $this->fontFamily();
        }

        $number = (string) ($doc['doc_number'] ?? '');
        $mpdf->SetHTMLFooter(
            '<table class="footer" width="100%"><tr>'
            . '<td>' . e($type->label()) . ($number !== '' ? ' ' . e($number) : ' (未採番)') . '</td>'
            . '<td align="right">{PAGENO} / {nbpg}</td></tr></table>'
        );

        $css = (string) file_get_contents(Config::rootPath('templates/pdf/style.css'));
        $mpdf->WriteHTML($css, \Mpdf\HTMLParserMode::HEADER_CSS);
        $html = View::renderFile('pdf/document', [
            'doc' => $doc,
            'type' => $type,
            'lines' => $lines,
            'taxSummaries' => $taxSummaries,
            'company' => $company,
            'client' => $client,
            'hasLogo' => $hasLogo,
            'hasSeal' => $hasSeal,
        ]);
        $mpdf->WriteHTML($html, \Mpdf\HTMLParserMode::HTML_BODY);

        return new PdfResult($mpdf->Output('', 'S'), count($mpdf->pages), $this->fontDir() !== null);
    }

    /**
     * mPDF の作業フォルダー (フォントのキャッシュも置かれる)。
     * Web サーバーとコマンド (root で実行されることがある) が同じフォルダーを使うと、
     * 先に作った側の所有になって他方が書き込めなくなるため、実行ユーザーごとに分ける。
     */
    private static function tempDir(): string
    {
        $suffix = function_exists('posix_geteuid') ? '-' . posix_geteuid() : '';
        foreach ([Config::rootPath('storage/tmp/mpdf' . $suffix), sys_get_temp_dir() . '/invoice-mpdf' . $suffix] as $dir) {
            if (!is_dir($dir)) {
                @mkdir($dir, 0775, true);
            }
            if (is_dir($dir) && is_writable($dir)) {
                return $dir;
            }
        }
        throw new \RuntimeException('PDF の作業フォルダーに書き込めません (storage/tmp の権限を確認してください)。');
    }

    private function createMpdf(): Mpdf
    {
        $tmp = self::tempDir();
        $config = [
            'mode' => 'utf-8',
            'format' => 'A4',
            'orientation' => 'P',
            'margin_left' => 15,
            'margin_right' => 15,
            'margin_top' => 14,
            'margin_bottom' => 18,
            'margin_footer' => 8,
            'tempDir' => $tmp,
        ];
        $fontDir = $this->fontDir();
        if ($fontDir !== null) {
            $defaults = (new ConfigVariables())->getDefaults();
            $fontDefaults = (new FontVariables())->getDefaults();
            $config['fontDir'] = array_merge($defaults['fontDir'], [$fontDir]);
            $fontFiles = ['R' => self::FONT_REGULAR];
            if (is_file($fontDir . '/' . self::FONT_BOLD)) {
                $fontFiles['B'] = self::FONT_BOLD;
            }
            $config['fontdata'] = $fontDefaults['fontdata'] + ['bizudp' => $fontFiles];
            $config['default_font'] = 'bizudp';
        } else {
            // フォールバック: mPDF 同梱の CJK フォント
            $config['default_font'] = 'sun-exta';
            $config['autoScriptToLang'] = true;
            $config['autoLangToFont'] = true;
        }
        return new Mpdf($config);
    }

    public function fontFamily(): string
    {
        return $this->fontDir() !== null ? 'bizudp' : 'sun-exta';
    }

    /** 日本語フォントのあるディレクトリを探す (環境変数 PDF_FONT_DIR → 既定の場所) */
    public function fontDir(): ?string
    {
        if (self::$fontSearched) {
            return self::$fontDir;
        }
        self::$fontSearched = true;
        $candidates = array_filter([
            Config::get('PDF_FONT_DIR'),
            Config::rootPath('storage/fonts'),
            '/usr/share/fonts/truetype/morisawa',
            '/usr/share/fonts/truetype/bizud-gothic',
            '/usr/share/fonts/truetype/fonts-morisawa-bizud-gothic',
            '/usr/share/fonts/opentype/morisawa',
        ]);
        foreach ($candidates as $dir) {
            if (is_file(rtrim($dir, '/\\') . '/' . self::FONT_REGULAR)) {
                return self::$fontDir = rtrim($dir, '/\\');
            }
        }
        // パッケージによって置き場所が違うので、最後に /usr/share/fonts 以下を探す
        if (is_dir('/usr/share/fonts')) {
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator('/usr/share/fonts', \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $file) {
                if ($file->getFilename() === self::FONT_REGULAR) {
                    return self::$fontDir = $file->getPath();
                }
            }
        }
        return self::$fontDir = null;
    }

    private function loadImage(Mpdf $mpdf, string $name, ?string $relative): bool
    {
        $path = ImageUpload::absolutePath($relative);
        if ($path === null) {
            return false;
        }
        $data = file_get_contents($path);
        if ($data === false) {
            return false;
        }
        $mpdf->imageVars[$name] = $data;
        return true;
    }
}
