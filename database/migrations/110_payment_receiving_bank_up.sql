-- Store the bank that received an encounter payment.
ALTER TABLE payments
    ADD COLUMN IF NOT EXISTS receiving_bank ENUM('Moniepoint','Zenith','FirstBank','Keystone','UBA') NULL AFTER payment_method,
    ADD INDEX IF NOT EXISTS idx_payments_receiving_bank (receiving_bank);
