<?php
declare(strict_types=1);

/**
 * Generate a standalone SQL import by combining the hospital's SQL dump with
 * project migrations that are not present in that dump.
 *
 * This script is read-only against databases. It reads the supplied dump and
 * migration files and writes only the requested output SQL file.
 */

$source = $argv[1] ?? null;
$output = $argv[2] ?? (__DIR__ . '/../exports/hospital_management_system_merged.sql');

if ($source === null || !is_file($source) || !is_readable($source)) {
    fwrite(STDERR, "Usage: php database/tools/generate_merged_sql.php <source-dump.sql> [output.sql]\n");
    exit(2);
}

$sourceSql = file_get_contents($source);
if ($sourceSql === false) {
    throw new RuntimeException('Unable to read source SQL dump.');
}

$migrationDirectory = dirname(__DIR__) . '/migrations';
$migrationNames = [
    '101_user_account_edit_and_password_permissions_up.sql',
    '102_hr_manager_departments_and_accounts_up.sql',
    '103_manager_full_report_permissions_up.sql',
    '104_hr_operations_modules_up.sql',
    '105_hr_staff_action_modules_up.sql',
    '106_laboratory_result_templates_up.sql',
    '107_hr_leave_recorded_by_up.sql',
    '108_staff_salary_manager_payroll_up.sql',
];

$outputDirectory = dirname($output);
if (!is_dir($outputDirectory) && !mkdir($outputDirectory, 0775, true) && !is_dir($outputDirectory)) {
    throw new RuntimeException('Unable to create output directory: ' . $outputDirectory);
}

$header = <<<'SQL'
/*
 * Generated merged import for Zimran E-HMIS.
 *
 * Source: hospital SQL dump supplied by the user.
 * Project additions: migrations 101 through 108 only. The source dump already
 * contains the project schema ledger through migration 100.
 *
 * This file was generated without connecting to, modifying, or importing into
 * any database. Review it and import it into a separate target database.
 */
CREATE DATABASE IF NOT EXISTS `hospital_management_system`
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `hospital_management_system`;

SQL;

$merged = $header . $sourceSql;
$merged .= "\n\n/* Project migrations missing from the supplied hospital dump. */\n";
$merged .= "START TRANSACTION;\n";

$ledger = [];
foreach ($migrationNames as $migrationName) {
    $path = $migrationDirectory . '/' . $migrationName;
    if (!is_file($path) || !is_readable($path)) {
        throw new RuntimeException('Missing migration: ' . $path);
    }

    $sql = file_get_contents($path);
    if ($sql === false) {
        throw new RuntimeException('Unable to read migration: ' . $path);
    }

    $merged .= "\n-- BEGIN {$migrationName}\n";
    $merged .= rtrim($sql) . "\n";
    $merged .= "-- END {$migrationName}\n";

    $ledger[] = [
        'name' => $migrationName,
        'checksum' => hash_file('sha256', $path),
    ];
}

$merged .= "\n/* Record the appended migrations so the project migration checker sees them. */\n";
foreach ($ledger as $entry) {
    $name = str_replace("'", "''", $entry['name']);
    $checksum = $entry['checksum'];
    $merged .= "INSERT INTO schema_migrations (migration_name, checksum, batch, execution_time_ms)\n";
    $merged .= "SELECT '{$name}', '{$checksum}', 108, 0\n";
    $merged .= "WHERE NOT EXISTS (SELECT 1 FROM schema_migrations WHERE migration_name = '{$name}');\n\n";
}

$merged .= "COMMIT;\n";
$merged .= "\n/* End of generated merged import. */\n";

if (file_put_contents($output, $merged, LOCK_EX) === false) {
    throw new RuntimeException('Unable to write output SQL file: ' . $output);
}

fwrite(STDOUT, "Generated {$output} (" . filesize($output) . " bytes).\n");
