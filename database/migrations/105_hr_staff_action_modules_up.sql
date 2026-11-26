-- Promotion and transfer approval records for HR and Manager users.
CREATE TABLE IF NOT EXISTS hr_staff_actions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    action_type ENUM('Promotion','Transfer') NOT NULL,
    proposed_role VARCHAR(255) NULL,
    proposed_department VARCHAR(255) NULL,
    effective_date DATE NULL,
    reason TEXT NULL,
    status ENUM('Pending','Approved','Rejected') NOT NULL DEFAULT 'Pending',
    reviewed_by INT NULL,
    reviewed_at DATETIME NULL,
    recorded_by INT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_hr_staff_action_type (action_type),
    INDEX idx_hr_staff_action_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
