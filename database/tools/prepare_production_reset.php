<?php
declare(strict_types=1);

require_once __DIR__ . '/DatabaseSafety.php';
DatabaseSafety::requireCli();

if (($argv[1] ?? '') !== '--confirm-production-reset') {
    fwrite(STDERR, "This permanently removes operational and patient data.\n");
    fwrite(STDERR, "Run only after confirming a backup exists:\n");
    fwrite(STDERR, "  php database/tools/prepare_production_reset.php --confirm-production-reset\n");
    exit(2);
}

$config = require dirname(__DIR__, 2) . '/config/app.php';
$database = $config['database'];
$databaseName = (string)($database['name'] ?? '');
if ($databaseName !== 'hospital_management_system') {
    throw new RuntimeException('Refusing reset: unexpected database name ' . $databaseName);
}

$pdo = new PDO(
    'mysql:host=' . $database['host'] . ';dbname=' . $databaseName . ';charset=utf8mb4',
    $database['user'],
    $database['pass'],
    [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]
);

// These are operational/patient data tables. Definitions and account/security
// master data are deliberately excluded.
$deleteAll = [
    'active_sessions',
    'admission_movements',
    'admissions',
    'billing_discounts',
    'billing_requests',
    'clinical_note_versions',
    'clinical_notes',
    'consultations',
    'department_notifications',
    'diabetes_monitoring',
    'diagnostic_attachments',
    'dressing_records',
    'ecg_reports',
    'ecg_requests',
    'encounter_events',
    'external_sale_items',
    'external_sales',
    'family_card_members',
    'family_cards',
    'form_response_values',
    'form_responses',
    'invoices',
    'laboratory_results',
    'laboratory_requests',
    'medical_document_versions',
    'medical_documents',
    'medication_administration_records',
    'nursing_assessments',
    'patient_alert_history',
    'patient_alerts',
    'patient_allergy_history',
    'patient_allergies',
    'patient_charges',
    'patient_communications',
    'patient_demographic_history',
    'patient_duplicate_candidates',
    'patient_identifier_history',
    'patient_identifiers',
    'patient_medical_history_versions',
    'patient_medical_history',
    'patient_problem_history',
    'patient_problems',
    'patient_registration_billing_requests',
    'patient_stock_usage',
    'payments',
    'pharmacy_dispensing',
    'physiotherapy_patient_access',
    'physiotherapy_sessions',
    'physiotherapy_records',
    'pop_records',
    'pop_requests',
    'prescriptions',
    'radiology_reports',
    'radiology_requests',
    'record_access_logs',
    'record_amendments',
    'stock_request_items',
    'stock_requests',
    'stock_transactions',
    'department_stock_balances',
    'theatre_records',
    'user_notifications',
    'visit_queue',
    'visit_transfers',
    'visits',
    'vital_signs',
    'patients',
];

$existing = array_fill_keys(
    $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN),
    true
);
$targets = array_values(array_filter($deleteAll, static fn (string $table): bool => isset($existing[$table])));

$countsBefore = [];
foreach ($targets as $table) {
    $countsBefore[$table] = (int)$pdo->query('SELECT COUNT(*) FROM `' . $table . '`')->fetchColumn();
}
if (isset($existing['audit_logs'])) {
    $countsBefore['audit_logs_patient_or_visit'] = (int)$pdo->query(
        'SELECT COUNT(*) FROM `audit_logs` WHERE patient_id IS NOT NULL OR visit_id IS NOT NULL'
    )->fetchColumn();
}

$pdo->beginTransaction();
$foreignKeysDisabled = false;
try {
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
    $foreignKeysDisabled = true;

    foreach ($targets as $table) {
        $pdo->exec('DELETE FROM `' . $table . '`');
    }

    // Keep account/security audit history, but remove entries tied to the
    // patient/encounter data being retired.
    if (isset($existing['audit_logs'])) {
        $pdo->exec('DELETE FROM `audit_logs` WHERE patient_id IS NOT NULL OR visit_id IS NOT NULL');
    }

    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    throw $e;
} finally {
    if ($foreignKeysDisabled) {
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
    }
}

$remaining = [];
foreach ($targets as $table) {
    $count = (int)$pdo->query('SELECT COUNT(*) FROM `' . $table . '`')->fetchColumn();
    if ($count !== 0) {
        $remaining[$table] = $count;
    }
}
if (isset($existing['audit_logs'])) {
    $count = (int)$pdo->query(
        'SELECT COUNT(*) FROM `audit_logs` WHERE patient_id IS NOT NULL OR visit_id IS NOT NULL'
    )->fetchColumn();
    if ($count !== 0) {
        $remaining['audit_logs_patient_or_visit'] = $count;
    }
}

if ($remaining !== []) {
    throw new RuntimeException('Reset verification failed: ' . json_encode($remaining));
}

echo "Production reset completed for database {$databaseName}.\n";
echo "Deleted table rows:\n";
foreach ($countsBefore as $table => $count) {
    echo "  {$table}: {$count}\n";
}
echo "Preserved account, permission, catalogue, service, medication, inventory-master, and department-definition data.\n";
