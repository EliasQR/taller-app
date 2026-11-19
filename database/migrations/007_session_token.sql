-- Control de sesiones: cada usuario tiene un «testigo» de sesión.
-- Si cambia (nuevo inicio de sesión con «una sola sesión», cambio de contraseña o «cerrar en todos
-- los dispositivos»), las sesiones con el testigo antiguo se cierran en su siguiente clic.
ALTER TABLE users ADD COLUMN session_token CHAR(64) NULL AFTER password_hash;

INSERT IGNORE INTO settings (setting_key, setting_value) VALUES ('allow_multiple_sessions', '0');
