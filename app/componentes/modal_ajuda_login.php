<?php
/* modal_ajuda_login.php - ajuda da tela de login. */

$topicosLogin = [
    [
        'titulo' => 'Como entrar na minha conta',
        'passos' => [
            'Escolha a aba do seu perfil: Aluno/Usuário, Professor ou Técnico.',
            'Digite o e-mail institucional e a senha (mínimo de 8 caracteres). Use o ícone do olho para conferir a senha digitada.',
            'Professores e técnicos também informam o token de acesso fornecido pela coordenação.',
            'Se aparecer “Essa conta é de …”, você escolheu a aba errada: troque de aba e tente de novo.',
        ],
    ],
    [
        'titulo' => 'Criar uma conta',
        'passos' => [
            'Clique em “Criar conta”, escolha a aba (Aluno/Usuário ou Professor) e preencha os dados.',
            'Aluno: informe a matrícula e escolha curso, semestre e período. A turma é o código semestre + período + curso, por exemplo 2MD.',
            'Professor: precisa do token de acesso da coordenação.',
            'Contas de técnico não são criadas por aqui: outro técnico cadastra em Gerenciar perfis.',
            'Para concluir, leia e aceite os Termos de uso e a Política de privacidade.',
        ],
    ],
    [
        'titulo' => 'Entrar como visitante',
        'passos' => [
            'Clique em “Só quero olhar (visitante)”: você entra sem conta e sem senha.',
            'O visitante consulta a agenda, os laboratórios, os equipamentos (com o status real, inclusive manutenção) e o Diário, com os nomes das pessoas abreviados.',
            'Visitantes não agendam nem agem sobre reservas. Para isso, crie uma conta ou entre com a sua.',
            'Entrar como visitante vale como aceite dos Termos de uso.',
        ],
    ],
    [
        'titulo' => 'Esqueci minha senha',
        'passos' => [
            'Clique em “Esqueci minha senha” abaixo do campo de senha e informe o e-mail da conta.',
            'Você recebe um e-mail do LabSchedule com um botão “Criar nova senha” (confira também a caixa de spam).',
            'O link vale por 30 minutos e só pode ser usado uma vez. A nova senha precisa ter pelo menos 8 caracteres.',
            'Não recebeu o e-mail? Clique em “Solicitar suporte” (abaixo do campo de senha), escolha “Esqueci minha senha” e informe o e-mail da conta: o pedido vira um chamado e um técnico entra em contato.',
        ],
    ],
    [
        'titulo' => 'Esqueci meu e-mail de acesso',
        'passos' => [
            'Use o e-mail institucional que você informou no cadastro.',
            'Se não lembra qual foi, clique em “Solicitar suporte”, escolha “Esqueci meu e-mail”, informe seu nome completo e como o técnico pode te encontrar.',
            'O técnico procura a sua conta e fala com você pelo contato informado.',
        ],
    ],
    [
        'titulo' => 'O token de acesso não funciona (professor e técnico)',
        'passos' => [
            'O token é fornecido pela coordenação e vale para o perfil escolhido na aba: o de professor não entra como técnico.',
            'Confira se não há espaços sobrando e se a aba está certa.',
            'Se perdeu o token ou ele continua sendo recusado, use “Solicitar suporte” e escolha “Esqueci o token”. Não escreva o token no pedido.',
        ],
    ],
    [
        'titulo' => 'Conta bloqueada após 3 tentativas erradas',
        'passos' => [
            'Depois de 3 tentativas erradas com o mesmo e-mail, a conta é bloqueada por segurança.',
            'Só um técnico pode liberar. Na tela de login aparece o botão “Solicitar suporte” (ou abra aqui em baixo): informe o e-mail da conta (ele precisa existir no sistema) e como o técnico pode te encontrar.',
            'Quando a conta for liberada, entre de novo. Se esqueceu a senha, use “Esqueci minha senha”.',
        ],
    ],
    [
        'titulo' => 'Sou técnico novo: primeiro acesso',
        'passos' => [
            'Na aba Técnico, entre com o e-mail, a senha criada pelo técnico que fez o seu cadastro e o token de acesso da coordenação.',
            'Depois de entrar, o sino avisa para trocar a senha. Você pode trocar (Meu perfil → Alterar senha) ou manter a atual.',
        ],
    ],
    [
        'titulo' => 'Minha conta foi suspensa',
        'passos' => [
            'Você consegue entrar, mas só vê o sino e a página para escrever a sua explicação. O motivo da suspensão aparece lá e no sino.',
            'A coordenação lê a explicação e pode reativar a conta ou manter a suspensão (7 dias; em reincidência, 30 dias). Passado o prazo, o acesso volta sozinho.',
        ],
    ],
    [
        'titulo' => 'Dúvida sobre os termos ou problema no site',
        'passos' => [
            'Em “Solicitar suporte” você também pode escolher “Dúvida sobre os termos” ou “Problema no site”.',
            'Informe o seu nome, um contato e descreva o que aconteceu (página, o que você fez e o que apareceu), com no mínimo 10 caracteres.',
            'O pedido vai para os técnicos, que respondem pelo contato informado. O limite é de 3 pedidos por hora.',
        ],
    ],
];
?>
<!-- modal: ajuda do login -->
<dialog id="dlg-ajuda" class="modal" aria-labelledby="dlg-ajuda-titulo">
    <div class="modal-corpo">
        <h2 id="dlg-ajuda-titulo">Ajuda para entrar</h2>
        <p class="form-subtitulo">Dúvidas sobre acesso, cadastro e senha. Ajuda sobre agendamentos e laboratórios fica disponível depois que você entra.</p>

        <div class="ajuda-topicos">
            <?php foreach ($topicosLogin as $t): ?>
                <details class="topico">
                    <summary>
                        <span aria-hidden="true">📄</span>
                        <strong><?= e($t['titulo']) ?></strong>
                    </summary>
                    <ol class="topico-passos">
                        <?php foreach ($t['passos'] as $p): ?>
                            <li><?= e($p) ?></li>
                        <?php endforeach; ?>
                    </ol>
                </details>
            <?php endforeach; ?>
        </div>

        <div class="ajuda-opcoes">
            <button type="button" class="contato" data-abrir="dlg-acesso">
                <span class="contato-icone" aria-hidden="true">🛠️</span>
                <span class="contato-texto">
                    <strong>Solicitar suporte</strong>
                    <small>Problemas para entrar, conta bloqueada, dúvidas sobre os termos ou problemas no site. Não precisa estar logado.</small>
                </span>
            </button>
        </div>

        <div class="modal-acoes"><button type="button" class="btn-secundario" data-fechar>Fechar</button></div>
    </div>
</dialog>
