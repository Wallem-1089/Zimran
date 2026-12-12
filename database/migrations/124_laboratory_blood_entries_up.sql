CREATE TABLE IF NOT EXISTS laboratory_blood_entries (
    id INT NOT NULL AUTO_INCREMENT,
    pack_number VARCHAR(100) NOT NULL,
    blood_group VARCHAR(20) NOT NULL,
    donor_source VARCHAR(255) NOT NULL,
    collection_date DATE NOT NULL,
    expiry_date DATE NOT NULL,
    quantity DECIMAL(12,2) NOT NULL DEFAULT 1.00,
    hiv_result VARCHAR(50) NOT NULL DEFAULT 'Not Done',
    hepatitis_b_result VARCHAR(50) NOT NULL DEFAULT 'Not Done',
    hepatitis_c_result VARCHAR(50) NOT NULL DEFAULT 'Not Done',
    syphilis_result VARCHAR(50) NOT NULL DEFAULT 'Not Done',
    malaria_result VARCHAR(50) NOT NULL DEFAULT 'Not Done',
    crossmatch_result VARCHAR(50) NOT NULL DEFAULT 'Not Done',
    notes TEXT NULL,
    recorded_by INT NOT NULL,
    updated_by INT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_laboratory_blood_pack_number (pack_number),
    KEY idx_laboratory_blood_group (blood_group),
    KEY idx_laboratory_blood_expiry (expiry_date),
    KEY idx_laboratory_blood_created (created_at),
    CONSTRAINT fk_laboratory_blood_recorded_by FOREIGN KEY (recorded_by) REFERENCES users(id) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_laboratory_blood_updated_by FOREIGN KEY (updated_by) REFERENCES users(id) ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO permissions (permission_key, permission_name, module, description) VALUES
('view_blood_entries', 'View Blood Entries', 'Laboratory', 'View the laboratory blood pack register.'),
('create_blood_entries', 'Create Blood Entries', 'Laboratory', 'Record blood packs and screening results.'),
('edit_blood_entries', 'Edit Blood Entries', 'Laboratory', 'Edit laboratory blood pack entries.');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id
FROM roles r CROSS JOIN permissions p
WHERE r.role_name = 'Laboratory Scientist'
  AND p.permission_key IN ('view_blood_entries', 'create_blood_entries', 'edit_blood_entries');
