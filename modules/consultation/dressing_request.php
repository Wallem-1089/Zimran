<?php
declare(strict_types=1);
require __DIR__ . '/_bootstrap.php';
$visitId = filter_input(INPUT_GET, 'visit', FILTER_VALIDATE_INT) ?: 0;
$visit = consultationRequireVisit($visitService, $visitId);
consultationRequireAccess($permissionService, $visit, $currentUser);
if (!$dressingRequestService || !$permissionService->hasPermission('create_dressing_request', $currentUser)) { http_response_code(403); exit('Dressing request access denied.'); }
$nursingDepartmentId = hmsDepartmentIdByName($pdo, ['Nursing']);
$dressingBillableItems = [];
if ($nursingDepartmentId > 0) {
    $dressingItemsStmt = $pdo->prepare('SELECT id, item_name, unit_price FROM billable_items
        WHERE is_active = 1 AND item_type = "Service" AND department_id = :department_id
          AND item_code IN ("GEN-SRV-BIO-DRESS", "GEN-SRV-SMALL-WOUND", "GEN-SRV-SMALL-WOUND-HONEY", "GEN-SRV-BIG-WOUND", "GEN-SRV-BIG-WOUND-HONEY")
        ORDER BY item_name');
    $dressingItemsStmt->execute([':department_id' => $nursingDepartmentId]);
    $dressingBillableItems = $dressingItemsStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
}
$pageTitle = 'Request Dressing from Nursing';
require __DIR__ . '/../../layouts/header.php'; require __DIR__ . '/../../layouts/sidebar.php';
?>
<div class="main-container"><?php require __DIR__ . '/../../layouts/navbar.php'; ?><main class="content">
    <div class="page-header"><div><h1>Request Dressing from Nursing</h1><p><?= e((string)$visit['visit_number']) ?></p></div><a class="btn-secondary" href="view.php?visit=<?= (int)$visitId ?>">Back to Consultation</a></div>
    <?php if (isset($_SESSION['validation_errors'])): ?><div class="alert-danger"><?= e(implode(' ', (array)$_SESSION['validation_errors'])) ?></div><?php unset($_SESSION['validation_errors']); endif; ?>
    <div class="card"><p>Nursing will receive this request after Accounts clears the selected dressing service charge.</p>
    <form method="post" action="dressing_request_save.php" class="form-grid"><?= csrfField() ?><input type="hidden" name="visit_id" value="<?= (int)$visitId ?>">
        <div class="form-group"><label for="billable_item_id">Dressing type / billable item</label><select id="billable_item_id" name="billable_item_id" required><option value="">Select dressing type</option><?php foreach ($dressingBillableItems as $item): ?><option value="<?= (int)$item['id'] ?>"><?= e((string)$item['item_name']) ?> - ₦<?= e(number_format((float)$item['unit_price'], 2)) ?></option><?php endforeach; ?></select><?php if ($dressingBillableItems === []): ?><small class="text-muted">No active Nursing dressing services are configured.</small><?php endif; ?></div>
        <div class="form-group"><label for="wound_site">Wound site / dressing reason</label><input id="wound_site" name="wound_site" maxlength="255" required></div>
        <div class="form-group"><label for="priority">Priority</label><select id="priority" name="priority"><option>Routine</option><option>Urgent</option></select></div>
        <div class="form-group form-group-full"><label for="request_notes">Clinical notes for Nursing</label><textarea id="request_notes" name="request_notes" rows="5"></textarea></div>
        <div class="form-actions"><button class="btn-primary" type="submit">Send Dressing Request to Accounts and Nursing</button></div>
    </form></div>
</main><?php require __DIR__ . '/../../layouts/footer.php'; ?></div>
