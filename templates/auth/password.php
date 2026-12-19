<?php /** @var array $errors */ ?>
<div class="card narrow">
  <h1 class="h2">パスワード変更</h1>
  <form method="post" action="/account/password" class="form-stack" novalidate>
    <?= csrf_field() ?>
    <label class="field">
      <span class="label">現在のパスワード <span class="req">必須</span></span>
      <input type="password" name="current_password" required autocomplete="current-password"<?= invalid($errors, 'current_password') ?>>
      <?= field_error($errors, 'current_password') ?>
    </label>
    <label class="field">
      <span class="label">新しいパスワード <span class="req">必須</span></span>
      <input type="password" name="new_password" required autocomplete="new-password" minlength="10" maxlength="72"<?= invalid($errors, 'new_password') ?>>
      <span class="hint">10 文字以上で、英字と数字を両方含めてください。</span>
      <?= field_error($errors, 'new_password') ?>
    </label>
    <label class="field">
      <span class="label">新しいパスワード (確認) <span class="req">必須</span></span>
      <input type="password" name="new_password_confirmation" required autocomplete="new-password"<?= invalid($errors, 'new_password_confirmation') ?>>
      <?= field_error($errors, 'new_password_confirmation') ?>
    </label>
    <div class="form-actions"><button type="submit" class="button button-primary">変更する</button></div>
  </form>
</div>
