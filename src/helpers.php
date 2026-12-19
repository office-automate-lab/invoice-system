<?php

declare(strict_types=1);

use App\Core\Csrf;

/**
 * テンプレート用の小さなヘルパー関数。
 * HTML に出力する値は必ず e() を通すこと。
 */

if (!function_exists('e')) {
    /** HTML エスケープ (属性値にも使える) */
    function e(mixed $value): string
    {
        if ($value === null) {
            return '';
        }
        if (is_bool($value)) {
            $value = $value ? '1' : '0';
        }
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
    }
}

/** 円表記: 1234 → "¥1,234"、-500 → "-¥500" */
function yen(int|string|float|null $amount): string
{
    $n = (int) $amount;
    return ($n < 0 ? '-' : '') . '¥' . number_format(abs($n));
}

/** 円表記 (記号なし): 1234 → "1,234" */
function amount(int|string|float|null $amount): string
{
    $n = (int) $amount;
    return ($n < 0 ? '-' : '') . number_format(abs($n));
}

/** 数量・単価の表示: 末尾の 0 を省く。"1.50" → "1.5"、"1200.00" → "1,200" */
function decimal_display(int|string|float|null $value): string
{
    $s = (string) ($value ?? '0');
    $negative = str_starts_with($s, '-');
    $s = ltrim($s, '-');
    [$int, $frac] = array_pad(explode('.', $s, 2), 2, '');
    $frac = rtrim($frac, '0');
    $out = number_format((int) $int) . ($frac !== '' ? '.' . $frac : '');
    return ($negative && $out !== '0' ? '-' : '') . $out;
}

/** 日付表示: "2026-04-01" → "2026年4月1日" */
function jdate(?string $date): string
{
    if ($date === null || $date === '') {
        return '';
    }
    $ts = strtotime($date);
    return $ts === false ? '' : date('Y年n月j日', $ts);
}

/** 日付表示 (短い): "2026-04-01" → "2026/04/01" */
function sdate(?string $date): string
{
    if ($date === null || $date === '') {
        return '';
    }
    $ts = strtotime($date);
    return $ts === false ? '' : date('Y/m/d', $ts);
}

/** CSRF トークンの hidden input */
function csrf_field(): string
{
    return '<input type="hidden" name="_token" value="' . e(Csrf::token()) . '">';
}

function selected(mixed $a, mixed $b): string
{
    return (string) $a === (string) $b ? ' selected' : '';
}

function checked(mixed $value): string
{
    return $value ? ' checked' : '';
}

/** クエリ文字列を組み立てる (空の値は省く) */
function query_string(array $params): string
{
    $params = array_filter($params, static fn ($v) => $v !== null && $v !== '');
    return $params ? '?' . http_build_query($params) : '';
}

/** 項目の下に出すエラーメッセージ */
function field_error(array $errors, string $key): string
{
    return isset($errors[$key])
        ? '<p class="field-error" id="err-' . e(str_replace('.', '-', $key)) . '">' . e($errors[$key]) . '</p>'
        : '';
}

/** エラーがある項目の属性 (aria-invalid) */
function invalid(array $errors, string $key): string
{
    return isset($errors[$key])
        ? ' aria-invalid="true" aria-describedby="err-' . e(str_replace('.', '-', $key)) . '"'
        : '';
}

/** 現在のパスがナビゲーション項目に該当するか */
function nav_active(string $prefix, ?string $type = null): string
{
    $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
    if ($prefix === '/') {
        return $path === '/' ? ' is-active' : '';
    }
    if (!str_starts_with($path, $prefix)) {
        return '';
    }
    if ($type !== null) {
        return (($_GET['type'] ?? '') === $type) ? ' is-active' : '';
    }
    return ' is-active';
}

/** SVG アイコン (stroke 型、24x24) */
function icon(string $name): string
{
    $paths = [
        'home' => '<path d="M3 11l9-8 9 8"/><path d="M5 10v10h14V10"/>',
        'doc' => '<path d="M14 3H6a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V9z"/><path d="M14 3v6h6"/>',
        'quote' => '<path d="M14 3H6a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V9z"/><path d="M14 3v6h6"/><path d="M8 13h8M8 17h5"/>',
        'invoice' => '<rect x="4" y="3" width="16" height="18" rx="2"/><path d="M8 8h8M8 12h8M8 16h4"/>',
        'truck' => '<path d="M3 6h11v10H3zM14 10h4l3 3v3h-7"/><circle cx="7" cy="18" r="1.6"/><circle cx="17" cy="18" r="1.6"/>',
        'receipt' => '<path d="M6 3h12v18l-3-2-3 2-3-2-3 2z"/><path d="M9 8h6M9 12h6"/>',
        'yen' => '<path d="M6 4l6 8 6-8M12 12v8M8 13h8M8 17h8"/>',
        'users' => '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c.8-3.5 3.4-5.5 6.5-5.5s5.7 2 6.5 5.5"/><path d="M16 4.5a3.5 3.5 0 0 1 0 7M18 14.8c1.8.8 3 2.6 3.5 5.2"/>',
        'box' => '<path d="M3 7l9-4 9 4v10l-9 4-9-4z"/><path d="M3 7l9 4 9-4M12 11v10"/>',
        'building' => '<rect x="4" y="3" width="16" height="18" rx="1"/><path d="M9 7h1M14 7h1M9 11h1M14 11h1M9 15h1M14 15h1"/>',
        'key' => '<circle cx="8" cy="15" r="4"/><path d="M11 12l9-9M17 6l3 3"/>',
        'plus' => '<path d="M12 5v14M5 12h14"/>',
        'download' => '<path d="M12 4v11M7 10l5 5 5-5M5 20h14"/>',
        'print' => '<path d="M6 9V3h12v6"/><rect x="3" y="9" width="18" height="8" rx="2"/><path d="M6 14h12v7H6z"/>',
        'moon' => '<path d="M20 14.5A8 8 0 0 1 9.5 4a8 8 0 1 0 10.5 10.5z"/>',
        'sun' => '<circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M2 12h2M20 12h2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/>',
        'menu' => '<path d="M4 6h16M4 12h16M4 18h16"/>',
        'logout' => '<path d="M15 4h4v16h-4M10 8l-4 4 4 4M6 12h10"/>',
        'search' => '<circle cx="11" cy="11" r="6.5"/><path d="M16 16l4.5 4.5"/>',
        'trash' => '<path d="M4 7h16M9 7V4h6v3M6 7l1 13h10l1-13"/>',
        'copy' => '<rect x="8" y="8" width="12" height="12" rx="2"/><path d="M16 8V5a1 1 0 0 0-1-1H5a1 1 0 0 0-1 1v10a1 1 0 0 0 1 1h3"/>',
        'arrow' => '<path d="M5 12h14M13 6l6 6-6 6"/>',
        'alert' => '<path d="M12 3l10 18H2z"/><path d="M12 10v5M12 18h.01"/>',
    ];
    return '<svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
        . ($paths[$name] ?? '') . '</svg>';
}

/** 入金ステータス・書類状態のバッジ */
function badge(string $text, string $variant): string
{
    return '<span class="badge badge-' . e($variant) . '">' . e($text) . '</span>';
}
