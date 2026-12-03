-- CAST (1 ROLL) / POP is a Plaster item, not a global clinical item.
UPDATE billable_items
SET department_id = (
        SELECT id FROM departments
        WHERE department_name IN ('Plaster', 'POP') AND is_active = 1
        ORDER BY CASE department_name WHEN 'Plaster' THEN 0 ELSE 1 END
        LIMIT 1
    ),
    unit_price = 25000.00,
    updated_at = NOW()
WHERE item_code = 'GEN-CON-CAST-POP';
