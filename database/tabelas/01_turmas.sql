
USE integrador;

CREATE TABLE IF NOT EXISTS turmas (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nome_curso VARCHAR(100) NOT NULL,
    codigo_turma VARCHAR(20) NOT NULL UNIQUE,
    turno ENUM('Manhã', 'Tarde', 'Noite') NOT NULL
) ENGINE=InnoDB;
