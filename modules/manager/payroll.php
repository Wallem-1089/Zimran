<?php

declare(strict_types=1);

require_once __DIR__ . '/../../config/auth.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/helpers.php';
require_once __DIR__ . '/../../services/PermissionService.php';

$permissionService = new PermissionService($pdo);
if (!$permissionService->isAdministrator($currentUser)
    && !$permissionService->hasPermission('view_manager_payroll', $currentUser)
) {
    http_response_code(403);
    exit('You are not allowed to view Manager payroll.');
}

$columnCheck = $pdo->prepare(
    'SELECT COUNT(*) FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = \'staff_profiles\' AND COLUMN_NAME = \'salary\''
);
$columnCheck->execute();
if ((int)$columnCheck->fetchColumn() === 0) {
    http_response_code(503);
    exit('Staff salary is not available yet. Apply Migration 108.');
}

$departmentId = (int)($_GET['department_id'] ?? 0);
$search = trim((string)($_GET['search'] ?? ''));
$departments = $pdo->query(
    'SELECT id, department_name FROM departments WHERE is_active = 1 ORDER BY department_name'
)->fetchAll(PDO::FETCH_ASSOC);

$where = ["u.status = 'Active'"];
$params = [];
if ($departmentId > 0) {
    $where[] = 'u.department_id = :department_id';
    $params[':department_id'] = $departmentId;
}
if ($search !== '') {
    $where[] = '(u.employee_id LIKE :search_employee
        OR sp.employee_no LIKE :search_staff
        OR CONCAT(u.first_name, " ", u.last_name) LIKE :search_name
        OR d.department_name LIKE :search_department)';
    $like = '%' . $search . '%';
    $params[':search_employee'] = $like;
    $params[':search_staff'] = $like;
    $params[':search_name'] = $like;
    $params[':search_department'] = $like;
}

$stmt = $pdo->prepare(
    'SELECT u.id AS user_id,
            COALESCE(NULLIF(sp.employee_no, \'\'), u.employee_id) AS staff_id,
            TRIM(CONCAT(
                COALESCE(NULLIF(sp.surname, \'\'), u.last_name), \' \',
                COALESCE(NULLIF(sp.first_name, \'\'), u.first_name), \' \',
                COALESCE(sp.middle_name, \'\')
            )) AS staff_name,
            d.department_name,
            COALESCE(sp.salary, 0) AS salary
     FROM users u
     LEFT JOIN staff_profiles sp ON sp.user_id = u.id
     LEFT JOIN departments d ON d.id = u.department_id
     WHERE ' . implode(' AND ', $where) . '
     ORDER BY d.department_name, staff_name'
);
$stmt->execute($params);
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
$totalSalary = array_sum(array_map(static fn (array $row): float => (float)$row['salary'], $rows));

$pageTitle = 'Manager Payroll';
$moduleStylesheet = '/modules/visits/assets/visits.css';
require __DIR__ . '/../../layouts/header.php';
require __DIR__ . '/../../layouts/sidebar.php';
?>
<main class="content">
    <?php require __DIR__ . '/../../layouts/navbar.php'; ?>
    <section class="card">
        <div class="page-header">
            <div>
                <h1>Manager Payroll</h1>
                <p>Staff salary register for payroll review and printing.</p>
            </div>
            <div class="form-actions no-print">
                <button class="btn-secondary" type="button" onclick="window.print()">Print Payroll</button>
                <a class="btn-secondary" href="<?= e($_SERVER['PHP_SELF']) ?>">Reset</a>
            </div>
        </div>
        <form method="get" class="form-grid no-print">
            <label>Search staff
                <input type="search" name="search" value="<?= e($search) ?>" placeholder="Name, staff ID, or department">
            </label>
            <label>Department
                <select name="department_id">
                    <option value="0">All departments</option>
                    <?php foreach ($departments as $department): ?>
                        <option value="<?= (int)$department['id'] ?>" <?= $departmentId === (int)$department['id'] ? 'selected' : '' ?>><?= e((string)$department['department_name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <div><button class="btn-primary" type="submit">Filter Payroll</button></div>
        </form>
    </section>

    <section class="card">
        <div class="section-header">
            <div><h2>Payroll Register</h2><p class="text-muted">Staff: <?= count($rows) ?></p></div>
        </div>
        <?php if ($rows === []): ?>
            <p class="text-muted">No active staff records found.</p>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table">
                    <thead><tr><th>S/N</th><th>Staff Name</th><th>Department</th><th>Salary</th><th>Staff ID</th></tr></thead>
                    <tbody>
                    <?php foreach ($rows as $index => $row): ?>
                        <tr>
                            <td><?= $index + 1 ?></td>
                            <td><?= e((string)$row['staff_name']) ?></td>
                            <td><?= e((string)($row['department_name'] ?? 'Unassigned')) ?></td>
                            <td><?= e(number_format((float)$row['salary'], 2)) ?></td>
                            <td><?= e((string)$row['staff_id']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                    <tfoot><tr><th colspan="3">Total Salary</th><th><?= e(number_format($totalSalary, 2)) ?></th><th></th></tr></tfoot>
                </table>
            </div>
        <?php endif; ?>
    </section>
</main>
<?php require __DIR__ . '/../../layouts/footer.php'; ?>
