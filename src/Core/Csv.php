<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Excel で開ける CSV (UTF-8 BOM 付き、CRLF)。
 * セルが = + - @ タブ CR で始まる場合は先頭に ' を付けて数式として実行されないようにする (CSV インジェクション対策)。
 * ただし数値 (例: -1200) はそのまま出力する。
 */
final class Csv
{
    /**
     * @param list<string> $header
     * @param iterable<array<int,mixed>> $rows
     */
    public static function build(array $header, iterable $rows): string
    {
        $out = "\xEF\xBB\xBF" . self::line($header);
        foreach ($rows as $row) {
            $out .= self::line($row);
        }
        return $out;
    }

    /** @param array<int,mixed> $cells */
    private static function line(array $cells): string
    {
        $escaped = array_map(static function ($cell): string {
            $s = (string) ($cell ?? '');
            if ($s !== '' && preg_match('/^[=+\-@\t\r]/', $s) && !preg_match('/^-?\d+(\.\d+)?$/', $s)) {
                $s = "'" . $s;
            }
            return '"' . str_replace('"', '""', $s) . '"';
        }, array_values($cells));
        return implode(',', $escaped) . "\r\n";
    }
}
