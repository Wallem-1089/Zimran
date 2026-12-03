-- Scope clinical catalogue items to the departments that use them.
-- Registration and emergency-registration charges remain Accounts workflow items
-- and must never appear in clinical request selectors.

UPDATE billable_items
SET department_id = (
        SELECT id FROM departments
        WHERE department_name = 'Nursing' AND is_active = 1
        LIMIT 1
    ),
    updated_at = NOW()
WHERE item_code IN (
    'GEN-SRV-BIO-DRESS',
    'GEN-SRV-CENTRAL-LINE',
    'GEN-CON-FEMALE-BED-PAN'
);

-- Support and rehabilitation/medical-aid items belong in Physiotherapy's
-- catalogue, not in every department's global selector.
UPDATE billable_items
SET department_id = (
        SELECT id FROM departments
        WHERE department_name IN ('Physiotherapy', 'Physio', 'Rehabilitation')
        ORDER BY CASE department_name
            WHEN 'Physiotherapy' THEN 0
            WHEN 'Physio' THEN 1
            ELSE 2
        END
        LIMIT 1
    ),
    updated_at = NOW()
WHERE item_code IN (
    'GEN-CON-ANKLE-SHOULDER-SUP',
    'GEN-CON-COMPRESSOR-SOCKS',
    'GEN-CON-KNEE-BRACE',
    'GEN-CON-LONG-KNEE-BRACE',
    'GEN-CON-NECK-COLLAR',
    'GEN-CON-FOLDABLE-COMMODE',
    'GEN-CON-NONFOLDABLE-COMMODE',
    'GEN-CON-ARM-STRING',
    'GEN-CON-SKIN-TRACTION',
    'GEN-CON-WRIST-SPLIT-SUPPORT',
    'GEN-CON-WHEEL-CHAIR',
    'GEN-CON-WALKER',
    'GEN-CON-CLUTCHES',
    'GEN-CON-PHILADEPHIA-COLLAR',
    'GEN-CON-LUMBAR-COSETTE',
    'GEN-CON-TOILET-SEATER',
    'GEN-CON-THORACOLUMBO-JACKET',
    'GEN-CON-FOODDROP-DEVICE',
    'GEN-CON-ELBOW-SUPPORT',
    'GEN-CON-TRIPOD',
    'GEN-CON-STICK',
    'GEN-CON-FINGER-SPUNT'
);

-- Plaster/cast charge is one service price regardless of the legacy label.
UPDATE billable_items
SET unit_price = 25000.00,
    updated_at = NOW()
WHERE item_code = 'GEN-CON-CAST-POP'
   OR UPPER(TRIM(item_name)) IN ('CAST (1 ROLL) / POP', 'CASTING', 'PLASTER', 'POP');

