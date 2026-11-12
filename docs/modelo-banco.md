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
| `diario` | Linhas do Diário público (quando, texto, autor). |
| `reservas_liberadas` | Períodos de horário fixo que foram liberados por falta de check-in. |
| `schema_versao` | Controla a versão do banco para a migração automática. |

## Dados iniciais (populado)

Gravados pela migração, a partir de `app/banco/seed.php`: 4 laboratórios, 6 equipamentos, 17 turmas, 7 contas de teste, 2 tokens e 26 horários fixos.
Em banco novo entram também 5 agendamentos e 6 linhas de diário de demonstração, para as telas "Meus agendamentos" e "Diário" já mostrarem informação.
