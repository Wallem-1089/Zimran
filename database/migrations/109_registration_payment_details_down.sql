ALTER TABLE patient_registration_billing_requests
    DROP INDEX IF EXISTS idx_prbr_payment_reference,
    DROP COLUMN IF EXISTS paid_amount,
    DROP COLUMN IF EXISTS payment_reference,
    DROP COLUMN IF EXISTS payment_method;
