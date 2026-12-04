<?php
declare(strict_types=1);
require __DIR__ . '/medical_aid_common.php';
nursingRequireMedicalAidAccess($permissionService, $currentUser);
$requests = nursingMedicalAidRequests($pdo, null, true);
$pageTitle = 'Medical Aid History'; $moduleStylesheet = '/modules/visits/assets/visits.css';
require __DIR__ . '/../../layouts/header.php'; require __DIR__ . '/../../layouts/sidebar.php';
?>
<div class="main-container"><?php require __DIR__ . '/../../layouts/navbar.php'; ?><main class="content">
<div class="page-header"><div><h1>Medical Aid History</h1><p>Complete Medical Aid request, payment, and issue history.</p></div><div class="form-actions"><a class="btn-secondary" href="medical_aid_requests.php">Requests</a><a class="btn-secondary" href="medical_aid_paid.php">Paid Medical Aid</a></div></div>
<div class="card"><div class="table-responsive"><table class="table"><thead><tr><th>Date</th><th>Patient</th><th>Hospital No.</th><th>Encounter</th><th>Medical Aid</th><th>Request</th><th>Payment</th><th>Issue</th></tr></thead><tbody>
<?php foreach ($requests as $row): ?><tr><td><?= e((string)$row['created_at']) ?></td><td><?= e((string)$row['patient_name']) ?></td><td><?= e((string)$row['hospital_number']) ?></td><td><?= e((string)$row['visit_number']) ?></td><td><?= e((string)($row['billable_item_name'] ?? $row['description'])) ?></td><td><?= e((string)$row['request_status']) ?></td><td><?= e((string)$row['payment_status']) ?></td><td><?= !empty($row['medical_aid_usage_id']) ? 'Issued' : 'Not issued' ?></td></tr><?php endforeach; ?>
</tbody></table></div><?php if ($requests === []): ?><p class="text-muted">No Medical Aid history found.</p><?php endif; ?></div>
</main><?php require __DIR__ . '/../../layouts/footer.php'; ?></div>
