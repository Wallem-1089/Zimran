<?php

declare(strict_types=1);

require __DIR__ . '/_bootstrap.php';

$canEdit = $permissionService->canEditStaffRecords($currentUser);
$users = $userService->getUsers([
    'search' => trim((string)($_GET['search'] ?? '')),
    'status' => trim((string)($_GET['status'] ?? '')),
]);

$pageTitle = 'Staff Management';
require __DIR__ . '/../../layouts/header.php';
require __DIR__ . '/../../layouts/sidebar.php';
?>
<main class="content">
    <?php require __DIR__ . '/../../layouts/navbar.php'; ?>
    <section class="card">
        <div class="page-header">
            <div>
                <h1><?= $currentUser['department_name'] === 'HR' ? 'Human Resources' : 'Staff Management' ?></h1>
                <p>Staff biodata, qualifications, appointments, and employment records.</p>
            </div>
            <div class="form-actions">
                <?php foreach ([
                    'attendance' => ['view_staff_attendance', 'Attendance'],
                    'leave' => ['approve_leave', 'Leave'],
                    'payroll' => ['manage_payroll_benefits', 'Payroll'],
                    'recruitment' => ['manage_recruitment', 'Recruitment'],
                    'training' => ['manage_training', 'Training'],
                    'appraisal' => ['manage_performance_appraisal', 'Appraisals'],
                    'discipline' => ['manage_discipline', 'Discipline'],
                    'budgets' => ['approve_budgets', 'Budgets'],
                    'promotion' => ['approve_staff_promotion', 'Promotions'],
                    'transfer' => ['approve_staff_transfer', 'Transfers'],
                ] as $module => [$permission, $label]): if ($permissionService->hasPermission($permission, $currentUser)): ?><a class="btn-secondary btn-sm" href="operations.php?module=<?= e($module) ?>"><?= e($label) ?></a><?php endif; endforeach; ?>
            </div>
        </div>
        <form method="get" class="form-actions">
            <input type="search" name="search" placeholder="Search employee, name, username, or department" value="<?= e((string)($_GET['search'] ?? '')) ?>">
            <select name="status">
                <option value="">All statuses</option>
                <option value="Active" <?= ($_GET['status'] ?? '') === 'Active' ? 'selected' : '' ?>>Active</option>
                <option value="Inactive" <?= ($_GET['status'] ?? '') === 'Inactive' ? 'selected' : '' ?>>Inactive</option>
            </select>
            <button class="btn-secondary" type="submit">Search</button>
        </form>
    </section>

    <section class="card">
        <div class="table-responsive">
            <table class="table">
                <thead><tr><th>Employee ID</th><th>Name</th><th>Role</th><th>Department</th><th>Status</th><th>Action</th></tr></thead>
                <tbody>
                <?php foreach ($users as $user): ?>
                    <tr>
                        <td><?= e((string)$user['employee_id']) ?></td>
                        <td><?= e(trim((string)$user['first_name'] . ' ' . (string)$user['last_name'])) ?></td>
                        <td><?= e((string)$user['role_name']) ?></td>
                        <td><?= e((string)$user['department_name']) ?></td>
                        <td><?= e((string)$user['status']) ?></td>
                        <td>
                            <a class="btn-secondary btn-sm" href="staff_profile.php?id=<?= (int)$user['id'] ?>">View</a>
                            <?php if ($canEdit): ?><a class="btn-primary btn-sm" href="staff_profile.php?id=<?= (int)$user['id'] ?>&edit=1">Edit</a><?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php if ($users === []): ?><p class="text-muted">No staff records found.</p><?php endif; ?>
    </section>
</main>
<?php require __DIR__ . '/../../layouts/footer.php'; ?>
