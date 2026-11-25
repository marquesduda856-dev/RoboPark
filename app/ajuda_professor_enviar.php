<?php
/* ajuda_professor_enviar.php - aluno manda um pedido de ajuda ao professor da turma (avisa pelo sino). */

require_once __DIR__ . '/init.php';
require_once __DIR__ . '/logica/agenda_dados.php';   // reservas_banco.php + notificacoes_dados.php

$voltar = trim((string)($_POST['voltar'] ?? ''));
if (!preg_match('/^[A-Za-z0-9_]+\.php(\?[A-Za-z0-9_=&.%+\-]*)?$/', $voltar)) $voltar = 'home.php';

function terminarAjudaProfessor(string $mensagem, bool $erro, string $voltar): void
{
    avisar($mensagem, $erro);
    header('Location: ' . $voltar);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') terminarAjudaProfessor('Use o botão “Pedir ajuda ao professor” da Ajuda.', true, $voltar);
if (!csrfValido($_POST['csrf'] ?? null))   terminarAjudaProfessor('A página expirou. Atualize e tente de novo.', true, $voltar);

$uid = (int)($_SESSION['uid'] ?? 0);
if ($uid <= 0) terminarAjudaProfessor('Entre na sua conta para falar com o professor.', true, $voltar);
if (perfilAtual() !== 'Aluno') terminarAjudaProfessor('Só alunos pedem ajuda ao professor. Para problemas técnicos, use o Suporte técnico.', true, $voltar);

$turma    = trim((string)($_SESSION['turma'] ?? ''));
$mensagem = trim((string)preg_replace('/[ \t]+/', ' ', (string)($_POST['mensagem'] ?? '')));

if ($turma === '')                 terminarAjudaProfessor('Você ainda não tem turma. Escolha a sua em Meu perfil → Editar perfil.', true, $voltar);
if (mb_strlen($mensagem) < 5)      terminarAjudaProfessor('Escreva um pouco mais na mensagem (mínimo 5 caracteres).', true, $voltar);
if (mb_strlen($mensagem) > 300)    terminarAjudaProfessor('A mensagem passou de 300 caracteres. Resuma um pouco.', true, $voltar);
if (!bancoDisponivel())            terminarAjudaProfessor('Não consegui falar com o banco de dados agora. Tente de novo em instantes.', true, $voltar);

try {
    if (contarAjudasProfessorRecentes($uid) >= 5) terminarAjudaProfessor('Você já mandou várias mensagens na última hora. Aguarde o professor responder.', true, $voltar);
    $escolhidos = isset($_POST['professores']) ? (array)$_POST['professores'] : null;   // professores marcados no formulário
    if ($escolhidos !== null && !array_filter($escolhidos, 'strlen')) terminarAjudaProfessor('Escolha pelo menos um professor para receber a mensagem.', true, $voltar);
    $nomes = pedirAjudaProfessor($uid, usuarioNome(), $turma, $mensagem, $escolhidos);
} catch (Throwable $e) {
    error_log('LabSchedule ajuda professor: ' . $e->getMessage());
    terminarAjudaProfessor('Não foi possível enviar a mensagem agora. Tente de novo.', true, $voltar);
}

if (!$nomes) terminarAjudaProfessor('Não encontrei o professor escolhido. Atualize a página e tente de novo. Para problemas técnicos, use o Suporte técnico.', true, $voltar);
terminarAjudaProfessor('Mensagem enviada! ' . implode(', ', $nomes) . (count($nomes) > 1 ? ' foram avisados' : ' foi avisado') . ' pelo sino 🔔.', false, $voltar);
