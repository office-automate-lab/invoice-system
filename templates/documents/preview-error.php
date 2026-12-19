<?php /** @var array $errors */ ?>
<div class="card narrow">
  <h1 class="h2">プレビューできません</h1>
  <p>入力内容に次の誤りがあります。作成画面に戻って修正してください。</p>
  <ul class="error-list">
    <?php foreach ($errors as $message): ?><li><?= e($message) ?></li><?php endforeach; ?>
  </ul>
</div>
