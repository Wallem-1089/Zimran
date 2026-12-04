ALTER TABLE patient_registration_billing_requests
    DROP INDEX IF EXISTS idx_prbr_receiving_bank,
    DROP COLUMN IF EXISTS receiving_bank;
