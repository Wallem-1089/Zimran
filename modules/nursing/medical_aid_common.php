<?php

declare(strict_types=1);

require_once __DIR__ . '/_bootstrap.php';

function nursingRequireMedicalAidAccess(PermissionService $permissionService, array $user): void
{
    if ($permissionService->isAdministrator($user)) {
        return;
    }
    $department = (string)($user['active_department_name'] ?? $_SESSION['active_department_name'] ?? $user['department_name'] ?? '');
    if (!$permissionService->hasPermission('view_nursing', $user) || $department !== 'Nursing') {
        http_response_code(403);
        exit('Nursing Medical Aid access denied.');
    }
}

function nursingMedicalAidRequests(PDO $pdo, ?string $paymentStatus = null, bool $includeCancelled = false): array
{
    $where = ["br.source_module = 'Medical Aid'"];
    $params = [];
    if (!$includeCancelled) $where[] = "br.status <> 'Cancelled'";
    if ($paymentStatus !== null && $paymentStatus !== '') {
        $where[] = 'COALESCE(i.status, \'Unbilled\') = :payment_status';
        $params[':payment_status'] = $paymentStatus;
    }
    $stmt = $pdo->prepare('
        SELECT br.id, br.visit_id, br.patient_id, br.description, br.quantity,
               br.status AS request_status, br.suggested_billable_item_id, br.created_at,
               v.visit_number, p.hospital_number,
               CONCAT(p.first_name, " ", p.last_name) AS patient_name,
               bi.item_code, bi.item_name AS billable_item_name, bi.unit_price,
               COALESCE(i.invoice_number, "-") AS invoice_number,
               COALESCE(i.status, "Unbilled") AS payment_status,
               COALESCE(i.amount_paid, 0.00) AS amount_paid,
               COALESCE(i.balance_due, 0.00) AS balance_due,
               psu.id AS medical_aid_usage_id
        FROM billing_requests br
        INNER JOIN visits v ON v.id = br.visit_id
        INNER JOIN patients p ON p.id = br.patient_id
        LEFT JOIN billable_items bi ON bi.id = br.suggested_billable_item_id
        LEFT JOIN invoices i ON i.visit_id = br.visit_id
        LEFT JOIN patient_stock_usage psu
            ON psu.source_module = \'Medical Aid\' AND psu.source_record_id = br.id
        WHERE ' . implode(' AND ', $where) . '
        ORDER BY br.created_at DESC, br.id DESC
    ');
    $stmt->execute($params);
    return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
}

function nursingDepartmentId(PDO $pdo): int
{
    return hmsDepartmentIdByName($pdo, ['Nursing']);
}
