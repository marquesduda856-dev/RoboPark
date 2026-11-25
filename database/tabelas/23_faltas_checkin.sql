USE integrador;

-- Agendamentos de professores sem check-in (passou a tolerância de 15 min).
-- 3ª falta = aviso automático; 4ª = suspensão automática. penalizada_em preenchida = já virou suspensão (não conta mais).
CREATE TABLE IF NOT EXISTS faltas_checkin (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    agendamento_id INT UNSIGNED NOT NULL,
    usuario_id INT UNSIGNED NOT NULL,
    registrada_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    penalizada_em DATETIME NULL,
    UNIQUE KEY uq_falta_agendamento (agendamento_id),
    INDEX idx_falta_usuario (usuario_id, penalizada_em),
    CONSTRAINT fk_falta_agendamento FOREIGN KEY (agendamento_id) REFERENCES agendamentos(id) ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_falta_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB;
