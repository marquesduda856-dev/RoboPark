USE integrador;

-- Cada suspensão e a decisão da coordenação (Pendente, Reativada ou Mantida por 7/30 dias).
-- O sistema lê esta tabela para saber a reincidência: 1ª mantida = 7 dias, 2ª = 30 dias, 3ª = exclusão.
CREATE TABLE IF NOT EXISTS suspensoes_historico (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    usuario_id INT UNSIGNED NOT NULL,
    origem ENUM('Técnico', 'Sistema') NOT NULL DEFAULT 'Técnico',
    motivo VARCHAR(300) NOT NULL,
    iniciada_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    iniciada_por INT UNSIGNED NULL,
    decisao ENUM('Pendente', 'Reativada', 'Mantida') NOT NULL DEFAULT 'Pendente',
    dias SMALLINT UNSIGNED NULL,
    decidida_em DATETIME NULL,
    decidida_por INT UNSIGNED NULL,
    INDEX idx_suspensao_usuario (usuario_id, decisao),
    CONSTRAINT fk_suspensao_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_suspensao_iniciada FOREIGN KEY (iniciada_por) REFERENCES usuarios(id) ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT fk_suspensao_decidida FOREIGN KEY (decidida_por) REFERENCES usuarios(id) ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB;
