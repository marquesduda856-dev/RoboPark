<?php
/* gerenciar_agendamentos.php - o técnico vê e gerencia os agendamentos de professores e técnicos. */

require __DIR__ . '/logica/reservas_regras.php';   // agenda_dados + conflitoEm(), aplicarMudanca(), avisos
require_once __DIR__ . '/logica/avisos_checkin.php';
exigirPermissao(ehTecnico());   // só técnico; os outros voltam para o início
$paginaAtual = 'meus';          // mesmo item do menu ("Gerenciar agendamentos")

$meuUid  = (int)($_SESSION['uid'] ?? 0);
$agoraTs = time();

function dataHora(int $ts): string { return date('d/m', $ts) . ' às ' . date('H:i', $ts); }
function dataCurta(string $ymd): string { return DIAS_SEMANA[(int)date('w', strtotime($ymd))] . ', ' . date('d/m', strtotime($ymd)); }

// horários em que a reserva pode ser colocada
function horariosLivresDaReserva(array $r, array $agendamentos, int $agoraTs): array
{
    static $semanas = [];
    $hoje = date('Y-m-d', $agoraTs);
    $agoraMin = (int)date('G', $agoraTs) * 60 + (int)date('i', $agoraTs);
    $lista = [];
    for ($d = 0; $d <= 21; $d++) {
        $data = date('Y-m-d', strtotime("+$d day", $agoraTs));
        if (!diaUtil($data)) continue;   // fim de semana e feriado
        $segunda = segundaDaSemana($data);
        $semanas[$segunda] ??= reservasDaSemana($agendamentos, $segunda, $hoje, $agoraMin);
        foreach (array_keys(PERIODOS) as $p) {
            if ($data === $r['data'] && $p === $r['periodo']) continue;
            if (periodoJaPassou($data, $p, $hoje, $agoraMin)) continue;
            if (labBloqueado($r['lab_slug'], $data, $p)) continue;
            $alvo = ['lab' => $r['lab_slug'], 'data' => $data, 'periodo' => $p, 'equip' => $r['equip']];
            if (conflitoEm($semanas[$segunda], $alvo, chaveReserva($r))) continue;
            $lista[] = ['v' => $data . '|' . $p, 't' => dataCurta($data) . ' · ' . rotuloDoPeriodo($p)];
        }
    }
    return $lista;
}

/* ações */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $acao = (string)($_POST['acao'] ?? '');
    $r    = null;
    try {
        if (!csrfValido($_POST['csrf'] ?? null)) {
            avisar('A página expirou. Tente de novo.', true);
        } elseif (!bancoDisponivel()) {
            avisar('Não foi possível falar com o banco de dados agora.', true);
        } elseif (!($r = reservaPorId((int)($_POST['id'] ?? 0), true))) {
            avisar('Agendamento não encontrado.', true);
        } elseif (($r['confirmacao'] ?? '') === 'Cancelado') {
            avisar('Este agendamento já foi cancelado.', true);
        } else {
            $nomeLab   = $labs[$r['lab_slug']] ?? $r['lab_slug'];
            $agora     = date('Y-m-d H:i:s', $agoraTs);
            $inicio    = tsReserva($r, 'inicio');
            $situacao  = situacaoCheckin($r, $agoraTs);
            $quandoTxt = rotuloDia($r['data']) . ' · ' . PERIODOS[$r['periodo']]['rotulo'];
            $quemTxt   = ($r['dono_nome'] ?? $r['resp']) ?: $r['resp'];
            $antesDoCheckin = empty($r['checkin_em']);

            if ($acao === 'cancelar') {
                if (!$antesDoCheckin) {
                    avisar('Esse agendamento já teve check-in e não pode ser cancelado.', true);
                } elseif (cancelarReserva($r['id'], usuarioNome())) {
                    registrarDiario('Agendamento cancelado pelo técnico: ' . $r['turma'] . ' no ' . $nomeLab . ', ' . $quandoTxt . '. Responsável: ' . $quemTxt . '.');
                    avisar('Agendamento cancelado. ' . $quemTxt . ' e a turma foram avisados e o horário voltou para a Agenda.');
                } else {
                    avisar('Não foi possível cancelar. Tente de novo.', true);
                }

            } elseif ($acao === 'mudar_horario') {
                $novo = (string)($_POST['novo_horario'] ?? '');
                if (!$antesDoCheckin) {
                    avisar('Esse agendamento já teve check-in: não dá mais para mudar o horário.', true);
                } elseif (!in_array($novo, array_column(horariosLivresDaReserva($r, $agendamentos, $agoraTs), 'v'), true)) {
                    avisar('Esse horário não está mais disponível neste laboratório. Escolha outro.', true);
                } else {
                    [$novaData, $novoPeriodo] = explode('|', $novo);
                    $res = aplicarMudanca($r, ['data' => $novaData, 'periodo' => $novoPeriodo]);
                    if ($res === 'dia_fechado')    avisar('Esse dia é fim de semana ou feriado: os laboratórios não abrem.', true);
                    elseif ($res === 'ocupado')    avisar('Esse horário acabou de ser ocupado. Escolha outro.', true);
                    elseif ($res === 'bloqueado')  avisar('🚧 Esse horário está bloqueado pelo técnico.', true);
                    elseif ($res !== null)         avisar('Não foi possível mudar o horário agora.', true);
                    else {
                        $destino = rotuloDia($novaData) . ' · ' . PERIODOS[$novoPeriodo]['rotulo'];
                        $texto   = 'o técnico ' . usuarioNome() . ' mudou o horário de ' . $quandoTxt . ' para ' . $destino . '.';
                        avisarMudancaReserva($r, $texto, $meuUid);   // dono e alunos da turma
                        registrarDiario('Horário alterado pelo técnico: ' . $r['turma'] . ' no ' . $nomeLab . ', de ' . $quandoTxt . ' para ' . $destino . '.');
                        avisar('Horário alterado para ' . $destino . '. ' . $quemTxt . ' e a turma foram avisados.');
                    }
                }

            } elseif ($acao === 'mudar_turma') {
                $info = interpretarTurma((string)($_POST['turma'] ?? ''));
                if (!$info) {
                    avisar('Escolha uma turma válida.', true);
                } elseif ($info['periodo_chave'] !== $r['periodo']) {
                    avisar('A turma ' . $info['codigo'] . ' é do período da ' . mb_strtolower($info['turno']) . '. Escolha uma turma do período deste agendamento (' . mb_strtolower(PERIODOS[$r['periodo']]['rotulo']) . ').', true);
                } elseif ($info['codigo'] === $r['turma']) {
                    avisar('Esse agendamento já é da turma ' . $r['turma'] . '.', true);
                } elseif (!empty($r['checkout_em'])) {
                    avisar('Esse agendamento já foi encerrado: não dá mais para mudar a turma.', true);
                } elseif (mudarTurmaReserva($r['id'], $info['codigo'])) {
                    $texto = 'o técnico ' . usuarioNome() . ' mudou a turma de ' . $r['turma'] . ' para ' . $info['codigo'] . '.';
                    if (!empty($r['usuario_id']) && (int)$r['usuario_id'] !== $meuUid) {
                        notificar((int)$r['usuario_id'], 'agendamento', 'Seu agendamento foi alterado', $nomeLab . ', ' . quandoReserva($r['data'], $r['periodo']) . ': ' . $texto,
                            'meus_agendamentos.php', 'turma-dono:' . $r['id'] . ':' . $info['codigo']);
                    }
                    avisarTurmaAula((string)$r['turma'], 'cancelada', $r['lab_slug'], $r['data'], $r['periodo'], 'aula-turma-saiu:' . $r['id'] . ':' . $r['turma']);   // turma antiga
                    if (($r['confirmacao'] ?? '') !== 'Pendente') {   // pendente: a turma nova é avisada quando o dono confirmar
                        avisarTurmaAula($info['codigo'], 'agendada', $r['lab_slug'], $r['data'], $r['periodo'], 'aula-ag:' . $r['id'] . ':' . $info['codigo']);
                    }
                    registrarDiario('Turma alterada pelo técnico: ' . $r['turma'] . ' → ' . $info['codigo'] . ' no ' . $nomeLab . ', ' . $quandoTxt . '.');
                    avisar('Turma alterada de ' . $r['turma'] . ' para ' . $info['codigo'] . '.');
                } else {
                    avisar('Não foi possível mudar a turma. Tente de novo.', true);
                }

            } elseif ($acao === 'checkin') {
                if ($situacao === 'cedo') {
                    avisar('Ainda não está no horário. O check-in abre ' . dataHora($inicio - CHECKIN_ANTES_MIN * 60) . ' (10 minutos antes do início).', true);
                } elseif ($situacao === 'tarde') {
                    avisar('O prazo de check-in terminou às ' . date('H:i', $inicio + TOLERANCIA_MIN * 60) . ' (15 minutos depois do início).', true);
                } elseif ($situacao !== 'janela') {
                    avisar('O check-in desse agendamento já foi feito.', true);
                } elseif (($r['confirmacao'] ?? '') === 'Pendente') {
                    avisar('Esse agendamento ainda está pendente de confirmação pelo responsável.', true);
                } else {
                    $ocupante = labsEmUso()[$r['lab_slug']] ?? null;
                    if ($ocupante && $ocupante['id'] !== $r['id']) {
                        avisar($nomeLab . ' ainda está em uso por ' . $ocupante['resp'] . ' (' . $ocupante['turma'] . '). O check-in libera depois do check-out.', true);
                    } elseif (gravarCheckin($r['id'], $agora)) {
                        registrarDiario('Check-in feito pelo técnico: ' . $r['turma'] . ' no ' . $nomeLab . '.', null, null, (string)$r['turma']);
                        avisarTurmaAula((string)$r['turma'], 'iniciada', $r['lab_slug'], $r['data'], $r['periodo'], 'aula-checkin:' . $r['id']);
                        avisar('Check-in feito! O ' . $nomeLab . ' agora está “Em uso”.');
                    } else {
                        avisar('Não foi possível fazer o check-in. Tente de novo.', true);
                    }
                }

            } elseif ($acao === 'checkout') {
                if ($situacao !== 'feito') {
                    avisar('Só dá para fazer check-out de um agendamento com check-in feito e ainda em uso.', true);
                } elseif (gravarCheckout($r['id'], $agora)) {
                    registrarDiario('Check-out feito pelo técnico: ' . $r['turma'] . ' saiu do ' . $nomeLab . '.', null, null, (string)$r['turma']);
                    avisar('Check-out feito. O ' . $nomeLab . ' está “Livre” de novo.');
                } else {
                    avisar('Não foi possível fazer o check-out. Tente de novo.', true);
                }
            } else {
                avisar('Ação desconhecida.', true);
            }
        }
    } catch (Throwable $e) {
        error_log('LabSchedule gerenciar agendamentos: ' . $e->getMessage());
        avisar('Algo deu errado ao gravar. Tente de novo em instantes.', true);
    }
    header('Location: gerenciar_agendamentos.php');
    exit;
}

/* monta as listas */
$ocupantes = labsEmUso();
$todas     = todasReservasComDono(date('Y-m-d', $agoraTs - 60 * 86400));   // últimos 60 dias + futuro
$proximos  = [];
$historico = [];
foreach ($todas as $r) {
    $situacao = situacaoCheckin($r, $agoraTs);
    if (($r['confirmacao'] ?? '') === 'Cancelado' || $situacao === 'encerrado') $historico[] = $r;
    elseif ($situacao === 'feito')                       $proximos[] = $r;   // em uso: fica até o check-out
    elseif (tsReserva($r, 'fim') < $agoraTs)             $historico[] = $r;   // passou sem uso
    else                                                 $proximos[] = $r;
}
usort($proximos,  fn ($a, $b) => tsReserva($a, 'inicio') <=> tsReserva($b, 'inicio'));
usort($historico, fn ($a, $b) => tsReserva($b, 'inicio') <=> tsReserva($a, 'inicio'));

$equipNomes = [];
foreach ($equipamentos as $eq) $equipNomes[$eq['codigo']] = $eq['nome'];

// horários livres por agendamento (para o modal "Mudar horário") e turmas por período
$horariosPorId = [];
foreach ($proximos as $r) {
    if (empty($r['checkin_em'])) $horariosPorId[$r['id']] = horariosLivresDaReserva($r, $agendamentos, $agoraTs);
}
$emUsoAgora = count(array_filter($proximos, fn ($r) => !empty($r['checkin_em'])));
$pendentes  = count(array_filter($proximos, fn ($r) => ($r['confirmacao'] ?? '') === 'Pendente'));

// selo "Professor"/"Técnico" + nome de quem agendou
function quemAgendou(array $r): void
{
    $perfil = (string)($r['dono_perfil'] ?? '');   // vazio = a conta de quem agendou foi excluída (Gerenciar perfis)
    $nome   = ($r['dono_nome'] ?? '') ?: $r['resp'];
    ?>
    <?php if ($perfil === ''): ?>
        <span class="selo-perfil" title="A conta de quem agendou foi excluída">Conta excluída</span>
    <?php else: ?>
        <span class="selo-perfil selo-perfil-<?= $perfil === 'Técnico' ? 'tecnico' : 'professor' ?>"><?= e($perfil) ?></span>
    <?php endif; ?>
    <strong class="quem-nome"><?= e($nome) ?></strong>
    <?php
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<?php require __DIR__ . '/componentes/icones.php'; ?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Agendamentos — LabSchedule Academy</title>
    <link rel="stylesheet" href="css/fixos.css">
    <link rel="stylesheet" href="css/meus_agendamentos.css">
    <link rel="stylesheet" href="css/agendamento.css?v=4">
    <link rel="stylesheet" href="css/avisos.css">
    <link rel="stylesheet" href="css/gerenciar_agendamentos.css">
</head>
<body>
<?php require __DIR__ . '/nav.php'; ?>

<main class="conteudo">

    <div class="conteudo-cabecalho">
        <div>
            <h1>Agendamentos</h1>
            <p>Todos os agendamentos de professores e técnicos. Cancele, mude o horário ou a turma e faça check-in e check-out.</p>
        </div>
        <button type="button" class="btn-primario" data-abrir="dlg-agendamento">+ Novo agendamento</button>
    </div>

    <?php if (!bancoDisponivel()): ?>
        <aside class="aviso aviso-liberada" role="alert">
            <span aria-hidden="true">⚠</span>
            <p><strong>Banco de dados fora do ar.</strong> Não foi possível carregar os agendamentos agora.</p>
        </aside>
    <?php endif; ?>

    <?php if ($emUsoAgora > 0 || $pendentes > 0): ?>
        <aside class="aviso aviso-uso" role="status">
            <span aria-hidden="true">🔬</span>
            <p>
                <?php if ($emUsoAgora > 0): ?><strong><?= $emUsoAgora ?> laboratório(s) em uso agora.</strong> <?php endif; ?>
                <?php if ($pendentes > 0): ?><?= $pendentes ?> agendamento(s) ainda pendente(s) de confirmação pelo responsável.<?php endif; ?>
            </p>
        </aside>
    <?php endif; ?>

    <div class="abas" role="tablist" aria-label="Agendamentos">
        <button type="button" class="aba ativa" role="tab" id="aba-proximos" aria-controls="painel-proximos" aria-selected="true" data-aba="proximos">
            Próximos <span class="aba-total"><?= count($proximos) ?></span>
        </button>
        <button type="button" class="aba" role="tab" id="aba-historico" aria-controls="painel-historico" aria-selected="false" data-aba="historico">
            Histórico <span class="aba-total"><?= count($historico) ?></span>
        </button>
    </div>

    <!-- próximos -->
    <section class="cartao" id="painel-proximos" role="tabpanel" aria-labelledby="aba-proximos">
        <div class="rolagem-tabela">
            <table class="tabela-meus tabela-gerenciar">
                <thead>
                    <tr>
                        <th>Data e horário</th>
                        <th>Laboratório</th>
                        <th>Turma</th>
                        <th>Agendado por</th>
                        <th>Check-in</th>
                        <th>Status</th>
                        <th><span class="sr-only">Ações</span></th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($proximos as $r):
                    $situacao  = situacaoCheckin($r, $agoraTs);
                    $inicio    = tsReserva($r, 'inicio');
                    $fim       = tsReserva($r, 'fim');
                    $hoje      = $r['data'] === date('Y-m-d', $agoraTs);
                    $ocupante  = $ocupantes[$r['lab_slug']] ?? null;
                    $bloqueada = $hoje && $ocupante && $ocupante['id'] !== $r['id'] && in_array($situacao, ['cedo', 'janela'], true);
                    $abre      = $inicio - CHECKIN_ANTES_MIN * 60;
                    $limite    = $inicio + TOLERANCIA_MIN * 60;
                    $pendente  = ($r['confirmacao'] ?? '') === 'Pendente';
                    $antes     = empty($r['checkin_em']);
                    $nomeLab   = $labs[$r['lab_slug']] ?? $r['lab_slug'];
                    $equipTxt  = implode(', ', array_map(fn ($c) => $equipNomes[$c] ?? $c, $r['equip']));
                    $classe    = $pendente ? 'pendente' : ($situacao === 'feito' ? 'confirmado' : ($situacao === 'tarde' ? 'liberada' : 'aguardando'));
                    $resumo    = $r['turma'] . ' (' . $nomeLab . ', ' . dataCurta($r['data']) . ' ' . $r['inicio'] . ')';
                ?>
                    <tr class="<?= $classe ?>">
                        <td class="data">
                            <time datetime="<?= e($r['data']) ?>"><?= e(dataCurta($r['data'])) ?></time>
                            <span class="horario"><?= e($r['inicio']) ?>–<?= e($r['fim']) ?></span>
                        </td>
                        <td><?= e($nomeLab) ?><?php if ($equipTxt !== ''): ?><small><?= e($equipTxt) ?></small><?php endif; ?></td>
                        <td><?= e($r['turma']) ?></td>
                        <td class="col-quem"><?php quemAgendou($r); ?></td>
                        <td class="col-checkin">
                            <?php if ($situacao === 'feito'): ?>
                                <span>feito às <?= e(date('H:i', strtotime($r['checkin_em']))) ?></span>
                            <?php elseif ($situacao === 'janela'): ?>
                                <span>aberto até <?= e(date('H:i', $limite)) ?></span>
                            <?php elseif ($situacao === 'cedo'): ?>
                                <span>abre <?= $hoje ? 'às ' . e(date('H:i', $abre)) : e(dataHora($abre)) ?></span>
                            <?php else: ?>
                                <span>não feito (prazo: <?= e(date('H:i', $limite)) ?>)</span>
                            <?php endif; ?>
                            <?php if ($bloqueada): ?><small>Aguardando check-out de <?= e($ocupante['resp']) ?></small><?php endif; ?>
                        </td>
                        <td>
                            <?php if ($pendente): ?>
                                <span class="selo selo-pendente">Pendente</span>
                                <?php if (!empty($r['mais32']) && empty($r['mais32_aceito'])): ?><small>Pedido de 32+ alunos: responda em Chamados</small><?php elseif (!empty($r['mais32_aceito'])): ?><small>32+ aceito: falta o professor confirmar</small><?php endif; ?>
                            <?php elseif ($situacao === 'feito'): ?>
                                <span class="selo selo-em-uso">Em uso</span>
                            <?php elseif ($situacao === 'tarde'): ?>
                                <span class="selo selo-vaga-liberada">Check-in não feito</span>
                            <?php elseif ($bloqueada): ?>
                                <span class="selo selo-aguardando">Aguardando o laboratório</span>
                            <?php else: ?>
                                <span class="selo selo-aguardando">Aguardando check-in</span>
                            <?php endif; ?>
                        </td>
                        <td class="col-acao">
                            <div class="acoes-linha">
                                <?php if ($situacao === 'feito'): ?>
                                    <form method="post" action="gerenciar_agendamentos.php" data-checkout data-fim-ts="<?= (int)$fim ?>" data-fim-hora="<?= e($r['fim']) ?>">
                                        <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">
                                        <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                                        <button type="submit" class="btn-primario" name="acao" value="checkout">Fazer check-out</button>
                                    </form>
                                <?php elseif (!$pendente && !$bloqueada && ($situacao === 'janela' || ($situacao === 'cedo' && $hoje))): ?>
                                    <form method="post" action="gerenciar_agendamentos.php">
                                        <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">
                                        <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                                        <button type="submit" class="btn-primario" name="acao" value="checkin">Fazer check-in</button>
                                    </form>
                                <?php endif; ?>

                                <?php if ($antes): ?>
                                    <button type="button" class="btn-secundario" data-mudar-horario="<?= (int)$r['id'] ?>"
                                            data-resumo="<?= e($resumo) ?>">Mudar horário</button>
                                    <button type="button" class="btn-secundario" data-mudar-turma="<?= (int)$r['id'] ?>"
                                            data-resumo="<?= e($resumo) ?>" data-turma="<?= e($r['turma']) ?>" data-periodo="<?= e(strtoupper($r['periodo'])) ?>">Mudar turma</button>
                                    <form method="post" action="gerenciar_agendamentos.php" data-cancelar
                                          data-resumo="<?= e($resumo . ' — agendado por ' . ($r['dono_nome'] ?: $r['resp'])) ?>">
                                        <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">
                                        <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                                        <button type="submit" class="btn-secundario btn-perigo" name="acao" value="cancelar">Cancelar</button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>

                <?php if (!$proximos): ?>
                    <tr class="linha-vazia"><td colspan="7">Nenhum agendamento futuro de professores ou técnicos.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>

    <!-- histórico -->
    <section class="cartao" id="painel-historico" role="tabpanel" aria-labelledby="aba-historico" hidden>
        <div class="rolagem-tabela">
            <table class="tabela-meus tabela-gerenciar">
                <thead>
                    <tr>
                        <th>Data e horário</th>
                        <th>Laboratório</th>
                        <th>Turma</th>
                        <th>Agendado por</th>
                        <th>Check-in / check-out</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($historico as $r):
                    $usou      = !empty($r['checkout_em']);
                    $cancelado = ($r['confirmacao'] ?? '') === 'Cancelado';
                    $equipTxt  = implode(', ', array_map(fn ($c) => $equipNomes[$c] ?? $c, $r['equip']));
                ?>
                    <tr class="<?= $usou || $cancelado ? '' : 'liberada' ?>">
                        <td class="data">
                            <time datetime="<?= e($r['data']) ?>"><?= e(dataCurta($r['data'])) ?></time>
                            <span class="horario"><?= e($r['inicio']) ?>–<?= e($r['fim']) ?></span>
                        </td>
                        <td><?= e($labs[$r['lab_slug']] ?? $r['lab_slug']) ?><?php if ($equipTxt !== ''): ?><small><?= e($equipTxt) ?></small><?php endif; ?></td>
                        <td><?= e($r['turma']) ?></td>
                        <td class="col-quem"><?php quemAgendou($r); ?></td>
                        <td class="col-checkin">
                            <?php if ($cancelado): ?>
                                —
                                <small>cancelado em <?= e(dataHora(strtotime($r['cancelado_em'] ?? 'now'))) ?> por <?= e(in_array($r['cancelado_por'] ?? '', ['', 'Sistema'], true) ? (!empty($r['mais32']) && empty($r['mais32_aceito']) ? 'o sistema (sem resposta do técnico)' : 'o sistema (sem confirmação)') : $r['cancelado_por']) ?></small>
                            <?php elseif ($usou): ?>
                                entrada às <?= e(date('H:i', strtotime($r['checkin_em']))) ?>
                                <small>saída às <?= e(date('H:i', strtotime($r['checkout_em']))) ?></small>
                            <?php else: ?>
                                check-in não feito
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($cancelado): ?><span class="selo selo-cancelado">Cancelado</span>
                            <?php elseif ($usou): ?><span class="selo selo-usado">Concluído</span>
                            <?php else: ?><span class="selo selo-vaga-liberada">Não utilizado</span><?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>

                <?php if (!$historico): ?>
                    <tr class="linha-vazia"><td colspan="6">Ainda não há histórico por aqui (últimos 60 dias).</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>

    <?php renderRodape(); ?>
</main>

<!-- modal: mudar horário -->
<dialog id="dlg-mudar-horario" class="modal" aria-labelledby="dlg-mudar-horario-titulo">
    <div class="modal-corpo">
        <h2 id="dlg-mudar-horario-titulo">Mudar horário</h2>
        <p class="form-subtitulo" data-resumo></p>
        <form class="form-agendamento" method="post" action="gerenciar_agendamentos.php">
            <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">
            <input type="hidden" name="acao" value="mudar_horario">
            <input type="hidden" name="id" value="" data-campo-id>
            <label>Novo horário <small>(disponíveis neste laboratório)</small>
                <select name="novo_horario" required data-opcoes-horario></select>
            </label>
            <p class="form-subtitulo" data-sem-horario hidden>Não há horário livre neste laboratório nas próximas semanas.</p>
            <div class="modal-acoes">
                <button type="button" class="btn-secundario" data-fechar>Fechar</button>
                <button type="submit" class="btn-primario" data-salvar>Mudar horário</button>
            </div>
        </form>
    </div>
</dialog>

<!-- modal: mudar turma -->
<dialog id="dlg-mudar-turma" class="modal" aria-labelledby="dlg-mudar-turma-titulo">
    <div class="modal-corpo">
        <h2 id="dlg-mudar-turma-titulo">Mudar turma</h2>
        <p class="form-subtitulo" data-resumo></p>
        <form class="form-agendamento" method="post" action="gerenciar_agendamentos.php">
            <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">
            <input type="hidden" name="acao" value="mudar_turma">
            <input type="hidden" name="id" value="" data-campo-id>
            <label>Nova turma <small>(do mesmo período do agendamento)</small>
                <select name="turma" required data-turmas>
                    <option value="">Escolha a turma…</option>
                    <?= opcoesDeTurma() ?>
                </select>
            </label>
            <div class="modal-acoes">
                <button type="button" class="btn-secundario" data-fechar>Fechar</button>
                <button type="submit" class="btn-primario">Mudar turma</button>
            </div>
        </form>
    </div>
</dialog>

<?php require __DIR__ . '/componentes/modal_agendamento.php'; ?>

<script type="application/json" id="horarios-json"><?= json_encode($horariosPorId, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
<script src="js/gerenciar_agendamentos.js" defer></script>
</body>
</html>
