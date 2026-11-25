-- schema.sql — roda só quando o volume do MySQL é criado pela primeira vez (Docker).
--
-- As tabelas do LabSchedule NÃO ficam aqui: são criadas (e atualizadas) sozinhas pelo PHP,
-- em app/banco/migracao.php, na primeira visita ao site. Isso serve para banco novo e para banco já em uso.
-- Os dados iniciais (laboratórios, equipamentos, turmas, contas de demonstração, horários fixos)
-- estão em app/banco/seed.php.
--
-- Os arquivos de database/tabelas/ mostram cada tabela separada, para consulta ou para rodar à mão.

CREATE TABLE IF NOT EXISTS exemplos (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    titulo VARCHAR(120) NOT NULL,
    criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);
