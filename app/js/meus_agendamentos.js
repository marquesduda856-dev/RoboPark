/* meus_agendamentos.js - página Meus agendamentos. */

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

    /* confirmação do cancelamento */
    document.querySelectorAll('form[data-cancelar]').forEach((form) => {
        form.addEventListener('submit', (e) => {
            const quer = confirm(
                'Cancelar o agendamento de ' + form.dataset.resumo + '?\n\n' +
                'O horário volta a ficar disponível na Agenda.'
            );
            if (!quer) e.preventDefault();
        });
    });

    /* confirmação do check-out */
    document.querySelectorAll('form[data-checkout]').forEach((form) => {
        form.addEventListener('submit', (e) => {
            const restanteMs = Number(form.dataset.fimTs) * 1000 - Date.now();
            if (restanteMs < CHECKOUT_AVISO_MIN * 60 * 1000) return;   // perto do fim: sem confirmação

            const min = Math.ceil(restanteMs / 60000);
            const tempo = min >= 60
                ? Math.floor(min / 60) + ' h' + (min % 60 ? ' ' + (min % 60) + ' min' : '')
                : min + ' min';
            const quer = confirm(
                'Você ainda tem até as ' + form.dataset.fimHora + ' para sair (faltam ' + tempo + ').\n\n' +
                'Deseja mesmo fazer o check-out agora?'
            );
            if (!quer) e.preventDefault();
        });
    });
});
