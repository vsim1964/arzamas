ALTER TABLE cms_materials MODIFY COLUMN status ENUM('draft','published','review') NOT NULL DEFAULT 'draft';
