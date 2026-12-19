<?php /** ログイン前のレイアウト @var string $title @var string $content */ ?>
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
<body class="guest">
<main class="guest-main" id="main">
  <?= $content ?>
</main>
<script src="/assets/js/app.js"></script>
</body>
</html>
