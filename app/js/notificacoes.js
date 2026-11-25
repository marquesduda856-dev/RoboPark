/* notificacoes.js - atualiza o sino e o contador de chamados sem recarregar a página. */

/* atualização automática */
(function () {
  const badge = document.getElementById('notif-badge');
  if (!badge || !badge.dataset.ativo) return;   // visitante não tem notificações

  const INTERVALO_MS = 8000;
  const botao = document.querySelector('.btn-notificacao');
  const abaTotal = document.getElementById('notif-aba-total');
  const painelNovas = document.getElementById('notif-painel-novas');
  const painelLidas = document.getElementById('notif-painel-lidas');
  const voltar = location.pathname.split('/').pop() + location.search;   // para onde os botões do sino voltam
  let buscando = false;

  function atualizarMenuChamados(n) {
    if (n === null || n === undefined) return;   // só técnico recebe esse número
    const link = document.querySelector('.nav-menu a[href="chamados.php"]');
    if (!link) return;
    let marca = link.querySelector('.menu-badge');
    if (n > 0) {
      if (!marca) {
        marca = document.createElement('span');
        marca.className = 'menu-badge';
        marca.title = 'Pedidos de suporte esperando um técnico';
        link.appendChild(marca);
      }
      marca.textContent = String(n);
    } else if (marca) {
      marca.remove();
    }
  }

  async function atualizar() {
    if (document.hidden || buscando) return;
    buscando = true;
    try {
      const resposta = await fetch('notificacoes.php?acao=painel&voltar=' + encodeURIComponent(voltar), {
        credentials: 'same-origin',
        headers: { Accept: 'application/json' },
        cache: 'no-store',
      });
      if (!resposta.ok) return;
      const dados = await resposta.json();
      const n = parseInt(dados.nao_lidas, 10) || 0;
      const antes = parseInt(badge.textContent, 10) || 0;

      badge.textContent = String(n);
      badge.hidden = n === 0;
      if (botao) botao.setAttribute('aria-label', 'Notificações' + (n ? ' (' + n + ' não lidas)' : ''));
      if (abaTotal) abaTotal.textContent = String(n);
      if (painelNovas) painelNovas.innerHTML = dados.html_novas;
      if (painelLidas) painelLidas.innerHTML = dados.html_lidas;
      atualizarMenuChamados(dados.chamados_abertos);

      if (n > antes) {   // chegou aviso novo: destaca o sino por um instante
        badge.classList.add('notif-pulsa');
        setTimeout(() => badge.classList.remove('notif-pulsa'), 2500);
      }
      document.dispatchEvent(new CustomEvent('labschedule:atualizado', { detail: dados }));
    } catch (e) { /* sem rede */ }
    finally { buscando = false; }
  }

  setInterval(atualizar, INTERVALO_MS);
  document.addEventListener('visibilitychange', () => { if (!document.hidden) atualizar(); });
  window.addEventListener('focus', atualizar);
  atualizar();
})();

/* abas do painel */
(function () {
  const abas = document.querySelectorAll('[data-notif-aba]');
  abas.forEach((aba) => {
    aba.addEventListener('click', () => {
      abas.forEach((outra) => {
        const ativa = outra === aba;
        outra.classList.toggle('ativa', ativa);
        outra.setAttribute('aria-selected', ativa ? 'true' : 'false');
        document.getElementById('notif-painel-' + outra.dataset.notifAba).hidden = !ativa;
      });
    });
  });
})();
