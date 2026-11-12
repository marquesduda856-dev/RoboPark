<?php
$topicos = [
    [
        'titulo'=> 'Como agendar um horário nos laboratórios',
        'passos'=> [
            'Entre com a sua conta (visitantes só consultam a agenda).',
            'Clique em “+ Novo agendamento”, disponível em Início, Agenda e Equip.',
            'Informe a turma e escolha o laboratório (Eletrônica, Automação, Redes ou Informática 2) e o período: Manhã 08:00–12:00, Tarde 13:00–18:00 ou Noite 19:00–22:00.',
            'Marque os dias da semana e, se precisar, os equipamentos.',
            'Clique em “Reservar”. O sistema confere conflitos na hora.',
        ],
    ],
    [
        'titulo'=> 'Como cancelar ou reagendar um horário',
        'passos'=> [
            'Professores e técnicos cancelam pela Agenda: clique na reserva e escolha “Cancelar agendamento”.',
            'Alunos que precisarem cancelar devem pedir ao professor responsável ou chamar o técnico.',
            'Para reagendar, cancele a reserva e faça um novo agendamento no dia ou período desejado.',
            'Todo cancelamento fica registrado no Diário público.',
        ],
    ],
    [
        'titulo'=> 'Check-in e tolerância de 15 minutos',
        'passos'=> [
            'Ao chegar no laboratório, abra “Meus agendamentos” e clique em “Fazer check-in” na reserva da sua turma. Ele fica disponível a partir de 10 minutos antes do início.',
            'Depois de 15 minutos sem check-in, a reserva fica “Liberável”.',
            'Se a turma anterior ainda estiver no laboratório, o check-in só libera depois do check-out dela.',
            'Ao sair, faça o check-out em “Meus agendamentos”. Ele só existe depois do check-in e, se ainda faltarem 10 minutos ou mais para o fim do horário, pedimos uma confirmação.',
            'O laboratório aparece como “Em uso” em Labs a partir do check-in e volta para “Livre” no check-out.',
            'Professores e técnicos podem liberar o período, e quem tiver conta pode pegar a vaga. A turma original é avisada.',
        ],
    ],
    [
        'titulo'=> 'Conflitos de horário ou de equipamento',
        'passos'=> [
            'Quando duas reservas disputam o mesmo laboratório ou equipamento no mesmo período, aparece uma divergência no sino 🔔.',
            'O critério é claro: quem reservou primeiro mantém o período.',
            'Professores e técnicos podem mover a outra turma para outro período, levar para outro laboratório livre ou trocar por um equipamento reserva.',
            'Se preferir, use “Chamar o técnico”. A resposta vem em até 30 minutos.',
        ],
    ],
    [
        'titulo'=> 'Consultar equipamentos e softwares disponíveis',
        'passos'=> [
            'Em Equip., veja o status de cada equipamento: Disponível, Em uso ou Manutenção.',
            'Em Labs, veja a capacidade e os equipamentos de cada laboratório.',
            'Equipamentos em manutenção não podem ser reservados. Só o técnico marca e desmarca a manutenção.',
            'Para saber quais programas estão instalados nos computadores, fale com o monitor do laboratório.',
        ],
    ],
    [
        'titulo'=> 'Diário público',
        'passos'=> [
            'Tudo o que acontece (check-ins, avisos, cancelamentos, liberações) fica registrado com horário e quem fez.',
            'Abra o Diário no menu lateral para consultar. É a transparência pros dois lados.',
        ],
    ],
    [
        'titulo'=> 'Tipos de acesso: visitante, aluno, professor e técnico',
        'passos'=> [
            'Visitante: só consulta a agenda, e os nomes aparecem abreviados. Não vê Equipamentos nem Meus agendamentos.',
            'Aluno: cria a conta com e-mail institucional, matrícula e turma, e consulta a agenda e os laboratórios. Não agenda nem vê Equipamentos e Meus agendamentos; para reservar, fale com o professor da turma.',
            'Professor: entra com o token da coordenação, agenda laboratórios, vê os equipamentos (sem alterar o status) e decide sobre cancelamentos, liberações e divergências.',
            'Técnico: entra com o token da coordenação e tem acesso total, inclusive marcar manutenção e devolver equipamentos à operação.',
        ],
    ],
    [
        'titulo'=> 'Mudar ou redefinir senha',
        'passos'=> [
            'Na tela de login, clique em “Esqueci minha senha”.',
            'Você recebe um link no seu e-mail institucional para criar uma nova senha.',
            'A senha precisa ter pelo menos 8 caracteres.',
        ],
    ],
    [
        'titulo'=> 'Normas de conduta e segurança',
        'passos'=> [
            'Faça o check-in ao chegar: reservas sem check-in podem ser liberadas após a tolerância.',
            'Nos laboratórios de Eletrônica e Automação, use os equipamentos só para a atividade reservada e siga as orientações de segurança do professor.',
            'Avise o monitor sobre qualquer falha ou equipamento danificado.',
        ],
    ],
];
?>
<dialog id="dlg-ajuda" class="modal" aria-labelledby="dlg-ajuda-titulo">
    <div class="modal-corpo">
        <h2 id="dlg-ajuda-titulo">Ajuda</h2>

        <div class="ajuda-topicos">
            <?php foreach ($topicos as $t): ?>
                <details class="topico">
                    <summary>
                        <span aria-hidden="true">📄</span>
                        <strong><?= htmlspecialchars($t['titulo']) ?></strong>
                    </summary>
                    <ol class="topico-passos">
                        <?php foreach ($t['passos'] as $p): ?>
                            <li><?= htmlspecialchars($p) ?></li>
                        <?php endforeach; ?>
                    </ol>
                </details>
            <?php endforeach; ?>
        </div>

        <div class="ajuda-opcoes">
            <button type="button" class="contato" data-abrir="dlg-monitor">
                <span class="contato-icone" aria-hidden="true">💬</span>
                <span class="contato-texto">
                    <strong>Entre em contato com o monitor</strong>
                    <small>O monitor ajuda com horários, permanência nos laboratórios, uso dos laboratórios e equipamentos, entre outras dúvidas do dia a dia.</small>
                </span>
            </button>

            <button type="button" class="contato" data-abrir="dlg-suporte">
                <span class="contato-icone" aria-hidden="true">🛠️</span>
                <span class="contato-texto">
                    <strong>Suporte técnico</strong>
                    <small>Relate problemas com o site, agendamentos, equipamentos, computadores e outros.</small>
                </span>
            </button>
        </div>

        <div class="modal-acoes"><button type="button" class="btn-secundario" data-fechar>Fechar</button></div>
    </div>
</dialog>

<dialog id="dlg-monitor" class="modal" aria-labelledby="dlg-monitor-titulo">
    <div class="modal-corpo">
        <h2 id="dlg-monitor-titulo">Contato com o monitor</h2>
        <div class="form-ajuda">
            <label>Laboratório
                <select name="laboratorio">
                    <option>Lab de Eletrônica</option>
                    <option>Lab de Redes</option>
                    <option>Lab de Automação</option>
                    <option>Lab de Informática 2</option>
                </select>
            </label>
            <label>Mensagem
                <textarea name="mensagem" rows="4" maxlength="500" placeholder="Ex.: Quero saber sobre a permanência da minha turma no laboratório."></textarea>
            </label>
            <button type="button" class="btn-primario">Enviar mensagem</button>
        </div>
        <div class="modal-acoes"><button type="button" class="btn-secundario" data-fechar>Fechar</button></div>
    </div>
</dialog>

<dialog id="dlg-suporte" class="modal" aria-labelledby="dlg-suporte-titulo">
    <div class="modal-corpo">
        <h2 id="dlg-suporte-titulo">Suporte técnico</h2>
        <div class="form-ajuda">
            <label>Assunto
                <select name="assunto">
                    <option>Problema com o site</option>
                    <option>Problema com agendamento</option>
                    <option>Problema com equipamento</option>
                    <option>Problema com computador</option>
                    <option>Outro</option>
                </select>
            </label>
            <label>Descrição
                <textarea name="descricao" rows="4" maxlength="500" placeholder="Descreva o que aconteceu."></textarea>
            </label>
            <button type="button" class="btn-primario">Enviar</button>
        </div>
        <div class="modal-acoes"><button type="button" class="btn-secundario" data-fechar>Fechar</button></div>
    </div>
</dialog>