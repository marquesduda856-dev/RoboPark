<?php
/* modal_termos.php - termos de uso e a ajuda sobre eles. */

// $termosSuporte (opcional): modal de suporte (alvo) e assunto já marcado (tipo)

$termosSuporte = $termosSuporte ?? ['alvo' => 'dlg-suporte', 'tipo' => ''];
?>
<dialog id="dlg-termos" class="modal modal-largo" aria-labelledby="dlg-termos-titulo">
    <div class="modal-corpo">
        <h2 id="dlg-termos-titulo">Termos de uso</h2>
        <p class="modal-data">Última atualização: novembro de 2026</p>

        <div class="termos">
            <h3>1. Sobre o LabSchedule Academy</h3>
            <p>O LabSchedule Academy é a plataforma para reservar os laboratórios de Automação, Eletrônica, Informática e Redes (duas salas de cada tipo), e os equipamentos deles, por período. A agenda é a mesma para todo mundo, para que ninguém seja pego de surpresa.</p>

            <h3>2. Aceite dos termos</h3>
            <p>Ao criar uma conta ou usar a plataforma, inclusive como visitante, você concorda com estes termos e com a <button type="button" class="link" data-abrir="dlg-privacidade">Política de privacidade</button>. Se não concordar, não crie conta nem entre como visitante. Entrar como visitante vale como aceite das regras da seção 3.</p>

            <h3>3. Acesso como visitante</h3>
            <ul>
                <li>O visitante entra sem conta e sem informar dados pessoais, só para consultar a agenda, os laboratórios e os equipamentos.</li>
                <li>Pode ver Início, Agenda, Labs, Equipamentos e Diário. Os nomes das pessoas aparecem abreviados.</li>
                <li>Em Equipamentos, o visitante vê o que existe em cada laboratório e o status real de cada item (disponível, em uso ou em manutenção, com o motivo), para saber o que pode contar ao planejar uma atividade. Não relata problemas nem altera status.</li>
                <li>Não pode agendar, confirmar, cancelar ou liberar reservas, nem ver Meus agendamentos. Também não recebe notificações nem edita perfil; no lugar do sino, aparece o botão “Entrar ou criar conta”.</li>
                <li>A entrada como visitante não é registrada no Diário público.</li>
                <li>O visitante deve respeitar a seção 7: não vale tentar burlar o sistema ou contornar as permissões da plataforma.</li>
                <li>Para agendar ou agir sobre reservas, crie uma conta ou entre com a sua. Se tiver dúvida ou problema no acesso, use “Solicitar suporte” na tela de login.</li>
            </ul>

            <h3>4. Conta e acesso</h3>
            <ul>
                <li>Use seus dados verdadeiros e seu e-mail institucional.</li>
                <li>A senha é pessoal (mínimo de 8 caracteres) e não deve ser compartilhada. Tudo o que for feito na sua conta é de sua responsabilidade.</li>
                <li>Professores e técnicos entram com o token de acesso fornecido pela coordenação.</li>
                <li>Menores de 18 anos só usam a plataforma com o consentimento de pai, mãe ou responsável.</li>
                <li>Se desconfiar de uso indevido da sua conta, avise o suporte técnico.</li>
            </ul>

            <h3>5. Agendamentos</h3>
            <ul>
                <li>As reservas são por período: Manhã (7:45–11:00), Tarde (13:45–17:00) e Noite (19:45–22:00).</li>
                <li>Dá para agendar de segunda a sexta, até 60 dias à frente, pelo calendário do novo agendamento. Fins de semana e feriados (nacionais e do estado de São Paulo) não têm agendamento, e o técnico pode bloquear outras datas, como eventos e obras.</li>
                <li>Reserve só o que for usar, para atividades acadêmicas da sua turma. Quem agenda são professores e técnicos; alunos falam com o professor da turma.</li>
                <li>O agendamento de professor ou técnico nasce “Pendente” e precisa ser confirmado em Meus agendamentos até 24 horas antes do horário, senão o sistema o cancela sozinho. Cancelamentos feitos por quem agendou também exigem 24 horas ou mais de antecedência.</li>
                <li>Faça o check-in ao chegar. Passados 15 minutos do início sem check-in, a reserva fica liberável e outra pessoa pode assumir o período. A turma original é avisada.</li>
                <li>Quando duas reservas disputam o mesmo laboratório ou equipamento, quem reservou primeiro mantém o período. Professores e técnicos podem mover, trocar ou cancelar reservas, e você pode chamar o técnico, que responde em até 30 minutos.</li>
            </ul>

            <h3>6. Uso dos laboratórios e equipamentos</h3>
            <ul>
                <li>Use os espaços e equipamentos apenas para a atividade reservada e siga as normas de conduta e segurança de cada laboratório.</li>
                <li>Avise o professor ou o suporte técnico sobre qualquer falha, dano ou risco.</li>
                <li>Equipamentos em manutenção não podem ser reservados. Professores relatam problemas pela página Equipamentos; só o técnico marca a manutenção e devolve o equipamento ao uso.</li>
                <li>Danos causados por mau uso podem ser apurados pela coordenação do curso.</li>
            </ul>

            <h3>7. O que não é permitido</h3>
            <ul>
                <li>Informar dados falsos ou usar a conta de outra pessoa.</li>
                <li>Reservar períodos sem intenção de usar, apenas para bloquear a vaga de outras turmas.</li>
                <li>Tentar burlar, sobrecarregar ou invadir o sistema.</li>
                <li>Usar a plataforma ou os laboratórios para fins que não sejam acadêmicos.</li>
                <li>Usar o acesso de visitante para tentar contornar as permissões de quem tem conta.</li>            </ul>

            <h3>8. Transparência</h3>
            <p>As ações no sistema (check-ins, avisos, cancelamentos e liberações) ficam registradas no Diário público, com horário e quem fez, para que ninguém precise confiar na palavra de ninguém. Visitantes veem nomes abreviados. Isso vale também para o que é feito por técnicos ou automaticamente pelo sistema.</p>
            <ul>
                <li><strong>Diário público:</strong> entradas no painel; agendamentos novos, confirmados, alterados e cancelados (por quem agendou, pelo técnico ou pelo sistema, por falta de confirmação); lembretes de confirmação; avisos de agendamento sem check-in; check-ins e check-outs, inclusive os feitos por técnicos; liberações de período e de laboratório; bloqueios de laboratório; pedidos de suporte (só o assunto, nunca a descrição); e plantões dos técnicos.</li>
                <li><strong>Quem vê o quê no Diário público:</strong> o lembrete de confirmação aparece só para o professor que ainda não confirmou e para os técnicos; o aviso de agendamento sem check-in, só para professores e técnicos; e o aluno vê os check-ins e check-outs apenas quando o agendamento é da sua turma. O restante vale para todos, e os técnicos veem tudo.</li>
                <li><strong>Avisos do dia, na Agenda:</strong> avisos de falta de check-in, lembretes de confirmação, check-ins, check-outs e cancelamentos do laboratório e do dia escolhidos.</li>
                <li><strong>Equipamentos:</strong> o status real de cada equipamento, inclusive manutenções e o motivo, fica visível a professores, técnicos e visitantes.</li>
                <li><strong>Diário completo, só para técnicos:</strong> o que envolve dados de contas (suspensões, exclusões, mudança de turma, pedidos de acesso), os registros de equipamentos e a mediação de divergências.</li>
            </ul>

            <h3>9. Privacidade e dados pessoais</h3>
            <p>Tratamos só os dados necessários para organizar o uso dos laboratórios, de acordo com a LGPD (Lei 13.709/2018). Saiba mais na <button type="button" class="link" data-abrir="dlg-privacidade">Política de privacidade</button>. Pedidos de acesso, correção e exclusão vão para a coordenação.</p>

            <h3>10. Disponibilidade e responsabilidade</h3>
            <p>Trabalhamos para manter a plataforma no ar, mas ela pode ficar indisponível por manutenção ou instabilidade. A reserva organiza o uso dos laboratórios, mas não garante o funcionamento de um equipamento que apresente falha ou entre em manutenção.</p>

            <h3>11. Suspensão de conta</h3>
            <p>A coordenação pode suspender ou encerrar contas que descumpram estes termos, garantindo à pessoa a chance de se manifestar.</p>
            <ul>
                <li>Com a conta suspensa, o acesso ao site fica bloqueado: só o sino e a página para enviar a sua explicação continuam disponíveis. A explicação chega aos técnicos como um chamado.</li>
                <li>Depois de ler a explicação, a coordenação pode reativar a conta (acesso total de volta), manter a suspensão ou excluir a conta.</li>
                <li>Suspensão mantida: 7 dias. Em reincidência, 30 dias. Em nova reincidência, a conta é excluída.</li>
                <li>Professor com 4 agendamentos sem check-in tem a conta suspensa automaticamente. Na 3ª vez, o sistema avisa. Depois da suspensão, vale o mesmo caminho acima.</li>
                <li>Suspensões e exclusões ficam registradas só para os técnicos, não no Diário público.</li>
            </ul>

            <h3>12. Mudanças nos termos</h3>
            <p>Podemos atualizar estes termos. Quando isso acontecer, avisaremos na plataforma e a data de atualização acima será alterada. Continuar usando o sistema significa que você aceita a versão nova.</p>

            <h3>13. Dúvidas e suporte</h3>
            <p>Para tirar dúvidas sobre estes termos ou relatar um problema no site ou no login, use <button type="button" class="link" data-abrir="dlg-termos-ajuda">Pedir ajuda ao técnico</button>: você vê as dúvidas mais comuns sobre os termos e, se precisar, envia o pedido. Você também pode falar com o professor da turma.</p>
        </div>

        <div class="modal-acoes"><button type="button" class="btn-secundario" data-fechar>Fechar</button></div>
    </div>
</dialog>

<?php
/* ajuda sobre os termos de uso: dúvidas comuns (o texto resume os itens dos termos acima) */
$topicosTermos = [
    [
        'titulo' => 'Posso usar o sistema sem criar conta?',
        'passos' => [
            'Pode: entre como visitante. Você consulta Início, Agenda, Labs, Equipamentos e Diário, com os nomes das pessoas abreviados.',
            'Visitante não agenda, não vê Meus agendamentos, não recebe notificações e não edita perfil.',
            'Entrar como visitante já vale como aceite dos termos (item 3). Para agendar ou agir sobre reservas, crie uma conta ou entre com a sua.',
        ],
    ],
    [
        'titulo' => 'Como a minha senha e a minha conta devem ser usadas?',
        'passos' => [
            'A senha é pessoal, tem no mínimo 8 caracteres e não deve ser compartilhada. Tudo o que for feito na sua conta é de sua responsabilidade (item 4).',
            'Use os seus dados verdadeiros e o e-mail institucional. Menores de 18 anos precisam do consentimento de pai, mãe ou responsável.',
            'Desconfia de uso indevido da sua conta? Peça ajuda ao técnico pelo botão abaixo.',
        ],
    ],
    [
        'titulo' => 'Quem pode agendar e quais são as regras de prazo?',
        'passos' => [
            'Quem agenda são professores e técnicos; alunos falam com o professor da turma (item 5).',
            'O agendamento nasce “Pendente” e precisa ser confirmado até 24 horas antes do horário, senão o sistema o cancela sozinho. Cancelar também exige 24 horas ou mais de antecedência.',
            'No check-in, passados 15 minutos do início sem check-in, a reserva fica liberável para outra pessoa assumir o período.',
            'Em conflito de laboratório ou equipamento, quem reservou primeiro mantém o período.',
        ],
    ],
    [
        'titulo' => 'O que não posso fazer no sistema?',
        'passos' => [
            'Não vale tentar burlar, sobrecarregar ou invadir o sistema, nem contornar as permissões da plataforma, inclusive como visitante.',
            'Os laboratórios e a plataforma só podem ser usados para fins acadêmicos.',
            'A lista completa está na seção 7 dos termos.',
        ],
    ],
    [
        'titulo' => 'O que as outras pessoas veem sobre o que eu faço?',
        'passos' => [
            'As ações ficam registradas com horário e quem fez (item 8). O Diário público mostra check-ins e check-outs, avisos, agendamentos (novos, confirmados, alterados e cancelados), liberações, bloqueios, assuntos dos pedidos de suporte, entradas no painel e plantões, inclusive o que é feito por técnicos ou pelo sistema.',
            'Alguns registros só aparecem para quem é envolvido: o lembrete de confirmação, para o professor que não confirmou e os técnicos; “ficou sem check-in”, para professores e técnicos; e o aluno vê check-in e check-out só da sua turma.',
            'Os avisos do dia, na Agenda, mostram falta de check-in, lembretes, check-ins, check-outs e cancelamentos do laboratório e do dia escolhidos.',
            'Só o que envolve contas (suspensões, exclusões, turma), equipamentos e mediação de divergências fica no diário completo, só para técnicos. Visitantes veem nomes abreviados.',
        ],
    ],
    [
        'titulo' => 'Como pedir acesso, correção ou exclusão dos meus dados?',
        'passos' => [
            'Tratamos só os dados necessários, de acordo com a LGPD (item 9). A Política de privacidade explica os detalhes.',
            'Pedidos de acesso, correção e exclusão vão para a coordenação. Use o botão abaixo para o técnico encaminhar o seu pedido.',
        ],
    ],
    [
        'titulo' => 'Minha conta foi suspensa. O que fazer?',
        'passos' => [
            'Com a conta suspensa, só o sino e a página para enviar a sua explicação continuam disponíveis (item 11). Escreva o que aconteceu nessa página.',
            'A coordenação lê a explicação e pode reativar a conta, manter a suspensão (7 dias; em reincidência, 30 dias) ou, em nova reincidência, excluir a conta.',
            'Professor com 4 agendamentos sem check-in tem a conta suspensa automaticamente; na 3ª vez, o sistema avisa antes.',
        ],
    ],
    [
        'titulo' => 'Os termos podem mudar?',
        'passos' => [
            'Sim. Quando mudarem, avisamos na plataforma e a data de atualização, no topo dos termos, é alterada (item 12).',
            'Continuar usando o sistema significa aceitar a versão nova.',
        ],
    ],
];
?>
<!-- modal: ajuda sobre os termos de uso (dúvidas comuns + pedir ajuda ao técnico) -->
<dialog id="dlg-termos-ajuda" class="modal" aria-labelledby="dlg-termos-ajuda-titulo">
    <div class="modal-corpo">
        <h2 id="dlg-termos-ajuda-titulo">Ajuda sobre os termos de uso</h2>
        <p class="form-subtitulo">Veja se a sua dúvida é uma destas. Se não for, peça ajuda ao técnico.</p>

        <div class="ajuda-topicos">
            <?php foreach ($topicosTermos as $t): ?>
                <details class="topico">
                    <summary>
                        <span aria-hidden="true">📄</span>
                        <strong><?= e($t['titulo']) ?></strong>
                    </summary>
                    <ol class="topico-passos">
                        <?php foreach ($t['passos'] as $p): ?>
                            <li><?= e($p) ?></li>
                        <?php endforeach; ?>
                    </ol>
                </details>
            <?php endforeach; ?>
        </div>

        <div class="ajuda-opcoes">
            <button type="button" class="contato" data-abrir="<?= e($termosSuporte['alvo']) ?>"<?= $termosSuporte['tipo'] !== '' ? ' data-suporte-tipo="' . e($termosSuporte['tipo']) . '"' : '' ?>>
                <span class="contato-icone" aria-hidden="true">🛠️</span>
                <span class="contato-texto">
                    <strong>Pedir ajuda ao técnico</strong>
                    <small>Não achou a resposta? Envie a sua dúvida sobre os termos de uso para os técnicos.</small>
                </span>
            </button>
        </div>

        <div class="modal-acoes"><button type="button" class="btn-secundario" data-fechar>Fechar</button></div>
    </div>
</dialog>
