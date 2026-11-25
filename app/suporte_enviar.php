<?php
/* suporte_enviar.php - recebe o formulário de suporte técnico e avisa os técnicos. */

require_once __DIR__ . '/init.php';
require_once __DIR__ . '/logica/agenda_dados.php';   // reservas_banco.php + notificacoes_dados.php
require_once __DIR__ . '/logica/diario_dados.php';   // registrarDiario()

$voltar = trim((string)($_POST['voltar'] ?? ''));
if (!preg_match('/^[A-Za-z0-9_]+\.php(\?[A-Za-z0-9_=&.%+\-]*)?$/', $voltar)) $voltar = 'home.php';

function terminarSuporte(string $mensagem, bool $erro, string $voltar): void
{
    avisar($mensagem, $erro);
    header('Location: ' . $voltar);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') terminarSuporte('Use o botão “Suporte técnico” da Ajuda.', true, $voltar);
if (!csrfValido($_POST['csrf'] ?? null))   terminarSuporte('A página expirou. Atualize e tente de novo.', true, $voltar);

$uid = (int)($_SESSION['uid'] ?? 0);
if ($uid <= 0) terminarSuporte('Entre na sua conta para pedir suporte técnico.', true, $voltar);

$assunto   = (string)($_POST['assunto'] ?? '');
$descricao = trim((string)preg_replace('/[ \t]+/', ' ', (string)($_POST['descricao'] ?? '')));

if (!in_array($assunto, ASSUNTOS_SUPORTE, true)) terminarSuporte('Escolha um assunto da lista.', true, $voltar);
if ($assunto !== ASSUNTO_MAIS_ALUNOS && mb_strlen($descricao) < 10) terminarSuporte('Descreva o problema com um pouco mais de detalhe (mínimo 10 caracteres).', true, $voltar);
if (mb_strlen($descricao) > 500)                 terminarSuporte('A descrição passou de 500 caracteres. Resuma um pouco.', true, $voltar);
$especial = ($assunto === ASSUNTO_MAIS_ALUNOS);
if ($especial) {
    if (!in_array(perfilAtual(), ['Professor', 'Técnico'], true)) terminarSuporte('Só professores e técnicos pedem mais de ' . CAPACIDADE_LAB . ' alunos.', true, $voltar);
    $qtd = (int)($_POST['alunos_qtd'] ?? 0);
    if ($qtd <= CAPACIDADE_LAB || $qtd > 50)   terminarSuporte('Informe a quantidade de alunos: de ' . (CAPACIDADE_LAB + 1) . ' a 50.', true, $voltar);
    if (mb_strlen($descricao) < 8)             terminarSuporte('Explique em poucas palavras por que você precisa de mais de ' . CAPACIDADE_LAB . ' alunos (mínimo 8 caracteres).', true, $voltar);
    if (mb_strlen($descricao) > 300)           terminarSuporte('A explicação passou de 300 caracteres. Resuma um pouco.', true, $voltar);
    $contexto  = mb_substr(trim((string)preg_replace('/[\s\x00-\x1F\x7F]+/u', ' ', (string)($_POST['contexto'] ?? ''))), 0, 150);
    $descricao = 'Pedido para ' . $qtd . ' alunos (limite do laboratório: ' . CAPACIDADE_LAB . '). ' . ($contexto !== '' ? $contexto . '. ' : '') . 'Motivo: ' . $descricao;
}
if (!bancoDisponivel())                          terminarSuporte('Não consegui falar com o banco de dados agora. Tente de novo em instantes.', true, $voltar);

try {
    // limite para evitar spam: 5 pedidos por hora por pessoa
    $pdo = bancoReservas();
    $recentes = $pdo->prepare('SELECT COUNT(*) FROM chamados_suporte WHERE usuario_id = ? AND criado_em > (NOW() - INTERVAL 1 HOUR)');
    $recentes->execute([$uid]);
    if ((int)$recentes->fetchColumn() >= 5) terminarSuporte('Você já enviou vários pedidos na última hora. Aguarde os técnicos responderem.', true, $voltar);

    solicitarSuporte($uid, usuarioNome(), perfilAtual(), (string)($_SESSION['turma'] ?? ''), $assunto, $descricao);
    registrarDiario('Pediu suporte técnico: ' . $assunto . '.');   // Diário (aparece para todos; só o assunto, nunca a descrição)
} catch (Throwable $e) {
    error_log('LabSchedule suporte: ' . $e->getMessage());
    terminarSuporte('Não foi possível enviar o pedido agora. Tente de novo.', true, $voltar);
}

terminarSuporte(perfilAtual() === 'Técnico' ? 'Pedido de suporte enviado! Os outros técnicos foram avisados pelo sino 🔔 e ele aparece em Chamados.' : 'Pedido de suporte enviado! Todos os técnicos foram avisados pelo sino 🔔.', false, $voltar);
