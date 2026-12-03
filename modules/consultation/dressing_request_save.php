<?php
declare(strict_types=1);
require __DIR__ . '/_bootstrap.php'; requireCsrfToken();
$visitId = (int)($_POST['visit_id'] ?? 0);
$visit = consultationRequireVisit($visitService, $visitId);
consultationRequireAccess($permissionService, $visit, $currentUser);
$result = $dressingRequestService?->create($_POST, $currentUser) ?? ['success'=>false,'errors'=>['Dressing workflow is not installed.']];
if (($result['success'] ?? false) === true) { $_SESSION['success_message'] = 'Dressing request sent to Accounts and Nursing.'; header('Location: view.php?visit='.$visitId); exit; }
$_SESSION['validation_errors'] = $result['errors'] ?? ['Unable to create dressing request.']; header('Location: dressing_request.php?visit='.$visitId); exit;
