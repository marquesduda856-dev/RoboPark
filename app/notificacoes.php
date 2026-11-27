<?php
/* notificacoes.php - ações do sino: contar, atualizar o painel e marcar como lida. */

require_once __DIR__ . '/init.php';
require_once __DIR__ . '/logica/agenda_dados.php';   // também roda as rotinas automáticas (lembretes, avisos por horário)

$uid = (int)($_SESSION['uid'] ?? 0);

// só aceita endereços internos simples (nome.php ou nome.php?a=b), nunca outro site
function destinoSeguro(?string $destino, string $padrao = 'home.php'): string
{
    $destino = trim((string)$destino);
    return preg_match('/^[A-Za-z0-9_]+\.php(\?[A-Za-z0-9_=&.%+\-]*)?$/', $destino) ? $destino : $padrao;
}

// o painel chega como JSON, então o init.php não coloca o código da aba nos formulários: sem ele o clique
// em "marcar como lida" cairia na sessão padrão (sem login) e nada seria marcado.
function comCodigoDaAba(string $html): string
{
    if (!defined('TAB_ID') || TAB_ID === '') return $html;
    return preg_replace('~<form\b[^>]*>~i', '$0<input type="hidden" name="t" value="' . TAB_ID . '">', $html) ?? $html;
}

// "impressão digital" da lista de contas: muda quando alguém pede/aprova/recusa uma exclusão, bloqueia, suspende etc.
function perfisVersao(): string
{
    try {
        require_once __DIR__ . '/logica/usuarios.php';
        $linhas = [];
        foreach (listarUsuarios() as $u) $linhas[] = [$u['id'], $u['perfil'], $u['turma_id'], $u['suspensa_em']];
        return md5(json_encode([$linhas, array_keys(pedidosExclusaoPendentes()), array_keys(contasBloqueadas()), count(solicitacoesAcessoAbertas())]));
    } catch (Throwable $e) {
        return '';
    }
}

if (($_GET['acao'] ?? '') === 'painel') {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    require_once __DIR__ . '/componentes/notificacoes_painel.php';
    $voltarPainel = destinoSeguro($_GET['voltar'] ?? null);
    $resposta = ['nao_lidas' => 0, 'html_novas' => '', 'html_lidas' => '', 'chamados_abertos' => null, 'chamados_versao' => null, 'perfis_versao' => null];
    if ($uid > 0) {
        $naoLidas = contarNotificacoesNaoLidas($uid);
        $resposta['nao_lidas']  = $naoLidas;
        $resposta['html_novas'] = comCodigoDaAba(htmlNotificacoesNovas(notificacoesDoUsuario($uid, 50, 'nao_lidas'), $naoLidas, $voltarPainel));
        $resposta['html_lidas'] = comCodigoDaAba(htmlNotificacoesLidas(notificacoesDoUsuario($uid, 20, 'lidas'), $voltarPainel));
        if (perfilAtual() === 'Técnico') {
            $resposta['chamados_abertos'] = contarChamadosAbertos();
            $resposta['chamados_versao']  = chamadosVersao();
            if (str_starts_with($voltarPainel, 'gerenciar_perfis.php')) $resposta['perfis_versao'] = perfisVersao();   // só calcula na tela que usa
        }
    }
    echo json_encode($resposta, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

if (($_GET['acao'] ?? '') === 'contar') {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode(['nao_lidas' => $uid > 0 ? contarNotificacoesNaoLidas($uid) : 0]);
    exit;
}

$voltar = destinoSeguro($_POST['voltar'] ?? null);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrfValido($_POST['csrf'] ?? null) && $uid > 0) {
    $acao = $_POST['acao'] ?? '';
    if ($acao === 'todas') {
        marcarTodasNotificacoesLidas($uid);
    } elseif ($acao === 'lida') {
        $n = marcarNotificacaoLida($uid, (int)($_POST['id'] ?? 0));
        if ($n && !empty($n['link'])) $voltar = destinoSeguro($n['link'], $voltar);   // abre o assunto da notificação
    }
}

header('Location: ' . $voltar);
exit;
