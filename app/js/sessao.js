(function () {
  var CHAVE = 'labschedule_aba';
  try {
    if (!sessionStorage.getItem(CHAVE)) {
      location.replace('logout.php?motivo=aba');
    }
  } catch (e) {
  }
})();