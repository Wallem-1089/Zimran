<?php

declare(strict_types=1);

require __DIR__ . '/_bootstrap.php';

$visitId = filter_input(INPUT_GET, 'visit', FILTER_VALIDATE_INT) ?: 0;
$visit = nursingRequireVisit($visitService, $visitId);
nursingRequireAccess($permissionService, $visit, $currentUser);

if (!$permissionService->canCreateNursing($visit, $currentUser)) {
    http_response_code(403);
    exit('Dressing record creation is denied.');
}
$dressingRequestId = filter_input(INPUT_GET, 'request', FILTER_VALIDATE_INT) ?: 0;
$dressingRequestId = max(0, $dressingRequestId);
if ($dressingRequestId <= 0) {
    http_response_code(403);
    exit('A doctor dressing request is required before Nursing can create a dressing record.');
}
$dressingRequest = null;
if ($dressingRequestId > 0) {
    $dressingRequest = $dressingRequestService?->get($dressingRequestId);
    if (!$dressingRequest || (int)$dressingRequest['visit_id'] !== $visitId || !$permissionService->hasPermission('process_dressing_request', $currentUser)) {
        http_response_code(403); exit('Dressing request access denied.');
    }
}

$pageTitle = 'Process Dressing Request';
$moduleStylesheet = '/modules/visits/assets/visits.css';
$dressingRecord = $_SESSION['old_dressing_record'] ?? [
    'visit_id' => $visitId,
    'patient_id' => (int)$visit['patient_id'],
];
$dressingRecord['dressing_request_id'] = $dressingRequestId;
$dressingRecord['wound_site'] = $dressingRecord['wound_site'] ?? ($dressingRequest['wound_site'] ?? '');
unset($_SESSION['old_dressing_record']);
$dressingConfiguredFields = $configurableFormService->listFields('dressing_record', true);
$dressingConfiguredValues = $_SESSION['old_configured_fields'] ?? [];
unset($_SESSION['old_configured_fields']);
$dressingStockDepartmentId = (int)(
    $currentUser['active_department_id']
    ?? $_SESSION['active_department_id']
    ?? $currentUser['department_id']
    ?? $visit['current_department_id']
    ?? 0
);
$dressingAvailableStock = ($patientStockUsageTablesReady && $patientStockUsageService !== null)
    ? $patientStockUsageService->listAvailableDepartmentStock($dressingStockDepartmentId, $currentUser)
    : [];
$showDressingStockUsage = $patientStockUsageTablesReady
    && $patientStockUsageService !== null
    && $permissionService->canRecordPatientStockUsage($currentUser);

require __DIR__ . '/../../../layouts/header.php';
require __DIR__ . '/../../../layouts/sidebar.php';
?>
<div class="main-container">
<?php require __DIR__ . '/../../../layouts/navbar.php'; ?>
<main class="content">
    <div class="page-header">
        <div>
            <h1>Process Dressing Request</h1>
            <p><?= e((string)($visit['visit_number'] ?? ('Encounter #' . $visitId))) ?></p>
        </div>
        <div class="form-actions">
            <a class="btn-secondary" href="<?= e(dressingBackToWorkspace((int)$visit['id'])) ?>">Workspace</a>
            <a class="btn-secondary" href="<?= e(dressingBackToChart((int)$visit['patient_id'])) ?>">Patient Chart</a>
        </div>
    </div>
    <?php if ($dressingRequest !== null): ?><div class="alert-warning"><?= e((string)$dressingRequest['item_name']) ?> billing is cleared. Complete this record to close Dressing Request #<?= (int)$dressingRequestId ?>.</div><?php endif; ?>

    <?php if (isset($_SESSION['validation_errors'])): ?>
        <div class="alert-danger">
            <strong>Please correct the following:</strong>
            <ul>
                <?php foreach ((array)$_SESSION['validation_errors'] as $error): ?>
                    <li><?= e((string)$error) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
        <?php unset($_SESSION['validation_errors']); ?>
    <?php endif; ?>

    <?php $action = 'save.php'; $buttonLabel = 'Save Dressing Record'; require __DIR__ . '/_form.php'; ?>
</main>
<?php require __DIR__ . '/../../../layouts/footer.php'; ?>
</div>
