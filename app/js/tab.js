/* tab.js - cada aba do navegador tem a sua própria sessão. */

(function () {
  var t = new URLSearchParams(location.search).get('t');
  if (!t) return;
  try { sessionStorage.setItem('labschedule_tab', t); } catch (e) { /* segue sem guardar */ }

  function comT(url) {
    if (typeof url !== 'string' || url === '' || /^([a-z][a-z0-9+.-]*:|\/\/|#)/i.test(url)) return url;
    if (!/\.php/i.test(url) || /[?&]t=/.test(url)) return url;
    var hash = '', i = url.indexOf('#');
    if (i >= 0) { hash = url.slice(i); url = url.slice(0, i); }
    return url + (url.indexOf('?') >= 0 ? '&' : '?') + 't=' + encodeURIComponent(t) + hash;
  }

  if (window.fetch) {
    var fetchOriginal = window.fetch;
    window.fetch = function (url, opcoes) { return fetchOriginal.call(this, comT(url), opcoes); };
  }
  if (navigator.sendBeacon) {
    var beaconOriginal = navigator.sendBeacon.bind(navigator);
    navigator.sendBeacon = function (url, dados) { return beaconOriginal(comT(url), dados); };
  }

  // links que o JavaScript cria depois (ex.: resultados da busca)
  function ajustarLink(e) {
    var a = e.target && e.target.closest ? e.target.closest('a[href]') : null;
    if (!a) return;
    var href = a.getAttribute('href');
    var novo = comT(href);
    if (novo !== href) a.setAttribute('href', novo);
  }
  ['mousedown', 'click', 'auxclick', 'contextmenu', 'keydown'].forEach(function (ev) {
    document.addEventListener(ev, ajustarLink, true);
  });
})();
