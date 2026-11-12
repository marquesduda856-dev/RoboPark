const menuUsuario = document.getElementById('menu-usuario');
const botaoUsuario = document.getElementById('btn-usuario');

function fecharMenuUsuario() {
  if (!menuUsuario) return;
  menuUsuario.hidden = true;
  botaoUsuario.setAttribute('aria-expanded', 'false');
}

document.addEventListener('click', (e) => {
  if (botaoUsuario && e.target.closest('#btn-usuario')) {
    const abrir = menuUsuario.hidden;
    menuUsuario.hidden = !abrir;
    botaoUsuario.setAttribute('aria-expanded', String(abrir));
    return;
  }
  if (menuUsuario && !e.target.closest('#menu-usuario')) fecharMenuUsuario();

  const abrir = e.target.closest('[data-abrir]');
  if (abrir) {
    fecharMenuUsuario();
    const dlg = document.getElementById(abrir.dataset.abrir);
    if (dlg && !dlg.open) dlg.showModal();
    return;
  }

  if (e.target.closest('[data-fechar]')) {
    e.target.closest('dialog')?.close();
    return;
  }

  if (e.target.closest('#token-alternar')) {
    const campo = document.getElementById('token-valor');
    const oculto = campo.textContent.includes('•');
    campo.textContent = oculto ? campo.dataset.token : '••••••••';
    e.target.closest('#token-alternar').textContent = oculto ? 'Ocultar' : 'Mostrar';
    return;
  }

  if (e.target.tagName === 'DIALOG') e.target.close();
});

document.addEventListener('keydown', (e) => {
  if (e.key === 'Escape') fecharMenuUsuario();
});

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

  const [ano, mes, dia] = (botao.dataset.data || '').split('-').map(Number);
  const diaSemana = ano ? (new Date(ano, mes - 1, dia).getDay() + 6) % 7 : -1;
  modal.querySelectorAll('input[name="dias[]"]').forEach((caixa) => {
    caixa.checked = !caixa.disabled && Number(caixa.value) === diaSemana;
  });
});