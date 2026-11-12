const busca = document.getElementById('ajuda-busca');
const topicos = document.querySelectorAll('#ajuda-lista .topico');
const vazio = document.getElementById('ajuda-vazio');


if (busca) {
  const norm = (t) => t.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');


  busca.addEventListener('input', () => {
    const q = norm(busca.value.trim());
    let achou = 0;
    topicos.forEach((t) => {
      const ok = !q || norm(t.textContent).includes(q);
      t.hidden = !ok;
      if (ok) achou++;
    });
    vazio.hidden = achou > 0;
  });
}