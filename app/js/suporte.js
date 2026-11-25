/* suporte.js - formulários da Ajuda: dica por assunto e contador de caracteres. */

(function () {
  const select = document.querySelector('#dlg-suporte select[name="assunto"]');
  const dica = document.getElementById('suporte-dica');
  const texto = document.getElementById('suporte-descricao');
  const contador = document.getElementById('suporte-contador');
  if (!select || !texto) return;

  function mostrarDica() {
    const opcao = select.options[select.selectedIndex];
    if (dica && opcao) dica.textContent = opcao.dataset.dica || '';
  }
  function contar() {
    const n = texto.value.length;
    contador.textContent = n + '/' + texto.maxLength + (n < texto.minLength ? ' (mínimo ' + texto.minLength + ')' : '');
    contador.classList.toggle('curto', n > 0 && n < texto.minLength);
  }
  /* "Mais de 32 alunos": pede a quantidade e exige a explicação */
  const MAIS = 'Mais de 32 alunos';
  const bloco = document.getElementById('suporte-alunos');
  const qtd = document.getElementById('suporte-qtd');
  const contexto = document.getElementById('suporte-contexto');
  const rotulo = document.getElementById('suporte-rotulo');
  const placeholderOriginal = texto.placeholder;
  function ajustarAssunto() {
    const mais = select.value === MAIS;
    if (bloco) bloco.hidden = !mais;
    if (qtd) { qtd.disabled = !mais; qtd.required = mais; if (!mais) qtd.value = ''; }
    if (contexto) { contexto.disabled = !mais; if (!mais) contexto.value = ''; }
    texto.minLength = mais ? 8 : 10;
    texto.maxLength = mais ? 300 : 500;
    texto.placeholder = mais ? 'Motivo em poucas palavras (ex.: apresentação de TCC, aula conjunta, prova).' : placeholderOriginal;
    if (rotulo) rotulo.textContent = mais ? 'Por que você precisa de mais de 32 alunos?' : 'Descrição';
    contar();
  }

  select.addEventListener('change', () => { mostrarDica(); ajustarAssunto(); });
  texto.addEventListener('input', contar);

  // vindo do atalho de suporte: já abre com o assunto e o contexto preenchidos
  document.addEventListener('suporte:mais32', (e) => {
    const opcao = [...select.options].find((o) => o.value === MAIS);
    const dlg = document.getElementById('dlg-suporte');
    if (!opcao || !dlg) return;
    select.value = MAIS;
    mostrarDica();
    ajustarAssunto();
    if (contexto) contexto.value = (e.detail && e.detail.contexto) || '';
    if (!dlg.open) dlg.showModal();
    setTimeout(() => qtd && qtd.focus(), 0);
  });

  mostrarDica();
  ajustarAssunto();
})();

(function () {
  const texto = document.getElementById('professor-mensagem');
  const contador = document.getElementById('professor-contador');
  if (!texto || !contador) return;
  function contar() {
    const n = texto.value.length;
    contador.textContent = n + '/' + texto.maxLength + (n < texto.minLength ? ' (mínimo ' + texto.minLength + ')' : '');
    contador.classList.toggle('curto', n > 0 && n < texto.minLength);
  }
  texto.addEventListener('input', contar);
  contar();
})();
