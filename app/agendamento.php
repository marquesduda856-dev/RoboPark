<?php
if (!isset($equipamentos, $labs)) require_once __DIR__ . '/dados.php';

$periodosModal = [
    'm' => 'Manhã · 08:00–12:00',
    't' => 'Tarde · 13:00–18:00',
    'n' => 'Noite · 19:00–22:00',
];
$equipamentosModal = $equipamentos;

$diasModal = [];
$segunda = strtotime(segundaDaSemana(date('Y-m-d')));
$hoje    = strtotime('today');
foreach (['SEG', 'TER', 'QUA', 'QUI', 'SEX'] as $i => $sigla) {
    $ts = strtotime("+$i day", $segunda);
    $diasModal[] = ['rotulo' => $sigla . ' ' . date('d', $ts), 'passado' => $ts < $hoje];
}
?>
<dialog id="dlg-agendamento" class="modal" aria-labelledby="dlg-agendamento-titulo">
    <div class="modal-corpo">
        <h2 id="dlg-agendamento-titulo">Novo agendamento</h2>
        <p class="form-subtitulo">Escolhe o período e os dias. A gente confere conflitos na hora.</p>

        <form class="form-agendamento" method="post" action="reserva_acoes.php">
            <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">
            <input type="hidden" name="acao" value="novo">
            <input type="hidden" name="volta" value="<?= e(basename($_SERVER['SCRIPT_NAME'])) ?>">

            <label>Turma
                <input type="text" name="turma" maxlength="40" required placeholder="Ex.: ADS 2B"
                       value="<?= e((string)($_SESSION['turma'] ?? '')) ?>">
            </label>

            <div class="campos-2">
                <label>Laboratório
                    <select name="laboratorio">
                        <?php foreach ($labs as $slug => $nomeLab): ?>
                            <option value="<?= e($slug) ?>" <?= $slug === 'informatica' ? 'selected' : '' ?>><?= e($nomeLab) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label>Período
                    <select name="periodo">
                        <?php foreach ($periodosModal as $valor => $rotulo): ?>
                            <option value="<?= $valor ?>" <?= $valor === 't' ? 'selected' : '' ?>><?= $rotulo ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
            </div>

            <fieldset>
                <legend>Dias da semana</legend>
                <div class="chips">
                    <?php foreach ($diasModal as $i => $d): ?>
                        <label class="chip-dia">
                            <input type="checkbox" name="dias[]" value="<?= $i ?>" <?= $d['passado'] ? 'disabled' : '' ?>>
                            <?= $d['rotulo'] ?>
                        </label>
                    <?php endforeach; ?>
                </div>
            </fieldset>

            <fieldset>
                <legend>Equipamentos</legend>
                <div class="chips chips-equip">
                    <?php foreach ($equipamentosModal as $eq): ?>
                        <label>
                            <input type="checkbox" name="equipamentos[]" value="<?= e($eq['codigo']) ?>"
                                   <?= $eq['status'] === 'manutencao' ? 'disabled' : '' ?>>
                            <?= e($eq['nome']) ?> (<?= e($eq['codigo']) ?>)
                        </label>
                    <?php endforeach; ?>
                </div>
            </fieldset>

            <button type="submit" class="btn-primario">Reservar</button>
        </form>

        <div class="modal-acoes"><button type="button" class="btn-secundario" data-fechar>Fechar</button></div>
    </div>
</dialog>