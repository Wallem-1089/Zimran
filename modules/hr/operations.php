<?php

declare(strict_types=1);

require __DIR__ . '/_bootstrap.php';

$definitions = [
    'attendance' => ['title' => 'Attendance and Duty Roster', 'permission' => 'view_staff_attendance', 'table' => 'hr_attendance_records', 'columns' => ['Date' => 'attendance_date', 'Staff' => 'user_id', 'Status' => 'status', 'Check in' => 'check_in', 'Check out' => 'check_out', 'Remarks' => 'remarks']],
    'leave' => ['title' => 'Leave Management', 'permission' => 'approve_leave', 'table' => 'hr_leave_requests', 'columns' => ['Staff' => 'user_id', 'Type' => 'leave_type', 'Start' => 'start_date', 'End' => 'end_date', 'Status' => 'status', 'Reason' => 'reason']],
    'payroll' => ['title' => 'Payroll and Benefits', 'permission' => 'manage_payroll_benefits', 'table' => 'hr_payroll_records', 'columns' => ['Staff' => 'user_id', 'Month' => 'payroll_month', 'Basic' => 'basic_salary', 'Allowances' => 'allowances', 'Deductions' => 'deductions', 'Net pay' => 'net_pay', 'Status' => 'status']],
    'recruitment' => ['title' => 'Recruitment', 'permission' => 'manage_recruitment', 'table' => 'hr_recruitment_applications', 'columns' => ['Applicant' => 'applicant_name', 'Position' => 'position_applied', 'Date' => 'application_date', 'Status' => 'status', 'Phone' => 'phone', 'Email' => 'email']],
    'training' => ['title' => 'Training', 'permission' => 'manage_training', 'table' => 'hr_training_events', 'columns' => ['Title' => 'title', 'Date' => 'training_date', 'Facilitator' => 'facilitator', 'Location' => 'location', 'Attendees' => 'attendees']],
    'appraisal' => ['title' => 'Performance Appraisal', 'permission' => 'manage_performance_appraisal', 'table' => 'hr_appraisals', 'columns' => ['Staff' => 'user_id', 'Period' => 'appraisal_period', 'Score' => 'score', 'Recommendation' => 'recommendation', 'Status' => 'status']],
    'discipline' => ['title' => 'Discipline and Complaints', 'permission' => 'manage_discipline', 'table' => 'hr_discipline_cases', 'columns' => ['Staff' => 'user_id', 'Type' => 'case_type', 'Incident' => 'incident_date', 'Action' => 'action_taken', 'Status' => 'status', 'Description' => 'description']],
    'budgets' => ['title' => 'Budget Approval', 'permission' => 'approve_budgets', 'table' => 'hr_budget_requests', 'columns' => ['Title' => 'title', 'Period' => 'budget_period', 'Amount' => 'amount', 'Status' => 'status', 'Justification' => 'justification']],
    'promotion' => ['title' => 'Staff Promotion Approval', 'permission' => 'approve_staff_promotion', 'table' => 'hr_staff_actions', 'columns' => ['Staff' => 'user_id', 'Type' => 'action_type', 'Proposed role' => 'proposed_role', 'Effective date' => 'effective_date', 'Status' => 'status', 'Reason' => 'reason']],
    'transfer' => ['title' => 'Staff Transfer Approval', 'permission' => 'approve_staff_transfer', 'table' => 'hr_staff_actions', 'columns' => ['Staff' => 'user_id', 'Type' => 'action_type', 'Proposed department' => 'proposed_department', 'Effective date' => 'effective_date', 'Status' => 'status', 'Reason' => 'reason']],
];

$module = (string)($_GET['module'] ?? 'attendance');
if (!isset($definitions[$module]) || !$permissionService->hasPermission($definitions[$module]['permission'], $currentUser)) {
    securityFailure('You do not have permission to access this HR module.', null, 'HR_MODULE_ACCESS_DENIED');
}
$definition = $definitions[$module];
$users = $userService->getUsers(['status' => 'Active']);
$message = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCsrfToken();
    $action = (string)($_POST['action'] ?? '');
    $id = (int)($_POST['id'] ?? 0);
    $status = trim((string)($_POST['status'] ?? ''));
    $allowedStatuses = ['Approved', 'Rejected', 'Paid', 'Selected', 'Shortlisted', 'Interviewed', 'Submitted', 'Resolved', 'Closed'];
    if ($action === 'status' && $id > 0 && in_array($status, $allowedStatuses, true)) {
        $stmt = $pdo->prepare("UPDATE {$definition['table']} SET status = ?, reviewed_by = ?, reviewed_at = NOW() WHERE id = ?");
        try { $stmt->execute([$status, (int)$currentUser['id'], $id]); $message = 'Record status updated.'; } catch (PDOException $e) { $message = 'This record does not support approval updates.'; }
    } elseif ($action === 'create') {
        $fields = [];
        $values = [];
        foreach ($definition['columns'] as $field) {
            if (in_array($field, ['id', 'status'], true)) continue;
            $value = trim((string)($_POST[$field] ?? ''));
            if ($field === 'user_id') $value = (string)(int)$value;
            if ($value !== '') { $fields[] = $field; $values[] = $value; }
        }
        if ($fields !== []) {
            $placeholders = implode(',', array_fill(0, count($fields), '?'));
            $stmt = $pdo->prepare('INSERT INTO ' . $definition['table'] . ' (' . implode(',', $fields) . ', recorded_by) VALUES (' . $placeholders . ', ?)');
            $stmt->execute([...$values, (int)$currentUser['id']]);
            $message = 'Record saved.';
        }
    }
}

$rows = $pdo->query('SELECT * FROM ' . $definition['table'] . ' ORDER BY id DESC LIMIT 200')->fetchAll();
$pageTitle = $definition['title'];
require __DIR__ . '/../../layouts/header.php';
require __DIR__ . '/../../layouts/sidebar.php';
?>
<main class="content">
    <?php require __DIR__ . '/../../layouts/navbar.php'; ?>
    <section class="card">
        <div class="page-header"><div><h1><?= e($definition['title']) ?></h1><p>Permission-controlled HR and management records.</p></div><a class="btn-secondary" href="index.php">Staff Management</a></div>
        <?php if ($message): ?><div class="alert alert-success"><?= e($message) ?></div><?php endif; ?>
        <nav class="form-actions" aria-label="HR modules">
            <?php foreach ($definitions as $key => $item): if ($permissionService->hasPermission($item['permission'], $currentUser)): ?><a class="btn-secondary btn-sm" href="operations.php?module=<?= e($key) ?>"><?= e($item['title']) ?></a><?php endif; endforeach; ?>
        </nav>
    </section>
    <section class="card">
        <h2>Add record</h2>
        <form method="post" class="form-grid"><?= csrfField() ?><input type="hidden" name="action" value="create">
            <?php foreach ($definition['columns'] as $label => $field): if ($field === 'status') continue; ?>
                <label><?= e($label) ?><?php if ($field === 'user_id'): ?><select name="user_id"><option value="">Select staff</option><?php foreach ($users as $staff): ?><option value="<?= (int)$staff['id'] ?>"><?= e(trim((string)$staff['first_name'].' '.(string)$staff['last_name'].' ('.(string)$staff['employee_id'].')')) ?></option><?php endforeach; ?></select><?php elseif (in_array($field, ['reason','description','justification','remarks','attendees'], true)): ?><textarea name="<?= e($field) ?>" rows="2"></textarea><?php else: ?><input name="<?= e($field) ?>" type="<?= str_contains($field, 'date') || $field === 'payroll_month' ? 'date' : 'text' ?>"><?php endif; ?></label>
            <?php endforeach; ?><div><button class="btn-primary" type="submit">Save record</button></div>
        </form>
    </section>
    <section class="card"><div class="table-responsive"><table class="table"><thead><tr><?php foreach ($definition['columns'] as $label => $field): ?><th><?= e($label) ?></th><?php endforeach; ?><th>Action</th></tr></thead><tbody>
    <?php foreach ($rows as $row): ?><tr><?php foreach ($definition['columns'] as $field): ?><td><?= e((string)($row[$field] ?? '')) ?></td><?php endforeach; ?><td><?php if (isset($row['status'])): ?><form method="post" class="form-actions"><?= csrfField() ?><input type="hidden" name="action" value="status"><input type="hidden" name="id" value="<?= (int)$row['id'] ?>"><select name="status"><option value="">Update status</option><?php foreach ($allowedStatuses as $value): ?><option value="<?= e($value) ?>"><?= e($value) ?></option><?php endforeach; ?></select><button class="btn-secondary btn-sm">Save</button></form><?php endif; ?></td></tr><?php endforeach; ?>
    </tbody></table></div><?php if ($rows === []): ?><p class="text-muted">No records found.</p><?php endif; ?></section>
</main>
<?php require __DIR__ . '/../../layouts/footer.php'; ?>
