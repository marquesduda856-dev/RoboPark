/* login.js - entrar/cadastrar, horários livres e pedido de suporte. */

// marca da aba (ver js/sessao.js): chegar no login = sem sessão nesta aba
const MARCA_ABA = 'labschedule_aba';
try { sessionStorage.removeItem(MARCA_ABA); } catch (e) {}

/* estado */
const form   = document.getElementById('form-login');
const cartao = form.closest('.login-cartao');
const toastEl = document.getElementById('toast');

let modo   = form.dataset.modo;     // 'login' | 'cadastro'
let perfil = form.dataset.perfil;   // 'aluno' | 'professor' | 'tecnico'

function aviso(msg, erro = false) {
  toastEl.textContent = msg;
  toastEl.className = 'show' + (erro ? ' erro' : '');
  clearTimeout(aviso.t);
  aviso.t = setTimeout(() => (toastEl.className = ''), 3800);
}

function atualizar() {
  const cadastro = modo === 'cadastro';
  if (cadastro && perfil === 'tecnico') perfil = 'aluno';   // técnico não cria conta
  const staff = perfil !== 'aluno';

  form.elements.modo.value = modo;
  form.elements.perfil.value = perfil;
  cartao.classList.toggle('modo-cadastro', cadastro);

  /* abas e modo */
  form.querySelectorAll('[data-aba]').forEach((b) =>
    b.setAttribute('aria-selected', String(b.dataset.aba === perfil)));

  // mostra/oculta (e desabilita) o que depende do modo e do perfil
  document.querySelectorAll('[data-modo-so], [data-perfil-so]').forEach((el) => {
    const m = el.dataset.modoSo, p = el.dataset.perfilSo;
    const visivel = (!m || m === modo) && (!p || (p === 'staff' ? staff : !staff));
    el.hidden = !visivel;
    el.querySelectorAll('input').forEach((i) => (i.disabled = !visivel));
    if (el.matches('input')) el.disabled = !visivel;
  });

  // textos que mudam entre entrar e criar conta
  document.querySelectorAll('[data-t-login]').forEach((el) => {
    el.textContent = cadastro ? el.dataset.tCadastro : el.dataset.tLogin;
  });
  document.getElementById('btn-principal').value = cadastro ? 'cadastrar' : 'entrar';
  document.getElementById('btn-principal').textContent = cadastro ? 'Criar conta' : 'Entrar';
}

// abas
form.querySelectorAll('[data-aba]').forEach((b) =>
  b.addEventListener('click', () => { perfil = b.dataset.aba; atualizar(); }));

// entrar <-> Criar conta
document.getElementById('btn-modo').addEventListener('click', () => {
  modo = modo === 'login' ? 'cadastro' : 'login';
  atualizar();
});

// mostrar/ocultar senha
form.querySelectorAll('[data-olho]').forEach((b) =>
  b.addEventListener('click', () => {
    const i = document.getElementById(b.dataset.olho);
    i.type = i.type === 'password' ? 'text' : 'password';
  }));

/* validação */
form.addEventListener('submit', (e) => {
  const acao = e.submitter ? e.submitter.value : 'entrar';
  if (acao === 'visitante') return;

  const f = form.elements, cadastro = acao === 'cadastrar', staff = perfil !== 'aluno';
  const emailOk = /^\S+@\S+\.\S+$/.test(f.email.value.trim());
  let erro = '';

  if (cadastro) {
    if (!f.nome.value.trim() || !emailOk) erro = 'Preenche nome e e-mail institucional, pode ser rapidinho.';
    else if (!staff && !f.matricula.value.trim()) erro = 'Falta a matrícula.';
    else if (!staff && (!f.curso.value || !f.semestre.value || !f.periodo.value)) erro = 'Escolha o curso, o semestre e o período da sua turma.';
    else if (staff && !f.token.value.trim()) erro = 'Informe o token de acesso da coordenação.';
    else if (f.senha.value.length < 8) erro = 'A senha precisa de pelo menos 8 caracteres.';
    else if (f.senha.value !== f.senha2.value) erro = 'As senhas não são iguais. Tenta de novo?';
    else if (!f.aceite.checked) erro = 'Precisamos do seu aceite dos termos e da LGPD pra continuar.';
  } else {
    if (!emailOk) erro = 'Esse e-mail parece incompleto. Confere pra mim?';
    else if (f.senha.value.length < 8) erro = 'A senha precisa de pelo menos 8 caracteres.';
    else if (staff && !f.token.value.trim()) erro = 'Informe o token de acesso da coordenação.';
  }

  if (erro) { e.preventDefault(); aviso(erro, true); }
});

// depois da validação acima: se o envio seguiu, esta aba passa a ser a aba da sessão
form.addEventListener('submit', (e) => {
  if (!e.defaultPrevented) {
    try { sessionStorage.setItem(MARCA_ABA, '1'); } catch (err) {}
  }
});

atualizar();

/* painel "Solicitar suporte técnico" */
const dlgAcesso = document.getElementById('dlg-acesso');
if (dlgAcesso) {
  const formAcesso = document.getElementById('form-acesso');
  const atualizarAcesso = () => {
    const tipo = formAcesso.elements.tipo.value;   // 'email' | 'senha' | 'token'
    formAcesso.querySelectorAll('[data-acesso-so]').forEach((el) => {
      const visivel = el.dataset.acessoSo.split(' ').includes(tipo);
      el.hidden = !visivel;
      el.querySelectorAll('input').forEach((i) => (i.disabled = !visivel));
    });
    const detalhes = formAcesso.querySelector('[data-acesso-detalhes]');
    if (detalhes) detalhes.textContent = { termos: 'Qual é a sua dúvida sobre os termos?', site: 'O que aconteceu no site? (página, o que você fez e o que apareceu)' }[tipo] || 'Detalhes (opcional)';
  };
  formAcesso.querySelectorAll('input[name="tipo"]').forEach((r) => r.addEventListener('change', atualizarAcesso));
  atualizarAcesso();
  if (document.body.dataset.abrirAcesso === '1') dlgAcesso.showModal();   // chegou bloqueado ou o pedido deu erro
}

/* abrir o pedido já no assunto certo (ex.: botão "Solicitar suporte" dos Termos) */
document.addEventListener('click', (e) => {
  const b = e.target.closest('[data-suporte-tipo]');
  if (!b || !dlgAcesso) return;
  const r = dlgAcesso.querySelector('input[name="tipo"][value="' + b.dataset.suporteTipo + '"]');
  if (r) { r.checked = true; r.dispatchEvent(new Event('change')); }
  document.querySelectorAll('dialog[open]').forEach((d) => { if (d !== dlgAcesso) d.close(); });
});

/* horários livres de hoje: acompanha o relógio do sistema */
const painelDisp = document.getElementById('login-disp');
if (painelDisp) {
  const atualizarDisp = () => {
    if (document.hidden) return;
    fetch('disponibilidade.php', { cache: 'no-store', headers: { Accept: 'application/json' } })
      .then((r) => (r.ok ? r.json() : null))
      .then((j) => { if (j && typeof j.html === 'string' && j.html) painelDisp.innerHTML = j.html; })
      .catch(() => {});
  };
  setInterval(atualizarDisp, 60000);
  document.addEventListener('visibilitychange', atualizarDisp);
}
