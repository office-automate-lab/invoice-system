<?php
/** 共通レイアウト (ログイン後) @var string $title @var string $content */
use App\Core\Auth;
use App\Core\Session;

$user = Auth::user();
$flashes = Session::takeFlashes();
?>
<!DOCTYPE html>
<html lang="ja" data-theme="light">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="color-scheme" content="light dark">
<title><?= e($title ?? '') ?> | 請求書発行システム</title>
<script src="/assets/js/theme.js"></script>
<link rel="stylesheet" href="/assets/css/app.css">
<link rel="icon" href="/assets/favicon.svg" type="image/svg+xml">
</head>
<body>
<a class="skip-link" href="#main">本文へスキップ</a>
<div class="app">
  <aside class="sidebar" id="sidebar">
    <div class="brand">
      <span class="brand-mark">¥</span>
      <span class="brand-name">請求書発行<small>Invoice System</small></span>
    </div>
    <nav class="nav" aria-label="メインメニュー">
      <a class="nav-link<?= nav_active('/') ?>" href="/"><?= icon('home') ?>ダッシュボード</a>
      <div class="nav-section">書類</div>
      <a class="nav-link<?= nav_active('/documents', 'quote') ?>" href="/documents?type=quote"><?= icon('quote') ?>見積書</a>
      <a class="nav-link<?= nav_active('/documents', 'invoice') ?>" href="/documents?type=invoice"><?= icon('invoice') ?>請求書</a>
      <a class="nav-link<?= nav_active('/documents', 'delivery') ?>" href="/documents?type=delivery"><?= icon('truck') ?>納品書</a>
      <a class="nav-link<?= nav_active('/documents', 'receipt') ?>" href="/documents?type=receipt"><?= icon('receipt') ?>領収書</a>
      <a class="nav-link<?= nav_active('/documents', '') ?>" href="/documents"><?= icon('doc') ?>すべての書類</a>
      <div class="nav-section">管理</div>
      <a class="nav-link<?= nav_active('/payments') ?>" href="/payments"><?= icon('yen') ?>入金管理</a>
      <a class="nav-link<?= nav_active('/clients') ?>" href="/clients"><?= icon('users') ?>取引先</a>
      <a class="nav-link<?= nav_active('/items') ?>" href="/items"><?= icon('box') ?>商品・サービス</a>
      <?php if (Auth::isAdmin()): ?>
        <div class="nav-section">設定</div>
        <a class="nav-link<?= nav_active('/settings/company') ?>" href="/settings/company"><?= icon('building') ?>自社情報</a>
        <a class="nav-link<?= nav_active('/settings/users') ?>" href="/settings/users"><?= icon('users') ?>ユーザー管理</a>
      <?php endif; ?>
    </nav>
  </aside>
  <div class="sidebar-backdrop" data-sidebar-close></div>

  <div class="main-wrap">
    <header class="topbar">
      <button type="button" class="icon-button menu-button" data-sidebar-toggle aria-controls="sidebar" aria-expanded="false" aria-label="メニューを開く"><?= icon('menu') ?></button>
      <div class="topbar-title"><?= e($title ?? '') ?></div>
      <div class="topbar-actions">
        <a class="button button-primary button-sm hide-sm" href="/documents/new?type=invoice"><?= icon('plus') ?>請求書を作成</a>
        <button type="button" class="icon-button" data-theme-toggle aria-label="ライト/ダークモードを切り替え" title="ライト/ダークモード切り替え">
          <span class="theme-icon-light"><?= icon('moon') ?></span><span class="theme-icon-dark"><?= icon('sun') ?></span>
        </button>
        <details class="user-menu">
          <summary class="user-chip"><span class="avatar"><?= e(mb_substr((string) ($user['name'] ?? ''), 0, 1)) ?></span><span class="hide-sm"><?= e($user['name'] ?? '') ?></span></summary>
          <div class="user-menu-panel">
            <div class="muted small"><?= e($user['email'] ?? '') ?><br><?= ($user['role'] ?? '') === 'admin' ? '管理者' : '一般ユーザー' ?></div>
            <a href="/account/password"><?= icon('key') ?>パスワード変更</a>
            <form method="post" action="/logout"><?= csrf_field() ?><button type="submit" class="link-button"><?= icon('logout') ?>ログアウト</button></form>
          </div>
        </details>
      </div>
    </header>

    <main class="content" id="main" tabindex="-1">
      <?php foreach ($flashes as $f): ?>
        <div class="alert alert-<?= e($f['type']) ?>" role="<?= $f['type'] === 'error' ? 'alert' : 'status' ?>"><?= e($f['message']) ?></div>
      <?php endforeach; ?>
      <?= $content ?>
    </main>
  </div>
</div>
<script src="/assets/js/app.js"></script>
</body>
</html>
