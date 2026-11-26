<?php

declare(strict_types=1);

require_once __DIR__ . '/../../config/auth.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/helpers.php';
require_once __DIR__ . '/../../services/PermissionService.php';
require_once __DIR__ . '/../../services/UserService.php';
require_once __DIR__ . '/../../services/StaffProfileService.php';

$permissionService = new PermissionService($pdo);
$userService = new UserService($pdo);
$staffProfileService = new StaffProfileService($pdo);

if (!$permissionService->canViewStaffRecords($currentUser)) {
    securityFailure('Staff records access denied.', null, 'STAFF_RECORDS_ACCESS_DENIED');
}

function hrRequireEdit(PermissionService $permissionService, array $user): void
{
    if (!$permissionService->canEditStaffRecords($user)) {
        securityFailure('You do not have permission to edit staff records.', null, 'STAFF_RECORDS_EDIT_DENIED');
    }
}
