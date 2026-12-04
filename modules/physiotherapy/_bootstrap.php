<?php

declare(strict_types=1);

require_once __DIR__ . '/../../config/auth.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/helpers.php';
require_once __DIR__ . '/../../services/AuditService.php';
require_once __DIR__ . '/../../services/ConfigurableFormService.php';
require_once __DIR__ . '/../../services/PhysiotherapyService.php';
require_once __DIR__ . '/../../services/PatientService.php';
require_once __DIR__ . '/../../services/PermissionService.php';
require_once __DIR__ . '/../../services/VisitService.php';

function physiotherapyTableExists(PDO $pdo, string $table): bool
{
    try {
        $stmt = $pdo->prepare(
            'SELECT COUNT(*) FROM information_schema.tables
             WHERE table_schema = DATABASE() AND table_name = :table'
        );
        $stmt->execute([':table' => $table]);
        return (int)$stmt->fetchColumn() > 0;
    } catch (Throwable) {
        return false;
    }
}

function physiotherapyFlash(array $result, string $successMessage): void
{
    if (($result['success'] ?? false) === true) {
        $_SESSION['success_message'] = $successMessage;
        return;
    }

    $_SESSION['validation_errors'] = $result['errors'] ?? ['Unable to complete the physiotherapy action.'];
}

function physiotherapyRequireVisit(VisitService $visitService, int $visitId): array
{
    $visit = $visitService->getVisitById($visitId);
    if (!$visit) {
        http_response_code(404);
        exit('Encounter not found.');
    }
    return $visit;
}

function physiotherapyRequireAccess(PermissionService $permissionService, array $visit, array $user, string $requestSource): void
{
    if (!$permissionService->canViewEncounter($visit, $user)) {
        http_response_code(403);
        exit('Physiotherapy access denied.');
    }

    if (!$permissionService->canCreatePhysiotherapyRequest($visit, $user, $requestSource)) {
        http_response_code(403);
        exit('You do not have permission to create this physiotherapy request.');
    }
}

function physiotherapyBackToWorkspace(int $visitId): string
{
    return '../visits/workspace.php?id=' . $visitId . '&tab=physiotherapy';
}

function physiotherapyBackToConsultation(int $visitId): string
{
    return '../consultation/view.php?visit=' . $visitId;
}

function physiotherapyRequestSourceLabel(string $source): string
{
    return 'Clinical';
}

function physiotherapyRequireMedicalAidAccess(PermissionService $permissionService, array $user): void
{
    if (!$permissionService->canViewPhysiotherapyWorklist($user)) {
        http_response_code(403);
        exit('Physiotherapy Medical Aid access denied.');
    }
}

function physiotherapyMedicalAidRequests(PDO $pdo, ?string $paymentStatus = null, bool $includeCancelled = false): array
{
    $where = ["br.source_module = 'Medical Aid'"];
    $params = [];
    if (!$includeCancelled) {
        $where[] = "br.status <> 'Cancelled'";
    }
    if ($paymentStatus !== null && $paymentStatus !== '') {
        $where[] = 'COALESCE(i.status, \'Unbilled\') = :payment_status';
        $params[':payment_status'] = $paymentStatus;
    }

    $stmt = $pdo->prepare('
        SELECT
            br.id,
            br.visit_id,
            br.patient_id,
            br.department_id,
            br.description,
            br.quantity,
            br.status AS request_status,
            br.created_at,
            br.updated_at,
            v.visit_number,
            v.visit_status,
            p.hospital_number,
            CONCAT(p.first_name, " ", p.last_name) AS patient_name,
            bi.item_code,
            bi.item_name AS billable_item_name,
            bi.unit_price,
            COALESCE(i.invoice_number, "-") AS invoice_number,
            COALESCE(i.status, "Unbilled") AS payment_status,
            COALESCE(i.total_amount, 0.00) AS invoice_total,
            COALESCE(i.amount_paid, 0.00) AS amount_paid,
            COALESCE(i.balance_due, 0.00) AS balance_due
        FROM billing_requests br
        INNER JOIN visits v ON v.id = br.visit_id
        INNER JOIN patients p ON p.id = br.patient_id
        LEFT JOIN billable_items bi ON bi.id = br.suggested_billable_item_id
        LEFT JOIN invoices i ON i.visit_id = br.visit_id
        WHERE ' . implode(' AND ', $where) . '
        ORDER BY br.created_at DESC, br.id DESC
    ');
    $stmt->execute($params);
    return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
}

$visitService = new VisitService($pdo);
$patientService = new PatientService($pdo);
$permissionService = new PermissionService($pdo);
$configurableFormService = new ConfigurableFormService($pdo, $permissionService);
$physiotherapyService = new PhysiotherapyService($pdo, null, null, $permissionService);
$physiotherapyTablesReady = physiotherapyTableExists($pdo, 'physiotherapy_records')
    && physiotherapyTableExists($pdo, 'physiotherapy_sessions');


