# Modelo do banco de dados — LabSchedule Academy

Diagrama das tabelas criadas por `app/banco/migracao.php` (MySQL 8.4). O GitHub desenha o diagrama abaixo automaticamente.

```mermaid
erDiagram
    turmas ||--o{ usuarios : "turma do aluno"
    usuarios ||--o| responsaveis : "dados de contato"
    usuarios ||--o{ agendamentos : "faz"
    usuarios ||--o{ redefinicoes_senha : "pede"
    usuarios ||--o{ equip_manutencao : "registra"
    laboratorios ||--o{ equipamentos : "possui"
    laboratorios ||--o{ agendamentos : "é reservado em"
    laboratorios ||--o{ horarios_fixos : "tem aulas fixas"
    agendamentos ||--o{ agendamento_equipamentos : "usa"
    equipamentos ||--o{ agendamento_equipamentos : "é usado em"
    equipamentos ||--o| equip_manutencao : "pode estar em"
    agendamentos ||--o{ diario_eventos : "gera"

    turmas {
        int id PK
        varchar codigo_turma UK
        varchar nome_curso
        enum turno
    }
    usuarios {
        int id PK
        varchar nome
        varchar email UK
        varchar senha_hash
        enum perfil "Aluno, Professor ou Técnico"
        varchar matricula UK
        int turma_id FK
        varchar foto_perfil
        datetime suspensa_em "preenchida = conta suspensa"
        varchar suspensao_motivo
        int suspensa_por
        varchar suspensao_resposta "explicação da própria pessoa"
        datetime suspensao_resposta_em
  datetime suspensa_ate "fim da suspensão mantida (7 ou 30 dias); vazio = aguardando decisão"
    }
    responsaveis {
        int id PK
        int usuario_id FK
        varchar telefone
    }
    laboratorios {
        int id PK
        varchar slug UK
        varchar nome
        varchar bloco
        int capacidade
        enum especializacao
    }
    equipamentos {
        int id PK
        int laboratorio_id FK
        varchar nome
        varchar patrimonio UK
        enum status "disponivel, em-uso ou manutencao"
    }
    agendamentos {
        int id PK
        varchar lab FK "slug do laboratório"
        date data
        char periodo "m, t ou n"
        varchar turma
        int usuario_id FK
        datetime checkin_em
        datetime checkout_em
        enum status_confirmacao
        varchar alunos_faixa "1-8, 9-16, 17-24, 25-32 ou 32+"
        tinyint mais32 "1 = pedido de 32+ (o técnico decide)"
        varchar justificativa "explicação do pedido de 32+"
        int chamado_id FK "chamado que guarda o pedido de 32+"
    }
    agendamento_equipamentos {
        int agendamento_id PK, FK
        int equipamento_id PK, FK
    }
    equip_manutencao {
        int equip_id PK, FK
        text descricao
        int usuario_id FK
        timestamp desde
    }
    horarios_fixos {
        int id PK
        varchar lab FK
        tinyint dia "0 = segunda ... 4 = sexta"
        char periodo
        varchar turma
        varchar resp
    }
    redefinicoes_senha {
        int id PK
        int usuario_id FK
        char token_hash UK
        datetime expira_em
        datetime usado_em
    }
    diario_eventos {
        int id PK
        enum tipo_evento
        int usuario_id FK
        int agendamento_id FK
        timestamp criado_em
    }
```

## Tabelas sem relacionamento no diagrama

| Tabela | Para que serve |
|---|---|
| `tokens_acesso` | Token da coordenação (guardado como hash) que professor e técnico informam ao entrar. Uma linha por perfil. |
| `diario` | Linhas do Diário público (quando, texto, autor, turma do check-in/out e destinatário do lembrete). |
| `reservas_liberadas` | Períodos de horário fixo que foram liberados por falta de check-in. |
| `schema_versao` | Controla a versão do banco para a migração automática. |

## Dados iniciais (populado)

Gravados pela migração, a partir de `app/banco/seed.php`: 8 laboratórios (2 de cada tipo), 52 equipamentos, 48 turmas (4 cursos × 4 semestres × 3 períodos), 7 contas de teste, 2 tokens e 26 horários fixos.
Em banco novo entram também 5 agendamentos e 6 linhas de diário de demonstração, para as telas "Meus agendamentos" e "Diário" já mostrarem informação.

## Notificações e chamados de suporte (v6)

- `notificacoes (id, usuario_id, tipo, titulo, mensagem, link, chave, criada_em, lida_em)` — uma linha por usuário e por aviso.
  `UNIQUE (usuario_id, chave)` impede repetir o mesmo aviso (a chave é opcional).
- `chamados_suporte (id, usuario_id, assunto, descricao, status, tecnico_id, criado_em, atendido_em, resolvido_em)` —
  `status`: Aberto, Em atendimento ou Resolvido. Cada novo chamado gera uma notificação para todos os usuários com perfil Técnico.
  A coluna `tipo` diferencia `suporte`, `suspensao` (conta suspensa) e `mais32` (pedido de agendamento para 32+ alunos, respondido com Aceitar ou Recusar).

## Ajuda ao professor com resposta (v27)

- `ajuda_professor (id, aluno_id, professor_id, turma, mensagem, resposta, criada_em, respondida_em)` — uma linha por professor avisado
  no pedido do aluno. Enquanto `respondida_em` é nulo, o professor vê a dúvida em "Aguardando resposta" (`ajuda_professor.php`).
- Fluxo: aluno envia (`ajuda_professor_enviar.php`) → aviso no sino do professor com link para a dúvida → professor responde
  (`responderAjudaProfessor()`, uma vez por dúvida) → aviso `ajuda-resposta:<id>` no sino do aluno e a resposta aparece em "Dúvidas".

## Pedido de 32+ alunos (v25)

- `agendamentos.mais32`, `justificativa` e `chamado_id` (índice `idx_chamado`) ligam cada dia pedido ao chamado.
- Fluxo: `Pendente` → aceito: `Confirmado` ("Aguardando check-in" na tela) · recusado ou sem resposta até o início do horário: `Cancelado` (a vaga volta pela coluna `vaga_ativa`).
- A migração `BANCO_VERSAO = 25` cria as colunas e também restaura as fotos dos técnicos que ficaram com o link `foto.php?…` sem imagem no banco.

## Bloqueio de laboratórios (v10)

- `bloqueios_laboratorio (id, lab, data_inicio, data_fim, periodo, motivo, criado_por, criado_em)` — `lab` aponta para `laboratorios.slug`;
  `periodo` é `m`, `t`, `n` ou vazio (bloqueia o dia todo); `criado_por` é o técnico (`usuarios.id`).


## Tabelas de acesso e segurança (v0.6.10)

| Tabela | Para que serve |
|---|---|
| `exclusoes_tecnico` | Pedido para excluir a conta de um técnico: um técnico pede e **outro** aprova (`gerenciar_perfis.php`). Só pode haver um pedido pendente por técnico. |
| `login_tentativas` | Conta de falhas de login por e-mail. Na 3ª senha/token errado (dentro de 30 min) a conta fica bloqueada até um técnico liberar. |
| `usuario_fotos` | Fotos de perfil (JPG/PNG/WEBP até 2 MB) guardadas no banco; `usuarios.foto_perfil` guarda a URL `foto.php?id=…`. As fotos dos técnicos vêm de `banco/fotos_tecnicos/`. |
| `solicitacoes_acesso` | Pedidos feitos na tela de login por conta bloqueada: "esqueci meu e-mail", "esqueci minha senha" ou "esqueci o token", além de dúvidas sobre os termos e problemas no site. Os técnicos veem e atendem em Gerenciar perfis. |

Outras regras: a cada página o `logica/init.php` confere se a conta da sessão ainda existe (conta excluída = sessão encerrada), e o
`perfil_salvar.php` grava nome, e-mail (único) e foto no banco; se o e-mail muda, as reservas dele (`agendamentos.dono_email`) acompanham.
