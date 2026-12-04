<?php

declare(strict_types=1);

require __DIR__ . '/general_service_common.php';
$permissionService = new PermissionService($pdo);
recordsRequireGeneralServiceAccess($permissionService, $currentUser);
$requests = recordsGeneralServiceRequests($pdo, null, true);
$pageTitle = 'General Service History';
$moduleStylesheet = '/modules/medical_records/assets/medical_records.css';
require __DIR__ . '/../../layouts/header.php';
require __DIR__ . '/../../layouts/sidebar.php';
?>
<div class="main-container">
<?php require __DIR__ . '/../../layouts/navbar.php'; ?>
<main class="content">
    <div class="page-header">
        <div><h1>General Service History</h1><p>Complete General Service request and payment history, including cancelled requests.</p></div>
        <div class="form-actions"><a class="btn-secondary" href="general_service_requests.php">Requests</a><a class="btn-secondary" href="general_service_paid.php">Paid Services</a></div>
    </div>
    <div class="card">
        <?php if ($requests === []): ?>
            <p class="text-muted">No General Service history found.</p>
        <?php else: ?>
            <div class="table-responsive"><table class="table">
                <thead><tr><th>Date</th><th>Patient</th><th>Hospital No.</th><th>Encounter</th><th>Service</th><th>Request Status</th><th>Payment Status</th><th>Amount Paid</th></tr></thead>
                <tbody>
                <?php foreach ($requests as $row): ?>
                    <tr>
                        <td><?= e((string)$row['created_at']) ?></td><td><?= e((string)$row['patient_name']) ?></td><td><?= e((string)$row['hospital_number']) ?></td>
                        <td><?= e((string)$row['visit_number']) ?></td><td><?= e((string)($row['service_name'] ?? $row['description'])) ?></td>
                        <td><?= e((string)$row['request_status']) ?></td><td><?= e((string)$row['payment_status']) ?></td><td>₦<?= e(number_format((float)$row['amount_paid'], 2)) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table></div>
        <?php endif; ?>
    </div>
</main>
<?php require __DIR__ . '/../../layouts/footer.php'; ?>
</div>
