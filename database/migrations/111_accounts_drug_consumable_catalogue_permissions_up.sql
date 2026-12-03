-- Accounts manages Drug and Consumable catalogue prices. The application
-- restricts non-administrators with these permissions to those two item types;
-- service pricing remains administrator-only.
INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id
FROM roles r
INNER JOIN permissions p
    ON p.permission_key IN ('create_billable_items', 'edit_billable_items')
LEFT JOIN role_permissions rp
    ON rp.role_id = r.id
   AND rp.permission_id = p.id
WHERE r.role_name IN ('Accounts', 'Accountant')
  AND rp.id IS NULL;
