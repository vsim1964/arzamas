CREATE TABLE IF NOT EXISTS cms_material_type_history (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    material_id BIGINT UNSIGNED NOT NULL,
    source_type_id BIGINT UNSIGNED NOT NULL,
    source_type_name VARCHAR(64) NOT NULL,
    target_type_name VARCHAR(64) NOT NULL,
    source_type_label VARCHAR(160) NOT NULL,
    snapshot_json LONGTEXT NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_type_history_material (material_id,id),
    CONSTRAINT fk_type_history_material FOREIGN KEY (material_id) REFERENCES cms_materials(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
