<?php
declare(strict_types=1);
require __DIR__ . '/_bootstrap.php';
$visitId = filter_input(INPUT_GET, 'visit', FILTER_VALIDATE_INT) ?: 0;
$visit = consultationRequireVisit($visitService, $visitId);
consultationRequireAccess($permissionService, $visit, $currentUser);
if (!$dressingRequestService || !$permissionService->hasPermission('create_dressing_request', $currentUser)) { http_response_code(403); exit('Dressing request access denied.'); }
$pageTitle = 'Request Dressing from Nursing';
require __DIR__ . '/../../layouts/header.php'; require __DIR__ . '/../../layouts/sidebar.php';
?>
<div class="main-container"><?php require __DIR__ . '/../../layouts/navbar.php'; ?><main class="content">
    <div class="page-header"><div><h1>Request Dressing from Nursing</h1><p><?= e((string)$visit['visit_number']) ?></p></div><a class="btn-secondary" href="view.php?visit=<?= (int)$visitId ?>">Back to Consultation</a></div>
    <?php if (isset($_SESSION['validation_errors'])): ?><div class="alert-danger"><?= e(implode(' ', (array)$_SESSION['validation_errors'])) ?></div><?php unset($_SESSION['validation_errors']); endif; ?>
    <div class="card"><p>Nursing will receive this request after Accounts clears the <strong>BIO DRESS</strong> service charge of <strong>₦18,000.00</strong>.</p>
    <form method="post" action="dressing_request_save.php" class="form-grid"><?= csrfField() ?><input type="hidden" name="visit_id" value="<?= (int)$visitId ?>">
        <div class="form-group"><label for="wound_site">Wound site / dressing reason</label><input id="wound_site" name="wound_site" maxlength="255" required></div>
        <div class="form-group"><label for="priority">Priority</label><select id="priority" name="priority"><option>Routine</option><option>Urgent</option></select></div>
        <div class="form-group form-group-full"><label for="request_notes">Clinical notes for Nursing</label><textarea id="request_notes" name="request_notes" rows="5"></textarea></div>
        <div class="form-actions"><button class="btn-primary" type="submit">Send Dressing Request to Accounts and Nursing</button></div>
    </form></div>
</main><?php require __DIR__ . '/../../layouts/footer.php'; ?></div>
