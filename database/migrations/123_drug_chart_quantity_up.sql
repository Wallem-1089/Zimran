-- Track the numeric quantity administered in each Nursing drug-chart entry.
-- Existing entries represent one administration unless otherwise recorded.
ALTER TABLE medication_administration_records
    ADD COLUMN quantity_given DECIMAL(12,2) NOT NULL DEFAULT 1.00 AFTER dose_given;
