<?php
/**
 * 帳票本文 (mPDF 用 HTML)。
 * @var array $doc @var App\Domain\DocumentType $type @var array $lines @var array $taxSummaries
 * @var array $company @var array $client @var bool $hasLogo @var bool $hasSeal
 */
use App\Domain\DocumentType;
use App\Domain\TaxCalculator;

$isReceipt = $type === DocumentType::Receipt;
$inclusive = ($doc['price_mode'] ?? 'exclusive') === 'inclusive';
$showReg = !empty($company['show_registration_number']) && ($company['registration_number'] ?? '') !== '';
$showBreakdown = !empty($company['show_tax_breakdown']);
$showMark = !empty($company['show_reduced_rate_mark']);
$companyName = trim((string) ($company['company_name'] ?? ''));
$tradeName = trim((string) ($company['trade_name'] ?? ''));
$hasReduced = false;
foreach ($lines as $l) {
    if ((int) $l['tax_rate'] === TaxCalculator::REDUCED_RATE) {
        $hasReduced = true;
    }
}
$rateLabel = static fn (int $rate): string => match ($rate) {
    10 => '10%対象',
    8 => '8%対象 (軽減税率)',
    default => '対象外 (0%)',
};
$lead = match ($type) {
    DocumentType::Quote => '下記のとおりお見積り申し上げます。',
    DocumentType::Invoice => '下記のとおりご請求申し上げます。',
    DocumentType::Delivery => '下記のとおり納品いたしました。',
    DocumentType::Receipt => '上記の金額を正に領収いたしました。',
};
$clientName = trim((string) ($client['name'] ?? ''));
$honorific = (string) ($client['honorific'] ?? '御中');
?>
<div class="title"><?= e(implode(' ', mb_str_split($type->label()))) ?></div>

<table width="100%" cellpadding="0" cellspacing="0">
<tr>
  <!-- 左: 宛先・金額 -->
  <td width="57%" valign="top">
    <div class="client-name"><?= e($clientName) ?>&nbsp;&nbsp;<?= e($honorific) ?></div>
    <?php if (($client['department'] ?? '') !== '' || ($client['contact_person'] ?? '') !== ''): ?>
      <div class="client-sub"><?= e(trim(($client['department'] ?? '') . '　' . (($client['contact_person'] ?? '') !== '' ? $client['contact_person'] . ' 様' : ''))) ?></div>
    <?php endif; ?>
    <?php if (!$isReceipt && (($client['postal_code'] ?? '') !== '' || ($client['address1'] ?? '') !== '')): ?>
      <div class="client-sub"><?= ($client['postal_code'] ?? '') !== '' ? '〒' . e($client['postal_code']) . ' ' : '' ?><?= e($client['address1'] ?? '') ?><?= ($client['address2'] ?? '') !== '' ? '<br>' . e($client['address2']) : '' ?></div>
    <?php endif; ?>

    <?php if ($isReceipt): ?>
      <table class="receipt-amount"><tr><td class="value"><?= e(yen($doc['total'])) ?> -</td></tr></table>
      <div class="subject">但し　<?= e($doc['receipt_purpose']) ?></div>
      <div class="lead"><?= e($lead) ?></div>
    <?php else: ?>
      <?php if (($doc['title'] ?? '') !== ''): ?>
        <div class="subject">件名：<?= e($doc['title']) ?></div>
      <?php endif; ?>
      <div class="lead"><?= e($lead) ?></div>
      <table class="amount-box" width="100%" cellspacing="0"><tr>
        <td class="label"><?= e($type->amountLabel()) ?></td>
        <td class="value"><?= e(yen($doc['total'])) ?> -</td>
        <td class="note">(税込)</td>
      </tr></table>
    <?php endif; ?>
  </td>
  <td width="3%"></td>
  <!-- 右: 書類情報・自社情報 -->
  <td width="40%" valign="top">
    <table class="meta" width="100%" cellpadding="0" cellspacing="0">
      <tr><td class="label">番号</td><td><?= e(($doc['doc_number'] ?? '') ?: '(未採番)') ?></td></tr>
      <tr><td class="label"><?= $isReceipt ? '受領日' : '発行日' ?></td><td><?= e(jdate($doc['issue_date'])) ?></td></tr>
      <?php if ($type === DocumentType::Invoice && !empty($doc['due_date'])): ?>
        <tr><td class="label">お支払期限</td><td><strong><?= e(jdate($doc['due_date'])) ?></strong></td></tr>
      <?php elseif ($type === DocumentType::Quote && !empty($doc['valid_until'])): ?>
        <tr><td class="label">有効期限</td><td><?= e(jdate($doc['valid_until'])) ?></td></tr>
      <?php elseif ($type === DocumentType::Delivery && !empty($doc['delivery_date'])): ?>
        <tr><td class="label">納品日</td><td><?= e(jdate($doc['delivery_date'])) ?></td></tr>
      <?php endif; ?>
    </table>
    <div style="height: 3mm;"></div>
    <?php if ($hasLogo): ?>
      <div><img src="var:logo" style="max-height: 13mm; max-width: 55mm;"></div>
    <?php endif; ?>
    <table width="100%" cellpadding="0" cellspacing="0" class="company"><tr>
      <td valign="top">
        <?php if ($companyName !== ''): ?><div class="name"><?= e($companyName) ?></div><?php endif; ?>
        <?php if ($tradeName !== ''): ?><div class="<?= $companyName === '' ? 'name' : '' ?>"><?= e($tradeName) ?></div><?php endif; ?>
        <?php if (($company['representative'] ?? '') !== ''): ?><div><?= e($company['representative']) ?></div><?php endif; ?>
        <?php if (($company['postal_code'] ?? '') !== ''): ?><div>〒<?= e($company['postal_code']) ?></div><?php endif; ?>
        <?php if (($company['address1'] ?? '') !== ''): ?><div><?= e($company['address1']) ?></div><?php endif; ?>
        <?php if (($company['address2'] ?? '') !== ''): ?><div><?= e($company['address2']) ?></div><?php endif; ?>
        <?php if (($company['tel'] ?? '') !== ''): ?><div>TEL <?= e($company['tel']) ?><?= ($company['fax'] ?? '') !== '' ? '　FAX ' . e($company['fax']) : '' ?></div><?php endif; ?>
        <?php if (($company['email'] ?? '') !== ''): ?><div><?= e($company['email']) ?></div><?php endif; ?>
        <?php if ($showReg): ?><div class="reg">登録番号：<?= e($company['registration_number']) ?></div><?php endif; ?>
      </td>
      <?php if ($hasSeal): ?>
        <td width="21mm" valign="top" align="right"><img src="var:seal" style="width: 19mm; height: 19mm;"></td>
      <?php endif; ?>
    </tr></table>
  </td>
</tr>
</table>

<?php if (!$isReceipt): ?>
<!-- 明細 (改ページ時は見出し行を各ページに繰り返す) -->
<table class="lines" repeat_header="1">
  <thead>
    <tr>
      <th width="6%">No.</th>
      <th width="40%">品名・内容</th>
      <th width="10%">数量</th>
      <th width="7%">単位</th>
      <th width="14%">単価<?= $inclusive ? '(税込)' : '' ?></th>
      <th width="8%">税率</th>
      <th width="15%">金額<?= $inclusive ? '(税込)' : '' ?></th>
    </tr>
  </thead>
  <tbody>
  <?php foreach ($lines as $i => $l): $rate = (int) $l['tax_rate']; ?>
    <tr class="<?= $i % 2 === 1 ? 'even' : '' ?>">
      <td class="center"><?= $i + 1 ?></td>
      <td><?= e($l['description']) ?><?php if ($showMark && $rate === TaxCalculator::REDUCED_RATE): ?> <span class="mark">※</span><?php endif; ?></td>
      <td class="num"><?= e(decimal_display($l['quantity'])) ?></td>
      <td class="center"><?= e($l['unit']) ?></td>
      <td class="num"><?= e(decimal_display($l['unit_price'])) ?></td>
      <td class="center"><?= $rate === 0 ? '対象外' : $rate . '%' ?></td>
      <td class="num"><?= e(amount($l['amount'])) ?></td>
    </tr>
  <?php endforeach; ?>
  <?php for ($i = count($lines); $i < 8; $i++): /* 行数が少ないときは空行で体裁を整える */ ?>
    <tr class="<?= $i % 2 === 1 ? 'even' : '' ?>"><td>&nbsp;</td><td></td><td></td><td></td><td></td><td></td><td></td></tr>
  <?php endfor; ?>
  </tbody>
</table>
<?php endif; ?>

<!-- 合計と税率ごとの区分 (最終ページにまとめて出す) -->
<table class="totals" style="page-break-inside: avoid;" cellpadding="0" cellspacing="0">
<tr>
  <td width="55%">
    <?php if ($showBreakdown && $taxSummaries !== []): ?>
      <table class="breakdown">
        <tr><th>税率区分</th><th>対象額 (税抜)</th><th>消費税額</th></tr>
        <?php foreach ($taxSummaries as $s): $rate = (int) $s['tax_rate']; ?>
          <tr>
            <td><?= e($rateLabel($rate)) ?><?= $showMark && $rate === TaxCalculator::REDUCED_RATE ? ' <span class="mark">※</span>' : '' ?></td>
            <td class="num"><?= e(yen($s['taxable_amount'])) ?></td>
            <td class="num"><?= $rate === 0 ? '-' : e(yen($s['tax_amount'])) ?></td>
          </tr>
        <?php endforeach; ?>
      </table>
      <?php if ($showMark && $hasReduced && !$isReceipt): ?>
        <div class="footnote"><span class="mark">※</span> は軽減税率 (8%) 対象です。</div>
      <?php endif; ?>
      <div class="footnote">消費税の端数処理：税率ごとに<?= e(App\Domain\Rounding::from($doc['rounding_mode'])->label()) ?><?= $inclusive ? '　単価・金額は税込表示' : '' ?></div>
    <?php endif; ?>
  </td>
  <td width="5%"></td>
  <td width="40%">
    <table class="sum">
      <tr><td class="label">小計 (税抜)</td><td class="num"><?= e(yen($doc['subtotal'])) ?></td></tr>
      <tr><td class="label">消費税</td><td class="num"><?= e(yen($doc['tax_total'])) ?></td></tr>
      <tr class="grand"><td>合計 (税込)</td><td class="num"><?= e(yen($doc['total'])) ?></td></tr>
    </table>
    <?php if ($isReceipt && (int) $doc['subtotal'] >= 50000): ?>
      <table width="100%" style="margin-top: 4mm;"><tr><td align="right"><table><tr><td class="stamp">収入印紙</td></tr></table></td></tr></table>
    <?php endif; ?>
  </td>
</tr>
</table>

<?php if ($type === DocumentType::Invoice && ($company['bank_name'] ?? '') !== ''): ?>
<table class="box" width="100%" cellspacing="0" style="page-break-inside: avoid;">
  <tr>
    <td class="head">お振込先</td>
    <td>
      <?= e($company['bank_name']) ?>　<?= e($company['bank_branch'] ?? '') ?>　<?= e($company['bank_account_type'] ?? '') ?>　<?= e($company['bank_account_number'] ?? '') ?><br>
      口座名義：<?= e($company['bank_account_holder'] ?? '') ?>
    </td>
  </tr>
</table>
<?php endif; ?>

<?php if (trim((string) ($doc['notes'] ?? '')) !== ''): ?>
<table class="box" width="100%" cellspacing="0" style="page-break-inside: avoid;">
  <tr>
    <td class="head">備考</td>
    <td><?= nl2br(e($doc['notes'])) ?></td>
  </tr>
</table>
<?php endif; ?>
