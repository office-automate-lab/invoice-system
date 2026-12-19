<?php
/**
 * @var DateTimeImmutable $month @var array $kpis @var array $monthly @var array $ranking
 * @var DateTimeImmutable $rankingFrom @var array $dueSoon @var array $recent @var string $today
 */
use App\Domain\DocumentStatus;
use App\Domain\DocumentType;

// 月別グラフ (サーバー側で SVG を組み立てる。外部ライブラリ・インラインスクリプト不要)
$max = max(1, ...array_map(static fn ($m) => max($m['invoiced'], $m['received']), $monthly));
$magnitude = 10 ** max(0, strlen((string) $max) - 1);
$niceMax = (int) (ceil($max / $magnitude) * $magnitude);
$chartW = 720; $chartH = 260; $left = 64; $bottom = 28; $top = 12;
$plotH = $chartH - $bottom - $top;
$slot = ($chartW - $left - 8) / count($monthly);
$barW = min(18, $slot / 3);
$scale = static fn (int $v) => $plotH * $v / $niceMax;
$axisLabel = static function (int $v): string {
    if ($v >= 100_000_000) { return rtrim(rtrim(number_format($v / 100_000_000, 1), '0'), '.') . '億'; }
    if ($v >= 10_000) { return number_format($v / 10_000) . '万'; }
    return number_format($v);
};
$rankMax = max(1, ...array_map(static fn ($r) => (int) $r['amount'], $ranking ?: [['amount' => 1]]));
?>
<div class="page-head">
  <div>
    <h1 class="h1">ダッシュボード</h1>
    <p class="muted"><?= e($month->format('Y年n月')) ?>の状況 (金額は税込)</p>
  </div>
  <div class="actions">
    <a class="button" href="/documents/new?type=quote"><?= icon('plus') ?>見積書</a>
    <a class="button button-primary" href="/documents/new?type=invoice"><?= icon('plus') ?>請求書</a>
  </div>
</div>

<section class="kpi-grid" aria-label="主要な数値">
  <a class="kpi card" href="/documents?type=invoice&amp;status=issued&amp;from=<?= e($month->format('Y-m-d')) ?>">
    <span class="kpi-label">今月の請求金額</span>
    <span class="kpi-value"><?= e(yen($kpis['invoiced'])) ?></span>
    <span class="kpi-sub">発行日が今月の請求書</span>
  </a>
  <a class="kpi card" href="/payments?payment=paid">
    <span class="kpi-label">今月の入金済み金額</span>
    <span class="kpi-value kpi-positive"><?= e(yen($kpis['received'])) ?></span>
    <span class="kpi-sub">入金日が今月の入金</span>
  </a>
  <a class="kpi card" href="/payments">
    <span class="kpi-label">未入金額</span>
    <span class="kpi-value"><?= e(yen($kpis['outstanding'])) ?></span>
    <span class="kpi-sub"><?= e($kpis['outstanding_count']) ?> 件の請求書</span>
  </a>
  <a class="kpi card<?= $kpis['overdue_count'] > 0 ? ' kpi-alert' : '' ?>" href="/payments?payment=overdue">
    <span class="kpi-label">支払期限超過</span>
    <span class="kpi-value"><?= e($kpis['overdue_count']) ?> <small>件</small></span>
    <span class="kpi-sub"><?= e(yen($kpis['overdue_amount'])) ?> が未入金</span>
  </a>
</section>

<div class="grid-2">
  <section class="card">
    <div class="card-head">
      <h2 class="h3">月別売上 (直近12か月)</h2>
      <div class="legend"><span class="legend-item legend-invoiced">請求額</span><span class="legend-item legend-received">入金額</span></div>
    </div>
    <svg class="chart" viewBox="0 0 <?= $chartW ?> <?= $chartH ?>" role="img" aria-labelledby="chart-title">
      <title id="chart-title">月別の請求額と入金額</title>
      <?php for ($i = 0; $i <= 4; $i++): $v = (int) ($niceMax * $i / 4); $y = $top + $plotH - $scale($v); ?>
        <line class="chart-grid" x1="<?= $left ?>" x2="<?= $chartW - 4 ?>" y1="<?= round($y, 1) ?>" y2="<?= round($y, 1) ?>"/>
        <text class="chart-axis" x="<?= $left - 8 ?>" y="<?= round($y + 4, 1) ?>" text-anchor="end"><?= e($axisLabel($v)) ?></text>
      <?php endfor; ?>
      <?php foreach ($monthly as $i => $m):
          $cx = $left + $slot * $i + $slot / 2;
          $hInv = $scale($m['invoiced']); $hRec = $scale($m['received']);
          $label = (int) substr($m['month'], 5, 2) . '月'; ?>
        <g>
          <rect class="bar-invoiced" x="<?= round($cx - $barW - 1, 1) ?>" y="<?= round($top + $plotH - $hInv, 1) ?>" width="<?= round($barW, 1) ?>" height="<?= round(max(0, $hInv), 1) ?>" rx="2">
            <title><?= e($m['month'] . ' 請求額 ' . yen($m['invoiced'])) ?></title>
          </rect>
          <rect class="bar-received" x="<?= round($cx + 1, 1) ?>" y="<?= round($top + $plotH - $hRec, 1) ?>" width="<?= round($barW, 1) ?>" height="<?= round(max(0, $hRec), 1) ?>" rx="2">
            <title><?= e($m['month'] . ' 入金額 ' . yen($m['received'])) ?></title>
          </rect>
          <text class="chart-axis" x="<?= round($cx, 1) ?>" y="<?= $chartH - 8 ?>" text-anchor="middle"><?= e($label) ?></text>
        </g>
      <?php endforeach; ?>
    </svg>
    <details class="chart-table">
      <summary>数値を表で見る</summary>
      <table class="table table-compact">
        <thead><tr><th>月</th><th class="num">請求額</th><th class="num">入金額</th></tr></thead>
        <tbody>
        <?php foreach ($monthly as $m): ?>
          <tr><td><?= e($m['month']) ?></td><td class="num"><?= e(yen($m['invoiced'])) ?></td><td class="num"><?= e(yen($m['received'])) ?></td></tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </details>
  </section>

  <section class="card">
    <div class="card-head">
      <h2 class="h3">取引先別売上ランキング</h2>
      <span class="muted small"><?= e($rankingFrom->format('Y年n月')) ?>〜 請求額</span>
    </div>
    <?php if ($ranking === []): ?>
      <p class="empty">まだ発行済みの請求書がありません。</p>
    <?php else: ?>
      <ol class="ranking">
        <?php foreach ($ranking as $i => $r): ?>
          <li>
            <span class="rank"><?= $i + 1 ?></span>
            <div class="rank-body">
              <div class="rank-line"><a href="/clients/<?= (int) $r['id'] ?>"><?= e($r['name']) ?></a><strong><?= e(yen($r['amount'])) ?></strong></div>
              <progress max="<?= $rankMax ?>" value="<?= (int) $r['amount'] ?>" aria-label="<?= e($r['name']) ?>の請求額"></progress>
            </div>
          </li>
        <?php endforeach; ?>
      </ol>
    <?php endif; ?>
  </section>
</div>

<div class="grid-2">
  <section class="card">
    <div class="card-head"><h2 class="h3">支払期限が近い・過ぎた請求書</h2><a class="small" href="/payments">入金管理へ</a></div>
    <?php if ($dueSoon === []): ?>
      <p class="empty">7 日以内に期限を迎える未入金の請求書はありません。</p>
    <?php else: ?>
      <div class="table-wrap"><table class="table">
        <thead><tr><th>支払期限</th><th>取引先</th><th>番号</th><th class="num">未入金額</th></tr></thead>
        <tbody>
        <?php foreach ($dueSoon as $d): $over = $d['due_date'] < $today; ?>
          <tr>
            <td><?= e(sdate($d['due_date'])) ?> <?= $over ? badge('期限超過', 'danger') : '' ?></td>
            <td><?= e($d['client_name']) ?></td>
            <td class="nowrap"><a href="/documents/<?= (int) $d['id'] ?>"><?= e($d['doc_number']) ?></a></td>
            <td class="num"><?= e(yen((int) $d['total'] - (int) $d['paid_amount'])) ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table></div>
    <?php endif; ?>
  </section>

  <section class="card">
    <div class="card-head"><h2 class="h3">最近の書類</h2><a class="small" href="/documents">すべて見る</a></div>
    <?php if ($recent === []): ?>
      <p class="empty">書類はまだありません。<a href="/documents/new?type=quote">見積書を作成</a>してみましょう。</p>
    <?php else: ?>
      <div class="table-wrap"><table class="table">
        <thead><tr><th>種類</th><th>番号</th><th>取引先</th><th class="num">金額</th></tr></thead>
        <tbody>
        <?php foreach ($recent as $d): $st = DocumentStatus::from($d['status']); ?>
          <tr>
            <td class="nowrap"><?= e(DocumentType::from($d['doc_type'])->label()) ?></td>
            <td><a href="/documents/<?= (int) $d['id'] ?>"><?= e($d['doc_number'] ?? '下書き') ?></a><?= $st !== DocumentStatus::Issued ? ' ' . badge($st->label(), $st->value) : '' ?></td>
            <td><?= e($d['client_name']) ?></td>
            <td class="num"><?= e(yen($d['total'])) ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table></div>
    <?php endif; ?>
    <?php if ($kpis['drafts'] > 0): ?>
      <p class="small"><a href="/documents?status=draft">未発行の下書きが <?= e($kpis['drafts']) ?> 件あります</a></p>
    <?php endif; ?>
  </section>
</div>
