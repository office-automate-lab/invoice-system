<?php /** @var array $client @var array $errors @var ?int $id @var string $title @var string $returnTo */ ?>
<div class="page-head"><div><h1 class="h1"><?= e($title) ?></h1></div></div>
<?php if ($errors !== []): ?><div class="alert alert-error" role="alert">入力内容を確認してください (<?= count($errors) ?> 件)。</div><?php endif; ?>
<form method="post" action="<?= $id === null ? '/clients' : '/clients/' . (int) $id ?>" class="card" novalidate>
  <?= csrf_field() ?>
  <input type="hidden" name="return_to" value="<?= e($returnTo) ?>">
  <div class="form-grid">
    <label class="field span-2">
      <span class="label">取引先名 <span class="req">必須</span></span>
      <input type="text" name="name" value="<?= e($client['name'] ?? '') ?>" maxlength="100" required placeholder="例: 株式会社サンプル商事"<?= invalid($errors, 'name') ?>>
      <?= field_error($errors, 'name') ?>
    </label>
    <label class="field">
      <span class="label">フリガナ</span>
      <input type="text" name="name_kana" value="<?= e($client['name_kana'] ?? '') ?>" maxlength="100" placeholder="サンプルショウジ"<?= invalid($errors, 'name_kana') ?>>
      <span class="hint">一覧の並び順に使います。ひらがなはカタカナに変換します。</span>
      <?= field_error($errors, 'name_kana') ?>
    </label>
    <fieldset class="field">
      <legend class="label">敬称</legend>
      <div class="segmented">
        <label><input type="radio" name="honorific" value="御中"<?= checked(($client['honorific'] ?? '御中') === '御中') ?>><span>御中 (法人)</span></label>
        <label><input type="radio" name="honorific" value="様"<?= checked(($client['honorific'] ?? '') === '様') ?>><span>様 (個人)</span></label>
      </div>
      <?= field_error($errors, 'honorific') ?>
    </fieldset>
    <label class="field">
      <span class="label">部署名</span>
      <input type="text" name="department" value="<?= e($client['department'] ?? '') ?>" maxlength="100"<?= invalid($errors, 'department') ?>>
      <?= field_error($errors, 'department') ?>
    </label>
    <label class="field">
      <span class="label">担当者名</span>
      <input type="text" name="contact_person" value="<?= e($client['contact_person'] ?? '') ?>" maxlength="50"<?= invalid($errors, 'contact_person') ?>>
      <?= field_error($errors, 'contact_person') ?>
    </label>
    <label class="field">
      <span class="label">郵便番号</span>
      <input type="text" name="postal_code" value="<?= e($client['postal_code'] ?? '') ?>" maxlength="8" inputmode="numeric" placeholder="123-4567" autocomplete="postal-code"<?= invalid($errors, 'postal_code') ?>>
      <?= field_error($errors, 'postal_code') ?>
    </label>
    <div></div>
    <label class="field span-2">
      <span class="label">住所</span>
      <input type="text" name="address1" value="<?= e($client['address1'] ?? '') ?>" maxlength="150" placeholder="都道府県・市区町村・番地"<?= invalid($errors, 'address1') ?>>
      <?= field_error($errors, 'address1') ?>
    </label>
    <label class="field span-2">
      <span class="label">建物名・部屋番号</span>
      <input type="text" name="address2" value="<?= e($client['address2'] ?? '') ?>" maxlength="150"<?= invalid($errors, 'address2') ?>>
      <?= field_error($errors, 'address2') ?>
    </label>
    <label class="field">
      <span class="label">電話番号</span>
      <input type="tel" name="tel" value="<?= e($client['tel'] ?? '') ?>" maxlength="20" placeholder="03-0000-0000"<?= invalid($errors, 'tel') ?>>
      <?= field_error($errors, 'tel') ?>
    </label>
    <label class="field">
      <span class="label">メールアドレス</span>
      <input type="email" name="email" value="<?= e($client['email'] ?? '') ?>" maxlength="190"<?= invalid($errors, 'email') ?>>
      <?= field_error($errors, 'email') ?>
    </label>
    <label class="field span-2">
      <span class="label">メモ</span>
      <textarea name="note" rows="3" maxlength="1000"<?= invalid($errors, 'note') ?>><?= e($client['note'] ?? '') ?></textarea>
      <?= field_error($errors, 'note') ?>
    </label>
  </div>
  <div class="form-actions">
    <a class="button button-ghost" href="<?= $returnTo !== '' ? e($returnTo) : ($id === null ? '/clients' : '/clients/' . (int) $id) ?>">キャンセル</a>
    <button type="submit" class="button button-primary"><?= $id === null ? '登録する' : '保存する' ?></button>
  </div>
</form>
