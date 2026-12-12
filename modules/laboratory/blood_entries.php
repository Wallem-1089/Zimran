<?php
declare(strict_types=1);
require __DIR__ . '/_bootstrap.php';
if (!$bloodEntryTablesReady) { http_response_code(503); exit('Blood Entry tables are not available yet. Apply Migration 124.'); }
if (!$permissionService->hasPermission('view_blood_entries', $currentUser)) { http_response_code(403); exit('Blood Entry access denied.'); }
$entries = $laboratoryBloodEntryService->list(['search' => (string)($_GET['search'] ?? '')]);
$pageTitle = 'Blood Entry';
require __DIR__ . '/../../layouts/header.php'; require __DIR__ . '/../../layouts/sidebar.php';
?><div class="main-container"><?php require __DIR__ . '/../../layouts/navbar.php'; ?><main class="content">
<div class="page-header"><div><h1>Blood Entry</h1><p>Laboratory blood pack register and screening history.</p></div><div class="form-actions"><a class="btn-primary" href="blood_entry_create.php">New Blood Entry</a><a class="btn-secondary" href="index.php">Laboratory</a></div></div>
<form method="get" class="card"><div class="form-grid"><div class="form-group"><label for="search">Search</label><input id="search" name="search" value="<?= e((string)($_GET['search'] ?? '')) ?>" placeholder="Pack number, blood group, donor/source"></div></div><div class="form-actions"><button class="btn-primary" type="submit">Search</button><a class="btn-secondary" href="blood_entries.php">Reset</a></div></form>
<div class="card"><div class="table-responsive"><table class="table"><thead><tr><th>Pack Number</th><th>Blood Group</th><th>Donor / Source</th><th>Collection</th><th>Expiry</th><th>Quantity</th><th>Screening</th><th>Action</th></tr></thead><tbody>
<?php foreach ($entries as $entry): ?><tr><td><?= e((string)$entry['pack_number']) ?></td><td><?= e((string)$entry['blood_group']) ?></td><td><?= e((string)$entry['donor_source']) ?></td><td><?= e((string)$entry['collection_date']) ?></td><td><?= e((string)$entry['expiry_date']) ?></td><td><?= e(number_format((float)$entry['quantity'], 2)) ?></td><td>HIV: <?= e((string)$entry['hiv_result']) ?><br>HBV: <?= e((string)$entry['hepatitis_b_result']) ?><br>HCV: <?= e((string)$entry['hepatitis_c_result']) ?><br>Crossmatch: <?= e((string)$entry['crossmatch_result']) ?></td><td><a class="btn-secondary btn-sm" href="blood_entry_view.php?id=<?= (int)$entry['id'] ?>">View</a><?php if ($permissionService->hasPermission('edit_blood_entries', $currentUser)): ?> <a class="btn-secondary btn-sm" href="blood_entry_edit.php?id=<?= (int)$entry['id'] ?>">Edit</a><?php endif; ?></td></tr><?php endforeach; ?></tbody></table></div><?php if ($entries === []): ?><p class="text-muted">No blood entries found.</p><?php endif; ?></div>
</main><?php require __DIR__ . '/../../layouts/footer.php'; ?></div>
