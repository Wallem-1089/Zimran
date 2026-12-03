UPDATE billable_items
SET department_id = NULL,
    updated_at = NOW()
WHERE item_code = 'GEN-CON-CAST-POP';
