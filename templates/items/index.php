<?php /** @var array $items @var string $keyword @var ?int $rate */ ?>
<div class="page-head">
  <div><h1 class="h1">商品・サービス</h1><p class="muted"><?= count($items) ?> 件。書類の明細で品名を入力すると候補に出ます。</p></div>
  <div class="actions"><a class="button button-primary" href="/items/new"><?= icon('plus') ?>商品を登録</a></div>
</div>
<form class="card filters filters-inline" method="get" action="/items" role="search">
  <label class="field grow"><span class="visually-hidden">キーワード</span>
    <span class="input-icon"><?= icon('search') ?><input type="search" name="q" value="<?= e($keyword) ?>" placeholder="商品名・商品コードで検索"></span></label>
  <label class="field"><span class="visually-hidden">税率</span>
    <select name="rate">
      <option value="">すべての税率</option>
      <option value="10"<?= selected($rate, 10) ?>>10%</option>
      <option value="8"<?= selected($rate, 8) ?>>8% (軽減)</option>
      <option value="0"<?= selected($rate, 0) ?>>対象外</option>
    </select></label>
  <button type="submit" class="button button-primary">検索</button>
</form>
<div class="card card-flush">
  <?php if ($items === []): ?>
    <p class="empty">該当する商品はありません。</p>
  <?php else: ?>
  <div class="table-wrap"><table class="table table-hover">
    <thead><tr><th>コード</th><th>商品名</th><th class="num">単価</th><th>単位</th><th>税率</th><th>状態</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($items as $i): ?>
      <tr class="<?= $i['is_active'] ? '' : 'is-muted' ?>">
        <td><?= e($i['code']) ?></td>
        <td><?= e($i['name']) ?><?php if ($i['note'] !== ''): ?><div class="muted small"><?= e($i['note']) ?></div><?php endif; ?></td>
        <td class="num"><?= e(decimal_display($i['unit_price'])) ?></td>
        <td><?= e($i['unit']) ?></td>
        <td><?= (int) $i['tax_rate'] === 0 ? '対象外' : (int) $i['tax_rate'] . '%' . ((int) $i['tax_rate'] === 8 ? ' (軽減)' : '') ?></td>
        <td><?= $i['is_active'] ? badge('使用中', 'success') : badge('停止', 'neutral') ?></td>
        <td class="num"><a href="/items/<?= (int) $i['id'] ?>/edit">編集</a></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</div>
