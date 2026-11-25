<?php
/* ajuda_professor.php - dúvidas dos alunos: o professor lê e responde; o aluno acompanha as respostas. */

require __DIR__ . '/logica/agenda_dados.php';   // init.php + banco + notificacoes_dados.php
exigirPermissao(['Aluno', 'Professor']);        // só quem manda (aluno) e quem responde (professor)

$ehProfessor = perfilAtual() === 'Professor';
$meuId       = (int)($_SESSION['uid'] ?? 0);

/* ação: o professor responde */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $voltar = 'ajuda_professor.php';
    $terminar = function (string $mensagem, bool $erro = false) use (&$voltar): void {
        avisar($mensagem, $erro);
        header('Location: ' . $voltar);
        exit;
    };
    if (!csrfValido($_POST['csrf'] ?? null))      $terminar('A página expirou. Atualize e tente de novo.', true);
    if (!$ehProfessor)                            $terminar('Só o professor responde às dúvidas dos alunos.', true);
    if (!bancoDisponivel())                       $terminar('Não consegui falar com o banco de dados agora. Tente de novo em instantes.', true);

    $id       = (int)($_POST['id'] ?? 0);
    $voltar   = 'ajuda_professor.php' . ($id > 0 ? '?id=' . $id : '');
    $resposta = trim((string)preg_replace('/[ \t]+/', ' ', (string)($_POST['resposta'] ?? '')));

    if ($id <= 0)                                           $terminar('Dúvida não encontrada.', true);
    if (mb_strlen($resposta) < RESPOSTA_AJUDA_MIN)          $terminar('Escreva a resposta antes de enviar.', true);
    if (mb_strlen($resposta) > RESPOSTA_AJUDA_MAX)          $terminar('A resposta passou de ' . RESPOSTA_AJUDA_MAX . ' caracteres. Resuma um pouco.', true);

    try {
        $ok = responderAjudaProfessor($id, $meuId, usuarioNome(), $resposta);
    } catch (Throwable $e) {
        error_log('LabSchedule responder ajuda: ' . $e->getMessage());
        $terminar('Não foi possível enviar a resposta agora. Tente de novo.', true);
    }
    $terminar($ok ? 'Resposta enviada! O aluno foi avisado pelo sino 🔔.' : 'Essa dúvida não existe ou já foi respondida.', !$ok);
}

/* listas */
$bancoOk  = bancoDisponivel();
$destaque = (int)($_GET['id'] ?? 0);
$lista    = !$bancoOk ? [] : ($ehProfessor ? ajudasDoProfessor($meuId) : ajudasDoAluno($meuId));
$semResposta = array_values(array_filter($lista, fn ($a) => $a['respondida_em'] === null));
$respondidas = array_values(array_filter($lista, fn ($a) => $a['respondida_em'] !== null));

$abaInicial = 'pendentes';
foreach ($respondidas as $a) {
    if ((int)$a['id'] === $destaque) { $abaInicial = 'respondidas'; break; }   // o aviso aponta para uma já respondida
}

// "12/11 14:05"
function dataHoraAjuda(?string $quando): string
{
    return $quando ? date('d/m H:i', strtotime($quando)) : '';
}

// um cartão de dúvida (visão do professor ou do aluno)
function htmlDuvida(array $a, bool $ehProfessor, int $destaque): string
{
    $respondida = $a['respondida_em'] !== null;
    ob_start(); ?>
    <article class="duvida<?= (int)$a['id'] === $destaque ? ' destaque' : '' ?>" id="duvida-<?= (int)$a['id'] ?>">
        <header class="duvida-topo">
            <div>
                <strong><?= e($ehProfessor ? $a['aluno_nome'] : 'Para ' . $a['professor_nome']) ?></strong>
                <?php if ($ehProfessor && $a['turma'] !== ''): ?><small>turma <?= e($a['turma']) ?></small><?php endif; ?>
                <small><?= e(dataHoraAjuda($a['criada_em'])) ?> · <?= e(tempoRelativo($a['criada_em'])) ?></small>
            </div>
            <span class="selo <?= $respondida ? 'selo-chamado-resolvido' : 'selo-chamado-aberto' ?>"><?= $respondida ? 'Respondida' : 'Aguardando resposta' ?></span>
        </header>

        <p class="duvida-rotulo"><?= $ehProfessor ? 'Mensagem do aluno' : 'Sua mensagem' ?></p>
        <p class="duvida-texto"><?= e($a['mensagem']) ?></p>

        <?php if ($respondida): ?>
            <p class="duvida-rotulo"><?= $ehProfessor ? 'Sua resposta' : 'Resposta de ' . e($a['professor_nome']) ?> <small><?= e(dataHoraAjuda($a['respondida_em'])) ?></small></p>
            <p class="duvida-texto duvida-resposta"><?= e($a['resposta']) ?></p>
        <?php elseif ($ehProfessor): ?>
            <form class="duvida-form" method="post" action="ajuda_professor.php">
                <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">
                <input type="hidden" name="id" value="<?= (int)$a['id'] ?>">
                <label>Sua resposta
                    <textarea name="resposta" rows="3" minlength="<?= RESPOSTA_AJUDA_MIN ?>" maxlength="<?= RESPOSTA_AJUDA_MAX ?>" required
                              placeholder="Escreva a resposta: ela aparece para o aluno no sino 🔔 e em Dúvidas." data-contador="duvida-contador-<?= (int)$a['id'] ?>"></textarea>
                    <small class="duvida-contador" id="duvida-contador-<?= (int)$a['id'] ?>">0/<?= RESPOSTA_AJUDA_MAX ?></small>
                </label>
                <button type="submit" class="btn-primario">Enviar resposta</button>
            </form>
        <?php else: ?>
            <p class="duvida-espera">⏳ O professor ainda não respondeu. Quando responder, você recebe um aviso no sino 🔔.</p>
        <?php endif; ?>
    </article>
    <?php return (string)ob_get_clean();
}

$paginaAtual = 'duvidas';
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<?php require __DIR__ . '/componentes/icones.php'; ?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Dúvidas — LabSchedule Academy</title>
    <link rel="stylesheet" href="css/fixos.css">
    <link rel="stylesheet" href="css/equip.css">
    <link rel="stylesheet" href="css/meus_agendamentos.css">
    <link rel="stylesheet" href="css/ajuda_professor.css">
</head>
<body>
<?php require __DIR__ . '/nav.php'; ?>

<main class="conteudo" id="duvidas-main">
    <div class="conteudo-cabecalho">
        <div>
            <h1>Dúvidas</h1>
            <?php if ($ehProfessor): ?>
                <p>Mensagens que os alunos mandaram em Ajuda → Pedir ajuda ao professor. Responda aqui: o aluno recebe a resposta no sino 🔔. <strong><?= count($semResposta) ?></strong> aguardando resposta.</p>
            <?php else: ?>
                <p>As mensagens que você mandou aos professores e as respostas deles. Para mandar uma nova, abra Ajuda → Pedir ajuda ao professor. <strong><?= count($semResposta) ?></strong> aguardando resposta.</p>
            <?php endif; ?>
        </div>
    </div>

    <?php if (!$bancoOk): ?>
        <p class="aviso-banco">O banco de dados está fora do ar: não dá para ver nem responder as dúvidas agora.</p>
    <?php endif; ?>

    <div class="abas" role="tablist" aria-label="Dúvidas">
        <button type="button" class="aba<?= $abaInicial === 'pendentes' ? ' ativa' : '' ?>" role="tab" id="aba-pendentes" aria-controls="painel-pendentes" aria-selected="<?= $abaInicial === 'pendentes' ? 'true' : 'false' ?>" data-aba="pendentes">
            Aguardando resposta <span class="aba-total"><?= count($semResposta) ?></span>
        </button>
        <button type="button" class="aba<?= $abaInicial === 'respondidas' ? ' ativa' : '' ?>" role="tab" id="aba-respondidas" aria-controls="painel-respondidas" aria-selected="<?= $abaInicial === 'respondidas' ? 'true' : 'false' ?>" data-aba="respondidas">
            Respondidas <span class="aba-total"><?= count($respondidas) ?></span>
        </button>
    </div>

    <section class="cartao" id="painel-pendentes" role="tabpanel" aria-labelledby="aba-pendentes"<?= $abaInicial === 'pendentes' ? '' : ' hidden' ?>>
        <?php if (!$semResposta): ?>
            <p class="duvidas-vazio"><?= $ehProfessor ? 'Nenhuma dúvida esperando resposta. 🎉' : 'Nenhuma dúvida sem resposta.' ?></p>
        <?php else: foreach ($semResposta as $a) echo htmlDuvida($a, $ehProfessor, $destaque); endif; ?>
    </section>

    <section class="cartao" id="painel-respondidas" role="tabpanel" aria-labelledby="aba-respondidas"<?= $abaInicial === 'respondidas' ? '' : ' hidden' ?>>
        <?php if (!$respondidas): ?>
            <p class="duvidas-vazio">Nenhuma dúvida respondida ainda.</p>
        <?php else: foreach ($respondidas as $a) echo htmlDuvida($a, $ehProfessor, $destaque); endif; ?>
    </section>

    <?php renderRodape(); ?>
</main>
<script src="js/ajuda_professor.js" defer></script>
</body>
</html>
