<?php
/* turmas.php - cursos, períodos e códigos de turma. */

const CURSOS_TECNICOS = [
    'A' => 'Técnico em Automação Industrial',
    'M' => 'Técnico em Mecatrônica',
    'D' => 'Técnico em Desenvolvimento de Sistemas',
    'C' => 'Técnico em Cibersistemas para Automação',
];

const PERIODOS = [
    'm' => ['rotulo' => 'Manhã', 'inicio' => '07:45', 'fim' => '11:00'],
    't' => ['rotulo' => 'Tarde', 'inicio' => '13:45', 'fim' => '17:00'],
    'n' => ['rotulo' => 'Noite', 'inicio' => '19:45', 'fim' => '22:00'],
];

function horaCurta(string $hhmm): string
{
    return str_starts_with($hhmm, '0') ? substr($hhmm, 1) : $hhmm;
}

// "7:45–11:00" de um período ('m', 't' ou 'n')
function horarioDoPeriodo(string $periodo): string
{
    $p = PERIODOS[strtolower($periodo)] ?? null;
    return $p ? horaCurta($p['inicio']) . '–' . horaCurta($p['fim']) : '';
}

// "Manhã (7:45–11:00)"
function rotuloDoPeriodo(string $periodo): string
{
    $p = PERIODOS[strtolower($periodo)] ?? null;
    return $p ? $p['rotulo'] . ' (' . horarioDoPeriodo($periodo) . ')' : '';
}

function montarCodigoTurma(int $semestre, string $periodo, string $curso): ?string
{
    $periodo = strtoupper($periodo);
    $curso   = strtoupper($curso);
    if ($semestre < 1 || $semestre > 4 || !isset(PERIODOS[strtolower($periodo)]) || !isset(CURSOS_TECNICOS[$curso])) return null;
    return $semestre . $periodo . $curso;
}

// lê um código de turma ("2md" também vale)
function interpretarTurma(string $codigo): ?array
{
    if (!preg_match('/^([1-4])([MTN])([AMDC])$/i', trim($codigo), $m)) return null;
    $periodo = strtoupper($m[2]);
    $curso   = strtoupper($m[3]);
    $chave   = strtolower($periodo);
    return [
        'codigo'        => $m[1] . $periodo . $curso,
        'semestre'      => (int)$m[1],
        'periodo'       => $periodo,
        'periodo_chave' => $chave,
        'curso'         => $curso,
        'nome_curso'    => CURSOS_TECNICOS[$curso],
        'turno'         => PERIODOS[$chave]['rotulo'],
        'horario'       => horarioDoPeriodo($chave),
    ];
}

function turmaValida(string $codigo): bool
{
    return interpretarTurma($codigo) !== null;
}

// as 48 turmas, por curso, semestre e período
function todasAsTurmas(): array
{
    $lista = [];
    foreach (CURSOS_TECNICOS as $curso => $nome) {
        foreach ([1, 2, 3, 4] as $semestre) {
            foreach (['M', 'T', 'N'] as $periodo) {
                $lista[] = interpretarTurma($semestre . $periodo . $curso);
            }
        }
    }
    return $lista;
}

// <option>s agrupadas por curso, para o campo "Turma" (ex.: reserva de laboratório)
function opcoesDeTurma(string $selecionada = ''): string   // cada <option> leva data-periodo (M/T/N) e data-curto (texto sem o período)
{
    $sel = interpretarTurma($selecionada)['codigo'] ?? '';
    $html = '';
    foreach (CURSOS_TECNICOS as $curso => $nome) {
        $html .= '<optgroup label="' . htmlspecialchars($nome) . '">';
        foreach (todasAsTurmas() as $t) {
            if ($t['curso'] !== $curso) continue;
            $html .= '<option value="' . $t['codigo'] . '" data-periodo="' . $t['periodo'] . '" data-curto="' . $t['codigo'] . ' — ' . $t['semestre'] . 'º semestre"'
                   . ($t['codigo'] === $sel ? ' selected' : '') . '>'
                   . $t['codigo'] . ' — ' . $t['semestre'] . 'º semestre · ' . $t['turno'] . ' (' . $t['horario'] . ')</option>';
        }
        $html .= '</optgroup>';
    }
    return $html;
}

// <option>s dos três campos do cadastro/edição do aluno
function opcoesDoCampo(string $campo, string $marcado = ''): string
{
    $itens = [];
    if ($campo === 'curso') {
        foreach (CURSOS_TECNICOS as $letra => $nome) $itens[$letra] = $nome;
    } elseif ($campo === 'semestre') {
        foreach ([1, 2, 3, 4] as $n) $itens[(string)$n] = $n . 'º semestre';
    } elseif ($campo === 'periodo') {
        foreach (['M', 'T', 'N'] as $p) $itens[$p] = rotuloDoPeriodo($p);
    }
    $html = '';
    foreach ($itens as $valor => $texto) {
        $html .= '<option value="' . htmlspecialchars((string)$valor) . '"' . ((string)$valor === $marcado ? ' selected' : '') . '>' . htmlspecialchars($texto) . '</option>';
    }
    return $html;
}
