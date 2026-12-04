<?php

declare(strict_types=1);

require __DIR__ . '/_bootstrap.php';

$visitId = filter_input(INPUT_GET, 'visit', FILTER_VALIDATE_INT) ?: 0;
if ($visitId <= 0) {
    http_response_code(400);
    exit('Encounter is required.');
}

$visit = $visitService->getVisitById($visitId);
if (!$visit) {
    http_response_code(404);
    exit('Encounter not found.');
}
if (!$permissionService->canCreateBillingRequest($currentUser)) {
    http_response_code(403);
    exit('You are not allowed to request general services.');
}

$stmt = $pdo->query("SELECT id, item_code, item_name, unit_price
    FROM billable_items
    WHERE is_active = 1
      AND department_id IS NULL
      AND LOWER(item_code) LIKE 'gen-srv-%'
    ORDER BY item_name ASC, id ASC");
$items = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

$pageTitle = 'Request General Service';
$moduleStylesheet = '/modules/visits/assets/visits.css';
require __DIR__ . '/../../layouts/header.php';
require __DIR__ . '/../../layouts/sidebar.php';
?>
<div class="main-container">
<?php require __DIR__ . '/../../layouts/navbar.php'; ?>
<main class="content">
    <?php if (!empty($_SESSION['error_message'])): ?>
        <div class="alert-danger"><?= e((string)$_SESSION['error_message']) ?></div>
        <?php unset($_SESSION['error_message']); ?>
    <?php endif; ?>
    <div class="page-header">
        <div>
            <h1>Request General Service</h1>
            <p><?= e((string)$visit['visit_number']) ?> | <?= e(billingDisplayPatientName($visit)) ?></p>
        </div>
        <a class="btn-secondary" href="../visits/workspace.php?id=<?= (int)$visitId ?>&tab=consultation">Back to Consultation</a>
    </div>
    <div class="card">
        <p class="text-muted">These services are sent directly to Accounts for automatic charging. They are not clinical department worklist items.</p>
        <?php if ($items === []): ?>
            <div class="empty-state">No active general services are configured.</div>
        <?php else: ?>
            <form method="post" action="general_service_request_save.php" class="form-grid">
                <?= csrfField() ?>
                <input type="hidden" name="visit_id" value="<?= (int)$visitId ?>">
                <div class="form-group full-width">
                    <label for="general_service_item_id">General Service</label>
                    <input type="search" data-search-for="general_service_item_id" placeholder="Search service name or code" autocomplete="off">
                    <select id="general_service_item_id" name="general_service_item_id" required>
                        <option value="">Select a service</option>
                        <?php foreach ($items as $item): ?>
                            <option value="<?= (int)$item['id'] ?>">
                                <?= e((string)$item['item_code']) ?> — <?= e((string)$item['item_name']) ?>
                                (₦<?= e(number_format((float)$item['unit_price'], 2)) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="quantity">Quantity</label>
                    <input id="quantity" name="quantity" type="number" min="1" step="1" value="1" required>
                </div>
                <div class="form-group full-width">
                    <label for="description">Notes / reason</label>
                    <textarea id="description" name="description" rows="4" required placeholder="Describe why the service is required"></textarea>
                </div>
                <div class="form-actions">
                    <button class="btn-primary" type="submit">Send to Accounts</button>
                </div>
            </form>
        <?php endif; ?>
    </div>
</main>
<script>
(function () {
    var input = document.querySelector('[data-search-for="general_service_item_id"]');
    var select = document.getElementById('general_service_item_id');
    if (!input || !select) return;
    input.addEventListener('input', function () {
        var term = input.value.trim().toLowerCase();
        Array.prototype.forEach.call(select.options, function (option, index) {
            if (index === 0) return;
            var visible = term === '' || option.textContent.toLowerCase().indexOf(term) !== -1;
            option.hidden = !visible;
            option.disabled = !visible;
        });
    });
})();
</script>
<?php require __DIR__ . '/../../layouts/footer.php'; ?>
</div>
