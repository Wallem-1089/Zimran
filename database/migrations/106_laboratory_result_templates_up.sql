-- Structured Laboratory result values selected from the billable test template.
-- Existing narrative result fields remain unchanged for backward compatibility.
ALTER TABLE laboratory_results
    ADD COLUMN structured_result LONGTEXT NULL AFTER findings;
