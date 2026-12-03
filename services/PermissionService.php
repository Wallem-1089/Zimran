<?php

declare(strict_types=1);

require_once __DIR__ . '/SettingsService.php';

class PermissionService
{
    private PDO $pdo;
    private SettingsService $settingsService;

    public function __construct(PDO $pdo, ?SettingsService $settingsService = null)
    {
        $this->pdo = $pdo;
        $this->settingsService = $settingsService ?? new SettingsService($pdo);
    }

    public function hasPermission(
        string $permission,
        ?array $user = null
    ): bool {
        $user = $user ?? $this->currentUser();

        if (!$user) {
            return false;
        }

        if ($this->isAdministrator($user)) {
            return true;
        }

        $databasePermission = $this->databasePermissionResult(
            $permission,
            $user
        );

        if ($databasePermission !== null) {
            return $databasePermission;
        }

        if ($this->isAdministrationUser($user)
            && in_array($permission, [
                'view_encounter',
                'manage_users',
                'edit_user_accounts',
                'reset_user_passwords',
                'manage_roles',
                'manage_permissions',
                'manage_settings',
            ], true)
        ) {
            return true;
        }

        $role = (string)($user['role_name'] ?? '');
        $department = (string)($user['department_name'] ?? '');

        return match ($permission) {
            'view_encounter' => true,
            'delete_patient' => false,
            'register_patient' => $role === 'System Administrator'
                || $role === 'Receptionist'
                || $role === 'Records Officer'
                || in_array($department, ['Administrator', 'Reception', 'Records'], true),
            'create_encounter' => in_array(
                $role,
                ['Receptionist', 'Records Officer', 'Nurse'],
                true
            ) || in_array(
                $department,
                ['Reception', 'Records', 'Nursing'],
                true
            ),
            'transfer_encounter' => $department !== '',
            'receive_encounter' => $department !== '',
            'reopen_encounter' => $role === 'Records Officer',
            'assign_doctor' => $role === 'Doctor'
                || $department === 'Doctor',
            'change_encounter_status' => $department !== '',
            'edit_encounter' => $department !== '',
            'manage_users', 'edit_user_accounts', 'reset_user_passwords', 'manage_roles', 'manage_permissions', 'manage_settings',
            'manage_configurable_forms', 'view_configurable_form_responses' => $this->isAdministrationUser($user),
            'manage_family_cards' => in_array($role, ['System Administrator', 'Records Officer', 'Receptionist'], true)
                || in_array($department, ['Administrator', 'Records', 'Reception'], true),
            'view_medical_record' => in_array(
                $role,
                ['Records Officer', 'Doctor', 'Nurse', 'Laboratory Scientist', 'Radiographer', 'ECG Technician', 'Plaster Technician', 'POP Technician', 'Physiotherapist', 'Theatre Staff', 'Pharmacist', 'Receptionist'],
                true
            ) || in_array($department, ['Records', 'Reception', 'Doctor', 'Nursing', 'Laboratory', 'X-Ray', 'Radiology', 'ECG', 'Plaster', 'POP', 'Physiotherapy', 'Theatre', 'Pharmacy'], true),
            'view_patient_identifiers' => in_array(
                $role,
                ['Records Officer', 'Doctor', 'Nurse', 'Receptionist'],
                true
            ) || in_array($department, ['Records', 'Reception'], true),
            'manage_patient_identifiers' => $role === 'Records Officer'
                || in_array($department, ['Records', 'Reception'], true),
            'verify_patient_identifiers' => $role === 'Records Officer'
                || $department === 'Records',
            'view_duplicate_candidates' => $role === 'Records Officer'
                || in_array($department, ['Records', 'Reception'], true),
            'review_duplicate_candidates' => $role === 'Records Officer'
                || $department === 'Records',
            'view_clinical_safety' => in_array(
                $role,
                ['Records Officer','Receptionist','Doctor','Nurse','Laboratory Scientist','Pharmacist','Physiotherapist','Radiographer','ECG Technician','Plaster Technician', 'POP Technician','Theatre Staff'],
                true
            ),
            'record_allergies', 'update_allergies',
            'verify_allergies', 'manage_clinical_alerts' => in_array(
                $role,
                ['Doctor', 'Nurse'],
                true
            ),
            'resolve_allergies', 'view_confidential_alerts' => $role === 'Doctor',
            'view_clinical_safety_history' => in_array(
                $role,
                ['Records Officer', 'Doctor', 'Nurse'],
                true
            ),
            'view_clinical_notes', 'create_patient_notes',
            'create_encounter_notes', 'edit_own_note_drafts',
            'view_note_history' => in_array(
                $role,
                ['Records Officer', 'Doctor', 'Nurse'],
                true
            ),
            'edit_any_note_draft', 'approve_note_amendments' => $role === 'Records Officer',
            'sign_clinical_notes' => $role === 'Doctor',
            'amend_signed_notes', 'mark_note_entered_in_error',
            'view_confidential_notes' => in_array($role, ['Records Officer', 'Doctor'], true),
            'view_vital_signs' => in_array(
                $role,
                ['Records Officer', 'Doctor', 'Emergency Doctor', 'Nurse', 'Emergency Nurse', 'Triage Nurse', 'Laboratory Scientist', 'Radiographer', 'ECG Technician', 'Plaster Technician', 'POP Technician', 'Physiotherapist', 'Theatre Staff', 'Pharmacist'],
                true
            ) || in_array($department, ['Records', 'Doctor', 'Emergency', 'Nursing', 'Laboratory', 'X-Ray', 'Radiology', 'ECG', 'Plaster', 'POP', 'Physiotherapy', 'Theatre', 'Pharmacy'], true),
            'create_vital_signs', 'edit_vital_signs' => in_array(
                $role,
                ['Doctor', 'Emergency Doctor', 'Nurse', 'Emergency Nurse', 'Triage Nurse'],
                true
            ) || in_array($department, ['Doctor', 'Emergency', 'Nursing'], true),
            'view_nursing' => in_array(
                $role,
                ['Records Officer', 'Doctor', 'Emergency Doctor', 'Nurse', 'Emergency Nurse', 'Triage Nurse', 'Laboratory Scientist', 'Radiographer', 'ECG Technician', 'Plaster Technician', 'POP Technician', 'Physiotherapist', 'Theatre Staff', 'Pharmacist'],
                true
            ) || in_array($department, ['Records', 'Doctor', 'Emergency', 'Nursing', 'Laboratory', 'X-Ray', 'Radiology', 'ECG', 'Plaster', 'POP', 'Physiotherapy', 'Theatre', 'Pharmacy'], true),
            'create_nursing', 'edit_nursing', 'complete_nursing' => $role === 'Nurse',
            'view_laboratory' => in_array(
                $role,
                ['Records Officer', 'Doctor', 'Nurse', 'Laboratory Scientist', 'Radiographer', 'ECG Technician', 'Plaster Technician', 'POP Technician', 'Physiotherapist', 'Theatre Staff', 'Pharmacist'],
                true
            ) || in_array($department, ['Records', 'Doctor', 'Nursing', 'Laboratory', 'X-Ray', 'Radiology', 'ECG', 'Plaster', 'POP', 'Physiotherapy', 'Theatre', 'Pharmacy'], true),
            'create_laboratory_request' => in_array(
                $role,
                ['Doctor', 'Emergency Doctor', 'Laboratory Scientist'],
                true
            ),
            'process_laboratory_request', 'enter_laboratory_result',
            'edit_laboratory_result', 'complete_laboratory_request' => $role === 'Laboratory Scientist',
            'view_radiology' => in_array(
                $role,
                ['Records Officer', 'Doctor', 'Emergency Doctor', 'Nurse', 'Emergency Nurse', 'Triage Nurse', 'Laboratory Scientist', 'Radiographer', 'ECG Technician', 'Plaster Technician', 'POP Technician', 'Physiotherapist', 'Theatre Staff', 'Pharmacist'],
                true
            ) || in_array($department, ['Records', 'Doctor', 'Emergency', 'Nursing', 'Laboratory', 'X-Ray', 'Radiology', 'ECG', 'Plaster', 'POP', 'Physiotherapy', 'Theatre', 'Pharmacy'], true),
            'create_radiology_request' => in_array(
                $role,
                ['Doctor', 'Emergency Doctor', 'Radiographer'],
                true
            ),
            'process_radiology_request', 'enter_radiology_report',
            'edit_radiology_report', 'complete_radiology_request' => $role === 'Radiographer',
            'view_ecg' => in_array(
                $role,
                ['Records Officer', 'Doctor', 'Emergency Doctor', 'Nurse', 'Emergency Nurse', 'Triage Nurse', 'Laboratory Scientist', 'Radiographer', 'ECG Technician', 'Plaster Technician', 'POP Technician', 'Physiotherapist', 'Theatre Staff', 'Pharmacist'],
                true
            ) || in_array($department, ['Records', 'Doctor', 'Emergency', 'Nursing', 'Laboratory', 'X-Ray', 'Radiology', 'ECG', 'Plaster', 'POP', 'Physiotherapy', 'Theatre', 'Pharmacy'], true),
            'create_ecg_request' => in_array(
                $role,
                ['Doctor', 'Emergency Doctor', 'ECG Technician'],
                true
            ) || in_array($department, ['Doctor', 'Emergency', 'ECG'], true),
            'process_ecg_request', 'upload_ecg_chart',
            'edit_ecg_report', 'complete_ecg_request' => $role === 'ECG Technician'
                || $department === 'ECG',
            'view_pop' => in_array(
                $role,
                ['Records Officer', 'Doctor', 'Emergency Doctor', 'Nurse', 'Emergency Nurse', 'Triage Nurse', 'Laboratory Scientist', 'Radiographer', 'ECG Technician', 'Plaster Technician', 'POP Technician', 'Physiotherapist', 'Theatre Staff', 'Pharmacist'],
                true
            ) || in_array($department, ['Records', 'Doctor', 'Emergency', 'Nursing', 'Laboratory', 'X-Ray', 'Radiology', 'ECG', 'Plaster', 'POP', 'Physiotherapy', 'Theatre', 'Pharmacy'], true),
            'create_pop_request' => in_array(
                $role,
                ['Doctor', 'Emergency Doctor', 'Plaster Technician', 'POP Technician'],
                true
            ) || in_array($department, ['Doctor', 'Emergency', 'Plaster', 'POP'], true),
            'process_pop_request', 'record_pop_procedure',
            'edit_pop_record', 'complete_pop_request' => in_array($role, ['Plaster Technician', 'POP Technician'], true)
                || in_array($department, ['Plaster', 'POP'], true),
            'view_physiotherapy' => in_array(
                $role,
                ['Records Officer', 'Doctor', 'Emergency Doctor', 'Nurse', 'Emergency Nurse', 'Triage Nurse', 'Laboratory Scientist', 'Radiographer', 'ECG Technician', 'Plaster Technician', 'POP Technician', 'Physiotherapist', 'Theatre Staff', 'Pharmacist'],
                true
            ) || in_array($department, ['Records', 'Doctor', 'Emergency', 'Nursing', 'Laboratory', 'X-Ray', 'Radiology', 'ECG', 'Plaster', 'POP', 'Physiotherapy', 'Physio', 'Rehabilitation', 'Theatre', 'Pharmacy'], true),
            'create_physiotherapy' => in_array(
                $role,
                ['Doctor', 'Emergency Doctor', 'Physiotherapist'],
                true
            ) || in_array($department, ['Doctor', 'Emergency', 'Physiotherapy', 'Physio', 'Rehabilitation'], true),
            'edit_physiotherapy', 'manage_physiotherapy_sessions',
            'complete_physiotherapy' => $role === 'Physiotherapist'
                || in_array($department, ['Physiotherapy', 'Physio', 'Rehabilitation'], true),
            'view_theatre' => in_array(
                $role,
                ['Records Officer', 'Doctor', 'Emergency Doctor', 'Nurse', 'Emergency Nurse', 'Triage Nurse', 'Laboratory Scientist', 'Radiographer', 'ECG Technician', 'Plaster Technician', 'POP Technician', 'Physiotherapist', 'Theatre Staff', 'Pharmacist'],
                true
            ) || in_array($department, ['Records', 'Doctor', 'Emergency', 'Nursing', 'Laboratory', 'X-Ray', 'Radiology', 'ECG', 'Plaster', 'POP', 'Physiotherapy', 'Theatre', 'Pharmacy'], true),
            'create_theatre', 'edit_theatre', 'complete_theatre' => in_array(
                $role,
                ['Doctor', 'Emergency Doctor', 'Theatre Staff'],
                true
            ) || in_array($department, ['Doctor', 'Emergency', 'Theatre'], true),
            'view_pharmacy' => in_array(
                $role,
                ['Records Officer', 'Doctor', 'Emergency Doctor', 'Nurse', 'Emergency Nurse', 'Triage Nurse', 'Laboratory Scientist', 'Radiographer', 'ECG Technician', 'Plaster Technician', 'POP Technician', 'Physiotherapist', 'Theatre Staff', 'Pharmacist'],
                true
            ) || in_array($department, ['Records', 'Doctor', 'Emergency', 'Nursing', 'Laboratory', 'X-Ray', 'Radiology', 'ECG', 'Plaster', 'POP', 'Physiotherapy', 'Theatre', 'Pharmacy'], true),
            'create_prescription', 'edit_prescription' => in_array(
                $role,
                ['Doctor', 'Emergency Doctor', 'Pharmacist'],
                true
            ) || in_array($department, ['Doctor', 'Emergency', 'Pharmacy'], true),
            'dispense_prescription' => $role === 'Pharmacist'
                || $department === 'Pharmacy',
            'view_billing' => in_array(
                $role,
                [
                    'Accounts',
                    'Accountant',
                    'Receptionist',
                    'Records Officer',
                    'Doctor',
                    'Nurse',
                    'Laboratory Scientist',
                    'Radiographer',
                    'ECG Technician',
                    'Plaster Technician', 'POP Technician',
                    'Physiotherapist',
                    'Theatre Staff',
                    'Pharmacist',
                    'Store Officer',
                ],
                true
            ) || in_array($department, ['Accounts', 'Reception', 'Records', 'Doctor', 'Nursing', 'Laboratory', 'Radiology', 'X-Ray', 'ECG', 'Plaster', 'POP', 'Physiotherapy', 'Theatre', 'Pharmacy', 'Store'], true),
            'create_patient_charge', 'cancel_patient_charge',
            'create_invoice', 'record_payment' => in_array(
                $role,
                ['Accounts', 'Accountant'],
                true
            ) || $department === 'Accounts',
            'create_billing_request' => in_array(
                $role,
                [
                    'Doctor',
                    'Nurse',
                    'Laboratory Scientist',
                    'Radiographer',
                    'ECG Technician',
                    'Plaster Technician', 'POP Technician',
                    'Physiotherapist',
                    'Theatre Staff',
                    'Pharmacist',
                ],
                true
            ) || in_array(
                $department,
                ['Doctor', 'Nursing', 'Laboratory', 'X-Ray', 'Radiology', 'ECG', 'Plaster', 'POP', 'Physiotherapy', 'Theatre', 'Pharmacy'],
                true
            ),
            'view_billing_requests', 'review_billing_request',
            'cancel_billing_request' => in_array(
                $role,
                ['Accounts', 'Accountant'],
                true
            ) || $department === 'Accounts',
            'view_receipts' => in_array(
                $role,
                ['Accounts', 'Accountant', 'Receptionist', 'Records Officer'],
                true
            ) || in_array($department, ['Accounts', 'Reception', 'Records'], true),
            'view_billable_items' => in_array(
                $role,
                [
                    'Accountant',
                    'Accounts',
                    'Receptionist',
                    'Records Officer',
                    'Doctor',
                    'Nurse',
                    'Laboratory Scientist',
                    'Radiographer',
                    'ECG Technician',
                    'Plaster Technician', 'POP Technician',
                    'Physiotherapist',
                    'Theatre Staff',
                    'Pharmacist',
                    'Store Officer'
                ],
                true
            ) || in_array(
                $department,
                [
                    'Accounts',
                    'Reception',
                    'Records',
                    'Doctor',
                    'Nursing',
                    'Laboratory',
                    'X-Ray',
                    'Radiology',
                    'ECG',
                    'Plaster', 'POP',
                    'Physiotherapy',
                    'Theatre',
                    'Pharmacy',
                    'Store'
                ],
                true
            ),
            'create_billable_items',
            'manage_billable_item_status' => in_array(
                $role,
                ['Pharmacist'],
                true
            ) || $department === 'Pharmacy',
            'edit_billable_items' => false,
            'view_inventory' => in_array(
                $role,
                [
                    'Store Officer',
                    'Accountant',
                    'Doctor',
                    'Nurse',
                    'Laboratory Scientist',
                    'Radiographer',
                    'ECG Technician',
                    'Plaster Technician', 'POP Technician',
                    'Physiotherapist',
                    'Theatre Staff',
                    'Pharmacist',
                    'Receptionist',
                    'Records Officer'
                ],
                true
            ) || in_array(
                $department,
                [
                    'Store',
                    'Accounts',
                    'Doctor',
                    'Nursing',
                    'Laboratory',
                    'X-Ray',
                    'Radiology',
                    'ECG',
                    'Plaster', 'POP',
                    'Physiotherapy',
                    'Theatre',
                    'Pharmacy',
                    'Reception',
                    'Records'
                ],
                true
            ),
            'manage_inventory_items', 'receive_stock', 'issue_stock',
            'return_stock', 'adjust_stock', 'view_stock_ledger' => in_array(
                $role,
                ['Store Officer'],
                true
            ) || $department === 'Store',
            'view_stock_requests', 'create_stock_request' => in_array(
                $role,
                ['Nurse', 'Doctor', 'Laboratory Scientist', 'Radiographer', 'ECG Technician', 'Plaster Technician', 'POP Technician', 'Physiotherapist', 'Theatre Staff', 'Pharmacist', 'Store Officer', 'Orderly'],
                true
            ) || in_array($department, ['Nursing', 'Doctor', 'Laboratory', 'Radiology', 'X-Ray', 'ECG', 'Plaster', 'POP', 'Physiotherapy', 'Theatre', 'Pharmacy', 'Store', 'Orderly'], true),
            'cancel_stock_request' => in_array(
                $role,
                ['Nurse', 'Doctor', 'Laboratory Scientist', 'Radiographer', 'ECG Technician', 'Plaster Technician', 'POP Technician', 'Physiotherapist', 'Theatre Staff', 'Pharmacist', 'Store Officer'],
                true
            ) || in_array($department, ['Nursing', 'Doctor', 'Laboratory', 'Radiology', 'X-Ray', 'ECG', 'Plaster', 'POP', 'Physiotherapy', 'Theatre', 'Pharmacy', 'Store'], true),
            'view_patient_stock_usage' => in_array(
                $role,
                ['Records Officer', 'Doctor', 'Nurse', 'Laboratory Scientist', 'Radiographer', 'ECG Technician', 'Plaster Technician', 'POP Technician', 'Physiotherapist', 'Theatre Staff', 'Pharmacist', 'Store Officer', 'Accounts', 'Accountant'],
                true
            ) || in_array($department, ['Records', 'Doctor', 'Nursing', 'Laboratory', 'Radiology', 'X-Ray', 'ECG', 'Plaster', 'POP', 'Physiotherapy', 'Theatre', 'Pharmacy', 'Store', 'Accounts'], true),
            'view_patient_communications' => in_array(
                $role,
                ['Records Officer', 'Doctor', 'Nurse', 'Laboratory Scientist', 'Radiographer', 'ECG Technician', 'Plaster Technician', 'POP Technician', 'Physiotherapist', 'Theatre Staff', 'Pharmacist', 'Accountant'],
                true
            ) || in_array($department, ['Records', 'Doctor', 'Nursing', 'Laboratory', 'Radiology', 'X-Ray', 'ECG', 'Plaster', 'POP', 'Physiotherapy', 'Theatre', 'Pharmacy', 'Accounts'], true),
            'record_patient_stock_usage' => in_array(
                $role,
                ['Doctor', 'Nurse', 'Laboratory Scientist', 'Radiographer', 'ECG Technician', 'Plaster Technician', 'POP Technician', 'Physiotherapist', 'Theatre Staff', 'Pharmacist'],
                true
            ) || in_array($department, ['Doctor', 'Nursing', 'Laboratory', 'Radiology', 'X-Ray', 'ECG', 'Plaster', 'POP', 'Physiotherapy', 'Theatre', 'Pharmacy'], true),
            'review_stock_request', 'issue_stock_request' => $role === 'Store Officer'
                || $department === 'Store'
                || $role === 'Pharmacist'
                || $department === 'Pharmacy',
            'view_reports' => in_array(
                $role,
                ['Super Administrator', 'Accountant', 'Accounts', 'Store Officer', 'Doctor', 'Nurse', 'Laboratory Scientist', 'Radiographer', 'ECG Technician', 'Plaster Technician', 'POP Technician', 'Physiotherapist', 'Theatre Staff', 'Pharmacist', 'Records Officer'],
                true
            ) || in_array($department, ['Administrator', 'Accounts', 'Store', 'Doctor', 'Nursing', 'Laboratory', 'Radiology', 'X-Ray', 'ECG', 'Plaster', 'POP', 'Physiotherapy', 'Theatre', 'Pharmacy', 'Records'], true),
            'view_financial_reports' => in_array(
                $role,
                ['Accountant', 'Accounts'],
                true
            ) || $department === 'Accounts',
            'view_inventory_reports' => $role === 'Store Officer'
                || $department === 'Store',
            'view_clinical_reports' => in_array(
                $role,
                ['Doctor', 'Nurse', 'Laboratory Scientist', 'Radiographer', 'ECG Technician', 'Plaster Technician', 'POP Technician', 'Physiotherapist', 'Theatre Staff', 'Pharmacist', 'Records Officer'],
                true
            ) || in_array($department, ['Doctor', 'Nursing', 'Laboratory', 'Radiology', 'X-Ray', 'ECG', 'Plaster', 'POP', 'Physiotherapy', 'Theatre', 'Pharmacy', 'Records'], true),
            'view_admissions' => in_array(
                $role,
                ['System Administrator', 'Receptionist', 'Records Officer', 'Doctor', 'Nurse'],
                true
            ) || in_array($department, ['Administrator', 'Reception', 'Records', 'Doctor', 'Nursing'], true),
            'create_admission' => in_array(
                $role,
                ['System Administrator', 'Receptionist', 'Records Officer', 'Doctor', 'Nurse'],
                true
            ) || in_array($department, ['Administrator', 'Reception', 'Records', 'Doctor', 'Nursing'], true),
            'transfer_admission' => in_array(
                $role,
                ['System Administrator', 'Receptionist', 'Records Officer', 'Doctor', 'Nurse'],
                true
            ) || in_array($department, ['Administrator', 'Reception', 'Records', 'Doctor', 'Nursing'], true),
            'discharge_admission', 'manage_wards_beds' => in_array(
                $role,
                ['Records Officer', 'Nurse'],
                true
            ) || in_array($department, ['Records', 'Nursing'], true),
            'view_consultation' => in_array(
                $role,
                ['Records Officer', 'Doctor', 'Nurse', 'Laboratory Scientist', 'Radiographer', 'ECG Technician', 'Plaster Technician', 'POP Technician', 'Physiotherapist', 'Theatre Staff', 'Pharmacist'],
                true
            ) || in_array($department, ['Records', 'Doctor', 'Nursing', 'Laboratory', 'X-Ray', 'Radiology', 'ECG', 'Plaster', 'POP', 'Physiotherapy', 'Theatre', 'Pharmacy'], true),
            'create_consultation', 'edit_consultation', 'complete_consultation' => $role === 'Doctor',
            'use_consultation_handwriting' => false,
            'download_cross_department_medical_documents' => false,
            default => false
        };
    }

    public function listPermissions(bool $includeInactive = true): array
    {
        $sql = '
            SELECT id, permission_key, permission_name, module,
                   description, is_active, created_at, updated_at
            FROM permissions
        ';

        if (!$includeInactive) {
            $sql .= ' WHERE is_active = 1';
        }

        $sql .= ' ORDER BY module, permission_name';

        try {
            return $this->pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $exception) {
            return [];
        }
    }

    public function createPermission(
        string $permissionKey,
        string $permissionName,
        string $module,
        ?string $description,
        int $createdBy
    ): array {
        $permissionKey = trim($permissionKey);
        $permissionName = trim($permissionName);
        $module = trim($module);

        if ($permissionKey === '' || $permissionName === '' || $module === '') {
            return ['success' => false, 'errors' => ['Permission key, name and module are required.']];
        }

        try {
            $this->pdo->beginTransaction();
            $stmt = $this->pdo->prepare('
                INSERT INTO permissions (
                    permission_key, permission_name, module, description
                ) VALUES (:permission_key, :permission_name, :module, :description)
            ');
            $stmt->execute([
                ':permission_key' => $permissionKey,
                ':permission_name' => $permissionName,
                ':module' => $module,
                ':description' => $description === null ? null : trim($description)
            ]);
            $permissionId = (int)$this->pdo->lastInsertId();

            $this->audit(
                $createdBy,
                'PERMISSION_CREATED',
                'Created permission #' . $permissionId . '.'
            );
            $this->pdo->commit();

            return ['success' => true, 'permission_id' => $permissionId, 'errors' => []];
        } catch (Throwable $exception) {
            $this->rollback();
            return ['success' => false, 'errors' => ['Unable to create permission.']];
        }
    }

    public function updatePermission(
        int $permissionId,
        string $permissionKey,
        string $permissionName,
        string $module,
        ?string $description,
        int $updatedBy
    ): array {
        if (trim($permissionKey) === '' || trim($permissionName) === '' || trim($module) === '') {
            return ['success' => false, 'errors' => ['Permission key, name and module are required.']];
        }

        try {
            $this->pdo->beginTransaction();
            $stmt = $this->pdo->prepare('
                UPDATE permissions
                SET permission_key = :permission_key,
                    permission_name = :permission_name,
                    module = :module,
                    description = :description
                WHERE id = :id
            ');
            $stmt->execute([
                ':permission_key' => trim($permissionKey),
                ':permission_name' => trim($permissionName),
                ':module' => trim($module),
                ':description' => $description === null ? null : trim($description),
                ':id' => $permissionId
            ]);

            if ($stmt->rowCount() === 0) {
                throw new RuntimeException('Permission not found.');
            }

            $this->audit(
                $updatedBy,
                'PERMISSION_UPDATED',
                'Updated permission #' . $permissionId . '.'
            );
            $this->pdo->commit();

            return ['success' => true, 'permission_id' => $permissionId, 'errors' => []];
        } catch (Throwable $exception) {
            $this->rollback();
            return ['success' => false, 'errors' => ['Unable to update permission.']];
        }
    }

    public function getRolePermissions(int $roleId): array
    {
        $stmt = $this->pdo->prepare('
            SELECT p.id, p.permission_key, p.permission_name, p.module,
                   p.description, p.is_active
            FROM permissions p
            INNER JOIN role_permissions rp ON rp.permission_id = p.id
            WHERE rp.role_id = :role_id
            ORDER BY p.module, p.permission_name
        ');
        $stmt->execute([':role_id' => $roleId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getUserPermissionOverrides(int $userId): array
    {
        if ($userId <= 0) {
            return [];
        }

        try {
            $stmt = $this->pdo->prepare('
                SELECT p.id, p.permission_key, p.permission_name, p.module,
                       p.description, p.is_active, up.effect
                FROM permissions p
                INNER JOIN user_permissions up ON up.permission_id = p.id
                WHERE up.user_id = :user_id
                ORDER BY p.module, p.permission_name
            ');
            $stmt->execute([':user_id' => $userId]);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $exception) {
            return [];
        }
    }

    public function assignUserPermissionOverrides(
        int $userId,
        array $permissionEffects,
        int $assignedBy
    ): array {
        if ($userId <= 0) {
            return ['success' => false, 'errors' => ['User is required.']];
        }

        $normalized = [];
        foreach ($permissionEffects as $permissionId => $effect) {
            $permissionId = (int)$permissionId;
            $effect = ucfirst(strtolower(trim((string)$effect)));

            if ($permissionId <= 0 || $effect === 'Inherit' || $effect === '') {
                continue;
            }

            if (!in_array($effect, ['Allow', 'Deny'], true)) {
                return ['success' => false, 'errors' => ['Invalid permission override selected.']];
            }

            $normalized[$permissionId] = $effect;
        }

        try {
            $this->pdo->beginTransaction();

            $userStmt = $this->pdo->prepare('SELECT id FROM users WHERE id = :id FOR UPDATE');
            $userStmt->execute([':id' => $userId]);
            if (!$userStmt->fetchColumn()) {
                throw new RuntimeException('User not found.');
            }

            $this->pdo->prepare('DELETE FROM user_permissions WHERE user_id = :user_id')
                ->execute([':user_id' => $userId]);

            if ($normalized !== []) {
                $insert = $this->pdo->prepare('
                    INSERT INTO user_permissions (
                        user_id, permission_id, effect, assigned_by
                    )
                    SELECT :user_id, id, :effect, :assigned_by
                    FROM permissions
                    WHERE id = :permission_id
                      AND is_active = 1
                ');

                foreach ($normalized as $permissionId => $effect) {
                    $insert->execute([
                        ':user_id' => $userId,
                        ':permission_id' => $permissionId,
                        ':effect' => $effect,
                        ':assigned_by' => $assignedBy
                    ]);
                }
            }

            $this->audit(
                $assignedBy,
                'USER_PERMISSION_OVERRIDES_UPDATED',
                'Updated permission overrides for user #' . $userId . '.'
            );

            $this->pdo->commit();

            return [
                'success' => true,
                'user_id' => $userId,
                'permission_effects' => $normalized,
                'errors' => []
            ];
        } catch (Throwable $exception) {
            $this->rollback();
            return ['success' => false, 'errors' => ['Unable to update user permission overrides.']];
        }
    }

    public function assignPermissions(
        int $roleId,
        array $permissionIds,
        int $assignedBy
    ): array {
        $permissionIds = array_values(array_unique(array_filter(
            array_map('intval', $permissionIds),
            static fn (int $id): bool => $id > 0
        )));

        try {
            $this->pdo->beginTransaction();

            $roleStmt = $this->pdo->prepare(
                'SELECT id FROM roles WHERE id = :id FOR UPDATE'
            );
            $roleStmt->execute([':id' => $roleId]);
            if (!$roleStmt->fetchColumn()) {
                throw new RuntimeException('Role not found.');
            }

            $oldStmt = $this->pdo->prepare(
                'SELECT permission_id FROM role_permissions WHERE role_id = :role_id'
            );
            $oldStmt->execute([':role_id' => $roleId]);
            $oldIds = array_map('intval', $oldStmt->fetchAll(PDO::FETCH_COLUMN));

            $this->pdo->prepare(
                'DELETE FROM role_permissions WHERE role_id = :role_id'
            )->execute([':role_id' => $roleId]);

            $insert = $this->pdo->prepare('
                INSERT INTO role_permissions (role_id, permission_id, assigned_by)
                SELECT :role_id, id, :assigned_by
                FROM permissions
                WHERE id = :permission_id AND is_active = 1
            ');

            foreach ($permissionIds as $permissionId) {
                $insert->execute([
                    ':role_id' => $roleId,
                    ':assigned_by' => $assignedBy,
                    ':permission_id' => $permissionId
                ]);
            }

            foreach (array_diff($permissionIds, $oldIds) as $permissionId) {
                $this->audit(
                    $assignedBy,
                    'PERMISSION_ASSIGNED',
                    'Assigned permission #' . $permissionId . ' to role #' . $roleId . '.'
                );
            }

            foreach (array_diff($oldIds, $permissionIds) as $permissionId) {
                $this->audit(
                    $assignedBy,
                    'PERMISSION_REMOVED',
                    'Removed permission #' . $permissionId . ' from role #' . $roleId . '.'
                );
            }

            $this->audit(
                $assignedBy,
                'ROLE_PERMISSION_UPDATED',
                'Updated permissions for role #' . $roleId . '.'
            );
            $this->pdo->commit();

            return [
                'success' => true,
                'role_id' => $roleId,
                'permission_ids' => $permissionIds,
                'errors' => []
            ];
        } catch (Throwable $exception) {
            $this->rollback();
            return ['success' => false, 'errors' => ['Unable to update role permissions.']];
        }
    }

    public function removePermission(
        int $roleId,
        int $permissionId,
        int $removedBy
    ): array {
        $current = $this->getRolePermissions($roleId);
        $ids = array_map('intval', array_column($current, 'id'));
        $ids = array_values(array_diff($ids, [$permissionId]));

        $result = $this->assignPermissions($roleId, $ids, $removedBy);

        return $result;
    }

    /*
    |--------------------------------------------------------------------------
    | Medical Records Authorization
    |--------------------------------------------------------------------------
    */

    public function canViewMedicalRecord(
        int $patientId,
        ?array $user = null
    ): bool {
        $user = $user ?? $this->currentUser();

        if (!$user || $patientId <= 0) {
            return false;
        }

        if ($this->isAdministrator($user)) {
            return true;
        }

        if ($this->isEmergencyPatientProfileRestricted($patientId)
            && !$this->canViewRestrictedEmergencyClinicalProfile($patientId, $user)
        ) {
            return $this->hasRequestTreatmentRelationship($patientId, $user);
        }

        if (($this->roleMatches($user, ['Physiotherapist'])
                || $this->activeDepartmentIn($user, ['Physiotherapy', 'Physio', 'Rehabilitation']))
            && $this->hasActivePhysiotherapyPatientAccess($patientId)
        ) {
            return true;
        }

        if (!$this->hasPermission('view_medical_record', $user)) {
            return false;
        }

        $role = (string)($user['role_name'] ?? '');
        $department = (string)($user['department_name'] ?? '');

        if ($role === 'Records Officer'
            || in_array($department, ['Records', 'Reception'], true)
        ) {
            return true;
        }

        if ($this->isClinicalCrossViewRole($user)) {
            return true;
        }

        return $this->hasTreatmentRelationship($patientId, $user);
    }

    public function isEmergencyPatientProfileRestricted(int $patientId): bool
    {
        if ($patientId <= 0) {
            return false;
        }

        try {
            $stmt = $this->pdo->prepare('
                SELECT registration_type, registration_status
                FROM patients
                WHERE id = :patient_id
                LIMIT 1
            ');
            $stmt->execute([':patient_id' => $patientId]);
            $patient = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($patient
                && strcasecmp((string)($patient['registration_type'] ?? ''), 'Emergency') === 0
                && strcasecmp((string)($patient['registration_status'] ?? ''), 'PendingPayment') === 0
            ) {
                return true;
            }

            $visitStmt = $this->pdo->prepare('
                SELECT 1
                FROM visits v
                LEFT JOIN departments d
                    ON d.id = v.current_department_id
                WHERE v.patient_id = :patient_id
                  AND v.visit_status NOT IN (\'Completed\', \'Cancelled\')
                  AND (
                      v.visit_type = \'Emergency\'
                      OR v.visit_status = \'Emergency\'
                      OR d.department_name = \'Emergency\'
                  )
                LIMIT 1
            ');
            $visitStmt->execute([':patient_id' => $patientId]);

            return (bool)$visitStmt->fetchColumn();
        } catch (Throwable) {
            return false;
        }
    }

    public function canViewRestrictedEmergencyClinicalProfile(
        int $patientId,
        ?array $user = null
    ): bool {
        $user = $user ?? $this->currentUser();
        if (!$user || $patientId <= 0) {
            return false;
        }

        if ($this->isAdministrationUser($user)) {
            return true;
        }

        return $this->canUseEmergencyWorkflow($user);
    }

    public function canViewRestrictedEmergencyAdministrativeProfile(
        int $patientId,
        ?array $user = null
    ): bool {
        $user = $user ?? $this->currentUser();
        if (!$user || $patientId <= 0) {
            return false;
        }

        if ($this->canViewRestrictedEmergencyClinicalProfile($patientId, $user)) {
            return true;
        }

        return $this->canViewBilling($user)
            || $this->canViewBillingRequests($user)
            || $this->canReviewBillingRequest($user)
            || $this->canRecordPayment($user)
            || $this->canRegisterPatient($user);
    }

    public function canViewEncounterWorkspace(
        array $encounter,
        ?array $user = null
    ): bool {
        $user = $user ?? $this->currentUser();
        if (!$this->canViewEncounter($encounter, $user)) {
            return false;
        }

        if (!$this->isEmergencyEncounter($encounter)) {
            return true;
        }

        return $this->canViewRestrictedEmergencyClinicalProfile(
            (int)($encounter['patient_id'] ?? 0),
            $user
        );
    }

    public function canEditPatientDemographics(
        int $patientId,
        ?array $user = null
    ): bool {
        $user = $user ?? $this->currentUser();

        if (!$user || $patientId <= 0) {
            return false;
        }

        if ($this->isAdministrator($user)) {
            return true;
        }

        if (!$this->hasPermission('edit_patient_demographics', $user)) {
            return false;
        }

        $role = (string)($user['role_name'] ?? '');
        $department = (string)($user['department_name'] ?? '');

        if ($role === 'Records Officer'
            || in_array($department, ['Records', 'Reception'], true)
        ) {
            return true;
        }

        return $role === 'Doctor'
            && $this->hasUserPermissionOverride('edit_patient_demographics', $user, 'Allow');
    }

    public function canRegisterPatient(?array $user = null): bool
    {
        $user = $user ?? $this->currentUser();

        return $this->hasPermission('register_patient', $user);
    }

    public function canRegisterEmergencyPatient(?array $user = null): bool
    {
        $user = $user ?? $this->currentUser();
        if ($user === null) {
            return false;
        }

        return $this->canUseEmergencyWorkflow($user)
            || $this->roleMatches($user, ['Nurse']);
    }

    public function canUseEmergencyWorkflow(?array $user = null): bool
    {
        $user = $user ?? $this->currentUser();
        if ($user === null) {
            return false;
        }

        if ($this->isAdministrationUser($user)) {
            return true;
        }

        if ($this->roleMatches($user, ['Emergency Doctor', 'Emergency Nurse', 'Triage Nurse'])) {
            return true;
        }

        if ($this->activeDepartmentName($user) === 'Emergency') {
            return true;
        }

        return $this->hasPermission('view_emergency', $user)
            || $this->hasPermission('view_emergency_worklist', $user);
    }

    public function canDeletePatient(
        int $patientId,
        ?array $user = null
    ): bool {
        $user = $user ?? $this->currentUser();

        if (!$user || $patientId <= 0) {
            return false;
        }

        return $this->isAdministrator($user)
            && $this->hasPermission('delete_patient', $user);
    }

    public function canViewDeletedPatient(
        ?array $user = null
    ): bool {
        $user = $user ?? $this->currentUser();

        return $this->isAdministrator($user)
            || (string)($user['role_name'] ?? '') === 'Records Officer';
    }

    public function canViewPatientAuditHistory(
        int $patientId,
        ?array $user = null
    ): bool {
        $user = $user ?? $this->currentUser();

        if (!$user || $patientId <= 0) {
            return false;
        }

        if ($this->isAdministrator($user)) {
            return true;
        }

        return $this->hasPermission('view_patient_audit_history', $user)
            && (($user['role_name'] ?? '') === 'Records Officer'
                || ($user['department_name'] ?? '') === 'Records');
    }

    public function canViewPatientIdentifiers(
        int $patientId,
        ?array $user = null
    ): bool {
        $user = $user ?? $this->currentUser();
        return $this->isAdministrator($user)
            || ($this->hasPermission('view_patient_identifiers', $user)
                && $this->canViewMedicalRecord($patientId, $user));
    }

    public function canManagePatientIdentifiers(
        int $patientId,
        ?string $identifierType = null,
        ?array $user = null
    ): bool {
        $user = $user ?? $this->currentUser();
        if ($this->isAdministrator($user)) {
            return true;
        }
        if (!$this->hasPermission('manage_patient_identifiers', $user)
            || !$this->canViewMedicalRecord($patientId, $user)
        ) {
            return false;
        }
        if ($this->roleMatches($user, ['Accounts', 'Accountant'])) {
            return $identifierType === 'Insurance Number';
        }
        return in_array(
            (string)($user['department_name'] ?? ''),
            ['Records', 'Reception'],
            true
        ) || ($user['role_name'] ?? '') === 'Records Officer';
    }

    public function canVerifyPatientIdentifiers(?array $user = null): bool
    {
        $user = $user ?? $this->currentUser();
        return $this->isAdministrator($user)
            || ($this->hasPermission('verify_patient_identifiers', $user)
                && (($user['role_name'] ?? '') === 'Records Officer'
                    || ($user['department_name'] ?? '') === 'Records'));
    }

    public function canViewDuplicateCandidates(?array $user = null): bool
    {
        $user = $user ?? $this->currentUser();
        return $this->isAdministrator($user)
            || $this->hasPermission('view_duplicate_candidates', $user);
    }

    public function canReviewDuplicateCandidates(?array $user = null): bool
    {
        $user = $user ?? $this->currentUser();
        return $this->isAdministrator($user)
            || ($this->hasPermission('review_duplicate_candidates', $user)
                && (($user['role_name'] ?? '') === 'Records Officer'
                    || ($user['department_name'] ?? '') === 'Records'));
    }

    public function canViewClinicalSafety(int $patientId, ?array $user = null): bool
    {
        $user = $user ?? $this->currentUser();
        return $this->isAdministrator($user)
            || ($this->hasPermission('view_clinical_safety', $user)
                && $this->canViewMedicalRecord($patientId, $user));
    }

    public function canRecordAllergies(int $patientId, ?array $user = null): bool
    {
        return $this->canPerformClinicalSafetyAction(
            'record_allergies',
            $patientId,
            ['Doctor', 'Nurse'],
            $user
        );
    }

    public function canUpdateAllergies(int $patientId, ?array $user = null): bool
    {
        return $this->canPerformClinicalSafetyAction(
            'update_allergies',
            $patientId,
            ['Doctor', 'Nurse'],
            $user
        );
    }

    public function canVerifyAllergies(int $patientId, ?array $user = null): bool
    {
        $user = $user ?? $this->currentUser();
        if ($this->isAdministrator($user)) {
            return true;
        }
        if (!$this->canPerformClinicalSafetyAction(
            'verify_allergies',
            $patientId,
            ['Doctor', 'Nurse'],
            $user
        )) {
            return false;
        }
        return ($user['role_name'] ?? '') === 'Doctor'
            || (($user['role_name'] ?? '') === 'Nurse'
                && $this->settingsService->getBoolean(
                    'clinical_safety.nurse_may_verify_allergies',
                    false
                ));
    }

    public function canResolveAllergies(int $patientId, ?array $user = null): bool
    {
        return $this->canPerformClinicalSafetyAction(
            'resolve_allergies',
            $patientId,
            ['Doctor'],
            $user
        );
    }

    public function canDeactivateAllergies(int $patientId, ?array $user = null): bool
    {
        return $this->canResolveAllergies($patientId, $user);
    }

    public function canReactivateAllergies(int $patientId, ?array $user = null): bool
    {
        return $this->canResolveAllergies($patientId, $user);
    }

    public function canManageClinicalAlerts(int $patientId, ?array $user = null): bool
    {
        return $this->canPerformClinicalSafetyAction(
            'manage_clinical_alerts',
            $patientId,
            ['Doctor', 'Nurse'],
            $user
        );
    }

    public function canViewConfidentialAlerts(int $patientId, ?array $user = null): bool
    {
        return $this->canPerformClinicalSafetyAction(
            'view_confidential_alerts',
            $patientId,
            ['Doctor'],
            $user
        );
    }

    public function canViewClinicalSafetyHistory(int $patientId, ?array $user = null): bool
    {
        return $this->canPerformClinicalSafetyAction(
            'view_clinical_safety_history',
            $patientId,
            ['Records Officer', 'Doctor', 'Nurse'],
            $user
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Longitudinal Problem List and Medical History Authorization
    |--------------------------------------------------------------------------
    */

    public function canViewProblemList(int $patientId, ?array $user = null): bool
    {
        $user = $user ?? $this->currentUser();
        return $this->isAdministrator($user)
            || ($this->hasPermission('view_problem_list', $user)
                && $this->canViewMedicalRecord($patientId, $user));
    }

    public function canManageProblemList(int $patientId, ?array $user = null): bool
    {
        $roles = ['Doctor'];
        if ($this->settingsService->getBoolean('problem_list.nurse_may_manage', false)) {
            $roles[] = 'Nurse';
        }
        return $this->canPerformLongitudinalAction(
            'manage_problem_list',
            $patientId,
            $roles,
            $user
        );
    }

    public function canVerifyProblemList(int $patientId, ?array $user = null): bool
    {
        return $this->canPerformLongitudinalAction(
            'verify_problem_list',
            $patientId,
            ['Doctor'],
            $user
        );
    }

    public function canResolveProblemList(int $patientId, ?array $user = null): bool
    {
        return $this->canPerformLongitudinalAction(
            'resolve_problem_list',
            $patientId,
            ['Doctor'],
            $user
        );
    }

    public function canViewStructuredMedicalHistory(int $patientId, ?array $user = null): bool
    {
        $user = $user ?? $this->currentUser();
        return $this->isAdministrator($user)
            || ($this->hasPermission('view_medical_history', $user)
                && $this->canViewMedicalRecord($patientId, $user));
    }

    public function canManageStructuredMedicalHistory(int $patientId, ?array $user = null): bool
    {
        return $this->canPerformLongitudinalAction(
            'manage_medical_history',
            $patientId,
            ['Doctor', 'Nurse'],
            $user
        );
    }

    public function canVerifyStructuredMedicalHistory(int $patientId, ?array $user = null): bool
    {
        return $this->canPerformLongitudinalAction(
            'verify_medical_history',
            $patientId,
            ['Doctor'],
            $user
        );
    }

    public function canViewConfidentialMedicalHistory(int $patientId, ?array $user = null): bool
    {
        return $this->canPerformLongitudinalAction(
            'view_confidential_medical_history',
            $patientId,
            ['Doctor'],
            $user
        );
    }

    public function canViewProblemHistory(int $patientId, ?array $user = null): bool
    {
        return $this->canPerformLongitudinalAction(
            'view_problem_history',
            $patientId,
            ['Records Officer', 'Doctor', 'Nurse'],
            $user
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Medical Document Authorization
    |--------------------------------------------------------------------------
    */

    public function canViewMedicalDocuments(int $patientId, ?array $user = null): bool
    {
        $user = $user ?? $this->currentUser();
        return $this->isAdministrator($user)
            || ($this->hasPermission('view_medical_documents', $user)
                && $this->canViewMedicalRecord($patientId, $user));
    }

    public function canUploadMedicalDocuments(
        int $patientId,
        ?string $documentType = null,
        ?array $user = null
    ): bool {
        $user = $user ?? $this->currentUser();
        if ($this->isAdministrator($user)) {
            return true;
        }
        if (!$this->hasPermission('upload_medical_documents', $user)
            || !$this->canViewMedicalRecord($patientId, $user)
        ) {
            return false;
        }
        if ($documentType === null) {
            return true;
        }
        if ($this->roleMatches($user, ['Receptionist'])) {
            return in_array($documentType, [
                'referral_letter', 'identity_document', 'insurance_document',
                'consent_form', 'correspondence', 'other'
            ], true);
        }
        if ($this->roleMatches($user, ['Accountant', 'Accounts'])) {
            return in_array($documentType, [
                'insurance_document', 'correspondence', 'other'
            ], true);
        }
        return true;
    }

    public function canReplaceMedicalDocuments(int $patientId, ?array $user = null): bool
    {
        return $this->canPerformDocumentAction(
            'replace_medical_documents',
            $patientId,
            ['Records Officer', 'Doctor'],
            $user
        );
    }

    public function canArchiveMedicalDocuments(int $patientId, ?array $user = null): bool
    {
        return $this->canPerformDocumentAction(
            'archive_medical_documents',
            $patientId,
            ['Records Officer'],
            $user
        );
    }

    public function canDownloadMedicalDocuments(int $patientId, ?array $user = null): bool
    {
        return $this->canPerformDocumentAction(
            'download_medical_documents',
            $patientId,
            [
                'Records Officer', 'Doctor', 'Nurse', 'Laboratory Scientist',
                'Pharmacist', 'Physiotherapist', 'Radiographer', 'ECG Technician',
                'Plaster Technician', 'POP Technician', 'Theatre Staff', 'Receptionist', 'Accountant',
                'Accounts'
            ],
            $user
        );
    }

    public function canDownloadMedicalDocumentFile(
        int $patientId,
        ?int $documentDepartmentId,
        ?array $user = null
    ): bool {
        $user = $user ?? $this->currentUser();
        if (!$this->canDownloadMedicalDocuments($patientId, $user)) {
            return false;
        }

        if ($this->isAdministrator($user)) {
            return true;
        }

        if ($this->hasPermission('download_cross_department_medical_documents', $user)) {
            return true;
        }

        if ($documentDepartmentId === null || $documentDepartmentId <= 0) {
            return false;
        }

        return $this->activeDepartmentId($user) === $documentDepartmentId;
    }

    public function canViewConfidentialDocuments(int $patientId, ?array $user = null): bool
    {
        return $this->canPerformDocumentAction(
            'view_confidential_documents',
            $patientId,
            ['Records Officer', 'Doctor'],
            $user
        );
    }

    public function canViewDocumentHistory(int $patientId, ?array $user = null): bool
    {
        return $this->canPerformDocumentAction(
            'view_document_history',
            $patientId,
            ['Records Officer', 'Doctor'],
            $user
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Clinical Note Authorization
    |--------------------------------------------------------------------------
    */

    public function canViewClinicalNotes(int $patientId, ?array $user = null): bool
    {
        $user = $user ?? $this->currentUser();
        return $this->isAdministrator($user)
            || ($this->hasPermission('view_clinical_notes', $user)
                && $this->canViewMedicalRecord($patientId, $user));
    }

    public function canCreateClinicalNote(
        int $patientId,
        bool $encounterLinked,
        ?string $noteType = null,
        ?array $user = null
    ): bool {
        $user = $user ?? $this->currentUser();
        if ($this->isAdministrator($user)) {
            return true;
        }
        $permission = $encounterLinked ? 'create_encounter_notes' : 'create_patient_notes';
        if (!$this->hasPermission($permission, $user)
            || !$this->canViewMedicalRecord($patientId, $user)
            || !$this->roleMatches($user, ['Records Officer', 'Doctor', 'Nurse'])
        ) {
            return false;
        }
        if ($noteType === null || $noteType === '') {
            return true;
        }
        if ($this->roleMatches($user, ['Records Officer'])) {
            return in_array($noteType, [
                'medical_records_note', 'care_coordination_note',
                'patient_communication_note', 'administrative_clinical_note',
                'external_record_summary', 'other'
            ], true);
        }
        return true;
    }

    public function canEditOwnNoteDraft(int $patientId, ?array $user = null): bool
    {
        return $this->canPerformLongitudinalAction(
            'edit_own_note_drafts',
            $patientId,
            ['Records Officer', 'Doctor', 'Nurse'],
            $user
        );
    }

    public function canEditAnyNoteDraft(int $patientId, ?array $user = null): bool
    {
        return $this->canPerformLongitudinalAction(
            'edit_any_note_draft',
            $patientId,
            ['Records Officer'],
            $user
        );
    }

    public function canSignClinicalNotes(int $patientId, ?array $user = null): bool
    {
        $user = $user ?? $this->currentUser();
        if (!$user || !$this->roleMatches($user, ['Doctor'])) {
            return false;
        }
        return $this->hasPermission('sign_clinical_notes', $user)
            && $this->canViewMedicalRecord($patientId, $user);
    }

    public function canAmendSignedNotes(int $patientId, ?array $user = null): bool
    {
        return $this->canPerformLongitudinalAction(
            'amend_signed_notes',
            $patientId,
            ['Records Officer', 'Doctor'],
            $user
        );
    }

    public function canApproveNoteAmendments(int $patientId, ?array $user = null): bool
    {
        return $this->canPerformLongitudinalAction(
            'approve_note_amendments',
            $patientId,
            ['Records Officer'],
            $user
        );
    }

    public function canMarkNoteEnteredInError(int $patientId, ?array $user = null): bool
    {
        return $this->canPerformLongitudinalAction(
            'mark_note_entered_in_error',
            $patientId,
            ['Records Officer', 'Doctor'],
            $user
        );
    }

    public function canViewConfidentialNotes(int $patientId, ?array $user = null): bool
    {
        return $this->canPerformLongitudinalAction(
            'view_confidential_notes',
            $patientId,
            ['Records Officer', 'Doctor'],
            $user
        );
    }

    public function canViewNoteHistory(int $patientId, ?array $user = null): bool
    {
        return $this->canPerformLongitudinalAction(
            'view_note_history',
            $patientId,
            ['Records Officer', 'Doctor', 'Nurse'],
            $user
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Vital Signs Authorization
    |--------------------------------------------------------------------------
    */

    public function canViewVitalSigns(int $patientId, ?array $user = null): bool
    {
        return $this->canPerformLongitudinalAction(
            'view_vital_signs',
            $patientId,
            ['Records Officer', 'Doctor', 'Emergency Doctor', 'Nurse', 'Emergency Nurse', 'Triage Nurse', 'Laboratory Scientist', 'Radiographer', 'Physiotherapist', 'Theatre Staff', 'Pharmacist'],
            $user
        );
    }

    public function canViewVitalSignsForEncounter(array $encounter, ?array $user = null): bool
    {
        $user = $user ?? $this->currentUser();
        if (!$user) {
            return false;
        }

        if ($this->isAdministrator($user)) {
            return true;
        }

        if ($this->canUseEmergencyClinicalForEncounter($encounter, $user)
            && $this->canViewEncounter($encounter, $user)
        ) {
            return true;
        }

        return $this->canViewVitalSigns((int)($encounter['patient_id'] ?? 0), $user);
    }

    public function canCreateVitalSigns(array $encounter, ?array $user = null): bool
    {
        return $this->canMutateVitalSigns('create_vital_signs', $encounter, $user);
    }

    public function canEditVitalSigns(array $encounter, ?array $user = null): bool
    {
        return $this->canMutateVitalSigns('edit_vital_signs', $encounter, $user);
    }

    public function canViewNursing(int $patientId, ?array $user = null): bool
    {
        return $this->canPerformLongitudinalAction(
            'view_nursing',
            $patientId,
            ['Records Officer', 'Doctor', 'Nurse', 'Laboratory Scientist', 'Radiographer', 'Physiotherapist', 'Theatre Staff', 'Pharmacist'],
            $user
        );
    }

    public function canViewNursingForEncounter(array $encounter, ?array $user = null): bool
    {
        $user = $user ?? $this->currentUser();
        if (!$user) {
            return false;
        }

        if ($this->isAdministrator($user)) {
            return true;
        }

        if ($this->canUseEmergencyNursingForEncounter($encounter, $user)
            && $this->canViewEncounter($encounter, $user)
        ) {
            return true;
        }

        return $this->canViewNursing((int)($encounter['patient_id'] ?? 0), $user);
    }

    public function canCreateNursing(array $encounter, ?array $user = null): bool
    {
        return $this->canMutateNursing('create_nursing', $encounter, $user);
    }

    public function canEditNursing(array $encounter, ?array $user = null): bool
    {
        return $this->canMutateNursing('edit_nursing', $encounter, $user);
    }

    public function canCompleteNursing(array $encounter, ?array $user = null): bool
    {
        return $this->canMutateNursing('complete_nursing', $encounter, $user);
    }

    /*
    |--------------------------------------------------------------------------
    | Laboratory Authorization
    |--------------------------------------------------------------------------
    */

    public function canViewLaboratory(int $patientId, ?array $user = null): bool
    {
        return $this->canViewClinicalContext('view_laboratory', $patientId, $user);
    }

    public function canCreateLaboratoryRequest(
        array $encounter,
        ?array $user = null,
        string $requestSource = 'Clinical'
    ): bool {
        return $this->canMutateLaboratory(
            'create_laboratory_request',
            $encounter,
            $user,
            $requestSource
        );
    }

    public function canProcessLaboratoryRequest(
        array $encounter,
        ?array $user = null
    ): bool {
        return $this->canMutateLaboratory(
            'process_laboratory_request',
            $encounter,
            $user
        );
    }

    public function canEnterLaboratoryResult(
        array $encounter,
        ?array $user = null
    ): bool {
        return $this->canMutateLaboratory(
            'enter_laboratory_result',
            $encounter,
            $user
        );
    }

    public function canEditLaboratoryResult(
        array $encounter,
        ?array $user = null
    ): bool {
        return $this->canMutateLaboratory(
            'edit_laboratory_result',
            $encounter,
            $user
        );
    }

    public function canCompleteLaboratoryRequest(
        array $encounter,
        ?array $user = null
    ): bool {
        return $this->canMutateLaboratory(
            'complete_laboratory_request',
            $encounter,
            $user
        );
    }

    public function canViewRadiology(int $patientId, ?array $user = null): bool
    {
        return $this->canViewClinicalContext('view_radiology', $patientId, $user);
    }

    public function canCreateRadiologyRequest(
        array $encounter,
        ?array $user = null,
        string $requestSource = 'Clinical'
    ): bool {
        return $this->canMutateRadiology('create_radiology_request', $encounter, $user, $requestSource);
    }

    public function canProcessRadiologyRequest(array $encounter, ?array $user = null): bool
    {
        return $this->canMutateRadiology('process_radiology_request', $encounter, $user);
    }

    public function canEnterRadiologyReport(array $encounter, ?array $user = null): bool
    {
        return $this->canMutateRadiology('enter_radiology_report', $encounter, $user);
    }

    public function canEnterRadiologyResult(array $encounter, ?array $user = null): bool
    {
        return $this->canEnterRadiologyReport($encounter, $user);
    }

    public function canEditRadiologyReport(array $encounter, ?array $user = null): bool
    {
        return $this->canMutateRadiology('edit_radiology_report', $encounter, $user);
    }

    public function canEditRadiologyResult(array $encounter, ?array $user = null): bool
    {
        return $this->canEditRadiologyReport($encounter, $user);
    }

    public function canCompleteRadiologyRequest(array $encounter, ?array $user = null): bool
    {
        return $this->canMutateRadiology('complete_radiology_request', $encounter, $user);
    }

    public function canViewEcg(int $patientId, ?array $user = null): bool
    {
        return $this->canViewClinicalContext('view_ecg', $patientId, $user);
    }

    public function canCreateEcgRequest(
        array $encounter,
        ?array $user = null,
        string $requestSource = 'Clinical'
    ): bool {
        return $this->canMutateEcg('create_ecg_request', $encounter, $user, $requestSource);
    }

    public function canProcessEcgRequest(array $encounter, ?array $user = null): bool
    {
        return $this->canMutateEcg('process_ecg_request', $encounter, $user);
    }

    public function canUploadEcgChart(array $encounter, ?array $user = null): bool
    {
        return $this->canMutateEcg('upload_ecg_chart', $encounter, $user);
    }

    public function canEditEcgReport(array $encounter, ?array $user = null): bool
    {
        return $this->canMutateEcg('edit_ecg_report', $encounter, $user);
    }

    public function canCompleteEcgRequest(array $encounter, ?array $user = null): bool
    {
        return $this->canMutateEcg('complete_ecg_request', $encounter, $user);
    }

    public function canViewPop(int $patientId, ?array $user = null): bool
    {
        return $this->canViewClinicalContext('view_pop', $patientId, $user);
    }

    public function canCreatePopRequest(
        array $encounter,
        ?array $user = null,
        string $requestSource = 'Clinical'
    ): bool {
        return $this->canMutatePop('create_pop_request', $encounter, $user, $requestSource);
    }

    public function canProcessPopRequest(array $encounter, ?array $user = null): bool
    {
        return $this->canMutatePop('process_pop_request', $encounter, $user);
    }

    public function canRecordPopProcedure(array $encounter, ?array $user = null): bool
    {
        return $this->canMutatePop('record_pop_procedure', $encounter, $user);
    }

    public function canEditPopRecord(array $encounter, ?array $user = null): bool
    {
        return $this->canMutatePop('edit_pop_record', $encounter, $user);
    }

    public function canCompletePopRequest(array $encounter, ?array $user = null): bool
    {
        return $this->canMutatePop('complete_pop_request', $encounter, $user);
    }

    /*
    |--------------------------------------------------------------------------
    | Physiotherapy Authorization
    |--------------------------------------------------------------------------
    */

    public function canViewPhysiotherapy(int $patientId, ?array $user = null): bool
    {
        return $this->canViewClinicalContext('view_physiotherapy', $patientId, $user);
    }

    public function canCreatePhysiotherapy(
        array $encounter,
        ?array $user = null,
        string $recordSource = 'Clinical'
    ): bool {
        return $this->canMutatePhysiotherapy('create_physiotherapy', $encounter, $user, $recordSource);
    }

    public function canCreatePhysiotherapyRequest(
        array $encounter,
        ?array $user = null,
        string $recordSource = 'Clinical'
    ): bool {
        return $this->canCreatePhysiotherapy($encounter, $user, $recordSource);
    }

    public function canEditPhysiotherapy(array $encounter, ?array $user = null): bool
    {
        return $this->canMutatePhysiotherapy('edit_physiotherapy', $encounter, $user);
    }

    public function canEditPhysiotherapyResult(array $encounter, ?array $user = null): bool
    {
        return $this->canEditPhysiotherapy($encounter, $user);
    }

    public function canManagePhysiotherapySessions(array $encounter, ?array $user = null): bool
    {
        return $this->canMutatePhysiotherapy('manage_physiotherapy_sessions', $encounter, $user);
    }

    public function canProcessPhysiotherapyRequest(array $encounter, ?array $user = null): bool
    {
        return $this->canManagePhysiotherapySessions($encounter, $user);
    }

    public function canEnterPhysiotherapyResult(array $encounter, ?array $user = null): bool
    {
        return $this->canManagePhysiotherapySessions($encounter, $user);
    }

    public function canCompletePhysiotherapy(array $encounter, ?array $user = null): bool
    {
        return $this->canMutatePhysiotherapy('complete_physiotherapy', $encounter, $user);
    }

    public function canCompletePhysiotherapyRequest(array $encounter, ?array $user = null): bool
    {
        return $this->canCompletePhysiotherapy($encounter, $user);
    }

    /*
    |--------------------------------------------------------------------------
    | Theatre Authorization
    |--------------------------------------------------------------------------
    */

    public function canViewTheatre(array $encounter, ?array $user = null): bool
    {
        $user = $user ?? $this->currentUser();
        return $this->isAdministrator($user)
            || ($this->hasPermission('view_theatre', $user)
                && $this->canViewEncounter($encounter, $user));
    }

    public function canCreateTheatre(array $encounter, ?array $user = null): bool
    {
        return $this->canMutateTheatre('create_theatre', $encounter, $user);
    }

    public function canEditTheatre(array $encounter, ?array $user = null): bool
    {
        return $this->canMutateTheatre('edit_theatre', $encounter, $user);
    }

    public function canCompleteTheatre(array $encounter, ?array $user = null): bool
    {
        return $this->canMutateTheatre('complete_theatre', $encounter, $user);
    }

    public function canViewPharmacy(int $patientId, ?array $user = null): bool
    {
        return $this->canViewClinicalContext('view_pharmacy', $patientId, $user);
    }

    public function canViewLaboratoryWorklist(?array $user = null): bool
    {
        return $this->canViewDepartmentWorklist(
            $user,
            'view_laboratory',
            ['Laboratory Scientist'],
            ['Laboratory']
        );
    }

    public function canViewRadiologyWorklist(?array $user = null): bool
    {
        return $this->canViewDepartmentWorklist(
            $user,
            'view_radiology',
            ['Radiographer'],
            ['Radiology', 'X-Ray']
        );
    }

    public function canViewEcgWorklist(?array $user = null): bool
    {
        return $this->canViewDepartmentWorklist(
            $user,
            'view_ecg',
            ['ECG Technician'],
            ['ECG']
        );
    }

    public function canViewPopWorklist(?array $user = null): bool
    {
        return $this->canViewDepartmentWorklist(
            $user,
            'view_pop',
            ['Plaster Technician', 'POP Technician'],
            ['Plaster', 'POP']
        );
    }

    public function canViewPhysiotherapyWorklist(?array $user = null): bool
    {
        return $this->canViewDepartmentWorklist(
            $user,
            'view_physiotherapy',
            ['Physiotherapist'],
            ['Physiotherapy', 'Physio', 'Rehabilitation']
        );
    }

    public function canViewPharmacyWorklist(?array $user = null): bool
    {
        return $this->canViewDepartmentWorklist(
            $user,
            'view_pharmacy',
            ['Pharmacist'],
            ['Pharmacy']
        );
    }

    public function canCreatePrescription(
        array $encounter,
        ?array $user = null,
        string $source = 'Clinical'
    ): bool {
        return $this->canMutatePharmacy('create_prescription', $encounter, $user, $source);
    }

    public function canEditPrescription(
        array $encounter,
        ?array $user = null,
        string $source = 'Clinical'
    ): bool {
        return $this->canMutatePharmacy('edit_prescription', $encounter, $user, $source);
    }

    public function canDispensePrescription(
        array $encounter,
        ?array $user = null
    ): bool {
        return $this->canMutatePharmacy('dispense_prescription', $encounter, $user);
    }

    public function canViewBillableItems(?array $user = null): bool
    {
        $user = $user ?? $this->currentUser();
        return $this->isAdministrator($user)
            || $this->hasPermission('view_billable_items', $user);
    }

    public function canViewBilling(?array $user = null): bool
    {
        $user = $user ?? $this->currentUser();
        return $this->isAdministrator($user)
            || $this->hasPermission('view_billing', $user);
    }

    public function canCreatePatientCharge(?array $user = null): bool
    {
        $user = $user ?? $this->currentUser();
        return $this->isAdministrator($user)
            || $this->hasPermission('create_patient_charge', $user);
    }

    public function canCancelPatientCharge(?array $user = null): bool
    {
        $user = $user ?? $this->currentUser();
        return $this->isAdministrator($user)
            || $this->hasPermission('cancel_patient_charge', $user);
    }

    public function canCreateBillingRequest(?array $user = null): bool
    {
        $user = $user ?? $this->currentUser();
        return $this->isAdministrator($user)
            || $this->hasPermission('create_billing_request', $user);
    }

    public function canViewBillingRequests(?array $user = null): bool
    {
        $user = $user ?? $this->currentUser();
        return $this->isAdministrator($user)
            || $this->hasPermission('view_billing_requests', $user);
    }

    public function canReviewBillingRequest(?array $user = null): bool
    {
        $user = $user ?? $this->currentUser();
        return $this->isAdministrator($user)
            || $this->hasPermission('review_billing_request', $user);
    }

    public function canCancelBillingRequest(?array $user = null): bool
    {
        $user = $user ?? $this->currentUser();
        return $this->isAdministrator($user)
            || $this->hasPermission('cancel_billing_request', $user);
    }

    public function canCreateInvoice(?array $user = null): bool
    {
        $user = $user ?? $this->currentUser();
        return $this->isAdministrator($user)
            || $this->hasPermission('create_invoice', $user);
    }

    public function canRecordPayment(?array $user = null): bool
    {
        $user = $user ?? $this->currentUser();
        return $this->isAdministrator($user)
            || $this->hasPermission('record_payment', $user);
    }

    public function canViewReceipts(?array $user = null): bool
    {
        $user = $user ?? $this->currentUser();
        return $this->isAdministrator($user)
            || $this->hasPermission('view_receipts', $user);
    }

    public function canViewBillingDiscounts(?array $user = null): bool
    {
        $user = $user ?? $this->currentUser();
        return $this->isAdministrator($user)
            || $this->hasPermission('view_billing_discounts', $user);
    }

    public function canApplyBillingDiscount(?array $user = null): bool
    {
        $user = $user ?? $this->currentUser();
        return $this->isAdministrator($user)
            || $this->hasPermission('apply_billing_discount', $user);
    }

    public function canCancelBillingDiscount(?array $user = null): bool
    {
        $user = $user ?? $this->currentUser();
        return $this->isAdministrator($user)
            || $this->hasPermission('cancel_billing_discount', $user);
    }

    public function canCreateBillableItems(?array $user = null): bool
    {
        $user = $user ?? $this->currentUser();
        return $this->isAdministrator($user)
            || $this->hasPermission('create_billable_items', $user);
    }

    public function canEditBillableItems(?array $user = null): bool
    {
        $user = $user ?? $this->currentUser();
        if (!$user) {
            return false;
        }
        return $this->isAdministrator($user)
            || $this->hasPermission('edit_billable_items', $user);
    }

    public function canCreateBillableItemType(string $itemType, ?array $user = null): bool
    {
        $user = $user ?? $this->currentUser();
        if (!$user || !$this->canCreateBillableItems($user)) {
            return false;
        }

        return $this->isAdministrator($user)
            || in_array(trim($itemType), ['Drug', 'Consumable'], true);
    }

    public function canEditBillableItemType(string $itemType, ?array $user = null): bool
    {
        $user = $user ?? $this->currentUser();
        if (!$user || !$this->canEditBillableItems($user)) {
            return false;
        }

        return $this->isAdministrator($user)
            || in_array(trim($itemType), ['Drug', 'Consumable'], true);
    }

    public function canManageBillableItemStatus(?array $user = null): bool
    {
        $user = $user ?? $this->currentUser();
        return $this->isAdministrator($user)
            || $this->hasPermission('manage_billable_item_status', $user);
    }

    public function canViewInventory(?array $user = null): bool
    {
        $user = $user ?? $this->currentUser();
        return $this->isAdministrator($user)
            || $this->hasPermission('view_inventory', $user);
    }

    public function canViewPharmacyDispensingInventory(?array $user = null): bool
    {
        $user = $user ?? $this->currentUser();
        return $this->isAdministrator($user)
            || (
                $this->hasPermission('dispense_prescription', $user)
                && ($this->roleMatches($user, ['Pharmacist']) || $this->activeDepartmentName($user) === 'Pharmacy')
            );
    }

    public function canManageInventoryItems(?array $user = null): bool
    {
        $user = $user ?? $this->currentUser();
        return $this->isAdministrator($user)
            || $this->hasPermission('manage_inventory_items', $user);
    }

    public function canReceiveStock(?array $user = null): bool
    {
        $user = $user ?? $this->currentUser();
        return $this->isAdministrator($user)
            || $this->hasPermission('receive_stock', $user);
    }

    public function canIssueStock(?array $user = null): bool
    {
        $user = $user ?? $this->currentUser();
        return $this->isAdministrator($user)
            || $this->hasPermission('issue_stock', $user);
    }

    public function canReturnStock(?array $user = null): bool
    {
        $user = $user ?? $this->currentUser();
        return $this->isAdministrator($user)
            || $this->hasPermission('return_stock', $user);
    }

    public function canAdjustStock(?array $user = null): bool
    {
        $user = $user ?? $this->currentUser();
        return $this->isAdministrator($user)
            || $this->hasPermission('adjust_stock', $user);
    }

    public function canViewStockLedger(?array $user = null): bool
    {
        $user = $user ?? $this->currentUser();
        if (!$user) {
            return false;
        }
        $department = $this->activeDepartmentName($user);
        return $this->isAdministrator($user)
            || $department === 'Pharmacy'
            || $this->roleMatches($user, ['Pharmacist'])
            || $this->hasPermission('view_stock_ledger', $user);
    }

    public function canViewPatientStockUsage(?array $user = null): bool
    {
        $user = $user ?? $this->currentUser();
        return $this->isAdministrator($user)
            || $this->hasPermission('view_patient_stock_usage', $user);
    }

    public function canRecordPatientStockUsage(?array $user = null): bool
    {
        $user = $user ?? $this->currentUser();
        return $this->isAdministrator($user)
            || $this->hasPermission('record_patient_stock_usage', $user);
    }

    public function canViewPatientCommunications(?array $user = null): bool
    {
        $user = $user ?? $this->currentUser();
        return $this->isAdministrator($user)
            || $this->hasPermission('view_patient_communications', $user);
    }

    public function canViewExternalSales(?array $user = null): bool
    {
        $user = $user ?? $this->currentUser();
        return $this->isAdministrator($user)
            || $this->hasPermission('view_external_sales', $user);
    }

    public function canViewStockRequests(?array $user = null): bool
    {
        $user = $user ?? $this->currentUser();
        return $this->isAdministrator($user)
            || $this->hasPermission('view_stock_requests', $user);
    }

    public function canCreateStockRequest(?array $user = null): bool
    {
        $user = $user ?? $this->currentUser();
        return $this->isAdministrator($user)
            || $this->hasPermission('create_stock_request', $user);
    }

    public function canReviewStockRequest(?array $user = null): bool
    {
        $user = $user ?? $this->currentUser();
        return $this->isAdministrator($user)
            || $this->hasPermission('review_stock_request', $user);
    }

    public function canIssueStockRequest(?array $user = null): bool
    {
        $user = $user ?? $this->currentUser();
        return $this->isAdministrator($user)
            || $this->hasPermission('issue_stock_request', $user);
    }

    public function canCancelStockRequest(?array $user = null): bool
    {
        $user = $user ?? $this->currentUser();
        return $this->isAdministrator($user)
            || $this->hasPermission('cancel_stock_request', $user);
    }

    public function canCreateExternalSale(?array $user = null): bool
    {
        $user = $user ?? $this->currentUser();
        return $this->isAdministrator($user)
            || $this->hasPermission('create_external_sale', $user);
    }

    public function canCancelExternalSale(?array $user = null): bool
    {
        $user = $user ?? $this->currentUser();
        return $this->isAdministrator($user)
            || $this->hasPermission('cancel_external_sale', $user);
    }

    public function canViewExternalSaleReceipts(?array $user = null): bool
    {
        $user = $user ?? $this->currentUser();
        return $this->isAdministrator($user)
            || $this->hasPermission('view_external_sale_receipts', $user);
    }

    public function canViewReports(?array $user = null): bool
    {
        $user = $user ?? $this->currentUser();
        return $this->isAdministrator($user)
            || $this->hasPermission('view_reports', $user);
    }

    public function canViewFinancialReports(?array $user = null): bool
    {
        $user = $user ?? $this->currentUser();
        return $this->isAdministrator($user)
            || $this->hasPermission('view_financial_reports', $user);
    }

    public function canViewInventoryReports(?array $user = null): bool
    {
        $user = $user ?? $this->currentUser();
        return $this->isAdministrator($user)
            || $this->hasPermission('view_inventory_reports', $user);
    }

    public function canViewClinicalReports(?array $user = null): bool
    {
        $user = $user ?? $this->currentUser();
        return $this->isAdministrator($user)
            || $this->hasPermission('view_clinical_reports', $user);
    }

    public function canViewEmergency(?array $user = null): bool
    {
        $user = $user ?? $this->currentUser();
        return $this->isAdministrator($user)
            || $this->canUseEmergencyWorkflow($user)
            || $this->hasPermission('view_emergency', $user);
    }

    public function canViewEmergencyWorklist(?array $user = null): bool
    {
        $user = $user ?? $this->currentUser();
        return $this->isAdministrator($user)
            || $this->canUseEmergencyWorkflow($user)
            || $this->hasPermission('view_emergency_worklist', $user)
            || $this->hasPermission('view_emergency', $user);
    }

    public function canViewEmergencyReports(?array $user = null): bool
    {
        $user = $user ?? $this->currentUser();
        return $this->isAdministrator($user)
            || $this->hasPermission('view_emergency_reports', $user);
    }

    public function canViewAdmissions(?array $user = null): bool
    {
        $user = $user ?? $this->currentUser();
        return $this->isAdministrator($user)
            || $this->hasPermission('view_admissions', $user);
    }

    public function canCreateAdmission(array $encounter, ?array $user = null): bool
    {
        return $this->canMutateAdmission('create_admission', $encounter, $user);
    }

    public function canTransferAdmission(array $encounter, ?array $user = null): bool
    {
        return $this->canMutateAdmission('transfer_admission', $encounter, $user);
    }

    public function canDischargeAdmission(array $encounter, ?array $user = null): bool
    {
        return $this->canMutateAdmission('discharge_admission', $encounter, $user);
    }

    public function canManageWardsBeds(?array $user = null): bool
    {
        $user = $user ?? $this->currentUser();
        return $this->isAdministrator($user)
            || $this->hasPermission('manage_wards_beds', $user);
    }

    /*
    |--------------------------------------------------------------------------
    | Consultation Authorization
    |--------------------------------------------------------------------------
    */

    public function canViewConsultation(array $encounter, ?array $user = null): bool
    {
        $user = $user ?? $this->currentUser();
        return $this->isAdministrator($user)
            || ($this->hasPermission('view_consultation', $user)
                && $this->canViewEncounter($encounter, $user));
    }

    public function canCreateConsultation(array $encounter, ?array $user = null): bool
    {
        return $this->canMutateConsultation('create_consultation', $encounter, $user);
    }

    public function canEditConsultation(array $encounter, ?array $user = null): bool
    {
        return $this->canMutateConsultation('edit_consultation', $encounter, $user);
    }

    public function canCompleteConsultation(array $encounter, ?array $user = null): bool
    {
        return $this->canMutateConsultation('complete_consultation', $encounter, $user);
    }

    public function canUseConsultationHandwriting(?array $user = null): bool
    {
        return $this->hasPermission('use_consultation_handwriting', $user ?? $this->currentUser());
    }

    public function canManageConfigurableForms(?array $user = null): bool
    {
        $user = $user ?? $this->currentUser();
        return $this->isAdministrator($user);
    }

    public function canViewStaffRecords(?array $user = null): bool
    {
        $user = $user ?? $this->currentUser();
        return $this->isAdministrator($user)
            || $this->hasPermission('view_staff_records', $user);
    }

    public function canEditStaffRecords(?array $user = null): bool
    {
        $user = $user ?? $this->currentUser();
        return $this->isAdministrator($user)
            || $this->hasPermission('edit_staff_records', $user);
    }

    public function canAccessPatientDirectory(?array $user = null): bool
    {
        $user = $user ?? $this->currentUser();
        if (!$user) {
            return false;
        }

        if ($this->isAdministrator($user)) {
            return true;
        }

        return !in_array((string)($user['role_name'] ?? ''), ['HR Officer', 'Manager'], true)
            && !in_array($this->activeDepartmentName($user), ['HR', 'Manager'], true);
    }

    public function canViewConfigurableFormResponses(?array $user = null): bool
    {
        $user = $user ?? $this->currentUser();
        return $this->isAdministrator($user);
    }

    public function logPatientDenied(
        ?int $userId,
        int $patientId,
        string $action,
        string $description
    ): void {
        require_once __DIR__ . '/AuditService.php';

        (new AuditService($this->pdo))->logPatient(
            $userId,
            $patientId,
            null,
            'Security',
            $action,
            $description,
            null,
            'WARNING',
            $action
        );
    }

    public function canAccessDepartment(
        int $departmentId,
        ?array $user = null
    ): bool {
        $user = $user ?? $this->currentUser();

        if (!$user || $departmentId <= 0) {
            return false;
        }

        if ($this->isAdministrator($user)) {
            return true;
        }

        if ($this->hasActiveDepartmentAssignment($departmentId, $user)) {
            return true;
        }

        return (int)($user['department_id'] ?? 0) === $departmentId;
    }

    public function canAccessEncounter(
        array $encounter,
        ?array $user = null
    ): bool {
        return $this->canViewEncounter($encounter, $user);
    }

    public function canTransferEncounter(
        array $encounter,
        ?array $user = null
    ): bool {
        $user = $user ?? $this->currentUser();

        return $this->hasPermission('transfer_encounter', $user)
            && ($encounter['current_department_received_status'] ?? '')
                === 'Received'
            && $this->isEditable($encounter);
    }

    public function canCancelEncounter(
        array $encounter,
        ?array $user = null
    ): bool {
        $user = $user ?? $this->currentUser();

        if (!$user || !$this->isEditable($encounter)) {
            return false;
        }

        if ($this->isAdministrator($user)) {
            return true;
        }

        return $this->hasPermission('change_encounter_status', $user)
            && $this->roleMatches($user, ['Receptionist', 'Records Officer', 'Doctor']);
    }

    public function canReopenEncounter(
        array $encounter,
        ?array $user = null
    ): bool {
        $user = $user ?? $this->currentUser();

        if (!$user || (string)($encounter['visit_status'] ?? '') !== 'Completed') {
            return false;
        }

        if ($this->isAdministrator($user)) {
            return true;
        }

        if (!$this->hasPermission('reopen_encounter', $user)) {
            return false;
        }

        if ($this->roleMatches($user, ['Records Officer'])) {
            return true;
        }

        return $this->roleMatches($user, ['Doctor'])
            && (int)($encounter['attending_doctor_id'] ?? 0) > 0
            && (int)($encounter['attending_doctor_id'] ?? 0)
                === (int)($user['id'] ?? 0);
    }

    public function canReceiveEncounter(
        array $encounter,
        ?array $pendingTransfer = null,
        ?array $user = null
    ): bool {
        $user = $user ?? $this->currentUser();

        if (!$this->hasPermission('receive_encounter', $user)
            || !$this->isEditable($encounter)
            || !$this->sameCurrentDepartment($encounter, $user)
        ) {
            return false;
        }

        return $pendingTransfer !== null
            && (int)$pendingTransfer['to_department_id']
                === (int)$encounter['current_department_id'];
    }

    public function canAssignDoctor(
        array $encounter,
        ?array $user = null
    ): bool {
        $user = $user ?? $this->currentUser();

        return $this->hasPermission('assign_doctor', $user)
            && ($encounter['current_department_received_status'] ?? '')
                === 'Received'
            && $this->isEditable($encounter);
    }

    public function canChangeEncounterStatus(
        array $encounter,
        ?array $user = null
    ): bool {
        $user = $user ?? $this->currentUser();

        return $this->hasPermission(
            'change_encounter_status',
            $user
        )
            && $this->sameCurrentDepartment($encounter, $user)
            && $this->isEditable($encounter);
    }

    public function canEditEncounter(
        array $encounter,
        ?array $user = null
    ): bool {
        $user = $user ?? $this->currentUser();

        return $this->hasPermission('edit_encounter', $user)
            && $this->sameCurrentDepartment($encounter, $user)
            && $this->isEditable($encounter);
    }

    public function canViewEncounter(
        array $encounter,
        ?array $user = null
    ): bool {
        $user = $user ?? $this->currentUser();

        return $user !== null;
    }

    public function canManageUsers(?array $user = null): bool
    {
        return $this->hasPermission(
            'manage_users',
            $user ?? $this->currentUser()
        );
    }

    public function canEditUserAccounts(?array $user = null): bool
    {
        return $this->hasPermission(
            'edit_user_accounts',
            $user ?? $this->currentUser()
        );
    }

    public function canResetUserPasswords(?array $user = null): bool
    {
        return $this->hasPermission(
            'reset_user_passwords',
            $user ?? $this->currentUser()
        );
    }

    public function canManageSettings(?array $user = null): bool
    {
        return $this->hasPermission(
            'manage_settings',
            $user ?? $this->currentUser()
        );
    }

    public function isAdministrator(?array $user = null): bool
    {
        $user = $user ?? $this->currentUser();

        return ($user['role_name'] ?? '') === 'Super Administrator'
            || ($user['department_name'] ?? '') === 'Super Administrator';
    }

    public function isAdministrationUser(?array $user = null): bool
    {
        $user = $user ?? $this->currentUser();

        return $this->isAdministrator($user)
            || ($user['role_name'] ?? '') === 'System Administrator'
            || ($user['department_name'] ?? '') === 'Administrator';
    }

    public function canViewAllDepartmentWorklists(?array $user = null): bool
    {
        $user = $user ?? $this->currentUser();
        return $this->isAdministrator($user)
            || ($user !== null && ($user['role_name'] ?? '') === 'System Administrator')
            || $this->hasPermission('view_all_department_worklists', $user);
    }

    public function logDenied(
        ?int $userId,
        ?int $visitId,
        string $action,
        string $description
    ): void {
        require_once __DIR__ . '/AuditService.php';

        (new AuditService($this->pdo))->log(
            $userId,
            $visitId,
            'Security',
            $action,
            $description
        );
    }

    private function canPerformClinicalSafetyAction(
        string $permission,
        int $patientId,
        array $allowedRoles,
        ?array $user
    ): bool {
        $user = $user ?? $this->currentUser();
        if ($this->isAdministrator($user)) {
            return true;
        }
        return $patientId > 0
            && $user !== null
            && in_array((string)($user['role_name'] ?? ''), $allowedRoles, true)
            && $this->hasPermission($permission, $user)
            && $this->canViewClinicalSafety($patientId, $user);
    }

    private function sameCurrentDepartment(
        array $encounter,
        ?array $user
    ): bool {
        if (!$user) {
            return false;
        }

        if ($this->isAdministrator($user)) {
            return true;
        }

        $departmentId = (int)($encounter['current_department_id'] ?? 0);

        $activeDepartmentId = $this->activeDepartmentId($user);
        if ($activeDepartmentId > 0) {
            return $departmentId === $activeDepartmentId;
        }

        return $departmentId === (int)($user['department_id'] ?? 0);
    }

    private function hasTreatmentRelationship(
        int $patientId,
        array $user
    ): bool {
        $userId = (int)($user['id'] ?? 0);
        $departmentId = $this->activeDepartmentId($user);

        if ($userId <= 0 || $departmentId <= 0) {
            return false;
        }

        if (($this->roleMatches($user, ['Physiotherapist'])
                || $this->activeDepartmentIn($user, ['Physiotherapy', 'Physio', 'Rehabilitation']))
            && $this->hasActivePhysiotherapyPatientAccess($patientId)
        ) {
            return true;
        }

        if ($this->hasRequestTreatmentRelationship($patientId, $user)) {
            return true;
        }

        try {
            $stmt = $this->pdo->prepare('
                SELECT 1
                FROM visits v
                WHERE v.patient_id = :patient_id
                  AND v.visit_status NOT IN (\'Completed\', \'Cancelled\')
                  AND (
                      v.current_department_id = :department_id
                      OR v.attending_doctor_id = :user_id
                  )
                LIMIT 1
            ');
            $stmt->execute([
                ':patient_id' => $patientId,
                ':department_id' => $departmentId,
                ':user_id' => $userId
            ]);

            return (bool)$stmt->fetchColumn();
        } catch (Throwable $exception) {
            return false;
        }
    }

    private function hasRequestTreatmentRelationship(
        int $patientId,
        array $user
    ): bool {
        $departmentId = $this->activeDepartmentId($user);
        $departmentName = $this->normalizeDepartmentName($this->activeDepartmentName($user));

        if ($patientId <= 0 || ($departmentId <= 0 && $departmentName === '')) {
            return false;
        }

        $requestTables = [];
        if (in_array($departmentName, ['laboratory', 'lab'], true)) {
            $requestTables[] = ['laboratory_requests', ['Requested', 'In Progress']];
        } elseif (in_array($departmentName, ['radiology', 'x-ray', 'xray'], true)) {
            $requestTables[] = ['radiology_requests', ['Requested', 'In Progress']];
        } elseif ($departmentName === 'ecg') {
            $requestTables[] = ['ecg_requests', ['Requested', 'In Progress']];
        } elseif (in_array($departmentName, ['plaster', 'pop'], true)) {
            $requestTables[] = ['pop_requests', ['Requested', 'In Progress']];
        } elseif (in_array($departmentName, ['physiotherapy', 'physio', 'rehabilitation'], true)) {
            $requestTables[] = ['physiotherapy_records', ['Active']];
        } elseif ($departmentName === 'theatre') {
            $requestTables[] = ['theatre_records', ['Draft']];
        } elseif ($departmentName === 'pharmacy') {
            $requestTables[] = ['prescriptions', ['Prescribed', 'Dispensed']];
        }

        foreach ($requestTables as [$table, $activeStatuses]) {
            if (!$this->tableExists($table)) {
                continue;
            }

            try {
                $statusPlaceholders = implode(',', array_fill(0, count($activeStatuses), '?'));
                $params = [$patientId];
                $departmentSql = '';
                if ($departmentId > 0) {
                    $departmentSql = ' AND (department_id IS NULL OR department_id = ?)';
                    $params[] = $departmentId;
                }
                foreach ($activeStatuses as $status) {
                    $params[] = $status;
                }

                $stmt = $this->pdo->prepare(
                    'SELECT 1 FROM ' . $table . '
                     WHERE patient_id = ?'
                     . $departmentSql . '
                       AND status IN (' . $statusPlaceholders . ')
                     LIMIT 1'
                );
                $stmt->execute($params);
                if ($stmt->fetchColumn()) {
                    return true;
                }
            } catch (Throwable) {
                continue;
            }
        }

        return false;
    }

    private function hasActivePhysiotherapyPatientAccess(int $patientId): bool
    {
        if ($patientId <= 0 || !$this->tableExists('physiotherapy_patient_access')) {
            return false;
        }

        try {
            $stmt = $this->pdo->prepare('
                SELECT 1
                FROM physiotherapy_patient_access
                WHERE patient_id = :patient_id
                  AND valid_until >= CURDATE()
                LIMIT 1
            ');
            $stmt->execute([':patient_id' => $patientId]);

            return (bool)$stmt->fetchColumn();
        } catch (Throwable) {
            return false;
        }
    }

    private function canMutateTheatre(
        string $permission,
        array $encounter,
        ?array $user
    ): bool {
        $user = $user ?? $this->currentUser();
        if (!$user) {
            return false;
        }

        if ($this->isAdministrator($user)) {
            return true;
        }

        if (!$this->hasPermission($permission, $user)
            || !$this->canViewEncounter($encounter, $user)
            || !$this->isEditable($encounter)) {
            return false;
        }

        if ($this->roleMatches($user, ['Doctor', 'Emergency Doctor'])) {
            return true;
        }

        if ($this->isEmergencyEncounter($encounter)
            && $this->roleMatches($user, ['Emergency Doctor'])
            && $this->canUseEmergencyWorkflow($user)
        ) {
            return true;
        }

        return ($this->roleMatches($user, ['Theatre Staff'])
                || in_array($this->activeDepartmentName($user), ['Theatre', 'Operating Theatre', 'Surgical Theatre'], true))
            && $this->encounterInDepartment($encounter, ['Theatre', 'Operating Theatre', 'Surgical Theatre']);
    }

    private function activeDepartmentId(array $user): int
    {
        $activeDepartmentId = (int)(
            $user['active_department_id']
            ?? $_SESSION['active_department_id']
            ?? 0
        );

        if ($activeDepartmentId > 0
            && $this->hasActiveDepartmentAssignment($activeDepartmentId, $user)
        ) {
            return $activeDepartmentId;
        }

        return (int)($user['department_id'] ?? 0);
    }

    private function activeDepartmentName(array $user): string
    {
        return (string)(
            $user['active_department_name']
            ?? $_SESSION['active_department_name']
            ?? $user['department_name']
            ?? ''
        );
    }

    private function activeDepartmentIn(array $user, array $departmentNames): bool
    {
        return $this->departmentNameMatches($this->activeDepartmentName($user), $departmentNames);
    }

    private function departmentNameMatches(?string $candidate, array $departmentNames): bool
    {
        $candidate = $this->normalizeDepartmentName($candidate);
        if ($candidate === '') {
            return false;
        }

        foreach ($departmentNames as $departmentName) {
            if ($candidate === $this->normalizeDepartmentName((string)$departmentName)) {
                return true;
            }
        }

        return false;
    }

    private function normalizeDepartmentName(?string $departmentName): string
    {
        return mb_strtolower(trim((string)$departmentName));
    }

    private function canViewDepartmentWorklist(
        ?array $user,
        string $permission,
        array $ownerRoles,
        array $ownerDepartments
    ): bool {
        $user = $user ?? $this->currentUser();
        if (!$user) {
            return false;
        }

        if ($this->isAdministrator($user)) {
            return true;
        }

        return $this->hasPermission($permission, $user)
            && (
                $this->roleMatches($user, $ownerRoles)
                || $this->activeDepartmentIn($user, $ownerDepartments)
            );
    }

    private function isEditable(array $encounter): bool
    {
        return !in_array(
            $encounter['visit_status'] ?? null,
            ['Completed', 'Cancelled'],
            true
        );
    }

    private function currentUser(): ?array
    {
        if (!empty($_SESSION['user'])) {
            return $_SESSION['user'];
        }

        $config = require __DIR__ . '/../config/app.php';

        if (($config['app']['environment'] ?? 'production') === 'development') {
            return [
                'id' => 1,
                'role_name' => 'Super Administrator',
                'department_name' => 'Super Administrator',
                'department_id' => 1
            ];
        }

        return null;
    }

    private function databasePermissionResult(
        string $permission,
        array $user
    ): ?bool {
        $roleId = (int)($user['role_id'] ?? 0);
        $userId = (int)($user['id'] ?? 0);

        if ($userId > 0) {
            try {
                $userStmt = $this->pdo->prepare('
                    SELECT up.effect
                    FROM permissions p
                    INNER JOIN user_permissions up ON up.permission_id = p.id
                    WHERE p.permission_key = :permission_key
                      AND p.is_active = 1
                      AND up.user_id = :user_id
                    LIMIT 1
                ');
                $userStmt->execute([
                    ':permission_key' => $permission,
                    ':user_id' => $userId
                ]);
                $effect = $userStmt->fetchColumn();

                if ($effect === 'Allow') {
                    return true;
                }

                if ($effect === 'Deny') {
                    return false;
                }
            } catch (Throwable $exception) {
                // Older databases may not have user permission overrides yet.
            }
        }

        if ($roleId <= 0 && $userId > 0) {
            try {
                $roleStmt = $this->pdo->prepare('
                    SELECT role_id
                    FROM users
                    WHERE id = :user_id
                    LIMIT 1
                ');
                $roleStmt->execute([':user_id' => $userId]);
                $roleId = (int)$roleStmt->fetchColumn();
            } catch (Throwable $exception) {
                $roleId = 0;
            }
        }

        if ($roleId <= 0) {
            return null;
        }

        try {
            $stmt = $this->pdo->prepare('
                SELECT p.id, rp.id AS role_permission_id, r.is_active AS role_active
                FROM permissions p
                INNER JOIN roles r ON r.id = :role_id
                LEFT JOIN role_permissions rp
                    ON rp.permission_id = p.id
                   AND rp.role_id = r.id
                WHERE p.permission_key = :permission_key
                LIMIT 1
            ');
            $stmt->execute([
                ':role_id' => $roleId,
                ':permission_key' => $permission
            ]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$row) {
                return null;
            }

            return !empty($row['role_permission_id'])
                && (bool)$row['role_active'];
        } catch (Throwable $exception) {
            return null;
        }
    }

    private function hasUserPermissionOverride(
        string $permission,
        array $user,
        string $requiredEffect
    ): bool {
        $userId = (int)($user['id'] ?? 0);
        if ($userId <= 0) {
            return false;
        }

        try {
            $stmt = $this->pdo->prepare('
                SELECT up.effect
                FROM permissions p
                INNER JOIN user_permissions up ON up.permission_id = p.id
                WHERE p.permission_key = :permission_key
                  AND p.is_active = 1
                  AND up.user_id = :user_id
                LIMIT 1
            ');
            $stmt->execute([
                ':permission_key' => $permission,
                ':user_id' => $userId
            ]);

            return (string)$stmt->fetchColumn() === $requiredEffect;
        } catch (Throwable $exception) {
            return false;
        }
    }

    private function hasActiveDepartmentAssignment(
        int $departmentId,
        array $user
    ): bool {
        $activeDepartmentId = (int)(
            $user['active_department_id']
            ?? $_SESSION['active_department_id']
            ?? 0
        );

        if ($activeDepartmentId <= 0 || $activeDepartmentId !== $departmentId) {
            return false;
        }

        $userId = (int)($user['id'] ?? 0);

        if ($userId <= 0) {
            return false;
        }

        try {
            $stmt = $this->pdo->prepare('
                SELECT 1
                FROM user_departments ud
                INNER JOIN departments d ON d.id = ud.department_id
                WHERE ud.user_id = :user_id
                  AND ud.department_id = :department_id
                  AND ud.is_active = 1
                  AND d.is_active = 1
                LIMIT 1
            ');
            $stmt->execute([
                ':user_id' => $userId,
                ':department_id' => $departmentId
            ]);
            return (bool)$stmt->fetchColumn();
        } catch (Throwable $exception) {
            return false;
        }
    }

    private function roleMatches(array $user, array $canonicalNames): bool
    {
        $roleName = trim((string)($user['role_name'] ?? ''));
        return in_array($roleName, $canonicalNames, true);
    }

    private function isClinicalCrossViewRole(array $user): bool
    {
        return $this->roleMatches($user, [
            'Doctor',
            'Nurse',
            'Laboratory Scientist',
            'Radiographer',
            'ECG Technician',
            'Plaster Technician', 'POP Technician',
            'Physiotherapist',
            'Theatre Staff',
            'Pharmacist',
            'Records Officer',
        ]);
    }

    private function canViewClinicalContext(
        string $permission,
        int $patientId,
        ?array $user = null
    ): bool {
        $user = $user ?? $this->currentUser();
        if (!$user || $patientId <= 0) {
            return false;
        }

        if ($this->isAdministrator($user)) {
            return true;
        }

        if (!$this->hasPermission($permission, $user)) {
            return false;
        }

        return $this->canViewMedicalRecord($patientId, $user);
    }

    private function canPerformLongitudinalAction(
        string $permission,
        int $patientId,
        array $allowedRoles,
        ?array $user = null
    ): bool {
        $user = $user ?? $this->currentUser();
        if (!$user || $patientId <= 0) {
            return false;
        }
        if ($this->isAdministrator($user)) {
            return true;
        }
        return $this->hasPermission($permission, $user)
            && $this->roleMatches($user, $allowedRoles)
            && $this->canViewMedicalRecord($patientId, $user);
    }

    private function canPerformDocumentAction(
        string $permission,
        int $patientId,
        array $allowedRoles,
        ?array $user = null
    ): bool {
        $user = $user ?? $this->currentUser();
        if (!$user || $patientId <= 0) {
            return false;
        }
        if ($this->isAdministrator($user)) {
            return true;
        }
        return $this->hasPermission($permission, $user)
            && $this->roleMatches($user, $allowedRoles)
            && $this->canViewMedicalRecord($patientId, $user);
    }

    private function canMutateConsultation(
        string $permission,
        array $encounter,
        ?array $user = null
    ): bool {
        $user = $user ?? $this->currentUser();
        if (!$user) {
            return false;
        }

        if (in_array((string)($encounter['visit_status'] ?? ''), ['Completed', 'Cancelled'], true)) {
            return false;
        }

        if ($this->isAdministrator($user)) {
            return true;
        }

        return $this->hasPermission($permission, $user)
            && $this->roleMatches($user, ['Doctor'])
            && $this->canViewEncounter($encounter, $user);
    }

    private function canMutateNursing(
        string $permission,
        array $encounter,
        ?array $user = null
    ): bool {
        $user = $user ?? $this->currentUser();
        if (!$user) {
            return false;
        }

        if ($this->isAdministrator($user)) {
            return true;
        }

        if (in_array((string)($encounter['visit_status'] ?? ''), ['Completed', 'Cancelled'], true)) {
            return false;
        }

        if (!$this->canViewEncounter($encounter, $user)) {
            return false;
        }

        if ($this->hasUserPermissionOverride($permission, $user, 'Deny')) {
            return false;
        }

        if ($this->canUseEmergencyNursingForEncounter($encounter, $user)) {
            return true;
        }

        return $this->hasPermission($permission, $user)
            && ($this->roleMatches($user, ['Nurse']) || $this->activeDepartmentName($user) === 'Nursing');
    }

    private function canUseEmergencyNursingForEncounter(array $encounter, array $user): bool
    {
        if (!$this->canUseEmergencyClinicalForEncounter($encounter, $user)) {
            return false;
        }

        return $this->roleMatches($user, ['Emergency Doctor', 'Emergency Nurse', 'Triage Nurse'])
            || ($this->roleMatches($user, ['Doctor', 'Nurse']) && $this->activeDepartmentName($user) === 'Emergency')
            || $this->activeDepartmentName($user) === 'Nursing';
    }

    private function canUseEmergencyClinicalForEncounter(array $encounter, array $user): bool
    {
        if (!$this->isEmergencyEncounter($encounter)) {
            return false;
        }

        if (!$this->canUseEmergencyWorkflow($user)) {
            return false;
        }

        return $this->roleMatches($user, ['Emergency Doctor', 'Emergency Nurse', 'Triage Nurse'])
            || ($this->roleMatches($user, ['Doctor', 'Nurse']) && $this->activeDepartmentName($user) === 'Emergency');
    }

    private function isEmergencyEncounter(array $encounter): bool
    {
        foreach (['visit_type', 'visit_status', 'department_name', 'current_department_name'] as $key) {
            if (strcasecmp(trim((string)($encounter[$key] ?? '')), 'Emergency') === 0) {
                return true;
            }
        }

        return false;
    }

    private function canMutateLaboratory(
        string $permission,
        array $encounter,
        ?array $user = null,
        string $requestSource = 'Clinical'
    ): bool {
        $user = $user ?? $this->currentUser();
        if (!$user) {
            return false;
        }

        if ($permission === 'create_laboratory_request' && strtoupper(trim($requestSource)) === 'DIRECT') {
            return false;
        }

        if ($this->isAdministrator($user)) {
            return true;
        }

        if (in_array((string)($encounter['visit_status'] ?? ''), ['Completed', 'Cancelled'], true)) {
            return false;
        }

        if (!$this->hasPermission($permission, $user)) {
            return false;
        }

        return match ($permission) {
            'create_laboratory_request' => $this->roleMatches($user, ['Doctor', 'Emergency Doctor'])
                && $this->canViewEncounter($encounter, $user),
            'process_laboratory_request',
            'enter_laboratory_result',
            'edit_laboratory_result',
            'complete_laboratory_request' => $this->roleMatches($user, ['Laboratory Scientist'])
                || $this->activeDepartmentIn($user, ['Laboratory', 'Lab']),
            default => false
        };
    }

    private function canMutateRadiology(
        string $permission,
        array $encounter,
        ?array $user = null,
        string $requestSource = 'Clinical'
    ): bool {
        $user = $user ?? $this->currentUser();
        if (!$user) {
            return false;
        }

        if ($permission === 'create_radiology_request' && strtoupper(trim($requestSource)) === 'DIRECT') {
            return false;
        }

        if ($this->isAdministrator($user)) {
            return true;
        }

        if (in_array((string)($encounter['visit_status'] ?? ''), ['Completed', 'Cancelled'], true)) {
            return false;
        }

        if (!$this->hasPermission($permission, $user)) {
            return false;
        }

        return match ($permission) {
            'create_radiology_request' => $this->roleMatches($user, ['Doctor', 'Emergency Doctor'])
                && $this->canViewEncounter($encounter, $user),
            'process_radiology_request',
            'enter_radiology_report',
            'edit_radiology_report',
            'complete_radiology_request' => ($this->roleMatches($user, ['Radiographer']) || in_array($this->activeDepartmentName($user), ['Radiology', 'X-Ray'], true))
                && $this->canViewRadiology((int)($encounter['patient_id'] ?? 0), $user),
            default => false
        };
    }

    private function canMutateEcg(
        string $permission,
        array $encounter,
        ?array $user = null,
        string $requestSource = 'Clinical'
    ): bool {
        $user = $user ?? $this->currentUser();
        if (!$user) {
            return false;
        }

        if ($permission === 'create_ecg_request' && strtoupper(trim($requestSource)) === 'DIRECT') {
            return false;
        }

        if ($this->isAdministrator($user)) {
            return true;
        }

        if (in_array((string)($encounter['visit_status'] ?? ''), ['Completed', 'Cancelled'], true)) {
            return false;
        }

        if (!$this->hasPermission($permission, $user)) {
            return false;
        }

        return match ($permission) {
            'create_ecg_request' => $this->roleMatches($user, ['Doctor', 'Emergency Doctor'])
                && $this->canViewEncounter($encounter, $user),
            'process_ecg_request',
            'upload_ecg_chart',
            'edit_ecg_report',
            'complete_ecg_request' => (
                $this->roleMatches($user, ['ECG Technician'])
                || $this->activeDepartmentName($user) === 'ECG'
            ) && $this->canViewEcg((int)($encounter['patient_id'] ?? 0), $user),
            default => false
        };
    }

    private function canMutatePop(
        string $permission,
        array $encounter,
        ?array $user = null,
        string $requestSource = 'Clinical'
    ): bool {
        $user = $user ?? $this->currentUser();
        if (!$user) {
            return false;
        }

        if ($permission === 'create_pop_request' && strtoupper(trim($requestSource)) === 'DIRECT') {
            return false;
        }

        if ($this->isAdministrator($user)) {
            return true;
        }

        if (in_array((string)($encounter['visit_status'] ?? ''), ['Completed', 'Cancelled'], true)) {
            return false;
        }

        if (!$this->hasPermission($permission, $user)) {
            return false;
        }

        return match ($permission) {
            'create_pop_request' => $this->roleMatches($user, ['Doctor', 'Emergency Doctor'])
                && $this->canViewEncounter($encounter, $user),
            'process_pop_request',
            'record_pop_procedure',
            'edit_pop_record',
            'complete_pop_request' => (
                $this->roleMatches($user, ['Plaster Technician', 'POP Technician'])
                || $this->activeDepartmentIn($user, ['Plaster', 'POP'])
            ),
            default => false
        };
    }

    private function canMutatePharmacy(
        string $permission,
        array $encounter,
        ?array $user = null,
        string $source = 'Clinical'
    ): bool {
        $user = $user ?? $this->currentUser();
        if (!$user) {
            return false;
        }

        if (in_array($permission, ['create_prescription', 'edit_prescription'], true)
            && strtoupper(trim($source)) === 'DIRECT'
        ) {
            return false;
        }

        if ($this->isAdministrator($user)) {
            return true;
        }

        if (in_array((string)($encounter['visit_status'] ?? ''), ['Completed', 'Cancelled'], true)) {
            return false;
        }

        if (!$this->hasPermission($permission, $user)) {
            return false;
        }

        return match ($permission) {
            'create_prescription',
            'edit_prescription' => $this->roleMatches($user, ['Doctor', 'Emergency Doctor'])
                && $this->canViewEncounter($encounter, $user),
            'dispense_prescription' => ($this->roleMatches($user, ['Pharmacist']) || $this->activeDepartmentName($user) === 'Pharmacy')
                && $this->canViewPharmacy((int)($encounter['patient_id'] ?? 0), $user),
            default => false
        };
    }

    private function canMutatePhysiotherapy(
        string $permission,
        array $encounter,
        ?array $user = null,
        string $recordSource = 'Clinical'
    ): bool {
        $user = $user ?? $this->currentUser();
        if (!$user) {
            return false;
        }

        if ($permission === 'create_physiotherapy' && strtoupper(trim($recordSource)) === 'DIRECT') {
            return false;
        }

        if ($this->isAdministrator($user)) {
            return true;
        }

        if (in_array((string)($encounter['visit_status'] ?? ''), ['Completed', 'Cancelled'], true)) {
            return false;
        }

        if (!$this->hasPermission($permission, $user)) {
            return false;
        }

        return match ($permission) {
            'create_physiotherapy' => $this->roleMatches($user, ['Doctor', 'Emergency Doctor'])
                && $this->canViewEncounter($encounter, $user),
            'edit_physiotherapy',
            'manage_physiotherapy_sessions',
            'complete_physiotherapy' => ($this->roleMatches($user, ['Physiotherapist']) || $this->activeDepartmentIn($user, ['Physiotherapy', 'Physio', 'Rehabilitation']))
                && $this->canViewEncounter($encounter, $user),
            default => false
        };
    }

    private function canMutateVitalSigns(
        string $permission,
        array $encounter,
        ?array $user = null
    ): bool {
        $user = $user ?? $this->currentUser();
        if (!$user) {
            return false;
        }

        if (in_array((string)($encounter['visit_status'] ?? ''), ['Completed', 'Cancelled'], true)) {
            return false;
        }

        if ($this->isAdministrator($user)) {
            return true;
        }

        if ($this->canUseEmergencyClinicalForEncounter($encounter, $user)) {
            return $this->canViewEncounter($encounter, $user);
        }

        return $this->hasPermission($permission, $user)
            && $this->roleMatches($user, ['Doctor', 'Emergency Doctor', 'Nurse', 'Emergency Nurse', 'Triage Nurse'])
            && $this->canViewEncounter($encounter, $user);
    }

    private function canMutateAdmission(
        string $permission,
        array $encounter,
        ?array $user = null
    ): bool {
        $user = $user ?? $this->currentUser();
        if (!$user) {
            return false;
        }

        if (in_array((string)($encounter['visit_status'] ?? ''), ['Completed', 'Cancelled'], true)) {
            return false;
        }

        if ($this->isAdministrator($user)) {
            return true;
        }

        return $this->hasPermission($permission, $user)
            && $this->canViewEncounter($encounter, $user);
    }

    private function encounterInDepartment(array $encounter, array $departmentNames): bool
    {
        $currentNames = [
            $encounter['department_name'] ?? null,
            $encounter['current_department_name'] ?? null,
            $encounter['current_department'] ?? null,
            $encounter['visit_status'] ?? null,
        ];

        foreach ($currentNames as $currentName) {
            if ($this->departmentNameMatches((string)$currentName, $departmentNames)) {
                return true;
            }
        }

        $currentId = (int)($encounter['current_department_id'] ?? 0);
        if ($currentId <= 0) {
            return false;
        }

        try {
            $normalizedNames = array_map(fn ($name) => $this->normalizeDepartmentName((string)$name), $departmentNames);
            $placeholders = implode(',', array_fill(0, count($normalizedNames), '?'));
            $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM departments WHERE id = ? AND LOWER(TRIM(department_name)) IN ($placeholders)");
            $stmt->execute(array_merge([$currentId], $normalizedNames));
            return (int)$stmt->fetchColumn() > 0;
        } catch (Throwable) {
            return false;
        }
    }

    private function tableExists(string $table): bool
    {
        try {
            $stmt = $this->pdo->prepare('
                SELECT COUNT(*)
                FROM information_schema.tables
                WHERE table_schema = DATABASE()
                  AND table_name = :table_name
            ');
            $stmt->execute([':table_name' => $table]);
            return (bool)$stmt->fetchColumn();
        } catch (Throwable) {
            return false;
        }
    }

    private function audit(int $userId, string $action, string $description): void
    {
        require_once __DIR__ . '/AuditService.php';
        (new AuditService($this->pdo))->log(
            $userId,
            null,
            'Administration',
            $action,
            $description
        );
    }

    private function rollback(): void
    {
        if ($this->pdo->inTransaction()) {
            $this->pdo->rollBack();
        }
    }
}
