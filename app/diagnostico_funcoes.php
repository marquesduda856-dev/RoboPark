<?php
require __DIR__ . '/init.php';
if (!APP_DEBUG) { http_response_code(404); exit; }
header('Content-Type: text/plain; charset=utf-8');

foreach (['dados.php', 'reservas.php', 'diario_dados.php'] as $arq) {
    if (!is_file(__DIR__ . '/' . $arq)) continue;
    try {
        require_once __DIR__ . '/' . $arq;
    } catch (Throwable $e) {
        echo "Aviso ao carregar {$arq}: " . $e->getMessage() . "\n";
    }
}

$definidas = [];
$chamadas  = [];
$ignorar   = [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT];
$naoChamada = [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON, T_NEW];

foreach (glob(__DIR__ . '/*.php') as $caminho) {
    $arquivo = basename($caminho);
    if (in_array($arquivo, ['diagnostico_funcoes.php', 'diagnostico_banco.php'], true)) continue;

    $tokens = array_values(array_filter(
        token_get_all((string) file_get_contents($caminho)),
        fn ($t) => !(is_array($t) && in_array($t[0], $ignorar, true))
    ));

    foreach ($tokens as $i => $t) {
        if (!is_array($t) || $t[0] !== T_STRING) continue;
        $nome     = $t[1];
        $anterior = $tokens[$i - 1] ?? null;
        $idAnt    = is_array($anterior) ? $anterior[0] : $anterior;
        $proximo  = $tokens[$i + 1] ?? null;

        if ($idAnt === T_FUNCTION) {
            $definidas[strtolower($nome)] = true;
        } elseif ($proximo === '(' && !in_array($idAnt, $naoChamada, true)) {
            $chamadas[strtolower($nome)]['nome'] = $nome;
            $chamadas[strtolower($nome)]['arquivos'][$arquivo] = true;
        }
    }
}

$faltam = [];
foreach ($chamadas as $minusculo => $info) {
    if (!isset($definidas[$minusculo]) && !function_exists($minusculo)) {
        $faltam[$info['nome']] = array_keys($info['arquivos']);
    }
}
ksort($faltam);

if (!$faltam) {
    echo "Nenhuma função faltando. Todas as funções chamadas estão definidas.\n";
    exit;
}

echo "Funções chamadas mas NÃO definidas em nenhum arquivo:\n\n";
foreach ($faltam as $nome => $arquivos) {
    echo "  {$nome}()   usada em: " . implode(', ', $arquivos) . "\n";
}
echo "\nCopie esta lista e envie para completar o init.php.\n";