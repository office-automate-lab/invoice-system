/*
 * 金額計算 (画面のリアルタイム表示用)。
 * サーバー側 src/Domain/TaxCalculator.php と同じ規則で計算する。保存時の金額はサーバーで再計算したものが正。
 *   1. 明細金額 = 単価 × 数量 を端数処理 (円未満)
 *   2. 税率ごとに明細金額を合計
 *   3. 税率ごとに 1 回だけ消費税を端数処理
 * 浮動小数点誤差を避けるため BigInt (単価・数量は 0.01 単位の整数) で計算する。
 * 両者は tests/fixtures/tax-cases.json の同じテストケースで検証している。
 */
(function (root, factory) {
  'use strict';
  var api = factory();
  if (typeof module === 'object' && module.exports) {
    module.exports = api;
  } else {
    root.InvoiceCalc = api;
  }
})(typeof self !== 'undefined' ? self : this, function () {
  'use strict';

  var RATES = [10, 8, 0];
  var MAX_UNIT_PRICE = 9999999999n; // 99,999,999.99 円
  var MAX_QUANTITY = 9999999n;      // 99,999.99

  /** "1,234.5" → 123450n (scale=2)。不正な値は null */
  function parseDecimal(input, scale) {
    if (typeof input === 'number') { input = String(input); }
    if (typeof input !== 'string') { return null; }
    var s = input.trim()
      .replace(/[０-９]/g, function (c) { return String.fromCharCode(c.charCodeAt(0) - 0xFEE0); })
      .replace(/[,， ¥￥]/g, '')
      .replace(/[－−ー]/g, '-')
      .replace(/．/g, '.');
    var m = /^(-?)(\d{1,15})(?:\.(\d+))?$/.exec(s);
    if (!m) { return null; }
    var frac = m[3] || '';
    if (frac.replace(/0+$/, '').length > scale) { return null; }
    frac = (frac.slice(0, scale) + '0'.repeat(scale)).slice(0, scale);
    var value = BigInt(m[2] + frac);
    return m[1] === '-' ? -value : value;
  }

  /** 整数の割り算を端数処理する。マイナスは絶対値で丸めて符号を戻す */
  function divide(numerator, denominator, rounding) {
    var sign = numerator < 0n ? -1n : 1n;
    var abs = numerator < 0n ? -numerator : numerator;
    var q;
    if (rounding === 'ceil') {
      q = (abs + denominator - 1n) / denominator;
    } else if (rounding === 'round') {
      q = (2n * abs + denominator) / (2n * denominator);
    } else {
      q = abs / denominator;
    }
    return sign * q;
  }

  /**
   * @param {Array<{unit_price: bigint, quantity: bigint, tax_rate: number}>} lines
   * @param {'exclusive'|'inclusive'} priceMode
   * @param {'floor'|'round'|'ceil'} rounding
   */
  function calculate(lines, priceMode, rounding) {
    var lineAmounts = [];
    var byRate = {};
    lines.forEach(function (line) {
      var amount = divide(BigInt(line.unit_price) * BigInt(line.quantity), 10000n, rounding);
      lineAmounts.push(amount);
      byRate[line.tax_rate] = (byRate[line.tax_rate] || 0n) + amount;
    });
    var summaries = {};
    var subtotal = 0n;
    var taxTotal = 0n;
    RATES.forEach(function (rate) {
      if (!(rate in byRate)) { return; }
      var sum = byRate[rate];
      var r = BigInt(rate);
      var tax, taxable;
      if (priceMode === 'inclusive') {
        tax = divide(sum * r, 100n + r, rounding);
        taxable = sum - tax;
      } else {
        tax = divide(sum * r, 100n, rounding);
        taxable = sum;
      }
      summaries[rate] = { taxable: Number(taxable), tax: Number(tax), gross: Number(taxable + tax) };
      subtotal += taxable;
      taxTotal += tax;
    });
    return {
      line_amounts: lineAmounts.map(Number),
      summaries: summaries,
      subtotal: Number(subtotal),
      tax_total: Number(taxTotal),
      total: Number(subtotal + taxTotal)
    };
  }

  /**
   * 画面の入力 (文字列) から計算する。入力途中・不正な行は amount=null として集計から除く。
   * @param {Array<{unit_price: string, quantity: string, tax_rate: string}>} rawLines
   */
  function calculateFromInput(rawLines, priceMode, rounding) {
    var valid = [];
    var index = [];
    var invalid = 0;
    rawLines.forEach(function (raw, i) {
      var price = parseDecimal(raw.unit_price, 2);
      var qty = parseDecimal(raw.quantity, 2);
      var rate = parseInt(raw.tax_rate, 10);
      var blank = String(raw.unit_price || '').trim() === '' && String(raw.quantity || '').trim() === '';
      if (blank) { return; }
      if (price === null || qty === null || qty <= 0n || qty > MAX_QUANTITY ||
          (price < 0n ? -price : price) > MAX_UNIT_PRICE || RATES.indexOf(rate) < 0) {
        invalid++;
        return;
      }
      valid.push({ unit_price: price, quantity: qty, tax_rate: rate });
      index.push(i);
    });
    var result = calculate(valid, priceMode, rounding);
    var amounts = rawLines.map(function () { return null; });
    index.forEach(function (lineIndex, k) { amounts[lineIndex] = result.line_amounts[k]; });
    result.amounts_by_row = amounts;
    result.invalid_count = invalid;
    return result;
  }

  return { RATES: RATES, parseDecimal: parseDecimal, divide: divide, calculate: calculate, calculateFromInput: calculateFromInput };
});
