/* sessao.js - encerra a sessão quando a aba é fechada. */

(function () {
  var CHAVE = 'labschedule_aba';
  try {
    if (!sessionStorage.getItem(CHAVE)) {
      location.replace('logout.php?motivo=aba');
    }
  } catch (e) {
    // navegador sem sessionStorage: não força a saída
  }
})();