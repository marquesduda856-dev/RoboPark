<?php
/* nav.php - decide quais itens do menu cada perfil vê e chama o menu lateral. */

if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === 'nav.php') { http_response_code(404); exit; }   // não é uma página

require_once __DIR__ . '/init.php';
require_once __DIR__ . '/logica/reservas_banco.php';
require_once __DIR__ . '/logica/notificacoes_dados.php';   // contarChamadosAbertos()

$paginaAtual = $paginaAtual ?? '';
$ehTecnico   = ehTecnico();

/* itens do menu */
$itensMenu = [
    'inicio' => ['⌂',  'Início', 'home.php'],
    'agenda' => ['▦',  'Agenda', 'agenda.php'],
    'labs'   => ['⚗',  'Labs',   'labs.php'],
    'equip'  => ['⚙',  'Equip.', 'equip.php'],
    'diario' => ['☰',  'Diário', 'diario.php'],
    'meus'   => ['✓',  'Meus agendamentos', 'meus_agendamentos.php'],
];

/* quem vê o quê */
if (!podeVerEquipamentos())     unset($itensMenu['equip']);   // Equip.: Professor e Técnico
if (!podeVerMeusAgendamentos()) unset($itensMenu['meus']);    // Meus agendamentos: quem pode agendar
if ($ehTecnico && isset($itensMenu['meus'])) $itensMenu['meus'] = ['✓', 'Agendamentos', 'gerenciar_agendamentos.php'];   // técnico vê os de todos
if ($ehTecnico) $itensMenu['chamados']  = ['⚒', 'Chamados',  'chamados.php'];    // pedidos de suporte (só técnico)
if ($ehTecnico) $itensMenu['bloqueios'] = ['⊘', 'Bloqueios', 'bloqueios.php'];   // bloqueio de laboratório (só técnico)
if (in_array(perfilAtual(), ['Aluno', 'Professor'], true)) $itensMenu['duvidas'] = ['✉', 'Dúvidas', 'ajuda_professor.php'];   // aluno acompanha, professor responde
$duvidasPendentes = (perfilAtual() === 'Professor') ? contarAjudasSemResposta((int)($_SESSION['uid'] ?? 0)) : 0;   // número ao lado de "Dúvidas" (professor)
$chamadosAbertos = $ehTecnico ? contarChamadosAbertos() : 0;   // número vermelho ao lado de "Chamados"

/* desenha */
require __DIR__ . '/componentes/menu_lateral.php';
