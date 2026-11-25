/* labs.js - mantém os selos Livre / Em uso / Fechado atualizados. */

(function () {
  const INTERVALO_MS = 15000;
  let buscando = false;

  async function atualizar() {
    const atual = document.getElementById('cards-labs');
    if (!atual || buscando || document.hidden) return;
    buscando = true;
    try {
      const resp = await fetch(window.location.href, { cache: 'no-store', credentials: 'same-origin' });
      if (!resp.ok || resp.redirected) { window.location.reload(); return; }   // sessão acabou: volta pro login
      const doc = new DOMParser().parseFromString(await resp.text(), 'text/html');
      const novo = doc.getElementById('cards-labs');
      if (novo && novo.innerHTML.trim() !== atual.innerHTML.trim()) atual.innerHTML = novo.innerHTML;
    } catch (e) {
      // sem internet por um instante
    } finally {
      buscando = false;
    }
  }

  setInterval(atualizar, INTERVALO_MS);
  document.addEventListener('visibilitychange', () => { if (!document.hidden) atualizar(); });
  window.addEventListener('pageshow', (e) => { if (e.persisted) window.location.reload(); });   // voltar pelo histórico
})();
