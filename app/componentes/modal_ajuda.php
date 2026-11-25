<?php
/* modal_ajuda.php - modais de ajuda: tópicos por perfil, ajuda ao professor e suporte técnico. */

require_once __DIR__ . '/../logica/plantao.php';   // renderPlantaoStatus() e tecnicosDePlantao()
$tecnicosDePlantao = $tecnicosDePlantao ?? tecnicosDePlantao();   // o menu_lateral.php já calcula; no login calcula aqui
require_once __DIR__ . '/../logica/notificacoes_dados.php';   // professoresDaTurma()
$perfilAjuda     = perfilAtual();
$todosPerfis     = ['Visitante', 'Aluno', 'Professor', 'Técnico'];
$mostrarProfessor = ($perfilAjuda === 'Aluno');   // só o aluno logado pede ajuda ao professor
$turmaAjuda      = ($perfilAjuda === 'Aluno') ? trim((string)($_SESSION['turma'] ?? '')) : '';
$professoresAjuda = ($perfilAjuda === 'Aluno' && $turmaAjuda !== '') ? professoresParaAjuda($turmaAjuda) : [];   // todos os professores; os da turma vêm primeiro
$topicos = [
    [
        'titulo'=> 'O que posso fazer como visitante',
        'perfis'=> ['Visitante'],
        'passos'=> [
            'Sem criar conta, você consulta Início, Agenda, Labs, Equipamentos e Diário. Os nomes das pessoas aparecem abreviados.',
            'Na Agenda, escolha o laboratório e o dia para ver os horários livres, ocupados e pendentes. Em Labs, veja a capacidade e os equipamentos de cada um.',
            'Visitante não agenda, não vê Meus agendamentos, não recebe notificações e não edita perfil. No lugar do sino fica o botão “Entrar ou criar conta”.',
        ],
    ],
    [
        'titulo'=> 'Quero agendar um laboratório: como faço?',
        'perfis'=> ['Visitante'],
        'passos'=> [
            'Quem agenda são professores e técnicos com conta. Como visitante, você consulta os horários livres na Agenda, mas não reserva.',
            'Professor ou técnico: clique em “Entrar ou criar conta” e use o token de acesso da coordenação.',
            'Aluno: crie a conta com e-mail institucional, matrícula e turma e peça o agendamento ao professor da turma.',
            'Mais de 32 alunos: no novo agendamento, o professor toca em “32+”, escolhe laboratório, período, dias e equipamentos e explica o motivo. O pedido fica Pendente até um técnico aceitar ou recusar (Cancelado). Se aceitar, o professor recebe um aviso e o agendamento continua Pendente até ele confirmar que vai usar o laboratório.',
        ],
    ],
    [
        'titulo'=> 'Horários e capacidade dos laboratórios',
        'perfis'=> ['Visitante'],
        'passos'=> [
            'Os laboratórios abrem às 7:45 e fecham às 22:00. Os períodos são Manhã 7:45–11:00, Tarde 13:45–17:00 e Noite 19:45–22:00.',
            'Cada laboratório comporta até 32 alunos. Há duas salas de cada tipo: Automação, Eletrônica, Informática e Redes.',
            'Na página Início, a régua do dia mostra a abertura e o fechamento marcados.',
        ],
    ],
    [
        'titulo'=> 'Equipamentos: status e manutenção',
        'perfis'=> ['Visitante'],
        'passos'=> [
            'Em Equip., escolha a área (Automação, Eletrônica, Informática ou Redes) e veja o status real de cada equipamento: Disponível, Em uso ou Manutenção, com o motivo.',
            'Equipamento em manutenção não pode ser reservado. Só o técnico o devolve à operação.',
        ],
    ],
    [
        'titulo'=> 'Como criar uma conta ou entrar',
        'perfis'=> ['Visitante'],
        'passos'=> [
            'Clique em “Entrar ou criar conta”, no lugar do sino ou no menu lateral.',
            'Aluno: e-mail institucional, matrícula e turma. Professor e técnico: token de acesso da coordenação.',
            'Esqueceu a senha? Use “Esqueci minha senha” na tela de login, que também tem uma Ajuda própria.',
        ],
    ],
    [
        'titulo'=> 'Como agendar um horário nos laboratórios',
        'perfis'=> ['Professor', 'Técnico'],
        'passos'=> [
            'Entre com a sua conta (visitantes só consultam a agenda).',
            'Clique em “+ Novo agendamento”, disponível em Início, Agenda e Equip.',
            'Escolha primeiro o período (Manhã 7:45–11:00, Tarde 13:45–17:00 ou Noite 19:45–22:00): aparecem só as turmas daquele período (código curso/semestre/período, ex.: 2MD). Depois escolha o laboratório (Automação, Eletrônica, Informática ou Redes, com duas salas de cada) e os dias.',
            'Marque os dias: use os atalhos da semana atual ou “📅 Outros dias” para abrir o calendário e marcar datas de outras semanas, até 60 dias à frente. Fins de semana e feriados ficam bloqueados. Se precisar, marque também os equipamentos.',
            'Clique em “Reservar”. O sistema confere conflitos na hora.',
            'O agendamento novo fica “Pendente” na Agenda até você confirmar (veja o próximo tópico).',
        ],
    ],
    [
        'titulo'=> 'Confirmar o agendamento (prazo de 24 horas)',
        'perfis'=> ['Professor', 'Técnico'],
        'passos'=> [
            'Todo agendamento de professor ou técnico nasce “Pendente”. Para confirmar, abra “Meus agendamentos” e clique em “Confirmar”. Na Agenda ele passa a “Confirmado”.',
            'O prazo para confirmar termina 24 horas antes do horário agendado.',
            '10 minutos antes de completar esse prazo, o sistema envia uma mensagem pedindo para confirmar em até 10 minutos.',
            'Sem confirmação até o prazo, o sistema cancela o agendamento sozinho e o horário volta a ficar disponível. O cancelamento aparece nos “Avisos do dia”, na Agenda.',
            'Se o agendamento for feito com menos de 24 horas de antecedência, ele já nasce confirmado.',
        ],
    ],
    [
        'titulo'=> 'Como cancelar ou reagendar um horário',
        'perfis'=> ['Professor', 'Técnico'],
        'passos'=> [
            'Quem fez o agendamento cancela em “Meus agendamentos”, clicando em “Cancelar”. Só é possível com 24 horas ou mais de antecedência; com menos que isso o sistema avisa que não dá para cancelar. O horário cancelado volta a ficar disponível na Agenda.',
            'Na Agenda, o botão “Cancelar” aparece dentro do horário agendado. O técnico cancela agendamentos de qualquer pessoa (o responsável é avisado pelo sino); o professor cancela só os seus, com 24 horas ou mais de antecedência.',
            'Alunos que precisarem cancelar devem pedir ao professor responsável ou chamar o técnico.',
            'Para reagendar, cancele a reserva e faça um novo agendamento no dia ou período desejado.',
            'Todo cancelamento aparece nos “Avisos do dia”, na Agenda, com horário e quem fez. O cancelamento também aparece no Diário público.',
        ],
    ],
    [
        'titulo'=> 'Check-in e tolerância de 15 minutos',
        'perfis'=> ['Professor', 'Técnico'],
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
        'perfis'=> ['Professor', 'Técnico'],
        'passos'=> [
            'Quando duas reservas disputam o mesmo laboratório ou equipamento no mesmo período, aparece uma divergência no sino 🔔.',
            'O critério é claro: quem reservou primeiro mantém o período.',
            'Professores e técnicos podem mover a outra turma para outro período, levar para outro laboratório livre ou trocar por um equipamento reserva.',
            'Se preferir, use “Chamar o técnico”. A resposta vem em até 30 minutos.',
        ],
    ],
    [
        'titulo'=> 'Consultar equipamentos e softwares disponíveis',
        'perfis'=> ['Professor', 'Técnico'],
        'passos'=> [
            'Em Equip., veja o status de cada equipamento: Disponível, Em uso ou Manutenção.',
            'Em Labs, veja a capacidade e os equipamentos de cada laboratório.',
            'Equipamentos em manutenção não podem ser reservados. Professor e técnico marcam a manutenção fazendo um breve relato do que aconteceu (mínimo de 10 caracteres); só o técnico devolve o equipamento à operação.',
            'Para saber quais programas estão instalados nos computadores, pergunte ao professor da turma ou chame o suporte técnico.',
        ],
    ],
    [
        'titulo'=> 'Diário público',
        'passos'=> [
            'O Diário mostra, com horário e quem fez: quem entrou no sistema, agendamentos (novos, confirmados, alterados e cancelados), check-ins e check-outs, avisos, liberações de período, bloqueios de laboratório, pedidos de suporte técnico (só o assunto) e o início e o fim dos plantões dos técnicos. Isso inclui o que os técnicos e o sistema fazem.',
            'Nem tudo aparece para todo mundo: o lembrete de confirmação aparece só para o professor que ainda não confirmou e para os técnicos; “ficou sem check-in”, só para professores e técnicos; e o aluno vê os check-ins e check-outs apenas dos agendamentos da sua turma.',
            'Os técnicos veem o diário completo, que também guarda contas, equipamentos e mediação de divergências, e podem filtrar por tipo (Acessos, Agendamentos, Check-in / out, Suporte, Plantões, Equipamentos, Bloqueios e Contas).',
            'Abra o Diário no menu lateral para consultar. É a transparência pros dois lados.',
        ],
    ],
    [
        'titulo'=> 'Tipos de acesso: visitante, aluno, professor e técnico',
        'passos'=> [
            'Visitante: só consulta a agenda, os laboratórios, o Diário e os Equipamentos (com o status real, inclusive manutenção), e os nomes aparecem abreviados. Não vê Meus agendamentos nem recebe notificações; no lugar do sino há o botão “Entrar ou criar conta”.',
            'Aluno: cria a conta com e-mail institucional, matrícula e turma, e consulta a agenda e os laboratórios. Não agenda nem vê Equipamentos e Meus agendamentos; para reservar, fale com o professor da turma (a Ajuda tem “Pedir ajuda ao professor”).',
            'Professor: entra com o token da coordenação, agenda laboratórios, vê os equipamentos e relata problemas aos técnicos (quem marca manutenção é o técnico) e decide sobre cancelamentos, liberações e divergências.',
            'Técnico: entra com o token da coordenação e tem acesso total, inclusive marcar manutenção, devolver equipamentos à operação e bloquear laboratórios.',
        ],
    ],
    [
        'titulo'=> 'Aulas da minha turma (aluno)',
        'perfis'=> ['Aluno'],
        'passos'=> [
            'Na página Início, o aluno vê a lista das aulas da sua turma no laboratório: de hoje até o fim da semana que vem, com laboratório, dia, horário e professor.',
            'Cada aula mostra a situação: Agendada, Aguardando confirmação do professor, Em andamento, Concluída ou Laboratório bloqueado.',
            'Se a lista pedir a turma, corrija em Meu perfil → Editar perfil (curso, semestre e período).',
        ],
    ],
    [
        'titulo'=> 'Pedir ajuda ao professor (aluno)',
        'perfis'=> ['Aluno'],
        'passos'=> [
            'Em “Ajuda”, clique em “Pedir ajuda ao professor” e escreva a sua dúvida (de 5 a 300 caracteres).',
            'A tela lista todos os professores. Quem agendou laboratório para a sua turma (de hoje até 14 dias à frente) aparece primeiro e já vem marcado, mas você pode marcar ou desmarcar qualquer um. A mensagem vai, pelo sino 🔔, para todos os marcados.',
            'Precisa ter a turma cadastrada: confira em Meu perfil → Editar perfil. Se nenhum professor tiver agendado a sua turma, escolha você mesmo quem deve receber; é preciso marcar pelo menos um.',
            'A resposta do professor chega no sino 🔔 e fica guardada em “Dúvidas”, no menu lateral, junto com a sua mensagem. Lá você vê quem já respondeu e quem ainda não.',
            'Limite de 5 mensagens por hora. Para urgência, com a aula acontecendo, fale com o professor pessoalmente.',
            'Problemas com o site, equipamentos ou computadores vão para o Suporte técnico, não para o professor.',
        ],
    ],
    [
        'titulo'=> 'Responder dúvidas dos alunos (professor)',
        'perfis'=> ['Professor'],
        'passos'=> [
            'Quando um aluno pede ajuda e marca você, o aviso aparece no sino 🔔 e o menu “Dúvidas” mostra quantas esperam resposta.',
            'Clique no aviso (ou abra “Dúvidas”), escreva a resposta e clique em “Enviar resposta”. O aluno recebe o texto no sino e também o vê em “Dúvidas”.',
            'Cada dúvida é respondida uma vez. Se mais de um professor foi marcado, cada um responde por si. Para assuntos urgentes, com a aula acontecendo, converse com o aluno pessoalmente.',
        ],
    ],
    [
        'titulo'=> 'Suporte técnico (professor, técnico e aluno)',
        'perfis'=> ['Aluno', 'Professor', 'Técnico'],
        'passos'=> [
            'Todo mundo com conta pode pedir suporte técnico em “Ajuda”. Professores e técnicos só têm esta opção de contato.',
            'Escolha o assunto, descreva o problema e envie. Os técnicos recebem o aviso no sino e o pedido aparece em “Chamados”.',
            'Se quem pede for técnico, os outros técnicos são avisados (serve também para testar o sistema). O próprio pedido aparece em “Chamados”.',
        ],
    ],
    [
        'titulo'=> 'Bloquear um laboratório (técnico)',
        'perfis'=> ['Técnico'],
        'passos'=> [
            'No menu, abra “Bloqueios” (só técnico). Escolha o laboratório, as datas, o período (ou o dia todo) e escreva o motivo, como feriado, evento ou obra.',
            'Enquanto o bloqueio vale, ninguém consegue agendar naquele laboratório e horário: ele aparece como “Bloqueado” na Agenda e fica desabilitado no formulário de agendamento.',
            'Marcando “Cancelar os agendamentos que já estão marcados”, o sistema cancela o que já existia ali e avisa pelo sino os professores e as turmas afetadas.',
            'Para liberar de novo, clique em “Remover” na lista de bloqueios. Todos são avisados.',
        ],
    ],
    [
        'titulo'=> 'Turma: curso, semestre e período',
        'perfis'=> ['Aluno', 'Professor', 'Técnico'],
        'passos'=> [
            'No cadastro, o aluno escolhe o curso (Automação Industrial, Mecatrônica, Desenvolvimento de Sistemas ou Cibersistemas para Automação), o semestre (1º a 4º) e o período (Manhã 7:45–11:00, Tarde 13:45–17:00 ou Noite 19:45–22:00).',
            'A turma é o código semestre + período + curso. Letras do período: M, T, N. Letras do curso: A (Automação), M (Mecatrônica), D (Desenvolvimento) e C (Cibersistemas). Exemplos: 1MA, 3TA, 2NA, 2MD.',
            'Em “Meu perfil” aparece a sua turma. Errou? Clique em “Editar perfil” e corrija o curso, o semestre ou o período.',
            'O professor escolhe a turma ao agendar o laboratório: os alunos dessa turma recebem o laboratório, o dia e o horário da aula no sino 🔔, e um novo aviso quando o professor faz o check-in.',
        ],
    ],
    [
        'titulo'=> 'Notificações (sino 🔔)',
        'perfis'=> ['Aluno', 'Professor', 'Técnico'],
        'passos'=> [
            'O sino, no canto superior direito, mostra quantos avisos novos você tem. Clique nele para ver a lista; clicar num aviso o marca como lido e abre o assunto.',
            'Aluno: recebe os avisos das aulas da sua turma (aula marcada, iniciada, cancelada, alterada ou prestes a começar) e o andamento dos seus pedidos de suporte e de ajuda ao professor, inclusive a resposta do professor.',
            'Professor: recebe os avisos dos seus agendamentos (confirmar, cancelado, sem check-in), pedidos de ajuda dos alunos (que você responde em “Dúvidas”), divergências na agenda, equipamentos em manutenção e andamento dos pedidos de suporte.',
            'Técnico: recebe todo novo pedido de suporte técnico (inclusive os de professores e de outros técnicos), equipamentos marcados em manutenção e divergências. Os pedidos ficam em “Chamados”, no menu lateral.',
            'Visitantes não têm conta e por isso não recebem notificações.',
        ],
    ],
    [
        'titulo'=> 'Alterar ou redefinir senha',
        'perfis'=> ['Aluno', 'Professor', 'Técnico'],
        'passos'=> [
            'Para trocar a senha com a conta aberta, vá em Meu perfil → Alterar senha, informe a senha atual e escolha a nova (mínimo de 8 caracteres).',
            'Técnico novo: se outro técnico criou a sua senha, o sino avisa para trocá-la. Você pode trocar ou manter a atual.',
            'Esqueceu a senha? Na tela de login, clique em “Esqueci minha senha”.',
            'Você recebe um e-mail do LabSchedule com um link e um botão “Criar nova senha” (confira também a caixa de spam).',
            'O link vale por 30 minutos e só pode ser usado uma vez.',
            'A senha precisa ter pelo menos 8 caracteres.',
        ],
    ],
    [
        'titulo'=> 'Normas de conduta e segurança',
        'perfis'=> ['Aluno', 'Professor', 'Técnico'],
        'passos'=> [
            'Faça o check-in ao chegar: reservas sem check-in podem ser liberadas após a tolerância.',
            'Nos laboratórios de Eletrônica e Automação, use os equipamentos só para a atividade reservada e siga as orientações de segurança do professor.',
            'Avise o professor ou o suporte técnico sobre qualquer falha ou equipamento danificado.',
        ],
    ],
];
$perguntasVisitante = [
    [
        'titulo'=> 'Por que não consigo pedir suporte técnico como visitante?',
        'passos'=> [
            'Os técnicos respondem pelo sino 🔔 e precisam saber quem está pedindo. Sem conta, isso não é possível.',
            'Entre ou crie a sua conta e use “Suporte técnico” na Ajuda.',
        ],
    ],
    [
        'titulo'=> 'Não consigo entrar ou esqueci a senha',
        'passos'=> [
            'Na tela de login, use “Esqueci minha senha” para receber o link por e-mail (vale 30 minutos).',
            'Se não resolver, na tela de login abra Ajuda → Solicitar suporte. Esse pedido não exige conta.',
        ],
    ],
    [
        'titulo'=> 'O token de acesso não funciona (professor e técnico)',
        'passos'=> [
            'O token é da coordenação e só vale para professor e técnico. Confira se digitou certo.',
            'Se continuar, peça outro à coordenação ou use Ajuda → Solicitar suporte na tela de login.',
        ],
    ],
    [
        'titulo'=> 'O site deu erro ou não carregou',
        'passos'=> [
            'Atualize a página e tente de novo.',
            'Se continuar, na tela de login abra Ajuda → “Dúvida sobre os termos ou problema no site” e envie o pedido.',
        ],
    ],
    [
        'titulo'=> 'O equipamento que eu queria está em manutenção',
        'passos'=> [
            'Em Equip. aparece o status e o motivo. Só o técnico devolve o equipamento à operação.',
            'Consulte de novo mais tarde: o status é o real, atualizado pelos técnicos.',
        ],
    ],
    [
        'titulo'=> 'Preciso de um laboratório para mais de 32 alunos',
        'passos'=> [
            'Cada laboratório comporta até 32 alunos. Para mais, o professor toca em “32+” no novo agendamento e explica o motivo. O pedido fica Pendente; se o técnico recusar, fica Cancelado. Se aceitar, o professor é avisado e o agendamento segue Pendente até ele confirmar o uso.',
        ],
    ],
    [
        'titulo'=> 'Tem técnico de plantão agora?',
        'passos'=> [
            'O quadro no topo do Suporte técnico e o Diário mostram quem está de plantão. Em urgência, procure o técnico pessoalmente.',
        ],
    ],
];
?>
<!-- modal: ajuda -->
<dialog id="dlg-ajuda" class="modal" aria-labelledby="dlg-ajuda-titulo">
    <div class="modal-corpo">
        <h2 id="dlg-ajuda-titulo">Ajuda</h2>

        <div class="ajuda-topicos">
            <?php foreach ($topicos as $t): ?>
            <?php if (!in_array($perfilAjuda, $t['perfis'] ?? $todosPerfis, true)) continue; ?>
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
            <?php if ($mostrarProfessor): ?>
            <button type="button" class="contato" data-abrir="dlg-professor">
                <span class="contato-icone" aria-hidden="true">💬</span>
                <span class="contato-texto">
                    <strong>Pedir ajuda ao professor</strong>
                    <small>Mande uma dúvida a um ou mais professores (o que agendou a sua turma já vem marcado): horários, aula, uso do laboratório e outras questões do dia a dia.</small>
                </span>
            </button>
            <?php endif; ?>

            <button type="button" class="contato" data-abrir="dlg-suporte">
                <span class="contato-icone" aria-hidden="true">🛠️</span>
                <span class="contato-texto">
                    <strong>Suporte técnico</strong>
                    <small><?= $perfilAjuda === 'Visitante' ? 'Perguntas e respostas sobre problemas comuns. Para falar com um técnico, entre na sua conta.' : 'Relate problemas com o site, agendamentos, equipamentos, computadores e outros.' ?></small>
                </span>
            </button>
        </div>

        <div class="modal-acoes"><button type="button" class="btn-secundario" data-fechar>Fechar</button></div>
    </div>
</dialog>

<!-- modal: pedir ajuda ao professor -->
<?php if ($mostrarProfessor): ?>
<dialog id="dlg-professor" class="modal" aria-labelledby="dlg-professor-titulo">
    <div class="modal-corpo">
        <h2 id="dlg-professor-titulo">Pedir ajuda ao professor</h2>
        <?php if ($perfilAjuda !== 'Aluno'): ?>
            <p class="form-subtitulo">Entre com a sua conta de aluno para mandar uma mensagem ao professor da sua turma.</p>
            <p><a class="btn-primario" href="logout.php">Entrar ou criar conta</a></p>
        <?php elseif ($turmaAjuda === ''): ?>
            <p class="form-subtitulo">Você ainda não tem turma cadastrada. Escolha a sua em Meu perfil → Editar perfil para falar com o professor.</p>
        <?php elseif (!$professoresAjuda): ?>
            <p class="form-subtitulo">Ainda não há professores cadastrados no sistema. Se for um problema técnico, use o Suporte técnico.</p>
        <?php else: ?>
            <form class="form-ajuda" method="post" action="ajuda_professor_enviar.php">
                <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">
                <input type="hidden" name="voltar" value="<?= e($paginaVoltar ?? 'home.php') ?>">
                <?php $temDaTurma = (bool)array_filter($professoresAjuda, fn ($p) => $p['da_turma']); ?>
                <fieldset class="ajuda-professores">
                    <legend>Para quem enviar? <small>(avisamos pelo sino 🔔)</small></legend>
                    <?php if (!$temDaTurma): ?>
                        <p class="form-dica">Nenhum professor agendou laboratório para a turma <strong><?= e($turmaAjuda) ?></strong> nas últimas semanas. Escolha quem deve receber.</p>
                    <?php endif; ?>
                    <?php foreach ($professoresAjuda as $p): ?>
                        <label class="ajuda-professor">
                            <input type="checkbox" name="professores[]" value="<?= (int)$p['id'] ?>"<?= $p['da_turma'] ? ' checked' : '' ?>>
                            <span><?= e($p['nome']) ?><?php if ($p['da_turma']): ?> <small>· agendou a sua turma (<?= e($turmaAjuda) ?>)</small><?php endif; ?></span>
                        </label>
                    <?php endforeach; ?>
                </fieldset>
                <label>Mensagem
                    <textarea name="mensagem" id="professor-mensagem" rows="4" minlength="5" maxlength="300" required placeholder="Ex.: Professor, minha turma pode ficar mais 30 minutos no laboratório?"></textarea>
                    <small class="form-contador" id="professor-contador">0/300 (mínimo 5)</small>
                </label>
                <p class="form-aviso">⚡ Urgente, com a aula acontecendo agora? Fale com o professor pessoalmente.</p>
                <p class="form-subtitulo">Problemas com o site, equipamentos ou computadores? Use o Suporte técnico. Limite de 5 mensagens por hora.</p>
                <button type="submit" class="btn-primario">Enviar mensagem</button>
            </form>
        <?php endif; ?>
        <div class="modal-acoes"><button type="button" class="btn-secundario" data-fechar>Fechar</button></div>
    </div>
</dialog>
<?php endif; ?>

<!-- modal: suporte técnico -->
<dialog id="dlg-suporte" class="modal" aria-labelledby="dlg-suporte-titulo">
    <div class="modal-corpo">
        <h2 id="dlg-suporte-titulo">Suporte técnico</h2>
        <?= renderPlantaoStatus($tecnicosDePlantao ?? []) ?>
        <?php if (($uidAtual ?? 0) > 0): ?>
            <form class="form-ajuda" method="post" action="suporte_enviar.php">
                <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">
                <input type="hidden" name="voltar" value="<?= e($paginaVoltar ?? 'home.php') ?>">
                <label>Assunto
                    <select name="assunto" required>
                        <?php foreach (ASSUNTOS_SUPORTE as $assunto):
                            if ($assunto === ASSUNTO_MAIS_ALUNOS && !in_array($perfilAjuda, ['Professor', 'Técnico'], true)) continue; ?>
                            <option data-dica="<?= e(DICAS_SUPORTE[$assunto] ?? '') ?>"><?= e($assunto) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <p class="form-dica" id="suporte-dica" aria-live="polite"><?= e(DICAS_SUPORTE[ASSUNTOS_SUPORTE[0]] ?? '') ?></p>
                <div id="suporte-alunos" hidden>
                    <label>Quantidade de alunos
                        <input type="number" name="alunos_qtd" id="suporte-qtd" min="<?= CAPACIDADE_LAB + 1 ?>" max="50" step="1" inputmode="numeric" placeholder="Ex.: 35 (de 33 a 50)" disabled>
                    </label>
                    <input type="hidden" name="contexto" id="suporte-contexto" disabled>
                    <p class="form-aviso">Cada laboratório comporta até <?= CAPACIDADE_LAB ?> alunos. Os técnicos analisam o pedido e respondem antes de liberar.</p>
                </div>
                <label><span id="suporte-rotulo">Descrição</span>
                    <textarea name="descricao" id="suporte-descricao" rows="4" minlength="10" maxlength="500" required placeholder="Descreva o que aconteceu: onde, quando e o que você esperava que acontecesse."></textarea>
                    <small class="form-contador" id="suporte-contador">0/500 (mínimo 10)</small>
                </label>
                <p class="form-aviso">🔒 Não escreva senhas nem dados pessoais: todos os técnicos leem o pedido.</p>
                <?php if (($perfilAjuda ?? '') === 'Técnico'): ?>
                    <p class="form-aviso">🧪 Você é técnico: os outros técnicos serão avisados e o pedido aparece em “Chamados” (serve também para testar o sistema).</p>
                <?php endif; ?>
                <?php if (!empty($tecnicosDePlantao)): ?>
                    <p class="form-aviso">⚡ Urgente, com a aula acontecendo agora? Procure o técnico de plantão pessoalmente.</p>
                <?php endif; ?>
                <p class="form-subtitulo"><?= ($perfilAjuda ?? '') === 'Técnico' ? 'Os outros técnicos recebem' : 'Todos os técnicos recebem' ?> um aviso no sino 🔔 assim que você enviar, e você é avisado quando alguém assumir o pedido. Limite de 5 pedidos por hora.</p>
                <button type="submit" class="btn-primario">Enviar pedido</button>
            </form>
        <?php else: ?>
            <p class="form-subtitulo">Como visitante você não tem conta, então não dá para enviar pedidos aos técnicos. Veja as respostas mais comuns:</p>
            <div class="ajuda-topicos">
                <?php foreach ($perguntasVisitante as $t): ?>
                    <details class="topico">
                        <summary>
                            <span aria-hidden="true">❓</span>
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
            <p class="form-subtitulo">Precisa falar com um técnico? Entre na sua conta e use o Suporte técnico.</p>
            <p><a class="btn-primario" href="logout.php">Entrar ou criar conta</a></p>
        <?php endif; ?>
        <div class="modal-acoes"><button type="button" class="btn-secundario" data-fechar>Fechar</button></div>
    </div>
</dialog>
<script src="js/suporte.js" defer></script>
