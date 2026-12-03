-- Allow Accounts to view HR-approved budgets without granting budget approval.
INSERT INTO permissions (permission_key, permission_name, module, description, is_active)
SELECT 'view_approved_budgets', 'View Approved Budgets', 'Finance', 'View budgets approved by Human Resources.', 1
WHERE NOT EXISTS (SELECT 1 FROM permissions WHERE permission_key = 'view_approved_budgets');

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id
FROM roles r
INNER JOIN permissions p ON p.permission_key = 'view_approved_budgets'
LEFT JOIN role_permissions rp ON rp.role_id = r.id AND rp.permission_id = p.id
WHERE r.role_name IN ('Accounts', 'Accountant') AND rp.id IS NULL;
