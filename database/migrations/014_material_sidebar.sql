CREATE TABLE IF NOT EXISTS cms_material_sidebar (
 material_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
 image_name VARCHAR(80) NOT NULL,
 CONSTRAINT fk_sidebar_material FOREIGN KEY(material_id) REFERENCES cms_materials(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
