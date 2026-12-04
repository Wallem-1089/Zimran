-- Make Medical Aid physical consumables available in Store inventory.
-- Service-only Medical Aid catalogue items are intentionally excluded.

UPDATE inventory_items ii
INNER JOIN billable_items bi
    ON UPPER(TRIM(ii.item_name)) = UPPER(TRIM(bi.item_name))
   AND bi.description = 'Medical Aid catalogue item.'
   AND bi.item_type = 'Consumable'
SET ii.billable_item_id = bi.id,
    ii.category = 'Consumable',
    ii.updated_at = NOW()
WHERE ii.billable_item_id IS NULL;

INSERT INTO inventory_items (
    item_code,
    item_name,
    category,
    unit,
    description,
    billable_item_id,
    is_active,
    created_by,
    created_at,
    updated_at
)
SELECT CONCAT('MA-', LPAD(bi.id, 6, '0')),
       bi.item_name,
       'Consumable',
       COALESCE(NULLIF(bi.unit, ''), 'Unit'),
       'Medical Aid consumable inventory item.',
       bi.id,
       1,
       u.id,
       NOW(),
       NOW()
FROM billable_items bi
INNER JOIN users u
    ON u.id = (SELECT id FROM users ORDER BY id LIMIT 1)
WHERE bi.description = 'Medical Aid catalogue item.'
  AND bi.item_type = 'Consumable'
  AND NOT EXISTS (
      SELECT 1
      FROM inventory_items existing
      WHERE existing.billable_item_id = bi.id
         OR UPPER(TRIM(existing.item_name)) = UPPER(TRIM(bi.item_name))
  );
