<?php /** @var array $item @var array $errors @var ?int $id @var string $title */ ?>
<div class="page-head"><div><h1 class="h1"><?= e($title) ?></h1></div></div>
<?php if ($errors !== []): ?><div class="alert alert-error" role="alert">入力内容を確認してください (<?= count($errors) ?> 件)。</div><?php endif; ?>
<form method="post" action="<?= $id === null ? '/items' : '/items/' . (int) $id ?>" class="card" novalidate>
  <?= csrf_field() ?>
  <div class="form-grid">
    <label class="field">
      <span class="label">商品コード</span>
      <input type="text" name="code" value="<?= e($item['code'] ?? '') ?>" maxlength="30" placeholder="例: WEB-001"<?= invalid($errors, 'code') ?>>
      <?= field_error($errors, 'code') ?>
    </label>
    <div></div>
    <label class="field span-2">
      <span class="label">商品名 <span class="req">必須</span></span>
      <input type="text" name="name" value="<?= e($item['name'] ?? '') ?>" maxlength="200" required<?= invalid($errors, 'name') ?>>
      <?= field_error($errors, 'name') ?>
    </label>
    <label class="field">
      <span class="label">単価 (円) <span class="req">必須</span></span>
      <input type="text" name="unit_price" inputmode="decimal" value="<?= e(isset($item['unit_price']) ? str_replace(',', '', decimal_display($item['unit_price'])) : '') ?>" required<?= invalid($errors, 'unit_price') ?>>
      <span class="hint">小数 2 桁まで。値引きはマイナスで入力します。</span>
      <?= field_error($errors, 'unit_price') ?>
    </label>
    <label class="field">
      <span class="label">単位</span>
      <input type="text" name="unit" value="<?= e($item['unit'] ?? '') ?>" maxlength="10" list="unit-list" placeholder="式・個・時間・月"<?= invalid($errors, 'unit') ?>>
      <datalist id="unit-list"><option value="式"><option value="個"><option value="件"><option value="時間"><option value="月"><option value="人日"><option value="本"><option value="kg"></datalist>
      <?= field_error($errors, 'unit') ?>
    </label>
    <fieldset class="field span-2">
      <legend class="label">消費税率</legend>
      <div class="segmented">
        <label><input type="radio" name="tax_rate" value="10"<?= checked((int) ($item['tax_rate'] ?? 10) === 10) ?>><span>10% (標準)</span></label>
        <label><input type="radio" name="tax_rate" value="8"<?= checked((int) ($item['tax_rate'] ?? 10) === 8) ?>><span>8% (軽減: 飲食料品など)</span></label>
        <label><input type="radio" name="tax_rate" value="0"<?= checked((int) ($item['tax_rate'] ?? 10) === 0) ?>><span>対象外 (立替金など)</span></label>
      </div>
      <?= field_error($errors, 'tax_rate') ?>
    </fieldset>
    <label class="field span-2">
      <span class="label">メモ</span>
      <input type="text" name="note" value="<?= e($item['note'] ?? '') ?>" maxlength="200"<?= invalid($errors, 'note') ?>>
      <?= field_error($errors, 'note') ?>
    </label>
    <label class="field checkbox span-2"><input type="checkbox" name="is_active" value="1"<?= checked(!empty($item['is_active'])) ?>> 書類作成時の候補に表示する</label>
  </div>
  <div class="form-actions">
    <?php if ($id !== null): ?>
      <button type="submit" class="button button-danger-ghost push-left" form="delete-item" data-confirm="この商品を削除しますか？ (作成済みの書類には影響しません)"><?= icon('trash') ?>削除</button>
    <?php endif; ?>
    <a class="button button-ghost" href="/items">キャンセル</a>
    <button type="submit" class="button button-primary"><?= $id === null ? '登録する' : '保存する' ?></button>
  </div>
</form>
<?php if ($id !== null): ?>
<form method="post" action="/items/<?= (int) $id ?>/delete" id="delete-item"><?= csrf_field() ?></form>
<?php endif; ?>
