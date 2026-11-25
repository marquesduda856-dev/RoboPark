USE integrador;

-- Horário fixo semanal dos laboratórios (se repete toda semana). Os dados iniciais vêm de app/banco/seed.php.
CREATE TABLE IF NOT EXISTS horarios_fixos (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    lab VARCHAR(30) NOT NULL,
    dia TINYINT UNSIGNED NOT NULL COMMENT '0 = segunda ... 4 = sexta',
    periodo CHAR(1) NOT NULL COMMENT 'm = manhã, t = tarde, n = noite',
    turma VARCHAR(40) NOT NULL,
    resp VARCHAR(120) NOT NULL,
    equip VARCHAR(255) NOT NULL DEFAULT '' COMMENT 'códigos (patrimônio) separados por vírgula',
    sem_checkin TINYINT(1) NOT NULL DEFAULT 0,
    UNIQUE KEY uq_horario (lab, dia, periodo),
    CONSTRAINT fk_horario_lab FOREIGN KEY (lab) REFERENCES laboratorios(slug)
        ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB;
