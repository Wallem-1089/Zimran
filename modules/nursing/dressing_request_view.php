<?php
declare(strict_types=1);
require __DIR__ . '/_bootstrap.php';
if (!$dressingRequestService || !$permissionService->hasPermission('view_dressing_requests', $currentUser)) { http_response_code(403); exit('Dressing request access denied.'); }
$request = $dressingRequestService->get(filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT) ?: 0);
if (!$request) { http_response_code(404); exit('Dressing request not found.'); }
$visit = nursingRequireVisit($visitService, (int)$request['visit_id']); nursingRequireAccess($permissionService, $visit, $currentUser);
$billingGate = new ClinicalBillingGateService($pdo); $billingStatus = $billingGate->status('Dressing', (int)$request['id'], (int)$request['visit_id'], $currentUser);
$canProcess = $permissionService->hasPermission('process_dressing_request', $currentUser);
$pageTitle = 'Dressing Request'; require __DIR__ . '/../../layouts/header.php'; require __DIR__ . '/../../layouts/sidebar.php';
?>
<div class="main-container"><?php require __DIR__ . '/../../layouts/navbar.php'; ?><main class="content">
<div class="page-header"><div><h1>Dressing Request #<?= (int)$request['id'] ?></h1><p><?= e((string)$request['visit_number']) ?></p></div><a class="btn-secondary" href="dressing_requests.php">Back to Requests</a></div>
<div class="card"><div class="summary-grid"><div class="summary-item"><span class="summary-label">Patient</span><span class="summary-value"><?= e(trim((string)$request['first_name'].' '.(string)$request['last_name'])) ?></span></div><div class="summary-item"><span class="summary-label">Wound / Reason</span><span class="summary-value"><?= e((string)($request['wound_site'] ?? '-')) ?></span></div><div class="summary-item"><span class="summary-label">Billable Item</span><span class="summary-value"><?= e((string)$request['item_name']) ?> — ₦<?= e(number_format((float)$request['unit_price'],2)) ?></span></div><div class="summary-item"><span class="summary-label">Billing Status</span><span class="summary-value"><?= e((string)$billingStatus['label']) ?></span></div><div class="summary-item"><span class="summary-label">Request Status</span><span class="summary-value"><?= e((string)$request['status']) ?></span></div></div><p><?= nl2br(e((string)($request['request_notes'] ?? ''))) ?></p>
<?php if ($canProcess && $request['status'] !== 'Completed' && $billingStatus['cleared']): ?><a class="btn-primary" href="dressings/create.php?visit=<?= (int)$request['visit_id'] ?>&request=<?= (int)$request['id'] ?>">Start Dressing Record</a><?php elseif (!$billingStatus['cleared']): ?><p class="alert-warning">Nursing can start only after Accounts clears the <?= e((string)$request['item_name']) ?> charge.</p><?php endif; ?></div>
</main><?php require __DIR__ . '/../../layouts/footer.php'; ?></div>
