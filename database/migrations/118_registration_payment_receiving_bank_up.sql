-- Record the bank receiving Card and Transfer payments for registration-related billing.
ALTER TABLE patient_registration_billing_requests
    ADD COLUMN IF NOT EXISTS receiving_bank VARCHAR(40) NULL AFTER payment_method,
    ADD INDEX IF NOT EXISTS idx_prbr_receiving_bank (receiving_bank);
