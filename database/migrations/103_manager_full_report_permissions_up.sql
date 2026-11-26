-- Complete Manager report visibility without granting system settings or clinical editing.

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id
FROM roles r
JOIN permissions p
WHERE r.role_name = 'Manager'
  AND p.permission_key IN ('view_clinical_reports', 'view_emergency_reports')
  AND NOT EXISTS (
      SELECT 1 FROM role_permissions rp
      WHERE rp.role_id = r.id AND rp.permission_id = p.id
  );
