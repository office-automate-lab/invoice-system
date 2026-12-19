<?php
/**
 * 書類の作成・編集フォーム。金額は public/assets/js/calc.js でリアルタイムに計算する (保存時はサーバーで再計算)。
 * @var App\Domain\DocumentType $type @var array $doc @var array $lines @var array $errors @var ?int $id
 * @var array $clients @var array $items @var string $title
 */
use App\Domain\DocumentType;

$action = $id === null ? '/documents' : '/documents/' . $id;
$rates = ['10' => '10%', '8' => '8% (軽減)', '0' => '対象外'];
$lineFieldErrors = array_filter($errors, static fn ($k) => str_starts_with((string) $k, 'lines.'), ARRAY_FILTER_USE_KEY);
?>
<div class="page-head">
  <div>
    <h1 class="h1"><?= e($title) ?></h1>
    <p class="muted">下書き保存した書類は何度でも編集できます。発行すると書類番号が付き、編集できなくなります。</p>
  </div>
</div>

<?php if ($errors !== []): ?>
  <div class="alert alert-error" role="alert" tabindex="-1" data-autofocus>
    <strong>入力内容を確認してください (<?= count($errors) ?> 件)</strong>
    <ul class="error-list">
      <?php foreach ($errors as $message): ?><li><?= e($message) ?></li><?php endforeach; ?>
    </ul>
  </div>
<?php endif; ?>

<form method="post" action="<?= e($action) ?>" class="doc-form" id="doc-form" novalidate data-doc-form>
  <?= csrf_field() ?>
  <input type="hidden" name="doc_type" value="<?= e($type->value) ?>">

  <section class="card">
    <h2 class="h3">基本情報</h2>
    <div class="form-grid">
      <label class="field span-2">
        <span class="label">取引先 <span class="req">必須</span></span>
        <select name="client_id" required<?= invalid($errors, 'client_id') ?>>
          <option value="">選択してください</option>
          <?php foreach ($clients as $c): ?>
            <option value="<?= (int) $c['id'] ?>"<?= selected($doc['client_id'] ?? '', $c['id']) ?>><?= e($c['name']) ?> <?= e($c['honorific']) ?></option>
          <?php endforeach; ?>
        </select>
        <span class="hint"><a href="/clients/new?return_to=<?= e(rawurlencode('/documents/new?type=' . $type->value)) ?>">＋ 取引先を新しく登録</a><?= $id !== null ? ' (入力中の内容は保存されません)' : '' ?></span>
        <?= field_error($errors, 'client_id') ?>
      </label>
      <?php if ($type !== DocumentType::Receipt): ?>
      <label class="field span-2">
        <span class="label">件名</span>
        <input type="text" name="title" value="<?= e($doc['title'] ?? '') ?>" maxlength="200" placeholder="例: Web サイト保守 4月分"<?= invalid($errors, 'title') ?>>
        <?= field_error($errors, 'title') ?>
      </label>
      <?php else: ?>
      <label class="field span-2">
        <span class="label">但し書き <span class="req">必須</span></span>
        <input type="text" name="receipt_purpose" value="<?= e($doc['receipt_purpose'] ?? '') ?>" maxlength="100" required placeholder="例: お品代として"<?= invalid($errors, 'receipt_purpose') ?>>
        <?= field_error($errors, 'receipt_purpose') ?>
      </label>
      <input type="hidden" name="title" value="<?= e($doc['title'] ?? '') ?>">
      <?php endif; ?>

      <label class="field">
        <span class="label"><?= $type === DocumentType::Receipt ? '受領日' : '発行日' ?> <span class="req">必須</span></span>
        <input type="date" name="issue_date" value="<?= e($doc['issue_date'] ?? '') ?>" required data-issue-date<?= invalid($errors, 'issue_date') ?>>
        <?= field_error($errors, 'issue_date') ?>
      </label>
      <?php if ($type === DocumentType::Invoice): ?>
        <label class="field">
          <span class="label">支払期限 <span class="req">必須</span></span>
          <input type="date" name="due_date" value="<?= e($doc['due_date'] ?? '') ?>" required<?= invalid($errors, 'due_date') ?>>
          <span class="hint quick-dates" data-quick-dates="due_date">
            <button type="button" class="chip" data-days="end-of-next-month">翌月末</button>
            <button type="button" class="chip" data-days="30">30日後</button>
            <button type="button" class="chip" data-days="14">14日後</button>
          </span>
          <?= field_error($errors, 'due_date') ?>
        </label>
      <?php elseif ($type === DocumentType::Quote): ?>
        <label class="field">
          <span class="label">有効期限</span>
          <input type="date" name="valid_until" value="<?= e($doc['valid_until'] ?? '') ?>"<?= invalid($errors, 'valid_until') ?>>
          <?= field_error($errors, 'valid_until') ?>
        </label>
      <?php elseif ($type === DocumentType::Delivery): ?>
        <label class="field">
          <span class="label">納品日</span>
          <input type="date" name="delivery_date" value="<?= e($doc['delivery_date'] ?? '') ?>"<?= invalid($errors, 'delivery_date') ?>>
          <?= field_error($errors, 'delivery_date') ?>
        </label>
      <?php else: ?>
        <div></div>
      <?php endif; ?>

      <fieldset class="field">
        <legend class="label">単価の税区分</legend>
        <div class="segmented">
          <label><input type="radio" name="price_mode" value="exclusive"<?= checked(($doc['price_mode'] ?? 'exclusive') === 'exclusive') ?> data-calc-input><span>税抜</span></label>
          <label><input type="radio" name="price_mode" value="inclusive"<?= checked(($doc['price_mode'] ?? '') === 'inclusive') ?> data-calc-input><span>税込</span></label>
        </div>
      </fieldset>
      <label class="field">
        <span class="label">消費税の端数処理</span>
        <select name="rounding_mode" data-calc-input>
          <option value="floor"<?= selected($doc['rounding_mode'] ?? 'floor', 'floor') ?>>切り捨て</option>
          <option value="round"<?= selected($doc['rounding_mode'] ?? '', 'round') ?>>四捨五入</option>
          <option value="ceil"<?= selected($doc['rounding_mode'] ?? '', 'ceil') ?>>切り上げ</option>
        </select>
        <span class="hint">税率ごとに 1 回だけ端数処理します。</span>
      </label>
    </div>
  </section>

  <section class="card">
    <div class="card-head">
      <h2 class="h3">明細</h2>
      <span class="muted small">品名に商品名を入力すると候補が表示され、単価・税率が入ります。最大 200 行。</span>
    </div>
    <?= field_error($errors, 'lines') ?>
    <div class="table-wrap">
      <table class="lines-table" data-lines>
        <thead>
          <tr>
            <th class="col-no">No.</th>
            <th class="col-desc">品名・内容</th>
            <th class="col-qty">数量</th>
            <th class="col-unit">単位</th>
            <th class="col-price">単価</th>
            <th class="col-rate">税率</th>
            <th class="col-amount">金額</th>
            <th class="col-del"><span class="visually-hidden">削除</span></th>
          </tr>
        </thead>
        <tbody data-lines-body>
        <?php foreach ($lines as $i => $l): $k = 'lines.' . $i; ?>
          <tr data-line>
            <td class="col-no" data-line-no><?= $i + 1 ?></td>
            <td class="col-desc">
              <input type="hidden" name="lines[<?= $i ?>][item_id]" value="<?= e($l['item_id'] ?? '') ?>" data-field="item_id">
              <input type="text" name="lines[<?= $i ?>][description]" value="<?= e($l['description'] ?? '') ?>" maxlength="200" list="items-list" aria-label="品名" data-field="description"<?= invalid($errors, $k . '.description') ?>>
            </td>
            <td class="col-qty"><input type="text" inputmode="decimal" name="lines[<?= $i ?>][quantity]" value="<?= e($l['quantity'] ?? '') ?>" aria-label="数量" data-field="quantity" data-calc-input<?= invalid($errors, $k . '.quantity') ?>></td>
            <td class="col-unit"><input type="text" name="lines[<?= $i ?>][unit]" value="<?= e($l['unit'] ?? '') ?>" maxlength="10" aria-label="単位" data-field="unit"<?= invalid($errors, $k . '.unit') ?>></td>
            <td class="col-price"><input type="text" inputmode="decimal" name="lines[<?= $i ?>][unit_price]" value="<?= e($l['unit_price'] ?? '') ?>" aria-label="単価" data-field="unit_price" data-calc-input<?= invalid($errors, $k . '.unit_price') ?>></td>
            <td class="col-rate">
              <select name="lines[<?= $i ?>][tax_rate]" aria-label="税率" data-field="tax_rate" data-calc-input>
                <?php foreach ($rates as $value => $label): ?>
                  <option value="<?= $value ?>"<?= selected($l['tax_rate'] ?? '10', $value) ?>><?= e($label) ?></option>
                <?php endforeach; ?>
              </select>
            </td>
            <td class="col-amount num" data-line-amount>-</td>
            <td class="col-del"><button type="button" class="icon-button" data-remove-line aria-label="この行を削除"><?= icon('trash') ?></button></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php if ($lineFieldErrors !== []): ?>
      <ul class="error-list small"><?php foreach ($lineFieldErrors as $m): ?><li><?= e($m) ?></li><?php endforeach; ?></ul>
    <?php endif; ?>
    <div class="lines-actions">
      <button type="button" class="button button-ghost" data-add-line><?= icon('plus') ?>行を追加</button>
      <span class="muted small" data-line-count></span>
    </div>

    <template data-line-template>
      <tr data-line>
        <td class="col-no" data-line-no></td>
        <td class="col-desc">
          <input type="hidden" name="lines[__i__][item_id]" value="" data-field="item_id">
          <input type="text" name="lines[__i__][description]" maxlength="200" list="items-list" aria-label="品名" data-field="description">
        </td>
        <td class="col-qty"><input type="text" inputmode="decimal" name="lines[__i__][quantity]" value="1" aria-label="数量" data-field="quantity" data-calc-input></td>
        <td class="col-unit"><input type="text" name="lines[__i__][unit]" maxlength="10" aria-label="単位" data-field="unit"></td>
        <td class="col-price"><input type="text" inputmode="decimal" name="lines[__i__][unit_price]" aria-label="単価" data-field="unit_price" data-calc-input></td>
        <td class="col-rate">
          <select name="lines[__i__][tax_rate]" aria-label="税率" data-field="tax_rate" data-calc-input>
            <?php foreach ($rates as $value => $label): ?><option value="<?= $value ?>"><?= e($label) ?></option><?php endforeach; ?>
          </select>
        </td>
        <td class="col-amount num" data-line-amount>-</td>
        <td class="col-del"><button type="button" class="icon-button" data-remove-line aria-label="この行を削除"><?= icon('trash') ?></button></td>
      </tr>
    </template>
    <datalist id="items-list">
      <?php foreach ($items as $item): ?><option value="<?= e($item['name']) ?>"><?= e(($item['code'] !== '' ? $item['code'] . ' ' : '') . yen($item['unit_price']) . ' / ' . $item['unit']) ?></option><?php endforeach; ?>
    </datalist>
    <script type="application/json" id="items-data"><?= json_encode($items, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
  </section>

  <div class="form-bottom">
    <section class="card">
      <label class="field">
        <span class="label">備考</span>
        <textarea name="notes" rows="5" maxlength="2000"<?= invalid($errors, 'notes') ?>><?= e($doc['notes'] ?? '') ?></textarea>
        <?= field_error($errors, 'notes') ?>
      </label>
    </section>

    <section class="card totals-card" aria-live="polite">
      <h2 class="h3">合計</h2>
      <dl class="totals-list">
        <dt>小計 (税抜)</dt><dd data-total="subtotal">-</dd>
        <dt>消費税</dt><dd data-total="tax">-</dd>
        <dt class="grand">合計 (税込)</dt><dd class="grand" data-total="total">-</dd>
      </dl>
      <table class="table table-compact" data-breakdown>
        <thead><tr><th>税率</th><th class="num">対象額 (税抜)</th><th class="num">消費税</th></tr></thead>
        <tbody></tbody>
      </table>
      <p class="hint" data-calc-message></p>
    </section>
  </div>

  <div class="sticky-actions">
    <a class="button button-ghost" href="<?= $id === null ? '/documents?type=' . e($type->value) : '/documents/' . (int) $id ?>">キャンセル</a>
    <button type="submit" class="button" formaction="/documents/preview" formtarget="_blank" data-preview><?= icon('doc') ?>PDF プレビュー</button>
    <button type="submit" class="button" name="action" value="draft">下書き保存</button>
    <button type="submit" class="button button-primary" name="action" value="issue" data-confirm="発行すると書類番号が付き、内容を編集できなくなります。発行しますか？">保存して発行</button>
  </div>
</form>
<script src="/assets/js/calc.js"></script>
<script src="/assets/js/document-form.js"></script>
