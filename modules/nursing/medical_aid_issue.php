<?php
declare(strict_types=1);
require __DIR__ . '/medical_aid_common.php';
nursingRequireMedicalAidAccess($permissionService, $currentUser);
$requestId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT) ?: 0;
$requests = nursingMedicalAidRequests($pdo, 'Paid');
$request = null;
foreach ($requests as $row) if ((int)$row['id'] === $requestId) { $request = $row; break; }
if (!$request) { http_response_code(404); exit('Paid Medical Aid request not found.'); }
if (!empty($request['medical_aid_usage_id'])) { exit('This Medical Aid request has already been issued.'); }
$nursingId = nursingDepartmentId($pdo);
$available = $patientStockUsageService->listAvailableDepartmentStock($nursingId, $currentUser);
$available = array_values(array_filter($available, static fn(array $item): bool => (int)($item['resolved_billable_item_id'] ?? 0) === (int)$request['suggested_billable_item_id']));
$pageTitle = 'Issue Medical Aid'; $moduleStylesheet = '/modules/visits/assets/visits.css';
require __DIR__ . '/../../layouts/header.php'; require __DIR__ . '/../../layouts/sidebar.php';
?>
<div class="main-container"><?php require __DIR__ . '/../../layouts/navbar.php'; ?><main class="content">
<div class="page-header"><div><h1>Issue Medical Aid</h1><p><?= e((string)$request['patient_name']) ?> — <?= e((string)$request['visit_number']) ?></p></div><a class="btn-secondary" href="medical_aid_paid.php">Back</a></div>
<div class="card"><div class="summary-grid"><div class="summary-item"><span class="summary-label">Medical Aid</span><span class="summary-value"><?= e((string)$request['billable_item_name']) ?></span></div><div class="summary-item"><span class="summary-label">Payment</span><span class="summary-value">Paid</span></div><div class="summary-item"><span class="summary-label">Nursing Stock</span><span class="summary-value"><?= e((string)count($available)) ?> matching item(s)</span></div></div></div>
<form method="post" action="medical_aid_issue_save.php" class="card">
<?= csrfField() ?><input type="hidden" name="billing_request_id" value="<?= (int)$request['id'] ?>"><input type="hidden" name="visit_id" value="<?= (int)$request['visit_id'] ?>"><input type="hidden" name="department_id" value="<?= (int)$nursingId ?>">
<div class="form-group"><label for="inventory_item_id">Nursing Inventory Item</label><input type="search" id="inventory_item_search" placeholder="Search Nursing stock" autocomplete="off"><select id="inventory_item_id" name="inventory_item_id" required><option value="">Select matching Nursing stock</option><?php foreach ($available as $item): ?><option value="<?= (int)$item['inventory_item_id'] ?>"><?= e((string)$item['item_code'].' - '.(string)$item['item_name']) ?> — Stock: <?= e(number_format((float)$item['quantity'], 0)) ?></option><?php endforeach; ?></select><?php if ($available === []): ?><small class="text-muted">No matching Nursing stock is currently available.</small><?php endif; ?></div>
<div class="form-group"><label for="quantity">Quantity to Issue</label><input id="quantity" name="quantity" type="number" min="1" step="1" value="<?= e((string)max(1, (int)round((float)$request['quantity']))) ?>" readonly aria-readonly="true" required><small class="text-muted">Locked to the quantity cleared by Accounts.</small></div>
<div class="form-group"><label for="usage_reason">Issue Notes</label><textarea id="usage_reason" name="usage_reason" rows="4" placeholder="Notes about the Medical Aid issued"></textarea></div>
<div class="form-actions"><button class="btn-primary" type="submit" <?= $available === [] ? 'disabled' : '' ?>>Issue to Patient</button><a class="btn-secondary" href="medical_aid_paid.php">Cancel</a></div>
</form>
</main><script>(function(){var i=document.getElementById('inventory_item_search'),s=document.getElementById('inventory_item_id');if(!i||!s)return;i.addEventListener('input',function(){var t=i.value.toLowerCase().trim();Array.prototype.forEach.call(s.options,function(o,n){if(n===0)return;o.hidden=!!t&&o.textContent.toLowerCase().indexOf(t)===-1;o.disabled=o.hidden;});});})();</script><?php require __DIR__ . '/../../layouts/footer.php'; ?></div>
