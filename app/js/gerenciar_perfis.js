/* gerenciar_perfis.js - filtro, busca e modal de ver perfil. */

(() => {
  /* avatar da lista cuja foto não carrega: troca pela inicial do nome */
  document.querySelectorAll('.perfis-avatar-btn img.avatar').forEach((img) => {
    const trocar = () => {
      const span = document.createElement('span');
      span.className = 'avatar'; span.setAttribute('aria-hidden', 'true');
      span.textContent = (img.closest('[data-perfis-ver]')?.dataset.nome || '?').trim().charAt(0).toUpperCase();
      img.replaceWith(span);
    };
    if (img.complete && img.naturalWidth === 0) trocar(); else img.addEventListener('error', trocar, { once: true });
  });

  const corpo = document.getElementById('perfis-corpo');
  const campoBusca = document.getElementById('perfis-busca');
  const semResultado = document.getElementById('perfis-sem-resultado');
  const chips = document.querySelectorAll('.perfis-chip');
  let filtroPerfil = document.querySelector('.perfis-chip.ativo')?.dataset.filtro ?? '';   // a página abre em "Alunos"

  function aplicarFiltro() {
    if (!corpo) return;
    const termo = (campoBusca?.value || '').trim().toLowerCase();
    let visiveis = 0;
    corpo.querySelectorAll('tr').forEach((linha) => {
      const mostrar = (!filtroPerfil || linha.dataset.perfil === filtroPerfil)
                   && (!termo || linha.dataset.busca.includes(termo));
      linha.hidden = !mostrar;
      if (mostrar) visiveis++;
    });
    if (semResultado) semResultado.hidden = visiveis > 0;
  }
  campoBusca?.addEventListener('input', aplicarFiltro);
  chips.forEach((chip) => chip.addEventListener('click', () => {
    filtroPerfil = chip.dataset.filtro;
    chips.forEach((c) => c.classList.toggle('ativo', c === chip));
    // turma / matrícula só existe para aluno: some nas abas de professores e técnicos
    document.querySelector('.tabela-perfis')?.classList.toggle('sem-col-turma', filtroPerfil === 'Professor' || filtroPerfil === 'Técnico');
    aplicarFiltro();
  }));

  /* modal "Mudar turma" */
  document.addEventListener('click', (e) => {
    const botao = e.target.closest('[data-perfis-turma]');
    if (!botao) return;
    const dlg = document.getElementById('dlg-mudar-turma');
    dlg.querySelector('#mt-id').value = botao.dataset.id;
    dlg.querySelector('#mt-nome').textContent = botao.dataset.nome;
    dlg.querySelector('#mt-atual').textContent = botao.dataset.turma || 'sem turma';
    const seletor = dlg.querySelector('#mt-turma');
    seletor.value = '';
    // a turma atual não aparece como opção: é para trocar por outra
    seletor.querySelectorAll('option').forEach((o) => { o.hidden = o.value !== '' && o.value === botao.dataset.turma; });
    dlg.showModal();
  });

  /* modal "Suspender conta" */
  document.addEventListener('click', (e) => {
    const botao = e.target.closest('[data-perfis-suspender]');
    if (!botao) return;
    const dlg = document.getElementById('dlg-suspender');
    dlg.querySelector('#sp-id').value = botao.dataset.id;
    dlg.querySelector('#sp-nome').textContent = botao.dataset.nome;
    dlg.querySelector('#sp-motivo').value = '';
    dlg.showModal();
  });

  /* modal "Ver perfil" */
  document.addEventListener('click', (e) => {
    const botao = e.target.closest('[data-perfis-ver]');
    if (!botao) return;
    const dlg = document.getElementById('dlg-ver-perfil');
    const d = botao.dataset;
    const foto = dlg.querySelector('#vp-foto');
    const inicial = (d.nome || '?').trim().charAt(0).toUpperCase();
    foto.textContent = '';
    if (d.foto) {
      const img = document.createElement('img');
      img.alt = '';   // alt vazio: se a foto falhar, não aparece texto dentro do círculo
      img.addEventListener('error', () => { foto.textContent = inicial; }, { once: true });   // foto não carregou: mostra a inicial
      // a sessão é por aba (?t=…): o endereço montado aqui precisa levar o código, senão foto.php responde 403 e a foto não aparece
      const t = new URL(location.href).searchParams.get('t');
      const url = new URL(d.foto, location.href);
      if (t && !url.searchParams.has('t')) url.searchParams.set('t', t);
      img.src = url.toString();
      foto.appendChild(img);
    } else {
      foto.textContent = inicial;
    }
    dlg.querySelector('#vp-nome').textContent = d.nome;
    const selo = dlg.querySelector('#vp-perfil');
    selo.textContent = d.dev ? 'Técnico desenvolvedor' : d.perfil;
    selo.className = 'selo selo-perfil selo-perfil-' + ({ 'Aluno': 'aluno', 'Professor': 'professor', 'Técnico': 'tecnico' }[d.perfil] || 'aluno');
    dlg.querySelector('#vp-email').textContent = d.email;
    dlg.querySelector('#vp-turma').textContent = d.turma || '—';
    dlg.querySelector('#vp-matricula').textContent = d.matricula || '—';
    dlg.querySelector('#vp-criada').textContent = d.criada;
    // turma e matrícula só existem para aluno: professor e técnico não mostram essas linhas
    dlg.querySelectorAll('[data-so-aluno]').forEach((el) => { el.hidden = d.perfil !== 'Aluno'; });
    dlg.showModal();
  });

  /* "Buscar conta" nos pedidos de ajuda */
  document.addEventListener('click', (e) => {
    const botao = e.target.closest('[data-buscar]');
    if (!botao) return;
    const campo = document.getElementById('perfis-busca');
    if (!campo) return;
    document.querySelector('.perfis-chip[data-filtro=""]')?.click();   // volta para "Todos": a conta procurada pode ser de qualquer perfil
    campo.value = botao.dataset.buscar;
    campo.dispatchEvent(new Event('input', { bubbles: true }));
    campo.scrollIntoView({ behavior: 'smooth', block: 'center' });
    campo.focus();
  });

  /* senhas (novo técnico) */
  document.addEventListener('change', (e) => {
    if (!e.target.matches('[data-mostrar-senha]')) return;
    e.target.closest('form').querySelectorAll('input[name^="senha"]').forEach((campo) => {
      campo.type = e.target.checked ? 'text' : 'password';
    });
  });

  function avisoSenha(form) {
    const aviso = form.querySelector('[data-aviso-senha]');
    const [s1, s2] = form.querySelectorAll('input[name^="senha"]');
    if (!aviso || !s1 || !s2) return;
    if (!aviso.dataset.padrao) aviso.dataset.padrao = aviso.textContent;
    aviso.classList.remove('erro', 'ok');
    if (s2.value === '') {
      aviso.textContent = aviso.dataset.padrao;
    } else if (s1.value !== s2.value) {
      aviso.textContent = 'As senhas ainda não são iguais.';
      aviso.classList.add('erro');
    } else {
      aviso.textContent = 'As senhas conferem.';
      aviso.classList.add('ok');
    }
    s2.setCustomValidity(s2.value !== '' && s1.value !== s2.value ? 'As senhas não são iguais.' : '');
  }
  document.querySelectorAll('form[data-confere-senha]').forEach((form) => {
    form.addEventListener('input', () => avisoSenha(form));
  });
})();

/* atualiza a lista sozinha quando outro técnico mexe nas contas (pedido de exclusão, aprovação etc.), sem apertar F5 */
(() => {
  let versao = null;
  document.addEventListener('labschedule:atualizado', (e) => {
    const nova = e.detail && e.detail.perfis_versao;
    if (!nova) return;
    if (versao === null) { versao = nova; return; }   // primeira leitura: só guarda
    if (nova === versao) return;
    // não recarrega com janela aberta ou enquanto a pessoa digita; tenta de novo na próxima leitura (8 s)
    const digitando = ['INPUT', 'TEXTAREA', 'SELECT'].includes(document.activeElement?.tagName);
    if (document.querySelector('dialog[open]') || digitando) return;
    location.reload();
  });
})();
