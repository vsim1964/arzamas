CREATE TABLE IF NOT EXISTS cms_rich_materials (
    material_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
    html MEDIUMTEXT NOT NULL,
    CONSTRAINT fk_rich_material FOREIGN KEY (material_id) REFERENCES cms_materials(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
