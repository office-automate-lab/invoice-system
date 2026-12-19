<?php
/** @var array $client @var array $documents @var array $summary */
use App\Domain\DocumentStatus;
use App\Domain\DocumentType;

$paymentVariant = ['paid' => 'success', 'partial' => 'info', 'unpaid' => 'neutral', 'overdue' => 'danger'];
?>
<div class="page-head">
  <div>
    <div class="breadcrumb"><a href="/clients">取引先</a> / <?= e($client['name']) ?></div>
    <h1 class="h1"><?= e($client['name']) ?> <span class="muted"><?= e($client['honorific']) ?></span></h1>
  </div>
  <div class="actions">
    <a class="button" href="/clients/<?= (int) $client['id'] ?>/edit">編集</a>
    <details class="dropdown">
      <summary class="button button-primary"><?= icon('plus') ?>書類を作成</summary>
      <div class="dropdown-panel">
        <?php foreach (DocumentType::cases() as $t): ?>
          <a href="/documents/new?type=<?= e($t->value) ?>&amp;client_id=<?= (int) $client['id'] ?>"><?= e($t->label()) ?></a>
        <?php endforeach; ?>
      </div>
    </details>
  </div>
</div>

<section class="kpi-grid kpi-grid-3">
  <div class="kpi card"><span class="kpi-label">請求額 (発行済み)</span><span class="kpi-value"><?= e(yen($summary['invoiced'] ?? 0)) ?></span></div>
  <div class="kpi card"><span class="kpi-label">入金済み</span><span class="kpi-value kpi-positive"><?= e(yen($summary['paid'] ?? 0)) ?></span></div>
  <div class="kpi card"><span class="kpi-label">未入金額</span><span class="kpi-value"><?= e(yen(($summary['invoiced'] ?? 0) - ($summary['paid'] ?? 0))) ?></span></div>
</section>

<div class="detail-grid">
  <div class="detail-main">
    <section class="card card-flush">
      <div class="card-head pad"><h2 class="h3">取引履歴 (<?= count($documents) ?> 件)</h2></div>
      <?php if ($documents === []): ?>
        <p class="empty">まだ書類はありません。</p>
      <?php else: ?>
      <div class="table-wrap"><table class="table table-hover">
        <thead><tr><th>発行日</th><th>種類</th><th>番号</th><th>件名</th><th class="num">合計</th><th>状態</th></tr></thead>
        <tbody>
        <?php foreach ($documents as $d): $st = DocumentStatus::from($d['status']); ?>
          <tr>
            <td><?= e(sdate($d['issue_date'])) ?></td>
            <td class="nowrap"><?= e(DocumentType::from($d['doc_type'])->label()) ?></td>
            <td class="nowrap"><a href="/documents/<?= (int) $d['id'] ?>"><?= e($d['doc_number'] ?? '(未採番)') ?></a></td>
            <td class="cell-text"><?= e($d['title']) ?></td>
            <td class="num"><?= e(yen($d['total'])) ?></td>
            <td><?= badge($st->label(), $st->value) ?>
              <?php if ($d['payment_status'] !== null): ?><?= badge($d['payment_status']->label(), $paymentVariant[$d['payment_status']->value]) ?><?php endif; ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table></div>
      <?php endif; ?>
    </section>
  </div>
  <aside class="detail-side">
    <section class="card">
      <h2 class="h3">連絡先</h2>
      <dl class="meta-list">
        <?php if ($client['name_kana'] !== ''): ?><dt>フリガナ</dt><dd><?= e($client['name_kana']) ?></dd><?php endif; ?>
        <?php if ($client['department'] !== '' || $client['contact_person'] !== ''): ?><dt>担当</dt><dd><?= e(trim($client['department'] . ' ' . $client['contact_person'])) ?></dd><?php endif; ?>
        <dt>住所</dt><dd><?= $client['postal_code'] !== '' ? '〒' . e($client['postal_code']) . '<br>' : '' ?><?= e($client['address1']) ?><?= $client['address2'] !== '' ? '<br>' . e($client['address2']) : '' ?></dd>
        <dt>電話</dt><dd><?= e($client['tel']) ?></dd>
        <dt>メール</dt><dd><?= $client['email'] !== '' ? '<a href="mailto:' . e($client['email']) . '">' . e($client['email']) . '</a>' : '' ?></dd>
        <?php if (($client['note'] ?? '') !== ''): ?><dt>メモ</dt><dd><?= nl2br(e($client['note'])) ?></dd><?php endif; ?>
      </dl>
    </section>
    <section class="card">
      <form method="post" action="/clients/<?= (int) $client['id'] ?>/delete">
        <?= csrf_field() ?>
        <button type="submit" class="button button-block button-danger-ghost" data-confirm="この取引先を削除しますか？ (書類がある取引先は削除できません)"><?= icon('trash') ?>取引先を削除</button>
      </form>
    </section>
  </aside>
</div>
