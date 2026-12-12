-- Add selectable Nursing dressing services. Reuse the existing Bio Dressing row.
UPDATE billable_items
SET item_name = 'Bio Dressing', item_type = 'Service',
    department_id = (SELECT id FROM departments WHERE department_name = 'Nursing' AND is_active = 1 LIMIT 1),
    unit_price = 18000.00, is_active = 1, updated_at = NOW()
WHERE item_code = 'GEN-SRV-BIO-DRESS';

INSERT INTO billable_items
    (item_code, item_name, item_type, department_id, description, unit_price, unit, is_active, created_by, created_at)
SELECT seed.item_code, seed.item_name, 'Service',
       (SELECT id FROM departments WHERE department_name = 'Nursing' AND is_active = 1 LIMIT 1),
       'Nursing dressing service.', seed.unit_price, 'Service', 1,
       (SELECT id FROM users ORDER BY id LIMIT 1), NOW()
FROM (
    SELECT 'GEN-SRV-SMALL-WOUND' AS item_code, 'Small Wound' AS item_name, 4000.00 AS unit_price
    UNION ALL SELECT 'GEN-SRV-SMALL-WOUND-HONEY', 'Small Wound Honey', 5000.00
    UNION ALL SELECT 'GEN-SRV-BIG-WOUND', 'Big Wound', 6000.00
    UNION ALL SELECT 'GEN-SRV-BIG-WOUND-HONEY', 'Big Wound with Honey', 8000.00
) AS seed
WHERE NOT EXISTS (SELECT 1 FROM billable_items existing WHERE existing.item_code = seed.item_code);

UPDATE billable_items
SET department_id = (SELECT id FROM departments WHERE department_name = 'Nursing' AND is_active = 1 LIMIT 1),
    item_type = 'Service',
    unit_price = CASE item_code
        WHEN 'GEN-SRV-SMALL-WOUND' THEN 4000.00
        WHEN 'GEN-SRV-SMALL-WOUND-HONEY' THEN 5000.00
        WHEN 'GEN-SRV-BIG-WOUND' THEN 6000.00
        WHEN 'GEN-SRV-BIG-WOUND-HONEY' THEN 8000.00
        ELSE unit_price END,
    is_active = 1, updated_at = NOW()
WHERE item_code IN ('GEN-SRV-SMALL-WOUND', 'GEN-SRV-SMALL-WOUND-HONEY', 'GEN-SRV-BIG-WOUND', 'GEN-SRV-BIG-WOUND-HONEY');
