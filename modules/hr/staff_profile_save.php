<?php

declare(strict_types=1);

require __DIR__ . '/_bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.php');
    exit;
}

requireCsrfToken();
hrRequireEdit($permissionService, $currentUser);

$userId = (int)($_GET['id'] ?? $_POST['user_id'] ?? 0);
$targetUser = $userService->getUserById($userId);
if (!$targetUser) {
    http_response_code(404);
    exit('Staff member not found.');
}

$result = $staffProfileService->saveProfile($userId, $_POST, (int)$currentUser['id'], $_FILES);
if (!$result['success']) {
    $_SESSION['validation_errors'] = $result['errors'] ?? ['Unable to save staff profile.'];
    header('Location: staff_profile.php?id=' . $userId . '&edit=1');
    exit;
}

$_SESSION['success_message'] = 'Staff profile saved successfully.';
header('Location: staff_profile.php?id=' . $userId);
exit;
