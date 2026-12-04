<?php
declare(strict_types=1);
require __DIR__ . '/_bootstrap.php'; requireCsrfToken();
$visitId = (int)($_POST['visit_id'] ?? 0);
$visit = consultationRequireVisit($visitService, $visitId);
consultationRequireAccess($permissionService, $visit, $currentUser);
$result = $dressingRequestService?->create($_POST, $currentUser) ?? ['success'=>false,'errors'=>['Dressing workflow is not installed.']];
if (($result['success'] ?? false) === true) {
    $_SESSION['success_message'] = 'Dressing request sent to Accounts and Nursing.';
    // A dressing request can be opened from the workspace before a
    // consultation record exists. Return to the correct context in either
    // case instead of sending the user to a non-existent consultation.
    $consultation = $consultationService->getByVisit($visitId);
    header('Location: ' . ($consultation
        ? 'view.php?id=' . (int)$consultation['id']
        : '../visits/workspace.php?id=' . $visitId . '&tab=consultation'));
    exit;
}
$_SESSION['validation_errors'] = $result['errors'] ?? ['Unable to create dressing request.']; header('Location: dressing_request.php?visit='.$visitId); exit;
