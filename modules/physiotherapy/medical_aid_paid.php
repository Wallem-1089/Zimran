<?php

declare(strict_types=1);

require __DIR__ . '/_bootstrap.php';
physiotherapyRequireMedicalAidAccess($permissionService, $currentUser);
if (!$physiotherapyTablesReady || !physiotherapyTableExists($pdo, 'billing_requests')) {
    http_response_code(503);
    exit('Medical Aid billing tables are not available yet.');
}

$requests = physiotherapyMedicalAidRequests($pdo, 'Paid');
$pageTitle = 'Paid Medical Aid';
$moduleStylesheet = '/modules/visits/assets/visits.css';
require __DIR__ . '/../../layouts/header.php';
require __DIR__ . '/../../layouts/sidebar.php';
?>
<div class="main-container">
<?php require __DIR__ . '/../../layouts/navbar.php'; ?>
<main class="content">
    <div class="page-header">
        <div><h1>Paid Medical Aid</h1><p>Medical Aid requests whose encounter invoice has been fully paid.</p></div>
        <div class="form-actions">
            <a class="btn-secondary" href="medical_aid_requests.php">Requests</a>
            <a class="btn-secondary" href="medical_aid_history.php">Full History</a>
        </div>
    </div>
    <div class="card">
        <?php if ($requests === []): ?>
            <p class="text-muted">No paid Medical Aid requests found.</p>
        <?php else: ?>
            <div class="table-responsive"><table class="table">
                <thead><tr><th>Patient</th><th>Hospital No.</th><th>Encounter</th><th>Medical Aid</th><th>Invoice</th><th>Amount Paid</th><th>Date</th></tr></thead>
                <tbody>
                <?php foreach ($requests as $row): ?>
                    <tr>
                        <td><?= e((string)$row['patient_name']) ?></td>
                        <td><?= e((string)$row['hospital_number']) ?></td>
                        <td><?= e((string)$row['visit_number']) ?></td>
                        <td><?= e((string)($row['billable_item_name'] ?? $row['description'])) ?></td>
                        <td><?= e((string)$row['invoice_number']) ?></td>
                        <td>₦<?= e(number_format((float)$row['amount_paid'], 2)) ?></td>
                        <td><?= e((string)$row['created_at']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table></div>
        <?php endif; ?>
    </div>
</main>
<?php require __DIR__ . '/../../layouts/footer.php'; ?>
</div>
