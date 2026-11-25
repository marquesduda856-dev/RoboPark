USE integrador;

-- Fotos de perfil guardadas no banco (servidas por app/foto.php)
CREATE TABLE IF NOT EXISTS usuario_fotos (
    usuario_id INT UNSIGNED NOT NULL PRIMARY KEY,
    tipo VARCHAR(40) NOT NULL,
    dados MEDIUMBLOB NOT NULL,
    atualizada_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_foto_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB;
