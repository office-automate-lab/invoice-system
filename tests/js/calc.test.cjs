// 画面側の金額計算 (public/assets/js/calc.js) のテスト。PHP と同じ tests/fixtures/tax-cases.json を使う。
//   node --test tests/js
'use strict';
const test = require('node:test');
const assert = require('node:assert/strict');
const path = require('node:path');
const calc = require(path.join(__dirname, '../../public/assets/js/calc.js'));
const fixture = require(path.join(__dirname, '../fixtures/tax-cases.json'));

for (const c of fixture.cases) {
  test(`税計算: ${c.name}`, () => {
    const lines = c.lines.map((l) => ({
      unit_price: calc.parseDecimal(l.unit_price, 2),
      quantity: calc.parseDecimal(l.quantity, 2),
      tax_rate: l.tax_rate,
    }));
    const r = calc.calculate(lines, c.price_mode, c.rounding);
    assert.deepEqual(r.line_amounts, c.expected.line_amounts);
    for (const [rate, s] of Object.entries(c.expected.summaries)) {
      assert.equal(r.summaries[rate].taxable, s.taxable, `${rate}% 対象額`);
      assert.equal(r.summaries[rate].tax, s.tax, `${rate}% 消費税`);
    }
    assert.equal(Object.keys(r.summaries).length, Object.keys(c.expected.summaries).length);
    assert.equal(r.subtotal, c.expected.subtotal);
    assert.equal(r.tax_total, c.expected.tax_total);
    assert.equal(r.total, c.expected.total);
  });
}

for (const [input, scale, expected] of fixture.parse_cases) {
  test(`数値の解析: "${input}" (scale ${scale})`, () => {
    const v = calc.parseDecimal(input, scale);
    assert.equal(v === null ? null : Number(v), expected);
  });
}

test('画面入力: 入力途中・不正な行は合計から除き、件数を返す', () => {
  const r = calc.calculateFromInput([
    { unit_price: '1000', quantity: '2', tax_rate: '10' },
    { unit_price: '', quantity: '', tax_rate: '10' },        // 空行 (無視)
    { unit_price: 'abc', quantity: '1', tax_rate: '10' },     // 不正
    { unit_price: '500', quantity: '0', tax_rate: '10' },     // 数量 0 は不正
    { unit_price: '500', quantity: '1', tax_rate: '5' },      // 税率 5% は不正
  ], 'exclusive', 'floor');
  assert.deepEqual(r.amounts_by_row, [2000, null, null, null, null]);
  assert.equal(r.invalid_count, 3);
  assert.equal(r.total, 2200);
});

test('画面入力: 上限を超える単価・数量は不正として扱う', () => {
  const r = calc.calculateFromInput([
    { unit_price: '100000000', quantity: '1', tax_rate: '10' },
    { unit_price: '1', quantity: '100000', tax_rate: '10' },
  ], 'exclusive', 'floor');
  assert.equal(r.invalid_count, 2);
  assert.equal(r.total, 0);
});
