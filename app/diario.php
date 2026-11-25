<?php
/* diario.php - diário público: o que aconteceu no sistema, com filtro por tipo para o técnico. */

require __DIR__ . '/init.php';
exigirLogin();                         // só entra quem fez login (inclusive como visitante)
require __DIR__ . '/logica/diario_dados.php';

/* dados */
$bancoOk = bancoDiario() !== null;
$completo = ehTecnico();                                                       // técnico vê o diário completo; os demais, só a visão pública
$filtro   = (string)($_GET['f'] ?? 'todos');
if (!isset(CATEGORIAS_DIARIO[$filtro])) $filtro = 'todos';
$eventos  = $bancoOk ? listarDiarioVisivel($completo, $filtro, 100) : [];
require_once __DIR__ . '/logica/plantao.php';
$plantonistas = $bancoOk ? tecnicosDePlantao() : [];                          // técnicos de plantão agora (faixa no topo)
$plantoes     = ($bancoOk && ehTecnico()) ? plantoesRecentes(7) : [];       // registro dos últimos 7 dias (só técnico)
$entradaDePlantao = [];
foreach ($plantonistas as $t) $entradaDePlantao[$t['nome']] = $t['entrada_em'];

// "14:20" se foi hoje; "09/11 14:20" nos outros dias
function rotuloHora(string $quando): string
{
    $ts = strtotime($quando);
    return date('Y-m-d', $ts) === date('Y-m-d') ? date('H:i', $ts) : date('d/m H:i', $ts);
}

$paginaAtual = 'diario';
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<?php require __DIR__ . '/componentes/icones.php'; ?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Diário público — LabSchedule Academy</title>
    <link rel="stylesheet" href="css/fixos.css">
    <link rel="stylesheet" href="css/diario.css">
</head>
<body>
<?php require __DIR__ . '/nav.php'; ?>

<main class="conteudo">
    <div class="conteudo-cabecalho">
        <div>
            <h1>Diário público</h1>
            <?php if ($completo): ?>
                <p>Diário completo: tudo que todo mundo fez, com horário e quem fez. Use o menu para filtrar.</p>
            <?php else: ?>
                <p>Quem entrou, agendamentos, cancelamentos, check-ins, avisos, liberações, pedidos de suporte e plantões, com horário e quem fez. Lembretes de confirmação e avisos de falta de check-in aparecem só para quem é envolvido, e o aluno vê check-in e check-out da sua turma. Transparência pros dois lados.</p>
            <?php endif; ?>
        </div>
    </div>

    <?php if (!$bancoOk): ?>
        <p class="aviso-banco">O banco de dados está fora do ar: não foi possível carregar o diário agora.</p>
    <?php else: ?>
        <?= renderPlantaoStatus($plantonistas) ?>
    <?php endif; ?>

    <?php if (ehTecnico() && $bancoOk): ?>
        <details class="cartao registro-plantoes">
            <summary>Registro de plantões <small>(últimos 7 dias)</small></summary>
            <?php if (!$plantoes): ?>
                <p class="diario-vazio">Nenhum plantão registrado nos últimos 7 dias. Use “Iniciar plantão” no menu do seu perfil.</p>
            <?php else: ?>
                <div class="rolagem-plantoes">
                    <table class="tabela-plantoes">
                        <thead><tr><th>Técnico</th><th>Entrada</th><th>Saída</th><th>Duração</th></tr></thead>
                        <tbody>
                        <?php foreach ($plantoes as $p):
                            $ini = strtotime($p['entrada_em']);
                            $fim = $p['saida_em'] !== null ? strtotime($p['saida_em']) : null; ?>
                            <tr>
                                <td><strong><?= e($p['nome']) ?></strong></td>
                                <td><?= e(rotuloHora($p['entrada_em'])) ?></td>
                                <td>
                                    <?php if ($fim === null): ?><span class="funcao funcao-aluno">em plantão</span>
                                    <?php else: ?><?= e(rotuloHora($p['saida_em'])) ?><?= !empty($p['encerrado_auto']) ? ' <small title="O técnico não registrou a saída">(automática)</small>' : '' ?><?php endif; ?>
                                </td>
                                <td><?= e(formatarDuracao(($fim ?? time()) - $ini)) ?><?= $fim === null ? ' <small>até agora</small>' : '' ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </details>
    <?php endif; ?>

    <?php if ($completo && $bancoOk): ?>
        <nav class="filtro-diario" aria-label="Filtrar o diário">
            <?php foreach (CATEGORIAS_DIARIO as $chave => $rotulo): ?>
                <a href="diario.php<?= $chave === 'todos' ? '' : '?f=' . e($chave) ?>"
                   class="filtro-diario-chip<?= $chave === $filtro ? ' ativo' : '' ?>"
                   <?= $chave === $filtro ? 'aria-current="page"' : '' ?>><?= e($rotulo) ?></a>
            <?php endforeach; ?>
        </nav>
    <?php endif; ?>

    <section class="cartao">
        <?php if ($eventos): ?>
            <ul class="lista-diario">
                <?php foreach ($eventos as $ev): ?>
                    <?php
                        $nome   = trim((string) $ev['autor_nome']);
                        if (perfilAtual() === 'Visitante' && $nome !== '') $nome = nomeAbreviado($nome);   // visitante vê nomes abreviados (LGPD)
                        $funcao = (string) $ev['autor'];
                        $classe = 'funcao-' . strtr(mb_strtolower($funcao), ['é' => 'e', 'á' => 'a']);
                        $entrou = $ev['texto'] === 'Entrou no painel.';
                        $oferecerSuporte = mb_strpos((string) $ev['texto'], 'Iniciou o plantão') === 0
                            && isset($entradaDePlantao[$nome]) && $ev['quando'] >= $entradaDePlantao[$nome];
                    ?>
                    <li>
                        <span class="hora"><?= e(rotuloHora($ev['quando'])) ?></span>
                        <?php if ($nome !== ''): ?><strong class="nome"><?= e($nome) ?></strong><?php endif; ?>
                        <span class="funcao <?= e($classe) ?>"><?= e($funcao) ?></span>
                        <span class="texto"><?= $entrou ? 'entrou no sistema.' : e($ev['texto']) ?></span>
                        <?php if ($oferecerSuporte): ?>
                            <button type="button" class="btn-suporte-diario" data-abrir="dlg-suporte">🛠️ Solicitar suporte técnico</button>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php elseif ($bancoOk): ?>
            <p class="diario-vazio"><?= $filtro !== 'todos' ? 'Nada registrado nessa categoria ainda.' : 'Nada registrado ainda. As ações do sistema vão aparecer aqui.' ?></p>
        <?php endif; ?>
    </section>

    <?php renderRodape(); ?>
</main>
</body>
</html>