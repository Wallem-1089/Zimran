-- Add restricted HR and Manager administration roles, departments, permissions,
-- and initial accounts without changing existing users or passwords.

INSERT INTO departments (
    department_name, department_code, description, department_type,
    queue_enabled, is_active, display_order
)
SELECT 'HR', 'HR', 'Human Resources and staff administration', 'Administrative',
       1, 1, 90
WHERE NOT EXISTS (
    SELECT 1 FROM departments WHERE department_name = 'HR'
);

INSERT INTO departments (
    department_name, department_code, description, department_type,
    queue_enabled, is_active, display_order
)
SELECT 'Manager', 'MANAGER', 'Management oversight and reporting', 'Administrative',
       1, 1, 91
WHERE NOT EXISTS (
    SELECT 1 FROM departments WHERE department_name = 'Manager'
);

INSERT INTO roles (role_name, description, is_active)
VALUES
    ('HR Officer', 'Human Resources staff records and workforce administration', 1),
    ('Manager', 'Management reporting and operational oversight', 1)
ON DUPLICATE KEY UPDATE
    description = VALUES(description),
    is_active = 1;

INSERT INTO permissions (
    permission_key, permission_name, module, description, is_active
)
VALUES
    ('view_staff_records', 'View Staff Records', 'Human Resources', 'View staff account and profile records without clinical patient data.', 1),
    ('edit_staff_records', 'Edit Staff Records', 'Human Resources', 'Update staff biodata, qualifications, and appointment information.', 1),
    ('view_staff_attendance', 'View Staff Attendance', 'Human Resources', 'View staff attendance, duty, lateness, and absenteeism records.', 1),
    ('approve_leave', 'Approve Leave', 'Human Resources', 'Approve or reject staff leave applications.', 1),
    ('approve_staff_promotion', 'Approve Staff Promotion', 'Human Resources', 'Approve staff promotion records.', 1),
    ('approve_staff_transfer', 'Approve Staff Transfer', 'Human Resources', 'Approve staff transfer records.', 1),
    ('manage_payroll_benefits', 'Manage Payroll and Benefits', 'Human Resources', 'Process staff salaries, allowances, overtime, and deductions.', 1),
    ('manage_recruitment', 'Manage Recruitment', 'Human Resources', 'Manage staff applications and recruitment records.', 1),
    ('manage_training', 'Manage Training', 'Human Resources', 'Schedule training and record attendance.', 1),
    ('manage_performance_appraisal', 'Manage Performance Appraisal', 'Human Resources', 'View and manage appraisal and promotion records.', 1),
    ('manage_discipline', 'Manage Discipline and Complaints', 'Human Resources', 'Record staff queries, warnings, and disciplinary actions.', 1),
    ('view_patient_statistics', 'View Patient Statistics', 'Reports', 'View aggregate patient and encounter statistics without clinical records.', 1),
    ('approve_budgets', 'Approve Budgets', 'Finance', 'Approve hospital budgets when a budget workflow is installed.', 1)
ON DUPLICATE KEY UPDATE
    permission_name = VALUES(permission_name),
    module = VALUES(module),
    description = VALUES(description),
    is_active = 1;

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id
FROM roles r
JOIN permissions p
WHERE r.role_name = 'HR Officer'
  AND p.permission_key IN (
      'view_staff_records', 'edit_staff_records', 'view_staff_attendance',
      'approve_leave', 'manage_payroll_benefits', 'manage_recruitment',
      'manage_training', 'manage_performance_appraisal', 'manage_discipline'
  )
  AND NOT EXISTS (
      SELECT 1 FROM role_permissions rp
      WHERE rp.role_id = r.id AND rp.permission_id = p.id
  );

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id
FROM roles r
JOIN permissions p
WHERE r.role_name = 'Manager'
  AND p.permission_key IN (
      'view_staff_records', 'view_reports', 'view_financial_reports',
      'view_inventory_reports', 'view_inventory', 'view_stock_ledger',
      'view_admissions', 'view_patient_statistics', 'approve_leave',
      'approve_staff_promotion', 'approve_staff_transfer', 'approve_budgets'
  )
  AND NOT EXISTS (
      SELECT 1 FROM role_permissions rp
      WHERE rp.role_id = r.id AND rp.permission_id = p.id
  );

INSERT INTO users (
    employee_id, first_name, last_name, gender, phone, email, username,
    password, department_id, role_id, status, must_change_password
)
SELECT
    'HR-0001', 'HR', 'Officer', 'Female', NULL, NULL, 'hr_admin',
    '$2y$10$bWH6QwHIHU48AEVylNQo9OiWiULBnfWu6WNiaQxhV2SLE.ivKojGG',
    d.id, r.id, 'Active', 1
FROM departments d
JOIN roles r ON r.role_name = 'HR Officer'
WHERE d.department_name = 'HR'
  AND NOT EXISTS (SELECT 1 FROM users WHERE username = 'hr_admin' OR employee_id = 'HR-0001');

INSERT INTO users (
    employee_id, first_name, last_name, gender, phone, email, username,
    password, department_id, role_id, status, must_change_password
)
SELECT
    'MGR-0001', 'Hospital', 'Manager', 'Male', NULL, NULL, 'manager_admin',
    '$2y$10$.WgumnmTflTbsGsulaCdEOr9tyJBkFRPvsdJ8PhOHORfAB6S4fcNO',
    d.id, r.id, 'Active', 1
FROM departments d
JOIN roles r ON r.role_name = 'Manager'
WHERE d.department_name = 'Manager'
  AND NOT EXISTS (SELECT 1 FROM users WHERE username = 'manager_admin' OR employee_id = 'MGR-0001');

INSERT INTO user_departments (user_id, department_id, is_primary, is_active, assigned_by)
SELECT u.id, d.id, 1, 1, NULL
FROM users u
JOIN departments d ON d.department_name = 'HR'
WHERE u.username = 'hr_admin'
  AND NOT EXISTS (
      SELECT 1 FROM user_departments ud
      WHERE ud.user_id = u.id AND ud.department_id = d.id
  );

INSERT INTO user_departments (user_id, department_id, is_primary, is_active, assigned_by)
SELECT u.id, d.id, 1, 1, NULL
FROM users u
JOIN departments d ON d.department_name = 'Manager'
WHERE u.username = 'manager_admin'
  AND NOT EXISTS (
      SELECT 1 FROM user_departments ud
      WHERE ud.user_id = u.id AND ud.department_id = d.id
  );
