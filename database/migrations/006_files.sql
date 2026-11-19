-- Fotos y documentos adjuntos a órdenes, piezas, vehículos y pedidos.
-- Los archivos se guardan fuera de la web (storage/uploads) y solo se sirven a usuarios con sesión.
CREATE TABLE IF NOT EXISTS files (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    entity_type VARCHAR(30) NOT NULL,
    entity_id BIGINT UNSIGNED NOT NULL,
    kind VARCHAR(10) NOT NULL,
    original_name VARCHAR(255) NOT NULL,
    mime_type VARCHAR(100) NOT NULL,
    size_bytes INT UNSIGNED NOT NULL,
    storage_key VARCHAR(255) NOT NULL,
    thumb_key VARCHAR(255) NULL,
    width SMALLINT UNSIGNED NULL,
    height SMALLINT UNSIGNED NULL,
    caption VARCHAR(255) NULL,
    uploaded_by_user_id BIGINT UNSIGNED NOT NULL,
    uploaded_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_files_storage_key (storage_key),
    KEY idx_files_entity (entity_type, entity_id, uploaded_at),
    CONSTRAINT fk_files_uploaded_by FOREIGN KEY (uploaded_by_user_id) REFERENCES users (id),
    CONSTRAINT chk_files_kind CHECK (kind IN ('photo', 'document'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
