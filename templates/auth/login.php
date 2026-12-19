<?php /** @var string $email @var ?string $error */ ?>
<div class="login-card card">
  <div class="login-brand"><span class="brand-mark">¥</span>
    <div><div class="login-title">請求書発行システム</div><div class="muted small">見積書・請求書・納品書・領収書</div></div>
  </div>
  <?php if ($error !== null): ?>
    <div class="alert alert-error" role="alert"><?= e($error) ?></div>
  <?php endif; ?>
  <form method="post" action="/login" class="form-stack" novalidate>
    <?= csrf_field() ?>
    <label class="field">
      <span class="label">メールアドレス</span>
      <input type="email" name="email" value="<?= e($email) ?>" required autocomplete="username" autofocus maxlength="190">
    </label>
    <label class="field">
      <span class="label">パスワード</span>
      <input type="password" name="password" required autocomplete="current-password" maxlength="72">
    </label>
    <button type="submit" class="button button-primary button-block">ログイン</button>
  </form>
  <p class="muted small login-note">デモ環境のログイン情報は README の「デモ用アカウント」を参照してください。<br>5 回続けて失敗すると 15 分間ロックされます。</p>
  <button type="button" class="icon-button login-theme" data-theme-toggle aria-label="ライト/ダークモードを切り替え"><span class="theme-icon-light"><?= icon('moon') ?></span><span class="theme-icon-dark"><?= icon('sun') ?></span></button>
</div>
