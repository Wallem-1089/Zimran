-- Record registration payments with the same payment details required by
-- encounter billing: method, exact five-digit reference, and amount paid.
ALTER TABLE patient_registration_billing_requests
    ADD COLUMN IF NOT EXISTS payment_method ENUM('Card','Transfer') NULL AFTER amount,
    ADD COLUMN IF NOT EXISTS payment_reference CHAR(5) NULL AFTER payment_method,
    ADD COLUMN IF NOT EXISTS paid_amount DECIMAL(12,2) NULL AFTER payment_reference,
    ADD INDEX IF NOT EXISTS idx_prbr_payment_reference (payment_reference);
