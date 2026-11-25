USE integrador;

-- Pedidos de ajuda do aluno ao professor (uma linha por professor avisado) e a resposta do professor
CREATE TABLE IF NOT EXISTS ajuda_professor (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    aluno_id INT UNSIGNED NOT NULL,
    professor_id INT UNSIGNED NOT NULL,
    turma VARCHAR(20) NOT NULL DEFAULT '',
    mensagem VARCHAR(300) NOT NULL,
    resposta VARCHAR(400) NULL,
    criada_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    respondida_em DATETIME NULL,
    INDEX idx_ajuda_professor (professor_id, respondida_em, criada_em),
    INDEX idx_ajuda_aluno (aluno_id, criada_em),
    CONSTRAINT fk_ajuda_aluno FOREIGN KEY (aluno_id) REFERENCES usuarios(id) ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_ajuda_professor FOREIGN KEY (professor_id) REFERENCES usuarios(id) ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB;
