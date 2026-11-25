/* agendamento.js - modal de novo agendamento. */

(function () {
  const modal = document.getElementById('dlg-agendamento');
  if (!modal) return;
  const select  = modal.querySelector('select[name="laboratorio"]');
  const periodo = modal.querySelector('select[name="periodo"]');
  const chipsDia = modal.querySelectorAll('#dias-agendamento input[type="checkbox"][data-data]');
  const itens   = modal.querySelectorAll('.chips-equip label[data-lab]');
  const vazio   = document.getElementById('equip-vazio');
  const aviso   = document.getElementById('bloqueio-aviso');
  const turma   = modal.querySelector('select[name="turma"]');
  if (!select) return;

  let bloqueios = [];
  try { bloqueios = JSON.parse(document.getElementById('bloqueios-json')?.textContent || '[]'); } catch (e) { bloqueios = []; }
  let config = { hoje: '', limite: '', feriados: {}, ocupadas: [] };
  try { config = JSON.parse(document.getElementById('agendamento-config')?.textContent || '{}'); } catch (e) { /* usa o padrão */ }

  function atualizarEquipamentos() {
    let visiveis = 0;
    itens.forEach((label) => {
      const mostrar = label.dataset.lab === select.value;
      label.hidden = !mostrar;
      const caixa = label.querySelector('input');
      if (!mostrar && caixa) caixa.checked = false;   // não deixa marcado um equipamento de outro laboratório
      if (mostrar) visiveis++;
    });
    if (vazio) vazio.hidden = visiveis > 0;
  }

  // bloqueio que cobre esse laboratório numa das datas marcadas, no período escolhido
  function bloqueioDe(lab, datas) {
    return bloqueios.find((b) => b.lab === lab
      && (!b.periodo || b.periodo === periodo.value)
      && datas.some((d) => d >= b.ini && d <= b.fim));
  }

  function atualizarBloqueios() {
    const datas = [...escolhidas];
    const motivos = [];
    [...select.options].forEach((opt) => {
      if (!opt.value) return;
      opt.dataset.nome = opt.dataset.nome || opt.textContent;
      const b = datas.length ? bloqueioDe(opt.value, datas) : null;
      opt.disabled = !!b;
      opt.textContent = b ? opt.dataset.nome + ' — bloqueado' : opt.dataset.nome;
      if (b) motivos.push(opt.dataset.nome + ': ' + b.motivo);
    });
    if (select.selectedOptions[0]?.disabled) {            // o laboratório escolhido foi bloqueado: troca pelo primeiro liberado
      const livre = [...select.options].find((o) => !o.disabled);
      if (livre) select.value = livre.value;
    }
    if (aviso) {
      aviso.hidden = motivos.length === 0;
      aviso.textContent = motivos.length ? '🚧 Bloqueado pelo técnico nas datas escolhidas → ' + motivos.join(' · ') : '';
    }
    atualizarEquipamentos();
  }

  /* dias: atalhos da semana + calendário (as datas escolhidas viram campos datas[]) */
  const escolhidas = new Set();
  const botaoCal   = document.getElementById('abrir-calendario');
  const calendario = document.getElementById('calendario-dias');
  const resumo     = document.getElementById('dias-resumo');
  const campos     = document.getElementById('datas-campos');
  const MESES = ['janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];
  const SEMANA = ['S', 'T', 'Q', 'Q', 'S', 'S', 'D'];
  const ymd = (a, m, d) => a + '-' + String(m + 1).padStart(2, '0') + '-' + String(d).padStart(2, '0');
  const br  = (s) => s.slice(8, 10) + '/' + s.slice(5, 7);
  let visivel = null;   // mês mostrado no calendário: { ano, mes }

  // segunda a sexta, de hoje até o limite, fora feriados
  function dataPermitida(s) {
    const [a, m, d] = s.split('-').map(Number);
    const dow = new Date(a, m - 1, d).getDay();
    return s >= config.hoje && s <= config.limite && dow >= 1 && dow <= 5 && !config.feriados[s];
  }

  /* vários dias no mesmo horário: ao marcar o 2º dia pede confirmação; confirmado, só dias livres (lab + horário + turma) */
  const dlgMulti   = document.getElementById('dlg-multidias');
  const textoMulti = document.getElementById('multidias-texto');
  const avisoMulti = document.getElementById('multidias-aviso');
  let multiDias = false;     // o usuário confirmou que quer vários dias
  let diaPendente = null;    // dia clicado que espera a resposta do aviso

  const equipMarcados = () => [...modal.querySelectorAll('input[name="equipamentos[]"]:checked')].map((i) => i.value);

  // quem ocupa esse dia no lab/horário escolhido (mesmo laboratório, mesma turma ou algum equipamento marcado), ou null se estiver livre
  function ocupanteDe(data) {
    if (!periodo.value) return null;
    const eq = equipMarcados();
    return (config.ocupadas || []).find((o) => o.d === data && o.p === periodo.value
      && (o.l === select.value || (turma && turma.value && o.t === turma.value) || o.e.some((c) => eq.includes(c)))) || null;
  }
  // com o modo "vários dias" ligado, dia ocupado não pode ser marcado (os já marcados continuam, para poderem ser desmarcados)
  const diaTravado = (data) => multiDias && !escolhidas.has(data) && !!ocupanteDe(data);
  function motivoOcupado(data) {
    const o = ocupanteDe(data);
    if (!o) return '';
    return o.l === select.value ? 'Ocupado: a turma ' + o.t + ' já está nesse laboratório e horário'
      : (turma && o.t === turma.value ? 'A turma ' + o.t + ' já tem agendamento nesse horário' : 'Um equipamento escolhido já está reservado nesse horário');
  }

  function alternarDia(data, marcar) {
    if (!marcar) { escolhidas.delete(data); sincronizar(); return; }
    if (escolhidas.size >= 1 && !multiDias) { pedirVariosDias(data); return; }   // 2º dia: pergunta antes
    escolhidas.add(data);
    sincronizar();
  }

  function pedirVariosDias(data) {
    if (!periodo.value || !turma?.value) {   // sem período e turma não dá para saber o que está livre
      sincronizar();   // desfaz a marcação do dia clicado
      if (avisoMulti) { avisoMulti.hidden = false; avisoMulti.textContent = 'Para agendar em mais de um dia, escolha antes o período e a turma.'; }
      return;
    }
    diaPendente = data;
    const nomePeriodo = periodo.selectedOptions[0]?.textContent || '';
    const nomeLab = select.selectedOptions[0]?.dataset.nome || select.selectedOptions[0]?.textContent || '';
    if (textoMulti) textoMulti.textContent = 'Você quer agendar ' + nomePeriodo + ' para a turma ' + turma.value + ' no ' + nomeLab + ' em mais de um dia?';
    sincronizar();   // por enquanto só o 1º dia continua marcado
    if (dlgMulti?.showModal) dlgMulti.showModal();
  }

  document.getElementById('multidias-confirmar')?.addEventListener('click', () => {
    multiDias = true;
    if (diaPendente && !ocupanteDe(diaPendente)) escolhidas.add(diaPendente);
    diaPendente = null;
    dlgMulti?.close();
    sincronizar();
  });
  document.getElementById('multidias-cancelar')?.addEventListener('click', () => { diaPendente = null; dlgMulti?.close(); sincronizar(); });   // continua só o 1º dia
  dlgMulti?.addEventListener('cancel', () => { diaPendente = null; });   // Esc também conta como cancelar

  // lab, período, turma ou equipamento mudaram: tira dos dias extras os que deixaram de estar livres
  function revalidarDias() {
    if (!multiDias) { if (avisoMulti) avisoMulti.hidden = true; return; }
    const lista = [...escolhidas].sort();
    const removidos = lista.slice(1).filter((d) => ocupanteDe(d));   // o 1º dia fica (é o que a pessoa escolheu); a conferência final é do servidor
    removidos.forEach((d) => escolhidas.delete(d));
    if (avisoMulti) {
      avisoMulti.hidden = false;
      avisoMulti.textContent = removidos.length
        ? 'Desmarcamos ' + removidos.map(br).join(', ') + ': já estão ocupados nesse laboratório, horário ou turma.'
        : 'Vários dias liberados: só aparecem para escolha os dias livres nesse laboratório, horário e turma.';
    }
  }

  function desenharCalendario() {
    if (!calendario || calendario.hidden) return;
    const { ano, mes } = visivel;
    const [ha, hm] = config.hoje.split('-').map(Number);
    const [la, lm] = config.limite.split('-').map(Number);
    calendario.replaceChildren();

    const topo = document.createElement('div');
    topo.className = 'cal-topo';
    const ant = document.createElement('button');
    ant.type = 'button'; ant.textContent = '‹'; ant.setAttribute('aria-label', 'Mês anterior');
    ant.disabled = ano * 12 + mes <= ha * 12 + (hm - 1);
    ant.addEventListener('click', () => { visivel = mes === 0 ? { ano: ano - 1, mes: 11 } : { ano, mes: mes - 1 }; desenharCalendario(); });
    const prox = document.createElement('button');
    prox.type = 'button'; prox.textContent = '›'; prox.setAttribute('aria-label', 'Próximo mês');
    prox.disabled = ano * 12 + mes >= la * 12 + (lm - 1);
    prox.addEventListener('click', () => { visivel = mes === 11 ? { ano: ano + 1, mes: 0 } : { ano, mes: mes + 1 }; desenharCalendario(); });
    const titulo = document.createElement('strong');
    titulo.textContent = MESES[mes] + ' de ' + ano;
    topo.append(ant, titulo, prox);

    const grade = document.createElement('div');
    grade.className = 'cal-grade';
    SEMANA.forEach((s) => { const c = document.createElement('span'); c.className = 'cal-sem'; c.textContent = s; grade.appendChild(c); });
    const vazios = (new Date(ano, mes, 1).getDay() + 6) % 7;   // a semana começa na segunda
    for (let i = 0; i < vazios; i++) grade.appendChild(document.createElement('span'));
    for (let d = 1, total = new Date(ano, mes + 1, 0).getDate(); d <= total; d++) {
      const data = ymd(ano, mes, d);
      const dia = document.createElement('button');
      dia.type = 'button';
      dia.className = 'cal-dia';
      dia.textContent = d;
      const feriado = config.feriados[data];
      const dow = new Date(ano, mes, d).getDay();
      dia.disabled = !dataPermitida(data) || diaTravado(data);
      if (dataPermitida(data) && diaTravado(data)) { dia.classList.add('dia-ocupado'); dia.title = motivoOcupado(data); }
      if (feriado) { dia.classList.add('cal-feriado'); dia.title = 'Feriado: ' + feriado; }
      else if (dow === 0 || dow === 6) dia.title = 'Fim de semana: o laboratório não abre';
      if (data === config.hoje) dia.classList.add('cal-hoje');
      if (escolhidas.has(data)) { dia.classList.add('cal-sel'); dia.setAttribute('aria-pressed', 'true'); }
      dia.addEventListener('click', () => alternarDia(data, !escolhidas.has(data)));
      grade.appendChild(dia);
    }
    calendario.append(topo, grade);
  }

  function sincronizar() {
    marcarTurmasIndisponiveis();
    revalidarDias();
    chipsDia.forEach((c) => {
      c.dataset.fixo = c.dataset.fixo ?? (c.disabled ? '1' : '0');   // desabilitado desde o servidor (passado, fim de semana, feriado)
      c.checked = escolhidas.has(c.dataset.data);
      const travado = diaTravado(c.dataset.data);
      c.disabled = c.dataset.fixo === '1' || travado;
      c.parentElement.classList.toggle('dia-ocupado', travado && c.dataset.fixo !== '1');
      if (c.dataset.fixo !== '1') c.parentElement.title = travado ? motivoOcupado(c.dataset.data) : '';
    });
    campos.replaceChildren();
    const lista = [...escolhidas].sort();
    lista.forEach((d) => {
      const campo = document.createElement('input');
      campo.type = 'hidden'; campo.name = 'datas[]'; campo.value = d;
      campos.appendChild(campo);
    });
    resumo.textContent = lista.length
      ? 'Dias escolhidos (' + lista.length + '): ' + lista.map(br).join(', ')
      : 'Nenhum dia escolhido. Dá para agendar até ' + br(config.limite) + '/' + config.limite.slice(0, 4) + '.';
    desenharCalendario();
    atualizarBloqueios();
    atualizarSemTempo();
  }

  chipsDia.forEach((c) => c.addEventListener('change', () => alternarDia(c.dataset.data, c.checked)));
  botaoCal?.addEventListener('click', () => {
    calendario.hidden = !calendario.hidden;
    botaoCal.setAttribute('aria-expanded', String(!calendario.hidden));
    if (!calendario.hidden) {
      const [a, m] = (escolhidas.size ? [...escolhidas].sort()[0] : config.hoje).split('-').map(Number);
      visivel = { ano: a, mes: m - 1 };
      desenharCalendario();
    }
  });

  /* turmas */
  let turmasMemoria = null;   // [{grupo, valor, texto, periodo}] lido uma vez das <option> do servidor
  function lerTurmas() {
    if (turmasMemoria || !turma) return;
    turmasMemoria = [];
    turma.querySelectorAll('optgroup').forEach((g) => g.querySelectorAll('option').forEach((o) => {
      turmasMemoria.push({ grupo: g.label, valor: o.value, texto: o.dataset.curto || o.textContent, periodo: (o.dataset.periodo || '').toLowerCase() });
    }));
  }
  function atualizarTurmas() {
    if (!turma || !periodo) return;
    lerTurmas();
    const anterior = turma.value;
    turma.innerHTML = '';
    const vazio = document.createElement('option');
    vazio.value = '';
    if (!periodo.value) {
      vazio.textContent = 'Escolha o período primeiro';
      turma.appendChild(vazio);
      turma.disabled = true;
      return;
    }
    vazio.textContent = 'Selecione a turma…';
    turma.appendChild(vazio);
    turma.disabled = false;
    let grupoAtual = null;
    let elGrupo = null;
    turmasMemoria.filter((t) => t.periodo === periodo.value).forEach((t) => {
      if (t.grupo !== grupoAtual) {
        elGrupo = document.createElement('optgroup');
        elGrupo.label = t.grupo;
        turma.appendChild(elGrupo);
        grupoAtual = t.grupo;
      }
      const o = document.createElement('option');
      o.value = t.valor;
      o.textContent = t.texto;
      elGrupo.appendChild(o);
    });
    if ([...turma.options].some((o) => o.value === anterior)) turma.value = anterior;   // mantém a turma se ela é do novo período
    marcarTurmasIndisponiveis();
  }

  /* turmas que já têm agendamento nesse período (em qualquer laboratório) nos dias escolhidos ficam indisponíveis, dizendo onde estão */
  const avisoTurma = document.getElementById('turma-aviso');
  function nomeDoLab(slug) {
    const o = [...select.options].find((x) => x.value === slug);
    return o ? (o.dataset.nome || o.textContent) : slug;
  }
  function marcarTurmasIndisponiveis() {
    if (!turma || !periodo?.value) { if (avisoTurma) avisoTurma.hidden = true; return; }
    const dias = [...escolhidas].sort();
    let perdeuSelecao = null;
    turma.querySelectorAll('option').forEach((o) => {
      if (!o.value) return;
      o.dataset.base = o.dataset.base || o.textContent;
      const ocupacoes = dias.length
        ? (config.ocupadas || []).filter((x) => x.t === o.value && x.p === periodo.value && escolhidas.has(x.d)).sort((a, b) => a.d.localeCompare(b.d))
        : [];
      if (!ocupacoes.length) { o.disabled = false; o.textContent = o.dataset.base; return; }
      const primeira = ocupacoes[0];
      o.disabled = true;
      o.textContent = o.dataset.base + ' — indisponível: já está no ' + nomeDoLab(primeira.l) + ' em ' + br(primeira.d)
        + (ocupacoes.length > 1 ? ' (+' + (ocupacoes.length - 1) + ' dia' + (ocupacoes.length > 2 ? 's' : '') + ')' : '');
      if (turma.value === o.value) perdeuSelecao = o.value;
    });
    if (perdeuSelecao) turma.value = '';
    if (avisoTurma) {
      avisoTurma.hidden = !perdeuSelecao;
      avisoTurma.textContent = perdeuSelecao ? 'A turma ' + perdeuSelecao + ' já tem agendamento nos dias escolhidos nesse horário. Escolha outra turma ou outros dias.' : '';
    }
  }

  /* 32+: a mesma tela vira um pedido ao técnico (quantidade já escolhida + justificativa) */
  const faixas      = document.getElementById('faixas-alunos');
  const ajudaFaixas = document.getElementById('faixas-ajuda');
  const bloco32     = document.getElementById('bloco-mais32');
  const alunos32    = document.getElementById('alunos-mais32');
  const texto32     = document.getElementById('mais32-justificativa');
  const contador32  = document.getElementById('mais32-contador');
  const acaoCampo   = document.getElementById('acao-agendamento');
  const titulo      = document.getElementById('dlg-agendamento-titulo');
  const subtitulo   = document.getElementById('dlg-agendamento-subtitulo');
  const enviar      = document.getElementById('agendamento-enviar');
  const ehTecnico = enviar?.dataset.tecnico === '1';   // técnico: 32+ não precisa de aceite
  const TEXTO_NORMAL = {
    titulo: titulo ? titulo.textContent : 'Novo agendamento',
    subtitulo: subtitulo ? subtitulo.textContent : '',
    enviar: enviar ? enviar.textContent : 'Reservar',
  };

  function contar32() {
    if (!texto32 || !contador32) return;
    const n = texto32.value.length;
    contador32.textContent = n + '/' + texto32.maxLength + (n < texto32.minLength ? ' (mínimo ' + texto32.minLength + ')' : '');
    contador32.classList.toggle('curto', n > 0 && n < texto32.minLength);
  }

  /* 32+ precisa de 1 h para preparar a sala: com menos que isso o servidor recusa; aqui já avisa e oferece o suporte */
  const semTempo      = document.getElementById('mais32-sem-tempo');
  const carregadoEm   = Date.now();
  const comoUTC = (s) => { const [d, h] = s.split(' '); const [a, m, di] = d.split('-').map(Number); const [hh, mm] = h.split(':').map(Number); return Date.UTC(a, m - 1, di, hh, mm); };
  function faltaPouco() {   // algum dia escolhido começa em menos de 1 h (relógio do servidor)
    if (!modal.classList.contains('modo-mais32') || !periodo.value || !config.agora || !config.inicios?.[periodo.value]) return false;
    const agora = comoUTC(config.agora) + (Date.now() - carregadoEm);
    return [...escolhidas].some((d) => comoUTC(d + ' ' + config.inicios[periodo.value]) - agora < 3600000);
  }
  function atualizarSemTempo() {
    const sem = faltaPouco();
    if (semTempo) semTempo.hidden = !sem;
    if (enviar) enviar.disabled = sem;
  }
  document.getElementById('mais32-pedir-suporte')?.addEventListener('click', () => {
    const contexto = [turma?.value, select.selectedOptions[0]?.dataset.nome, periodo.selectedOptions[0]?.textContent, [...escolhidas].sort().map(br).join(', ')].filter(Boolean).join(' · ');
    modal.close();
    document.dispatchEvent(new CustomEvent('suporte:mais32', { detail: { contexto: 'Pedido recusado por falta de tempo (menos de 1 h): ' + contexto } }));
  });

  function modoMais32(ligado) {
    if (!bloco32 || !faixas) return;
    modal.classList.toggle('modo-mais32', ligado);
    faixas.hidden = ligado;
    if (ajudaFaixas) ajudaFaixas.hidden = ligado;
    bloco32.hidden = !ligado;
    faixas.querySelectorAll('input[type="radio"]').forEach((r) => {   // faixas normais saem do envio enquanto o 32+ está ligado
      r.disabled = ligado;
      r.required = !ligado;
      if (ligado) r.checked = false;
    });
    if (alunos32) alunos32.disabled = !ligado;
    if (texto32) { texto32.disabled = !ligado; texto32.required = ligado; if (!ligado) texto32.value = ''; }
    if (acaoCampo) acaoCampo.value = ligado ? 'novo_mais32' : 'novo';
    if (titulo) titulo.textContent = ligado ? (ehTecnico ? 'Agendar para 32+ alunos' : 'Solicitar agendamento para 32+ alunos') : TEXTO_NORMAL.titulo;
    if (subtitulo) subtitulo.textContent = ligado
      ? 'Escolha o laboratório, o período, a turma, os dias e os equipamentos como num agendamento normal e explique o motivo. ' + (ehTecnico ? 'O agendamento fica Pendente até você confirmar o uso.' : 'Um técnico vai analisar o pedido.')
      : TEXTO_NORMAL.subtitulo;
    if (enviar) enviar.textContent = ligado ? (ehTecnico ? 'Agendar' : 'Enviar solicitação') : TEXTO_NORMAL.enviar;
    contar32();
    atualizarSemTempo();
  }

  document.getElementById('alunos-suporte')?.addEventListener('click', () => {
    modoMais32(true);
    texto32?.scrollIntoView({ block: 'center', behavior: 'smooth' });
  });
  document.getElementById('mais32-voltar')?.addEventListener('click', () => modoMais32(false));
  texto32?.addEventListener('input', contar32);
  modal.addEventListener('close', () => { modoMais32(false); multiDias = false; diaPendente = null; });   // sempre reabre no agendamento normal, perguntando de novo sobre vários dias

  periodo?.addEventListener('change', () => { atualizarTurmas(); atualizarBloqueios(); sincronizar(); });
  turma?.addEventListener('change', sincronizar);
  select.addEventListener('change', () => { atualizarEquipamentos(); sincronizar(); });   // trocou o laboratório: mostra só os equipamentos dele e reconfere os dias
  modal.querySelectorAll('input[name="equipamentos[]"]').forEach((i) => i.addEventListener('change', sincronizar));
  document.addEventListener('click', (e) => {
    const botao = e.target.closest('[data-abrir="dlg-agendamento"], [data-preencher]');
    if (!botao) return;
    setTimeout(() => {
      multiDias = false;
      if (botao.dataset.data && dataPermitida(botao.dataset.data)) { escolhidas.clear(); escolhidas.add(botao.dataset.data); }   // "+ Disponível" já marca o dia
      atualizarTurmas();
      sincronizar();
    }, 0);
  });
  atualizarTurmas();
  sincronizar();
})();
