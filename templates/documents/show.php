<?php
/**
 * @var array $doc @var App\Domain\DocumentType $type @var array $lines @var array $taxSummaries @var array $payments
 * @var array $related @var ?App\Domain\PaymentStatus $paymentStatus @var string $today
 */
use App\Domain\DocumentStatus;
use App\Domain\DocumentType;
use App\Domain\PaymentMethod;

$status = DocumentStatus::from($doc['status']);
$isDraft = $status === DocumentStatus::Draft;
$isIssued = $status === DocumentStatus::Issued;
$remaining = (int) $doc['total'] - (int) $doc['paid_amount'];
$paymentVariant = ['paid' => 'success', 'partial' => 'info', 'unpaid' => 'neutral', 'overdue' => 'danger'];
$pdfUrl = '/documents/' . (int) $doc['id'] . '/pdf';
?>
<div class="page-head">
  <div>
    <div class="breadcrumb"><a href="/documents?type=<?= e($type->value) ?>"><?= e($type->label()) ?></a> / <?= e($doc['doc_number'] ?? '下書き') ?></div>
    <h1 class="h1"><?= e($type->label()) ?> <?= e($doc['doc_number'] ?? '(未採番)') ?>
      <?= badge($status->label(), $status->value) ?>
      <?php if ($paymentStatus !== null): ?><?= badge($paymentStatus->label(), $paymentVariant[$paymentStatus->value]) ?><?php endif; ?>
    </h1>
    <p class="muted"><?= e($doc['client_name']) ?> <?= e($doc['client_honorific']) ?><?= $doc['title'] !== '' ? ' / ' . e($doc['title']) : '' ?></p>
  </div>
  <div class="actions">
    <a class="button" href="<?= e($pdfUrl) ?>" target="_blank" rel="noopener" data-print-pdf><?= icon('print') ?>印刷</a>
    <a class="button" href="<?= e($pdfUrl) ?>?download=1"><?= icon('download') ?>PDF ダウンロード</a>
    <?php if ($isDraft): ?>
      <a class="button" href="/documents/<?= (int) $doc['id'] ?>/edit">編集</a>
      <form method="post" action="/documents/<?= (int) $doc['id'] ?>/issue" class="inline-form">
        <?= csrf_field() ?>
        <button type="submit" class="button button-primary" data-confirm="発行すると書類番号が付き、内容を編集できなくなります。発行しますか？">発行する</button>
      </form>
    <?php endif; ?>
  </div>
</div>

<?php if ($status === DocumentStatus::Canceled): ?>
  <div class="alert alert-warning">この書類は <?= e(sdate($doc['canceled_at'] ?? '')) ?> に取消されています。</div>
<?php elseif ($isDraft): ?>
  <div class="alert alert-info">下書きです。PDF には「下書き」の透かしが入ります。発行すると書類番号が採番されます。</div>
<?php endif; ?>

<div class="detail-grid">
  <div class="detail-main">
    <section class="card card-flush pdf-card">
      <div class="card-head pad"><h2 class="h3">PDF プレビュー</h2><a class="small" href="<?= e($pdfUrl) ?>" target="_blank" rel="noopener">別タブで開く</a></div>
      <iframe class="pdf-frame" src="<?= e($pdfUrl) ?>" title="<?= e($type->label()) ?>の PDF プレビュー" loading="lazy"></iframe>
    </section>

    <section class="card">
      <h2 class="h3">明細 (<?= count($lines) ?> 行)</h2>
      <div class="table-wrap"><table class="table table-compact">
        <thead><tr><th>No.</th><th>品名</th><th class="num">数量</th><th>単位</th><th class="num">単価</th><th>税率</th><th class="num">金額</th></tr></thead>
        <tbody>
        <?php foreach ($lines as $l): ?>
          <tr>
            <td><?= (int) $l['line_no'] ?></td>
            <td><?= e($l['description']) ?></td>
            <td class="num"><?= e(decimal_display($l['quantity'])) ?></td>
            <td><?= e($l['unit']) ?></td>
            <td class="num"><?= e(decimal_display($l['unit_price'])) ?></td>
            <td><?= (int) $l['tax_rate'] === 0 ? '対象外' : (int) $l['tax_rate'] . '%' ?></td>
            <td class="num"><?= e(amount($l['amount'])) ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table></div>
    </section>
  </div>

  <aside class="detail-side">
    <section class="card">
      <h2 class="h3">金額</h2>
      <dl class="totals-list">
        <dt>小計 (税抜)</dt><dd><?= e(yen($doc['subtotal'])) ?></dd>
        <?php foreach ($taxSummaries as $s): ?>
          <dt class="sub"><?= (int) $s['tax_rate'] === 0 ? '対象外' : (int) $s['tax_rate'] . '% 対象' ?> <?= e(yen($s['taxable_amount'])) ?></dt>
          <dd class="sub"><?= (int) $s['tax_rate'] === 0 ? '-' : '税 ' . e(yen($s['tax_amount'])) ?></dd>
        <?php endforeach; ?>
        <dt>消費税</dt><dd><?= e(yen($doc['tax_total'])) ?></dd>
        <dt class="grand">合計 (税込)</dt><dd class="grand"><?= e(yen($doc['total'])) ?></dd>
      </dl>
      <p class="hint"><?= $doc['price_mode'] === 'inclusive' ? '税込単価' : '税抜単価' ?> / 端数処理: <?= e(App\Domain\Rounding::from($doc['rounding_mode'])->label()) ?></p>
      <dl class="meta-list">
        <dt><?= $type === DocumentType::Receipt ? '受領日' : '発行日' ?></dt><dd><?= e(jdate($doc['issue_date'])) ?></dd>
        <?php if ($doc['due_date']): ?><dt>支払期限</dt><dd><?= e(jdate($doc['due_date'])) ?></dd><?php endif; ?>
        <?php if ($doc['valid_until']): ?><dt>有効期限</dt><dd><?= e(jdate($doc['valid_until'])) ?></dd><?php endif; ?>
        <?php if ($doc['delivery_date']): ?><dt>納品日</dt><dd><?= e(jdate($doc['delivery_date'])) ?></dd><?php endif; ?>
        <?php if ($type === DocumentType::Receipt): ?><dt>但し書き</dt><dd><?= e($doc['receipt_purpose']) ?></dd><?php endif; ?>
        <dt>取引先</dt><dd><a href="/clients/<?= (int) $doc['client_id'] ?>"><?= e($doc['client_name']) ?></a></dd>
      </dl>
    </section>

    <?php if ($type === DocumentType::Invoice && $isIssued): ?>
    <section class="card" id="payments">
      <h2 class="h3">入金</h2>
      <dl class="totals-list">
        <dt>入金済み</dt><dd><?= e(yen($doc['paid_amount'])) ?></dd>
        <dt class="grand">未入金額</dt><dd class="grand"><?= e(yen($remaining)) ?></dd>
      </dl>
      <?php if ($payments !== []): ?>
        <ul class="payment-list">
          <?php foreach ($payments as $pm): ?>
            <li>
              <div><strong><?= e(yen($pm['amount'])) ?></strong> <span class="muted small"><?= e(sdate($pm['paid_on'])) ?> <?= e(PaymentMethod::from($pm['method'])->label()) ?></span>
                <?php if ($pm['note'] !== ''): ?><div class="muted small"><?= e($pm['note']) ?></div><?php endif; ?></div>
              <form method="post" action="/payments/<?= (int) $pm['id'] ?>/delete" class="inline-form">
                <?= csrf_field() ?>
                <button type="submit" class="icon-button" aria-label="この入金を削除" data-confirm="この入金の登録を削除しますか？"><?= icon('trash') ?></button>
              </form>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
      <?php if ($remaining > 0): ?>
        <form method="post" action="/documents/<?= (int) $doc['id'] ?>/payments" class="form-stack payment-form" novalidate>
          <?= csrf_field() ?>
          <div class="form-row">
            <label class="field"><span class="label">入金日</span><input type="date" name="paid_on" value="<?= e($today) ?>" max="<?= e($today) ?>" required></label>
            <label class="field"><span class="label">入金額 (円)</span><input type="text" inputmode="numeric" name="amount" value="<?= e($remaining) ?>" required data-amount-input></label>
          </div>
          <div class="form-row">
            <label class="field"><span class="label">方法</span>
              <select name="method"><?php foreach (PaymentMethod::cases() as $m): ?><option value="<?= e($m->value) ?>"><?= e($m->label()) ?></option><?php endforeach; ?></select>
            </label>
            <label class="field"><span class="label">メモ</span><input type="text" name="note" maxlength="200" placeholder="任意"></label>
          </div>
          <button type="submit" class="button button-primary button-block">入金を登録</button>
        </form>
      <?php endif; ?>
    </section>
    <?php endif; ?>

    <section class="card">
      <h2 class="h3">操作</h2>
      <div class="action-list">
          <?php foreach ($type->convertibleTo() as $to): if ($status === DocumentStatus::Canceled) { break; } ?>
            <form method="post" action="/documents/<?= (int) $doc['id'] ?>/convert" class="inline-form">
              <?= csrf_field() ?>
              <input type="hidden" name="to" value="<?= e($to->value) ?>">
              <button type="submit" class="button button-block<?= $to === DocumentType::Invoice || ($to === DocumentType::Receipt && $paymentStatus?->value === 'paid') ? ' button-primary' : '' ?>"><?= icon('arrow') ?><?= e($to->label()) ?>を作成</button>
            </form>
          <?php endforeach; ?>
        <form method="post" action="/documents/<?= (int) $doc['id'] ?>/duplicate" class="inline-form">
          <?= csrf_field() ?>
          <button type="submit" class="button button-block"><?= icon('copy') ?>複製して新規作成</button>
        </form>
        <?php if ($isIssued): ?>
          <form method="post" action="/documents/<?= (int) $doc['id'] ?>/cancel" class="inline-form">
            <?= csrf_field() ?>
            <button type="submit" class="button button-block button-danger-ghost" data-confirm="この書類を取消します。取消した書類は元に戻せません。よろしいですか？">取消</button>
          </form>
        <?php elseif ($isDraft): ?>
          <form method="post" action="/documents/<?= (int) $doc['id'] ?>/delete" class="inline-form">
            <?= csrf_field() ?>
            <button type="submit" class="button button-block button-danger-ghost" data-confirm="この下書きを削除しますか？"><?= icon('trash') ?>下書きを削除</button>
          </form>
        <?php endif; ?>
      </div>
      <?php if ($type === DocumentType::Invoice && $isIssued && $paymentStatus?->value !== 'paid'): ?>
        <p class="hint">領収書は入金済みになると作成できます。</p>
      <?php endif; ?>
    </section>

    <?php if ($related !== []): ?>
    <section class="card">
      <h2 class="h3">関連する書類</h2>
      <ul class="related-list">
        <?php foreach ($related as $r): $rt = DocumentType::from($r['doc_type']); ?>
          <li>
            <span class="muted small"><?= (int) $r['id'] === (int) ($doc['source_document_id'] ?? 0) ? '作成元' : '作成先' ?></span>
            <a href="/documents/<?= (int) $r['id'] ?>"><?= e($rt->label()) ?> <?= e($r['doc_number'] ?? '(下書き)') ?></a>
            <?= badge(DocumentStatus::from($r['status'])->label(), $r['status']) ?>
          </li>
        <?php endforeach; ?>
      </ul>
    </section>
    <?php endif; ?>
  </aside>
</div>
