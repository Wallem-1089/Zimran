<?php

declare(strict_types=1);

require_once __DIR__ . '/AuditService.php';
require_once __DIR__ . '/ClinicalBillingGateService.php';
require_once __DIR__ . '/PermissionService.php';

class DressingRequestService
{
    private AuditService $auditService;
    private ClinicalBillingGateService $billingGateService;

    public function __construct(private PDO $pdo, ?PermissionService $permissions = null)
    {
        $this->permissionService = $permissions ?? new PermissionService($pdo);
        $this->auditService = new AuditService($pdo);
        $this->billingGateService = new ClinicalBillingGateService($pdo);
    }

    private PermissionService $permissionService;

    public function create(array $data, array $user): array
    {
        try {
            $visit = $this->visit((int)($data['visit_id'] ?? 0));
            $isDoctorOrigin = $this->permissionService->isAdministrator($user)
                || in_array((string)($user['role_name'] ?? ''), ['Doctor', 'Emergency Doctor'], true)
                || in_array((string)($user['department_name'] ?? ''), ['Doctor', 'Emergency'], true);
            if (!$visit || !$this->permissionService->canCreateConsultation($visit, $user)
                || !$this->permissionService->hasPermission('create_dressing_request', $user)
                || !$isDoctorOrigin) {
                return $this->failure(['You are not allowed to request dressing care.']);
            }

            $woundSite = trim((string)($data['wound_site'] ?? ''));
            $notes = trim((string)($data['request_notes'] ?? ''));
            $priority = in_array((string)($data['priority'] ?? ''), ['Routine', 'Urgent'], true)
                ? (string)$data['priority'] : 'Routine';
            if ($woundSite === '') {
                return $this->failure(['Wound site or dressing reason is required.']);
            }

            $departmentId = $this->departmentId('Nursing');
            $billableId = (int)($data['billable_item_id'] ?? 0);
            $billableStmt = $this->pdo->prepare('SELECT id, item_name FROM billable_items
                WHERE id = :id AND is_active = 1 AND item_type = "Service" AND department_id = :department_id LIMIT 1');
            $billableStmt->execute([':id' => $billableId, ':department_id' => $departmentId]);
            $billable = $billableStmt->fetch(PDO::FETCH_ASSOC) ?: null;
            if (!$departmentId || !$billable) {
                return $this->failure(['Select an active Nursing dressing billable item.']);
            }

            $this->pdo->beginTransaction();
            $stmt = $this->pdo->prepare('INSERT INTO dressing_requests
                (visit_id, patient_id, requested_by, department_id, billable_item_id, wound_site, request_notes, priority, status, created_at, updated_at)
                VALUES (:visit_id, :patient_id, :requested_by, :department_id, :billable_item_id, :wound_site, :request_notes, :priority, "Pending", NOW(), NOW())');
            $stmt->execute([
                ':visit_id' => (int)$visit['id'], ':patient_id' => (int)$visit['patient_id'],
                ':requested_by' => (int)$user['id'], ':department_id' => $departmentId,
                ':billable_item_id' => (int)$billable['id'], ':wound_site' => $woundSite,
                ':request_notes' => $notes === '' ? null : $notes, ':priority' => $priority,
            ]);
            $requestId = (int)$this->pdo->lastInsertId();
            $billing = $this->billingGateService->ensureBillingRequest(
                'Dressing', $requestId, (int)$visit['id'], (int)$visit['patient_id'],
                (int)$user['id'], 'Dressing: ' . $billable['item_name'] . ' - ' . $woundSite, $departmentId, (int)$billable['id']
            );
            if (($billing['success'] ?? false) !== true) {
                $this->rollback();
                return $this->failure($billing['errors'] ?? ['Unable to create Accounts billing request.']);
            }
            $this->pdo->commit();
            return ['success' => true, 'dressing_request_id' => $requestId, 'visit_id' => (int)$visit['id'], 'errors' => []];
        } catch (Throwable) {
            $this->rollback();
            return $this->failure(['Unable to save dressing request.']);
        }
    }

    public function get(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT dr.*, v.visit_number, v.visit_status, p.first_name, p.last_name, p.hospital_number,
            bi.item_name, bi.unit_price, CONCAT(u.first_name, " ", u.last_name) AS requested_by_name
            FROM dressing_requests dr INNER JOIN visits v ON v.id=dr.visit_id INNER JOIN patients p ON p.id=dr.patient_id
            INNER JOIN billable_items bi ON bi.id=dr.billable_item_id LEFT JOIN users u ON u.id=dr.requested_by WHERE dr.id=:id LIMIT 1');
        $stmt->execute([':id' => $id]);
        return ($row = $stmt->fetch(PDO::FETCH_ASSOC)) ?: null;
    }

    public function listForNursing(): array
    {
        return $this->pdo->query('SELECT dr.*, v.visit_number, p.first_name, p.last_name, p.hospital_number,
            bi.item_name, bi.unit_price, CONCAT(u.first_name, " ", u.last_name) AS requested_by_name
            FROM dressing_requests dr INNER JOIN visits v ON v.id=dr.visit_id INNER JOIN patients p ON p.id=dr.patient_id
            INNER JOIN billable_items bi ON bi.id=dr.billable_item_id LEFT JOIN users u ON u.id=dr.requested_by
            WHERE dr.status NOT IN ("Cancelled", "Completed")
            ORDER BY FIELD(dr.status,"Pending","In Progress"), dr.created_at DESC')->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public function markInProgress(int $id, array $user): array
    {
        $request = $this->get($id);
        if (!$request || !$this->permissionService->hasPermission('process_dressing_request', $user)) return $this->failure(['Dressing request not found or access denied.']);
        $errors = $this->billingGateService->processingErrors('Dressing', $id, (int)$request['visit_id'], $user);
        if ($errors !== []) return $this->failure($errors);
        $stmt = $this->pdo->prepare("UPDATE dressing_requests SET status='In Progress', processed_by=:user, updated_at=NOW() WHERE id=:id AND status='Pending'");
        $stmt->execute([':user'=>(int)$user['id'], ':id'=>$id]);
        return ['success'=>true,'errors'=>[]];
    }

    private function visit(int $id): ?array { $s=$this->pdo->prepare('SELECT * FROM visits WHERE id=:id LIMIT 1'); $s->execute([':id'=>$id]); return ($r=$s->fetch(PDO::FETCH_ASSOC))?:null; }
    private function departmentId(string $name): int { $s=$this->pdo->prepare('SELECT id FROM departments WHERE department_name=:name AND is_active=1 LIMIT 1'); $s->execute([':name'=>$name]); return (int)$s->fetchColumn(); }
    private function rollback(): void { if ($this->pdo->inTransaction()) $this->pdo->rollBack(); }
    private function failure(array $errors): array { return ['success'=>false,'errors'=>$errors]; }
}
