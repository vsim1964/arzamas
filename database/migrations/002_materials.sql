CREATE TABLE IF NOT EXISTS cms_materials (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(255) NOT NULL,
    body MEDIUMTEXT NOT NULL,
    summary TEXT DEFAULT NULL,
    material_date DATE NOT NULL,
    status ENUM('draft','published') NOT NULL DEFAULT 'draft',
    image_name VARCHAR(80) DEFAULT NULL,
    author_id BIGINT UNSIGNED NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_materials_public (status, material_date, id),
    CONSTRAINT fk_materials_author FOREIGN KEY (author_id) REFERENCES cms_users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
