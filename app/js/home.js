const PERIODOS_MIN = {
  m: { inicio: 480,  fim: 720 },
  t: { inicio: 780,  fim: 1080 },
  n: { inicio: 1140, fim: 1320 }
};

const TOLERANCIA_MIN = 15;

document.addEventListener('DOMContentLoaded', () => {
  const slider = document.getElementById('sl');
  const clock = document.getElementById('clock');
  const trilhos = document.querySelectorAll('.linha-tempo__trilho');

  if (!slider || !clock) return;

  const m2t = (m) => {
    const h = String(Math.floor(m / 60)).padStart(2, '0');
    const min = String(m % 60).padStart(2, '0');
    return `${h}:${min}`;
  };

  function recalcularEstado(minutosAtuais) {
    let liberaveisCount = 0;
    const labsOcupados = new Set();

    const pct = Math.max(0, Math.min(100, ((minutosAtuais - 480) / (1320 - 480)) * 100));
    trilhos.forEach(trilho => trilho.style.setProperty('--agora', `${pct.toFixed(2)}%`));

    document.querySelectorAll('.reserva').forEach(el => {
      const periodoChave = el.dataset.periodoChave;
      if (!periodoChave || !PERIODOS_MIN[periodoChave]) return;

      const p = PERIODOS_MIN[periodoChave];
      const labSlug = el.closest('.linha-tempo__trilho')?.dataset.lab;
      const ciFeito = parseInt(el.dataset.checkinFeito, 10) === 1;

      const iniciado = minutosAtuais >= p.inicio;
      const encerrado = minutosAtuais >= p.fim;
      const passouTolerancia = minutosAtuais > (p.inicio + TOLERANCIA_MIN);

      el.classList.remove('s-use', 's-wait', 's-ghost', 's-done', 's-soon');

      if (encerrado) {
        el.classList.add('s-done');
      } else if (!iniciado) {
        el.classList.add('s-soon');
      } else {
        if (ciFeito) {
          el.classList.add('s-use');
          if (labSlug) labsOcupados.add(labSlug);
        } else if (passouTolerancia) {
          el.classList.add('s-ghost');
          liberaveisCount++;
        } else {
          el.classList.add('s-wait');
          if (labSlug) labsOcupados.add(labSlug);
        }
      }
    });

    document.querySelectorAll('.linha-tempo__lab').forEach(labEl => {
      const trilho = labEl.nextElementSibling;
      const slug = trilho?.dataset.lab;
      const small = labEl.querySelector('small');
      if (small && slug) {
        small.textContent = labsOcupados.has(slug) ? 'Em uso agora' : 'Livre agora';
      }
    });

    const cntEmUso = document.getElementById('cnt-emuso');
    const cntLiberaveis = document.getElementById('cnt-liberaveis');

    if (cntEmUso) cntEmUso.textContent = `${labsOcupados.size}/4`;
    if (cntLiberaveis) cntLiberaveis.textContent = liberaveisCount;
  }

  let timerURL = null;
  slider.addEventListener('input', (e) => {
    const val = parseInt(e.target.value, 10);
    clock.textContent = m2t(val);

    recalcularEstado(val);

    clearTimeout(timerURL);
    timerURL = setTimeout(() => {
      const url = new URL(window.location.href);
      url.searchParams.set('minutos', val);
      window.history.replaceState({}, '', url.toString());
    }, 400);
  });

  recalcularEstado(parseInt(slider.value, 10));
});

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