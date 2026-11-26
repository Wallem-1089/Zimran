<?php

declare(strict_types=1);

require __DIR__ . '/_bootstrap.php';

$userId = (int)($_GET['id'] ?? 0);
$targetUser = $userService->getUserById($userId);
if (!$targetUser) {
    http_response_code(404);
    exit('Staff member not found.');
}

$canEdit = $permissionService->canEditStaffRecords($currentUser);
$isEditing = $canEdit && (string)($_GET['edit'] ?? '') === '1';
$loaded = $staffProfileService->getProfile($userId);
$profile = $loaded['profile'] !== [] ? $loaded['profile'] : $staffProfileService->defaultProfileFromUser($targetUser);
$education = $loaded['education'];
$professional = $loaded['professional'];

$value = static fn(string $field): string => (string)($profile[$field] ?? '');
$readonly = $isEditing ? '' : 'readonly';

$pageTitle = 'Staff Profile';
$successMessage = $_SESSION['success_message'] ?? null;
unset($_SESSION['success_message']);
require __DIR__ . '/../../layouts/header.php';
require __DIR__ . '/../../layouts/sidebar.php';
?>
<main class="content">
    <?php require __DIR__ . '/../../layouts/navbar.php'; ?>
    <section class="card">
        <div class="page-header">
            <div><h1>Staff Profile</h1><p><?= e(trim((string)$targetUser['first_name'] . ' ' . (string)$targetUser['last_name'])) ?> · <?= e((string)$targetUser['employee_id']) ?></p></div>
            <div class="form-actions"><a class="btn-secondary" href="index.php">Back to Staff</a><?php if ($canEdit && !$isEditing): ?><a class="btn-primary" href="staff_profile.php?id=<?= $userId ?>&edit=1">Edit Profile</a><?php endif; ?></div>
        </div>
        <?php if (!empty($_SESSION['validation_errors'])): ?><div class="alert alert-danger"><ul><?php foreach ((array)$_SESSION['validation_errors'] as $error): ?><li><?= e((string)$error) ?></li><?php endforeach; ?></ul></div><?php unset($_SESSION['validation_errors']); endif; ?>
        <?php if ($successMessage): ?><div class="alert alert-success"><?= e((string)$successMessage) ?></div><?php endif; ?>
        <?php if ($isEditing): ?><form method="post" action="staff_profile_save.php?id=<?= $userId ?>" enctype="multipart/form-data"><?= csrfField() ?><?php endif; ?>

        <h3>Personal Details</h3>
        <div class="form-grid">
            <label>Surname <input name="surname" value="<?= e($value('surname')) ?>" <?= $readonly ?>></label>
            <label>First Name <input name="first_name" value="<?= e($value('first_name')) ?>" <?= $readonly ?>></label>
            <label>Middle Name <input name="middle_name" value="<?= e($value('middle_name')) ?>" <?= $readonly ?>></label>
            <label>Title <input name="title" value="<?= e($value('title')) ?>" <?= $readonly ?>></label>
            <label>Gender <input name="gender" value="<?= e($value('gender')) ?>" <?= $readonly ?>></label>
            <label>Date of Birth <input type="date" name="date_of_birth" value="<?= e($value('date_of_birth')) ?>" <?= $readonly ?>></label>
            <label>Place of Birth <input name="place_of_birth" value="<?= e($value('place_of_birth')) ?>" <?= $readonly ?>></label>
            <label>Marital Status <input name="marital_status" value="<?= e($value('marital_status')) ?>" <?= $readonly ?>></label>
            <label>Home Town <input name="home_town" value="<?= e($value('home_town')) ?>" <?= $readonly ?>></label>
            <label>Phone No. <input name="phone_no" value="<?= e($value('phone_no')) ?>" <?= $readonly ?>></label>
            <label>Personal E-mail <input type="email" name="personal_email" value="<?= e($value('personal_email')) ?>" <?= $readonly ?>></label>
            <label>Religion <input name="religion" value="<?= e($value('religion')) ?>" <?= $readonly ?>></label>
            <label>National Identity Number <input name="national_identity_number" value="<?= e($value('national_identity_number')) ?>" <?= $readonly ?>></label>
        </div>
        <div class="form-grid"><label>Permanent Home Address <textarea name="permanent_home_address" rows="3" <?= $readonly ?>><?= e($value('permanent_home_address')) ?></textarea></label><label>Residential Address <textarea name="residential_address" rows="3" <?= $readonly ?>><?= e($value('residential_address')) ?></textarea></label></div>

        <h3>Employment Details</h3>
        <div class="form-grid">
            <label>Date of First Appointment <input type="date" name="first_appointment_date" value="<?= e($value('first_appointment_date')) ?>" <?= $readonly ?>></label>
            <label>First Appointment Salary Grade <input name="first_appointment_salary_grade" value="<?= e($value('first_appointment_salary_grade')) ?>" <?= $readonly ?>></label>
            <label>Employee No. <input name="employee_no" value="<?= e($value('employee_no') !== '' ? $value('employee_no') : (string)$targetUser['employee_id']) ?>" <?= $readonly ?>></label>
            <label>Official Email <input type="email" name="official_email" value="<?= e($value('official_email')) ?>" <?= $readonly ?>></label>
            <label>Salary Bank <input name="salary_bank" value="<?= e($value('salary_bank')) ?>" <?= $readonly ?>></label>
            <label>Salary Bank Account No. <input name="salary_bank_account_no" value="<?= e($value('salary_bank_account_no')) ?>" <?= $readonly ?>></label>
        </div>

        <h3>Educational Qualifications</h3>
        <div class="table-responsive"><table class="table"><thead><tr><th>School and Dates</th><th>Course</th><th>Certificate</th><th>Class</th><th>Year</th><th>Remarks</th></tr></thead><tbody>
            <?php foreach (array_pad($education, 0, []) as $index => $row): ?><tr><td><input name="education[<?= $index ?>][school_attended_with_dates]" value="<?= e((string)($row['school_attended_with_dates'] ?? '')) ?>" <?= $readonly ?>></td><td><input name="education[<?= $index ?>][course_of_study]" value="<?= e((string)($row['course_of_study'] ?? '')) ?>" <?= $readonly ?>></td><td><input name="education[<?= $index ?>][certificates_obtained]" value="<?= e((string)($row['certificates_obtained'] ?? '')) ?>" <?= $readonly ?>></td><td><input name="education[<?= $index ?>][class_of_degree]" value="<?= e((string)($row['class_of_degree'] ?? '')) ?>" <?= $readonly ?>></td><td><input name="education[<?= $index ?>][year_of_graduation]" value="<?= e((string)($row['year_of_graduation'] ?? '')) ?>" <?= $readonly ?>></td><td><input name="education[<?= $index ?>][remarks]" value="<?= e((string)($row['remarks'] ?? '')) ?>" <?= $readonly ?>></td></tr><?php endforeach; ?>
        </tbody></table></div>

        <h3>Professional Qualifications</h3>
        <div class="table-responsive"><table class="table"><thead><tr><th>Type</th><th>Certificate</th><th>License No.</th><th>Expiry</th><th>Year</th><th>Remarks</th></tr></thead><tbody>
            <?php foreach (array_pad($professional, 0, []) as $index => $row): ?><tr><td><input name="professional[<?= $index ?>][certification_type]" value="<?= e((string)($row['certification_type'] ?? '')) ?>" <?= $readonly ?>></td><td><input name="professional[<?= $index ?>][certificates]" value="<?= e((string)($row['certificates'] ?? '')) ?>" <?= $readonly ?>></td><td><input name="professional[<?= $index ?>][certification_license_no]" value="<?= e((string)($row['certification_license_no'] ?? '')) ?>" <?= $readonly ?>></td><td><input type="date" name="professional[<?= $index ?>][certification_expiration_date]" value="<?= e((string)($row['certification_expiration_date'] ?? '')) ?>" <?= $readonly ?>></td><td><input name="professional[<?= $index ?>][year_attained]" value="<?= e((string)($row['year_attained'] ?? '')) ?>" <?= $readonly ?>></td><td><input name="professional[<?= $index ?>][remarks]" value="<?= e((string)($row['remarks'] ?? '')) ?>" <?= $readonly ?>></td></tr><?php endforeach; ?>
        </tbody></table></div>

        <?php if ($isEditing): ?><div class="form-actions"><button class="btn-primary" type="submit">Save Staff Profile</button><a class="btn-secondary" href="staff_profile.php?id=<?= $userId ?>">Cancel</a></div></form><?php endif; ?>
    </section>
</main>
<?php require __DIR__ . '/../../layouts/footer.php'; ?>
