/* 共通の画面動作: テーマ切り替え、モバイルメニュー、確認ダイアログ、印刷、アップロード前チェック */
(function () {
  'use strict';

  // ライト/ダークモード
  document.querySelectorAll('[data-theme-toggle]').forEach(function (button) {
    button.addEventListener('click', function () {
      var next = document.documentElement.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
      document.documentElement.setAttribute('data-theme', next);
      try { localStorage.setItem('theme', next); } catch (e) { /* 保存できなくても切り替えは有効 */ }
    });
  });

  // モバイルのサイドメニュー
  var toggle = document.querySelector('[data-sidebar-toggle]');
  function setSidebar(open) {
    document.body.classList.toggle('sidebar-open', open);
    if (toggle) { toggle.setAttribute('aria-expanded', open ? 'true' : 'false'); }
  }
  if (toggle) {
    toggle.addEventListener('click', function () { setSidebar(!document.body.classList.contains('sidebar-open')); });
  }
  document.querySelectorAll('[data-sidebar-close]').forEach(function (el) {
    el.addEventListener('click', function () { setSidebar(false); });
  });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape') { setSidebar(false); } });

  // 取り消しにくい操作の確認 (data-confirm)
  document.addEventListener('click', function (e) {
    var el = e.target.closest('[data-confirm]');
    if (el && !window.confirm(el.getAttribute('data-confirm'))) {
      e.preventDefault();
      e.stopImmediatePropagation();
    }
  }, true);

  // 二重送信の防止 (プレビューは新しいタブで開くので対象外)
  document.querySelectorAll('form').forEach(function (form) {
    form.addEventListener('submit', function (e) {
      var submitter = e.submitter;
      if (submitter && submitter.hasAttribute('formtarget')) { return; }
      if (form.dataset.submitting === '1') { e.preventDefault(); return; }
      form.dataset.submitting = '1';
      setTimeout(function () { form.dataset.submitting = ''; }, 4000);
    });
  });

  // 印刷: PDF を新しいタブで開き、読み込み後に印刷ダイアログを出す
  document.querySelectorAll('[data-print-pdf]').forEach(function (link) {
    link.addEventListener('click', function (e) {
      var w = window.open(link.href, '_blank');
      if (!w) { return; }
      e.preventDefault();
      w.addEventListener('load', function () { try { w.print(); } catch (err) { /* 手動で印刷 */ } });
    });
  });

  // 画像アップロード: 送信前にサイズと形式を確認する (最終的な検証はサーバー側)
  document.querySelectorAll('input[type="file"][data-max-bytes]').forEach(function (input) {
    input.addEventListener('change', function () {
      var file = input.files && input.files[0];
      var max = parseInt(input.getAttribute('data-max-bytes'), 10);
      input.setCustomValidity('');
      if (file && file.size > max) {
        input.setCustomValidity('ファイルサイズは 2MB までです。');
      } else if (file && ['image/png', 'image/jpeg'].indexOf(file.type) < 0) {
        input.setCustomValidity('PNG または JPEG の画像を選択してください。');
      }
      input.reportValidity();
    });
  });

  // エラー表示へフォーカス
  var alertBox = document.querySelector('[data-autofocus]');
  if (alertBox) { alertBox.focus(); }

  // ドロップダウンの外側クリックで閉じる
  document.addEventListener('click', function (e) {
    document.querySelectorAll('details.dropdown[open], details.user-menu[open]').forEach(function (d) {
      if (!d.contains(e.target)) { d.removeAttribute('open'); }
    });
  });
})();
