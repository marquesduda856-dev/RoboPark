/* bloqueios.js - formulário "Novo bloqueio": ao escolher "Todos os laboratórios", já preenche o motivo (férias / recesso). */

(() => {
  const form   = document.querySelector('.form-bloqueio');
  const select = form?.querySelector('select[name="laboratorio"]');
  const motivo = form?.querySelector('input[name="motivo"]');
  const botao  = form?.querySelector('button[type="submit"]');
  if (!select || !motivo || !botao) return;

  const TODOS = '__todos__';
  const MOTIVO_TODOS = 'Férias / recesso';
  const TEXTO_BOTAO = botao.textContent.trim();
  let preenchidoAqui = false;   // o motivo foi posto por este script (e não digitado): pode ser trocado/limpo sem perder texto da pessoa

  select.addEventListener('change', () => {
    if (select.value === TODOS) {
      if (motivo.value.trim() === '') { motivo.value = MOTIVO_TODOS; preenchidoAqui = true; }
      botao.textContent = 'Bloquear todos os laboratórios';
    } else {
      if (preenchidoAqui && motivo.value === MOTIVO_TODOS) motivo.value = '';
      preenchidoAqui = false;
      botao.textContent = TEXTO_BOTAO;
    }
  });
  motivo.addEventListener('input', () => { preenchidoAqui = false; });   // a pessoa mexeu no texto: ele passa a ser dela
})();
