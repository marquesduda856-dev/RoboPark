<?php
/* diagnostico_funcoes.php - lista funções chamadas que não estão definidas em nenhum arquivo. */

require __DIR__ . '/../init.php';
if (!APP_DEBUG) { http_response_code(404); exit; }
header('Content-Type: text/plain; charset=utf-8');

$raiz = realpath(__DIR__ . '/..');
$definidas = [];   // nome em minúsculas => true
$chamadas  = [];   // nome em minúsculas => ['nome' => original, 'arquivos' => [...]]
$ignorar    = [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT];
$naoChamada = [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON, T_NEW];

$arquivos = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($raiz, FilesystemIterator::SKIP_DOTS));
foreach ($arquivos as $info) {
    if (!$info->isFile() || strtolower($info->getExtension()) !== 'php') continue;
    $caminho = $info->getPathname();
    $nomeArquivo = ltrim(str_replace('\\', '/', substr($caminho, strlen($raiz))), '/');
    if (str_starts_with($nomeArquivo, 'ferramentas/diagnostico_')) continue;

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

        if ($idAnt === T_FUNCTION) {                       // function nome(...)
            $definidas[strtolower($nome)] = true;
        } elseif ($proximo === '(' && !in_array($idAnt, $naoChamada, true)) {   // nome(...)
            $chamadas[strtolower($nome)]['nome'] = $nome;
            $chamadas[strtolower($nome)]['arquivos'][$nomeArquivo] = true;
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
foreach ($faltam as $nome => $lista) {
    echo "  {$nome}()   usada em: " . implode(', ', $lista) . "\n";
}
