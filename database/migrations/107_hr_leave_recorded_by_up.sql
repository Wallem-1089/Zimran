-- Allow HR leave records to retain the staff account that created the record.
ALTER TABLE hr_leave_requests
    ADD COLUMN recorded_by INT NULL AFTER reviewed_at;
