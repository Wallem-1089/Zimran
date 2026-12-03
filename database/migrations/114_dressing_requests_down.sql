DROP TABLE IF EXISTS dressing_requests;
DELETE rp FROM role_permissions rp INNER JOIN permissions p ON p.id = rp.permission_id
WHERE p.permission_key IN ('view_dressing_requests', 'create_dressing_request', 'process_dressing_request');
DELETE FROM permissions WHERE permission_key IN ('view_dressing_requests', 'create_dressing_request', 'process_dressing_request');
