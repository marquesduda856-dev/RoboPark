/* fixos.js - comportamentos comuns a todas as páginas: modais, menu do usuário e prévia da foto. */

/* menu do usuário */
const menuUsuario = document.getElementById('menu-usuario');
const botaoUsuario = document.getElementById('btn-usuario');

function fecharMenuUsuario() {
  if (!menuUsuario) return;
  menuUsuario.hidden = true;
  botaoUsuario.setAttribute('aria-expanded', 'false');
}

/* menu e modais */
document.addEventListener('click', (e) => {
  // abre/fecha o menu do usuário
  if (botaoUsuario && e.target.closest('#btn-usuario')) {
    const abrir = menuUsuario.hidden;
    menuUsuario.hidden = !abrir;
    botaoUsuario.setAttribute('aria-expanded', String(abrir));
    return;
  }
  if (menuUsuario && !e.target.closest('#menu-usuario')) fecharMenuUsuario();

  // abrir modal
  const abrir = e.target.closest('[data-abrir]');
  if (abrir) {
    fecharMenuUsuario();
    const dlg = document.getElementById(abrir.dataset.abrir);
    if (dlg && !dlg.open) dlg.showModal();
    return;
  }

  // fechar modal
  if (e.target.closest('[data-fechar]')) {
    e.target.closest('dialog')?.close();
    return;
  }

  // mostrar/ocultar o token em "Meu perfil"
  if (e.target.closest('#token-alternar')) {
    const campo = document.getElementById('token-valor');
    const oculto = campo.textContent.includes('•');
    campo.textContent = oculto ? campo.dataset.token : '••••••••';
    e.target.closest('#token-alternar').textContent = oculto ? 'Ocultar' : 'Mostrar';
    return;
  }

  // clique no fundo escurecido (o alvo é o próprio <dialog>)
  if (e.target.tagName === 'DIALOG') e.target.close();
});

/* teclado */
document.addEventListener('keydown', (e) => {
  if (e.key === 'Escape') fecharMenuUsuario();
});

/* prévia da foto */
document.addEventListener('change', (e) => {
  if (!e.target.matches('#f-foto')) return;
  const arquivo = e.target.files[0];
  const previa = document.getElementById('foto-previa');
  if (arquivo && previa) {
    previa.innerHTML = '<img class="avatar avatar-g" alt="" src="' + URL.createObjectURL(arquivo) + '">';
  }
});

document.addEventListener('click', (e) => {
  const botao = e.target.closest('[data-preencher]');
  const modal = document.getElementById('dlg-agendamento');
  if (!botao || !modal) return;

  const lab = modal.querySelector('[name="laboratorio"]');
  if (lab && botao.dataset.lab) lab.value = botao.dataset.lab;
  const periodo = modal.querySelector('[name="periodo"]');
  if (periodo && botao.dataset.periodo) periodo.value = botao.dataset.periodo;
});

document.addEventListener('submit', (e) => {
  const texto = e.target instanceof HTMLFormElement ? e.target.dataset.confirmar : '';
  if (texto && !confirm(texto)) e.preventDefault();
});

/* foto que não carrega (ex.: imagem ausente no banco deste PC): troca pela inicial ou pelo 👤, sem mostrar texto nem ícone quebrado */
(() => {
  const SUBSTITUTOS = [
    ['.avatar-ver-zoom',      'avatar-placeholder-g'],
    ['.btn-avatar-trocar',    'avatar-placeholder-g'],
    ['.foto-zoom-container',  'avatar-placeholder-zoom'],
    ['.foto-preview-google',  'avatar-placeholder-xl'],
  ];
  function substituir(img) {
    if (!(img instanceof HTMLImageElement) || img.dataset.semFoto) return;
    img.dataset.semFoto = '1';
    for (const [seletor, classe] of SUBSTITUTOS) {
      if (!img.closest(seletor)) continue;
      const ph = document.createElement('div');
      ph.className = classe; ph.textContent = '👤';
      img.replaceWith(ph);
      return;
    }
    if (img.dataset.inicial !== undefined) {            // avatar pequeno (menu/topo): a inicial do nome
      const span = document.createElement('span');
      span.className = img.className; span.setAttribute('aria-hidden', 'true');
      span.textContent = img.dataset.inicial || '?';
      img.replaceWith(span);
    }
  }
  document.addEventListener('error', (e) => substituir(e.target), true);   // 'error' não borbulha: escuta na captura
  const jaFalhou = () => document.querySelectorAll('img').forEach((img) => {
    if (img.complete && img.naturalWidth === 0 && img.getAttribute('src')) substituir(img);
  });
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', jaFalhou); else jaFalhou();
})();
