<?php /** @var int $status @var string $message */ ?>
<div class="card error-card">
  <div class="error-code"><?= e($status) ?></div>
  <h1 class="h2"><?= e($message) ?></h1>
  <p class="muted">URL が正しいか確認してください。他の事業者のデータは表示できません。</p>
  <p><a class="button" href="/">ダッシュボードへ戻る</a></p>
</div>
