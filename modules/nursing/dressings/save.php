<?php

declare(strict_types=1);

require __DIR__ . '/_bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ../history.php');
    exit;
}

requireCsrfToken();

$visitId = (int)($_POST['visit_id'] ?? 0);
$visit = nursingRequireVisit($visitService, $visitId);
nursingRequireAccess($permissionService, $visit, $currentUser);

if (!$permissionService->canCreateNursing($visit, $currentUser)) {
    http_response_code(403);
    exit('Dressing record creation is denied.');
}

if ((int)($_POST['dressing_request_id'] ?? 0) <= 0) {
    http_response_code(403);
    exit('A doctor dressing request is required before Nursing can create a dressing record.');
}

$result = $dressingRecordService->create($_POST, $currentUser);
if (($result['success'] ?? false) === true) {
    $configuredResult = $configurableFormService->saveResponse(
        'dressing_record',
        (int)$visit['patient_id'],
        (int)$visit['id'],
        'Dressing Record',
        (int)$result['dressing_record_id'],
        $_POST,
        $currentUser
    );
    if (($configuredResult['success'] ?? false) !== true) {
        $_SESSION['validation_errors'] = $configuredResult['errors'] ?? ['Unable to save configured form fields.'];
        $_SESSION['old_configured_fields'] = $_POST['configured_fields'] ?? [];
        header('Location: edit.php?id=' . (int)$result['dressing_record_id']);
        exit;
    }
    $_SESSION['success_message'] = 'Dressing record saved.';
    header('Location: view.php?id=' . (int)$result['dressing_record_id']);
    exit;
}

$_SESSION['old_dressing_record'] = $_POST;
$_SESSION['old_configured_fields'] = $_POST['configured_fields'] ?? [];
dressingFlash($result, 'Dressing record saved.');
header('Location: create.php?visit=' . $visitId . (!empty($_POST['dressing_request_id']) ? '&request=' . (int)$_POST['dressing_request_id'] : ''));
exit;
