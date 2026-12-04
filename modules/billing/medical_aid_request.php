<?php

declare(strict_types=1);

require __DIR__ . '/_bootstrap.php';

$visitId = filter_input(INPUT_GET, 'visit', FILTER_VALIDATE_INT) ?: 0;
$visit = $visitService->getVisitById($visitId);
if (!$visit) {
    http_response_code(404);
    exit('Encounter not found.');
}
if (!$permissionService->canCreateBillingRequest($currentUser)) {
    http_response_code(403);
    exit('You are not allowed to request medical aid.');
}

$stmt = $pdo->query("SELECT id, item_code, item_name, item_type, unit_price
    FROM billable_items
    WHERE is_active = 1
      AND description LIKE '%Medical Aid catalogue item%'
    ORDER BY item_name ASC, id ASC");
$items = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

$pageTitle = 'Request Medical Aid';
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
            <h1>Request Medical Aid</h1>
            <p><?= e((string)$visit['visit_number']) ?> | <?= e(billingDisplayPatientName($visit)) ?></p>
        </div>
        <a class="btn-secondary" href="../visits/workspace.php?id=<?= (int)$visitId ?>&tab=consultation">Back to Consultation</a>
    </div>
    <div class="card">
        <p class="text-muted">Select the medical-aid item(s) required. The request is sent to Accounts for automatic charging.</p>
        <?php if ($items === []): ?>
            <div class="empty-state">No medical-aid billable items are configured.</div>
        <?php else: ?>
            <form method="post" action="medical_aid_request_save.php" class="form-grid">
                <?= csrfField() ?>
                <input type="hidden" name="visit_id" value="<?= (int)$visitId ?>">
                <div class="form-group full-width">
                    <label for="medical_aid_item_id">Medical Aid Item</label>
                    <input type="search" data-search-for="medical_aid_item_id" placeholder="Search item name or code" autocomplete="off">
                    <select id="medical_aid_item_id" name="medical_aid_item_id" required>
                        <option value="">Select medical aid item</option>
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
                    <label for="description">Clinical notes / reason</label>
                    <textarea id="description" name="description" rows="4" required placeholder="Describe why the medical aid is required"></textarea>
                </div>
                <div class="form-actions">
                    <button class="btn-primary" type="submit">Send Medical Aid to Accounts</button>
                </div>
            </form>
        <?php endif; ?>
    </div>
</main>
<script>
(function () {
    var input = document.querySelector('[data-search-for="medical_aid_item_id"]');
    var select = document.getElementById('medical_aid_item_id');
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
