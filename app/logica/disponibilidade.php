<?php
/* disponibilidade.php - quantos horários estão livres hoje (painel da tela de login). */

require_once __DIR__ . '/init.php';
require_once __DIR__ . '/turmas.php';
require_once __DIR__ . '/catalogo.php';     // laboratórios e horários fixos
require_once __DIR__ . '/bloqueios.php';    // bloqueios de laboratório
require_once __DIR__ . '/feriados.php';     // nomeFeriado(): feriado = nenhum horário livre

const DISP_DIAS_SEMANA = ['domingo', 'segunda-feira', 'terça-feira', 'quarta-feira', 'quinta-feira', 'sexta-feira', 'sábado'];

/*
 * Conta os horários livres de um dia (seg–sex), com a mesma regra da Agenda:
 * livre = período sem reserva (fixa ou do banco), sem bloqueio e que ainda não terminou.
 */
function disponibilidadeDoDia(string $ymd, int $agoraTs, array $labs, array $fixos): array
{
    $hoje   = date('Y-m-d', $agoraTs);
    $agoraM = (int)date('G', $agoraTs) * 60 + (int)date('i', $agoraTs);
    $semana = (int)date('N', strtotime($ymd)) - 1;   // 0 = segunda ... 4 = sexta
    $feriado = nomeFeriado($ymd) !== null;           // feriado: todos os horários indisponíveis

    $ocupado = [];
    if ($semana <= 4) {
        $liberados = periodosLiberados($ymd, $ymd);
        foreach ($fixos as $f) {
            if ((int)$f['dia'] !== $semana || isset($liberados[$f['lab'] . '|' . $ymd . '|' . $f['periodo']])) continue;
            $ocupado[$f['lab'] . '|' . $f['periodo']] = true;
        }
        foreach (reservasSalvas($ymd, $ymd) as $r) $ocupado[$r['lab_slug'] . '|' . $r['periodo']] = true;
    }
    $bloqueios = bloqueiosEntre($ymd, $ymd);

    $periodos = [];
    $livres = 0;
    $labsComVaga = [];
    foreach (PERIODOS as $chave => $p) {
        [$hi, $mi] = array_map('intval', explode(':', $p['inicio']));
        [$hf, $mf] = array_map('intval', explode(':', $p['fim']));
        $ini = $hi * 60 + $mi;
        $fim = $hf * 60 + $mf;
        $estado = 'aberto';
        if ($ymd === $hoje) $estado = $agoraM >= $fim ? 'encerrado' : ($agoraM >= $ini ? 'agora' : 'aberto');

        $n = 0;
        if ($semana <= 4 && !$feriado && $estado !== 'encerrado') {
            foreach (array_keys($labs) as $slug) {
                if (isset($ocupado[$slug . '|' . $chave])) continue;
                if (bloqueioDoHorario($bloqueios, $slug, $ymd, $chave)) continue;
                $n++;
                $labsComVaga[$slug] = true;
            }
        }
        $livres += $n;
        $periodos[] = ['rotulo' => $p['rotulo'], 'horario' => horarioDoPeriodo($chave), 'livres' => $n, 'estado' => $estado];
    }
    return ['livres' => $livres, 'labs_com_vaga' => count($labsComVaga), 'periodos' => $periodos];
}

/* Resumo para o painel: hoje; se hoje não tiver mais vaga, o próximo dia com vaga. */
function resumoDisponibilidade(?int $agoraTs = null): array
{
    $agoraTs = $agoraTs ?? time();
    $resumo = ['ok' => false, 'atualizado' => date('H:i', $agoraTs)];
    if (!bancoDisponivel()) return $resumo;

    try {
        $labs  = catalogoLabs();
        $fixos = catalogoHorariosFixos();
        $hoje  = date('Y-m-d', $agoraTs);

        $escolhido = null;
        $primeiro  = null;
        for ($n = 0; $n <= 14; $n++) {
            $ymd = date('Y-m-d', strtotime("+$n day", strtotime($hoje)));
            if ((int)date('N', strtotime($ymd)) > 5) { if ($n === 0) $primeiro = ['ymd' => $ymd, 'dados' => null]; continue; }
            $dados = disponibilidadeDoDia($ymd, $agoraTs, $labs, $fixos);
            if ($n === 0) $primeiro = ['ymd' => $ymd, 'dados' => $dados];
            if ($dados['livres'] > 0) { $escolhido = ['ymd' => $ymd, 'dados' => $dados]; break; }
        }
        $dia = $escolhido ?? $primeiro;
        $ts  = strtotime($dia['ymd']);
        $dados = $dia['dados'] ?? ['livres' => 0, 'labs_com_vaga' => 0, 'periodos' => []];

        $resumo = array_merge($resumo, $dados, [
            'ok'          => true,
            'eh_hoje'     => $dia['ymd'] === $hoje,
            'hoje_sem_vaga' => $dia['ymd'] !== $hoje,
            'data'        => date('d/m/Y', $ts),
            'dia_semana'  => DISP_DIAS_SEMANA[(int)date('w', $ts)],
            'total_labs'  => count($labs),
        ]);
    } catch (Throwable $e) {
        error_log('LabSchedule disponibilidade: ' . $e->getMessage());
        $resumo['ok'] = false;
    }
    return $resumo;
}

/* HTML do cartão (usado na página e no endpoint que atualiza sozinho). */
function renderDisponibilidade(array $d): string
{
    ob_start(); ?>
    <?php if (empty($d['ok'])): ?>
        <div class="disp-topo"><span class="disp-rotulo">Agenda de hoje</span></div>
        <p class="disp-vazio">Não consegui consultar a agenda agora. Tente de novo em instantes.</p>
    <?php else: ?>
        <div class="disp-topo">
            <span class="disp-rotulo"><?= $d['eh_hoje'] ? 'Hoje' : 'Próximo dia com vaga' ?> · <?= e($d['dia_semana']) ?>, <?= e($d['data']) ?></span>
            <span class="disp-hora" title="Horário do sistema">Atualizado às <?= e($d['atualizado']) ?></span>
        </div>
        <?php if ($d['livres'] > 0): ?>
            <p class="disp-principal">
                <strong><?= (int)$d['livres'] ?></strong>
                <span><?= $d['livres'] === 1 ? 'horário disponível' : 'horários disponíveis' ?> em
                    <b><?= (int)$d['labs_com_vaga'] ?></b> <?= $d['labs_com_vaga'] === 1 ? 'laboratório' : 'laboratórios' ?></span>
            </p>
            <?php if (!$d['eh_hoje']): ?>
                <p class="disp-nota">Hoje não há mais horários livres.</p>
            <?php endif; ?>
            <ul class="disp-periodos">
                <?php foreach ($d['periodos'] as $p): ?>
                    <li class="disp-<?= e($p['estado']) ?>">
                        <b><?= e($p['rotulo']) ?></b>
                        <small><?= e($p['horario']) ?></small>
                        <span><?= $p['estado'] === 'encerrado' ? 'Encerrado' : ((int)$p['livres'] . ' livre' . ($p['livres'] === 1 ? '' : 's')) ?></span>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php else: ?>
            <p class="disp-vazio">Sem horários livres nos próximos dias úteis.</p>
        <?php endif; ?>
    <?php endif;
    return trim((string)ob_get_clean());
}
