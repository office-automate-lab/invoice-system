<?php /** @var array $clients @var string $keyword */ ?>
<div class="page-head">
  <div><h1 class="h1">取引先</h1><p class="muted"><?= count($clients) ?> 件</p></div>
  <div class="actions">
    <a class="button" href="/clients/export<?= e(query_string(['q' => $keyword])) ?>"><?= icon('download') ?>CSV 出力</a>
    <a class="button button-primary" href="/clients/new"><?= icon('plus') ?>取引先を登録</a>
  </div>
</div>
<form class="card filters filters-inline" method="get" action="/clients" role="search">
  <label class="field grow">
    <span class="visually-hidden">キーワード</span>
    <span class="input-icon"><?= icon('search') ?><input type="search" name="q" value="<?= e($keyword) ?>" placeholder="取引先名・フリガナ・電話番号・メール・担当者で検索"></span>
  </label>
  <button type="submit" class="button button-primary">検索</button>
  <?php if ($keyword !== ''): ?><a class="button button-ghost" href="/clients">クリア</a><?php endif; ?>
</form>
<div class="card card-flush">
  <?php if ($clients === []): ?>
    <p class="empty"><?= $keyword !== '' ? '該当する取引先はありません。' : 'まだ取引先が登録されていません。' ?></p>
  <?php else: ?>
  <div class="table-wrap"><table class="table table-hover">
    <thead><tr><th>取引先名</th><th>担当者</th><th>電話番号</th><th>メール</th><th class="num">書類</th><th class="num">未入金額</th></tr></thead>
    <tbody>
    <?php foreach ($clients as $c): ?>
      <tr>
        <td><a class="strong" href="/clients/<?= (int) $c['id'] ?>"><?= e($c['name']) ?></a><div class="muted small"><?= e($c['name_kana']) ?></div></td>
        <td><?= e($c['contact_person']) ?><?php if ($c['department'] !== ''): ?><div class="muted small"><?= e($c['department']) ?></div><?php endif; ?></td>
        <td><?= e($c['tel']) ?></td>
        <td><?= $c['email'] !== '' ? '<a href="mailto:' . e($c['email']) . '">' . e($c['email']) . '</a>' : '' ?></td>
        <td class="num"><?= (int) $c['document_count'] ?></td>
        <td class="num"><?= (int) $c['receivable'] > 0 ? e(yen($c['receivable'])) : '<span class="muted">-</span>' ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</div>
