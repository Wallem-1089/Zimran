CREATE TABLE IF NOT EXISTS dressing_requests (
    id INT AUTO_INCREMENT PRIMARY KEY,
    visit_id INT NOT NULL,
    patient_id INT NOT NULL,
    requested_by INT NOT NULL,
    department_id INT NULL,
    billable_item_id INT NOT NULL,
    wound_site VARCHAR(255) NULL,
    request_notes TEXT NULL,
    priority ENUM('Routine','Urgent') NOT NULL DEFAULT 'Routine',
    status ENUM('Pending','In Progress','Completed','Cancelled') NOT NULL DEFAULT 'Pending',
    completed_record_id INT NULL,
    processed_by INT NULL,
    completed_by INT NULL,
    completed_at DATETIME NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NULL,
    INDEX idx_dressing_requests_visit (visit_id),
    INDEX idx_dressing_requests_patient (patient_id),
    INDEX idx_dressing_requests_status (status),
    CONSTRAINT fk_dressing_requests_visit FOREIGN KEY (visit_id) REFERENCES visits(id) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_dressing_requests_patient FOREIGN KEY (patient_id) REFERENCES patients(id) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_dressing_requests_requested_by FOREIGN KEY (requested_by) REFERENCES users(id) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_dressing_requests_department FOREIGN KEY (department_id) REFERENCES departments(id) ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT fk_dressing_requests_billable_item FOREIGN KEY (billable_item_id) REFERENCES billable_items(id) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_dressing_requests_processed_by FOREIGN KEY (processed_by) REFERENCES users(id) ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT fk_dressing_requests_completed_by FOREIGN KEY (completed_by) REFERENCES users(id) ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO permissions (permission_key, permission_name, module, description, is_active)
SELECT 'view_dressing_requests', 'View Dressing Requests', 'Nursing', 'View doctor requests for nursing dressing care.', 1
WHERE NOT EXISTS (SELECT 1 FROM permissions WHERE permission_key = 'view_dressing_requests');
INSERT INTO permissions (permission_key, permission_name, module, description, is_active)
SELECT 'create_dressing_request', 'Create Dressing Request', 'Nursing', 'Request dressing care from Nursing.', 1
WHERE NOT EXISTS (SELECT 1 FROM permissions WHERE permission_key = 'create_dressing_request');
INSERT INTO permissions (permission_key, permission_name, module, description, is_active)
SELECT 'process_dressing_request', 'Process Dressing Request', 'Nursing', 'Process and complete dressing requests.', 1
WHERE NOT EXISTS (SELECT 1 FROM permissions WHERE permission_key = 'process_dressing_request');

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r INNER JOIN permissions p
    ON p.permission_key = 'create_dressing_request'
LEFT JOIN role_permissions rp ON rp.role_id = r.id AND rp.permission_id = p.id
WHERE r.role_name IN ('Doctor', 'Emergency Doctor') AND rp.id IS NULL;

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r INNER JOIN permissions p
    ON p.permission_key IN ('view_dressing_requests', 'process_dressing_request')
LEFT JOIN role_permissions rp ON rp.role_id = r.id AND rp.permission_id = p.id
WHERE r.role_name IN ('Nurse', 'Emergency Nurse', 'Triage Nurse') AND rp.id IS NULL;
