/* 書類フォーム: 明細行の追加・削除、商品からの入力補助、金額のリアルタイム計算 */
(function () {
  'use strict';

  var form = document.querySelector('[data-doc-form]');
  if (!form || !window.InvoiceCalc) { return; }

  var body = form.querySelector('[data-lines-body]');
  var template = form.querySelector('[data-line-template]');
  var MAX_LINES = 200;
  var nextIndex = body.querySelectorAll('[data-line]').length;
  var items = [];
  try { items = JSON.parse(document.getElementById('items-data').textContent || '[]'); } catch (e) { items = []; }
  var itemsByName = {};
  items.forEach(function (item) { itemsByName[item.name] = item; });

  var yen = new Intl.NumberFormat('ja-JP');
  function formatYen(n) { return (n < 0 ? '-' : '') + '¥' + yen.format(Math.abs(n)); }
  function rows() { return Array.prototype.slice.call(body.querySelectorAll('[data-line]')); }
  function setInvalid(el, on) { if (on) { el.setAttribute('aria-invalid', 'true'); } else { el.removeAttribute('aria-invalid'); } }
  function field(row, name) { return row.querySelector('[data-field="' + name + '"]'); }

  function renumber() {
    rows().forEach(function (row, i) { row.querySelector('[data-line-no]').textContent = String(i + 1); });
    var count = rows().length;
    form.querySelector('[data-line-count]').textContent = count + ' / ' + MAX_LINES + ' 行';
    form.querySelector('[data-add-line]').disabled = count >= MAX_LINES;
  }

  function addLine(focus) {
    if (rows().length >= MAX_LINES) { return null; }
    var html = template.innerHTML.replace(/__i__/g, String(nextIndex++));
    var tbody = document.createElement('tbody');
    tbody.innerHTML = html.trim();
    var row = tbody.firstElementChild;
    body.appendChild(row);
    renumber();
    recalc();
    if (focus) { field(row, 'description').focus(); }
    return row;
  }

  function recalc() {
    var priceMode = (form.querySelector('[name="price_mode"]:checked') || {}).value || 'exclusive';
    var rounding = form.querySelector('[name="rounding_mode"]').value;
    var list = rows();
    var raw = list.map(function (row) {
      return {
        unit_price: field(row, 'unit_price').value,
        quantity: field(row, 'quantity').value,
        tax_rate: field(row, 'tax_rate').value
      };
    });
    var result = window.InvoiceCalc.calculateFromInput(raw, priceMode, rounding);
    list.forEach(function (row, i) {
      var cell = row.querySelector('[data-line-amount]');
      var amount = result.amounts_by_row[i];
      cell.textContent = amount === null ? '-' : yen.format(amount);
      var bad = amount === null && (raw[i].unit_price.trim() !== '' || raw[i].quantity.trim() !== '');
      setInvalid(field(row, 'unit_price'), bad && window.InvoiceCalc.parseDecimal(raw[i].unit_price, 2) === null);
      setInvalid(field(row, 'quantity'), bad && !(window.InvoiceCalc.parseDecimal(raw[i].quantity, 2) > 0n));
    });
    form.querySelector('[data-total="subtotal"]').textContent = formatYen(result.subtotal);
    form.querySelector('[data-total="tax"]').textContent = formatYen(result.tax_total);
    form.querySelector('[data-total="total"]').textContent = formatYen(result.total);

    var tbody = form.querySelector('[data-breakdown] tbody');
    tbody.innerHTML = '';
    [10, 8, 0].forEach(function (rate) {
      var s = result.summaries[rate];
      if (!s) { return; }
      var tr = document.createElement('tr');
      [rate === 0 ? '対象外' : rate + '%' + (rate === 8 ? ' (軽減)' : ''), formatYen(s.taxable), rate === 0 ? '-' : formatYen(s.tax)]
        .forEach(function (text, i) {
          var td = document.createElement('td');
          td.textContent = text;
          if (i > 0) { td.className = 'num'; }
          tr.appendChild(td);
        });
      tbody.appendChild(tr);
    });

    var message = form.querySelector('[data-calc-message]');
    if (result.invalid_count > 0) {
      message.textContent = '数量・単価が正しくない行が ' + result.invalid_count + ' 行あります (合計に含めていません)。';
      message.classList.add('field-error');
    } else if (result.total < 0) {
      message.textContent = '合計金額がマイナスです。値引きの金額を確認してください。';
      message.classList.add('field-error');
    } else {
      message.textContent = '';
      message.classList.remove('field-error');
    }
  }

  // 品名に登録済み商品名が入ったら、単位・単価・税率を補完する
  function applyItem(row) {
    var item = itemsByName[field(row, 'description').value];
    if (!item) {
      field(row, 'item_id').value = '';
      return;
    }
    field(row, 'item_id').value = item.id;
    field(row, 'unit').value = item.unit;
    field(row, 'unit_price').value = item.unit_price;
    field(row, 'tax_rate').value = String(item.tax_rate);
    if (field(row, 'quantity').value.trim() === '') { field(row, 'quantity').value = '1'; }
    recalc();
  }

  body.addEventListener('input', function (e) {
    if (e.target.matches('[data-calc-input]')) { recalc(); }
  });
  body.addEventListener('change', function (e) {
    if (e.target.matches('[data-field="description"]')) { applyItem(e.target.closest('[data-line]')); }
    if (e.target.matches('[data-calc-input]')) { recalc(); }
  });
  // 最終行で Enter → 次の行を追加 (フォームを誤送信しない)
  body.addEventListener('keydown', function (e) {
    if (e.key !== 'Enter' || e.isComposing || !e.target.matches('input')) { return; }
    e.preventDefault();
    var row = e.target.closest('[data-line]');
    var list = rows();
    if (row === list[list.length - 1]) {
      addLine(true);
    } else {
      field(list[list.indexOf(row) + 1], 'description').focus();
    }
  });
  body.addEventListener('click', function (e) {
    var button = e.target.closest('[data-remove-line]');
    if (!button) { return; }
    var row = button.closest('[data-line]');
    if (rows().length === 1) {
      row.querySelectorAll('input').forEach(function (input) { input.value = input.dataset.field === 'quantity' ? '1' : ''; });
    } else {
      row.remove();
    }
    renumber();
    recalc();
  });
  form.querySelector('[data-add-line]').addEventListener('click', function () { addLine(true); });
  form.querySelectorAll('[name="price_mode"], [name="rounding_mode"]').forEach(function (el) {
    el.addEventListener('change', recalc);
  });

  // 支払期限のクイック入力
  var issue = form.querySelector('[data-issue-date]');
  form.querySelectorAll('[data-quick-dates] [data-days]').forEach(function (button) {
    button.addEventListener('click', function () {
      var target = form.querySelector('[name="' + button.closest('[data-quick-dates]').dataset.quickDates + '"]');
      var base = issue && issue.value ? new Date(issue.value + 'T00:00:00') : new Date();
      var d;
      if (button.dataset.days === 'end-of-next-month') {
        d = new Date(base.getFullYear(), base.getMonth() + 2, 0);
      } else {
        d = new Date(base.getTime());
        d.setDate(d.getDate() + parseInt(button.dataset.days, 10));
      }
      var pad = function (n) { return String(n).padStart(2, '0'); };
      target.value = d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate());
    });
  });

  renumber();
  recalc();
})();
