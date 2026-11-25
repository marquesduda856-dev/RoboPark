USE integrador;

-- Limite de 3 tentativas de login por e-mail (a conta só é liberada por um técnico)
CREATE TABLE IF NOT EXISTS login_tentativas (
    email VARCHAR(120) NOT NULL PRIMARY KEY,
    falhas TINYINT UNSIGNED NOT NULL DEFAULT 0,
    ultima_falha_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    bloqueada_em DATETIME NULL,
    INDEX idx_login_bloqueadas (bloqueada_em)
) ENGINE=InnoDB;

-- Pedidos de ajuda para entrar (esqueci e-mail / senha / token), atendidos em Gerenciar perfis
CREATE TABLE IF NOT EXISTS solicitacoes_acesso (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tipo ENUM('E-mail', 'Senha', 'Token', 'Termos', 'Site') NOT NULL,
    email VARCHAR(120) NULL,
    nome VARCHAR(100) NULL,
    contato VARCHAR(120) NOT NULL,
    detalhes VARCHAR(300) NULL,
    usuario_id INT UNSIGNED NULL,
    status ENUM('Aberta', 'Atendida') NOT NULL DEFAULT 'Aberta',
    atendido_por INT UNSIGNED NULL,
    criada_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atendida_em DATETIME NULL,
    INDEX idx_solicitacao_status (status, criada_em),
    CONSTRAINT fk_solicitacao_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT fk_solicitacao_tecnico FOREIGN KEY (atendido_por) REFERENCES usuarios(id) ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB;
