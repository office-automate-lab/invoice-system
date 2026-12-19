<?php

declare(strict_types=1);

namespace App\Core;

/** PHP テンプレートの描画。テンプレート内では e() でエスケープする。 */
final class View
{
    /** @param array<string,mixed> $data */
    public static function render(string $template, array $data = [], ?string $layout = 'layout'): string
    {
        $content = self::renderFile($template, $data);
        if ($layout === null) {
            return $content;
        }
        return self::renderFile($layout, $data + ['content' => $content]);
    }

    /** @param array<string,mixed> $data */
    public static function renderFile(string $template, array $data): string
    {
        $file = Config::rootPath('templates/' . $template . '.php');
        if (!is_file($file)) {
            throw new \RuntimeException("テンプレートがありません: {$template}");
        }
        extract($data, EXTR_SKIP);
        ob_start();
        try {
            include $file;
        } catch (\Throwable $e) {
            ob_end_clean();
            throw $e;
        }
        return (string) ob_get_clean();
    }

    /** @param array<string,mixed> $data */
    public static function page(string $template, array $data = [], int $status = 200): Response
    {
        return Response::html(self::render($template, $data), $status);
    }
}
