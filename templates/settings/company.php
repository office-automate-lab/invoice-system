<?php /** @var array $company @var array $errors */
$f = static fn (string $k) => e($company[$k] ?? '');
?>
<div class="page-head">
  <div><h1 class="h1">自社情報</h1><p class="muted">帳票に印字される情報です。変更しても、発行済みの書類 (発行時点の情報を保存) には影響しません。</p></div>
</div>
<?php if ($errors !== []): ?><div class="alert alert-error" role="alert">入力内容を確認してください (<?= count($errors) ?> 件)。</div><?php endif; ?>

<div class="detail-grid">
<form method="post" action="/settings/company" class="detail-main" novalidate>
  <?= csrf_field() ?>
  <section class="card">
    <h2 class="h3">基本情報</h2>
    <div class="form-grid">
      <label class="field"><span class="label">会社名</span>
        <input type="text" name="company_name" value="<?= $f('company_name') ?>" maxlength="100"<?= invalid($errors, 'company_name') ?>><?= field_error($errors, 'company_name') ?></label>
      <label class="field"><span class="label">屋号</span>
        <input type="text" name="trade_name" value="<?= $f('trade_name') ?>" maxlength="100"<?= invalid($errors, 'trade_name') ?>>
        <span class="hint">個人事業主は屋号だけでも構いません。</span><?= field_error($errors, 'trade_name') ?></label>
      <label class="field"><span class="label">代表者名</span>
        <input type="text" name="representative" value="<?= $f('representative') ?>" maxlength="50"<?= invalid($errors, 'representative') ?>><?= field_error($errors, 'representative') ?></label>
      <label class="field"><span class="label">郵便番号</span>
        <input type="text" name="postal_code" value="<?= $f('postal_code') ?>" maxlength="8" inputmode="numeric" placeholder="123-4567"<?= invalid($errors, 'postal_code') ?>><?= field_error($errors, 'postal_code') ?></label>
      <label class="field span-2"><span class="label">住所</span>
        <input type="text" name="address1" value="<?= $f('address1') ?>" maxlength="150"<?= invalid($errors, 'address1') ?>><?= field_error($errors, 'address1') ?></label>
      <label class="field span-2"><span class="label">建物名・部屋番号</span>
        <input type="text" name="address2" value="<?= $f('address2') ?>" maxlength="150"<?= invalid($errors, 'address2') ?>><?= field_error($errors, 'address2') ?></label>
      <label class="field"><span class="label">電話番号</span>
        <input type="tel" name="tel" value="<?= $f('tel') ?>" maxlength="20"<?= invalid($errors, 'tel') ?>><?= field_error($errors, 'tel') ?></label>
      <label class="field"><span class="label">FAX</span>
        <input type="tel" name="fax" value="<?= $f('fax') ?>" maxlength="20"<?= invalid($errors, 'fax') ?>><?= field_error($errors, 'fax') ?></label>
      <label class="field"><span class="label">メールアドレス</span>
        <input type="email" name="email" value="<?= $f('email') ?>" maxlength="190"<?= invalid($errors, 'email') ?>><?= field_error($errors, 'email') ?></label>
      <label class="field"><span class="label">Web サイト</span>
        <input type="url" name="website" value="<?= $f('website') ?>" maxlength="190" placeholder="https://"<?= invalid($errors, 'website') ?>><?= field_error($errors, 'website') ?></label>
    </div>
  </section>

  <section class="card">
    <h2 class="h3">適格請求書 (インボイス制度)</h2>
    <div class="form-grid">
      <label class="field span-2"><span class="label">適格請求書発行事業者登録番号</span>
        <input type="text" name="registration_number" value="<?= $f('registration_number') ?>" maxlength="14" placeholder="T1234567890123" autocomplete="off"<?= invalid($errors, 'registration_number') ?>>
        <span class="hint">T と 13 桁の数字。未登録の場合は空欄にしてください (書類に登録番号は印字されません)。</span>
        <?= field_error($errors, 'registration_number') ?></label>
      <label class="field checkbox span-2"><input type="checkbox" name="show_registration_number" value="1"<?= checked(!empty($company['show_registration_number'])) ?>> 帳票に登録番号を表示する</label>
      <label class="field checkbox span-2"><input type="checkbox" name="show_tax_breakdown" value="1"<?= checked(!empty($company['show_tax_breakdown'])) ?>> 税率ごとの対象額と消費税額を表示する (適格請求書の記載事項)</label>
      <label class="field checkbox span-2"><input type="checkbox" name="show_reduced_rate_mark" value="1"<?= checked(!empty($company['show_reduced_rate_mark'])) ?>> 軽減税率 (8%) の明細に「※」を付ける</label>
    </div>
  </section>

  <section class="card">
    <h2 class="h3">計算と既定値</h2>
    <div class="form-grid">
      <label class="field"><span class="label">消費税の端数処理 (既定)</span>
        <select name="rounding_mode">
          <option value="floor"<?= selected($company['rounding_mode'] ?? '', 'floor') ?>>切り捨て</option>
          <option value="round"<?= selected($company['rounding_mode'] ?? '', 'round') ?>>四捨五入</option>
          <option value="ceil"<?= selected($company['rounding_mode'] ?? '', 'ceil') ?>>切り上げ</option>
        </select><?= field_error($errors, 'rounding_mode') ?></label>
      <label class="field"><span class="label">単価の税区分 (既定)</span>
        <select name="price_mode">
          <option value="exclusive"<?= selected($company['price_mode'] ?? '', 'exclusive') ?>>税抜</option>
          <option value="inclusive"<?= selected($company['price_mode'] ?? '', 'inclusive') ?>>税込</option>
        </select><?= field_error($errors, 'price_mode') ?></label>
      <label class="field"><span class="label">支払期限 (発行日から何日後)</span>
        <input type="number" name="payment_terms_days" value="<?= $f('payment_terms_days') ?>" min="0" max="365"<?= invalid($errors, 'payment_terms_days') ?>><?= field_error($errors, 'payment_terms_days') ?></label>
      <label class="field"><span class="label">見積書の有効期限 (日数)</span>
        <input type="number" name="quote_valid_days" value="<?= $f('quote_valid_days') ?>" min="0" max="365"<?= invalid($errors, 'quote_valid_days') ?>><?= field_error($errors, 'quote_valid_days') ?></label>
      <label class="field span-2"><span class="label">請求書の備考 (初期値)</span>
        <textarea name="default_note" rows="3" maxlength="2000"<?= invalid($errors, 'default_note') ?>><?= $f('default_note') ?></textarea><?= field_error($errors, 'default_note') ?></label>
    </div>
  </section>

  <section class="card">
    <h2 class="h3">振込先口座</h2>
    <div class="form-grid">
      <label class="field"><span class="label">銀行名</span>
        <input type="text" name="bank_name" value="<?= $f('bank_name') ?>" maxlength="50"<?= invalid($errors, 'bank_name') ?>><?= field_error($errors, 'bank_name') ?></label>
      <label class="field"><span class="label">支店名</span>
        <input type="text" name="bank_branch" value="<?= $f('bank_branch') ?>" maxlength="50"<?= invalid($errors, 'bank_branch') ?>><?= field_error($errors, 'bank_branch') ?></label>
      <label class="field"><span class="label">口座種別</span>
        <select name="bank_account_type">
          <?php foreach (['普通', '当座', '貯蓄'] as $t): ?><option<?= selected($company['bank_account_type'] ?? '普通', $t) ?>><?= e($t) ?></option><?php endforeach; ?>
        </select><?= field_error($errors, 'bank_account_type') ?></label>
      <label class="field"><span class="label">口座番号</span>
        <input type="text" name="bank_account_number" value="<?= $f('bank_account_number') ?>" maxlength="8" inputmode="numeric" autocomplete="off"<?= invalid($errors, 'bank_account_number') ?>><?= field_error($errors, 'bank_account_number') ?></label>
      <label class="field span-2"><span class="label">口座名義 (カナ)</span>
        <input type="text" name="bank_account_holder" value="<?= $f('bank_account_holder') ?>" maxlength="100"<?= invalid($errors, 'bank_account_holder') ?>><?= field_error($errors, 'bank_account_holder') ?></label>
    </div>
  </section>
  <div class="sticky-actions"><button type="submit" class="button button-primary">保存する</button></div>
</form>

<aside class="detail-side">
  <?php foreach (['logo' => ['ロゴ', 'logo_path', '帳票の右上に表示します。横長の画像がおすすめです。'], 'seal' => ['印影 (角印)', 'seal_path', '会社名の右に表示します。背景が透明な PNG がおすすめです。']] as $kind => [$label, $col, $help]): ?>
  <section class="card">
    <h2 class="h3"><?= e($label) ?></h2>
    <div class="image-preview image-<?= e($kind) ?>">
      <?php if (!empty($company[$col])): ?>
        <img src="/company-image/<?= e($kind) ?>?v=<?= e(substr(md5((string) $company[$col]), 0, 8)) ?>" alt="<?= e($label) ?>">
      <?php else: ?><span class="muted small">未登録</span><?php endif; ?>
    </div>
    <form method="post" action="/settings/company/image" enctype="multipart/form-data" class="form-stack" data-image-form>
      <?= csrf_field() ?>
      <input type="hidden" name="kind" value="<?= e($kind) ?>">
      <input type="hidden" name="MAX_FILE_SIZE" value="2097152">
      <label class="field"><span class="visually-hidden"><?= e($label) ?>画像</span>
        <input type="file" name="image" accept="image/png,image/jpeg" required data-max-bytes="2097152"></label>
      <p class="hint"><?= e($help) ?> PNG / JPEG、2MB まで。</p>
      <button type="submit" class="button button-block">アップロード</button>
    </form>
    <?php if (!empty($company[$col])): ?>
      <form method="post" action="/settings/company/image">
        <?= csrf_field() ?><input type="hidden" name="kind" value="<?= e($kind) ?>"><input type="hidden" name="remove" value="1">
        <button type="submit" class="button button-block button-danger-ghost" data-confirm="<?= e($label) ?>画像を外しますか？">画像を外す</button>
      </form>
    <?php endif; ?>
  </section>
  <?php endforeach; ?>
</aside>
</div>
