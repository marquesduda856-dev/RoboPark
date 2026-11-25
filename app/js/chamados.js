/* chamados.js - página de chamados: abas, detalhe e atualização automática. */

(function () {
  let dados = JSON.parse(document.getElementById('chamados-json')?.textContent || '{}');
  const dlg = document.getElementById('dlg-chamado');
  if (!dlg) return;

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

  /* detalhe do chamado */
  const formSolucao = dlg.querySelector('[data-form-solucao]');
  const botaoResolvido = dlg.querySelector('[data-mostrar-solucao]');
  const formExclusao = dlg.querySelector('[data-form-exclusao]');
  const botaoExclusao = dlg.querySelector('[data-mostrar-exclusao]');
  const formRecusa = dlg.querySelector('[data-form-recusa]');
  const botaoRecusa = dlg.querySelector('[data-mostrar-recusa]');
  const bloco = (nome) => dlg.querySelectorAll('[data-bloco="' + nome + '"]');
  const mostrar = (nome, sim) => bloco(nome).forEach((el) => { el.hidden = !sim; });

  function abrir(id) {
    const c = dados[id];
    if (!c) return;
    dlg.querySelectorAll('[data-c]').forEach((el) => {
      const chave = el.dataset.c;
      el.textContent = chave === 'id' ? '#' + c.id : (c[chave] ?? '');
    });
    const selo = dlg.querySelector('[data-c="status"]');
    selo.className = 'selo selo-chamado-' + c.classe;
    dlg.querySelectorAll('[data-campo-id]').forEach((campo) => { campo.value = c.id; });

    const resolvido = c.status === 'Resolvido';
    const suspensao = c.tipo === 'suspensao';
    const mais32 = c.tipo === 'mais32';   // pedido de agendamento para 32+ alunos: o técnico aceita ou recusa
    mostrar('assumir', c.status === 'Aberto' && !suspensao && !mais32);
    mostrar('resolver', !resolvido && !suspensao && !mais32);
    mostrar('mais32', mais32);
    mostrar('mais32-acoes', mais32 && !!c.m32_decidivel);
    if (formRecusa) { formRecusa.hidden = true; formRecusa.reset(); }
    if (botaoRecusa) botaoRecusa.hidden = false;
    mostrar('suspensao', suspensao);
    mostrar('suspensao-acoes', suspensao && !!c.sus_decidivel);
    const manter = dlg.querySelector('[data-botao-manter]');
    if (manter) manter.disabled = !c.sus_pode_manter;
    if (formExclusao) formExclusao.hidden = true;
    if (botaoExclusao) botaoExclusao.hidden = false;
    mostrar('tecnico', c.tecnico !== '');
    mostrar('solucao', resolvido);
    formSolucao.hidden = true;
    botaoResolvido.hidden = false;
    formSolucao.reset();

    if (!dlg.open) dlg.showModal();
  }

  ['painel-ativos', 'painel-resolvidos'].forEach((idPainel) => {
    const painel = document.getElementById(idPainel);
    if (!painel) return;
    painel.addEventListener('click', (e) => {
      const linha = e.target.closest('tr[data-chamado]');
      if (linha) abrir(linha.dataset.chamado);
    });
    painel.addEventListener('keydown', (e) => {
      const linha = e.target.closest('tr[data-chamado]');
      if (linha && (e.key === 'Enter' || e.key === ' ')) { e.preventDefault(); abrir(linha.dataset.chamado); }
    });
  });

  /* excluir conta (suspensão): pede uma confirmação antes */
  if (botaoExclusao) {
    botaoExclusao.addEventListener('click', () => {
      formExclusao.hidden = false;
      botaoExclusao.hidden = true;
    });
  }

  /* recusar pedido de 32+: abre o campo de motivo antes de confirmar */
  if (botaoRecusa) {
    botaoRecusa.addEventListener('click', () => {
      formRecusa.hidden = false;
      botaoRecusa.hidden = true;
      formRecusa.querySelector('textarea')?.focus();
    });
  }

  /* resolver */
  botaoResolvido.addEventListener('click', () => {
    formSolucao.hidden = false;
    botaoResolvido.hidden = true;
    formSolucao.querySelector('textarea').focus();
  });

  /* atualização automática */
  const main = document.getElementById('chamados-main');
  let versao = main?.dataset.versao || '';
  let atualizando = false;
  let adiado = false;   // mudou enquanto o detalhe estava aberto: atualiza quando fechar

  async function recarregarLista() {
    if (atualizando) return;
    atualizando = true;
    try {
      const resposta = await fetch(location.pathname + location.search, { credentials: 'same-origin', cache: 'no-store' });
      if (!resposta.ok) return;
      const doc = new DOMParser().parseFromString(await resposta.text(), 'text/html');
      const novoMain = doc.getElementById('chamados-main');
      if (!novoMain) return;   // sessão expirou ou página diferente: não mexe em nada

      ['painel-ativos', 'painel-resolvidos'].forEach((idPainel) => {
        const novo = doc.getElementById(idPainel);
        if (novo) document.getElementById(idPainel).innerHTML = novo.innerHTML;
      });
      ['aba-ativos', 'aba-resolvidos'].forEach((idAba) => {
        const novo = doc.querySelector('#' + idAba + ' .aba-total');
        const atual = document.querySelector('#' + idAba + ' .aba-total');
        if (novo && atual) atual.textContent = novo.textContent;
      });
      const resumoNovo = doc.querySelector('.conteudo-cabecalho p');
      const resumo = document.querySelector('.conteudo-cabecalho p');
      if (resumoNovo && resumo) resumo.innerHTML = resumoNovo.innerHTML;

      const json = doc.getElementById('chamados-json');
      if (json) dados = JSON.parse(json.textContent || '{}');
      versao = novoMain.dataset.versao || versao;
      adiado = false;
    } catch (e) { /* tenta de novo no próximo ciclo */ }
    finally { atualizando = false; }
  }

  document.addEventListener('labschedule:atualizado', (e) => {
    const nova = e.detail && e.detail.chamados_versao;
    if (!nova || nova === versao) return;
    if (dlg.open) { adiado = true; return; }   // não troca a lista debaixo de quem está lendo/escrevendo a solução
    recarregarLista();
  });
  dlg.addEventListener('close', () => { if (adiado) recarregarLista(); });
})();
