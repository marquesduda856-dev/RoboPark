/* gerenciar_agendamentos.js - página de agendamentos do técnico. */

const CHECKOUT_AVISO_MIN = 10;   // mesmo valor de CHECKOUT_AVISO_MIN em agenda_dados.php

document.addEventListener('DOMContentLoaded', () => {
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

    /* confirmações */
    document.querySelectorAll('form[data-cancelar]').forEach((form) => {
        form.addEventListener('submit', (e) => {
            const quer = confirm(
                'Cancelar o agendamento de ' + form.dataset.resumo + '?\n\n' +
                'Quem agendou e a turma serão avisados e o horário volta para a Agenda.'
            );
            if (!quer) e.preventDefault();
        });
    });

    document.querySelectorAll('form[data-checkout]').forEach((form) => {
        form.addEventListener('submit', (e) => {
            const restanteMs = Number(form.dataset.fimTs) * 1000 - Date.now();
            if (restanteMs < CHECKOUT_AVISO_MIN * 60 * 1000) return;
            const min = Math.ceil(restanteMs / 60000);
            const tempo = min >= 60
                ? Math.floor(min / 60) + ' h' + (min % 60 ? ' ' + (min % 60) + ' min' : '')
                : min + ' min';
            const quer = confirm(
                'Ainda faltam ' + tempo + ' para o fim do horário (' + form.dataset.fimHora + ').\n\n' +
                'Deseja mesmo fazer o check-out agora?'
            );
            if (!quer) e.preventDefault();
        });
    });

    /* modais */
    const horarios = JSON.parse(document.getElementById('horarios-json')?.textContent || '{}');

    const dlgHorario = document.getElementById('dlg-mudar-horario');
    document.querySelectorAll('[data-mudar-horario]').forEach((botao) => {
        botao.addEventListener('click', () => {
            const id = botao.dataset.mudarHorario;
            const lista = horarios[id] || [];
            const select = dlgHorario.querySelector('[data-opcoes-horario]');
            select.innerHTML = '';
            lista.forEach((h) => select.add(new Option(h.t, h.v)));
            dlgHorario.querySelector('[data-campo-id]').value = id;
            dlgHorario.querySelector('[data-resumo]').textContent = botao.dataset.resumo;
            dlgHorario.querySelector('[data-sem-horario]').hidden = lista.length > 0;
            dlgHorario.querySelector('[data-salvar]').disabled = lista.length === 0;
            select.hidden = lista.length === 0;
            dlgHorario.showModal();
        });
    });

    const dlgTurma = document.getElementById('dlg-mudar-turma');
    document.querySelectorAll('[data-mudar-turma]').forEach((botao) => {
        botao.addEventListener('click', () => {
            const select = dlgTurma.querySelector('[data-turmas]');
            const periodo = botao.dataset.periodo;   // m, T ou N
            select.value = '';
            select.querySelectorAll('option[data-periodo]').forEach((op) => {
                const serve = op.dataset.periodo === periodo && op.value !== botao.dataset.turma;
                op.hidden = !serve;
                op.disabled = !serve;
            });
            select.querySelectorAll('optgroup').forEach((g) => {
                g.hidden = !g.querySelector('option:not([disabled])');
            });
            dlgTurma.querySelector('[data-campo-id]').value = botao.dataset.mudarTurma;
            dlgTurma.querySelector('[data-resumo]').textContent = botao.dataset.resumo + ' · turma atual: ' + botao.dataset.turma;
            dlgTurma.showModal();
        });
    });
});
