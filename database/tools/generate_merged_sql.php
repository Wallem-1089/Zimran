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

// Audit history is operational data, not required to bootstrap a clean
// production database. Some older exports also contain legacy audit rows with
// duplicate/zero primary keys, which fail when the dump later adds indexes.
// Remove audit data while preserving the audit_logs table definition.
$sourceSql = preg_replace(
    '~^\s*INSERT\s+INTO\s+(?:`audit_logs`|audit_logs)\s+.*?;\s*~ims',
    "\n-- Audit log data omitted from clean import.\n",
    $sourceSql
);
if ($sourceSql === null) {
    throw new RuntimeException('Unable to sanitize audit log data from source dump.');
}

$migrationDirectory = dirname(__DIR__) . '/migrations';
$migrationNames = array_values(array_filter(
    array_map('basename', glob($migrationDirectory . '/*_up.sql') ?: []),
    static fn (string $name): bool => (int)$name < 1000
        && (int)$name >= 101
));
sort($migrationNames, SORT_NATURAL);

$outputDirectory = dirname($output);
if (!is_dir($outputDirectory) && !mkdir($outputDirectory, 0775, true) && !is_dir($outputDirectory)) {
    throw new RuntimeException('Unable to create output directory: ' . $outputDirectory);
}

$header = <<<'SQL'
/*
 * Generated merged import for Zimran E-HMIS.
 *
 * Source: hospital SQL dump supplied by the user.
 * Project additions: all project migrations numbered 101 and later. The source
 * dump is expected to contain the project schema ledger through migration 100.
 * Audit-log data is intentionally omitted from this clean import.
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
