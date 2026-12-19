<?php
/** @var array $invoices @var string $payment @var string $keyword @var array $aggregate @var array $overdue @var array $recent @var string $today */
use App\Domain\PaymentMethod;

$tabs = ['outstanding' => '未回収すべて', 'overdue' => '期限超過', 'unpaid' => '未入金', 'partial' => '一部入金', 'paid' => '入金済み'];
$paymentVariant = ['paid' => 'success', 'partial' => 'info', 'unpaid' => 'neutral', 'overdue' => 'danger'];
?>
<div class="page-head">
  <div><h1 class="h1">入金管理</h1><p class="muted">発行済み請求書の入金状況。入金の登録は各請求書の画面で行います。</p></div>
  <div class="actions"><a class="button" href="/documents/export?type=invoice&amp;status=issued&amp;payment=<?= e($payment) ?>"><?= icon('download') ?>CSV 出力</a></div>
</div>
<section class="kpi-grid kpi-grid-3">
  <div class="kpi card"><span class="kpi-label"><?= e($tabs[$payment]) ?> (<?= e($aggregate['count']) ?> 件)</span><span class="kpi-value"><?= e(yen($payment === 'paid' ? $aggregate['total'] : $aggregate['outstanding'])) ?></span><span class="kpi-sub"><?= $payment === 'paid' ? '請求額の合計' : '未入金額の合計' ?></span></div>
  <div class="kpi card<?= $overdue['count'] > 0 ? ' kpi-alert' : '' ?>"><span class="kpi-label">期限超過</span><span class="kpi-value"><?= e($overdue['count']) ?> <small>件</small></span><span class="kpi-sub"><?= e(yen($overdue['outstanding'])) ?></span></div>
  <div class="kpi card"><span class="kpi-label">今日</span><span class="kpi-value kpi-date"><?= e(jdate($today)) ?></span><span class="kpi-sub">期限超過は今日の日付で判定</span></div>
</section>

<nav class="tabs" aria-label="入金状況">
  <?php foreach ($tabs as $key => $label): ?>
    <a class="tab<?= $payment === $key ? ' is-active' : '' ?>" href="/payments<?= e(query_string(['payment' => $key, 'q' => $keyword])) ?>"<?= $payment === $key ? ' aria-current="page"' : '' ?>><?= e($label) ?></a>
  <?php endforeach; ?>
  <form class="tabs-search" method="get" action="/payments" role="search">
    <input type="hidden" name="payment" value="<?= e($payment) ?>">
    <span class="input-icon"><?= icon('search') ?><input type="search" name="q" value="<?= e($keyword) ?>" placeholder="番号・取引先で検索" aria-label="検索"></span>
  </form>
</nav>

<div class="card card-flush">
  <?php if ($invoices === []): ?>
    <p class="empty">該当する請求書はありません。</p>
  <?php else: ?>
  <div class="table-wrap"><table class="table table-hover">
    <thead><tr><th>支払期限</th><th>番号</th><th>取引先</th><th class="num">請求額</th><th class="num">入金済み</th><th class="num">未入金額</th><th>状況</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($invoices as $d): ?>
      <tr>
        <td><?= e(sdate($d['due_date'])) ?></td>
        <td class="nowrap"><a class="strong" href="/documents/<?= (int) $d['id'] ?>"><?= e($d['doc_number']) ?></a></td>
        <td><?= e($d['client_name']) ?><div class="muted small"><?= e($d['title']) ?></div></td>
        <td class="num"><?= e(yen($d['total'])) ?></td>
        <td class="num"><?= e(yen($d['paid_amount'])) ?></td>
        <td class="num strong"><?= e(yen((int) $d['total'] - (int) $d['paid_amount'])) ?></td>
        <td><?= badge($d['payment_status']->label(), $paymentVariant[$d['payment_status']->value]) ?></td>
        <td class="num"><?php if ($d['payment_status']->value !== 'paid'): ?><a class="button button-sm" href="/documents/<?= (int) $d['id'] ?>#payments">入金登録</a><?php endif; ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</div>

<section class="card">
  <h2 class="h3">最近の入金</h2>
  <?php if ($recent === []): ?>
    <p class="empty">入金の登録はまだありません。</p>
  <?php else: ?>
  <div class="table-wrap"><table class="table table-compact">
    <thead><tr><th>入金日</th><th>請求書</th><th>取引先</th><th>方法</th><th class="num">金額</th></tr></thead>
    <tbody>
    <?php foreach ($recent as $p): ?>
      <tr>
        <td><?= e(sdate($p['paid_on'])) ?></td>
        <td class="nowrap"><a href="/documents/<?= (int) $p['document_id'] ?>"><?= e($p['doc_number']) ?></a></td>
        <td><?= e($p['client_name']) ?></td>
        <td><?= e(PaymentMethod::from($p['method'])->label()) ?></td>
        <td class="num"><?= e(yen($p['amount'])) ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</section>
