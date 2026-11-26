<?php

declare(strict_types=1);

require __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/../../services/ClinicalBillingGateService.php';

$requestId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT) ?: 0;
if (!$requestId) {
    header('Location: index.php');
    exit;
}

if (!$laboratoryTablesReady) {
    http_response_code(503);
    exit('Laboratory tables are not available yet. Apply Migration 025 to enable this section.');
}

$request = $laboratoryService->getRequestById($requestId, $currentUser);
if (!$request) {
    http_response_code(404);
    exit('Laboratory request not found.');
}

$visit = laboratoryRequireVisit($visitService, (int)$request['visit_id']);
$patient = $patientService->getPatientById((int)$request['patient_id']);
if (!$patient) {
    http_response_code(404);
    exit('Patient not found.');
}

$result = $laboratoryService->getResult($requestId, $currentUser);
$resultTemplate = LaboratoryResultTemplateService::forBillableItem($request['billable_item_code'] ?? null, $request['billable_item_name'] ?? null);
$structuredValues = [];
if ($result && !empty($result['structured_result'])) {
    $decoded = json_decode((string)$result['structured_result'], true);
    $structuredValues = is_array($decoded) ? $decoded : [];
}
$diagnosticAttachments = $diagnosticAttachmentService->listForSource('Laboratory', $requestId, $currentUser);
$billingGate = new ClinicalBillingGateService($pdo);
$billingClearance = $billingGate->status('Laboratory', $requestId, (int)$request['visit_id'], $currentUser);
$billingCleared = (bool)($billingClearance['cleared'] ?? false);
$canCancelForBilling = $billingGate->cancellationErrors('Laboratory', $requestId, (int)$request['visit_id'], $currentUser) === [];
$canProcess = $permissionService->canProcessLaboratoryRequest($visit, $currentUser);
$canEnter = $permissionService->canEnterLaboratoryResult($visit, $currentUser);
$canEdit = $permissionService->canEditLaboratoryResult($visit, $currentUser);
$canComplete = $permissionService->canCompleteLaboratoryRequest($visit, $currentUser);
$isClosed = in_array((string)($visit['visit_status'] ?? ''), ['Completed', 'Cancelled'], true);
$isRequestClosed = in_array((string)($request['status'] ?? ''), ['Completed', 'Cancelled'], true);

$pageTitle = 'Laboratory Request';
$moduleStylesheet = '/modules/visits/assets/visits.css';

require __DIR__ . '/../../layouts/header.php';
require __DIR__ . '/../../layouts/sidebar.php';
?>
<div class="main-container">
<?php require __DIR__ . '/../../layouts/navbar.php'; ?>
<main class="content">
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
    <?php if (isset($_SESSION['success_message'])): ?>
        <div class="alert-success"><?= e((string)$_SESSION['success_message']) ?></div>
        <?php unset($_SESSION['success_message']); ?>
    <?php endif; ?>
    <div class="page-header">
        <div>
            <h1>Laboratory Request #<?= (int)$request['id'] ?></h1>
            <p><?= e((string)($request['visit_number'] ?? ('Encounter #' . (int)$request['visit_id']))) ?></p>
        </div>
        <div class="form-actions">
            <button class="btn-secondary" type="button" onclick="window.print()">Print Lab Result</button>
            <?php if ($permissionService->canViewLaboratoryWorklist($currentUser)): ?>
                <a class="btn-secondary" href="index.php">Worklist</a>
            <?php endif; ?>
            <a class="btn-secondary" href="<?= e(laboratoryBackToWorkspace((int)$request['visit_id'])) ?>">Workspace</a>
            <a class="btn-secondary" href="history.php?visit=<?= (int)$request['visit_id'] ?>">History</a>
            <?php if (!$isClosed && $permissionService->canCreateBillingRequest($currentUser)): ?>
                <a class="btn-secondary" href="../billing/request_create.php?visit=<?= (int)$request['visit_id'] ?>&source_module=Laboratory&source_record_id=<?= (int)$request['id'] ?>&description=<?= urlencode('Laboratory: ' . (string)($request['tests_requested'] ?? '')) ?>">Request Billing</a>
            <?php endif; ?>
        </div>
    </div>

    <div class="card">
        <div class="summary-grid">
            <div class="summary-item"><span class="summary-label">Patient</span> <span class="summary-value"><?= e((string)($request['patient_name'] ?? '-')) ?></span></div>
            <div class="summary-item"><span class="summary-label">Hospital Number</span> <span class="summary-value"><?= e((string)($request['hospital_number'] ?? '-')) ?></span></div>
            <div class="summary-item"><span class="summary-label">Source</span> <span class="summary-value"><?= e((string)$request['request_source']) ?></span></div>
            <div class="summary-item"><span class="summary-label">Priority</span> <span class="summary-value"><?= e((string)$request['priority']) ?></span></div>
            <div class="summary-item"><span class="summary-label">Status</span> <span class="summary-value"><?= e((string)$request['status']) ?></span></div>
            <div class="summary-item"><span class="summary-label">Accounts Clearance</span> <span class="summary-value"><?= e((string)($billingClearance['label'] ?? 'Unknown')) ?></span></div>
            <div class="summary-item"><span class="summary-label">Requested By</span> <span class="summary-value"><?= e((string)($request['requested_by_name'] ?? '-')) ?></span></div>
            <div class="summary-item"><span class="summary-label">Requested</span> <span class="summary-value"><?= e((string)($request['created_at'] ?? '-')) ?></span></div>
            <div class="summary-item"><span class="summary-label">Department</span> <span class="summary-value"><?= e((string)($request['department_name'] ?? '-')) ?></span></div>
            <div class="summary-item"><span class="summary-label">Billable Items</span> <span class="summary-value">
                <?php if (!empty($request['billable_items_display'])): ?>
                    <?= e((string)$request['billable_items_display']) ?>
                <?php elseif (!empty($request['billable_item_name'])): ?>
                    <?= e(trim((string)($request['billable_item_code'] ?? '') . ' - ' . (string)$request['billable_item_name'])) ?>
                    (₦<?= e(number_format((float)($request['billable_item_price'] ?? 0), 2)) ?>)
                <?php else: ?>
                    <span class="text-muted">Not selected</span>
                <?php endif; ?>
            </span></div>
            <div class="summary-item"><span class="summary-label">Test Requested</span> <span class="summary-value"><?php if (trim((string)($request['tests_requested'] ?? '')) !== ''): ?><?php hmsRenderNarrative((string)$request['tests_requested']); ?><?php elseif (!empty($request['requested_test_display'])): ?><?= e((string)$request['requested_test_display']) ?><?php else: ?>-<?php endif; ?></span></div>
        </div>
    </div>

    <div class="card">
        <h3>Tests Requested</h3>
        <?php if (trim((string)($request['tests_requested'] ?? '')) !== ''): ?>
            <p><?php hmsRenderNarrative((string)$request['tests_requested']); ?></p>
        <?php elseif (trim((string)($request['billable_item_name'] ?? '')) !== ''): ?>
            <p><?= e((string)$request['billable_item_name']) ?></p>
        <?php else: ?>
            <p class="text-muted">No test specified.</p>
        <?php endif; ?>
    </div>

    <div class="card">
        <h3>Clinical Information</h3>
        <?php if (trim((string)($request['clinical_information'] ?? '')) === ''): ?>
            <p class="text-muted">No clinical information recorded.</p>
        <?php else: ?>
            <p><?php hmsRenderNarrative((string)$request['clinical_information']); ?></p>
        <?php endif; ?>
    </div>

    <div class="card">
        <div class="form-actions">
            <?php if (!$billingCleared): ?>
                <p class="text-muted">Awaiting Accounts clearance before Laboratory can start, enter result, or complete this request.</p>
            <?php endif; ?>
            <?php if ($billingCleared && !$isClosed && !$isRequestClosed && ($canEnter || $canEdit)): ?>
                <a class="btn-primary" href="result.php?id=<?= (int)$request['id'] ?>"><?= $result ? 'Edit Result' : 'Enter Result' ?></a>
            <?php endif; ?>
            <?php if ($billingCleared && !$isClosed && !$isRequestClosed && $canComplete): ?>
                <form method="post" action="complete.php">
                    <?= csrfField() ?>
                    <input type="hidden" name="id" value="<?= (int)$request['id'] ?>">
                    <button type="submit" class="btn-secondary">Complete</button>
                </form>
            <?php endif; ?>
            <?php if ($canCancelForBilling && !$isClosed && !$isRequestClosed && $canProcess && (string)$request['status'] !== 'Completed'): ?>
                <form method="post" action="cancel.php" onsubmit="return confirm('Cancel this laboratory request?');">
                    <?= csrfField() ?>
                    <input type="hidden" name="id" value="<?= (int)$request['id'] ?>">
                    <button type="submit" class="btn-danger">Cancel</button>
                </form>
            <?php endif; ?>
        </div>
    </div>

    <div class="card">
        <h3>Result</h3>
        <?php if (!$result || trim((string)($result['result'] ?? '')) === ''): ?>
            <p class="text-muted">No laboratory result recorded.</p>
        <?php else: ?>
            <div class="summary-grid">
                <div class="summary-item"><span class="summary-label">Sample Taken</span> <span class="summary-value"><?php hmsRenderNarrative((string)($result['sample_taken'] ?? '-')); ?></span></div>
                <div class="summary-item"><span class="summary-label">Findings</span> <span class="summary-value"><?php hmsRenderNarrative((string)($result['findings'] ?? '-')); ?></span></div>
                <div class="summary-item"><span class="summary-label">Performed By</span> <span class="summary-value"><?= e((string)($result['performed_by_name'] ?? '-')) ?></span></div>
                <div class="summary-item"><span class="summary-label">Completed By</span> <span class="summary-value"><?= e((string)($result['completed_by_name'] ?? '-')) ?></span></div>
                <div class="summary-item"><span class="summary-label">Completed At</span> <span class="summary-value"><?= e((string)($result['result_completed_at'] ?? '-')) ?></span></div>
            </div>
            <?php if (trim((string)($result['sample_taken'] ?? '')) !== ''): ?>
                <h4>Sample Taken</h4>
                <p><?php hmsRenderNarrative((string)$result['sample_taken']); ?></p>
            <?php endif; ?>
            <?php if (trim((string)($result['findings'] ?? '')) !== ''): ?>
                <h4>Findings</h4>
                <p><?php hmsRenderNarrative((string)$result['findings']); ?></p>
            <?php endif; ?>
            <h4>Result</h4>
            <p><?php hmsRenderNarrative((string)$result['result']); ?></p>
            <h4>Interpretation</h4>
            <?php if (trim((string)($result['interpretation'] ?? '')) === ''): ?>
                <p class="text-muted">No interpretation recorded.</p>
            <?php else: ?>
                <p><?php hmsRenderNarrative((string)$result['interpretation']); ?></p>
            <?php endif; ?>
            <?php if ($resultTemplate && $structuredValues !== []): ?>
                <h4><?= e($resultTemplate['title']) ?> Fields</h4>
                <div class="table-responsive"><table class="summary-table"><thead><tr><th>Parameter</th><th>Result</th><th>Unit</th><th>Reference</th></tr></thead><tbody>
                <?php foreach ($resultTemplate['fields'] as $field): ?><tr><td><?= e($field['label']) ?></td><td><?= nl2br(e((string)($structuredValues[$field['key']] ?? ''))) ?></td><td><?= e($field['unit']) ?></td><td><?= e((string)($field['reference'] ?? '')) ?></td></tr><?php endforeach; ?>
                </tbody></table></div>
            <?php endif; ?>
        <?php endif; ?>
    </div>
    <?php if ($diagnosticAttachments !== []): ?>
        <div class="card">
            <h3>Uploaded Attachments</h3>
            <div class="table-responsive">
                <table class="summary-table">
                    <thead>
                        <tr>
                            <th>File</th>
                            <th>Uploaded By</th>
                            <th>Uploaded At</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($diagnosticAttachments as $attachment): ?>
                            <tr>
                                <td><?= e((string)$attachment['original_filename']) ?></td>
                                <td><?= e((string)($attachment['uploaded_by_name'] ?? '-')) ?></td>
                                <td><?= e((string)($attachment['uploaded_at'] ?? '-')) ?></td>
                                <td><a class="btn-secondary btn-sm" href="../diagnostic_attachments/download.php?id=<?= (int)$attachment['id'] ?>" target="_blank" rel="noopener">Open</a></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>
    <?php if ($result && trim((string)($result['result'] ?? '')) !== ''): ?>
        <div class="card whatsapp-handoff-card">
            <div class="whatsapp-handoff-header">
                <div>
                    <h3>Send Result via WhatsApp</h3>
                    <p class="text-muted">Opens WhatsApp with a safe message. Select files below, then attach them manually in WhatsApp.</p>
                </div>
                <span class="whatsapp-pill">Patient handoff</span>
            </div>
            <form class="whatsapp-handoff-form" method="post" action="../patient_communications/whatsapp_handoff.php" target="_blank">
                <?= csrfField() ?>
                <input type="hidden" name="source_type" value="laboratory_result">
                <input type="hidden" name="source_id" value="<?= (int)$request['id'] ?>">
                <input type="hidden" name="return_url" value="../laboratory/view.php?id=<?= (int)$request['id'] ?>">
                <?php if ($diagnosticAttachments !== []): ?>
                    <div class="form-group">
                        <label>Attachments to send</label>
                        <?php foreach ($diagnosticAttachments as $attachment): ?>
                            <label class="inline-check">
                                <input type="checkbox" name="attachment_ids[]" value="<?= (int)$attachment['id'] ?>">
                                <?= e((string)$attachment['original_filename']) ?>
                            </label>
                        <?php endforeach; ?>
                        <small class="text-muted">Selected files are listed in the WhatsApp message for manual attachment.</small>
                    </div>
                <?php endif; ?>
                <label class="inline-check whatsapp-consent">
                    <input type="checkbox" name="patient_consent_confirmed" value="1" required>
                    Patient consent confirmed
                </label>
                <button class="btn-whatsapp" type="submit">Send via WhatsApp</button>
            </form>
        </div>
    <?php endif; ?>
</main>
<?php require __DIR__ . '/../../layouts/footer.php'; ?>
</div>
