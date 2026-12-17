CREATE TABLE IF NOT EXISTS cms_material_views (
 material_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
 view_count BIGINT UNSIGNED NOT NULL DEFAULT 0,
 CONSTRAINT fk_material_views_material FOREIGN KEY(material_id) REFERENCES cms_materials(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
