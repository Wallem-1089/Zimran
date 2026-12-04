<?php
declare(strict_types=1);
require __DIR__ . '/medical_aid_common.php';
requireCsrfToken();
nursingRequireMedicalAidAccess($permissionService, $currentUser);
$requestId = (int)($_POST['billing_request_id'] ?? 0);
$visitId = (int)($_POST['visit_id'] ?? 0);
$result = $patientStockUsageService->createUsage([
    'visit_id' => $visitId,
    'department_id' => nursingDepartmentId($pdo),
    'inventory_item_id' => (int)($_POST['inventory_item_id'] ?? 0),
    'quantity' => (int)($_POST['quantity'] ?? 0),
    'usage_reason' => trim((string)($_POST['usage_reason'] ?? '')) ?: 'Medical Aid issued to patient.',
    'source_module' => 'Medical Aid',
    'source_record_id' => $requestId,
    'billing_request_id' => $requestId,
], $currentUser);
if (!empty($result['success'])) {
    $_SESSION['success_message'] = 'Medical Aid issued from Nursing stock.';
    header('Location: medical_aid_requests.php'); exit;
}
$_SESSION['validation_errors'] = $result['errors'] ?? ['Unable to issue Medical Aid.'];
header('Location: medical_aid_issue.php?id=' . $requestId); exit;
