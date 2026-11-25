<?php
/* busca.php - busca global do topo; devolve as sugestões em JSON. */

require_once __DIR__ . '/logica/agenda_dados.php';
require_once __DIR__ . '/logica/diario_dados.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, max-age=0');

$q = trim((string)($_GET['q'] ?? ''));
if (mb_strlen($q) < 2) {
    echo json_encode(['resultados' => []], JSON_UNESCAPED_UNICODE);
    exit;
}
if (mb_strlen($q) > 80) $q = mb_substr($q, 0, 80);

$normalizar = static function ($valor): string {
    $valor = mb_strtolower((string)$valor, 'UTF-8');
    return strtr($valor, [
        'á'=>'a','à'=>'a','ã'=>'a','â'=>'a','ä'=>'a',
        'é'=>'e','è'=>'e','ê'=>'e','ë'=>'e',
        'í'=>'i','ì'=>'i','î'=>'i','ï'=>'i',
        'ó'=>'o','ò'=>'o','õ'=>'o','ô'=>'o','ö'=>'o',
        'ú'=>'u','ù'=>'u','û'=>'u','ü'=>'u','ç'=>'c'
    ]);
};
$termo = $normalizar($q);
$achados = [];
$adicionar = static function (string $tipo, string $titulo, string $descricao, string $url) use (&$achados, $termo, $normalizar): void {
    if (count($achados) >= 30) return;
    if (strpos($normalizar($titulo . ' ' . $descricao), $termo) === false) return;
    $chave = $tipo . '|' . $titulo . '|' . $url;
    foreach ($achados as $item) if (($item['_chave'] ?? '') === $chave) return;
    $achados[] = ['tipo'=>$tipo, 'titulo'=>$titulo, 'descricao'=>$descricao, 'url'=>$url, '_chave'=>$chave];
};

// laboratórios
foreach ($labs as $slug => $nome) {
    $adicionar('Laboratório', $nome, 'Consulte horários e disponibilidade', 'agenda.php?lab=' . rawurlencode($slug));
}

// Equipamentos (dados compartilhados do projeto)
foreach (podeVerEquipamentos() ? $equipamentos : [] as $eq) {
    $statusEquip = ['disponivel' => 'Disponível', 'em-uso' => 'Em uso', 'manutencao' => 'Em manutenção'][$eq['status'] ?? ''] ?? ($eq['status'] ?? '');
    $adicionar('Equipamento', $eq['nome'], $eq['codigo'] . ' · ' . $eq['lab'] . ' · ' . $statusEquip, 'equip.php?area=' . preg_replace('/-\d+$/', '', (string)$eq['lab_slug']) . '#equip-' . (int)$eq['id']);
}

// turmas e responsáveis dos horários fixos
foreach ($agendamentos as $ag) {
    $labNome = $labs[$ag['lab']] ?? $ag['lab'];
    $adicionar('Turma', $ag['turma'], $labNome . ' · ' . $ag['resp'], 'agenda.php?lab=' . rawurlencode($ag['lab']));
    $adicionar('Responsável', $ag['resp'], 'Turma ' . $ag['turma'] . ' · ' . $labNome, 'agenda.php?lab=' . rawurlencode($ag['lab']));
}

// reservas cadastradas no sistema (sem interromper a busca se o banco estiver indisponível)
try {
    $inicioSemana = segundaDaSemana(date('Y-m-d'));
    $reservas = reservasDaSemana($agendamentos, $inicioSemana, date('Y-m-d'), (int)date('G') * 60 + (int)date('i'));
    $semanaSeguinte = date('Y-m-d', strtotime('+7 days', strtotime($inicioSemana)));
    $reservas = array_merge($reservas, reservasDaSemana($agendamentos, $semanaSeguinte, date('Y-m-d'), (int)date('G') * 60 + (int)date('i')));
    foreach ($reservas as $r) {
        $labNome = $labs[$r['lab_slug']] ?? $r['lab_slug'];
        $data = date('d/m/Y', strtotime($r['data']));
        $periodo = PERIODOS[$r['periodo']]['rotulo'] ?? $r['periodo'];
        $adicionar('Agendamento', $r['turma'], $labNome . ' · ' . $data . ' · ' . $periodo . ' · ' . $r['resp'], 'agenda.php?lab=' . rawurlencode($r['lab_slug']) . '&data=' . rawurlencode($r['data']));
        $adicionar('Responsável', $r['resp'], 'Agendamento da turma ' . $r['turma'] . ' · ' . $labNome . ' · ' . $data, 'agenda.php?lab=' . rawurlencode($r['lab_slug']) . '&data=' . rawurlencode($r['data']));
    }
} catch (Throwable $e) {
    error_log('LabSchedule busca/agendamentos: ' . $e->getMessage());
}

// Diário: busca nos registros recentes, quando o banco estiver disponível
try {
    foreach (listarDiario(100) as $ev) {
        $quando = date('d/m/Y H:i', strtotime($ev['quando']));
        $adicionar('Diário', $ev['texto'], $quando . ' · ' . $ev['autor'], 'diario.php');
    }
} catch (Throwable $e) {
    error_log('LabSchedule busca/diário: ' . $e->getMessage());
}

foreach ($achados as &$item) unset($item['_chave']);
unset($item);
echo json_encode(['resultados' => array_slice($achados, 0, 20)], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
