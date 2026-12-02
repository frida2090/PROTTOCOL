CREATE TABLE notificaciones (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    usuario_id INT UNSIGNED NOT NULL,
    titulo VARCHAR(150) NOT NULL,
    mensaje TEXT NOT NULL,
    tipo ENUM('info', 'accion_requerida', 'aprobado', 'rechazado') NOT NULL DEFAULT 'info',
    url_destino VARCHAR(255) NULL,
    leida TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_notificaciones_usuario_leida_fecha (usuario_id, leida, created_at),
    CONSTRAINT fk_notificaciones_usuario
        FOREIGN KEY (usuario_id) REFERENCES Usuarios(UserId)
        ON UPDATE CASCADE
        ON DELETE CASCADE
) ENGINE=InnoDB;
