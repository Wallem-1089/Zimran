<?php

declare(strict_types=1);

require __DIR__ . '/_bootstrap.php';
requireCsrfToken();

$visitId = (int)($_POST['visit_id'] ?? 0);
$visit = $visitService->getVisitById($visitId);
if (!$visit) {
    http_response_code(404);
    exit('Encounter not found.');
}
if (!$permissionService->canCreateBillingRequest($currentUser)) {
    http_response_code(403);
    exit('You are not allowed to request medical aid.');
}

$itemId = (int)($_POST['medical_aid_item_id'] ?? 0);
$quantity = max(1, (int)($_POST['quantity'] ?? 1));
$description = trim((string)($_POST['description'] ?? ''));
$stmt = $pdo->prepare("SELECT id, item_name
    FROM billable_items
    WHERE id = :id AND is_active = 1
      AND description LIKE '%Medical Aid catalogue item%'
    LIMIT 1");
$stmt->execute([':id' => $itemId]);
$item = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$item || $description === '') {
    $_SESSION['error_message'] = 'Select a valid medical-aid item and enter the reason for the request.';
    header('Location: medical_aid_request.php?visit=' . $visitId);
    exit;
}

$result = $billingService->createBillingRequest([
    'visit_id' => $visitId,
    'department_id' => hmsDepartmentIdByName($pdo, ['Accounts']),
    'source_module' => 'Medical Aid',
    'description' => $description . ' — ' . (string)$item['item_name'],
    'suggested_billable_item_id' => $itemId,
    'quantity' => $quantity,
], $currentUser);

if (!empty($result['success'])) {
    $_SESSION['success_message'] = 'Medical aid request sent to Accounts for billing.';
} else {
    $_SESSION['error_message'] = implode(' ', (array)($result['errors'] ?? ['Unable to submit medical aid request.']));
}
header('Location: ../visits/workspace.php?id=' . $visitId . '&tab=consultation');
exit;
