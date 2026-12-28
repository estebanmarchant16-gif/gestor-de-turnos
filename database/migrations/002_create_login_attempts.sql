-- Intentos de inicio de sesión recientes, para frenar a quien prueba contraseñas.
CREATE TABLE login_attempts (
    id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
    email        VARCHAR(190) NOT NULL,
    ip           VARCHAR(45) NOT NULL,
    attempted_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    KEY idx_login_attempts_ip (ip, attempted_at),
    KEY idx_login_attempts_date (attempted_at)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4;
