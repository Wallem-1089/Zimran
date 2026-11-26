DELETE rp
FROM role_permissions rp
INNER JOIN roles r ON r.id = rp.role_id AND r.role_name = 'Manager'
INNER JOIN permissions p ON p.id = rp.permission_id AND p.permission_key = 'view_manager_payroll';

DELETE FROM permissions WHERE permission_key = 'view_manager_payroll';

ALTER TABLE staff_profiles
    DROP COLUMN salary;
