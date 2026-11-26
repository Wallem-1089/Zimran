-- Add staff salary data and a permission-controlled Manager payroll view.
ALTER TABLE staff_profiles
    ADD COLUMN salary DECIMAL(14,2) NULL AFTER salary_bank_account_no;

INSERT INTO permissions (
    permission_key, permission_name, module, description, is_active
)
SELECT
    'view_manager_payroll',
    'View Manager Payroll',
    'Management',
    'View and print the staff salary payroll register from the Manager department.',
    1
WHERE NOT EXISTS (
    SELECT 1 FROM permissions WHERE permission_key = 'view_manager_payroll'
);

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id
FROM roles r
INNER JOIN permissions p ON p.permission_key = 'view_manager_payroll'
WHERE r.role_name = 'Manager'
  AND NOT EXISTS (
      SELECT 1 FROM role_permissions rp
      WHERE rp.role_id = r.id AND rp.permission_id = p.id
  );
