<?php
/* chamados.php - chamados de suporte técnico (só técnico): lista, assumir, resolver e responder pedidos de 32+ alunos. */

require __DIR__ . '/init.php';

if (!function_exists('ehTecnico')) {
    function ehTecnico(): bool { return perfilAtual() === 'Técnico'; }
}
exigirPermissao(ehTecnico());   // só técnico
require __DIR__ . '/logica/agenda_dados.php';
require_once __DIR__ . '/logica/usuarios.php';       // decisões sobre contas suspensas
require_once __DIR__ . '/logica/diario_dados.php';   // registrarDiario()

const SOLUCAO_MIN = 5;      // caracteres mínimos da solução
const SOLUCAO_MAX = 1000;   // mesmo limite da coluna chamados_suporte.solucao

/* ações: assumir / resolver */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $responder = function (string $mensagem, bool $erro = false): void {
        avisar($mensagem, $erro);
        header('Location: chamados.php');
        exit;
    };
    if (!csrfValido($_POST['csrf'] ?? null)) $responder('Não deu pra concluir. Recarregue a página e tente de novo.', true);

    $id   = (int)($_POST['id'] ?? 0);
    $acao = $_POST['acao'] ?? '';
    $uid  = (int)($_SESSION['uid'] ?? 0);
    if ($id <= 0 || $uid <= 0 || !in_array($acao, ['assumir', 'resolver', 'sus_reativar', 'sus_manter', 'sus_excluir', 'm32_aceitar', 'm32_recusar'], true)) $responder('Pedido ou ação inválidos.', true);

    try {
        /* chamado de suspensão: reativar, manter ou excluir */
        if (in_array($acao, ['sus_reativar', 'sus_manter', 'sus_excluir'], true)) {
            $c = chamadoPorId($id);
            if (!$c || ($c['tipo'] ?? '') !== 'suspensao') $responder('Esse chamado não é de suspensão de conta.', true);
            if ($c['status'] === 'Resolvido') $responder('Esse chamado já foi decidido.', true);

            $alvoId = (int)$c['usuario_id'];
            $alvo = usuarioPorId($alvoId);
            if (!$alvo) $responder('Essa conta já não existe.', true);
            if (empty($alvo['suspensa_em'])) {   // reativada por outro caminho (ou o prazo acabou): só fecha o chamado
                resolverChamado($id, $uid, usuarioNome(), 'A conta já não estava suspensa quando o chamado foi decidido.');
                $responder('A conta de ' . $alvo['nome'] . ' já não está suspensa. Chamado encerrado.', true);
            }
            if (!empty($alvo['suspensa_ate'])) $responder('A suspensão de ' . $alvo['nome'] . ' já foi decidida (mantida).', true);

            if ($acao === 'sus_reativar') {
                if (!reativarConta($alvoId, $uid)) $responder('Não foi possível reativar: a conta mudou. Recarregue a página.', true);
                notificar($alvoId, 'conta', 'Conta reativada', 'A coordenação analisou a sua explicação e reativou a sua conta. Você já pode usar o LabSchedule normalmente.', 'home.php', 'reativada:' . time());
                resolverChamado($id, $uid, usuarioNome(), 'Conta reativada: a pessoa voltou a ter acesso total ao site.');
                registrarDiario('Conta reativada: ' . $alvo['nome'] . ' (' . $alvo['perfil'] . ').');
                $responder('Conta de ' . $alvo['nome'] . ' reativada. Ela já tem acesso total ao site.');
            }

            if ($acao === 'sus_manter') {
                $r = manterSuspensao($alvoId, $uid);   // lê o histórico: 7 dias; em reincidência, 30 dias; depois, exclusão
                if ($r['exclusao']) $responder($alvo['nome'] . ' já teve 2 suspensões mantidas. Pela regra de reincidência, o próximo passo é excluir a conta.', true);
                if (!$r['ok']) $responder('Não foi possível manter a suspensão: a conta mudou. Recarregue a página.', true);
                $ate = date('d/m/Y \\à\\s H:i', strtotime($r['ate']));
                notificar($alvoId, 'conta', 'Suspensão mantida',
                    'A coordenação analisou a sua explicação e manteve a suspensão por ' . $r['dias'] . ' dias. O acesso volta sozinho em ' . $ate . '. Em reincidência, a próxima suspensão é maior e, depois, a conta é excluída.',
                    'conta_suspensa.php', 'suspensao-mantida:' . time());
                resolverChamado($id, $uid, usuarioNome(), 'Suspensão mantida por ' . $r['dias'] . ' dias (até ' . $ate . ').');
                registrarDiario('Conta com suspensão mantida por ' . $r['dias'] . ' dias: ' . $alvo['nome'] . ' (' . $alvo['perfil'] . ').');
                $responder('Suspensão de ' . $alvo['nome'] . ' mantida por ' . $r['dias'] . ' dias. O acesso volta sozinho em ' . $ate . '.');
            }

            // sus_excluir
            if ($alvo['perfil'] === 'Técnico') $responder('Conta de técnico só sai por pedido + aprovação de outro técnico, em Gerenciar perfis.', true);
            registrarDiario('Conta excluída após suspensão: ' . $alvo['nome'] . ' (' . $alvo['perfil'] . ').');
            excluirUsuario($alvoId);   // o chamado dela some junto (ON DELETE CASCADE); o registro fica no Diário dos técnicos
            $responder('Conta de ' . $alvo['nome'] . ' excluída.');
        }

        /* pedido de agendamento para 32+ alunos: aceitar (continua Pendente até o professor confirmar) ou recusar (Cancelado) */
        if (in_array($acao, ['m32_aceitar', 'm32_recusar'], true)) {
            $c = chamadoPorId($id);
            if (!$c || ($c['tipo'] ?? '') !== 'mais32') $responder('Esse chamado não é um pedido de agendamento para 32+ alunos.', true);
            if ($c['status'] === 'Resolvido') $responder('Esse pedido já foi respondido.', true);
            if ((int)$c['usuario_id'] === $uid) $responder('Você não pode responder ao seu próprio pedido: outro técnico precisa decidir.', true);

            if ($acao === 'm32_aceitar') {
                $r = aceitarPedidoMais32($id, $uid, usuarioNome());
                if (!$r['ok']) $responder($r['msg'], true);
                registrarDiario('Pedido de 32+ alunos aceito: ' . $r['resumo'] . '. Pendente até o professor confirmar o uso.');
                $responder('Pedido #' . $id . ' aceito: ' . $r['n'] . ' dia(s) aceito(s). Quem pediu foi avisado e precisa confirmar o uso do laboratório.');
            }

            $motivo = mb_substr(trim((string)preg_replace('/\s+/u', ' ', (string)($_POST['motivo'] ?? ''))), 0, 300);
            $r = recusarPedidoMais32($id, $uid, usuarioNome(), $motivo);
            if (!$r['ok']) $responder($r['msg'], true);
            registrarDiario('Pedido de 32+ alunos recusado: ' . $r['resumo'] . '. Dias cancelados.');
            $responder('Pedido #' . $id . ' recusado: ' . $r['n'] . ' dia(s) cancelado(s) e horário de volta na Agenda. Quem pediu foi avisado.');
        }

        if (($acao === 'assumir' || $acao === 'resolver') && (chamadoPorId($id)['tipo'] ?? '') === 'mais32') {
            $responder('Pedidos de 32+ alunos são respondidos com “Aceitar” ou “Recusar”.', true);
        }

        if ($acao === 'assumir') {
            $ok = assumirChamado($id, $uid, usuarioNome());
            $responder($ok ? 'Você assumiu o pedido #' . $id . '. Quem pediu foi avisado.' : 'Esse pedido já foi assumido por outro técnico.', !$ok);
        }

        $solucao = trim((string)preg_replace('/[ \t]+/', ' ', (string)($_POST['solucao'] ?? '')));
        if (mb_strlen($solucao) < SOLUCAO_MIN) $responder('Escreva a solução antes de resolver o pedido #' . $id . ' (mínimo ' . SOLUCAO_MIN . ' caracteres).', true);
        if (mb_strlen($solucao) > SOLUCAO_MAX) $responder('A solução passou de ' . SOLUCAO_MAX . ' caracteres. Resuma um pouco.', true);

        $ok = resolverChamado($id, $uid, usuarioNome(), $solucao);
        $responder($ok ? 'Pedido #' . $id . ' resolvido. A solução ficou guardada no chamado.' : 'Esse pedido já estava resolvido.', !$ok);
    } catch (Throwable $e) {
        error_log('LabSchedule chamados: ' . $e->getMessage());
        $responder('Não consegui salvar: o banco de dados está fora do ar.', true);
    }
}

$bancoOk    = bancoDisponivel();
$chamados   = $bancoOk ? listarChamados() : [];
$resolvidos = $bancoOk ? listarChamadosResolvidos() : [];
$abertos    = count(array_filter($chamados, fn ($c) => $c['status'] === 'Aberto'));
$emAtend    = count(array_filter($chamados, fn ($c) => $c['status'] === 'Em atendimento'));
$classeStatus = ['Aberto' => 'aberto', 'Em atendimento' => 'atendimento', 'Resolvido' => 'resolvido'];

// dados que o JS joga dentro do modal ao clicar no chamado
function dadosDoChamado(array $c, array $classeStatus): array
{
    $suspensao = ($c['tipo'] ?? 'suporte') === 'suspensao';
    $sus = ['sus_decidivel' => false, 'sus_pode_manter' => false, 'sus_manter_rotulo' => '', 'sus_situacao' => '', 'sus_motivo' => '',
            'sus_por' => '', 'sus_quando' => '', 'sus_historico' => '', 'sus_regra' => ''];
    if ($suspensao) {
        $aberta = $c['status'] !== 'Resolvido' && !empty($c['conta_suspensa_em']);
        $decidivel = $aberta && empty($c['conta_suspensa_ate']);
        $sus['sus_decidivel'] = $decidivel;
        $sus['sus_motivo']    = (string)($c['conta_motivo'] ?? '');
        $sus['sus_por']       = !empty($c['conta_suspensa_em']) ? (($c['conta_suspensa_por_nome'] ?? '') !== '' ? $c['conta_suspensa_por_nome'] : 'Sistema (automática)') : '';
        $sus['sus_quando']    = !empty($c['conta_suspensa_em']) ? date('d/m/Y H:i', strtotime($c['conta_suspensa_em'])) : '';
        if ($c['status'] === 'Resolvido')            $sus['sus_situacao'] = 'Chamado decidido.';
        elseif (empty($c['conta_suspensa_em']))      $sus['sus_situacao'] = 'A conta não está mais suspensa.';
        elseif (!empty($c['conta_suspensa_ate']))    $sus['sus_situacao'] = 'Suspensão mantida até ' . date('d/m/Y H:i', strtotime($c['conta_suspensa_ate'])) . '.';
        else                                         $sus['sus_situacao'] = 'Suspensa, aguardando a decisão da coordenação.';
        if ($decidivel) {
            $pena = penalidadeSuspensao((int)$c['usuario_id']);   // lê o histórico de suspensões da pessoa
            $hist = historicoSuspensoesMantidas((int)$c['usuario_id']);
            $sus['sus_historico']     = $hist ? count($hist) . ' suspensão(ões) mantida(s) antes: ' . implode('; ', $hist) . '.' : 'Nenhuma suspensão mantida antes: é a primeira.';
            $sus['sus_pode_manter']   = !$pena['exclusao'];
            $sus['sus_manter_rotulo'] = $pena['exclusao'] ? 'Manter suspensão (indisponível)' : 'Manter suspensão (' . $pena['dias'] . ' dias)';
            $sus['sus_regra']         = $pena['exclusao']
                ? 'Nova reincidência: a regra é excluir a conta (a opção de manter a suspensão não está mais disponível).'
                : ($pena['mantidas'] === 0 ? 'Primeira vez: a suspensão fica por 7 dias.' : 'Reincidência: a suspensão fica por 30 dias.');
        }
    }
    // pedido de agendamento para 32+ alunos: mostra os dias pedidos e libera aceitar/recusar enquanto houver dia pendente
    $mais32 = ($c['tipo'] ?? 'suporte') === 'mais32';
    $m32 = ['m32_decidivel' => false, 'm32_detalhe' => '', 'm32_aviso' => '', 'm32_justificativa' => ''];
    if ($mais32) {
        $dias = reservasDoPedidoMais32((int)$c['id']);
        $linhasDias = [];
        $pendentesDias = 0;
        foreach ($dias as $d) {
            if ($d['confirmacao'] === 'Cancelado')   $sit = 'Cancelado';
            elseif ($d['confirmacao'] === 'Pendente' && !empty($d['mais32_aceito'])) $sit = 'Aceito, aguardando o professor confirmar';
            elseif ($d['confirmacao'] === 'Pendente') { $sit = 'Pendente'; $pendentesDias++; }
            elseif (!empty($d['checkout_em']))       $sit = 'Concluído';
            elseif (!empty($d['checkin_em']))        $sit = 'Em uso';
            else                                     $sit = 'Aguardando check-in';
            $equipDia = $d['equip'] ? ' · equip.: ' . implode(', ', $d['equip']) : '';
            $linhasDias[] = quandoReserva($d['data'], $d['periodo']) . ' · ' . nomeLabPorSlug($d['lab_slug']) . ' · turma ' . $d['turma'] . $equipDia . ' — ' . $sit;
        }
        $m32['m32_detalhe'] = $linhasDias ? implode("\n", $linhasDias) : 'Os dias deste pedido não foram encontrados.';
        $m32['m32_justificativa'] = (string)($dias[0]['justificativa'] ?? '');
        $meuPedido = (int)$c['usuario_id'] === (int)($_SESSION['uid'] ?? 0);
        $m32['m32_decidivel'] = $c['status'] !== 'Resolvido' && $pendentesDias > 0 && !$meuPedido;
        if ($c['status'] !== 'Resolvido' && $meuPedido) $m32['m32_aviso'] = 'Este pedido é seu: outro técnico precisa aceitar ou recusar.';
        elseif ($c['status'] !== 'Resolvido' && $pendentesDias === 0) $m32['m32_aviso'] = 'Nenhum dia pendente neste pedido.';
    }
    return $sus + $m32 + [
        'tipo'            => $suspensao ? 'suspensao' : ($mais32 ? 'mais32' : 'suporte'),
        'rotulo_descricao' => $suspensao ? 'Explicação da pessoa' : ($mais32 ? 'Justificativa do pedido' : 'Problema descrito'),
        'id'         => (int)$c['id'],
        'status'     => $c['status'],
        'classe'     => $classeStatus[$c['status']] ?? 'aberto',
        'assunto'    => $c['assunto'],
        'descricao'  => ($suspensao && !empty($c['conta_resposta'])) ? $c['conta_resposta'] : (($mais32 && $m32['m32_justificativa'] !== '') ? $m32['m32_justificativa'] : $c['descricao']),
        'quem'       => $c['solicitante'],
        'perfil'     => $c['solicitante_perfil'] . (!empty($c['solicitante_turma']) ? ' · ' . $c['solicitante_turma'] : ''),
        'aberto_em'  => date('d/m/Y H:i', strtotime($c['criado_em'])),
        'tecnico'    => $c['tecnico_nome'] ?? '',
        'atendido'   => !empty($c['atendido_em']) ? date('d/m/Y H:i', strtotime($c['atendido_em'])) : '',
        'resolvido'  => !empty($c['resolvido_em']) ? date('d/m/Y H:i', strtotime($c['resolvido_em'])) : '',
        'solucao'    => $c['solucao'] ?? '',
    ];
}
$dadosChamados = [];
foreach (array_merge($chamados, $resolvidos) as $c) $dadosChamados[(int)$c['id']] = dadosDoChamado($c, $classeStatus);

$paginaAtual = 'chamados';
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<?php require __DIR__ . '/componentes/icones.php'; ?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Chamados de suporte — LabSchedule Academy</title>
    <link rel="stylesheet" href="css/fixos.css">
    <link rel="stylesheet" href="css/equip.css">
    <link rel="stylesheet" href="css/meus_agendamentos.css">
    <link rel="stylesheet" href="css/chamados.css">
</head>
<body>
<?php require __DIR__ . '/nav.php'; ?>

<main class="conteudo" id="chamados-main" data-versao="<?= e(chamadosVersao()) ?>">
    <div class="conteudo-cabecalho">
        <div>
            <h1>Chamados de suporte</h1>
            <p>Pedidos feitos em Ajuda → Suporte técnico, em “Solicitar suporte” na tela de login e pedidos de agendamento para 32+ alunos. <strong><?= $abertos ?></strong> esperando, <strong><?= $emAtend ?></strong> em atendimento. Clique em um chamado para ver os detalhes.</p>
        </div>
    </div>

    <?php if (!$bancoOk): ?>
        <p class="aviso-banco">O banco de dados está fora do ar: não dá para ver nem atender os pedidos agora.</p>
    <?php endif; ?>

    <div class="abas" role="tablist" aria-label="Chamados">
        <button type="button" class="aba ativa" role="tab" id="aba-ativos" aria-controls="painel-ativos" aria-selected="true" data-aba="ativos">
            Em aberto <span class="aba-total"><?= count($chamados) ?></span>
        </button>
        <button type="button" class="aba" role="tab" id="aba-resolvidos" aria-controls="painel-resolvidos" aria-selected="false" data-aba="resolvidos">
            Resolvidos <span class="aba-total"><?= count($resolvidos) ?></span>
        </button>
    </div>

    <?php
    // linhas de uma lista de chamados (a linha toda é clicável e abre o detalhe)
    $linhas = function (array $lista, bool $resolvido) use ($classeStatus): void {
        foreach ($lista as $c): ?>
            <tr class="chamado-linha" tabindex="0" role="button" data-chamado="<?= (int)$c['id'] ?>"
                aria-label="Abrir o chamado número <?= (int)$c['id'] ?>: <?= e($c['assunto']) ?>">
                <td><?= (int)$c['id'] ?></td>
                <td>
                    <?= e(date('d/m H:i', strtotime($resolvido && !empty($c['resolvido_em']) ? $c['resolvido_em'] : $c['criado_em']))) ?>
                    <small><?= $resolvido ? 'resolvido ' : '' ?><?= e(tempoRelativo($resolvido && !empty($c['resolvido_em']) ? $c['resolvido_em'] : $c['criado_em'])) ?></small>
                </td>
                <td>
                    <strong><?= e($c['solicitante']) ?></strong>
                    <small><?= e($c['solicitante_perfil']) ?><?= !empty($c['solicitante_turma']) ? ' · ' . e($c['solicitante_turma']) : '' ?></small>
                </td>
                <td class="chamado-texto">
                    <strong><?= e($c['assunto']) ?></strong>
                    <span><?= e($c['descricao']) ?></span>
                </td>
                <td>
                    <span class="selo selo-chamado-<?= e($classeStatus[$c['status']] ?? 'aberto') ?>"><?= e($c['status']) ?></span>
                    <?php if (!empty($c['tecnico_nome'])): ?><small>por <?= e($c['tecnico_nome']) ?></small><?php endif; ?>
                </td>
                <td class="chamado-abrir" aria-hidden="true">Ver ›</td>
            </tr>
        <?php endforeach;
    };
    ?>

    <!-- em aberto -->
    <section class="cartao" id="painel-ativos" role="tabpanel" aria-labelledby="aba-ativos">
        <?php if (!$chamados): ?>
            <p class="chamados-vazio">Nenhum pedido de suporte em aberto. 🎉</p>
        <?php else: ?>
            <div class="tabela-rolagem">
                <table class="tabela-equip tabela-chamados">
                    <thead>
                        <tr><th>#</th><th>Quando</th><th>Quem pediu</th><th>Assunto e descrição</th><th>Status</th><th></th></tr>
                    </thead>
                    <tbody><?php $linhas($chamados, false); ?></tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <!-- resolvidos -->
    <section class="cartao" id="painel-resolvidos" role="tabpanel" aria-labelledby="aba-resolvidos" hidden>
        <?php if (!$resolvidos): ?>
            <p class="chamados-vazio">Nenhum chamado resolvido ainda.</p>
        <?php else: ?>
            <div class="tabela-rolagem">
                <table class="tabela-equip tabela-chamados">
                    <thead>
                        <tr><th>#</th><th>Resolvido</th><th>Quem pediu</th><th>Assunto e descrição</th><th>Status</th><th></th></tr>
                    </thead>
                    <tbody><?php $linhas($resolvidos, true); ?></tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <?php renderRodape(); ?>
</main>

<!-- modal: detalhe do chamado -->
<dialog id="dlg-chamado" class="modal modal-largo" aria-labelledby="dlg-chamado-titulo">
    <div class="modal-corpo">
        <h2 id="dlg-chamado-titulo">Chamado <span data-c="id"></span></h2>
        <p class="modal-data"><span class="selo" data-c="status"></span> <span data-c="aberto_em"></span></p>

        <dl class="chamado-detalhe">
            <dt>Quem abriu</dt>
            <dd><strong data-c="quem"></strong> <small data-c="perfil"></small></dd>
            <dt>Assunto</dt>
            <dd data-c="assunto"></dd>
            <dt data-c="rotulo_descricao">Problema descrito</dt>
            <dd class="chamado-descricao" data-c="descricao"></dd>
            <dt data-bloco="tecnico">Técnico responsável</dt>
            <dd data-bloco="tecnico"><span data-c="tecnico"></span> <small data-c="atendido"></small></dd>
            <dt data-bloco="solucao">Solução <small data-c="resolvido"></small></dt>
            <dd class="chamado-descricao" data-bloco="solucao" data-c="solucao"></dd>
        </dl>

        <!-- suspensão de conta: as 3 opções da decisão -->
        <div data-bloco="suspensao" class="chamado-suspensao" hidden>
            <dl class="chamado-detalhe">
                <dt>Situação da conta</dt>
                <dd data-c="sus_situacao"></dd>
                <dt>Motivo da suspensão</dt>
                <dd class="chamado-descricao" data-c="sus_motivo"></dd>
                <dt>Suspensa por</dt>
                <dd><span data-c="sus_por"></span> <small data-c="sus_quando"></small></dd>
                <dt data-bloco="suspensao-acoes">Reincidência (lida do histórico)</dt>
                <dd data-bloco="suspensao-acoes" data-c="sus_historico"></dd>
                <dt data-bloco="suspensao-acoes">Se mantiver a suspensão</dt>
                <dd data-bloco="suspensao-acoes" data-c="sus_regra"></dd>
            </dl>

            <div data-bloco="suspensao-acoes" class="chamado-opcoes">
                <p class="texto-suave">Escolha uma das 3 opções:</p>
                <form method="post" action="chamados.php" class="chamado-opcao">
                    <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">
                    <input type="hidden" name="id" value="" data-campo-id>
                    <button class="btn-primario" name="acao" value="sus_reativar">Reativar conta</button>
                    <small>A pessoa volta a ter acesso total ao site.</small>
                </form>
                <form method="post" action="chamados.php" class="chamado-opcao">
                    <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">
                    <input type="hidden" name="id" value="" data-campo-id>
                    <button class="btn-secundario" name="acao" value="sus_manter" data-botao-manter data-c="sus_manter_rotulo">Manter suspensão</button>
                    <small>7 dias; em reincidência, 30 dias; em nova reincidência, exclusão.</small>
                </form>
                <div class="chamado-opcao">
                    <button type="button" class="btn-secundario btn-perigo" data-mostrar-exclusao>Excluir conta</button>
                    <form method="post" action="chamados.php" class="chamado-exclusao" data-form-exclusao hidden>
                        <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">
                        <input type="hidden" name="id" value="" data-campo-id>
                        <p>A conta e tudo ligado a ela serão apagados. Não dá para desfazer.</p>
                        <button class="btn-primario btn-perigo-solido" name="acao" value="sus_excluir">Confirmar exclusão</button>
                    </form>
                </div>
            </div>
        </div>

        <!-- pedido de agendamento para 32+ alunos: aceitar ou recusar -->
        <div data-bloco="mais32" class="chamado-suspensao" hidden>
            <dl class="chamado-detalhe">
                <dt>Agendamento pedido</dt>
                <dd class="chamado-descricao" data-c="m32_detalhe"></dd>
            </dl>
            <p class="texto-suave" data-c="m32_aviso"></p>

            <div data-bloco="mais32-acoes" class="chamado-opcoes">
                <p class="texto-suave">Escolha uma das 2 opções:</p>
                <form method="post" action="chamados.php" class="chamado-opcao">
                    <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">
                    <input type="hidden" name="id" value="" data-campo-id>
                    <button class="btn-primario" name="acao" value="m32_aceitar">Aceitar pedido</button>
                    <small>Quem pediu é avisado e o agendamento continua Pendente até a pessoa confirmar o uso.</small>
                </form>
                <div class="chamado-opcao">
                    <button type="button" class="btn-secundario btn-perigo" data-mostrar-recusa>Recusar pedido</button>
                    <form method="post" action="chamados.php" class="chamado-exclusao" data-form-recusa hidden>
                        <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">
                        <input type="hidden" name="id" value="" data-campo-id>
                        <label>Motivo da recusa <small>(opcional, quem pediu recebe)</small>
                            <textarea name="motivo" rows="3" maxlength="300" placeholder="Ex.: o laboratório não comporta mais de 32 alunos nesse dia."></textarea>
                        </label>
                        <p>Os dias ficam Cancelados e o horário volta para a Agenda.</p>
                        <button class="btn-primario btn-perigo-solido" name="acao" value="m32_recusar">Confirmar recusa</button>
                    </form>
                </div>
            </div>
        </div>

        <!-- assumir -->
        <form method="post" action="chamados.php" data-bloco="assumir" class="chamado-assumir">
            <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">
            <input type="hidden" name="id" value="" data-campo-id>
            <button class="btn-primario" name="acao" value="assumir">Assumir este chamado</button>
        </form>

        <!-- resolver -->
        <div data-bloco="resolver">
            <button type="button" class="btn-secundario" data-mostrar-solucao>Resolvido</button>
            <form method="post" action="chamados.php" class="chamado-solucao" data-form-solucao hidden>
                <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">
                <input type="hidden" name="id" value="" data-campo-id>
                <label>O que foi feito para resolver?
                    <textarea name="solucao" rows="4" minlength="<?= SOLUCAO_MIN ?>" maxlength="<?= SOLUCAO_MAX ?>" required
                              placeholder="Descreva a solução aplicada. Ela fica guardada dentro do chamado."></textarea>
                </label>
                <div class="chamado-solucao-acoes">
                    <button type="submit" class="btn-primario" name="acao" value="resolver">Confirmar solução</button>
                </div>
            </form>
        </div>

        <div class="modal-acoes"><button type="button" class="btn-secundario" data-fechar>Fechar</button></div>
    </div>
</dialog>
<script type="application/json" id="chamados-json"><?= json_encode($dadosChamados, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
<script src="js/chamados.js" defer></script>
</body>
</html>
