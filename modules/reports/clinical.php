<?php

declare(strict_types=1);

require __DIR__ . '/_bootstrap.php';

if (!$permissionService->canViewClinicalReports($currentUser)) {
    http_response_code(403);
    exit('You are not allowed to view clinical reports.');
}
$filters = reportsDateFilters();
$departments = $dashboardService->listReportDepartments();
$report = $dashboardService->getClinicalActivityReport($filters);
$dashboardService->recordReportView((int)($currentUser['id'] ?? 0), 'REPORT_VIEWED');

$pageTitle = 'Clinical Activity';
$moduleStylesheet = '/modules/visits/assets/visits.css';
require __DIR__ . '/../../layouts/header.php';
require __DIR__ . '/../../layouts/sidebar.php';
?>
<div class="main-container">
<?php require __DIR__ . '/../../layouts/navbar.php'; ?>
<main class="content">
    <div class="page-header">
        <div><h1>Clinical Activity</h1><p>Aggregate clinical workload. Narrative clinical content is not shown.</p></div>
        <div class="form-actions">
            <button class="btn-secondary" type="button" onclick="window.print()">Print Clinical Activity</button>
            <a class="btn-secondary" href="index.php">Reports</a>
        </div>
    </div>
    <?php reportsFilterForm($filters, $departments); ?>
    <div class="card">
        <?php if (empty($report['items'])): ?>
            <p class="text-muted">No clinical activity found.</p>
        <?php else: ?>
            <table class="table"><thead><tr><th>Area</th><th>Total</th></tr></thead><tbody>
            <?php foreach ($report['items'] as $row): ?>
                <tr><td><?= e((string)$row['label']) ?></td><td><?= (int)$row['total'] ?></td></tr>
            <?php endforeach; ?>
            </tbody></table>
        <?php endif; ?>
    </div>
    <div class="card">
        <h3>Patient and Request Details</h3>
        <?php if (empty($report['rows'])): ?>
            <p class="text-muted">No clinical activity details found.</p>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table">
                    <thead><tr><th>Patient</th><th>Hospital Number</th><th>Encounter</th><th>Activity</th><th>Request / Work Performed</th><th>Status</th><th>Date</th><th></th></tr></thead>
                    <tbody>
                    <?php foreach ($report['rows'] as $row): ?>
                        <tr>
                            <td><?= e((string)$row['patient_name']) ?></td>
                            <td><?= e((string)$row['hospital_number']) ?></td>
                            <td><?= e((string)$row['visit_number']) ?></td>
                            <td><?= e((string)$row['activity_type']) ?></td>
                            <td><?= e((string)$row['activity_description']) ?></td>
                            <td><?= e((string)($row['activity_status'] ?? '-')) ?></td>
                            <td><?= e((string)$row['activity_date']) ?></td>
                            <td><a class="btn-secondary btn-sm" href="../visits/workspace.php?id=<?= (int)$row['visit_id'] ?>">Open</a></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</main>
<?php require __DIR__ . '/../../layouts/footer.php'; ?>
</div>
