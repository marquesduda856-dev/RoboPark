# LabSchedule Academy

Sistema web para agendar e acompanhar o uso dos laboratórios da escola: agenda semanal por laboratório, reservas com
check-in e check-out, controle de equipamentos (manutenção), diário público de atividades e perfis de acesso diferentes
para aluno, professor, técnico e visitante.

Projeto Integrador — desenvolvido em PHP, Apache e MySQL 8.4.

## Equipe e acompanhamento

| Integrante | Responsabilidade |
| --- | --- |
| Eduarda Marques | Banco de Dados, página Labs |
| Guilherme Henrique | Login, perfil, equipamentos e diário |
| Vitor de Freitas | Página Agenda e Meus agendamentos |
| Brenda | Página Início e parte do Banco de Dados |

## Dias para agendar

- O novo agendamento permite marcar vários dias: atalhos da semana atual e o botão **Outros dias**, que abre um calendário.
- Só de segunda a sexta, de hoje até **60 dias** à frente (`ANTECEDENCIA_MAX_DIAS`). Fins de semana e feriados ficam bloqueados no calendário e o servidor confere de novo.
- Os feriados (nacionais e do estado de SP, com a Sexta-feira Santa calculada pela Páscoa) ficam em `app/logica/feriados.php`. Carnaval e Corpus Christi são só ponto facultativo no estado, então não entram; aniversário de Santo André também não (é municipal). Essas e outras datas (recesso, evento) o técnico bloqueia em **Bloqueios**.
- Em **feriado** todos os horários do dia aparecem como **Indisponível**: na Agenda (vale mais que turma fixa ou bloqueio), no Início, em Labs e no painel de horários livres do login. O servidor também recusa o agendamento.
- Em cada laboratório, o novo agendamento mostra **só os equipamentos daquele laboratório** (o servidor confere de novo).

## Pedido para 32+ alunos

- Cada laboratório comporta até **32 alunos** (`CAPACIDADE_LAB`). No novo agendamento, o botão **32+** abre a mesma tela (laboratório, período, turma, dias e equipamentos) com a quantidade já escolhida e um campo de **justificativa** (8 a 300 caracteres).
- Ao enviar, cada dia nasce **Pendente** (`agendamentos.mais32 = 1`) e vira um chamado do tipo `mais32` para os técnicos, que decidem em **Chamados**: **Aceitar** muda os dias para **Aguardando check-in** e avisa a turma; **Recusar** (com motivo opcional) muda para **Cancelado** e libera o horário.
- Quem pediu não confirma esse pedido (não há prazo de 24 h) e um técnico não responde ao próprio pedido. Sem resposta até o início do horário, o sistema cancela e isso **não** conta como falta de check-in.
- Na faixa de alunos (1–8, 9–16, 17–24, 25–32 ou 32+) o técnico vê quantos alunos estão na sala ao clicar num laboratório **Em uso** no Início.

## Confirmação dos agendamentos

- Agendamento novo de professor/técnico nasce **Pendente** e o dono confirma em *Meus agendamentos* até **24 h antes** do horário.
- 10 min antes desse prazo o dono recebe a mensagem do sistema (faixa no topo do site, aviso em *Meus agendamentos* e linha no Diário).
- Sem confirmação até o prazo, o sistema **cancela** sozinho e o horário volta para a Agenda. O dono só cancela com 24 h ou mais de antecedência.
- Agendamento feito com menos de 24 h de antecedência já nasce confirmado.
- Cancelados não são apagados (ficam no histórico); a vaga é liberada pela coluna `vaga_ativa` (índice único `uq_lab_data_periodo_ativa`).
- O site executa a rotina a cada página aberta. Para ela rodar no minuto exato, mesmo sem ninguém navegando, agende `php app/ferramentas/cron_confirmacoes.php` a cada minuto.

## Deploy

Passo a passo para publicar no Coolify: [docs/deploy-coolify.md](docs/deploy-coolify.md).

## Banco de dados: Docker × MySQL do PC

Há dois bancos possíveis e cada um é um **perfil** em `app/banco/config.local.php` (modelo: `config.local.exemplo.php`):

| Perfil | Onde está | Host:porta | Usuário | Senha |
|---|---|---|---|---|
| `mysql` | MySQL do próprio PC (XAMPP) | `127.0.0.1:3306` | `root` | *(vazia)* |
| `docker` | container `db`, visto pelo PC | `127.0.0.1:3309` | `integrador` | `Senai123` (a do `.env`) |

- Para trocar, mude **uma linha**: `'perfil' => 'mysql'` ou `'perfil' => 'docker'`. Sem o arquivo, vale o `docker`.
- Dentro do container o app não usa perfil: o `compose.yaml` já passa `DB_HOST=db` e a porta **3306 da rede interna** (por isso o `.env` tem `DB_PORT=3306`; a 3309 é só a porta que o PC enxerga, definida no `compose.override.yaml`).
- Abra `app/ferramentas/diagnostico_banco.php` (com `APP_DEBUG`) para ver qual perfil está ativo, se cada porta responde e para criar/atualizar as tabelas no banco escolhido. Ao trocar de perfil o site migra o banco novo sozinho.

## Menu lateral por perfil e status dos laboratórios

- **Aluno:** Início, Agenda, Labs, Diário. **Visitante:** esses + Equip. (só consulta, com o status real e nomes abreviados; no lugar do sino aparece o botão “Entrar ou criar conta”). **Professor:** esses + Meus agendamentos. **Técnico:** Início, Agenda, Labs, Equip., Diário, Agendamentos, Chamados e Bloqueios. (A página Equip. continua acessível ao professor por link e por notificação; só o item do menu é do técnico.)
- **Labs:** o selo do card é calculado na hora e a página se atualiza sozinha a cada 15 s. **Fechado** (amarelo) = o técnico bloqueou o laboratório para o horário de agora (dia todo ou só este período); **Em uso** = check-in sem check-out ou aula fixa/reserva em andamento (a mesma regra da Agenda); **Livre** = nenhuma das duas. Reserva esperando check-in aparece como aviso no card; bloqueios de hoje e dos próximos 7 dias também.

## Páginas do técnico

- **Agendamentos** (no lugar de *Meus agendamentos* para o técnico): todos os agendamentos de professores e técnicos, com o tipo e o nome de quem agendou; o técnico cancela, muda o horário (outro horário livre do mesmo laboratório), muda a turma e faz check-in/check-out.
- **Chamados:** cada chamado abre um detalhe com o problema descrito; ao marcar *Resolvido* o técnico escreve a solução, que fica guardada no chamado (aba *Resolvidos*), e os avisos dele somem do sino.
- **Alterar senha** (Meu perfil e aviso do sino): qualquer conta logada troca a senha com a senha atual; quem teve a senha criada por outro técnico recebe o aviso no sino e pode também manter a atual.
- **Gerenciar perfis** (menu do usuário): ver todas as contas, mudar a turma de aluno, suspender contas (o motivo vai pelo sino e a pessoa, sem acesso ao resto do site, se explica em `conta_suspensa.php`; o técnico reativa), excluir contas e criar novo técnico.
- **Suspensão de conta:** a explicação de quem está suspenso chega aos técnicos como um **chamado** (assunto *Suspensão de conta*) com 3 opções: **Reativar conta** (acesso total de volta), **Manter suspensão** (7 dias; em reincidência, 30 dias; o sistema lê o histórico em `suspensoes_historico`) e **Excluir conta** (com confirmação; é a regra em nova reincidência). Terminado o prazo, o acesso volta sozinho. Professor com agendamentos sem check-in (passou a tolerância de 15 min): na **3ª** vez recebe um aviso automático e na **4ª** a conta é suspensa automaticamente e segue o mesmo caminho (tabela `faltas_checkin`; o que já tinha passado antes da atualização do banco não conta). Suspensões e exclusões aparecem só no Diário dos técnicos, não no público.
- **Sino 🔔:** notificações separadas em *Não lidas* e *Lidas*.
- **Bater ponto (plantão):** botão no menu do perfil do técnico, logo abaixo da foto: **Iniciar plantão** (verde) vira **Finalizar plantão** (vermelho). Iniciar e finalizar viram linhas no **Diário** (com a duração); a linha “iniciou o plantão” traz o botão **Solicitar suporte técnico** (o mesmo modal da Ajuda). Fechar a aba do site com o plantão aberto o encerra sozinho (com 25 s de tolerância para trocar de página ou atualizar). Sair da conta também encerra. O Diário e o *Suporte técnico* da Ajuda mostram para todos quem está de plantão agora (ou que não há ninguém). O técnico vê também o registro de plantões dos últimos 7 dias. Plantão esquecido aberto é encerrado sozinho às 22:00 do dia em que começou. Tabela `plantoes`.

## E-mail real do "Esqueci minha senha" (Gmail)

O link de redefinição é enviado **de verdade** por SMTP (`app/logica/email.php`, PHP puro, sem instalar nada). Quem pede a recuperação
recebe no e-mail cadastrado (Gmail ou institucional). Quem **envia** é uma conta Gmail do sistema, configurada uma vez:

1. Use uma conta Gmail só para o sistema (ex.: `labschedule.senai@gmail.com`).
2. Nessa conta, ligue a **Verificação em duas etapas** (Conta Google → Segurança).
3. Ainda em Segurança, abra **Senhas de app**, crie uma (nome "LabSchedule") e copie as **16 letras**. A senha normal do Gmail **não funciona**.
4. Preencha no `.env` (Docker) ou nas variáveis de ambiente do Coolify:
   `MAIL_USERNAME=labschedule.senai@gmail.com` e `MAIL_PASSWORD=<as 16 letras>` (os demais `MAIL_*` já têm padrão do Gmail).
   Sem Docker (XAMPP): copie `app/config/email.local.exemplo.php` para `app/config/email.local.php` e preencha.
5. Teste: `docker compose exec app php ferramentas/teste_email.php seu.email@gmail.com` (ou `php app/ferramentas/teste_email.php ...` no XAMPP).
   O teste mostra o motivo exato se falhar (senha errada, porta bloqueada, etc.).

Observações: o Gmail permite cerca de 500 envios por dia por conta; o servidor precisa liberar saída na porta 587 (ou 465 com `MAIL_ENCRYPTION=ssl`);
com `APP_ENV=production` o link nunca aparece na tela, só vai por e-mail; defina também `APP_URL` para o link apontar para o endereço público do site.

## Notificações (sino 🔔) e suporte técnico

Cada usuário tem a sua caixa de notificações (tabela `notificacoes`). O número no sino mostra as não lidas e atualiza sozinho a cada ~45 s.
Quem recebe o quê:

| Perfil | Notificações |
|---|---|
| **Aluno** | aula da sua turma agendada, cancelada, alterada ou começando em 1 h; andamento dos seus pedidos de suporte; conta |
| **Professor** | confirmar agendamento (10 min antes do prazo), agendamento cancelado, 15 min sem check-in, aula em 1 h, divergência na agenda, equipamento em manutenção ou liberado, andamento dos pedidos de suporte; conta |
| **Técnico** | **todo novo pedido de suporte**, equipamento marcado em manutenção ou liberado, divergências e pedido de mediação; conta |

**Suporte técnico:** Ajuda → Suporte técnico grava o pedido (`chamados_suporte`) e avisa **todos os técnicos**. Eles atendem em **Chamados**
(menu lateral, só técnico): *Assumir* avisa quem pediu (e os outros técnicos); *Marcar resolvido* avisa quem pediu de novo.
Visitantes não têm conta e por isso não pedem suporte nem recebem notificações.

**Pedir ajuda ao professor (aluno):** a tela lista todos os professores; quem agendou laboratório para a turma do aluno aparece primeiro e já vem marcado, mas o aluno marca ou desmarca qualquer um (mínimo de um). Todos os marcados recebem a mensagem pelo sino 🔔.

Avisos por horário (aula em 1 h, falta de check-in, lembretes) são gerados quando alguém abre uma página, no máximo 1 vez por minuto por sessão,
e nunca se repetem (cada aviso tem uma chave única). O `app/ferramentas/cron_confirmacoes.php` roda tudo isso também sem ninguém navegando.

## Quem pode cancelar agendamentos

- **Técnico:** cancela qualquer agendamento (de professores e horários fixos), sem prazo. O responsável é avisado pelo sino e o cancelamento fica no Diário ("cancelado pelo técnico").
- **Professor:** cancela apenas o **próprio** agendamento, com 24 h ou mais de antecedência (ou se ele já estiver liberável por falta de check-in).
- **Aluno e visitante:** não cancelam.
- A regra está em `podeCancelarReserva()` (`app/logica/reservas_regras.php`): o botão "Cancelar" da Agenda só aparece para quem pode, e o servidor confere de novo.

## Estrutura da pasta `app/`

```
app/
├── index.php    porta de entrada: sem login vai para o login.php, com login vai para o home.php
├── init.php     PONTO DE PARTIDA de toda página (uma linha: require __DIR__ . '/init.php';) — chama logica/init.php
├── nav.php      NAVEGAÇÃO das páginas internas: decide os itens do menu e quem vê cada um; desenha via componentes/menu_lateral.php
├── login.php, logout.php …   páginas e endereços do site (ficam na raiz: os links não mudam)
│   ├── home.php  agenda.php  labs.php  equip.php  meus_agendamentos.php  chamados.php  diario.php
│   ├── bloqueios.php (técnico)
│   ├── esqueci_senha.php  redefinir_senha.php  alterar_senha.php
│   └── busca.php  notificacoes.php  perfil_salvar.php  reserva_acoes.php  suporte_enviar.php   (recebem formulários / respondem ao JS)
├── logica/    lógica do sistema (não são páginas)
│   ├── init.php               sessão, permissões, CSRF, avisos rápidos e conferência da conta (o init.php da raiz chama este)
│   ├── agenda_dados.php       dados e status da agenda (carregado pelas páginas)
│   ├── reservas_banco.php     reservas no banco: gravar, confirmar, cancelar, check-in/out
│   ├── reservas_regras.php    regras: divergências, quem pode cancelar, ações permitidas
│   ├── catalogo.php           laboratórios, equipamentos e horários fixos
│   ├── usuarios.php           contas, turmas e redefinição de senha
│   ├── bloqueios.php          bloqueio de laboratório pelo técnico
│   ├── turmas.php             cursos técnicos, períodos (horários) e códigos de turma (ex.: 2MD)
│   ├── notificacoes_dados.php sino 🔔 e chamados de suporte
│   ├── avisos_checkin.php     avisos de check-in / check-out / confirmação
│   ├── diario_dados.php       Diário público
│   ├── feriados.php           feriados e dias sem agendamento
│   └── email.php              envio de e-mail (SMTP/Gmail)
├── componentes/    pedaços de tela reaproveitados
│   ├── menu_lateral.php (o desenho do menu, chamado pelo nav.php), recuperacao_layout.php
│   └── modal_agendamento.php, modal_ajuda.php, modal_perfil.php, modal_termos.php, modal_privacidade.php, icones.php (favicon)
├── foto.php     entrega as fotos de perfil guardadas no banco (tabela usuario_fotos); as fotos-semente dos técnicos ficam em banco/fotos_tecnicos/; se a imagem de um técnico não estiver no banco deste PC (projeto copiado de outro computador), `logica/fotos_semente.php` a restaura sozinha na primeira vez que a foto é pedida, e qualquer foto que ainda falhe vira a inicial do nome ou o ícone 👤 (`js/fixos.js`)
├── ferramentas/ uso do técnico/desenvolvedor: cron_confirmacoes.php, teste_email.php, diagnostico_banco.php, diagnostico_funcoes.php
├── favicon.ico  ícone da aba do navegador (versões 16 e 32 px em img/LabSchedule/icones/, incluídas por componentes/icones.php)
├── config/      email.local.exemplo.php (copie para email.local.php; esse arquivo não vai para o Git)
├── banco/       conexão, migração e dados iniciais
├── css/  js/  img/
```

As pastas `logica/`, `componentes/` e `config/` têm um `.htaccess` que impede abrir esses arquivos direto pelo navegador.

## Cursos, turmas e períodos

O SENAI tem 4 cursos técnicos, usados como turmas. O **código da turma** é `semestre + período + curso`:

| Curso | Letra | | Período | Letra | Horário |
|---|---|---|---|---|---|
| Técnico em Automação Industrial | **A** | | Manhã | **M** | 7:45–11:00 |
| Técnico em Mecatrônica | **M** | | Tarde | **T** | 13:45–17:00 |
| Técnico em Desenvolvimento de Sistemas | **D** | | Noite | **N** | 19:45–22:00 |
| Técnico em Cibersistemas para Automação | **C** | | | | |

Exemplos: `1MA` (1º semestre, manhã, Automação), `3TA`, `2NA`, `2MD` (2º semestre, manhã, Desenvolvimento de Sistemas). São 48 turmas (semestres de 1 a 4).

- **Cadastro do aluno:** pergunta curso, semestre e período e monta a turma. O "Meu perfil" mostra a turma (ex.: `2MD`) e, em "Editar perfil", o aluno pode corrigi-la.
- **Professor/técnico:** ao agendar um laboratório escolhe a turma na lista. Os alunos dessa turma recebem uma notificação no sino quando a aula é **agendada** (laboratório, dia e horário), quando o professor faz o **check-in** (aula iniciada) e se ela for **cancelada**.
- **Manutenção de equipamento:** professor e técnico precisam fazer um breve relato (mínimo de 10 caracteres) do que aconteceu.
- Os horários dos períodos ficam em `app/logica/turmas.php` (constante `PERIODOS`); os cursos, também.

## Aulas da minha turma e bloqueio de laboratórios

- **Aulas da minha turma (aluno):** na Home do aluno aparece a lista das aulas da turma dele (ex.: `2MD`) de hoje até o fim da semana que vem, com laboratório, dia, horário, professor e situação (agendada, aguardando confirmação do professor, em andamento, concluída ou laboratório bloqueado). Mostra os horários fixos e os agendamentos feitos por professores e técnicos. Se a turma ainda estiver no formato antigo, a Home pede para corrigir em "Meu perfil".
- **Bloqueio de laboratório (técnico):** menu **Bloqueios** (`bloqueios.php`, só técnico). O técnico escolhe o laboratório, as datas, o período (ou o dia todo) e o motivo.
  - Enquanto vale, ninguém agenda ali (nem por mudança de laboratório ou de dia): o formulário de agendamento desabilita o laboratório nas datas bloqueadas, a Agenda mostra "🚧 Bloqueado" e o cartão do laboratório em Labs mostra "Fechado" (amarelo) enquanto o bloqueio vale.
  - Ao criar, o técnico pode **cancelar os agendamentos que já estavam marcados**: o professor responsável e os alunos da turma recebem o aviso no sino. As turmas dos horários fixos afetados também são avisadas, e professores e técnicos recebem "laboratório bloqueado".
  - O técnico remove o bloqueio quando quiser, e todos recebem "laboratório liberado". Criar e remover ficam registrados no Diário público.
  - Tabela: `bloqueios_laboratorio` (`periodo` vazio = dia todo). Regras em `app/logica/bloqueios.php`.
