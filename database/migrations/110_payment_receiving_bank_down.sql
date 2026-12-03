ALTER TABLE payments
    DROP INDEX IF EXISTS idx_payments_receiving_bank,
    DROP COLUMN IF EXISTS receiving_bank;
