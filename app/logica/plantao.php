<?php
/* plantao.php - plantão do técnico: entrar, sair e quem está de plantão. */

require_once __DIR__ . '/diario_dados.php';   // registrarDiario() + conexão

/* configuração */
const PLANTAO_SAIDA_AUTOMATICA = '22:00:00';
const PLANTAO_TOLERANCIA_FECHAR = 25;   // segundos entre "aba fechada" e o encerramento (trocar de página ou atualizar cancela)

function formatarDuracao(int $segundos): string
{
    $min = intdiv(max(0, $segundos), 60);
    if ($min < 1) return 'menos de 1 min';
    $h = intdiv($min, 60);
    $m = $min % 60;
    return $h > 0 ? $h . ' h' . ($m ? ' ' . $m . ' min' : '') : $m . ' min';
}

/* encerramento automático */
function encerrarPlantoesEsquecidos(): void
{
    static $feito = false;
    if ($feito) return;
    $feito = true;

    encerrarPlantoesDeAbaFechada();

    $pdo = bancoReservas();
    if (!$pdo) return;
    try {
        $st = $pdo->prepare('SELECT p.id, p.entrada_em, u.nome FROM plantoes p JOIN usuarios u ON u.id = p.usuario_id
                             WHERE p.saida_em IS NULL AND p.entrada_em < ?');
        $st->execute([date('Y-m-d') . ' 00:00:00']);
        foreach ($st->fetchAll() as $p) {
            $entrada = strtotime($p['entrada_em']);
            $fim     = max($entrada, strtotime(substr($p['entrada_em'], 0, 10) . ' ' . PLANTAO_SAIDA_AUTOMATICA));
            $up = $pdo->prepare('UPDATE plantoes SET saida_em = ?, encerrado_auto = 1 WHERE id = ? AND saida_em IS NULL');
            $up->execute([date('Y-m-d H:i:s', $fim), (int)$p['id']]);
            if ($up->rowCount() === 1) {
                registrarDiario('Plantão de ' . $p['nome'] . ' encerrado automaticamente às ' . date('H:i', $fim)
                    . ' (a saída não foi registrada). Duração contada: ' . formatarDuracao($fim - $entrada) . '.', 'Sistema', '');
            }
        }
    } catch (Throwable $e) {
        error_log('LabSchedule plantão (encerrar esquecidos): ' . $e->getMessage());
    }
}

function encerrarPlantoesDeAbaFechada(): void
{
    $pdo = bancoReservas();
    if (!$pdo) return;
    try {
        $st = $pdo->prepare('SELECT p.id, p.entrada_em, p.saida_pendente_em, u.nome FROM plantoes p JOIN usuarios u ON u.id = p.usuario_id
                             WHERE p.saida_em IS NULL AND p.saida_pendente_em IS NOT NULL AND p.saida_pendente_em < ?');
        $st->execute([date('Y-m-d H:i:s', time() - PLANTAO_TOLERANCIA_FECHAR)]);
        foreach ($st->fetchAll() as $p) {
            $entrada = strtotime($p['entrada_em']);
            $fim     = max($entrada, strtotime($p['saida_pendente_em']));
            $up = $pdo->prepare('UPDATE plantoes SET saida_em = ?, encerrado_auto = 1 WHERE id = ? AND saida_em IS NULL');
            $up->execute([date('Y-m-d H:i:s', $fim), (int)$p['id']]);
            if ($up->rowCount() === 1) {
                registrarDiario('Plantão de ' . $p['nome'] . ' encerrado automaticamente às ' . date('H:i', $fim)
                    . ' (o site foi fechado). Duração: ' . formatarDuracao($fim - $entrada) . '.', 'Sistema', '');
            }
        }
    } catch (Throwable $e) {
        error_log('LabSchedule plantão (aba fechada): ' . $e->getMessage());
    }
}

/* aba fechada */
// a aba do técnico foi fechada (ou saiu do site)
function plantaoFechando(int $uid): void
{
    $pdo = bancoReservas();
    if (!$pdo || $uid <= 0) return;
    try {
        $pdo->prepare('UPDATE plantoes SET saida_pendente_em = ? WHERE usuario_id = ? AND saida_em IS NULL')
            ->execute([date('Y-m-d H:i:s'), $uid]);
    } catch (Throwable $e) {
        error_log('LabSchedule plantaoFechando: ' . $e->getMessage());
    }
}

// o técnico abriu outra página do site
function plantaoRetomar(int $uid): void
{
    $pdo = bancoReservas();
    if (!$pdo || $uid <= 0) return;
    try {
        $pdo->prepare('UPDATE plantoes SET saida_pendente_em = NULL WHERE usuario_id = ? AND saida_em IS NULL AND saida_pendente_em IS NOT NULL')
            ->execute([$uid]);
    } catch (Throwable $e) {
        error_log('LabSchedule plantaoRetomar: ' . $e->getMessage());
    }
}

/* entrar e sair */
// o plantão aberto desse técnico, ou null
function plantaoAberto(int $uid): ?array
{
    $pdo = bancoReservas();
    if (!$pdo || $uid <= 0) return null;
    encerrarPlantoesEsquecidos();
    try {
        $st = $pdo->prepare('SELECT id, entrada_em FROM plantoes WHERE usuario_id = ? AND saida_em IS NULL');
        $st->execute([$uid]);
        return $st->fetch() ?: null;
    } catch (Throwable $e) {
        error_log('LabSchedule plantaoAberto: ' . $e->getMessage());
        return null;
    }
}

// Técnicos de plantão agora, do que entrou primeiro para o último
function tecnicosDePlantao(): array
{
    $pdo = bancoReservas();
    if (!$pdo) return [];
    encerrarPlantoesEsquecidos();
    try {
        return $pdo->query('SELECT p.usuario_id, u.nome, p.entrada_em FROM plantoes p JOIN usuarios u ON u.id = p.usuario_id
                            WHERE p.saida_em IS NULL ORDER BY p.entrada_em')->fetchAll();
    } catch (Throwable $e) {
        error_log('LabSchedule tecnicosDePlantao: ' . $e->getMessage());
        return [];
    }
}

// o técnico entra de plantão
function iniciarPlantao(int $uid): string
{
    $pdo = bancoReservas();
    if (!$pdo || $uid <= 0) return 'erro';
    encerrarPlantoesEsquecidos();
    try {
        $pdo->prepare('INSERT INTO plantoes (usuario_id, entrada_em) VALUES (?, ?)')->execute([$uid, date('Y-m-d H:i:s')]);
    } catch (PDOException $e) {
        if ($e->getCode() === '23000') return 'ja';   // índice único: já tem plantão aberto
        error_log('LabSchedule iniciarPlantao: ' . $e->getMessage());
        return 'erro';
    }
    registrarDiario('Iniciou o plantão: técnico disponível para chamados e problemas.');
    return 'ok';
}

// o técnico encerra o plantão
function encerrarPlantao(int $uid): ?int
{
    $pdo = bancoReservas();
    if (!$pdo || $uid <= 0) return null;
    $aberto = plantaoAberto($uid);
    if (!$aberto) return null;
    try {
        $agora = time();
        $st = $pdo->prepare('UPDATE plantoes SET saida_em = ? WHERE id = ? AND saida_em IS NULL');
        $st->execute([date('Y-m-d H:i:s', $agora), (int)$aberto['id']]);
        if ($st->rowCount() !== 1) return null;
        $duracao = max(0, $agora - strtotime($aberto['entrada_em']));
        registrarDiario('Encerrou o plantão (' . formatarDuracao($duracao) . ').');
        return $duracao;
    } catch (Throwable $e) {
        error_log('LabSchedule encerrarPlantao: ' . $e->getMessage());
        return null;
    }
}

/* registro e status */
// plantões dos últimos dias (mais novos primeiro)
function plantoesRecentes(int $dias = 7, int $limite = 60): array
{
    $pdo = bancoReservas();
    if (!$pdo) return [];
    encerrarPlantoesEsquecidos();
    try {
        $st = $pdo->prepare('SELECT u.nome, p.entrada_em, p.saida_em, p.encerrado_auto FROM plantoes p JOIN usuarios u ON u.id = p.usuario_id
                             WHERE p.entrada_em >= ? ORDER BY p.entrada_em DESC LIMIT ' . max(1, min(200, $limite)));
        $st->execute([date('Y-m-d 00:00:00', strtotime('-' . max(1, $dias - 1) . ' day'))]);
        return $st->fetchAll();
    } catch (Throwable $e) {
        error_log('LabSchedule plantoesRecentes: ' . $e->getMessage());
        return [];
    }
}

// faixa "Técnico de plantão agora: ..." (ou "nenhum"), para o Diário e para a Ajuda
function renderPlantaoStatus(array $tecnicos, string $classe = ''): string
{
    if ($tecnicos) {
        $nomes = array_map(fn ($t) => '<strong>' . e($t['nome']) . '</strong> <small>(desde ' . e(date('H:i', strtotime($t['entrada_em']))) . ')</small>', $tecnicos);
        return '<p class="plantao-status plantao-on ' . e($classe) . '" role="status"><span class="plantao-ponto" aria-hidden="true"></span>'
             . '<span>Técnico de plantão agora: ' . implode(', ', $nomes) . '.</span></p>';
    }
    return '<p class="plantao-status plantao-off ' . e($classe) . '" role="status"><span class="plantao-ponto" aria-hidden="true"></span>'
         . '<span>Nenhum técnico de plantão agora. Pedidos de suporte ficam registrados e são atendidos assim que houver técnico.</span></p>';
}
