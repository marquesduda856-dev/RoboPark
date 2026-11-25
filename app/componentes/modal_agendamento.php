<?php
/* modal_agendamento.php - modal de novo agendamento (envia para reserva_acoes.php). */

if (!isset($equipamentos, $labs)) require_once __DIR__ . '/../logica/agenda_dados.php';
require_once __DIR__ . '/../logica/turmas.php';   // opcoesDeTurma(): as 48 turmas (curso + semestre + período)
require_once __DIR__ . '/../logica/feriados.php'; // feriados e limite de antecedência

$periodosModal = [
    'm' => 'Manhã · 7:45–11:00',
    't' => 'Tarde · 13:45–17:00',
    'n' => 'Noite · 19:45–22:00',
];
$equipamentosModal = $equipamentos;
$labInicialModal   = isset($labs['informatica']) ? 'informatica' : (string)array_key_first($labs);   // laboratório que já vem selecionado (e cujos equipamentos aparecem)

// atalhos: segunda a sexta da semana atual (passados e feriados ficam desabilitados); as outras datas vêm do calendário
$diasModal = [];
$segunda = strtotime(segundaDaSemana(date('Y-m-d')));
$hoje    = strtotime('today');
foreach (['SEG', 'TER', 'QUA', 'QUI', 'SEX'] as $i => $sigla) {
    $ts = strtotime("+$i day", $segunda);
    $ymd = date('Y-m-d', $ts);
    $diasModal[] = ['rotulo' => $sigla . ' ' . date('d', $ts), 'data' => $ymd, 'bloqueado' => $ts < $hoje || !diaUtil($ymd), 'feriado' => nomeFeriado($ymd)];
}
$hojeYmd   = date('Y-m-d');
$limiteYmd = date('Y-m-d', strtotime('+' . ANTECEDENCIA_MAX_DIAS . ' day'));
$bloqueiosModal = array_map(fn ($b) => ['lab' => $b['lab'], 'ini' => $b['data_inicio'], 'fim' => $b['data_fim'], 'periodo' => $b['periodo'] ?? '', 'motivo' => $b['motivo']],
    bloqueiosEntre($hojeYmd, $limiteYmd));

// o que já está ocupado (turmas fixas + reservas não canceladas) de hoje até o limite: o JS usa para só deixar escolher vários dias livres
$ocupadasModal = [];
$agoraModal    = (int)date('G') * 60 + (int)date('i');
for ($seg = strtotime(segundaDaSemana($hojeYmd)); date('Y-m-d', $seg) <= $limiteYmd; $seg = strtotime('+7 day', $seg)) {
    foreach (reservasDaSemana($agendamentos, date('Y-m-d', $seg), $hojeYmd, $agoraModal) as $r) {
        if ($r['data'] < $hojeYmd || $r['data'] > $limiteYmd) continue;
        $ocupadasModal[] = ['d' => $r['data'], 'p' => $r['periodo'], 'l' => $r['lab_slug'], 't' => strtoupper((string)$r['turma']), 'e' => array_values($r['equip'])];
    }
}
$configModal = ['hoje' => $hojeYmd, 'limite' => $limiteYmd, 'feriados' => (object)feriadosEntre($hojeYmd, $limiteYmd), 'ocupadas' => $ocupadasModal,
               'agora' => date('Y-m-d H:i'), 'inicios' => array_map(fn ($p) => $p['inicio'], PERIODOS)];   // 32+ precisa de 1 h para preparar a sala
?>
<dialog id="dlg-agendamento" class="modal" aria-labelledby="dlg-agendamento-titulo">
    <div class="modal-corpo">
        <h2 id="dlg-agendamento-titulo">Novo agendamento</h2>
        <p class="form-subtitulo" id="dlg-agendamento-subtitulo">Escolha o período, a turma e os dias. A gente confere conflitos na hora.</p>

        <form class="form-agendamento" method="post" action="reserva_acoes.php">
            <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">
            <input type="hidden" name="acao" value="novo" id="acao-agendamento">
            <input type="hidden" name="volta" value="<?= e(basename($_SERVER['SCRIPT_NAME'])) ?>">

            <div class="campos-2">
                <label>Período
                    <select name="periodo" required>
                        <option value="">Selecione o período…</option>
                        <?php foreach ($periodosModal as $valor => $rotulo): ?>
                            <option value="<?= $valor ?>"><?= $rotulo ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label>Turma <small>(do período escolhido)</small>
                    <select name="turma" required>
                        <option value="">Escolha o período primeiro</option>
                        <?= opcoesDeTurma() ?>
                    </select>
                </label>
            </div>

            <p class="form-subtitulo aviso-bloqueio-modal" id="turma-aviso" role="status" hidden></p>

            <label>Laboratório
                <select name="laboratorio" required>
                    <?php foreach ($labs as $slug => $nomeLab): ?>
                        <option value="<?= e($slug) ?>" <?= $slug === $labInicialModal ? 'selected' : '' ?>><?= e($nomeLab) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>

            <p class="form-subtitulo aviso-bloqueio-modal" id="bloqueio-aviso" role="status" hidden></p>
            <script type="application/json" id="bloqueios-json"><?= json_encode($bloqueiosModal, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
            <script type="application/json" id="agendamento-config"><?= json_encode($configModal, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>

            <fieldset id="dias-agendamento">
                <legend>Dias <small>(segunda a sexta; fins de semana e feriados ficam bloqueados)</small></legend>
                <div class="chips">
                    <?php foreach ($diasModal as $d): ?>
                        <label class="chip-dia"<?= $d['feriado'] ? ' title="Feriado: ' . e($d['feriado']) . '"' : '' ?>>
                            <input type="checkbox" data-data="<?= e($d['data']) ?>" <?= $d['bloqueado'] ? 'disabled' : '' ?>>
                            <?= $d['rotulo'] ?>
                        </label>
                    <?php endforeach; ?>
                    <button type="button" class="chip-calendario" id="abrir-calendario" aria-expanded="false" aria-controls="calendario-dias">📅 Outros dias</button>
                </div>
                <div class="calendario-dias" id="calendario-dias" hidden></div>
                <p class="form-subtitulo" id="dias-resumo" aria-live="polite">Nenhum dia escolhido. Dá para agendar até <?= e(date('d/m/Y', strtotime($limiteYmd))) ?>.</p>
                <p class="form-subtitulo aviso-multidias" id="multidias-aviso" role="status" hidden></p>
                <div id="datas-campos"></div>
            </fieldset>

            <fieldset id="fieldset-alunos">
                <legend>Quantidade de alunos <small>(capacidade máxima: <?= CAPACIDADE_LAB ?> por laboratório)</small></legend>
                <div class="chips" id="faixas-alunos">
                    <?php foreach (FAIXAS_ALUNOS as $valor => $rotulo): ?>
                        <label class="chip-dia">
                            <input type="radio" name="alunos" value="<?= e($valor) ?>" required>
                            <?= e($rotulo) ?>
                        </label>
                    <?php endforeach; ?>
                    <button type="button" class="chip-suporte" id="alunos-suporte" title="Mais de <?= CAPACIDADE_LAB ?> alunos: o pedido é analisado por um técnico">32+</button>
                </div>
                <p class="form-subtitulo" id="faixas-ajuda">Escolha a faixa mais próxima; ela já considera possíveis faltas. Acima de <?= CAPACIDADE_LAB ?> alunos, use <strong>32+</strong>: um técnico analisa o pedido.</p>

                <!-- modo 32+: mesma tela, com a quantidade já escolhida e a justificativa -->
                <div id="bloco-mais32" hidden>
                    <div class="chips" id="faixa-mais32">
                        <span class="chip-dia chip-fixa" aria-label="Quantidade de alunos: 32 ou mais">32+</span>
                    </div>
                    <input type="hidden" name="alunos" value="<?= e(FAIXA_MAIS_32) ?>" id="alunos-mais32" disabled>
                    <label class="mais32-justificativa">Explicação / justificativa
                        <textarea name="justificativa" id="mais32-justificativa" rows="3" minlength="8" maxlength="300" disabled
                                  placeholder="Por que a turma precisa de mais de <?= CAPACIDADE_LAB ?> alunos? (ex.: apresentação de TCC, aula conjunta, prova)"></textarea>
                    </label>
                    <p class="form-subtitulo"><span id="mais32-contador">0/300 (mínimo 8)</span></p>
                    <?php if (perfilAtual() === 'Técnico'): ?>
                    <p class="form-subtitulo aviso-mais32" role="note">
                        Como técnico, o pedido <strong>não precisa de aceite</strong>: os dias ficam <strong>Pendentes</strong> até você confirmar, em Meus agendamentos, que vai usar o laboratório.
                    </p>
                    <?php else: ?>
                    <p class="form-subtitulo aviso-mais32" role="note">
                        Depois do envio, os dias ficam <strong>Pendentes</strong>. Se o técnico aceitar, você é avisado e continua <strong>Pendente</strong> até confirmar que vai usar o laboratório; se recusar, ficam <strong>Cancelados</strong>.
                    </p>
                    <?php endif; ?>
                    <div class="aviso-mais32 aviso-sem-tempo" id="mais32-sem-tempo" role="alert" hidden>
                        <p>⏱️ <strong>Não há tempo suficiente para preparar a sala.</strong> Pedidos para mais de <?= CAPACIDADE_LAB ?> alunos precisam de pelo menos <strong>1 hora</strong> de antecedência e este horário começa antes disso, então o pedido seria recusado automaticamente.</p>
                        <button type="button" class="btn-secundario" id="mais32-pedir-suporte">🛠️ Abrir solicitação de suporte</button>
                    </div>
                    <button type="button" class="btn-secundario" id="mais32-voltar">← Voltar ao agendamento normal</button>
                </div>
            </fieldset>

            <fieldset>
                <legend>Equipamentos do laboratório escolhido</legend>
                <div class="chips chips-equip">
                    <?php foreach ($equipamentosModal as $eq): ?>
                        <label data-lab="<?= e($eq['lab_slug'] ?? '') ?>" <?= ($eq['lab_slug'] ?? '') === $labInicialModal ? '' : 'hidden' ?>>
                            <input type="checkbox" name="equipamentos[]" value="<?= e($eq['codigo']) ?>"
                                   <?= $eq['status'] === 'manutencao' ? 'disabled' : '' ?>>
                            <?= e($eq['nome']) ?> (<?= e($eq['codigo']) ?>)
                            <?php if ($eq['status'] === 'manutencao'): ?><em class="equip-indisponivel">indisponível (em manutenção)</em><?php endif; ?>
                        </label>
                    <?php endforeach; ?>
                </div>
                <p class="form-subtitulo" id="equip-vazio" hidden>Este laboratório não tem equipamentos cadastrados.</p>
            </fieldset>

            <button type="submit" class="btn-primario" id="agendamento-enviar" data-tecnico="<?= perfilAtual() === 'Técnico' ? '1' : '0' ?>">Reservar</button>
        </form>

        <div class="modal-acoes"><button type="button" class="btn-secundario" data-fechar>Fechar</button></div>
    </div>
</dialog>

<!-- confirmação ao escolher mais de um dia no mesmo horário -->
<dialog id="dlg-multidias" class="modal" aria-labelledby="dlg-multidias-titulo">
    <div class="modal-corpo">
        <h2 id="dlg-multidias-titulo">Agendar em mais de um dia?</h2>
        <p class="modal-texto" id="multidias-texto"></p>
        <p class="form-subtitulo">Se confirmar, só aparecem para escolha os dias em que o laboratório, o horário e a turma estão livres.</p>
        <div class="multidias-acoes">
            <button type="button" class="btn-secundario" id="multidias-cancelar">Não, só um dia</button>
            <button type="button" class="btn-primario" id="multidias-confirmar">Sim, escolher vários dias</button>
        </div>
    </div>
</dialog>
<script src="js/agendamento.js?v=4" defer></script>
