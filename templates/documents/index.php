<?php
/**
 * @var array $documents @var array $filters @var array $aggregate @var int $page @var int $pages
 * @var array $clients @var array $queryBase @var string $title
 */
use App\Domain\DocumentStatus;
use App\Domain\DocumentType;

$type = DocumentType::tryFrom($filters['type']);
$paymentVariant = ['paid' => 'success', 'partial' => 'info', 'unpaid' => 'neutral', 'overdue' => 'danger'];
$exportQuery = query_string(array_intersect_key($queryBase, array_flip(['type', 'status', 'payment', 'client_id', 'q', 'from', 'to', 'sort'])));
?>
<div class="page-head">
  <div>
    <h1 class="h1"><?= e($title) ?></h1>
    <p class="muted"><?= e(number_format($aggregate['count'])) ?> 件 / 発行済みの合計 <?= e(yen($aggregate['total'])) ?>
      <?php if ($aggregate['outstanding'] > 0): ?> / 未入金 <?= e(yen($aggregate['outstanding'])) ?><?php endif; ?></p>
  </div>
  <div class="actions">
    <a class="button" href="/documents/export<?= e($exportQuery) ?>"><?= icon('download') ?>CSV 出力</a>
    <?php if ($type !== null): ?>
      <a class="button button-primary" href="/documents/new?type=<?= e($type->value) ?>"><?= icon('plus') ?><?= e($type->label()) ?>を作成</a>
    <?php else: ?>
      <details class="dropdown">
        <summary class="button button-primary"><?= icon('plus') ?>新規作成</summary>
        <div class="dropdown-panel">
          <?php foreach (DocumentType::cases() as $t): ?>
            <a href="/documents/new?type=<?= e($t->value) ?>"><?= e($t->label()) ?></a>
          <?php endforeach; ?>
        </div>
      </details>
    <?php endif; ?>
  </div>
</div>

<form class="card filters" method="get" action="/documents" role="search">
  <label class="field">
    <span class="label">キーワード</span>
    <span class="input-icon"><?= icon('search') ?><input type="search" name="q" value="<?= e($filters['keyword']) ?>" placeholder="番号・件名・取引先名"></span>
  </label>
  <label class="field">
    <span class="label">種類</span>
    <select name="type">
      <option value="">すべて</option>
      <?php foreach (DocumentType::cases() as $t): ?>
        <option value="<?= e($t->value) ?>"<?= selected($filters['type'], $t->value) ?>><?= e($t->label()) ?></option>
      <?php endforeach; ?>
    </select>
  </label>
  <label class="field">
    <span class="label">状態</span>
    <select name="status">
      <option value="">すべて</option>
      <?php foreach (DocumentStatus::cases() as $s): ?>
        <option value="<?= e($s->value) ?>"<?= selected($filters['status'], $s->value) ?>><?= e($s->label()) ?></option>
      <?php endforeach; ?>
    </select>
  </label>
  <label class="field">
    <span class="label">入金状況</span>
    <select name="payment">
      <option value="">すべて</option>
      <option value="outstanding"<?= selected($filters['payment'], 'outstanding') ?>>未回収 (未入金+一部+超過)</option>
      <option value="unpaid"<?= selected($filters['payment'], 'unpaid') ?>>未入金</option>
      <option value="partial"<?= selected($filters['payment'], 'partial') ?>>一部入金</option>
      <option value="overdue"<?= selected($filters['payment'], 'overdue') ?>>期限超過</option>
      <option value="paid"<?= selected($filters['payment'], 'paid') ?>>入金済み</option>
    </select>
  </label>
  <label class="field">
    <span class="label">取引先</span>
    <select name="client_id">
      <option value="">すべて</option>
      <?php foreach ($clients as $c): ?>
        <option value="<?= (int) $c['id'] ?>"<?= selected($filters['client_id'], $c['id']) ?>><?= e($c['name']) ?></option>
      <?php endforeach; ?>
    </select>
  </label>
  <label class="field">
    <span class="label">発行日 (から)</span>
    <input type="date" name="from" value="<?= e($filters['date_from']) ?>">
  </label>
  <label class="field">
    <span class="label">発行日 (まで)</span>
    <input type="date" name="to" value="<?= e($filters['date_to']) ?>">
  </label>
  <label class="field">
    <span class="label">並び順</span>
    <select name="sort">
      <option value="issue_date_desc"<?= selected($filters['sort'], 'issue_date_desc') ?>>発行日が新しい順</option>
      <option value="issue_date_asc"<?= selected($filters['sort'], 'issue_date_asc') ?>>発行日が古い順</option>
      <option value="total_desc"<?= selected($filters['sort'], 'total_desc') ?>>金額が大きい順</option>
      <option value="due_date_asc"<?= selected($filters['sort'], 'due_date_asc') ?>>支払期限が近い順</option>
      <option value="number_desc"<?= selected($filters['sort'], 'number_desc') ?>>番号順</option>
    </select>
  </label>
  <div class="filters-actions">
    <button type="submit" class="button button-primary">絞り込む</button>
    <a class="button button-ghost" href="/documents<?= $type ? '?type=' . e($type->value) : '' ?>">条件をクリア</a>
  </div>
</form>

<div class="card card-flush">
  <?php if ($documents === []): ?>
    <p class="empty">条件に合う書類はありません。</p>
  <?php else: ?>
  <div class="table-wrap">
    <table class="table table-hover">
      <thead>
        <tr><th>番号</th><th>種類</th><th>発行日</th><th>取引先 / 件名</th><th class="num">合計 (税込)</th><th>状態</th><th>入金</th></tr>
      </thead>
      <tbody>
      <?php foreach ($documents as $d): $st = DocumentStatus::from($d['status']); ?>
        <tr>
          <td class="nowrap"><a class="strong" href="/documents/<?= (int) $d['id'] ?>"><?= e($d['doc_number'] ?? '(未採番)') ?></a></td>
          <td class="nowrap"><?= e(DocumentType::from($d['doc_type'])->label()) ?></td>
          <td><?= e(sdate($d['issue_date'])) ?></td>
          <td><div><?= e($d['client_name']) ?></div><div class="muted small"><?= e($d['title']) ?></div></td>
          <td class="num"><?= e(yen($d['total'])) ?></td>
          <td><?= badge($st->label(), $st->value) ?></td>
          <td>
            <?php if ($d['payment_status'] !== null): ?>
              <?= badge($d['payment_status']->label(), $paymentVariant[$d['payment_status']->value]) ?>
              <?php if ($d['due_date']): ?><div class="muted small">期限 <?= e(sdate($d['due_date'])) ?></div><?php endif; ?>
            <?php else: ?><span class="muted">-</span><?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
</div>

<?php if ($pages > 1): ?>
<nav class="pagination" aria-label="ページ">
  <?php for ($i = 1; $i <= $pages; $i++): ?>
    <a class="page<?= $i === $page ? ' is-current' : '' ?>" href="/documents<?= e(query_string(['page' => $i] + $queryBase)) ?>"<?= $i === $page ? ' aria-current="page"' : '' ?>><?= $i ?></a>
  <?php endfor; ?>
</nav>
<?php endif; ?>
