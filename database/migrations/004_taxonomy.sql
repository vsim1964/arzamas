CREATE TABLE IF NOT EXISTS cms_vocabularies (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 machine_name VARCHAR(64) NOT NULL UNIQUE,
 label VARCHAR(160) NOT NULL,
 description TEXT NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS cms_terms (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 vocabulary_id BIGINT UNSIGNED NOT NULL,
 parent_id BIGINT UNSIGNED DEFAULT NULL,
 label VARCHAR(160) NOT NULL,
 description TEXT NOT NULL,
 weight INT NOT NULL DEFAULT 0,
 UNIQUE KEY uq_term_vocab (vocabulary_id,id),
 INDEX idx_term_parent (vocabulary_id,parent_id,weight,id),
 CONSTRAINT fk_term_vocab FOREIGN KEY (vocabulary_id) REFERENCES cms_vocabularies(id),
 CONSTRAINT fk_term_parent FOREIGN KEY (vocabulary_id,parent_id) REFERENCES cms_terms(vocabulary_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS cms_type_vocabularies (
 type_id BIGINT UNSIGNED NOT NULL,
 vocabulary_id BIGINT UNSIGNED NOT NULL,
 PRIMARY KEY(type_id,vocabulary_id),
 CONSTRAINT fk_tv_type FOREIGN KEY(type_id) REFERENCES cms_content_types(id) ON DELETE CASCADE,
 CONSTRAINT fk_tv_vocab FOREIGN KEY(vocabulary_id) REFERENCES cms_vocabularies(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS cms_material_terms (
 material_id BIGINT UNSIGNED NOT NULL,
 term_id BIGINT UNSIGNED NOT NULL,
 PRIMARY KEY(material_id,term_id),
 INDEX idx_mt_term(term_id,material_id),
 CONSTRAINT fk_mt_material FOREIGN KEY(material_id) REFERENCES cms_materials(id) ON DELETE CASCADE,
 CONSTRAINT fk_mt_term FOREIGN KEY(term_id) REFERENCES cms_terms(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
