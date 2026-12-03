<?php

declare(strict_types=1);

require __DIR__ . '/_bootstrap.php';

if (!$permissionService->hasPermission('view_approved_budgets', $currentUser)) {
    http_response_code(403);
    exit('You are not allowed to view approved budgets.');
}

$budgetTableReady = accountsTableExists($pdo, 'hr_budget_requests');
$budgets = [];
if ($budgetTableReady) {
    $stmt = $pdo->query(
        'SELECT b.*, '
        . 'CONCAT(reviewer.first_name, " ", reviewer.last_name) AS reviewed_by_name '
        . 'FROM hr_budget_requests b '
        . 'LEFT JOIN users reviewer ON reviewer.id = b.reviewed_by '
        . 'WHERE b.status = "Approved" '
        . 'ORDER BY b.reviewed_at DESC, b.id DESC'
    );
    $budgets = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
}

$pageTitle = 'Approved HR Budgets';
$moduleStylesheet = '/modules/visits/assets/visits.css';
require __DIR__ . '/../../layouts/header.php';
require __DIR__ . '/../../layouts/sidebar.php';
?>
<div class="main-container">
<?php require __DIR__ . '/../../layouts/navbar.php'; ?>
<main class="content">
    <div class="page-header">
        <div><h1>Approved HR Budgets</h1><p>Read-only budgets approved through the Human Resources workflow.</p></div>
        <a class="btn-secondary" href="index.php">Accounts Dashboard</a>
    </div>
    <?php if (!$budgetTableReady): ?>
        <div class="alert-warning">The HR budget module is not available yet.</div>
    <?php elseif ($budgets === []): ?>
        <div class="empty-state">No approved HR budgets found.</div>
    <?php else: ?>
        <div class="card"><div class="table-responsive"><table class="table">
            <thead><tr><th>Title</th><th>Period</th><th>Amount</th><th>Justification</th><th>Approved By</th><th>Approved At</th></tr></thead>
            <tbody><?php foreach ($budgets as $budget): ?><tr>
                <td><?= e((string)$budget['title']) ?></td>
                <td><?= e((string)$budget['budget_period']) ?></td>
                <td>₦<?= e(number_format((float)$budget['amount'], 2)) ?></td>
                <td><?= e((string)($budget['justification'] ?? '-')) ?></td>
                <td><?= e((string)($budget['reviewed_by_name'] ?? '-')) ?></td>
                <td><?= e((string)($budget['reviewed_at'] ?? '-')) ?></td>
            </tr><?php endforeach; ?></tbody>
        </table></div></div>
    <?php endif; ?>
</main>
<?php require __DIR__ . '/../../layouts/footer.php'; ?>
</div>
