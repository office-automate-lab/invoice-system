/* 画面の描画前にテーマを決める (ちらつき防止のため <head> で読み込む)。保存値がなければ OS の設定に従う。 */
(function () {
  'use strict';
  var saved = null;
  try { saved = localStorage.getItem('theme'); } catch (e) { /* プライベートモードなど */ }
  var dark = saved ? saved === 'dark' : (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches);
  document.documentElement.setAttribute('data-theme', dark ? 'dark' : 'light');
})();
