const MARCA_ABA = 'labschedule_aba';
try { sessionStorage.removeItem(MARCA_ABA); } catch (e) {}
const form   = document.getElementById('form-login');
const cartao = form.closest('.login-cartao');
const toastEl = document.getElementById('toast');

let modo   = form.dataset.modo;
let perfil = form.dataset.perfil;

const MENSAGENS = {
  semDemo: 'A demonstração é só da conta de aluno. Professor e técnico entram com a conta e o token da coordenação.',
};

function aviso(msg, erro = false) {
  toastEl.textContent = msg;
  toastEl.className = 'show' + (erro ? ' erro' : '');
  clearTimeout(aviso.t);
  aviso.t = setTimeout(() => (toastEl.className = ''), 3800);
}

function atualizar() {
  const cadastro = modo === 'cadastro';
  if (cadastro && perfil === 'tecnico') perfil = 'aluno';
  const staff = perfil !== 'aluno';

  form.elements.modo.value = modo;
  form.elements.perfil.value = perfil;
  cartao.classList.toggle('modo-cadastro', cadastro);

  form.querySelectorAll('[data-aba]').forEach((b) =>
    b.setAttribute('aria-selected', String(b.dataset.aba === perfil)));

  document.querySelectorAll('[data-modo-so], [data-perfil-so]').forEach((el) => {
    const m = el.dataset.modoSo, p = el.dataset.perfilSo;
    const visivel = (!m || m === modo) && (!p || (p === 'staff' ? staff : !staff));
    el.hidden = !visivel;
    el.querySelectorAll('input').forEach((i) => (i.disabled = !visivel));
    if (el.matches('input')) el.disabled = !visivel;
  });

  document.querySelectorAll('[data-t-login]').forEach((el) => {
    el.textContent = cadastro ? el.dataset.tCadastro : el.dataset.tLogin;
  });
  document.getElementById('btn-principal').value = cadastro ? 'cadastrar' : 'entrar';
  document.getElementById('btn-principal').textContent = cadastro ? 'Criar conta' : 'Entrar';
}

form.querySelectorAll('[data-aba]').forEach((b) =>
  b.addEventListener('click', () => { perfil = b.dataset.aba; atualizar(); }));

document.getElementById('btn-modo').addEventListener('click', () => {
  modo = modo === 'login' ? 'cadastro' : 'login';
  atualizar();
});

form.querySelectorAll('[data-olho]').forEach((b) =>
  b.addEventListener('click', () => {
    const i = document.getElementById(b.dataset.olho);
    i.type = i.type === 'password' ? 'text' : 'password';
  }));

document.getElementById('btn-demo').addEventListener('click', () => {
  const d = DEMO[perfil];
  if (!d) { aviso(MENSAGENS.semDemo); return; }
  form.elements.email.value = d.email;
  form.elements.senha.value = d.senha;
  if (form.elements.token) form.elements.token.value = d.token;
});

form.addEventListener('submit', (e) => {
  const acao = e.submitter ? e.submitter.value : 'entrar';
  if (acao === 'visitante') return;

  const f = form.elements, cadastro = acao === 'cadastrar', staff = perfil !== 'aluno';
  const emailOk = /^\S+@\S+\.\S+$/.test(f.email.value.trim());
  let erro = '';

  if (cadastro) {
    if (!f.nome.value.trim() || !emailOk) erro = 'Preenche nome e e-mail institucional, pode ser rapidinho.';
    else if (!staff && (!f.matricula.value.trim() || !f.turma.value.trim())) erro = 'Falta a matrícula e a turma.';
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

form.addEventListener('submit', (e) => {
  if (!e.defaultPrevented) {
    try { sessionStorage.setItem(MARCA_ABA, '1'); } catch (err) {}
  }
});

atualizar();