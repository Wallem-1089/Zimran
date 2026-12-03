DELETE rp FROM role_permissions rp
INNER JOIN roles r ON r.id = rp.role_id
INNER JOIN permissions p ON p.id = rp.permission_id
WHERE r.role_name IN ('Accounts', 'Accountant') AND p.permission_key = 'view_approved_budgets';

DELETE FROM permissions WHERE permission_key = 'view_approved_budgets';
