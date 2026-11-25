/* plantao.js - plantão do técnico (iniciar e finalizar). */

(function () {
  const form = document.querySelector('form[data-plantao="sair"]');
  if (!form) return;   // plantão não está aberto: nada a fazer

  let saindoPeloBotao = false;
  form.addEventListener('submit', (e) => {
    if (!confirm('Finalizar o seu plantão agora?\n\nO Diário registra a saída e a duração.')) {
      e.preventDefault();
      return;
    }
    saindoPeloBotao = true;   // o próprio servidor já encerra: não precisa do aviso de aba fechada
  });

  const csrf = form.querySelector('input[name="csrf"]')?.value;
  if (!csrf || !navigator.sendBeacon) return;

  const avisar = (acao) => {
    const dados = new FormData();
    dados.append('csrf', csrf);
    dados.append('acao', acao);
    navigator.sendBeacon('plantao.php', dados);
  };

  /* registro das abas abertas (localStorage) */
  const CHAVE = 'labschedule_plantao_abas';
  const VIVA_MS = 90000;   // aba sem renovar por 90 s (travou, navegador caiu) deixa de contar
  const MEU_ID = Math.random().toString(36).slice(2);
  const lerAbas = () => { try { return JSON.parse(localStorage.getItem(CHAVE) || '{}'); } catch (e) { return {}; } };
  const gravarAbas = (abas) => { try { localStorage.setItem(CHAVE, JSON.stringify(abas)); } catch (e) { /* sem localStorage */ } };
  const abasVivas = () => {
    const agora = Date.now();
    const vivas = {};
    Object.entries(lerAbas()).forEach(([id, quando]) => { if (agora - quando < VIVA_MS) vivas[id] = quando; });
    return vivas;
  };
  const renovar = () => { const vivas = abasVivas(); vivas[MEU_ID] = Date.now(); gravarAbas(vivas); };

  renovar();
  avisar('voltei');   // esta página abriu: cancela um "fechando" enviado pela página anterior ou por outra aba
  setInterval(() => { renovar(); avisar('voltei'); }, 20000);   // enquanto houver aba aberta, nenhum "fechando" pendente vale
  window.addEventListener('pageshow', (e) => { if (e.persisted) { renovar(); avisar('voltei'); } });   // aba restaurada do histórico

  window.addEventListener('pagehide', () => {
    const vivas = abasVivas();
    delete vivas[MEU_ID];
    gravarAbas(vivas);
    if (saindoPeloBotao) return;
    if (Object.keys(vivas).length === 0) avisar('fechando');   // era a última aba do site aberta
  });
})();
