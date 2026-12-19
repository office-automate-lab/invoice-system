<?php /** @var array $users @var array $errors @var array $input */ ?>
<div class="page-head"><div><h1 class="h1">ユーザー管理</h1><p class="muted">同じ事業者のデータを扱えるユーザーです。管理者だけが自社情報とユーザーを変更できます。</p></div></div>
<div class="detail-grid">
  <section class="card card-flush detail-main">
    <div class="table-wrap"><table class="table">
      <thead><tr><th>氏名</th><th>メールアドレス</th><th>権限</th><th>最終ログイン</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($users as $u): $locked = $u['locked_until'] !== null && $u['locked_until'] > date('Y-m-d H:i:s'); ?>
        <tr>
          <td><?= e($u['name']) ?></td>
          <td><?= e($u['email']) ?></td>
          <td><?= $u['role'] === 'admin' ? badge('管理者', 'info') : badge('一般', 'neutral') ?></td>
          <td><?= e($u['last_login_at'] ? date('Y/m/d H:i', strtotime($u['last_login_at'])) : '-') ?></td>
          <td><?php if ($locked): ?>
            <form method="post" action="/settings/users/<?= (int) $u['id'] ?>/unlock"><?= csrf_field() ?><button class="button button-sm" type="submit">ロック解除</button></form>
          <?php endif; ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
  </section>
  <aside class="detail-side">
    <form method="post" action="/settings/users" class="card form-stack" novalidate>
      <h2 class="h3">ユーザーを追加</h2>
      <?= csrf_field() ?>
      <label class="field"><span class="label">氏名 <span class="req">必須</span></span>
        <input type="text" name="name" value="<?= e($input['name'] ?? '') ?>" maxlength="50" required<?= invalid($errors, 'name') ?>><?= field_error($errors, 'name') ?></label>
      <label class="field"><span class="label">メールアドレス <span class="req">必須</span></span>
        <input type="email" name="email" value="<?= e($input['email'] ?? '') ?>" maxlength="190" required autocomplete="off"<?= invalid($errors, 'email') ?>><?= field_error($errors, 'email') ?></label>
      <label class="field"><span class="label">初期パスワード <span class="req">必須</span></span>
        <input type="password" name="password" required autocomplete="new-password" minlength="10" maxlength="72"<?= invalid($errors, 'password') ?>>
        <span class="hint">10 文字以上、英字と数字を含める。ログイン後に本人が変更できます。</span><?= field_error($errors, 'password') ?></label>
      <label class="field"><span class="label">権限</span>
        <select name="role"><option value="member"<?= selected($input['role'] ?? '', 'member') ?>>一般</option><option value="admin"<?= selected($input['role'] ?? '', 'admin') ?>>管理者</option></select></label>
      <button type="submit" class="button button-primary button-block">追加する</button>
    </form>
  </aside>
</div>
