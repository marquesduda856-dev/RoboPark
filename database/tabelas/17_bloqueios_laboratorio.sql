USE integrador;

-- Bloqueio de laboratório pelo técnico (feriado, evento, obra...). periodo NULL = o dia todo.
CREATE TABLE IF NOT EXISTS bloqueios_laboratorio (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    lab VARCHAR(30) NOT NULL,
    data_inicio DATE NOT NULL,
    data_fim DATE NOT NULL,
    periodo ENUM('m', 't', 'n') NULL,
    motivo VARCHAR(200) NOT NULL,
    criado_por INT UNSIGNED NULL,
    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_bloqueio_lab_data (lab, data_inicio, data_fim),
    CONSTRAINT fk_bloqueio_lab FOREIGN KEY (lab) REFERENCES laboratorios(slug) ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_bloqueio_usuario FOREIGN KEY (criado_por) REFERENCES usuarios(id) ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB;
