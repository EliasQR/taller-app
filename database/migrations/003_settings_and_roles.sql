-- Configuración del taller (clave/valor) y rol de empleado.
CREATE TABLE IF NOT EXISTS settings (
    setting_key VARCHAR(100) NOT NULL PRIMARY KEY,
    setting_value TEXT NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO settings (setting_key, setting_value) VALUES
    ('workshop_name', 'Mi Taller'),
    ('workshop_tax_id', ''),
    ('workshop_address', ''),
    ('workshop_phone', ''),
    ('workshop_email', ''),
    ('default_vat_rate', '21.00'),
    ('default_hourly_rate', '40.00'),
    ('currency_symbol', '€'),
    ('quote_valid_days', '15'),
    ('invoice_footer', 'Gracias por su confianza.');

INSERT IGNORE INTO roles (code, name, description) VALUES
    ('staff', 'Empleado', 'Uso diario del taller, sin acceso a configuración ni usuarios');
