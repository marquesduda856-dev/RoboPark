<?php
/* avisos_checkin.php - avisos do sistema sobre check-in, calculados na hora a partir das reservas. */

require_once __DIR__ . '/agenda_dados.php';

/* avisos */
// avisos de uma lista de reservas, do mais novo para o mais antigo
function avisosCheckin(array $reservas, int $agoraTs): array
{
    $avisos = [];
    foreach ($reservas as $r) {
        $conf = $r['confirmacao'] ?? 'Confirmado';

        if ($conf === 'Cancelado') {   // cancelada (por quem fez ou pelo sistema): só o aviso de cancelamento
            if (!empty($r['lembrete_em'])) $avisos[] = ['tipo' => 'lembrete', 'ts' => strtotime($r['lembrete_em']), 'r' => $r];
            if (!empty($r['cancelado_em'])) $avisos[] = ['tipo' => 'cancelado', 'ts' => strtotime($r['cancelado_em']), 'r' => $r];
            continue;
        }
        if (!empty($r['lembrete_em']) && $conf === 'Pendente') {   // mensagem "confirme em até 10 minutos"
            $avisos[] = ['tipo' => 'lembrete', 'ts' => strtotime($r['lembrete_em']), 'r' => $r];
        }
        if (empty($r['checkin_em']) && empty($r['checkin']) && $conf !== 'Pendente') {
            $limite = tsReserva($r, 'inicio') + TOLERANCIA_MIN * 60;
            if ($agoraTs >= $limite) $avisos[] = ['tipo' => 'sem-checkin', 'ts' => $limite, 'r' => $r];
        }
        if (!empty($r['checkin_em']))  $avisos[] = ['tipo' => 'checkin',  'ts' => strtotime($r['checkin_em']),  'r' => $r];
        if (!empty($r['checkout_em'])) $avisos[] = ['tipo' => 'checkout', 'ts' => strtotime($r['checkout_em']), 'r' => $r];
    }
    usort($avisos, fn ($a, $b) => $b['ts'] <=> $a['ts']);
    return $avisos;
}

// "14:05" se for hoje; "qui, 12/11 às 14:05" nos outros dias
function rotuloQuando(int $ts, int $agoraTs): string
{
    if (date('Y-m-d', $ts) === date('Y-m-d', $agoraTs)) return date('H:i', $ts);
    return DIAS_SEMANA[(int)date('w', $ts)] . ', ' . date('d/m', $ts) . ' às ' . date('H:i', $ts);
}

// desenha a lista de avisos
function renderAvisos(array $avisos, array $labs, bool $abreviar, string $mensagemVazia, int $agoraTs): void
{
    if (!$avisos) {
        echo '<p class="avisos-vazio">' . e($mensagemVazia) . '</p>';
        return;
    }
    $rotulos = [
        'sem-checkin' => ['⏰', 'Sem check-in após 15 minutos'],
        'checkin'     => ['✅', 'Check-in feito'],
        'checkout'    => ['🏁', 'Check-out feito'],
        'lembrete'    => ['⏳', 'Confirme seu agendamento'],
        'cancelado'   => ['❌', 'Agendamento cancelado'],
    ];
    echo '<ul class="avisos-sistema">';
    foreach ($avisos as $a) {
        [$icone, $titulo] = $rotulos[$a['tipo']];
        $r    = $a['r'];
        $nome = trim((string)($r['resp'] ?? ''));
        if ($abreviar && $nome !== '') $nome = nomeAbreviado($nome);
        $lab  = $labs[$r['lab_slug']] ?? $r['lab_slug'];
        $quando = rotuloQuando($a['ts'], $agoraTs);

        echo '<li class="aviso-sis aviso-sis-' . e($a['tipo']) . '">';
        echo '<span class="aviso-sis-icone" aria-hidden="true">' . $icone . '</span>';
        echo '<div class="aviso-sis-texto"><strong>' . e($titulo) . '</strong>';
        if ($a['tipo'] === 'sem-checkin') {
            echo '<span>Aviso enviado pelo sistema às ' . e($quando) . ' (horário da reserva: ' . e($r['inicio']) . ')</span>';
        } elseif ($a['tipo'] === 'lembrete') {
            echo '<span>Mensagem enviada pelo sistema às ' . e($quando) . ': confirme em até ' . LEMBRETE_CONFIRMACAO_MIN . ' minutos ou o agendamento será cancelado.</span>';
        } elseif ($a['tipo'] === 'cancelado') {
            $por = trim((string)($r['cancelado_por'] ?? ''));
            echo '<span>Cancelado às ' . e($quando) . ' por ' . e($por === 'Sistema' || $por === '' ? 'o sistema (falta de confirmação)' : ($abreviar ? nomeAbreviado($por) : $por)) . '. O horário voltou para a Agenda.</span>';
        } else {
            echo '<span>' . ($a['tipo'] === 'checkin' ? 'Check-in' : 'Check-out') . ' às ' . e($quando) . '</span>';
        }
        echo '<span>' . e($lab) . ' · Turma ' . e($r['turma']) . ' · ' . e(date('d/m', strtotime($r['data']))) . ' ' . e($r['inicio']) . '</span>';
        if ($nome !== '' && $a['tipo'] !== 'cancelado') {
            echo '<span>' . ($a['tipo'] === 'sem-checkin' ? 'Responsável: ' : 'Feito por: ') . e($nome) . '</span>';
        }
        echo '</div></li>';
    }
    echo '</ul>';
}
