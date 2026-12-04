<?php

declare(strict_types=1);

require_once __DIR__ . '/../../config/auth.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/helpers.php';
require_once __DIR__ . '/../../services/PermissionService.php';

function recordsRequireGeneralServiceAccess(PermissionService $permissionService, array $user): void
{
    if ($permissionService->isAdministrator($user)) {
        return;
    }

    $role = (string)($user['role_name'] ?? '');
    $department = (string)(
        $user['active_department_name']
        ?? $_SESSION['active_department_name']
        ?? $user['department_name']
        ?? ''
    );
    if (!$permissionService->hasPermission('view_medical_record', $user)
        || (!in_array($role, ['Records Officer'], true) && $department !== 'Records')
    ) {
        http_response_code(403);
        exit('Records General Service access denied.');
    }
}

function recordsGeneralServiceRequests(PDO $pdo, ?string $paymentStatus = null, bool $includeCancelled = false): array
{
    $where = ["br.source_module = 'General Services'"];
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
            br.description,
            br.quantity,
            br.status AS request_status,
            br.created_at,
            v.visit_number,
            p.hospital_number,
            CONCAT(p.first_name, " ", p.last_name) AS patient_name,
            bi.item_code,
            bi.item_name AS service_name,
            bi.unit_price,
            COALESCE(i.invoice_number, "-") AS invoice_number,
            COALESCE(i.status, "Unbilled") AS payment_status,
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
