/* home.js - régua de horário da tela inicial e atualização dos indicadores. */

/* períodos */
const PERIODOS_MIN = {
  m: { inicio: 465,  fim: 660 },  // 07:45 - 11:00
  t: { inicio: 825,  fim: 1020 }, // 13:45 - 17:00
  n: { inicio: 1185, fim: 1320 }  // 19:45 - 22:00
};

const TOLERANCIA_MIN = 15; // 15 minutos de tolerância sem check-in

/* régua de horário */
document.addEventListener('DOMContentLoaded', () => {
  const slider = document.getElementById('sl');
  const clock = document.getElementById('clock');
  const trilhos = document.querySelectorAll('.linha-tempo__trilho');

  if (!slider || !clock) return;
  const fechado = document.getElementById('simbar')?.dataset.fechado || '';   // 'feriado' ou 'fim de semana': nenhum lab abre

  const m2t = (m) => {
    const h = String(Math.floor(m / 60)).padStart(2, '0');
    const min = String(m % 60).padStart(2, '0');
    return `${h}:${min}`;
  };

  // função st(b) fiel ao protótipo
  function recalcularEstado(minutosAtuais) {
    let liberaveisCount = 0;
    const labsOcupados = new Set();
    const reservaDoLab = {};   // slug -> id do modelo de detalhes da reserva que ocupa o lab

    // atualiza a régua visual da linha "agora"
    const pct = Math.max(0, Math.min(100, ((minutosAtuais - parseInt(slider.min, 10)) / (parseInt(slider.max, 10) - parseInt(slider.min, 10))) * 100));
    trilhos.forEach(trilho => trilho.style.setProperty('--agora', `${pct.toFixed(2)}%`));

    // itera sobre todas as reservas renderizadas na página
    document.querySelectorAll('.reserva').forEach(el => {
      const periodoChave = el.dataset.periodoChave;
      if (!periodoChave || !PERIODOS_MIN[periodoChave]) return;

      const p = PERIODOS_MIN[periodoChave];
      const labSlug = el.closest('.linha-tempo__trilho')?.dataset.lab;
      const ciFeito = parseInt(el.dataset.checkinFeito, 10) === 1;

      const iniciado = minutosAtuais >= p.inicio;
      const encerrado = minutosAtuais >= p.fim;
      const passouTolerancia = minutosAtuais > (p.inicio + TOLERANCIA_MIN);

      // limpa classes anteriores
      el.classList.remove('s-use', 's-wait', 's-ghost', 's-done', 's-soon');

      if (encerrado) {
        el.classList.add('s-done');
      } else if (!iniciado) {
        el.classList.add('s-soon');
      } else {
        // horário em andamento
        if (ciFeito) {
          el.classList.add('s-use');
          if (labSlug) { labsOcupados.add(labSlug); reservaDoLab[labSlug] = el.dataset.detalhe; }   // check-in feito tem prioridade
        } else if (passouTolerancia) {
          // passou de 15 min sem check-in => vira s-ghost (listrado amarelado)
          el.classList.add('s-ghost');
          liberaveisCount++;
        } else {
          // na janela de tolerância de 15 min => vira s-wait
          el.classList.add('s-wait');
          if (labSlug) { labsOcupados.add(labSlug); if (!reservaDoLab[labSlug]) reservaDoLab[labSlug] = el.dataset.detalhe; }
        }
      }
    });

    // atualiza os status nos nomes dos laboratórios ("Em uso agora" vs "Livre agora")
    document.querySelectorAll('.linha-tempo__lab').forEach(labEl => {
      const trilho = labEl.nextElementSibling;
      const slug = trilho?.dataset.lab;
      const small = labEl.querySelector('small');
      if (small && slug) {
        small.textContent = fechado ? `Indisponível (${fechado})` : (labsOcupados.has(slug) ? 'Em uso agora' : 'Livre agora');
      }
      // laboratório "Em uso" abre os detalhes da reserva (todos os perfis; a faixa de alunos e o check-in seguem as regras de cada perfil)
      if (slug && labEl.dataset.clicavel === '1') {
        const tpl = reservaDoLab[slug];
        if (labsOcupados.has(slug) && tpl) {
          labEl.dataset.detalhe = tpl;
          labEl.classList.add('lab-em-uso');
          labEl.setAttribute('role', 'button');
          labEl.tabIndex = 0;
          labEl.setAttribute('aria-label', `${labEl.querySelector('strong')?.textContent.trim()}: em uso agora. Ver detalhes da reserva`);
        } else {
          delete labEl.dataset.detalhe;
          labEl.classList.remove('lab-em-uso');
          labEl.removeAttribute('role');
          labEl.removeAttribute('tabindex');
          labEl.removeAttribute('aria-label');
        }
      }
    });

    // atualiza os contadores superiores das caixas de estatísticas
    const cntEmUso = document.getElementById('cnt-emuso');
    const cntLiberaveis = document.getElementById('cnt-liberaveis');

    if (cntEmUso) cntEmUso.textContent = `${labsOcupados.size}/${cntEmUso.dataset.total || document.querySelectorAll('.linha-tempo__trilho').length}`;
    if (cntLiberaveis) cntLiberaveis.textContent = liberaveisCount;
  }

  /* hora do sistema */
  const barra = document.getElementById('simbar');
  const chipEstado = document.getElementById('sim-estado');
  const btnAgora = document.getElementById('sim-agora');
  const MIN_REGUA = parseInt(slider.min, 10);
  const MAX_REGUA = parseInt(slider.max, 10);
  const baseSeg = (parseInt(barra?.dataset.real, 10) || 0) * 60 + (parseInt(barra?.dataset.seg, 10) || 0);
  const t0 = performance.now();
  let simulando = barra?.dataset.simulando === '1';

  const horaReal = () => Math.floor((baseSeg + (performance.now() - t0) / 1000) / 60) % 1440;
  const naRegua = (m) => Math.max(MIN_REGUA, Math.min(MAX_REGUA, m));

  function mostrar(min) {
    clock.textContent = m2t(min);
    slider.value = naRegua(min);
    recalcularEstado(min);
  }

  function marcarModo() {
    if (chipEstado) chipEstado.textContent = simulando ? 'simulando' : 'ao vivo';
    if (btnAgora) btnAgora.hidden = !simulando;
  }

  function gravarURL(min) {
    const url = new URL(window.location.href);
    if (min === null) url.searchParams.delete('minutos');
    else url.searchParams.set('minutos', min);
    window.history.replaceState({}, '', url.toString());
  }

  // arrastar a régua simula outro horário
  let timerURL = null;
  slider.addEventListener('input', (e) => {
    const val = parseInt(e.target.value, 10);
    simulando = true;
    marcarModo();
    mostrar(val);

    clearTimeout(timerURL);
    timerURL = setTimeout(() => gravarURL(val), 400);
  });

  // voltar para o horário do sistema
  btnAgora?.addEventListener('click', () => {
    clearTimeout(timerURL);
    simulando = false;
    marcarModo();
    mostrar(horaReal());
    gravarURL(null);
  });

  // ao vivo: acompanha a hora do sistema enquanto não estiver simulando
  setInterval(() => { if (!simulando) mostrar(horaReal()); }, 15000);

  marcarModo();
  mostrar(parseInt(barra?.dataset.agora, 10) || naRegua(parseInt(slider.value, 10)));
});

/* modais */
document.addEventListener('click', (e) => {
  const alvo = e.target.closest('[data-detalhe]');
  if (!alvo) return;

  const modelo = document.getElementById(alvo.dataset.detalhe);
  const dlg    = document.getElementById('dlg-reserva');
  const corpo  = document.getElementById('dlg-reserva-corpo');
  if (!modelo || !dlg || !corpo) return;

  corpo.replaceChildren(modelo.content.cloneNode(true));
  if (!dlg.open) dlg.showModal();
});

/* foto do responsável: clique para ampliar */
document.addEventListener('click', (e) => {
  const botao = e.target.closest('[data-ampliar-foto]');
  const dlg   = document.getElementById('dlg-foto-resp');
  if (!botao || !dlg) return;

  const caixa   = document.getElementById('foto-resp-grande');
  const nome    = (botao.dataset.nome || '').trim();
  const inicial = botao.textContent.trim() || nome.replace(/^profa?\.?\s+/i, '').charAt(0).toUpperCase();
  const miniatura = botao.querySelector('img');

  caixa.textContent = '';
  if (miniatura) {
    const img = document.createElement('img');
    img.alt = '';   // alt vazio: se a foto falhar, não aparece texto dentro do círculo
    img.addEventListener('error', () => { caixa.textContent = inicial; }, { once: true });
    img.src = miniatura.src;   // já leva o código da aba (?t=…), senão foto.php responde 403
    caixa.appendChild(img);
  } else {
    caixa.textContent = inicial;
  }
  document.getElementById('foto-resp-nome').textContent = nome;
  dlg.showModal();
});

/* teclado: Enter/Espaço abrem o laboratório "Em uso" */
document.addEventListener('keydown', (e) => {
  if (e.key !== 'Enter' && e.key !== ' ') return;
  const alvo = e.target.closest?.('.linha-tempo__lab.lab-em-uso');
  if (!alvo) return;
  e.preventDefault();
  alvo.click();
});
