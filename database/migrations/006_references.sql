CREATE TABLE IF NOT EXISTS cms_reference_fields (
 field_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
 target_type_id BIGINT UNSIGNED NOT NULL,
 multiple_flag TINYINT(1) NOT NULL DEFAULT 0,
 CONSTRAINT fk_refdef_field FOREIGN KEY(field_id) REFERENCES cms_content_fields(id) ON DELETE CASCADE,
 CONSTRAINT fk_refdef_type FOREIGN KEY(target_type_id) REFERENCES cms_content_types(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS cms_material_references (
 source_id BIGINT UNSIGNED NOT NULL,
 field_id BIGINT UNSIGNED NOT NULL,
 target_id BIGINT UNSIGNED NOT NULL,
 position INT UNSIGNED NOT NULL DEFAULT 0,
 PRIMARY KEY(source_id,field_id,target_id),
 INDEX idx_ref_target(target_id,field_id,source_id),
 CONSTRAINT fk_ref_source FOREIGN KEY(source_id) REFERENCES cms_materials(id) ON DELETE CASCADE,
 CONSTRAINT fk_ref_target FOREIGN KEY(target_id) REFERENCES cms_materials(id),
 CONSTRAINT fk_ref_definition FOREIGN KEY(field_id) REFERENCES cms_reference_fields(field_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
