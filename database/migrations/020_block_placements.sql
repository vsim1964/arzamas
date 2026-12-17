CREATE TABLE IF NOT EXISTS cms_block_placements (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 block_id BIGINT UNSIGNED NOT NULL,
 region VARCHAR(24) NOT NULL,
 weight INT NOT NULL DEFAULT 10,
 enabled TINYINT(1) NOT NULL DEFAULT 1,
 show_title TINYINT(1) NOT NULL DEFAULT 1,
 page_scope VARCHAR(24) NOT NULL DEFAULT 'all',
 page_key VARCHAR(64) NOT NULL DEFAULT '',
 material_type_id BIGINT UNSIGNED DEFAULT NULL,
 INDEX idx_placement_region (enabled,region,weight,id),
 INDEX idx_placement_block (block_id),
 CONSTRAINT fk_placement_block FOREIGN KEY(block_id) REFERENCES cms_blocks(id) ON DELETE CASCADE,
 CONSTRAINT fk_placement_type FOREIGN KEY(material_type_id) REFERENCES cms_content_types(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
