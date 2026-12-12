-- Express Consultation is an encounter-level priority charge.
ALTER TABLE visits
    ADD COLUMN encounter_priority ENUM('Express','Urgent','Routine') NOT NULL DEFAULT 'Routine'
    AFTER visit_type;

INSERT INTO billable_items (
    item_code, item_name, item_type, department_id, description,
    unit_price, unit, is_active, created_by, created_at
)
SELECT
    'GEN-CON-EXPRESS-CONSULT', 'Express Consultation', 'Service',
    (SELECT id FROM departments WHERE department_name = 'Doctor' AND is_active = 1 ORDER BY id LIMIT 1),
    'Priority consultation for an encounter.', 20000.00, 'Service', 1,
    (SELECT id FROM users ORDER BY id LIMIT 1), NOW()
WHERE NOT EXISTS (SELECT 1 FROM billable_items WHERE item_code = 'GEN-CON-EXPRESS-CONSULT');

UPDATE billable_items
SET item_name = 'Express Consultation', item_type = 'Service', unit_price = 20000.00,
    department_id = (SELECT id FROM departments WHERE department_name = 'Doctor' AND is_active = 1 ORDER BY id LIMIT 1),
    is_active = 1, updated_at = NOW()
WHERE item_code = 'GEN-CON-EXPRESS-CONSULT';
