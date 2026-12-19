<?php

declare(strict_types=1);

namespace App\Core;

/**
 * ロゴ・印影画像のアップロード。
 * - 2MB 以下 / PNG・JPEG のみ (拡張子ではなく中身 = finfo と getimagesize で判定)
 * - GD で読み込み直して PNG に再エンコードし、画像以外のデータ (埋め込みスクリプト等) を取り除く
 * - ランダムなファイル名で公開ディレクトリの外 (storage/uploads) に保存する
 */
final class ImageUpload
{
    public const MAX_BYTES = 2 * 1024 * 1024;
    private const ALLOWED = ['image/png' => IMAGETYPE_PNG, 'image/jpeg' => IMAGETYPE_JPEG];

    /**
     * @param array<string,mixed> $file $_FILES の 1 要素
     * @param bool $requireUploadedFile テスト以外では true (is_uploaded_file で確認)
     * @return string storage/uploads からの相対パス
     * @throws \InvalidArgumentException 利用者に見せるエラーメッセージ付き
     */
    public static function store(array $file, int $orgId, string $kind, bool $requireUploadedFile = true): string
    {
        $error = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) {
            throw new \InvalidArgumentException('ファイルサイズが大きすぎます (2MB まで)。');
        }
        if ($error !== UPLOAD_ERR_OK) {
            throw new \InvalidArgumentException('ファイルをアップロードできませんでした。');
        }
        $tmp = (string) ($file['tmp_name'] ?? '');
        if ($tmp === '' || !is_file($tmp) || ($requireUploadedFile && !is_uploaded_file($tmp))) {
            throw new \InvalidArgumentException('ファイルをアップロードできませんでした。');
        }
        $size = filesize($tmp);
        if ($size === false || $size === 0 || $size > self::MAX_BYTES) {
            throw new \InvalidArgumentException('ファイルサイズが大きすぎます (2MB まで)。');
        }

        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($tmp);
        if (!is_string($mime) || !isset(self::ALLOWED[$mime])) {
            throw new \InvalidArgumentException('PNG または JPEG の画像を選択してください。');
        }
        $info = @getimagesize($tmp);
        if ($info === false || $info[2] !== self::ALLOWED[$mime]) {
            throw new \InvalidArgumentException('画像ファイルとして読み込めません。');
        }
        [$w, $h] = $info;
        if ($w < 16 || $h < 16 || $w > 5000 || $h > 5000) {
            throw new \InvalidArgumentException('画像の大きさは 16〜5000 ピクセルにしてください。');
        }

        $src = $mime === 'image/png' ? @imagecreatefrompng($tmp) : @imagecreatefromjpeg($tmp);
        if ($src === false) {
            throw new \InvalidArgumentException('画像ファイルとして読み込めません。');
        }

        // 帳票に必要な大きさに縮小しつつ、透過 PNG として保存し直す
        $max = $kind === 'seal' ? 600 : 1200;
        $scale = min(1.0, $max / max($w, $h));
        $nw = max(1, (int) round($w * $scale));
        $nh = max(1, (int) round($h * $scale));
        $dst = imagecreatetruecolor($nw, $nh);
        imagealphablending($dst, false);
        imagesavealpha($dst, true);
        imagefill($dst, 0, 0, imagecolorallocatealpha($dst, 255, 255, 255, 127));
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);

        $dir = self::baseDir() . '/' . $orgId;
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new \RuntimeException('保存先フォルダーを作成できません。');
        }
        $relative = $orgId . '/' . $kind . '-' . bin2hex(random_bytes(16)) . '.png';
        if (!imagepng($dst, self::baseDir() . '/' . $relative, 6)) {
            throw new \RuntimeException('画像を保存できません。');
        }
        imagedestroy($src);
        imagedestroy($dst);
        return $relative;
    }

    /** 保存済み画像の絶対パス (パストラバーサルを防ぐため形式を厳密に確認) */
    public static function absolutePath(?string $relative): ?string
    {
        if ($relative === null || !preg_match('#^\d+/(logo|seal)-[0-9a-f]{32}\.png$#', $relative)) {
            return null;
        }
        $path = self::baseDir() . '/' . $relative;
        return is_file($path) ? $path : null;
    }

    public static function delete(?string $relative): void
    {
        $path = self::absolutePath($relative);
        if ($path !== null) {
            @unlink($path);
        }
    }

    public static function baseDir(): string
    {
        return Config::rootPath('storage/uploads');
    }
}
