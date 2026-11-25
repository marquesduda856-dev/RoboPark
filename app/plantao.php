<?php
/* plantao.php - recebe o botão de iniciar/finalizar plantão do técnico. */

require __DIR__ . '/init.php';
require_once __DIR__ . '/logica/plantao.php';

// avisos do navegador (sendBeacon): sem mensagem e sem redirecionamento
$acaoSilenciosa = (string)($_POST['acao'] ?? '');
if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($acaoSilenciosa, ['fechando', 'voltei'], true)) {
    if (ehTecnico() && csrfValido($_POST['csrf'] ?? null) && bancoDisponivel()) {
        $uidAviso = (int)($_SESSION['uid'] ?? 0);
        if ($acaoSilenciosa === 'fechando') plantaoFechando($uidAviso); else plantaoRetomar($uidAviso);
    }
    http_response_code(204);
    exit;
}

exigirLogin();

$volta = trim((string)($_POST['voltar'] ?? ''));
if (!preg_match('/^[A-Za-z0-9_]+\.php(\?[A-Za-z0-9_=&.%+\-]*)?$/', $volta)) $volta = 'diario.php';

function terminarPlantao(string $mensagem, bool $erro, string $volta): void
{
    avisar($mensagem, $erro);
    header('Location: ' . $volta);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST')      terminarPlantao('Use o botão “Iniciar plantão” do menu do perfil.', true, $volta);
if (!ehTecnico())                                terminarPlantao('Só técnicos batem o ponto de plantão.', true, $volta);
if (!csrfValido($_POST['csrf'] ?? null))         terminarPlantao('A página expirou. Tente de novo.', true, $volta);
if (!bancoDisponivel())                          terminarPlantao('Não foi possível falar com o banco de dados agora.', true, $volta);

$uid  = (int)($_SESSION['uid'] ?? 0);
$acao = (string)($_POST['acao'] ?? '');

if ($acao === 'entrar') {
    $r = iniciarPlantao($uid);
    if ($r === 'ok')  terminarPlantao('Plantão iniciado. Todos veem que há um técnico disponível.', false, $volta);
    if ($r === 'ja')  terminarPlantao('Você já está de plantão.', true, $volta);
    terminarPlantao('Não foi possível iniciar o plantão. Tente de novo.', true, $volta);
}
if ($acao === 'sair') {
    $duracao = encerrarPlantao($uid);
    if ($duracao !== null) terminarPlantao('Plantão encerrado (' . formatarDuracao($duracao) . '). Bom descanso!', false, $volta);
    terminarPlantao('Você não estava de plantão.', true, $volta);
}
terminarPlantao('Ação desconhecida.', true, $volta);
