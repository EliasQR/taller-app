-- Intentos de acceso guardados en la base de datos (antes estaban en la sesión y se
-- saltaban borrando las cookies). Sirve para el login y para limitar «¿Olvidaste tu contraseña?».
CREATE TABLE IF NOT EXISTS login_attempts (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    scope VARCHAR(20) NOT NULL,
    email_hash CHAR(64) NULL,
    ip VARCHAR(45) NOT NULL,
    attempted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_login_attempts_email (scope, email_hash, attempted_at),
    KEY idx_login_attempts_ip (scope, ip, attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
