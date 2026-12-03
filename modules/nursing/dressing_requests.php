<?php
declare(strict_types=1);
require __DIR__ . '/_bootstrap.php';
if (!$dressingRequestService || !$permissionService->hasPermission('view_dressing_requests', $currentUser)) { http_response_code(403); exit('Dressing request access denied.'); }
$requests = $dressingRequestService->listForNursing();
$pageTitle = 'Dressing Requests'; require __DIR__ . '/../../layouts/header.php'; require __DIR__ . '/../../layouts/sidebar.php';
?>
<div class="main-container"><?php require __DIR__ . '/../../layouts/navbar.php'; ?><main class="content">
<div class="page-header"><div><h1>Dressing Requests</h1><p>Doctor requests awaiting Accounts clearance or Nursing action.</p></div><a class="btn-secondary" href="index.php">Nursing</a></div>
<div class="card"><div class="table-responsive"><table class="table"><thead><tr><th>Patient</th><th>Encounter</th><th>Wound / Reason</th><th>Billable Item</th><th>Priority</th><th>Status</th><th>Requested By</th><th>Action</th></tr></thead><tbody>
<?php foreach ($requests as $request): ?><tr><td><?= e(trim((string)$request['first_name'].' '.(string)$request['last_name'])) ?><br><small><?= e((string)$request['hospital_number']) ?></small></td><td><?= e((string)$request['visit_number']) ?></td><td><?= e((string)($request['wound_site'] ?? '-')) ?></td><td><?= e((string)$request['item_name']) ?> — ₦<?= e(number_format((float)$request['unit_price'],2)) ?></td><td><?= e((string)$request['priority']) ?></td><td><?= e((string)$request['status']) ?></td><td><?= e((string)$request['requested_by_name']) ?></td><td><a class="btn-secondary btn-sm" href="dressing_request_view.php?id=<?= (int)$request['id'] ?>">Open</a></td></tr><?php endforeach; ?>
</tbody></table></div><?php if ($requests === []): ?><p class="text-muted">No dressing requests found.</p><?php endif; ?></div>
</main><?php require __DIR__ . '/../../layouts/footer.php'; ?></div>
