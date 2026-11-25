<?php
/* gerenciar_perfis.php - o técnico gerencia contas: turma, exclusão, novos técnicos e pedidos de acesso. */

require __DIR__ . '/init.php';

exigirPermissao(ehTecnico());   // só técnico
require_once __DIR__ . '/logica/usuarios.php';
require_once __DIR__ . '/logica/diario_dados.php';
require_once __DIR__ . '/logica/notificacoes_dados.php';
require_once __DIR__ . '/logica/fotos_semente.php';   // fotoUrlDoUsuario(): foto de cada conta (inclusive a de origem dos técnicos fixos)

$uidAtual = (int)($_SESSION['uid'] ?? 0);

/* ações */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $responder = function (string $mensagem, bool $erro = false): void {
        avisar($mensagem, $erro);
        header('Location: gerenciar_perfis.php');
        exit;
    };
    if (!csrfValido($_POST['csrf'] ?? null)) $responder('Não deu pra concluir. Recarregue a página e tente de novo.', true);
    $acao = $_POST['acao'] ?? '';
    $id   = (int)($_POST['id'] ?? 0);

    try {
        if ($acao === 'criar_tecnico') {
            $nome   = mb_substr(limparTexto((string)($_POST['nome'] ?? '')), 0, 100);
            $email  = trim((string)($_POST['email'] ?? ''));
            $senha  = (string)($_POST['senha'] ?? '');
            $senha2 = (string)($_POST['senha2'] ?? '');

            if (mb_strlen($nome) < 2)                       $responder('O nome precisa ter pelo menos 2 caracteres.', true);
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $responder('Informe um endereço de e-mail válido.', true);
            if (mb_strlen($senha) < 8)                      $responder('A senha precisa de pelo menos 8 caracteres.', true);
            if ($senha !== $senha2)                         $responder('As senhas não são iguais. Tenta de novo?', true);
            if (emailEmUso($email))                         $responder('Já existe uma conta com esse e-mail.', true);

            $novoId = criarUsuario(['nome' => $nome, 'email' => $email, 'senha' => $senha, 'perfil' => 'Técnico']);
            // a senha foi definida por outro técnico: o sino do novo técnico já avisa para ele trocar
            notificar($novoId, 'conta', 'Troque a sua senha',
                'Sua senha foi criada por outro técnico. Por segurança, recomendamos criar uma só sua, mas a escolha é sua: abra este aviso para trocar a senha ou manter a atual.',
                'alterar_senha.php', AVISO_TROCAR_SENHA);
            registrarDiario('Nova conta de técnico criada: ' . $nome . '.');
            $responder('Conta de técnico criada para ' . $nome . '. Para entrar, ele usa o e-mail, a senha e o token de acesso da coordenação.');
        }

        /* pedido de ajuda para entrar */
        if ($acao === 'atender_acesso') {
            $sol = solicitacaoAcessoPorId((int)($_POST['solicitacao'] ?? 0));
            if (!$sol || !atenderSolicitacaoAcesso((int)$sol['id'], $uidAtual)) $responder('Esse pedido já foi atendido.', true);
            registrarDiario('Pedido de suporte da tela de login atendido (' . (ROTULOS_SOLICITACAO_ACESSO[$sol['tipo']] ?? $sol['tipo']) . ').');
            $responder('Pedido marcado como atendido.');
        }

        // as ações abaixo mexem numa conta que já existe
        $alvo = $id > 0 ? usuarioPorId($id) : null;
        if (!$alvo) $responder('Essa conta já não existe.', true);

        if ($acao === 'turma') {
            if ($alvo['perfil'] !== 'Aluno') $responder('Só alunos têm turma.', true);
            $turma = turmaPorCodigo((string)($_POST['turma'] ?? ''));
            if (!$turma) $responder('Escolha uma turma que já existe.', true);
            if ((int)$alvo['turma_id'] === (int)$turma['id']) $responder($alvo['nome'] . ' já está na turma ' . $turma['codigo_turma'] . '.', true);

            atualizarUsuario($id, ['turma_id' => (int)$turma['id']]);
            notificar($id, 'conta', 'Turma atualizada', 'Um técnico mudou a sua turma para ' . $turma['codigo_turma'] . '. Entre de novo para ver as mudanças.');
            registrarDiario('Turma de ' . $alvo['nome'] . ' alterada para ' . $turma['codigo_turma'] . '.');
            $responder('Turma de ' . $alvo['nome'] . ' alterada para ' . $turma['codigo_turma'] . '.');
        }

        /* conta bloqueada por 3 tentativas erradas */
        if ($acao === 'liberar_conta') {
            if (!liberarContaLogin($alvo['email'])) $responder($alvo['nome'] . ' não está bloqueada.', true);
            $sid = (int)($_POST['solicitacao'] ?? 0);
            if ($sid > 0) atenderSolicitacaoAcesso($sid, $uidAtual);
            notificar($id, 'conta', 'Conta liberada', 'Um técnico liberou o seu acesso: você já pode entrar. Se esqueceu a senha, use “Esqueci minha senha” na tela de entrada.');
            registrarDiario('Conta liberada após bloqueio por tentativas de login: ' . $alvo['nome'] . '.');
            $responder('Conta de ' . $alvo['nome'] . ' liberada. Ela já pode entrar.');
        }

        /* suspensão de conta (termos, item 11) */
        if ($acao === 'suspender') {
            if ($id === $uidAtual) $responder('Você não pode suspender a sua própria conta.', true);
            if ($alvo['perfil'] === 'Técnico') $responder('Contas de técnico não são suspensas por aqui: use o pedido de exclusão, que outro técnico aprova.', true);
            if (!empty($alvo['suspensa_em'])) $responder('A conta de ' . $alvo['nome'] . ' já está suspensa.', true);
            $motivo = mb_substr(limparTexto((string)($_POST['motivo'] ?? '')), 0, SUSPENSAO_MOTIVO_MAX);
            if (mb_strlen($motivo) < SUSPENSAO_MOTIVO_MIN) $responder('Explique o motivo da suspensão (mínimo de ' . SUSPENSAO_MOTIVO_MIN . ' caracteres): a pessoa vai ler esse texto.', true);
            if (!suspenderConta($id, $uidAtual, $motivo)) $responder('Não foi possível suspender: a conta mudou. Recarregue a página.', true);

            notificar($id, 'conta', 'Sua conta foi suspensa',
                'A coordenação suspendeu a sua conta (termos de uso, item 11). Motivo: ' . $motivo . ' Você tem o direito de se manifestar: toque aqui e envie a sua explicação.',
                'conta_suspensa.php', 'suspensao:' . time());
            registrarDiario('Conta suspensa: ' . $alvo['nome'] . ' (' . $alvo['perfil'] . ').');
            $responder('Conta de ' . $alvo['nome'] . ' suspensa. A pessoa foi avisada pelo sino e pode enviar uma explicação.');
        }

        if ($acao === 'reativar') {
            if (!reativarConta($id, $uidAtual)) $responder($alvo['nome'] . ' não está com a conta suspensa.', true);
            encerrarChamadosSuspensao($id, $uidAtual, usuarioNome(), 'Conta reativada em Gerenciar perfis: a pessoa voltou a ter acesso total ao site.');
            notificar($id, 'conta', 'Conta reativada', 'A coordenação reativou a sua conta. Você já pode usar o LabSchedule normalmente.', 'home.php', 'reativada:' . time());
            registrarDiario('Conta reativada: ' . $alvo['nome'] . ' (' . $alvo['perfil'] . ').');
            $responder('Conta de ' . $alvo['nome'] . ' reativada.');
        }

        /* exclusão de técnico */
        if (in_array($acao, ['excluir_tec_pedir', 'excluir_tec_cancelar', 'excluir_tec_aprovar'], true)) {
            if ($alvo['perfil'] !== 'Técnico') $responder('Esse fluxo é só para contas de técnico.', true);
            if ($id === $uidAtual) $responder('Você não pode pedir nem aprovar a exclusão da sua própria conta.', true);
            $pendentes = pedidosExclusaoPendentes();
            $pedido = $pendentes[$id] ?? null;

            if ($acao === 'excluir_tec_pedir') {
                if ($pedido) $responder('Já existe um pedido de exclusão para ' . $alvo['nome'] . '.', true);
                if (!solicitarExclusaoTecnico($id, $uidAtual)) $responder('Já existe um pedido de exclusão para ' . $alvo['nome'] . '.', true);
                registrarDiario('Pedido de exclusão da conta de técnico ' . $alvo['nome'] . ' (aguardando aprovação de outro técnico).');
                foreach (idsPorPerfil('Técnico') as $tid) {
                    if ($tid === $uidAtual || $tid === $id) continue;
                    notificar($tid, 'conta', 'Pedido de exclusão de técnico',
                        usuarioNome() . ' pediu para excluir a conta de ' . $alvo['nome'] . '. Em Gerenciar perfis, outro técnico precisa aprovar ou recusar.',
                        'gerenciar_perfis.php');
                }
                $responder('Pedido enviado. A conta de ' . $alvo['nome'] . ' só será excluída quando outro técnico aprovar.');
            }
            if (!$pedido) $responder('Não há pedido de exclusão pendente para ' . $alvo['nome'] . '.', true);

            if ($acao === 'excluir_tec_cancelar') {
                cancelarExclusaoTecnico($id);
                registrarDiario('Pedido de exclusão da conta de técnico ' . $alvo['nome'] . ' cancelado.');
                $responder('Pedido de exclusão de ' . $alvo['nome'] . ' cancelado.');
            }
            if ($acao === 'excluir_tec_aprovar') {
                if ((int)$pedido['solicitante_id'] === $uidAtual) $responder('Quem pediu a exclusão não pode aprová-la: precisa ser outro técnico.', true);
                if (!aprovarExclusaoTecnico($id, $uidAtual)) $responder('Não foi possível aprovar: o pedido já foi resolvido.', true);
                registrarDiario('Conta de técnico excluída: ' . $alvo['nome'] . ' (pedido de ' . $pedido['solicitante_nome'] . ', aprovado por ' . usuarioNome() . ').');
                $responder('Conta de ' . $alvo['nome'] . ' excluída.');
            }
        }

        if ($acao === 'excluir') {
            if ($id === $uidAtual) $responder('Você não pode excluir a sua própria conta.', true);
            if ($alvo['perfil'] === 'Técnico') $responder('Para excluir um técnico, um técnico pede e outro aprova.', true);
            excluirUsuario($id);
            registrarDiario('Conta excluída: ' . $alvo['nome'] . ' (' . $alvo['perfil'] . ').');
            $responder('Conta de ' . $alvo['nome'] . ' excluída.');
        }
    } catch (Throwable $e) {
        error_log('LabSchedule gerenciar_perfis: ' . $e->getMessage());
        $responder('Não consegui concluir: o banco de dados está fora do ar.', true);
    }
    $responder('Ação inválida.', true);
}

$bancoOk  = bancoDisponivel();
$pedidosExclusao = [];
$bloqueadas = [];     // [email => data do bloqueio]
$solicitacoes = [];   // pedidos de ajuda para entrar, em aberto
$usuarios = [];
$turmas   = [];
if ($bancoOk) {
    try { $usuarios = listarUsuarios(); $turmas = listarTurmas(); $pedidosExclusao = pedidosExclusaoPendentes(); $bloqueadas = contasBloqueadas(); $solicitacoes = solicitacoesAcessoAbertas(); }
    catch (Throwable $e) { error_log('LabSchedule gerenciar_perfis: ' . $e->getMessage()); $bancoOk = false; }
}
$total = ['Aluno' => 0, 'Professor' => 0, 'Técnico' => 0];
foreach ($usuarios as $u) { if (isset($total[$u['perfil']])) $total[$u['perfil']]++; }
$totalSuspensas = count(array_filter($usuarios, fn ($u) => !empty($u['suspensa_em'])));
$classePerfil = ['Aluno' => 'aluno', 'Professor' => 'professor', 'Técnico' => 'tecnico'];

$paginaAtual = '';
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<?php require __DIR__ . '/componentes/icones.php'; ?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Gerenciar perfis — LabSchedule Academy</title>
    <link rel="stylesheet" href="css/fixos.css">
    <link rel="stylesheet" href="css/equip.css">
    <link rel="stylesheet" href="css/gerenciar_perfis.css?v=2">
</head>
<body>
<?php require __DIR__ . '/nav.php'; ?>

<main class="conteudo">
    <div class="conteudo-cabecalho">
        <div>
            <h1>Gerenciar perfis</h1>
            <p>Veja todas as contas criadas. Alunos podem trocar de turma; contas de aluno e professor podem ser suspensas (com o motivo explicado pelo sino) ou excluídas; para excluir um técnico, um técnico pede e outro aprova; e você pode criar novas contas de técnico.</p>
        </div>
        <button type="button" class="btn-primario" data-abrir="dlg-novo-tecnico" <?= $bancoOk ? '' : 'disabled' ?>>+ Novo técnico</button>
    </div>

    <?php if (!$bancoOk): ?>
        <p class="aviso-banco">O banco de dados está fora do ar: não dá para ver nem alterar as contas agora.</p>
    <?php endif; ?>

    <section class="perfis-resumo" aria-label="Resumo das contas">
        <div class="perfis-resumo-item"><strong><?= count($usuarios) ?></strong><span>Contas</span></div>
        <div class="perfis-resumo-item"><strong><?= $total['Aluno'] ?></strong><span>Alunos</span></div>
        <div class="perfis-resumo-item"><strong><?= $total['Professor'] ?></strong><span>Professores</span></div>
        <div class="perfis-resumo-item"><strong><?= $total['Técnico'] ?></strong><span>Técnicos</span></div>
        <div class="perfis-resumo-item<?= $bloqueadas ? ' perfis-resumo-alerta' : '' ?>"><strong><?= count($bloqueadas) ?></strong><span>Bloqueadas</span></div>
        <div class="perfis-resumo-item<?= $totalSuspensas ? ' perfis-resumo-alerta' : '' ?>"><strong><?= $totalSuspensas ?></strong><span>Suspensas</span></div>
    </section>

    <?php if ($solicitacoes): ?>
    <section class="cartao perfis-acessos" aria-label="Pedidos de suporte da tela de login">
        <h2>Pedidos de suporte da tela de login <span class="perfis-acessos-qtd"><?= count($solicitacoes) ?></span></h2>
        <p class="texto-suave">Feitos na tela de login por quem não consegue entrar, tem dúvida sobre os termos ou encontrou um problema no site. Fale com a pessoa pelo contato informado e, para liberar uma conta bloqueada, use “Liberar conta”.</p>
        <ul class="perfis-acessos-lista">
            <?php foreach ($solicitacoes as $sol):
                $rotuloSol = ROTULOS_SOLICITACAO_ACESSO[$sol['tipo']] ?? $sol['tipo'];
                $quem = $sol['email'] ?: $sol['nome'];
                $podeLiberar = $sol['usuario_id'] && (int)$sol['conta_bloqueada'] === 1; ?>
                <li class="perfis-acesso">
                    <div class="perfis-acesso-info">
                        <strong><?= e($rotuloSol) ?></strong>
                        <span><?= e($quem) ?><?php if ($sol['email'] && $sol['nome']): ?> · <?= e($sol['nome']) ?><?php endif; ?></span>
                        <small>Contato: <b><?= e($sol['contato']) ?></b> · <?= e(date('d/m/Y H:i', strtotime($sol['criada_em']))) ?></small>
                        <?php if ($sol['detalhes']): ?><small>“<?= e($sol['detalhes']) ?>”</small><?php endif; ?>
                        <small>
                            <?php if ($sol['usuario_id']): ?>
                                Conta: <?= e($sol['conta_nome']) ?> (<?= e($sol['conta_perfil']) ?>) —
                                <?= $podeLiberar ? '<span class="perfis-bloqueada">bloqueada</span>' : 'não está bloqueada' ?>
                            <?php else: ?>
                                <?= $sol['email'] ? 'Nenhuma conta encontrada com esse e-mail.' : 'Pedido feito sem informar e-mail.' ?>
                            <?php endif; ?>
                        </small>
                    </div>
                    <div class="perfis-acesso-acoes">
                        <?php if (in_array($sol['tipo'], ['E-mail', 'Senha', 'Token'], true) && ($sol['tipo'] === 'E-mail' || !$sol['usuario_id'])): ?>
                            <button type="button" class="btn-secundario" data-buscar="<?= e($sol['nome'] ?: $sol['email']) ?>">Buscar conta</button>
                        <?php endif; ?>
                        <?php if ($podeLiberar): ?>
                            <form method="post" action="gerenciar_perfis.php" data-confirmar="Liberar a conta de <?= e($sol['conta_nome']) ?>?">
                                <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">
                                <input type="hidden" name="acao" value="liberar_conta">
                                <input type="hidden" name="id" value="<?= (int)$sol['usuario_id'] ?>">
                                <input type="hidden" name="solicitacao" value="<?= (int)$sol['id'] ?>">
                                <button type="submit" class="btn-primario">Liberar conta</button>
                            </form>
                        <?php endif; ?>
                        <form method="post" action="gerenciar_perfis.php">
                            <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">
                            <input type="hidden" name="acao" value="atender_acesso">
                            <input type="hidden" name="solicitacao" value="<?= (int)$sol['id'] ?>">
                            <button type="submit" class="btn-secundario">Marcar como atendido</button>
                        </form>
                    </div>
                </li>
            <?php endforeach; ?>
        </ul>
    </section>
    <?php endif; ?>

    <section class="cartao">
        <div class="perfis-filtros">
            <label class="perfis-busca">
                <span aria-hidden="true">🔍</span>
                <input type="search" id="perfis-busca" placeholder="Buscar por nome, e-mail ou turma…" autocomplete="off" aria-label="Buscar contas">
            </label>
            <div class="perfis-chips" role="group" aria-label="Filtrar por tipo de perfil">
                <button type="button" class="perfis-chip ativo" data-filtro="Aluno">Alunos</button>
                <button type="button" class="perfis-chip" data-filtro="Professor">Professores</button>
                <button type="button" class="perfis-chip" data-filtro="Técnico">Técnicos</button>
                <button type="button" class="perfis-chip" data-filtro="">Todos</button>
            </div>
        </div>

        <?php if (!$usuarios): ?>
            <p class="perfis-vazio">Nenhuma conta cadastrada.</p>
        <?php else: ?>
            <div class="tabela-rolagem">
                <table class="tabela-equip tabela-perfis">
                    <thead><tr><th>Usuário</th><th>Perfil</th><th class="col-turma">Turma / matrícula <small>(alunos)</small></th><th>Criada em</th><th></th></tr></thead>
                    <tbody id="perfis-corpo">
                    <?php foreach ($usuarios as $u):
                        $ehVoce = (int)$u['id'] === $uidAtual;
                        $ehAluno = $u['perfil'] === 'Aluno';
                        $suspensa = !empty($u['suspensa_em']);
                        $ehDev = $u['perfil'] === 'Técnico' && ehTecnicoDesenvolvedor($u['email']);   // técnico desenvolvedor: selo verificado ?>
                        <tr data-perfil="<?= e($u['perfil']) ?>"<?= $ehAluno ? '' : ' hidden' ?>
                            data-busca="<?= e(mb_strtolower($u['nome'] . ' ' . $u['email'] . ' ' . ($u['perfil'] === 'Aluno' ? $u['turma'] : '') . ' ' . $u['perfil'] . ' ' . ($u['perfil'] === 'Aluno' ? ($u['matricula'] ?? '') : '') . ($suspensa ? ' suspensa' : '') . ($ehDev ? ' desenvolvedor verificado' : ''))) ?>">
                            <td>
                                <div class="perfis-usuario">
                                    <?php $fotoUrl = fotoUrlDoUsuario($u); $temFoto = $fotoUrl !== ''; ?>
                                    <button type="button" class="perfis-avatar-btn" data-perfis-ver
                                            data-nome="<?= e($u['nome']) ?>" data-email="<?= e($u['email']) ?>"
                                            data-perfil="<?= e($u['perfil']) ?>" data-turma="<?= $u['perfil'] === 'Aluno' ? e($u['turma']) : '' ?>"
                                            data-matricula="<?= $u['perfil'] === 'Aluno' ? e($u['matricula'] ?? '') : '' ?>"
                                            data-criada="<?= e(date('d/m/Y', strtotime($u['criado_em']))) ?>"
                                            data-foto="<?= $temFoto ? e($fotoUrl) : '' ?>" data-dev="<?= $ehDev ? '1' : '' ?>"
                                            title="Ver perfil e foto" aria-label="Ver perfil de <?= e($u['nome']) ?>">
                                        <?php if ($temFoto): ?>
                                            <img class="avatar" src="<?= e($fotoUrl) ?>" alt="">
                                        <?php else: ?>
                                            <span class="avatar" aria-hidden="true"><?= e(mb_strtoupper(mb_substr($u['nome'], 0, 1))) ?></span>
                                        <?php endif; ?>
                                    </button>
                                    <div>
                                        <strong><?= e($u['nome']) ?><?php if ($ehDev): ?> <span class="perfis-verificado" title="Técnico desenvolvedor verificado"><?php renderSeloVerificado(); ?></span><?php endif; ?><?php if ($ehVoce): ?> <span class="perfis-voce">você</span><?php endif; ?></strong>
                                        <small><?= e($u['email']) ?></small>
                                        <?php $contaBloqueada = isset($bloqueadas[mb_strtolower($u['email'])]); ?>
                                        <?php if ($contaBloqueada): ?><span class="perfis-bloqueada">🔒 bloqueada por tentativas de login</span><?php endif; ?>
                                        <?php if ($suspensa): ?>
                                            <span class="perfis-suspensa">⏸ suspensa em <?= e(date('d/m/Y', strtotime($u['suspensa_em']))) ?><?= $u['suspensa_por'] === null ? ' pelo sistema' : ($u['suspensa_por_nome'] ? ' por ' . e($u['suspensa_por_nome']) : '') ?><?= !empty($u['suspensa_ate']) ? ' · mantida até ' . e(date('d/m/Y H:i', strtotime($u['suspensa_ate']))) : ' · aguardando decisão' ?></span>
                                            <small class="perfis-suspensa-texto">Motivo: <?= e((string)$u['suspensao_motivo']) ?></small>
                                            <?php if (!empty($u['suspensao_resposta'])): ?>
                                                <small class="perfis-suspensa-texto perfis-suspensa-resposta">💬 Explicação da pessoa (<?= e(date('d/m/Y H:i', strtotime($u['suspensao_resposta_em']))) ?>): “<?= e($u['suspensao_resposta']) ?>”</small>
                                                <?php if (empty($u['suspensa_ate'])): ?>
                                                    <small class="perfis-suspensa-texto"><a href="chamados.php">Decidir em Chamados</a>: reativar, manter a suspensão (7 dias; em reincidência, 30) ou excluir.</small>
                                                <?php endif; ?>
                                            <?php else: ?>
                                                <small class="perfis-suspensa-texto">A pessoa ainda não enviou explicação.</small>
                                            <?php endif; ?>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </td>
                            <td><span class="selo selo-perfil selo-perfil-<?= $classePerfil[$u['perfil']] ?? 'aluno' ?>"><?= e($ehDev ? 'Técnico desenvolvedor' : $u['perfil']) ?></span></td>
                            <td class="col-turma">
                                <?php if ($u['perfil'] === 'Aluno' && ($u['turma'] !== '' || !empty($u['matricula']))): ?>
                                    <?= $u['turma'] !== '' ? e($u['turma']) : '—' ?>
                                    <?php if (!empty($u['matricula'])): ?><small>Mat. <?= e($u['matricula']) ?></small><?php endif; ?>
                                <?php else: ?>—<?php endif; ?>
                            </td>
                            <td><?= e(date('d/m/Y', strtotime($u['criado_em']))) ?></td>
                            <td>
                                <div class="perfis-acoes">
                                    <?php if ($ehAluno): ?>
                                        <button type="button" class="btn-secundario" data-perfis-turma
                                                data-id="<?= (int)$u['id'] ?>" data-nome="<?= e($u['nome']) ?>"
                                                data-turma="<?= e($u['turma']) ?>">Mudar turma</button>
                                    <?php endif; ?>
                                    <?php if ($contaBloqueada): ?>
                                        <form method="post" action="gerenciar_perfis.php" data-confirmar="Liberar a conta de <?= e($u['nome']) ?>?">
                                            <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">
                                            <input type="hidden" name="acao" value="liberar_conta">
                                            <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
                                            <button type="submit" class="btn-primario">Liberar conta</button>
                                        </form>
                                    <?php endif; ?>
                                    <?php if (!$ehVoce && $u['perfil'] !== 'Técnico'): ?>
                                        <?php if ($suspensa): ?>
                                            <form method="post" action="gerenciar_perfis.php" data-confirmar="Reativar a conta de <?= e($u['nome']) ?>? A pessoa volta a ter acesso a tudo.">
                                                <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">
                                                <input type="hidden" name="acao" value="reativar">
                                                <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
                                                <button type="submit" class="btn-primario">Reativar conta</button>
                                            </form>
                                        <?php else: ?>
                                            <button type="button" class="btn-secundario btn-perigo" data-perfis-suspender
                                                    data-id="<?= (int)$u['id'] ?>" data-nome="<?= e($u['nome']) ?>">Suspender</button>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                    <?php if (!$ehVoce && $u['perfil'] !== 'Técnico'): ?>
                                        <form method="post" action="gerenciar_perfis.php"
                                              data-confirmar="Excluir a conta de <?= e($u['nome']) ?>? Essa ação não pode ser desfeita.">
                                            <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">
                                            <input type="hidden" name="acao" value="excluir">
                                            <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
                                            <button type="submit" class="btn-secundario btn-perigo">Excluir</button>
                                        </form>
                                    <?php elseif (!$ehVoce && $u['perfil'] === 'Técnico'):
                                        $pedido = $pedidosExclusao[(int)$u['id']] ?? null;
                                        $fuiEu  = $pedido && (int)$pedido['solicitante_id'] === $uidAtual; ?>
                                        <?php if (!$pedido): ?>
                                            <form method="post" action="gerenciar_perfis.php"
                                                  data-confirmar="Pedir a exclusão da conta de <?= e($u['nome']) ?>? Outro técnico precisará aprovar.">
                                                <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">
                                                <input type="hidden" name="acao" value="excluir_tec_pedir">
                                                <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
                                                <button type="submit" class="btn-secundario btn-perigo">Solicitar exclusão</button>
                                            </form>
                                        <?php else: ?>
                                            <span class="perfis-pendente" title="Pedido de <?= e($pedido['solicitante_nome']) ?> em <?= e(date('d/m/Y H:i', strtotime($pedido['solicitado_em']))) ?>">
                                                <?= $fuiEu ? 'Você pediu a exclusão — aguardando outro técnico' : 'Exclusão pedida por ' . e($pedido['solicitante_nome']) ?>
                                            </span>
                                            <?php if (!$fuiEu): ?>
                                                <form method="post" action="gerenciar_perfis.php"
                                                      data-confirmar="Aprovar e excluir a conta de <?= e($u['nome']) ?>? Essa ação não pode ser desfeita.">
                                                    <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">
                                                    <input type="hidden" name="acao" value="excluir_tec_aprovar">
                                                    <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
                                                    <button type="submit" class="btn-secundario btn-perigo">Aprovar exclusão</button>
                                                </form>
                                            <?php endif; ?>
                                            <form method="post" action="gerenciar_perfis.php">
                                                <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">
                                                <input type="hidden" name="acao" value="excluir_tec_cancelar">
                                                <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
                                                <button type="submit" class="btn-secundario"><?= $fuiEu ? 'Cancelar pedido' : 'Recusar' ?></button>
                                            </form>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <p class="perfis-vazio" id="perfis-sem-resultado" hidden>Nenhuma conta encontrada com esse filtro.</p>
        <?php endif; ?>
    </section>

    <?php renderRodape(); ?>
</main>

<!-- modal: novo técnico -->
<dialog id="dlg-novo-tecnico" class="modal modal-perfis">
    <div class="cartao modal-conteudo perfil-modal-card">
        <header class="modal-cabecalho">
            <h2>Nova conta de técnico</h2>
            <button type="button" class="modal-fechar" data-fechar aria-label="Fechar">✕</button>
        </header>

        <form method="post" action="gerenciar_perfis.php" class="form-perfil" data-confere-senha>
            <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">
            <input type="hidden" name="acao" value="criar_tecnico">

            <div class="form-grupo">
                <label for="nt-nome">Nome completo</label>
                <input type="text" id="nt-nome" name="nome" required minlength="2" maxlength="100" autocomplete="off">
            </div>
            <div class="form-grupo">
                <label for="nt-email">E-mail institucional</label>
                <input type="email" id="nt-email" name="email" required maxlength="120" autocomplete="off">
            </div>
            <div class="form-grupo-2col">
                <div class="form-grupo">
                    <label for="nt-senha">Senha</label>
                    <input type="password" id="nt-senha" name="senha" required minlength="8" autocomplete="new-password">
                </div>
                <div class="form-grupo">
                    <label for="nt-senha2">Repita a senha</label>
                    <input type="password" id="nt-senha2" name="senha2" required minlength="8" autocomplete="new-password">
                </div>
            </div>
            <label class="perfis-mostrar-senha"><input type="checkbox" data-mostrar-senha> Mostrar senhas</label>
            <small class="dica-turma perfis-dica" data-aviso-senha>Mínimo de 8 caracteres.</small>
            <small class="dica-turma">Para entrar, o novo técnico usa o e-mail, a senha e o token de acesso da coordenação.</small>

            <footer class="modal-rodape">
                <button type="button" class="btn-secundario" data-fechar>Cancelar</button>
                <button type="submit" class="btn-primario">Criar técnico</button>
            </footer>
        </form>
    </div>
</dialog>

<!-- modal: mudar a turma de um aluno -->
<dialog id="dlg-mudar-turma" class="modal modal-perfis">
    <div class="cartao modal-conteudo perfil-modal-card">
        <header class="modal-cabecalho">
            <h2>Mudar turma do aluno</h2>
            <button type="button" class="modal-fechar" data-fechar aria-label="Fechar">✕</button>
        </header>

        <form method="post" action="gerenciar_perfis.php" class="form-perfil">
            <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">
            <input type="hidden" name="acao" value="turma">
            <input type="hidden" name="id" id="mt-id" value="">

            <p class="perfis-senha-para">Aluno: <strong id="mt-nome"></strong></p>
            <p class="perfis-senha-para">Turma atual: <strong id="mt-atual"></strong></p>
            <div class="form-grupo">
                <label for="mt-turma">Nova turma</label>
                <select id="mt-turma" name="turma" required>
                    <option value="" disabled selected>Escolha a turma…</option>
                    <?php foreach ($turmas as $t): ?>
                        <option value="<?= e($t['codigo_turma']) ?>"><?= e($t['codigo_turma']) ?> — <?= e($t['nome_curso']) ?> · <?= e($t['turno']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <small class="dica-turma">O aluno é avisado pelo sino 🔔 e vê a nova turma no próximo login.</small>

            <footer class="modal-rodape">
                <button type="button" class="btn-secundario" data-fechar>Cancelar</button>
                <button type="submit" class="btn-primario">Salvar turma</button>
            </footer>
        </form>
    </div>
</dialog>

<!-- modal: suspender conta (termos de uso, item 11) -->
<dialog id="dlg-suspender" class="modal modal-perfis">
    <div class="cartao modal-conteudo perfil-modal-card">
        <header class="modal-cabecalho">
            <h2>Suspender conta</h2>
            <button type="button" class="modal-fechar" data-fechar aria-label="Fechar">✕</button>
        </header>

        <form method="post" action="gerenciar_perfis.php" class="form-perfil">
            <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">
            <input type="hidden" name="acao" value="suspender">
            <input type="hidden" name="id" id="sp-id" value="">

            <p class="perfis-senha-para">Conta: <strong id="sp-nome"></strong></p>
            <div class="form-grupo">
                <label for="sp-motivo">Motivo da suspensão</label>
                <textarea id="sp-motivo" name="motivo" required minlength="<?= SUSPENSAO_MOTIVO_MIN ?>" maxlength="<?= SUSPENSAO_MOTIVO_MAX ?>" rows="4"
                          placeholder="Explique o que descumpriu os termos de uso…"></textarea>
            </div>
            <small class="dica-turma">A pessoa lê esse motivo no sino 🔔. Enquanto estiver suspensa, ela perde o acesso a todo o site e só vê o sino e a página para enviar a explicação dela (termos, item 11). Quando ela responder, a explicação chega aos técnicos como um chamado, com as opções de reativar a conta, manter a suspensão (7 dias; em reincidência, 30 dias; em nova reincidência, exclusão) ou excluir. Você também pode reativar a conta a qualquer momento.</small>

            <footer class="modal-rodape">
                <button type="button" class="btn-secundario" data-fechar>Cancelar</button>
                <button type="submit" class="btn-primario btn-perigo-solido">Suspender conta</button>
            </footer>
        </form>
    </div>
</dialog>

<!-- modais -->
<dialog id="dlg-ver-perfil" class="modal modal-perfis">
    <div class="cartao modal-conteudo perfil-modal-card">
        <header class="modal-cabecalho">
            <h2>Perfil</h2>
            <button type="button" class="modal-fechar" data-fechar aria-label="Fechar">✕</button>
        </header>
        <div class="perfis-ver">
            <div class="perfis-ver-foto" id="vp-foto"></div>
            <h3 id="vp-nome"></h3>
            <span class="selo selo-perfil" id="vp-perfil"></span>
            <dl class="perfis-ver-dados">
                <dt>E-mail</dt><dd id="vp-email"></dd>
                <dt data-so-aluno>Turma</dt><dd id="vp-turma" data-so-aluno></dd>
                <dt data-so-aluno>Matrícula</dt><dd id="vp-matricula" data-so-aluno></dd>
                <dt>Conta criada em</dt><dd id="vp-criada"></dd>
            </dl>
        </div>
        <footer class="modal-rodape">
            <button type="button" class="btn-secundario" data-fechar>Fechar</button>
        </footer>
    </div>
</dialog>

<script src="js/gerenciar_perfis.js?v=3" defer></script>
</body>
</html>
