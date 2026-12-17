CREATE TABLE IF NOT EXISTS cms_material_keys (
 material_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
 machine_name VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
 CONSTRAINT fk_material_key FOREIGN KEY(material_id) REFERENCES cms_materials(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
