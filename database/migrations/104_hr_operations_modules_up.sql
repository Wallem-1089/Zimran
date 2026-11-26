-- Operational records for the HR and Manager permissions introduced in 102/103.
-- All tables are additive and intentionally do not alter existing staff or user data.

CREATE TABLE IF NOT EXISTS hr_attendance_records (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NULL,
    attendance_date DATE NOT NULL,
    status ENUM('Present','Absent','Late','On Leave') NOT NULL DEFAULT 'Present',
    check_in TIME NULL,
    check_out TIME NULL,
    remarks VARCHAR(500) NULL,
    recorded_by INT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_hr_attendance_date (attendance_date),
    INDEX idx_hr_attendance_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS hr_leave_requests (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    leave_type VARCHAR(100) NOT NULL,
    start_date DATE NOT NULL,
    end_date DATE NOT NULL,
    reason TEXT NULL,
    status ENUM('Pending','Approved','Rejected','Cancelled') NOT NULL DEFAULT 'Pending',
    reviewed_by INT NULL,
    reviewed_at DATETIME NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_hr_leave_status (status),
    INDEX idx_hr_leave_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS hr_payroll_records (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    payroll_month DATE NOT NULL,
    basic_salary DECIMAL(14,2) NOT NULL DEFAULT 0,
    allowances DECIMAL(14,2) NOT NULL DEFAULT 0,
    overtime DECIMAL(14,2) NOT NULL DEFAULT 0,
    deductions DECIMAL(14,2) NOT NULL DEFAULT 0,
    net_pay DECIMAL(14,2) NOT NULL DEFAULT 0,
    status ENUM('Draft','Approved','Paid') NOT NULL DEFAULT 'Draft',
    notes VARCHAR(500) NULL,
    processed_by INT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_hr_payroll_month (payroll_month),
    INDEX idx_hr_payroll_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS hr_recruitment_applications (
    id INT AUTO_INCREMENT PRIMARY KEY,
    applicant_name VARCHAR(255) NOT NULL,
    phone VARCHAR(50) NULL,
    email VARCHAR(255) NULL,
    position_applied VARCHAR(255) NOT NULL,
    application_date DATE NOT NULL,
    status ENUM('Received','Shortlisted','Interviewed','Selected','Rejected') NOT NULL DEFAULT 'Received',
    notes TEXT NULL,
    recorded_by INT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_hr_recruitment_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS hr_training_events (
    id INT AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(255) NOT NULL,
    training_date DATE NOT NULL,
    facilitator VARCHAR(255) NULL,
    location VARCHAR(255) NULL,
    attendees TEXT NULL,
    remarks TEXT NULL,
    recorded_by INT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_hr_training_date (training_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS hr_appraisals (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    appraisal_period VARCHAR(100) NOT NULL,
    score DECIMAL(5,2) NULL,
    recommendation VARCHAR(255) NULL,
    comments TEXT NULL,
    status ENUM('Draft','Submitted','Approved') NOT NULL DEFAULT 'Draft',
    recorded_by INT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_hr_appraisal_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS hr_discipline_cases (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    case_type VARCHAR(100) NOT NULL,
    incident_date DATE NOT NULL,
    description TEXT NOT NULL,
    action_taken VARCHAR(255) NULL,
    status ENUM('Open','Under Review','Resolved','Closed') NOT NULL DEFAULT 'Open',
    recorded_by INT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_hr_discipline_user (user_id),
    INDEX idx_hr_discipline_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS hr_budget_requests (
    id INT AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(255) NOT NULL,
    budget_period VARCHAR(100) NOT NULL,
    amount DECIMAL(14,2) NOT NULL DEFAULT 0,
    justification TEXT NULL,
    status ENUM('Pending','Approved','Rejected') NOT NULL DEFAULT 'Pending',
    reviewed_by INT NULL,
    reviewed_at DATETIME NULL,
    recorded_by INT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_hr_budget_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
