/* equip.js - modais de manutenção e de relato de problema. */

document.addEventListener('click', (e) => {
  const botao = e.target.closest('[data-abrir="dlg-manutencao"]');
  if (!botao) return;

  document.getElementById('manutencao-id').value = botao.dataset.equipId || '';
  document.getElementById('manutencao-nome').textContent = botao.dataset.equipNome || '';

  const campo = document.querySelector('#dlg-manutencao textarea[name="descricao"]');
  if (campo) {
    campo.value = '';
    setTimeout(() => campo.focus(), 0);
  }
});

document.addEventListener('click', (e) => {
  const botao = e.target.closest('[data-abrir="dlg-problema"]');
  if (!botao) return;

  document.getElementById('problema-id').value = botao.dataset.equipId || '';
  document.getElementById('problema-nome').textContent = botao.dataset.equipNome || '';

  const campo = document.querySelector('#dlg-problema textarea[name="descricao"]');
  if (campo) {
    campo.value = '';
    setTimeout(() => campo.focus(), 0);
  }
});
