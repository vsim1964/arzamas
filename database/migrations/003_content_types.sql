CREATE TABLE IF NOT EXISTS cms_content_types (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 machine_name VARCHAR(64) NOT NULL UNIQUE,
 label VARCHAR(160) NOT NULL,
 description TEXT NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS cms_content_fields (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 type_id BIGINT UNSIGNED NOT NULL,
 machine_name VARCHAR(64) NOT NULL,
 label VARCHAR(160) NOT NULL,
 field_type VARCHAR(24) NOT NULL,
 required_flag TINYINT(1) NOT NULL DEFAULT 0,
 public_flag TINYINT(1) NOT NULL DEFAULT 1,
 weight INT NOT NULL DEFAULT 0,
 options_json TEXT NOT NULL,
 help_text TEXT NOT NULL,
 UNIQUE KEY uq_type_field (type_id,machine_name),
 CONSTRAINT fk_field_type FOREIGN KEY (type_id) REFERENCES cms_content_types(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS cms_material_type_map (
 material_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
 type_id BIGINT UNSIGNED NOT NULL,
 INDEX idx_map_type (type_id),
 CONSTRAINT fk_map_material FOREIGN KEY (material_id) REFERENCES cms_materials(id) ON DELETE CASCADE,
 CONSTRAINT fk_map_type FOREIGN KEY (type_id) REFERENCES cms_content_types(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS cms_field_values (
 material_id BIGINT UNSIGNED NOT NULL,
 field_id BIGINT UNSIGNED NOT NULL,
 field_value MEDIUMTEXT NOT NULL,
 PRIMARY KEY (material_id,field_id),
 INDEX idx_value_field (field_id),
 CONSTRAINT fk_value_material FOREIGN KEY (material_id) REFERENCES cms_materials(id) ON DELETE CASCADE,
 CONSTRAINT fk_value_field FOREIGN KEY (field_id) REFERENCES cms_content_fields(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
