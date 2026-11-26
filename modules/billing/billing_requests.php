<?php

declare(strict_types=1);

require __DIR__ . '/_bootstrap.php';

billingRequireRequestAccess($permissionService, $currentUser);

if (!$billingTablesReady || !$billingRequestsReady) {
    http_response_code(503);
    exit('Billing request tables are not available yet. Apply Migration 044 to enable this section.');
}

$requestedStatus = array_key_exists('status', $_GET) ? trim((string)$_GET['status']) : 'Actionable';
$filters = [
    'search' => trim((string)($_GET['search'] ?? '')),
    'status' => $requestedStatus === 'Actionable' ? '' : $requestedStatus,
    'encounter_id' => trim((string)($_GET['encounter_id'] ?? '')),
    'patient_name' => trim((string)($_GET['patient_name'] ?? '')),
    'hospital_number' => trim((string)($_GET['hospital_number'] ?? '')),
    'visit_number' => trim((string)($_GET['visit_number'] ?? '')),
    'source_module' => trim((string)($_GET['source_module'] ?? '')),
    'reference' => trim((string)($_GET['reference'] ?? '')),
];
if ($requestedStatus === 'Actionable') {
    $filters['statuses'] = ['Pending', 'Charged'];
}
$showFullHistory = (string)($_GET['full'] ?? '') === '1';
$filters['limit'] = $showFullHistory ? 0 : 50;

$requests = $billingService->listBillingRequests($filters, $currentUser);
$pendingCount = count(array_filter($requests, static fn (array $row): bool => (string)($row['status'] ?? '') === 'Pending'));
$chargedCount = count(array_filter($requests, static fn (array $row): bool => (string)($row['status'] ?? '') === 'Charged'));

$pageTitle = 'Billing Requests';
$moduleStylesheet = '/modules/visits/assets/visits.css';
require __DIR__ . '/../../layouts/header.php';
require __DIR__ . '/../../layouts/sidebar.php';
?>
<div class="main-container">
<?php require __DIR__ . '/../../layouts/navbar.php'; ?>
<main class="content">
    <?php if (!empty($_SESSION['success_message'])): ?>
        <div class="alert-success"><?= e((string)$_SESSION['success_message']) ?></div>
        <?php unset($_SESSION['success_message']); ?>
    <?php endif; ?>
    <?php if (!empty($_SESSION['error_message'])): ?>
        <div class="alert-danger"><?= e((string)$_SESSION['error_message']) ?></div>
        <?php unset($_SESSION['error_message']); ?>
    <?php endif; ?>

    <div class="page-header">
        <div>
            <h1>Billing Requests</h1>
            <p>Department recommendations that are automatically charged when a matching price catalogue item is available.</p>
        </div>
        <div class="form-actions">
            <a class="btn-secondary" href="index.php">Billing Home</a>
            <?php if (!$showFullHistory): ?>
                <a class="btn-secondary" href="billing_requests.php?<?= e(http_build_query(array_merge($_GET, ['full' => '1']))) ?>">Full History</a>
            <?php else: ?>
                <a class="btn-secondary" href="billing_requests.php?<?= e(http_build_query(array_diff_key($_GET, ['full' => true]))) ?>">Show Recent</a>
            <?php endif; ?>
        </div>
    </div>

    <div class="summary-grid">
        <div class="summary-item"><span class="summary-label"><?= $showFullHistory ? 'Filtered Requests' : 'Recent Requests' ?></span> <span class="summary-value"><?= count($requests) ?></span></div>
        <div class="summary-item"><span class="summary-label">Pending</span> <span class="summary-value"><?= $pendingCount ?></span></div>
        <div class="summary-item"><span class="summary-label">Auto-charged / Awaiting Payment</span> <span class="summary-value"><?= $chargedCount ?></span></div>
    </div>

    <form method="get" class="card">
        <div class="form-grid">
            <div class="form-group">
                <label for="status">Status</label>
                <select id="status" name="status">
                    <?php foreach (['Actionable', 'Pending', 'Charged', 'Cancelled', ''] as $status): ?>
                        <option value="<?= e($status) ?>" <?= $requestedStatus === $status ? 'selected' : '' ?>><?= e($status === '' ? 'All' : $status) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label for="search">Universal Search</label>
                <input id="search" name="search" value="<?= e($filters['search']) ?>" placeholder="Patient, hospital no., encounter, department, description, billable item">
            </div>
            <div class="form-group">
                <label for="encounter_id">Encounter ID</label>
                <input id="encounter_id" name="encounter_id" inputmode="numeric" value="<?= e($filters['encounter_id']) ?>" placeholder="e.g. 32">
            </div>
            <div class="form-group">
                <label for="patient_name">Patient Name</label>
                <input id="patient_name" name="patient_name" value="<?= e($filters['patient_name']) ?>">
            </div>
            <div class="form-group">
                <label for="hospital_number">Hospital Number</label>
                <input id="hospital_number" name="hospital_number" value="<?= e($filters['hospital_number']) ?>">
            </div>
            <div class="form-group">
                <label for="visit_number">Visit Number</label>
                <input id="visit_number" name="visit_number" value="<?= e($filters['visit_number']) ?>">
            </div>
            <div class="form-group">
                <label for="source_module">Source Module</label>
                <input id="source_module" name="source_module" value="<?= e($filters['source_module']) ?>" placeholder="e.g. Pharmacy">
            </div>
            <div class="form-group">
                <label for="reference">Payment Reference</label>
                <input id="reference" name="reference" value="<?= e($filters['reference']) ?>" inputmode="numeric" placeholder="e.g. 12345">
            </div>
        </div>
        <div class="form-actions">
            <button class="btn-primary" type="submit">Filter</button>
            <a class="btn-secondary" href="billing_requests.php">Reset</a>
        </div>
    </form>

    <div class="card">
        <div class="section-header">
            <div>
                <h3>Requests</h3>
                <p class="text-muted"><?= $showFullHistory ? 'Showing full matching history.' : 'Showing latest 50 matching requests.' ?></p>
            </div>
        </div>
        <?php if ($requests === []): ?>
            <div class="empty-state">No billing requests found.</div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Patient</th>
                            <th>Visit</th>
                            <th>Encounter ID</th>
                            <th>Department</th>
                            <th>Description</th>
                            <th>Suggested Item</th>
                            <th>Qty</th>
                            <th>Status</th>
                            <th>Requested By</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($requests as $request): ?>
                            <?php $canCancelThisRequest = $billingService->canCancelBillingRequestRow($request, $currentUser); ?>
                            <tr>
                                <td><?= e((string)($request['patient_name'] ?? '-')) ?><br><small><?= e((string)($request['hospital_number'] ?? '-')) ?></small></td>
                                <td><?= e((string)($request['visit_number'] ?? ('#' . (int)$request['visit_id']))) ?></td>
                                <td>#<?= (int)$request['visit_id'] ?></td>
                                <td><?= e((string)($request['department_name'] ?? '-')) ?></td>
                                <td><?= e((string)($request['description'] ?? '-')) ?></td>
                                <td><?= e((string)($request['suggested_item_name'] ?? '—')) ?></td>
                                <td><?= e((string)($request['display_quantity'] ?? '1')) ?></td>
                                <td><?= e((string)($request['status'] ?? 'Pending')) ?></td>
                                <td><?= e((string)($request['requested_by_name'] ?? '-')) ?></td>
                                <td>
                                    <a class="btn-secondary btn-sm" href="view.php?visit=<?= (int)$request['visit_id'] ?>">Open Billing</a>
                                    <a class="btn-secondary btn-sm" href="../visits/workspace.php?id=<?= (int)$request['visit_id'] ?>&tab=billing">Workspace</a>
                                    <?php if ($permissionService->canReviewBillingRequest($currentUser)): ?>
                                        <a class="btn-secondary btn-sm" href="request_review.php?id=<?= (int)$request['id'] ?>">Review</a>
                                    <?php endif; ?>
                                    <?php if ($canCancelThisRequest): ?>
                                        <details class="inline-details">
                                            <summary class="btn-secondary btn-sm">Cancel</summary>
                                            <form method="post" action="request_cancel.php" class="inline-cancel-form">
                                                <?= csrfField() ?>
                                                <input type="hidden" name="billing_request_id" value="<?= (int)$request['id'] ?>">
                                                <input type="hidden" name="visit_id" value="<?= (int)$request['visit_id'] ?>">
                                                <textarea name="reason" rows="2" required placeholder="Cancellation reason"></textarea>
                                                <button class="btn-danger btn-sm" type="submit">Confirm Cancel</button>
                                            </form>
                                        </details>
                                    <?php endif; ?>
                                </td>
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
