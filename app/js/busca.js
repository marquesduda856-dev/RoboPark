/* busca.js - sugestões da busca global. */

(() => {
  const campo = document.getElementById('busca-global');
  const painel = document.getElementById('busca-resultados');
  if (!campo || !painel) return;

  let temporizador = null;
  let controlador = null;
  let indiceAtivo = -1;
  let linksAtuais = [];

  const icones = {
    'Laboratório': '⚗',
    'Equipamento': '⚙',
    'Turma': '▦',
    'Responsável': '👤',
    'Agendamento': '📅',
    'Diário': '☰'
  };

  function fechar() {
    painel.hidden = true;
    campo.setAttribute('aria-expanded', 'false');
    campo.removeAttribute('aria-activedescendant');
    indiceAtivo = -1;
  }

  function mostrarMensagem(mensagem, classe = 'busca-vazio') {
    painel.replaceChildren();
    const p = document.createElement('p');
    p.className = classe;
    p.textContent = mensagem;
    painel.appendChild(p);
    painel.hidden = false;
    campo.setAttribute('aria-expanded', 'true');
  }

  function renderizar(resultados) {
    painel.replaceChildren();
    linksAtuais = [];
    indiceAtivo = -1;

    if (!resultados.length) {
      mostrarMensagem('Nenhum resultado encontrado. Tente outro termo.');
      return;
    }

    const grupos = new Map();
    resultados.forEach(item => {
      if (!grupos.has(item.tipo)) grupos.set(item.tipo, []);
      grupos.get(item.tipo).push(item);
    });

    grupos.forEach((itens, tipo) => {
      const titulo = document.createElement('div');
      titulo.className = 'busca-grupo';
      titulo.textContent = tipo;
      painel.appendChild(titulo);

      itens.forEach(item => {
        const link = document.createElement('a');
        link.className = 'busca-item';
        link.href = item.url;
        link.setAttribute('role', 'option');
        link.setAttribute('aria-selected', 'false');

        const icone = document.createElement('span');
        icone.className = 'busca-icone';
        icone.setAttribute('aria-hidden', 'true');
        icone.textContent = icones[item.tipo] || '⌕';

        const textos = document.createElement('span');
        textos.className = 'busca-item-texto';
        const nome = document.createElement('strong');
        nome.textContent = item.titulo;
        const detalhe = document.createElement('small');
        detalhe.textContent = item.descricao;
        textos.append(nome, detalhe);
        link.append(icone, textos);
        painel.appendChild(link);
        linksAtuais.push(link);
      });
    });

    painel.hidden = false;
    campo.setAttribute('aria-expanded', 'true');
  }

  async function pesquisar() {
    const termo = campo.value.trim();
    if (termo.length < 2) {
      fechar();
      return;
    }

    if (controlador) controlador.abort();
    controlador = new AbortController();
    mostrarMensagem('Pesquisando...', 'busca-carregando');

    try {
      const resposta = await fetch('busca.php?q=' + encodeURIComponent(termo), {
        headers: { 'Accept': 'application/json' },
        signal: controlador.signal
      });
      if (!resposta.ok) throw new Error('Falha na pesquisa');
      const dados = await resposta.json();
      if (campo.value.trim() !== termo) return;
      renderizar(Array.isArray(dados.resultados) ? dados.resultados : []);
    } catch (erro) {
      if (erro.name !== 'AbortError') mostrarMensagem('Não foi possível realizar a pesquisa agora.');
    }
  }

  campo.addEventListener('input', () => {
    clearTimeout(temporizador);
    temporizador = setTimeout(pesquisar, 280);
  });

  campo.addEventListener('keydown', (evento) => {
    if (painel.hidden || !linksAtuais.length) {
      if (evento.key === 'Escape') fechar();
      return;
    }
    if (evento.key === 'ArrowDown' || evento.key === 'ArrowUp') {
      evento.preventDefault();
      indiceAtivo = evento.key === 'ArrowDown'
        ? (indiceAtivo + 1) % linksAtuais.length
        : (indiceAtivo - 1 + linksAtuais.length) % linksAtuais.length;
      linksAtuais.forEach((link, i) => {
        link.setAttribute('aria-selected', String(i === indiceAtivo));
        if (i === indiceAtivo) link.scrollIntoView({ block: 'nearest' });
      });
    } else if (evento.key === 'Enter' && indiceAtivo >= 0) {
      evento.preventDefault();
      linksAtuais[indiceAtivo].click();
    } else if (evento.key === 'Escape') {
      fechar();
    }
  });

  document.addEventListener('click', (evento) => {
    if (!evento.target.closest('.busca-container')) fechar();
  });

  campo.addEventListener('focus', () => {
    if (campo.value.trim().length >= 2 && painel.childElementCount) {
      painel.hidden = false;
      campo.setAttribute('aria-expanded', 'true');
    }
  });
})();
