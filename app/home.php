<?php
/* home.php - tela inicial: régua de horários, indicadores e ações do dia. */

require __DIR__ . '/logica/reservas_regras.php';
exigirLogin();

/* dados da página */
$paginaAtual = 'inicio';
$podeAgendar = podeAgendar();
$ehGestor    = ehGestor();
$ehTecnico   = ehTecnico();   // só o técnico vê a quantidade de alunos na sala
$meuId       = usuarioId();

$hojeYmd = date('Y-m-d');

$agoraReal     = (int)date('G') * 60 + (int)date('i');
$simulando     = isset($_GET['minutos']);
// régua 07:30 a 22:15, com abertura (07:45) e fechamento (22:00) marcados
const REGUA_INI = 450;    // 07:30
const REGUA_FIM = 1335;   // 22:15
const ABERTURA  = 465;    // 07:45
const FECHAMENTO = 1320;  // 22:00

$agoraSimulado = $simulando ? max(REGUA_INI, min(REGUA_FIM, (int)$_GET['minutos'])) : $agoraReal;
$valorRegua    = max(REGUA_INI, min(REGUA_FIM, $agoraSimulado));

$reservasSemana = reservasDaSemana($agendamentos, segundaDaSemana($hojeYmd), $hojeYmd, $agoraSimulado);
$reservasHoje   = array_values(array_filter($reservasSemana, fn ($r) => $r['data'] === $hojeYmd));
$emUsoAgora     = labsEmUso();
$liberaveis     = array_values(array_filter($reservasHoje, fn ($r) => ($r['status'] ?? '') === 'liberavel'));

$porLab = [];
foreach ($reservasHoje as $r) {
    $porLab[$r['lab_slug']][$r['periodo']][] = $r;
}

// aluno: aulas da turma dele (hoje até o fim da semana que vem)
$ehAluno      = (perfilAtual() === 'Aluno');
$turmaAluno   = (string)($_SESSION['turma'] ?? '');
$turmaInfo    = interpretarTurma($turmaAluno);   // null se a turma ainda estiver no formato antigo
$aulasTurma   = ($ehAluno && $turmaInfo) ? aulasDaTurma($turmaInfo['codigo'], $agendamentos, $hojeYmd, $agoraSimulado) : [];

require_once __DIR__ . '/logica/feriados.php';
$feriadoHoje   = nomeFeriado($hojeYmd);        // nome do feriado de hoje (ou null)
$fechadoHoje   = motivoDiaFechado($hojeYmd);   // feriado ou fim de semana: os laboratórios não abrem, todos os horários ficam indisponíveis
$rotuloFechado = $feriadoHoje !== null ? 'feriado' : 'fim de semana';
$horaFormatada = sprintf('%02d:%02d', intdiv($agoraSimulado, 60), $agoraSimulado % 60);
$primeiroNome  = explode(' ', trim(usuarioNome()))[0];
$csrf          = csrfToken();

$diasSemana = ['domingo', 'segunda-feira', 'terça-feira', 'quarta-feira', 'quinta-feira', 'sexta-feira', 'sábado'];
$meses      = [1 => 'janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];
$dataExtenso = $diasSemana[(int)date('w')] . ', ' . date('j') . ' de ' . $meses[(int)date('n')];

/* estado das reservas */
const LIMITES_PERIODO = ['m' => [465, 660], 't' => [825, 1020], 'n' => [1185, 1320]];   // 7:45–11:00 · 13:45–17:00 · 19:45–22:00
const CLASSE_PERIODO  = ['m' => 'manha', 't' => 'tarde', 'n' => 'noite'];

$pctAgora = round((($valorRegua - REGUA_INI) / (REGUA_FIM - REGUA_INI)) * 100, 2);

// faixa de alunos informada no agendamento (1–8, 9–16, 17–24, 25–32 ou 32+); turmas fixas não informam
function rotuloFaixaAlunos(array $r): string {
    $f = (string)($r['alunos_faixa'] ?? '');
    if ($f === '') return 'Não informada';
    if ($f === FAIXA_MAIS_32) return '32+ alunos';
    return isset(FAIXAS_ALUNOS[$f]) ? FAIXAS_ALUNOS[$f] . ' alunos' : $f . ' alunos';
}

function checkinFeito(array $r): bool {
    return !empty($r['checkin_feito'] ?? $r['checkin'] ?? $r['ci'] ?? false);
}

/* responsável pela reserva: foto de perfil (ampliável) e quem pode ver o check-in */
require_once __DIR__ . '/logica/usuarios.php';
require_once __DIR__ . '/logica/fotos_semente.php';   // fotoUrlDoUsuario()

// "Prof. William Reis" e "william reis" viram a mesma chave
function chaveNomeResp(string $nome): string {
    $n = mb_strtolower(trim($nome));
    $n = preg_replace('/^profa?\.?\s+/u', '', $n) ?? $n;
    $n = strtr($n, ['á'=>'a','à'=>'a','â'=>'a','ã'=>'a','é'=>'e','ê'=>'e','í'=>'i','ó'=>'o','ô'=>'o','õ'=>'o','ú'=>'u','ç'=>'c']);
    return trim((string)preg_replace('/\s+/u', ' ', $n));
}

$respPorId = $respPorEmail = $respPorNome = [];
try {
    foreach (pdoUsuarios()->query("SELECT id, nome, email, foto_perfil FROM usuarios WHERE perfil IN ('Professor', 'Técnico')")->fetchAll() as $u) {
        $respPorId[(int)$u['id']] = $respPorEmail[mb_strtolower($u['email'])] = $respPorNome[chaveNomeResp($u['nome'])] = $u;
    }
} catch (Throwable $e) {
    error_log('LabSchedule home (responsáveis): ' . $e->getMessage());
}

// conta do responsável: pelo id do dono, pelo e-mail do dono ou (turma fixa) pelo nome
function contaDoResponsavel(array $r): ?array {
    global $respPorId, $respPorEmail, $respPorNome;
    if (!empty($r['usuario_id']) && isset($respPorId[(int)$r['usuario_id']])) return $respPorId[(int)$r['usuario_id']];
    $dono = mb_strtolower((string)($r['dono'] ?? ''));
    if ($dono !== '' && isset($respPorEmail[$dono])) return $respPorEmail[$dono];
    return $respPorNome[chaveNomeResp((string)($r['resp'] ?? ''))] ?? null;
}

// agendamento do professor logado (dele no banco ou turma fixa em nome dele)
function reservaEhMinha(array $r, ?array $conta): bool {
    if (($r['origem'] ?? '') === 'banco' && ($r['dono'] ?? '') !== '' && $r['dono'] === usuarioId()) return true;
    return $conta !== null && (int)$conta['id'] === (int)($_SESSION['uid'] ?? 0);
}

// check-in: técnico vê em todas · professor só na própria reserva · aluno nunca
function podeVerCheckin(array $r, ?array $conta): bool {
    if (ehTecnico()) return true;
    return perfilAtual() === 'Professor' && reservaEhMinha($r, $conta);
}

// mesma regra do home.js, para a página já abrir com as cores certas
function estadoReserva(array $r, int $agora): string {
    [$ini, $fim] = LIMITES_PERIODO[$r['periodo']];
    if ($agora >= $fim) return 's-done';
    if ($agora < $ini)  return 's-soon';
    if (checkinFeito($r)) return 's-use';
    return $agora > $ini + 15 ? 's-ghost' : 's-wait';
}
?>
<!doctype html>
<html lang="pt-BR">
<head>
<?php require __DIR__ . '/componentes/icones.php'; ?>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#073b55">
    <title>Início — LabSchedule Academy</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:opsz,wght@12..96,500;12..96,800&family=Instrument+Sans:wght@400;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="css/fixos.css">
    <link rel="stylesheet" href="css/home.css?v=<?= @filemtime(__DIR__ . '/css/home.css') ?>">
    <link rel="stylesheet" href="css/agendamento.css?v=4">   <!-- estilo do modal "Novo agendamento" -->
</head>
<body>

<?php require __DIR__ . '/nav.php'; ?>

<main class="conteudo painel">

        <div class="card simbar" id="simbar"
             data-agora="<?= $agoraSimulado ?>" data-real="<?= $agoraReal ?>" data-seg="<?= (int)date('s') ?>"
             data-simulando="<?= $simulando ? 1 : 0 ?>"<?= $fechadoHoje ? ' data-fechado="' . e($rotuloFechado) . '"' : '' ?>>
            <span class="disp" id="clock"><?= $horaFormatada ?></span>
            <div class="regua">
                <input type="range" id="sl" min="<?= REGUA_INI ?>" max="<?= REGUA_FIM ?>" step="1" value="<?= $valorRegua ?>" aria-label="Horário de hoje (arraste para simular)">
                <span class="regua__marca regua__marca--abre" style="--p: <?= round((ABERTURA - REGUA_INI) / (REGUA_FIM - REGUA_INI), 4) ?>"><i></i>abertura 7:45</span>
                <span class="regua__marca regua__marca--fecha" style="--p: <?= round((FECHAMENTO - REGUA_INI) / (REGUA_FIM - REGUA_INI), 4) ?>"><i></i>fechamento 22:00</span>
            </div>
            <span class="chip" id="sim-estado"><?= $simulando ? 'simulando' : 'ao vivo' ?></span>
            <button type="button" class="btn" id="sim-agora"<?= $simulando ? '' : ' hidden' ?>>Voltar para agora</button>
        </div>

        <?php if ($fechadoHoje): ?>
            <p class="reserva-aviso" role="status"><?= $feriadoHoje !== null ? '🏖 Hoje é feriado (' . e($feriadoHoje) . ')' : '🏖 Hoje é fim de semana' ?>: os laboratórios não abrem e todos os horários estão <strong>indisponíveis</strong>.</p>
        <?php endif; ?>

        <div class="cabecalho">
            <div>
                <?php if ($ehGestor): ?>
                    <h1>Painel de hoje</h1>
                    <p><?= e($dataExtenso) ?></p>
                <?php else: ?>
                    <h1>Fala, <?= e($primeiroNome) ?>!</h1>
                    <p>Aqui todo mundo vê o mesmo horário.</p>
                <?php endif; ?>
            </div>
            <?php if ($podeAgendar): ?>
                <button type="button" class="btn btn-p" id="btn-novo-agendamento" data-abrir="dlg-agendamento">+ Novo agendamento</button>
            <?php endif; ?>
        </div>

        <?php if ($ehAluno): ?>
            <section class="card aulas-turma" aria-labelledby="titulo-aulas-turma">
                <div class="aulas-turma-topo">
                    <h2 id="titulo-aulas-turma">Aulas da minha turma</h2>
                    <?php if ($turmaInfo): ?><span class="chip">Turma <?= e($turmaInfo['codigo']) ?></span><?php endif; ?>
                </div>
                <?php if (!$turmaInfo): ?>
                    <p class="aulas-turma-vazio">
                        Defina a sua turma em <b>Meu perfil → Editar perfil</b> (curso, semestre e período) para ver aqui as aulas no laboratório.
                    </p>
                <?php elseif (!$aulasTurma): ?>
                    <p class="aulas-turma-vazio">Nenhuma aula da turma <?= e($turmaInfo['codigo']) ?> no laboratório até o fim da semana que vem.</p>
                <?php else: ?>
                    <p class="aulas-turma-sub"><?= e($turmaInfo['nome_curso']) ?> · <?= (int)$turmaInfo['semestre'] ?>º semestre · <?= e($turmaInfo['turno']) ?></p>
                    <ul class="aulas-turma-lista">
                        <?php foreach ($aulasTurma as $i => $a):
                            $tsAula   = strtotime($a['data']);
                            $ehHoje   = $a['data'] === $hojeYmd;
                            $quandoTx = $ehHoje ? 'Hoje' : ($a['data'] === date('Y-m-d', strtotime('+1 day')) ? 'Amanhã'
                                      : ucfirst($diasSemana[(int)date('w', $tsAula)]) . ', ' . date('d/m', $tsAula));
                            $estado = $a['bloqueio'] ? 'bloqueada' : (match ($a['status']) {
                                'em-uso', 'aguardando' => 'andamento', 'concluido' => 'concluida', 'pendente' => 'pendente', default => 'agendada',
                            });
                            $estadoTx = ['bloqueada' => '🚧 Laboratório bloqueado', 'andamento' => 'Em andamento', 'concluida' => 'Concluída',
                                         'pendente' => 'Aguardando confirmação do professor', 'agendada' => 'Agendada'][$estado];
                        ?>
                            <li class="aula-item aula-<?= $estado ?><?= $ehHoje ? ' aula-hoje' : '' ?>">
                                <div class="aula-data">
                                    <strong><?= e($quandoTx) ?></strong>
                                    <span><?= e($a['inicio']) ?>–<?= e($a['fim']) ?></span>
                                </div>
                                <div class="aula-info">
                                    <strong><?= e($labs[$a['lab_slug']] ?? $a['lab_slug']) ?></strong>
                                    <span><?= e($a['resp']) ?></span>
                                    <?php if ($a['bloqueio']): ?><small>Motivo: <?= e($a['bloqueio']['motivo']) ?>. Procure a coordenação.</small><?php endif; ?>
                                </div>
                                <span class="aula-estado"><?= e($estadoTx) ?></span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </section>
        <?php endif; ?>

        <section class="indicadores-uso" aria-label="Resumo de hoje">
            <?php if ($ehGestor): ?>
                <div class="card indicador">
                    <span class="indicador-valor indicador-valor-aviso" id="cnt-liberaveis"><?= count($liberaveis) ?></span>
                    <span class="indicador-rotulo">liberáveis</span>
                </div>
            <?php else: ?>
                <div class="card indicador">
                    <span class="indicador-valor indicador-valor-primario"><?= count($reservasHoje) ?></span>
                    <span class="indicador-rotulo">agendamentos hoje</span>
                </div>
            <?php endif; ?>
            <div class="card indicador">
                <span class="indicador-valor indicador-valor-primario" id="cnt-emuso" data-total="<?= count($labs) ?>"><?= count($emUsoAgora) ?>/<?= count($labs) ?></span>
                <span class="indicador-rotulo">labs em uso</span>
            </div>
        </section>

        <?php if ($ehGestor): ?>
        <section class="card secao" aria-labelledby="tit-precisa">
            <h2 id="tit-precisa">Precisa de você</h2>
            <?php if (!$liberaveis): ?>
                <p class="vazio">Tudo certo por aqui.</p>
            <?php else: ?>
            <ul class="pendencias">
                <?php foreach ($liberaveis as $r): ?>
                    <li class="pendencia">
                        <div>
                            <strong><?= e($r['turma']) ?></strong>
                            <small><?= e($labs[$r['lab_slug']] ?? $r['lab_slug']) ?> · sem check-in há <?= max(15, $agoraSimulado - minutos(PERIODOS[$r['periodo']]['inicio'])) ?> min</small>
                        </div>
                        <?php if (podeCancelarReserva($r, time())['pode']): ?>   <!-- técnico: qualquer uma · professor: só a própria -->
                        <form method="post" action="reserva_acoes.php">
                            <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
                            <input type="hidden" name="acao" value="liberar">
                            <input type="hidden" name="id" value="<?= (int)($r['id'] ?? 0) ?>">
                            <button type="submit" class="btn btn-p">Liberar</button>
                        </form>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
            <?php endif; ?>
        </section>
        <?php endif; ?>

        <section class="card secao" aria-labelledby="tit-periodo">
            <h2 id="tit-periodo">Hoje por período</h2>
            <div class="rolagem">
                <div class="linha-tempo">
                    <div></div>
                    <div class="linha-tempo__eixo">
                        <span class="periodo periodo--manha"><b>Manhã</b> 7:45–11:00</span>
                        <span class="periodo periodo--tarde"><b>Tarde</b> 13:45–17:00</span>
                        <span class="periodo periodo--noite"><b>Noite</b> 19:45–22:00</span>
                    </div>

                    <?php $primeiro = true; foreach ($labs as $slug => $nomeLab):
                        $maxEmpilhadas = 1;
                        foreach (['m', 't', 'n'] as $k) $maxEmpilhadas = max($maxEmpilhadas, count($porLab[$slug][$k] ?? []));
                        $altura = 8 + $maxEmpilhadas * 32 + 4;
                    ?>
                        <div class="linha-tempo__lab" data-clicavel="1">
                            <strong><?= e($nomeLab) ?></strong>
                            <small><?= $fechadoHoje ? 'Indisponível (' . $rotuloFechado . ')' : (isset($emUsoAgora[$slug]) ? 'Em uso agora' : 'Livre agora') ?></small>
                        </div>
                        <div class="linha-tempo__trilho<?= $primeiro ? ' linha-tempo__trilho--primeiro' : '' ?>"
                             data-lab="<?= e($slug) ?>"
                             style="--agora: <?= $pctAgora ?>%; min-height: <?= max(44, $altura) ?>px;">
                            <?php foreach (['m', 't', 'n'] as $chave): ?>
                                <span class="faixa faixa--<?= CLASSE_PERIODO[$chave] ?>" aria-hidden="true"></span>
                                <?php
                                $lista = $porLab[$slug][$chave] ?? [];
                                foreach ($lista as $i => $r):
                                    $conflito = !empty($r['conflito']) || count($lista) > 1;
                                    $idTpl = 'tpl-res-' . e($slug . '-' . $chave . '-' . $i);
                                    $contaResp = contaDoResponsavel($r);
                                    $fotoResp  = $contaResp ? fotoUrlDoUsuario($contaResp) : '';
                                    $verCheckin = podeVerCheckin($r, $contaResp);
                                ?>
                                    <button type="button"
                                            class="reserva reserva--<?= CLASSE_PERIODO[$chave] ?> <?= estadoReserva($r, $agoraSimulado) ?><?= $conflito ? ' cf' : '' ?>"
                                            style="top: <?= 4 + $i * 32 ?>px;"
                                            data-periodo-chave="<?= $chave ?>"
                                            data-checkin-feito="<?= checkinFeito($r) ? 1 : 0 ?>"
                                            data-detalhe="<?= $idTpl ?>"
                                            title="<?= e($r['turma']) ?>">
                                        <?= $conflito ? '⚠ ' : '' ?><?= e($r['turma']) ?>
                                    </button>
                                    <template id="<?= $idTpl ?>">
                                        <h2>
                                            <?= e($r['turma']) ?>
                                            <?php if ($verCheckin): ?>
                                                <span class="selo <?= checkinFeito($r) ? 'selo-disponivel' : 'selo-manutencao' ?>"><?= checkinFeito($r) ? 'Check-in feito' : 'Check-in pendente' ?></span>
                                            <?php endif; ?>
                                        </h2>
                                        <dl class="reserva-detalhes">
                                            <dt>Laboratório</dt><dd><?= e($nomeLab) ?></dd>
                                            <dt>Período</dt><dd><?= e(PERIODOS[$chave]['rotulo'] ?? $chave) ?></dd>
                                            <?php if (!empty($r['resp'])): ?>
                                                <dt>Responsável</dt>
                                                <dd class="reserva-resp">
                                                    <button type="button" class="reserva-resp-foto" data-ampliar-foto data-nome="<?= e($r['resp']) ?>"
                                                            title="Ampliar foto" aria-label="Ampliar a foto de <?= e($r['resp']) ?>">
                                                        <?php if ($fotoResp !== ''): ?>
                                                            <img src="<?= e($fotoResp) ?>" alt="">
                                                        <?php else: ?>
                                                            <span aria-hidden="true"><?= e(mb_strtoupper(mb_substr(trim(preg_replace('/^profa?\.?\s+/ui', '', $r['resp'])), 0, 1))) ?></span>
                                                        <?php endif; ?>
                                                    </button>
                                                    <span><?= e($r['resp']) ?></span>
                                                </dd>
                                            <?php endif; ?>
                                            <?php if ($verCheckin && !empty($r['checkin_em'])): ?>
                                                <dt>Check-in</dt><dd><?= e(date('H:i', strtotime($r['checkin_em']))) ?></dd>
                                            <?php endif; ?>
                                            <?php if ($ehTecnico): ?>
                                                <dt>Alunos na sala</dt><dd><strong class="reserva-alunos"><?= e(rotuloFaixaAlunos($r)) ?></strong></dd>
                                            <?php endif; ?>
                                        </dl>
                                        <?php if ($conflito): ?>
                                            <p class="reserva-aviso">⚠ Conflito com outra reserva neste período.</p>
                                        <?php endif; ?>
                                        <p class="reserva-link"><a class="link" href="agenda.php?lab=<?= e($slug) ?>">Ver na Agenda</a></p>
                                    </template>
                                <?php endforeach; ?>
                            <?php endforeach; ?>
                            <span class="agora" aria-hidden="true"></span>
                        </div>
                    <?php $primeiro = false; endforeach; ?>
                </div>
            </div>
        </section>

        <?php renderRodape(); ?>
    </main>

<dialog id="dlg-reserva" class="modal" aria-label="Detalhes da reserva">
    <div class="modal-corpo">
        <div id="dlg-reserva-corpo"></div>
        <form method="dialog" class="modal-acoes">
            <button class="btn-secundario">Fechar</button>
        </form>
    </div>
</dialog>

<dialog id="dlg-foto-resp" class="modal" aria-label="Foto do responsável">
    <div class="modal-corpo foto-resp-corpo">
        <div class="foto-resp-grande" id="foto-resp-grande"></div>
        <h3 id="foto-resp-nome"></h3>
        <form method="dialog" class="modal-acoes">
            <button class="btn-secundario">Fechar</button>
        </form>
    </div>
</dialog>

<?php if ($podeAgendar) require __DIR__ . '/componentes/modal_agendamento.php'; ?>   <!-- modal aberto pelo botão "+ Novo agendamento" -->
<script src="js/home.js?v=<?= @filemtime(__DIR__ . '/js/home.js') ?>" defer></script>
</body>
</html>