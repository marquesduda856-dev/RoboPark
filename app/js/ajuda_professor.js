/* ajuda_professor.js - página de dúvidas: abas, contador de caracteres e rolagem até a dúvida do aviso. */

(function () {
  /* abas */
  const abas = document.querySelectorAll('[data-aba]');
  abas.forEach((aba) => {
    aba.addEventListener('click', () => {
      abas.forEach((outra) => {
        const ativa = outra === aba;
        outra.classList.toggle('ativa', ativa);
        outra.setAttribute('aria-selected', ativa ? 'true' : 'false');
        document.getElementById('painel-' + outra.dataset.aba).hidden = !ativa;
      });
    });
  });

  /* contador de caracteres de cada resposta */
  document.querySelectorAll('textarea[data-contador]').forEach((campo) => {
    const contador = document.getElementById(campo.dataset.contador);
    if (!contador) return;
    const contar = () => { contador.textContent = campo.value.length + '/' + campo.maxLength; };
    campo.addEventListener('input', contar);
    contar();
  });

  /* o aviso do sino abre a página já na dúvida certa */
  const alvo = document.querySelector('.duvida.destaque');
  if (alvo) alvo.scrollIntoView({ block: 'center' });
})();
