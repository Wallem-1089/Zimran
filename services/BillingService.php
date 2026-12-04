<?php

declare(strict_types=1);

require_once __DIR__ . '/AccountsService.php';
require_once __DIR__ . '/AuditService.php';
require_once __DIR__ . '/PermissionService.php';

class BillingService
{
    private AccountsService $accountsService;
    private AuditService $auditService;
    private PermissionService $permissionService;

    public function __construct(
        private PDO $pdo,
        ?AccountsService $accountsService = null,
        ?AuditService $auditService = null,
        ?PermissionService $permissionService = null
    ) {
        $this->accountsService = $accountsService ?? new AccountsService($pdo);
        $this->auditService = $auditService ?? new AuditService($pdo);
        $this->permissionService = $permissionService ?? new PermissionService($pdo);
    }

    public function createCharge(array $data, array $user): array
    {
        $billableItemId = (int)($data['billable_item_id'] ?? 0);
        $quantity = (float)($data['quantity'] ?? 0);
        $sourceModule = trim((string)($data['source_module'] ?? 'Billing'));
        $sourceRecordId = isset($data['source_record_id']) && $data['source_record_id'] !== ''
            ? (int)$data['source_record_id']
            : null;
        $description = trim((string)($data['description'] ?? ''));
        $visitId = (int)($data['visit_id'] ?? 0);

        return $this->createChargeFromBillableItem(
            $visitId,
            $billableItemId,
            $quantity,
            $sourceModule === '' ? 'Billing' : $sourceModule,
            $sourceRecordId,
            $description === '' ? null : $description,
            $user
        );
    }

    public function createChargeFromBillableItem(
        int $visitId,
        int $billableItemId,
        float $quantity,
        string $sourceModule,
        ?int $sourceRecordId,
        ?string $description,
        array $user,
        bool $enforcePermission = true
    ): array {
        try {
            if ($enforcePermission) {
                $this->assertCanCreateCharge($user);
            }

            $visit = $this->loadVisit($visitId);
            if (!$visit) {
                return $this->failure(['Encounter not found.']);
            }

            if (!$this->canMutateBilling($visit)) {
                return $this->failure(['This encounter is closed to charge creation.']);
            }

            if ($billableItemId <= 0) {
                return $this->failure(['A valid billable item is required.']);
            }

            if ($quantity <= 0) {
                return $this->failure(['Quantity must be greater than zero.']);
            }

            $billableItem = $this->accountsService->getItemById($billableItemId);
            if (!$billableItem || empty($billableItem['is_active'])) {
                return $this->failure(['Selected billable item is unavailable.']);
            }

            $transactionStarted = $this->beginTransactionIfNeeded();

            if ($sourceRecordId !== null) {
                $existing = $this->findChargeBySource($sourceModule, $sourceRecordId);
                if ($existing) {
                    $invoice = $this->getInvoiceByVisit($visitId, $user);
                    if ($transactionStarted) {
                        $this->pdo->commit();
                    }

                    return [
                        'success' => true,
                        'patient_charge_id' => (int)$existing['id'],
                        'invoice_id' => (int)($invoice['id'] ?? 0),
                        'errors' => [],
                    ];
                }
            }

            $unitPrice = (float)$billableItem['unit_price'];
            $amount = round($quantity * $unitPrice, 2);
            $description = $description !== null && trim($description) !== ''
                ? trim($description)
                : (string)$billableItem['item_name'];

            $stmt = $this->pdo->prepare('
                INSERT INTO patient_charges (
                    visit_id, patient_id, billable_item_id, quantity, unit_price, amount,
                    source_module, source_record_id, description, status,
                    created_by, created_at
                ) VALUES (
                    :visit_id, :patient_id, :billable_item_id, :quantity, :unit_price, :amount,
                    :source_module, :source_record_id, :description, \'Active\',
                    :created_by, NOW()
                )
            ');
            $stmt->execute([
                ':visit_id' => $visitId,
                ':patient_id' => (int)$visit['patient_id'],
                ':billable_item_id' => $billableItemId,
                ':quantity' => number_format($quantity, 2, '.', ''),
                ':unit_price' => number_format($unitPrice, 2, '.', ''),
                ':amount' => number_format($amount, 2, '.', ''),
                ':source_module' => $sourceModule === '' ? 'Billing' : $sourceModule,
                ':source_record_id' => $sourceRecordId,
                ':description' => $description,
                ':created_by' => (int)$user['id'],
            ]);
            $chargeId = (int)$this->pdo->lastInsertId();

            $invoiceId = $this->ensureInvoice($visitId, (int)$visit['patient_id'], (int)$user['id']);
            $this->refreshInvoiceTotals($visitId, $user);

            if (!$this->audit(
                (int)$user['id'],
                (int)$visit['patient_id'],
                $visitId,
                'PATIENT_CHARGE_CREATED',
                'Created patient charge #' . $chargeId . '.',
                (int)($visit['current_department_id'] ?? 0) ?: null
            )) {
                throw new RuntimeException('Unable to audit patient charge creation.');
            }

            if ($transactionStarted) {
                $this->pdo->commit();
            }

            return [
                'success' => true,
                'patient_charge_id' => $chargeId,
                'invoice_id' => $invoiceId,
                'errors' => [],
            ];
        } catch (Throwable) {
            $this->rollback();
            return $this->failure(['Unable to create patient charge.']);
        }
    }

    public function listChargesByVisit(int $visitId, ?array $user = null): array
    {
        if ($user !== null && !$this->permissionService->canViewBilling($user)) {
            return [];
        }

        $stmt = $this->pdo->prepare($this->chargeBaseSelect() . ' WHERE pc.visit_id = :visit_id ORDER BY pc.created_at DESC, pc.id DESC');
        $stmt->execute([':visit_id' => $visitId]);

        return array_map([$this, 'decorateCharge'], $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    public function cancelCharge(int $chargeId, array $user): array
    {
        try {
            $this->assertCanCancelCharge($user);
            $transactionStarted = $this->beginTransactionIfNeeded();

            $charge = $this->lockCharge($chargeId);
            if (!$charge) {
                $this->rollback();
                return $this->failure(['Patient charge not found.']);
            }

            if ((string)$charge['status'] === 'Cancelled') {
                $this->rollback();
                return $this->failure(['Patient charge is already cancelled.']);
            }

            $visit = $this->loadVisit((int)$charge['visit_id']);
            if (!$visit) {
                $this->rollback();
                return $this->failure(['Encounter not found.']);
            }

            if (!$this->canMutateBilling($visit)) {
                $this->rollback();
                return $this->failure(['This encounter is closed to charge cancellation.']);
            }

            if (!empty($charge['is_auto_charged']) && !$this->permissionService->isAdministrator($user)) {
                $this->rollback();
                return $this->failure(['Automatically billed charges can only be cancelled by Super Administrator.']);
            }

            $invoice = $this->getInvoiceByVisit((int)$charge['visit_id']);
            if ($invoice) {
                $projectedGross = max(0.00, $this->sumActiveCharges((int)$charge['visit_id']) - (float)$charge['amount']);
                $projectedTotal = max(
                    0.00,
                    $projectedGross - $this->sumActiveDiscounts((int)$charge['visit_id'])
                );
                if ((float)$invoice['amount_paid'] > $projectedTotal) {
                    $this->rollback();
                    return $this->failure(['This charge cannot be cancelled because payments already exceed the projected balance.']);
                }
            }

            $stmt = $this->pdo->prepare('
                UPDATE patient_charges
                SET status = \'Cancelled\',
                    cancelled_by = :cancelled_by,
                    cancelled_at = NOW()
                WHERE id = :id
            ');
            $stmt->execute([
                ':cancelled_by' => (int)$user['id'],
                ':id' => $chargeId,
            ]);

            $this->refreshInvoiceTotals((int)$charge['visit_id'], $user);

            if (!$this->audit(
                (int)$user['id'],
                (int)$charge['patient_id'],
                (int)$charge['visit_id'],
                'PATIENT_CHARGE_CANCELLED',
                'Cancelled patient charge #' . $chargeId . '.',
                (int)($visit['current_department_id'] ?? 0) ?: null
            )) {
                throw new RuntimeException('Unable to audit patient charge cancellation.');
            }

            if ($transactionStarted) {
                $this->pdo->commit();
            }

            return ['success' => true, 'patient_charge_id' => $chargeId, 'errors' => []];
        } catch (Throwable) {
            $this->rollback();
            return $this->failure(['Unable to cancel patient charge.']);
        }
    }

    public function listDiscountsByVisit(int $visitId, ?array $user = null): array
    {
        if (!$this->billingDiscountsAvailable()) {
            return [];
        }

        if ($user !== null && !$this->permissionService->canViewBillingDiscounts($user)) {
            return [];
        }

        $stmt = $this->pdo->prepare(
            $this->discountBaseSelect()
            . ' WHERE bd.visit_id = :visit_id ORDER BY bd.applied_at DESC, bd.id DESC'
        );
        $stmt->execute([':visit_id' => $visitId]);

        return array_map([$this, 'decorateDiscount'], $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    public function applyBillingDiscount(array $data, array $user): array
    {
        try {
            $this->assertCanApplyBillingDiscount($user);

            if (!$this->billingDiscountsAvailable()) {
                return $this->failure(['Billing discount tables are not available yet.']);
            }

            $transactionStarted = $this->beginTransactionIfNeeded();
            $visitId = (int)($data['visit_id'] ?? 0);
            $invoiceId = (int)($data['invoice_id'] ?? 0);
            $patientChargeId = isset($data['patient_charge_id']) && $data['patient_charge_id'] !== ''
                ? (int)$data['patient_charge_id']
                : null;
            $discountPercent = (float)($data['discount_percent'] ?? $data['discount_value'] ?? 0);
            $reason = trim((string)($data['reason'] ?? ''));

            if (!in_array($discountPercent, $this->allowedDiscountPercentages(), true)) {
                $this->rollback();
                return $this->failure(['Select an allowed discount percentage: 5%, 10%, or 15%.']);
            }

            if ($reason === '') {
                $this->rollback();
                return $this->failure(['Discount reason is required.']);
            }

            $visit = $this->loadVisit($visitId);
            if (!$visit) {
                $this->rollback();
                return $this->failure(['Encounter not found.']);
            }

            if ((string)($visit['visit_status'] ?? '') === 'Cancelled') {
                $this->rollback();
                return $this->failure(['Cancelled encounters cannot receive discounts.']);
            }

            $invoice = $this->lockInvoice($invoiceId);
            if (!$invoice || (int)$invoice['visit_id'] !== $visitId) {
                $this->rollback();
                return $this->failure(['Invoice not found for this encounter.']);
            }

            if ((string)($invoice['status'] ?? '') === 'Cancelled') {
                $this->rollback();
                return $this->failure(['Cancelled invoices cannot receive discounts.']);
            }

            $chargesTotal = $this->sumActiveCharges($visitId);
            $discountBreakdown = $this->sumActiveDiscountsByScope($visitId);
            $chargeDiscounts = (float)$discountBreakdown['charge_discounts'];
            $invoiceDiscounts = (float)$discountBreakdown['invoice_discounts'];
            $baseAmount = max(0.00, $chargesTotal - $chargeDiscounts - $invoiceDiscounts);
            if ($patientChargeId !== null) {
                $charge = $this->lockCharge($patientChargeId);
                if (!$charge
                    || (int)$charge['visit_id'] !== $visitId
                    || (string)($charge['status'] ?? '') !== 'Active'
                ) {
                    $this->rollback();
                    return $this->failure(['Selected charge is unavailable for discount.']);
                }

                $existingChargeDiscounts = $this->sumActiveDiscountsForCharge($patientChargeId);
                $baseAmount = max(0.00, (float)$charge['amount'] - $existingChargeDiscounts);
            }

            if ($baseAmount <= 0) {
                $this->rollback();
                return $this->failure(['There are no active charges to discount.']);
            }

            $discountAmount = round($baseAmount * ($discountPercent / 100), 2);
            $paymentsTotal = $this->sumPaymentsByVisit($visitId);
            $projectedChargeDiscounts = $chargeDiscounts + ($patientChargeId !== null ? $discountAmount : 0.00);
            $projectedInvoiceDiscounts = $invoiceDiscounts + ($patientChargeId === null ? $discountAmount : 0.00);
            $projectedSubtotal = max(0.00, $chargesTotal - $projectedChargeDiscounts);
            $projectedInvoiceTotal = max(0.00, $projectedSubtotal - $projectedInvoiceDiscounts);

            if ($discountAmount <= 0) {
                $this->rollback();
                return $this->failure(['Discount amount must be greater than zero.']);
            }

            if ($paymentsTotal > $projectedInvoiceTotal) {
                $this->rollback();
                return $this->failure(['Discount cannot be applied because payments would exceed the discounted invoice total.']);
            }

            $stmt = $this->pdo->prepare('
                INSERT INTO billing_discounts (
                    visit_id, patient_id, invoice_id, patient_charge_id,
                    discount_type, discount_value, discount_amount, reason,
                    status, applied_by, applied_at, created_at
                ) VALUES (
                    :visit_id, :patient_id, :invoice_id, :patient_charge_id,
                    \'Percentage\', :discount_value, :discount_amount, :reason,
                    \'Active\', :applied_by, NOW(), NOW()
                )
            ');
            $stmt->execute([
                ':visit_id' => $visitId,
                ':patient_id' => (int)$invoice['patient_id'],
                ':invoice_id' => $invoiceId,
                ':patient_charge_id' => $patientChargeId,
                ':discount_value' => number_format($discountPercent, 2, '.', ''),
                ':discount_amount' => number_format($discountAmount, 2, '.', ''),
                ':reason' => $reason,
                ':applied_by' => (int)$user['id'],
            ]);
            $discountId = (int)$this->pdo->lastInsertId();

            $this->refreshInvoiceTotals($visitId, $user);

            if (!$this->audit(
                (int)$user['id'],
                (int)$invoice['patient_id'],
                $visitId,
                'BILLING_DISCOUNT_APPLIED',
                'Applied ' . rtrim(rtrim(number_format($discountPercent, 2, '.', ''), '0'), '.') . '% '
                    . ($patientChargeId !== null ? 'charge-specific' : 'invoice-level')
                    . ' billing discount #' . $discountId . '.',
                (int)($visit['current_department_id'] ?? 0) ?: null
            )) {
                throw new RuntimeException('Unable to audit billing discount.');
            }

            if ($transactionStarted) {
                $this->pdo->commit();
            }

            return [
                'success' => true,
                'billing_discount_id' => $discountId,
                'discount_amount' => $discountAmount,
                'errors' => [],
            ];
        } catch (Throwable) {
            $this->rollback();
            return $this->failure(['Unable to apply billing discount.']);
        }
    }

    public function cancelBillingDiscount(int $discountId, string $reason, array $user): array
    {
        try {
            $this->assertCanCancelBillingDiscount($user);

            if (!$this->billingDiscountsAvailable()) {
                return $this->failure(['Billing discount tables are not available yet.']);
            }

            $reason = trim($reason);
            if ($reason === '') {
                return $this->failure(['Cancellation reason is required.']);
            }

            $transactionStarted = $this->beginTransactionIfNeeded();
            $discount = $this->lockDiscount($discountId);
            if (!$discount) {
                $this->rollback();
                return $this->failure(['Billing discount not found.']);
            }

            if ((string)$discount['status'] === 'Cancelled') {
                $this->rollback();
                return $this->failure(['Billing discount is already cancelled.']);
            }

            $stmt = $this->pdo->prepare('
                UPDATE billing_discounts
                SET status = \'Cancelled\',
                    cancelled_by = :cancelled_by,
                    cancelled_at = NOW(),
                    cancel_reason = :cancel_reason
                WHERE id = :id
            ');
            $stmt->execute([
                ':cancelled_by' => (int)$user['id'],
                ':cancel_reason' => $reason,
                ':id' => $discountId,
            ]);

            $this->refreshInvoiceTotals((int)$discount['visit_id'], $user);

            if (!$this->audit(
                (int)$user['id'],
                (int)$discount['patient_id'],
                (int)$discount['visit_id'],
                'BILLING_DISCOUNT_CANCELLED',
                'Cancelled billing discount #' . $discountId . '.',
                null
            )) {
                throw new RuntimeException('Unable to audit billing discount cancellation.');
            }

            if ($transactionStarted) {
                $this->pdo->commit();
            }

            return ['success' => true, 'billing_discount_id' => $discountId, 'errors' => []];
        } catch (Throwable) {
            $this->rollback();
            return $this->failure(['Unable to cancel billing discount.']);
        }
    }

    public function getEncounterBalance(int $visitId, ?array $user = null): array
    {
        if ($user !== null && !$this->permissionService->canViewBilling($user)) {
            return ['success' => false, 'errors' => ['You are not allowed to view billing.']];
        }

        $invoice = $this->getInvoiceByVisit($visitId, $user);
        $chargesTotal = $this->sumActiveCharges($visitId);
        $discountBreakdown = $this->sumActiveDiscountsByScope($visitId);
        $chargeDiscounts = (float)$discountBreakdown['charge_discounts'];
        $invoiceDiscounts = (float)$discountBreakdown['invoice_discounts'];
        $discountsTotal = $chargeDiscounts + $invoiceDiscounts;
        $paymentsTotal = $this->sumPaymentsByVisit($visitId);
        $discountedSubtotal = max(0.0, $chargesTotal - $chargeDiscounts);
        $invoiceTotal = max(0.0, $discountedSubtotal - $invoiceDiscounts);

        return [
            'success' => true,
            'invoice' => $invoice,
            'total_charges' => $chargesTotal,
            'charge_discounts' => $chargeDiscounts,
            'discounted_subtotal' => $discountedSubtotal,
            'invoice_discounts' => $invoiceDiscounts,
            'total_discounts' => $discountsTotal,
            'invoice_total' => $invoiceTotal,
            'amount_paid' => $paymentsTotal,
            'balance_due' => max(0.0, $invoiceTotal - $paymentsTotal),
            'status' => $invoice['status'] ?? ($invoiceTotal > 0 ? 'Unpaid' : 'Unbilled'),
            'errors' => [],
        ];
    }

    public function createInvoice(int $visitId, array $user): array
    {
        try {
            $this->assertCanCreateInvoice($user);
            $transactionStarted = $this->beginTransactionIfNeeded();

            $visit = $this->loadVisit($visitId);
            if (!$visit) {
                $this->rollback();
                return $this->failure(['Encounter not found.']);
            }

            if ((string)($visit['visit_status'] ?? '') === 'Cancelled') {
                $this->rollback();
                return $this->failure(['Cancelled encounters cannot be invoiced.']);
            }

            $invoice = $this->getInvoiceByVisit($visitId);
            if ($invoice) {
                $this->refreshInvoiceTotals($visitId, $user);
                if ($transactionStarted) {
                    $this->pdo->commit();
                }

                return [
                    'success' => true,
                    'invoice_id' => (int)$invoice['id'],
                    'invoice_number' => $invoice['invoice_number'],
                    'errors' => [],
                ];
            }

            $invoiceNumber = $this->generateInvoiceNumber();
            $stmt = $this->pdo->prepare('
                INSERT INTO invoices (
                    invoice_number, visit_id, patient_id, total_amount,
                    amount_paid, balance_due, status, created_by, created_at, updated_at
                ) VALUES (
                    :invoice_number, :visit_id, :patient_id, 0.00,
                    0.00, 0.00, \'Unpaid\', :created_by, NOW(), NOW()
                )
            ');
            $stmt->execute([
                ':invoice_number' => $invoiceNumber,
                ':visit_id' => $visitId,
                ':patient_id' => (int)$visit['patient_id'],
                ':created_by' => (int)$user['id'],
            ]);
            $invoiceId = (int)$this->pdo->lastInsertId();

            $this->refreshInvoiceTotals($visitId, $user);

            if (!$this->audit(
                (int)$user['id'],
                (int)$visit['patient_id'],
                $visitId,
                'INVOICE_CREATED',
                'Created invoice #' . $invoiceId . '.',
                (int)($visit['current_department_id'] ?? 0) ?: null
            )) {
                throw new RuntimeException('Unable to audit invoice creation.');
            }

            if ($transactionStarted) {
                $this->pdo->commit();
            }

            return [
                'success' => true,
                'invoice_id' => $invoiceId,
                'invoice_number' => $invoiceNumber,
                'errors' => [],
            ];
        } catch (Throwable) {
            $this->rollback();
            return $this->failure(['Unable to create invoice.']);
        }
    }

    public function getInvoiceById(int $invoiceId, ?array $user = null): ?array
    {
        $stmt = $this->pdo->prepare($this->invoiceBaseSelect() . ' WHERE i.id = :id LIMIT 1');
        $stmt->execute([':id' => $invoiceId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            return null;
        }

        if ($user !== null && !$this->permissionService->canViewBilling($user)) {
            return null;
        }

        return $this->decorateInvoice($row);
    }

    public function getInvoiceByVisit(int $visitId, ?array $user = null): ?array
    {
        $stmt = $this->pdo->prepare($this->invoiceBaseSelect() . ' WHERE i.visit_id = :visit_id LIMIT 1');
        $stmt->execute([':visit_id' => $visitId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            return null;
        }

        if ($user !== null && !$this->permissionService->canViewBilling($user)) {
            return null;
        }

        return $this->decorateInvoice($row);
    }

    public function listInvoices(array $filters = [], ?array $user = null): array
    {
        if ($user !== null && !$this->permissionService->canViewBilling($user)) {
            return [];
        }

        [$where, $params] = $this->buildInvoiceFilters($filters);
        $stmt = $this->pdo->prepare($this->invoiceBaseSelect() . $where . ' ORDER BY i.created_at DESC, i.id DESC');
        $stmt->execute($params);

        return array_map([$this, 'decorateInvoice'], $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    public function refreshInvoiceTotals(int $visitId, array $user): array
    {
        try {
            $this->assertCanViewBilling($user);
            $transactionStarted = $this->beginTransactionIfNeeded();

            $invoice = $this->lockInvoiceByVisit($visitId);
            if (!$invoice) {
                $this->rollback();
                return $this->failure(['Invoice not found.']);
            }

            $chargesTotal = $this->sumActiveCharges($visitId);
            $discountBreakdown = $this->sumActiveDiscountsByScope($visitId);
            $chargeDiscounts = (float)$discountBreakdown['charge_discounts'];
            $invoiceDiscounts = (float)$discountBreakdown['invoice_discounts'];
            $discountsTotal = $chargeDiscounts + $invoiceDiscounts;
            $discountedSubtotal = max(0.00, $chargesTotal - $chargeDiscounts);
            $invoiceTotal = max(0.00, $discountedSubtotal - $invoiceDiscounts);
            $paymentsTotal = $this->sumPaymentsByVisit($visitId);
            $balanceDue = max(0.00, $invoiceTotal - $paymentsTotal);
            $status = $this->deriveInvoiceStatus($invoiceTotal, $paymentsTotal);

            $stmt = $this->pdo->prepare('
                UPDATE invoices
                SET total_amount = :total_amount,
                    amount_paid = :amount_paid,
                    balance_due = :balance_due,
                    status = :status,
                    updated_at = NOW()
                WHERE id = :id
            ');
            $stmt->execute([
                ':total_amount' => number_format($invoiceTotal, 2, '.', ''),
                ':amount_paid' => number_format($paymentsTotal, 2, '.', ''),
                ':balance_due' => number_format($balanceDue, 2, '.', ''),
                ':status' => $status,
                ':id' => (int)$invoice['id'],
            ]);

            if ($transactionStarted) {
                $this->pdo->commit();
            }

            return [
                'success' => true,
                'invoice_id' => (int)$invoice['id'],
                'invoice_number' => (string)$invoice['invoice_number'],
                'total_amount' => $invoiceTotal,
                'total_charges' => $chargesTotal,
                'charge_discounts' => $chargeDiscounts,
                'discounted_subtotal' => $discountedSubtotal,
                'invoice_discounts' => $invoiceDiscounts,
                'total_discounts' => $discountsTotal,
                'amount_paid' => $paymentsTotal,
                'balance_due' => $balanceDue,
                'status' => $status,
                'errors' => [],
            ];
        } catch (Throwable) {
            $this->rollback();
            return $this->failure(['Unable to refresh invoice totals.']);
        }
    }

    public function recordPayment(array $data, array $user): array
    {
        try {
            $this->assertCanRecordPayment($user);
            $transactionStarted = $this->beginTransactionIfNeeded();

            $invoiceId = (int)($data['invoice_id'] ?? 0);
            $invoice = $this->lockInvoice($invoiceId);
            if (!$invoice) {
                $this->rollback();
                return $this->failure(['Invoice not found.']);
            }

            $visit = $this->loadVisit((int)$invoice['visit_id']);
            if (!$visit) {
                $this->rollback();
                return $this->failure(['Encounter not found.']);
            }

            if (!$this->canMutateBillingForPayment($visit)) {
                $this->rollback();
                return $this->failure(['Cancelled encounters cannot accept payments.']);
            }

            $amount = (float)($data['amount'] ?? 0);
            $paymentMethod = $this->normalizePaymentMethod((string)($data['payment_method'] ?? ''));
            $receivingBank = trim((string)($data['receiving_bank'] ?? ''));
            $reference = trim((string)($data['reference'] ?? ''));
            $notes = trim((string)($data['notes'] ?? ''));

            $allowedReceivingBanks = ['Moniepoint', 'Zenith', 'FirstBank', 'Keystone', 'UBA'];
            if (in_array($paymentMethod, ['Card', 'Transfer'], true)
                && !in_array($receivingBank, $allowedReceivingBanks, true)) {
                $this->rollback();
                return $this->failure(['Select the receiving bank for the Card or Transfer payment.']);
            }
            if (!in_array($paymentMethod, ['Card', 'Transfer'], true)) {
                $receivingBank = '';
            }

            if (!preg_match('/^\d{5}$/', $reference)) {
                $this->rollback();
                return $this->failure(['Payment reference must be exactly 5 digits.']);
            }

            if ($amount <= 0) {
                $this->rollback();
                return $this->failure(['Payment amount must be greater than zero.']);
            }

            if ($amount > (float)$invoice['balance_due']) {
                $this->rollback();
                return $this->failure(['Payment exceeds the outstanding balance.']);
            }

            $stmt = $this->pdo->prepare('
                INSERT INTO payments (
                    invoice_id, visit_id, patient_id, amount, payment_method,
                    receiving_bank, reference, notes, received_by, created_at
                ) VALUES (
                    :invoice_id, :visit_id, :patient_id, :amount, :payment_method,
                    :receiving_bank, :reference, :notes, :received_by, NOW()
                )
            ');
            $stmt->execute([
                ':invoice_id' => $invoiceId,
                ':visit_id' => (int)$invoice['visit_id'],
                ':patient_id' => (int)$invoice['patient_id'],
                ':amount' => number_format($amount, 2, '.', ''),
                ':payment_method' => $paymentMethod,
                ':receiving_bank' => $receivingBank === '' ? null : $receivingBank,
                ':reference' => $reference === '' ? null : $reference,
                ':notes' => $notes === '' ? null : $notes,
                ':received_by' => (int)$user['id'],
            ]);
            $paymentId = (int)$this->pdo->lastInsertId();

            $this->refreshInvoiceTotals((int)$invoice['visit_id'], $user);
            $this->refreshPhysiotherapyPatientAccess(
                (int)$invoice['patient_id'],
                $invoiceId,
                $paymentId,
                (int)$user['id']
            );

            if (!$this->audit(
                (int)$user['id'],
                (int)$invoice['patient_id'],
                (int)$invoice['visit_id'],
                'PAYMENT_RECORDED',
                'Recorded payment #' . $paymentId . '.',
                (int)($visit['current_department_id'] ?? 0) ?: null
            )) {
                throw new RuntimeException('Unable to audit payment.');
            }

            if ($transactionStarted) {
                $this->pdo->commit();
            }

            return [
                'success' => true,
                'payment_id' => $paymentId,
                'invoice_id' => $invoiceId,
                'errors' => [],
            ];
        } catch (Throwable) {
            $this->rollback();
            return $this->failure(['Unable to record payment.']);
        }
    }

    public function listPayments(?int $visitId = null, ?array $user = null): array
    {
        if ($user !== null && !$this->permissionService->canViewBilling($user)) {
            return [];
        }

        $sql = $this->paymentBaseSelect();
        $params = [];

        if ($visitId !== null && $visitId > 0) {
            $sql .= ' WHERE p.visit_id = :visit_id';
            $params[':visit_id'] = $visitId;
        }

        $sql .= ' ORDER BY p.created_at DESC, p.id DESC';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return array_map([$this, 'decoratePayment'], $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    public function cancelPayment(int $paymentId, string $reason, array $user): array
    {
        try {
            if (!$this->permissionService->isAdministrator($user)) {
                return $this->failure(['Only Super Administrator can cancel payments.']);
            }

            $reason = trim($reason);
            if ($reason === '') {
                return $this->failure(['Cancellation reason is required.']);
            }

            $transactionStarted = $this->beginTransactionIfNeeded();
            $payment = $this->lockPayment($paymentId);
            if (!$payment) {
                $this->rollback();
                return $this->failure(['Payment not found.']);
            }

            if ((string)($payment['status'] ?? 'Active') === 'Cancelled') {
                $this->rollback();
                return $this->failure(['Payment is already cancelled.']);
            }

            $stmt = $this->pdo->prepare('
                UPDATE payments
                SET status = \'Cancelled\',
                    cancelled_by = :cancelled_by,
                    cancelled_at = NOW(),
                    cancel_reason = :cancel_reason
                WHERE id = :id
            ');
            $stmt->execute([
                ':cancelled_by' => (int)$user['id'],
                ':cancel_reason' => $reason,
                ':id' => $paymentId,
            ]);

            $this->refreshInvoiceTotals((int)$payment['visit_id'], $user);
            $this->refreshPhysiotherapyPatientAccess(
                (int)$payment['patient_id'],
                (int)$payment['invoice_id'],
                null,
                (int)$user['id']
            );

            if (!$this->audit(
                (int)$user['id'],
                (int)$payment['patient_id'],
                (int)$payment['visit_id'],
                'PAYMENT_CANCELLED',
                'Cancelled payment #' . $paymentId . '.',
                null
            )) {
                throw new RuntimeException('Unable to audit payment cancellation.');
            }

            if ($transactionStarted) {
                $this->pdo->commit();
            }

            return ['success' => true, 'payment_id' => $paymentId, 'errors' => []];
        } catch (Throwable) {
            $this->rollback();
            return $this->failure(['Unable to cancel payment.']);
        }
    }

    public function listPaymentsFiltered(array $filters = [], ?array $user = null, int $limit = 0): array
    {
        if ($user !== null && !$this->permissionService->canViewBilling($user)) {
            return [];
        }

        [$where, $params] = $this->buildPaymentFilters($filters);
        $limitSql = '';
        if ($limit > 0) {
            $limitSql = ' LIMIT ' . min($limit, 500);
        }

        $stmt = $this->pdo->prepare($this->paymentBaseSelect() . $where . ' ORDER BY p.created_at DESC, p.id DESC' . $limitSql);
        $stmt->execute($params);

        return array_map([$this, 'decoratePayment'], $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    public function getReceiptData(int $paymentId, ?array $user = null): ?array
    {
        $stmt = $this->pdo->prepare($this->paymentBaseSelect() . ' WHERE p.id = :id LIMIT 1');
        $stmt->execute([':id' => $paymentId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            return null;
        }

        if ($user !== null && !$this->permissionService->canViewReceipts($user)) {
            return null;
        }

        return $this->decoratePayment($row);
    }

    public function listReceipts(?int $visitId = null, ?array $user = null): array
    {
        return $this->listPayments($visitId, $user);
    }

    public function searchEncountersForBilling(array $filters, ?array $user = null): array
    {
        if ($user !== null && !$this->permissionService->canViewBilling($user)) {
            return [];
        }

        [$where, $params] = $this->buildEncounterBillingFilters($filters);

        $stmt = $this->pdo->prepare('
            SELECT
                v.id AS visit_id,
                v.visit_number,
                v.visit_status,
                v.visit_date,
                p.id AS patient_id,
                p.hospital_number,
                CONCAT(p.first_name, " ", p.last_name) AS patient_name,
                d.department_name,
                COALESCE(i.invoice_number, "-") AS invoice_number,
                COALESCE(i.status, "Unbilled") AS billing_status,
                COALESCE(i.total_amount, 0.00) AS total_amount,
                COALESCE(i.amount_paid, 0.00) AS amount_paid,
                COALESCE(i.balance_due, 0.00) AS balance_due
            FROM visits v
            INNER JOIN patients p ON p.id = v.patient_id
            LEFT JOIN departments d ON d.id = v.current_department_id
            LEFT JOIN invoices i ON i.visit_id = v.id
            ' . $where . '
            ORDER BY v.visit_date DESC, v.id DESC
            LIMIT 50
        ');
        $stmt->execute($params);

        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public function createBillingRequest(array $data, array $user): array
    {
        try {
            $this->assertCanCreateBillingRequest($user);

            $visitId = (int)($data['visit_id'] ?? 0);
            $transactionStarted = $this->beginTransactionIfNeeded();
            $visit = $this->lockVisit($visitId);
            if (!$visit) {
                $this->rollback();
                return $this->failure(['Encounter not found.']);
            }

            if (!$this->canMutateBilling($visit)) {
                $this->rollback();
                return $this->failure(['This encounter is closed to new billing requests.']);
            }

            $description = trim((string)($data['description'] ?? ''));
            if ($description === '') {
                $this->rollback();
                return $this->failure(['Billing request description is required.']);
            }
            if (mb_strlen($description) > 2000) {
                $this->rollback();
                return $this->failure(['Billing request description is too long.']);
            }

            $quantity = (float)($data['quantity'] ?? 1);
            if ($quantity <= 0) {
                $this->rollback();
                return $this->failure(['Quantity must be greater than zero.']);
            }

            $sourceModule = trim((string)($data['source_module'] ?? 'General'));
            if ($sourceModule === '') {
                $sourceModule = 'General';
            }
            if (mb_strlen($sourceModule) > 100) {
                $this->rollback();
                return $this->failure(['Source module is too long.']);
            }

            $sourceRecordId = isset($data['source_record_id']) && $data['source_record_id'] !== ''
                ? (int)$data['source_record_id']
                : null;
            if ($sourceRecordId !== null && $sourceRecordId <= 0) {
                $this->rollback();
                return $this->failure(['Source record is invalid.']);
            }

            $departmentId = (int)(
                $data['department_id']
                ?? $user['active_department_id']
                ?? $_SESSION['active_department_id']
                ?? $user['department_id']
                ?? $visit['current_department_id']
                ?? 0
            );
            if ($departmentId <= 0 || !$this->departmentExists($departmentId)) {
                $this->rollback();
                return $this->failure(['A valid department is required for the billing request.']);
            }

            $suggestedBillableItemId = isset($data['suggested_billable_item_id']) && $data['suggested_billable_item_id'] !== ''
                ? (int)$data['suggested_billable_item_id']
                : null;
            if ($suggestedBillableItemId !== null) {
                $suggestedItem = $this->accountsService->getItemById($suggestedBillableItemId);
                if (!$suggestedItem || empty($suggestedItem['is_active'])) {
                    $this->rollback();
                    return $this->failure(['Suggested billable item is unavailable.']);
                }
            }

            $stmt = $this->pdo->prepare('
                INSERT INTO billing_requests (
                    visit_id, patient_id, department_id, source_module, source_record_id,
                    requested_by, description, suggested_billable_item_id, quantity, status,
                    created_at, updated_at
                ) VALUES (
                    :visit_id, :patient_id, :department_id, :source_module, :source_record_id,
                    :requested_by, :description, :suggested_billable_item_id, :quantity, \'Pending\',
                    NOW(), NOW()
                )
            ');
            $stmt->execute([
                ':visit_id' => $visitId,
                ':patient_id' => (int)$visit['patient_id'],
                ':department_id' => $departmentId,
                ':source_module' => $sourceModule,
                ':source_record_id' => $sourceRecordId,
                ':requested_by' => (int)$user['id'],
                ':description' => $description,
                ':suggested_billable_item_id' => $suggestedBillableItemId,
                ':quantity' => number_format($quantity, 2, '.', ''),
            ]);
            $requestId = (int)$this->pdo->lastInsertId();

            if (!$this->audit(
                (int)$user['id'],
                (int)$visit['patient_id'],
                $visitId,
                'BILLING_REQUEST_CREATED',
                'Created billing request #' . $requestId . '.',
                $departmentId
            )) {
                throw new RuntimeException('Unable to audit billing request creation.');
            }

            $autoChargeResult = $this->autoChargeBillingRequest($requestId, $user);
            if (($autoChargeResult['success'] ?? false) !== true) {
                $this->rollback();
                return $this->failure($autoChargeResult['errors'] ?? ['Unable to automatically create patient charge.']);
            }

            if ($transactionStarted) {
                $this->pdo->commit();
            }

            return [
                'success' => true,
                'billing_request_id' => $requestId,
                'patient_charge_id' => (int)($autoChargeResult['patient_charge_id'] ?? 0),
                'auto_charged' => !empty($autoChargeResult['auto_charged']),
                'auto_charge_skipped' => !empty($autoChargeResult['skipped']),
                'errors' => [],
            ];
        } catch (Throwable) {
            $this->rollback();
            return $this->failure(['Unable to create billing request.']);
        }
    }

    public function getBillingRequestById(int $requestId, ?array $user = null): ?array
    {
        $stmt = $this->pdo->prepare($this->billingRequestBaseSelect() . ' WHERE br.id = :id LIMIT 1');
        $stmt->execute([':id' => $requestId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            return null;
        }

        if ($user !== null && !$this->canViewBillingRequestRow($row, $user)) {
            return null;
        }

        return $this->decorateBillingRequest($row);
    }

    public function listBillingRequests(array $filters = [], ?array $user = null): array
    {
        $visitId = (int)($filters['visit_id'] ?? $filters['encounter_id'] ?? 0);
        if ($user !== null && !$this->permissionService->canViewBillingRequests($user)) {
            if ($visitId <= 0 || !$this->permissionService->canCreateBillingRequest($user)) {
                return [];
            }
        }

        [$where, $params] = $this->buildBillingRequestFilters($filters);
        $limit = (int)($filters['limit'] ?? 100);
        $limitSql = '';
        if ($limit > 0) {
            $limitSql = ' LIMIT ' . min($limit, 500);
        }

        $stmt = $this->pdo->prepare($this->billingRequestBaseSelect() . $where . ' ORDER BY br.created_at DESC, br.id DESC' . $limitSql);
        $stmt->execute($params);

        $rows = array_map([$this, 'decorateBillingRequest'], $stmt->fetchAll(PDO::FETCH_ASSOC));
        if ($user !== null && !$this->permissionService->canViewBillingRequests($user)) {
            return array_values(array_filter(
                $rows,
                fn (array $row): bool => $this->canViewBillingRequestRow($row, $user)
            ));
        }

        return $rows;
    }

    public function chargeBillingRequest(array $data, array $user): array
    {
        try {
            $this->assertCanReviewBillingRequest($user);
            $requestId = (int)($data['billing_request_id'] ?? 0);
            $billableItemId = (int)($data['billable_item_id'] ?? 0);
            $quantity = (float)($data['quantity'] ?? 0);
            $notes = trim((string)($data['notes'] ?? ''));

            $transactionStarted = $this->beginTransactionIfNeeded();
            $request = $this->lockBillingRequest($requestId);
            if (!$request) {
                $this->rollback();
                return $this->failure(['Billing request not found.']);
            }

            if ((string)$request['status'] !== 'Pending') {
                $this->rollback();
                return $this->failure(['Only pending billing requests can be charged.']);
            }

            $chargeResult = $this->createChargeFromBillableItem(
                (int)$request['visit_id'],
                $billableItemId,
                $quantity > 0 ? $quantity : (float)$request['quantity'],
                'BillingRequest',
                $requestId,
                trim((string)($data['description'] ?? '')) ?: (string)$request['description'],
                $user
            );

            if (empty($chargeResult['success'])) {
                $this->rollback();
                return $chargeResult;
            }

            $patientChargeId = (int)($chargeResult['patient_charge_id'] ?? 0);
            $stmt = $this->pdo->prepare('
                UPDATE billing_requests
                SET status = \'Charged\',
                    reviewed_by = :reviewed_by,
                    reviewed_at = NOW(),
                    patient_charge_id = :patient_charge_id,
                    notes = :notes,
                    updated_at = NOW()
                WHERE id = :id
                  AND status = \'Pending\'
            ');
            $stmt->execute([
                ':reviewed_by' => (int)$user['id'],
                ':patient_charge_id' => $patientChargeId > 0 ? $patientChargeId : null,
                ':notes' => $notes === '' ? null : $notes,
                ':id' => $requestId,
            ]);

            if ($stmt->rowCount() !== 1) {
                throw new RuntimeException('Unable to update billing request status.');
            }

            if (!$this->audit(
                (int)$user['id'],
                (int)$request['patient_id'],
                (int)$request['visit_id'],
                'BILLING_REQUEST_CHARGED',
                'Converted billing request #' . $requestId . ' to patient charge #' . $patientChargeId . '.',
                (int)($request['department_id'] ?? 0) ?: null
            )) {
                throw new RuntimeException('Unable to audit billing request charge.');
            }

            if ($transactionStarted) {
                $this->pdo->commit();
            }

            return [
                'success' => true,
                'billing_request_id' => $requestId,
                'patient_charge_id' => $patientChargeId,
                'errors' => [],
            ];
        } catch (Throwable) {
            $this->rollback();
            return $this->failure(['Unable to create charge from billing request.']);
        }
    }

    public function autoChargeBillingRequest(int $requestId, array $actor): array
    {
        try {
            $transactionStarted = $this->beginTransactionIfNeeded();
            $request = $this->lockBillingRequest($requestId);
            if (!$request) {
                if ($transactionStarted) {
                    $this->pdo->rollBack();
                }
                return $this->failure(['Billing request not found.']);
            }

            if ((string)$request['status'] !== 'Pending') {
                if ($transactionStarted) {
                    $this->pdo->commit();
                }

                return [
                    'success' => true,
                    'billing_request_id' => $requestId,
                    'patient_charge_id' => (int)($request['patient_charge_id'] ?? 0),
                    'auto_charged' => false,
                    'skipped' => true,
                    'errors' => [],
                ];
            }

            $resolvedItem = $this->resolveAutomaticBillableItem($request);
            if ($resolvedItem === null) {
                $this->markBillingRequestAutoChargeSkipped(
                    $requestId,
                    'Automatic charge pending: no single active price catalogue item could be determined. Add a suggested billable item or keep one clear active item for this department/source.'
                );

                if ($transactionStarted) {
                    $this->pdo->commit();
                }

                return [
                    'success' => true,
                    'billing_request_id' => $requestId,
                    'patient_charge_id' => 0,
                    'auto_charged' => false,
                    'skipped' => true,
                    'errors' => [],
                ];
            }

            $quantity = (float)($request['quantity'] ?? 1);
            $chargeResult = $this->createChargeFromBillableItem(
                (int)$request['visit_id'],
                (int)$resolvedItem['id'],
                $quantity > 0 ? $quantity : 1.0,
                'BillingRequest',
                $requestId,
                (string)($request['description'] ?? ''),
                $actor,
                false
            );

            if (empty($chargeResult['success'])) {
                if ($transactionStarted && $this->pdo->inTransaction()) {
                    $this->pdo->rollBack();
                }
                return $chargeResult;
            }

            $patientChargeId = (int)($chargeResult['patient_charge_id'] ?? 0);
            $stmt = $this->pdo->prepare('
                UPDATE billing_requests
                SET status = \'Charged\',
                    reviewed_by = :reviewed_by,
                    reviewed_at = NOW(),
                    patient_charge_id = :patient_charge_id,
                    notes = :notes,
                    updated_at = NOW()
                WHERE id = :id
                  AND status = \'Pending\'
            ');
            $stmt->execute([
                ':reviewed_by' => (int)$actor['id'],
                ':patient_charge_id' => $patientChargeId > 0 ? $patientChargeId : null,
                ':notes' => 'Automatically charged from billing request using ' . (string)$resolvedItem['item_name'] . '.',
                ':id' => $requestId,
            ]);

            if ($stmt->rowCount() !== 1) {
                throw new RuntimeException('Unable to update billing request after automatic charge.');
            }

            if (!$this->audit(
                (int)$actor['id'],
                (int)$request['patient_id'],
                (int)$request['visit_id'],
                'BILLING_REQUEST_AUTO_CHARGED',
                'Automatically converted billing request #' . $requestId . ' to patient charge #' . $patientChargeId . '.',
                (int)($request['department_id'] ?? 0) ?: null
            )) {
                throw new RuntimeException('Unable to audit automatic billing request charge.');
            }

            if ($transactionStarted) {
                $this->pdo->commit();
            }

            return [
                'success' => true,
                'billing_request_id' => $requestId,
                'patient_charge_id' => $patientChargeId,
                'auto_charged' => true,
                'skipped' => false,
                'errors' => [],
            ];
        } catch (Throwable $e) {
            $this->rollback();
            if ((string)getenv('HMS_APP_ENV') === 'testing') {
                return $this->failure(['Unable to automatically create charge from billing request: ' . $e->getMessage()]);
            }
            return $this->failure(['Unable to automatically create charge from billing request.']);
        }
    }

    public function cancelBillingRequest(int $requestId, string $reason, array $user): array
    {
        try {
            $reason = trim($reason);
            if ($reason === '') {
                return $this->failure(['Cancellation reason is required.']);
            }

            $transactionStarted = $this->beginTransactionIfNeeded();
            $request = $this->lockBillingRequest($requestId);
            if (!$request) {
                $this->rollback();
                return $this->failure(['Billing request not found.']);
            }

            if (!$this->canCancelBillingRequestRow($request, $user)) {
                $this->rollback();
                return $this->failure(['You are not allowed to cancel this billing request.']);
            }

            if ((string)$request['status'] !== 'Pending') {
                $this->rollback();
                return $this->failure(['Only pending billing requests can be cancelled.']);
            }

            $stmt = $this->pdo->prepare('
                UPDATE billing_requests
                SET status = \'Cancelled\',
                    reviewed_by = :reviewed_by,
                    reviewed_at = NOW(),
                    notes = :notes,
                    updated_at = NOW()
                WHERE id = :id
                  AND status = \'Pending\'
            ');
            $stmt->execute([
                ':reviewed_by' => (int)$user['id'],
                ':notes' => $reason,
                ':id' => $requestId,
            ]);

            if ($stmt->rowCount() !== 1) {
                throw new RuntimeException('Unable to cancel billing request.');
            }

            if (!$this->audit(
                (int)$user['id'],
                (int)$request['patient_id'],
                (int)$request['visit_id'],
                'BILLING_REQUEST_CANCELLED',
                'Cancelled billing request #' . $requestId . '.',
                (int)($request['department_id'] ?? 0) ?: null
            )) {
                throw new RuntimeException('Unable to audit billing request cancellation.');
            }

            if ($transactionStarted) {
                $this->pdo->commit();
            }

            return ['success' => true, 'billing_request_id' => $requestId, 'errors' => []];
        } catch (Throwable) {
            $this->rollback();
            return $this->failure(['Unable to cancel billing request.']);
        }
    }

    public function canCancelBillingRequestRow(array $request, array $user): bool
    {
        if ((string)($request['status'] ?? '') !== 'Pending') {
            return false;
        }

        if ($this->permissionService->canCancelBillingRequest($user)) {
            return true;
        }

        if (!$this->permissionService->canCreateBillingRequest($user)) {
            return false;
        }

        $userDepartmentId = (int)(
            $user['active_department_id']
            ?? $_SESSION['active_department_id']
            ?? $user['department_id']
            ?? 0
        );

        return (int)($request['requested_by'] ?? 0) === (int)($user['id'] ?? 0)
            || ($userDepartmentId > 0 && (int)($request['department_id'] ?? 0) === $userDepartmentId);
    }

    private function canMutateBilling(array $visit): bool
    {
        return !in_array((string)($visit['visit_status'] ?? ''), ['Completed', 'Cancelled'], true);
    }

    private function canMutateBillingForPayment(array $visit): bool
    {
        return (string)($visit['visit_status'] ?? '') !== 'Cancelled';
    }

    private function assertCanCreateCharge(array $user): void
    {
        if (!$this->permissionService->canCreatePatientCharge($user)) {
            throw new RuntimeException('You are not allowed to create patient charges.');
        }
    }

    private function assertCanCancelCharge(array $user): void
    {
        if (!$this->permissionService->canCancelPatientCharge($user)) {
            throw new RuntimeException('You are not allowed to cancel patient charges.');
        }
    }

    private function assertCanCreateBillingRequest(array $user): void
    {
        if (!$this->permissionService->canCreateBillingRequest($user)) {
            throw new RuntimeException('You are not allowed to create billing requests.');
        }
    }

    private function assertCanReviewBillingRequest(array $user): void
    {
        if (!$this->permissionService->canReviewBillingRequest($user)) {
            throw new RuntimeException('You are not allowed to review billing requests.');
        }
    }

    private function assertCanCancelBillingRequest(array $user): void
    {
        if (!$this->permissionService->canCancelBillingRequest($user)) {
            throw new RuntimeException('You are not allowed to cancel billing requests.');
        }
    }

    private function assertCanCreateInvoice(array $user): void
    {
        if (!$this->permissionService->canCreateInvoice($user)) {
            throw new RuntimeException('You are not allowed to create invoices.');
        }
    }

    private function assertCanRecordPayment(array $user): void
    {
        if (!$this->permissionService->canRecordPayment($user)) {
            throw new RuntimeException('You are not allowed to record payments.');
        }
    }

    private function assertCanApplyBillingDiscount(array $user): void
    {
        if (!$this->permissionService->canApplyBillingDiscount($user)) {
            throw new RuntimeException('You are not allowed to apply billing discounts.');
        }
    }

    private function assertCanCancelBillingDiscount(array $user): void
    {
        if (!$this->permissionService->canCancelBillingDiscount($user)) {
            throw new RuntimeException('You are not allowed to cancel billing discounts.');
        }
    }

    private function assertCanViewBilling(array $user): void
    {
        if (!$this->permissionService->canViewBilling($user)) {
            throw new RuntimeException('You are not allowed to view billing.');
        }
    }

    private function loadVisit(int $visitId): ?array
    {
        if ($visitId <= 0) {
            return null;
        }

        $stmt = $this->pdo->prepare('
            SELECT
                v.*,
                p.hospital_number,
                CONCAT(p.first_name, " ", p.last_name) AS patient_name,
                d.department_name
            FROM visits v
            INNER JOIN patients p ON p.id = v.patient_id
            LEFT JOIN departments d ON d.id = v.current_department_id
            WHERE v.id = :id
            LIMIT 1
        ');
        $stmt->execute([':id' => $visitId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    private function lockVisit(int $visitId): ?array
    {
        if ($visitId <= 0) {
            return null;
        }

        $stmt = $this->pdo->prepare('
            SELECT
                v.*,
                p.hospital_number,
                CONCAT(p.first_name, " ", p.last_name) AS patient_name,
                d.department_name
            FROM visits v
            INNER JOIN patients p ON p.id = v.patient_id
            LEFT JOIN departments d ON d.id = v.current_department_id
            WHERE v.id = :id
            LIMIT 1
            FOR UPDATE
        ');
        $stmt->execute([':id' => $visitId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    private function lockInvoice(int $invoiceId): ?array
    {
        if ($invoiceId <= 0) {
            return null;
        }

        $stmt = $this->pdo->prepare($this->invoiceBaseSelect() . ' WHERE i.id = :id LIMIT 1 FOR UPDATE');
        $stmt->execute([':id' => $invoiceId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ? $this->decorateInvoice($row) : null;
    }

    private function lockInvoiceByVisit(int $visitId): ?array
    {
        if ($visitId <= 0) {
            return null;
        }

        $stmt = $this->pdo->prepare($this->invoiceBaseSelect() . ' WHERE i.visit_id = :visit_id LIMIT 1 FOR UPDATE');
        $stmt->execute([':visit_id' => $visitId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ? $this->decorateInvoice($row) : null;
    }

    private function lockCharge(int $chargeId): ?array
    {
        if ($chargeId <= 0) {
            return null;
        }

        $stmt = $this->pdo->prepare($this->chargeBaseSelect() . ' WHERE pc.id = :id LIMIT 1 FOR UPDATE');
        $stmt->execute([':id' => $chargeId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ? $this->decorateCharge($row) : null;
    }

    private function lockPayment(int $paymentId): ?array
    {
        if ($paymentId <= 0) {
            return null;
        }

        $stmt = $this->pdo->prepare($this->paymentBaseSelect() . ' WHERE p.id = :id LIMIT 1 FOR UPDATE');
        $stmt->execute([':id' => $paymentId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ? $this->decoratePayment($row) : null;
    }

    private function lockDiscount(int $discountId): ?array
    {
        if ($discountId <= 0 || !$this->billingDiscountsAvailable()) {
            return null;
        }

        $stmt = $this->pdo->prepare($this->discountBaseSelect() . ' WHERE bd.id = :id LIMIT 1 FOR UPDATE');
        $stmt->execute([':id' => $discountId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ? $this->decorateDiscount($row) : null;
    }

    private function findChargeBySource(string $sourceModule, int $sourceRecordId): ?array
    {
        $stmt = $this->pdo->prepare($this->chargeBaseSelect() . ' WHERE pc.source_module = :source_module AND pc.source_record_id = :source_record_id LIMIT 1');
        $stmt->execute([
            ':source_module' => $sourceModule,
            ':source_record_id' => $sourceRecordId,
        ]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ? $this->decorateCharge($row) : null;
    }

    private function ensureInvoice(int $visitId, int $patientId, int $userId): int
    {
        $invoice = $this->getInvoiceByVisit($visitId);
        if ($invoice) {
            return (int)$invoice['id'];
        }

        $invoiceNumber = $this->generateInvoiceNumber();
        $stmt = $this->pdo->prepare('
            INSERT INTO invoices (
                invoice_number, visit_id, patient_id, total_amount,
                amount_paid, balance_due, status, created_by, created_at, updated_at
            ) VALUES (
                :invoice_number, :visit_id, :patient_id, 0.00,
                0.00, 0.00, \'Unpaid\', :created_by, NOW(), NOW()
            )
        ');
        $stmt->execute([
            ':invoice_number' => $invoiceNumber,
            ':visit_id' => $visitId,
            ':patient_id' => $patientId,
            ':created_by' => $userId,
        ]);

        return (int)$this->pdo->lastInsertId();
    }

    private function generateInvoiceNumber(): string
    {
        return sprintf('INV-%s-%s', date('Ymd'), strtoupper(bin2hex(random_bytes(3))));
    }

    private function sumActiveCharges(int $visitId): float
    {
        $stmt = $this->pdo->prepare('
            SELECT COALESCE(SUM(amount), 0)
            FROM patient_charges
            WHERE visit_id = :visit_id
              AND status = \'Active\'
        ');
        $stmt->execute([':visit_id' => $visitId]);
        return (float)$stmt->fetchColumn();
    }

    private function sumActiveDiscounts(int $visitId): float
    {
        if (!$this->billingDiscountsAvailable()) {
            return 0.0;
        }

        $stmt = $this->pdo->prepare('
            SELECT COALESCE(SUM(discount_amount), 0)
            FROM billing_discounts
            WHERE visit_id = :visit_id
              AND status = \'Active\'
        ');
        $stmt->execute([':visit_id' => $visitId]);
        return (float)$stmt->fetchColumn();
    }

    private function sumActiveDiscountsByScope(int $visitId): array
    {
        if (!$this->billingDiscountsAvailable()) {
            return [
                'charge_discounts' => 0.0,
                'invoice_discounts' => 0.0,
            ];
        }

        $stmt = $this->pdo->prepare('
            SELECT
                COALESCE(SUM(CASE WHEN patient_charge_id IS NOT NULL THEN discount_amount ELSE 0 END), 0) AS charge_discounts,
                COALESCE(SUM(CASE WHEN patient_charge_id IS NULL THEN discount_amount ELSE 0 END), 0) AS invoice_discounts
            FROM billing_discounts
            WHERE visit_id = :visit_id
              AND status = \'Active\'
        ');
        $stmt->execute([':visit_id' => $visitId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

        return [
            'charge_discounts' => (float)($row['charge_discounts'] ?? 0),
            'invoice_discounts' => (float)($row['invoice_discounts'] ?? 0),
        ];
    }

    private function sumActiveDiscountsForCharge(int $patientChargeId): float
    {
        if ($patientChargeId <= 0 || !$this->billingDiscountsAvailable()) {
            return 0.0;
        }

        $stmt = $this->pdo->prepare('
            SELECT COALESCE(SUM(discount_amount), 0)
            FROM billing_discounts
            WHERE patient_charge_id = :patient_charge_id
              AND status = \'Active\'
        ');
        $stmt->execute([':patient_charge_id' => $patientChargeId]);
        return (float)$stmt->fetchColumn();
    }

    private function sumPaymentsByVisit(int $visitId): float
    {
        $statusFilter = $this->columnExists('payments', 'status')
            ? " AND (status IS NULL OR status = 'Active')"
            : '';
        $stmt = $this->pdo->prepare('
            SELECT COALESCE(SUM(amount), 0)
            FROM payments
            WHERE visit_id = :visit_id
            ' . $statusFilter . '
        ');
        $stmt->execute([':visit_id' => $visitId]);
        return (float)$stmt->fetchColumn();
    }

    private function deriveInvoiceStatus(float $chargesTotal, float $paymentsTotal): string
    {
        if ($chargesTotal <= 0 && $paymentsTotal <= 0) {
            return 'Unpaid';
        }

        if ($paymentsTotal <= 0) {
            return 'Unpaid';
        }

        if ($paymentsTotal >= $chargesTotal) {
            return 'Paid';
        }

        return 'Partially Paid';
    }

    private function allowedDiscountPercentages(): array
    {
        return [5.0, 10.0, 15.0];
    }

    private function billingDiscountsAvailable(): bool
    {
        static $available = null;

        if ($available !== null) {
            return $available;
        }

        try {
            $stmt = $this->pdo->prepare(
                'SELECT COUNT(*)
                 FROM information_schema.tables
                 WHERE table_schema = DATABASE()
                   AND table_name = \'billing_discounts\''
            );
            $stmt->execute();
            $available = (int)$stmt->fetchColumn() > 0;
        } catch (Throwable) {
            $available = false;
        }

        return $available;
    }

    private function columnExists(string $table, string $column): bool
    {
        try {
            $stmt = $this->pdo->prepare('
                SELECT COUNT(*)
                FROM information_schema.COLUMNS
                WHERE TABLE_SCHEMA = DATABASE()
                  AND TABLE_NAME = :table
                  AND COLUMN_NAME = :column
            ');
            $stmt->execute([
                ':table' => $table,
                ':column' => $column,
            ]);
            return (int)$stmt->fetchColumn() > 0;
        } catch (Throwable) {
            return false;
        }
    }

    private function buildInvoiceFilters(array $filters): array
    {
        $where = [];
        $params = [];

        if (!empty($filters['invoice_number'])) {
            $where[] = 'i.invoice_number LIKE :invoice_number';
            $params[':invoice_number'] = '%' . trim((string)$filters['invoice_number']) . '%';
        }

        $visitId = (int)($filters['visit_id'] ?? $filters['encounter_id'] ?? 0);
        if ($visitId > 0) {
            $where[] = 'i.visit_id = :visit_id';
            $params[':visit_id'] = $visitId;
        }

        if (!empty($filters['visit_number'])) {
            $where[] = 'v.visit_number LIKE :visit_number';
            $params[':visit_number'] = '%' . trim((string)$filters['visit_number']) . '%';
        }

        if (!empty($filters['hospital_number'])) {
            $where[] = 'p.hospital_number LIKE :hospital_number';
            $params[':hospital_number'] = '%' . trim((string)$filters['hospital_number']) . '%';
        }

        if (!empty($filters['patient_name'])) {
            $patientNameLike = '%' . trim((string)$filters['patient_name']) . '%';
            $where[] = '(CONCAT(p.first_name, " ", p.last_name) LIKE :invoice_patient_name_full OR p.first_name LIKE :invoice_patient_name_first OR p.last_name LIKE :invoice_patient_name_last)';
            $params[':invoice_patient_name_full'] = $patientNameLike;
            $params[':invoice_patient_name_first'] = $patientNameLike;
            $params[':invoice_patient_name_last'] = $patientNameLike;
        }

        $status = trim((string)($filters['status'] ?? ''));
        if ($status !== '' && in_array($status, ['Unpaid', 'Partially Paid', 'Paid', 'Cancelled'], true)) {
            $where[] = 'i.status = :status';
            $params[':status'] = $status;
        }

        if (!empty($filters['payment_reference'])) {
            $where[] = 'EXISTS (
                SELECT 1
                FROM payments payment_filter
                WHERE payment_filter.invoice_id = i.id
                  AND payment_filter.reference LIKE :payment_reference
            )';
            $params[':payment_reference'] = '%' . trim((string)$filters['payment_reference']) . '%';
        }

        return [
            $where === [] ? '' : ' WHERE ' . implode(' AND ', $where),
            $params,
        ];
    }

    private function buildEncounterBillingFilters(array $filters): array
    {
        $where = [];
        $params = [];

        $visitId = (int)($filters['visit_id'] ?? $filters['encounter_id'] ?? 0);
        if ($visitId > 0) {
            $where[] = 'v.id = :visit_id';
            $params[':visit_id'] = $visitId;
        }

        if (!empty($filters['visit_number'])) {
            $where[] = 'v.visit_number LIKE :visit_number';
            $params[':visit_number'] = '%' . trim((string)$filters['visit_number']) . '%';
        }

        if (!empty($filters['hospital_number'])) {
            $where[] = 'p.hospital_number LIKE :hospital_number';
            $params[':hospital_number'] = '%' . trim((string)$filters['hospital_number']) . '%';
        }

        if (!empty($filters['patient_name'])) {
            $patientNameLike = '%' . trim((string)$filters['patient_name']) . '%';
            $where[] = '(CONCAT(p.first_name, " ", p.last_name) LIKE :encounter_patient_name_full OR p.first_name LIKE :encounter_patient_name_first OR p.last_name LIKE :encounter_patient_name_last)';
            $params[':encounter_patient_name_full'] = $patientNameLike;
            $params[':encounter_patient_name_first'] = $patientNameLike;
            $params[':encounter_patient_name_last'] = $patientNameLike;
        }

        if (!empty($filters['payment_reference'])) {
            $where[] = 'EXISTS (
                SELECT 1
                FROM payments payment_filter
                WHERE payment_filter.visit_id = v.id
                  AND payment_filter.reference LIKE :payment_reference
            )';
            $params[':payment_reference'] = '%' . trim((string)$filters['payment_reference']) . '%';
        }

        $status = trim((string)($filters['visit_status'] ?? ''));
        if ($status !== '' && in_array($status, ['Waiting', 'Reception', 'Records', 'Nursing', 'Doctor', 'Laboratory', 'Radiology', 'X-Ray', 'ECG', 'Plaster', 'POP', 'Pharmacy', 'Physiotherapy', 'Theatre', 'Accounts', 'Store', 'Orderly', 'Completed', 'Cancelled'], true)) {
            $where[] = 'v.visit_status = :visit_status';
            $params[':visit_status'] = $status;
        }

        return [
            $where === [] ? '' : ' WHERE ' . implode(' AND ', $where),
            $params,
        ];
    }

    private function buildBillingRequestFilters(array $filters): array
    {
        $where = [];
        $params = [];

        $visitId = (int)($filters['visit_id'] ?? 0);
        if ($visitId > 0) {
            $where[] = 'br.visit_id = :visit_id';
            $params[':visit_id'] = $visitId;
        }

        $encounterId = (int)($filters['encounter_id'] ?? 0);
        if ($encounterId > 0 && $visitId <= 0) {
            $where[] = 'br.visit_id = :encounter_id';
            $params[':encounter_id'] = $encounterId;
        }

        $departmentId = (int)($filters['department_id'] ?? 0);
        if ($departmentId > 0) {
            $where[] = 'br.department_id = :department_id';
            $params[':department_id'] = $departmentId;
        }

        $statuses = $filters['statuses'] ?? null;
        if (is_array($statuses)) {
            $allowedStatuses = array_values(array_intersect(
                ['Pending', 'Charged', 'Paid', 'Waived', 'Exempted', 'Cleared', 'Cancelled'],
                array_map('strval', $statuses)
            ));
            if ($allowedStatuses !== []) {
                $placeholders = [];
                foreach ($allowedStatuses as $index => $allowedStatus) {
                    $placeholder = ':status_' . $index;
                    $placeholders[] = $placeholder;
                    $params[$placeholder] = $allowedStatus;
                }
                $where[] = 'br.status IN (' . implode(', ', $placeholders) . ')';
            }
        }

        $status = trim((string)($filters['status'] ?? ''));
        if ($statuses === null && $status !== '' && in_array($status, ['Pending', 'Charged', 'Paid', 'Waived', 'Exempted', 'Cleared', 'Cancelled'], true)) {
            $where[] = 'br.status = :status';
            $params[':status'] = $status;
        }

        $sourceModule = trim((string)($filters['source_module'] ?? ''));
        if ($sourceModule !== '') {
            if (strcasecmp($sourceModule, 'Plaster') === 0) {
                $where[] = "br.source_module IN ('Plaster', 'POP')";
            } else {
                $where[] = 'br.source_module = :source_module';
                $params[':source_module'] = $sourceModule;
            }
        }

        $sourceRecordId = (int)($filters['source_record_id'] ?? 0);
        if ($sourceRecordId > 0) {
            $where[] = 'br.source_record_id = :source_record_id';
            $params[':source_record_id'] = $sourceRecordId;
        }

        $search = trim((string)($filters['search'] ?? ''));
        if ($search !== '') {
            $searchLike = '%' . $search . '%';
            $where[] = '(CONCAT(p.first_name, " ", p.last_name) LIKE :billing_search_patient
                OR p.hospital_number LIKE :billing_search_hospital
                OR v.visit_number LIKE :billing_search_visit
                OR d.department_name LIKE :billing_search_department
                OR br.description LIKE :billing_search_description
                OR bi.item_name LIKE :billing_search_item_name
                OR bi.item_code LIKE :billing_search_item_code
                OR EXISTS (
                    SELECT 1
                    FROM patient_charges ref_pc
                    INNER JOIN invoices ref_i ON ref_i.visit_id = ref_pc.visit_id
                    INNER JOIN payments ref_p ON ref_p.invoice_id = ref_i.id
                    WHERE ref_pc.id = br.patient_charge_id
                      AND (ref_i.invoice_number LIKE :billing_search_invoice
                           OR ref_p.reference LIKE :billing_search_reference)
                ))';
            $params[':billing_search_patient'] = $searchLike;
            $params[':billing_search_hospital'] = $searchLike;
            $params[':billing_search_visit'] = $searchLike;
            $params[':billing_search_department'] = $searchLike;
            $params[':billing_search_description'] = $searchLike;
            $params[':billing_search_item_name'] = $searchLike;
            $params[':billing_search_item_code'] = $searchLike;
            $params[':billing_search_invoice'] = $searchLike;
            $params[':billing_search_reference'] = $searchLike;
        }

        if (!empty($filters['patient_name'])) {
            $patientNameLike = '%' . trim((string)$filters['patient_name']) . '%';
            $where[] = '(CONCAT(p.first_name, " ", p.last_name) LIKE :billing_request_patient_name_full OR p.first_name LIKE :billing_request_patient_name_first OR p.last_name LIKE :billing_request_patient_name_last)';
            $params[':billing_request_patient_name_full'] = $patientNameLike;
            $params[':billing_request_patient_name_first'] = $patientNameLike;
            $params[':billing_request_patient_name_last'] = $patientNameLike;
        }

        if (!empty($filters['hospital_number'])) {
            $where[] = 'p.hospital_number LIKE :hospital_number';
            $params[':hospital_number'] = '%' . trim((string)$filters['hospital_number']) . '%';
        }

        if (!empty($filters['visit_number'])) {
            $where[] = 'v.visit_number LIKE :visit_number';
            $params[':visit_number'] = '%' . trim((string)$filters['visit_number']) . '%';
        }

        if (!empty($filters['reference'])) {
            $where[] = 'EXISTS (
                SELECT 1
                FROM patient_charges ref_pc_filter
                INNER JOIN invoices ref_i_filter ON ref_i_filter.visit_id = ref_pc_filter.visit_id
                INNER JOIN payments ref_p_filter ON ref_p_filter.invoice_id = ref_i_filter.id
                WHERE ref_pc_filter.id = br.patient_charge_id
                  AND (ref_i_filter.invoice_number LIKE :payment_reference_invoice
                       OR ref_p_filter.reference LIKE :payment_reference_value)
            )';
            $referenceLike = '%' . trim((string)$filters['reference']) . '%';
            $params[':payment_reference_invoice'] = $referenceLike;
            $params[':payment_reference_value'] = $referenceLike;
        }

        return [
            $where === [] ? '' : ' WHERE ' . implode(' AND ', $where),
            $params,
        ];
    }

    private function buildPaymentFilters(array $filters): array
    {
        $where = [];
        $params = [];

        $visitId = (int)($filters['visit_id'] ?? $filters['encounter_id'] ?? 0);
        if ($visitId > 0) {
            $where[] = 'p.visit_id = :visit_id';
            $params[':visit_id'] = $visitId;
        }

        $paymentStatus = trim((string)($filters['payment_status'] ?? ''));
        if ($paymentStatus !== '' && in_array($paymentStatus, ['Active', 'Cancelled'], true)) {
            $where[] = 'p.status = :payment_status';
            $params[':payment_status'] = $paymentStatus;
        }

        if (!empty($filters['invoice_number'])) {
            $where[] = 'i.invoice_number LIKE :invoice_number';
            $params[':invoice_number'] = '%' . trim((string)$filters['invoice_number']) . '%';
        }

        if (!empty($filters['visit_number'])) {
            $where[] = 'v.visit_number LIKE :visit_number';
            $params[':visit_number'] = '%' . trim((string)$filters['visit_number']) . '%';
        }

        if (!empty($filters['hospital_number'])) {
            $where[] = 'patient.hospital_number LIKE :hospital_number';
            $params[':hospital_number'] = '%' . trim((string)$filters['hospital_number']) . '%';
        }

        if (!empty($filters['patient_name'])) {
            $patientNameLike = '%' . trim((string)$filters['patient_name']) . '%';
            $where[] = '(CONCAT(patient.first_name, " ", patient.last_name) LIKE :payment_patient_name_full OR patient.first_name LIKE :payment_patient_name_first OR patient.last_name LIKE :payment_patient_name_last)';
            $params[':payment_patient_name_full'] = $patientNameLike;
            $params[':payment_patient_name_first'] = $patientNameLike;
            $params[':payment_patient_name_last'] = $patientNameLike;
        }

        if (!empty($filters['payment_reference'])) {
            $where[] = 'p.reference LIKE :payment_reference';
            $params[':payment_reference'] = '%' . trim((string)$filters['payment_reference']) . '%';
        }

        return [
            $where === [] ? '' : ' WHERE ' . implode(' AND ', $where),
            $params,
        ];
    }

    private function paymentMethodAllowlist(): array
    {
        return ['Cash', 'Card', 'Transfer', 'Other'];
    }

    private function normalizePaymentMethod(string $paymentMethod): string
    {
        $paymentMethod = trim($paymentMethod);
        if (!in_array($paymentMethod, $this->paymentMethodAllowlist(), true)) {
            throw new RuntimeException('Invalid payment method.');
        }

        return $paymentMethod;
    }

    private function chargeBaseSelect(): string
    {
        return '
            SELECT
                pc.*,
                bi.item_code,
                bi.item_name,
                bi.item_type,
                bi.unit,
                CASE WHEN br.id IS NOT NULL
                          AND br.notes LIKE \'Automatically charged from billing request using %\'
                     THEN 1 ELSE 0 END AS is_auto_charged,
                CONCAT(created_by.first_name, " ", created_by.last_name) AS created_by_name,
                CONCAT(cancelled_by.first_name, " ", cancelled_by.last_name) AS cancelled_by_name
            FROM patient_charges pc
            INNER JOIN billable_items bi ON bi.id = pc.billable_item_id
            LEFT JOIN billing_requests br
                ON pc.source_module = \'BillingRequest\'
               AND br.id = pc.source_record_id
            LEFT JOIN users created_by ON created_by.id = pc.created_by
            LEFT JOIN users cancelled_by ON cancelled_by.id = pc.cancelled_by
        ';
    }

    private function invoiceBaseSelect(): string
    {
        return '
            SELECT
                i.*,
                p.hospital_number,
                CONCAT(p.first_name, " ", p.last_name) AS patient_name,
                v.visit_number,
                d.department_name,
                CONCAT(created_by.first_name, " ", created_by.last_name) AS created_by_name
            FROM invoices i
            INNER JOIN visits v ON v.id = i.visit_id
            INNER JOIN patients p ON p.id = i.patient_id
            LEFT JOIN departments d ON d.id = v.current_department_id
            LEFT JOIN users created_by ON created_by.id = i.created_by
        ';
    }

    private function paymentBaseSelect(): string
    {
        $hasPaymentCancellationColumns = $this->columnExists('payments', 'status')
            && $this->columnExists('payments', 'cancelled_by');

        return '
            SELECT
                p.*,
                i.invoice_number,
                i.status AS invoice_status,
                i.total_amount AS invoice_total_amount,
                i.amount_paid AS invoice_amount_paid,
                i.balance_due AS invoice_balance_due,
                ' . ($hasPaymentCancellationColumns ? 'p.status,' : '\'Active\' AS status,') . '
                CONCAT(received_by.first_name, " ", received_by.last_name) AS received_by_name,
                ' . ($hasPaymentCancellationColumns ? 'CONCAT(cancelled_by.first_name, " ", cancelled_by.last_name)' : 'NULL') . ' AS cancelled_by_name,
                CONCAT(patient.first_name, " ", patient.last_name) AS patient_name,
                patient.hospital_number,
                v.visit_number
            FROM payments p
            INNER JOIN invoices i ON i.id = p.invoice_id
            INNER JOIN patients patient ON patient.id = p.patient_id
            INNER JOIN visits v ON v.id = p.visit_id
            LEFT JOIN users received_by ON received_by.id = p.received_by
            ' . ($hasPaymentCancellationColumns ? 'LEFT JOIN users cancelled_by ON cancelled_by.id = p.cancelled_by' : '') . '
        ';
    }

    private function discountBaseSelect(): string
    {
        return '
            SELECT
                bd.*,
                pc.description AS charge_description,
                bi.item_name AS charge_item_name,
                CONCAT(applied_by.first_name, " ", applied_by.last_name) AS applied_by_name,
                CONCAT(cancelled_by.first_name, " ", cancelled_by.last_name) AS cancelled_by_name
            FROM billing_discounts bd
            LEFT JOIN patient_charges pc ON pc.id = bd.patient_charge_id
            LEFT JOIN billable_items bi ON bi.id = pc.billable_item_id
            LEFT JOIN users applied_by ON applied_by.id = bd.applied_by
            LEFT JOIN users cancelled_by ON cancelled_by.id = bd.cancelled_by
        ';
    }

    private function billingRequestBaseSelect(): string
    {
        return '
            SELECT
                br.*,
                v.visit_number,
                v.visit_status,
                p.hospital_number,
                CONCAT(p.first_name, " ", p.last_name) AS patient_name,
                d.department_name,
                bi.item_code AS suggested_item_code,
                bi.item_name AS suggested_item_name,
                bi.unit_price AS suggested_unit_price,
                charged_item.item_name AS charged_item_name,
                CONCAT(requested_by.first_name, " ", requested_by.last_name) AS requested_by_name,
                CONCAT(reviewed_by.first_name, " ", reviewed_by.last_name) AS reviewed_by_name
            FROM billing_requests br
            INNER JOIN visits v ON v.id = br.visit_id
            INNER JOIN patients p ON p.id = br.patient_id
            INNER JOIN departments d ON d.id = br.department_id
            LEFT JOIN billable_items bi ON bi.id = br.suggested_billable_item_id
            LEFT JOIN patient_charges pc ON pc.id = br.patient_charge_id
            LEFT JOIN billable_items charged_item ON charged_item.id = pc.billable_item_id
            LEFT JOIN users requested_by ON requested_by.id = br.requested_by
            LEFT JOIN users reviewed_by ON reviewed_by.id = br.reviewed_by
        ';
    }

    private function decorateCharge(array $row): array
    {
        $row['display_unit_price'] = number_format((float)($row['unit_price'] ?? 0), 2);
        $row['display_amount'] = number_format((float)($row['amount'] ?? 0), 2);
        $row['display_quantity'] = rtrim(rtrim(number_format((float)($row['quantity'] ?? 0), 2, '.', ''), '0'), '.');
        return $row;
    }

    private function decorateInvoice(array $row): array
    {
        $row['display_total_amount'] = number_format((float)($row['total_amount'] ?? 0), 2);
        $row['display_amount_paid'] = number_format((float)($row['amount_paid'] ?? 0), 2);
        $row['display_balance_due'] = number_format((float)($row['balance_due'] ?? 0), 2);
        return $row;
    }

    private function decoratePayment(array $row): array
    {
        $row['display_amount'] = number_format((float)($row['amount'] ?? 0), 2);
        return $row;
    }

    private function decorateDiscount(array $row): array
    {
        $row['display_discount_value'] = rtrim(
            rtrim(number_format((float)($row['discount_value'] ?? 0), 2, '.', ''), '0'),
            '.'
        );
        $row['display_discount_amount'] = number_format((float)($row['discount_amount'] ?? 0), 2);
        $row['discount_scope'] = !empty($row['patient_charge_id']) ? 'Charge' : 'Invoice';
        $chargeLabel = trim((string)($row['charge_item_name'] ?? $row['charge_description'] ?? ''));
        $row['discount_scope_label'] = !empty($row['patient_charge_id'])
            ? ('Charge #' . (int)$row['patient_charge_id'] . ($chargeLabel !== '' ? ' - ' . $chargeLabel : ''))
            : 'Whole Invoice';
        return $row;
    }

    private function decorateBillingRequest(array $row): array
    {
        $row['display_quantity'] = rtrim(rtrim(number_format((float)($row['quantity'] ?? 0), 2, '.', ''), '0'), '.');
        $row['display_suggested_unit_price'] = isset($row['suggested_unit_price'])
            ? number_format((float)$row['suggested_unit_price'], 2)
            : null;
        return $row;
    }

    private function resolveAutomaticBillableItem(array $request): ?array
    {
        $suggestedItemId = (int)($request['suggested_billable_item_id'] ?? 0);
        if ($suggestedItemId > 0) {
            $suggested = $this->accountsService->getItemById($suggestedItemId);
            if ($suggested && !empty($suggested['is_active'])) {
                return $suggested;
            }
        }

        $departmentId = (int)($request['department_id'] ?? 0);
        if ($departmentId <= 0) {
            return null;
        }

        $sourceModule = trim((string)($request['source_module'] ?? ''));
        if ($sourceModule !== '') {
            $like = '%' . $sourceModule . '%';
            $stmt = $this->pdo->prepare('
                SELECT *
                FROM billable_items
                WHERE department_id = :department_id
                  AND is_active = 1
                  AND (
                      item_code = :source_module_code
                      OR item_name = :source_module_name
                      OR item_name LIKE :like_source_module_name
                      OR description LIKE :like_source_module_description
                  )
                ORDER BY item_name ASC, id ASC
                LIMIT 2
            ');
            $stmt->execute([
                ':department_id' => $departmentId,
                ':source_module_code' => $sourceModule,
                ':source_module_name' => $sourceModule,
                ':like_source_module_name' => $like,
                ':like_source_module_description' => $like,
            ]);
            $matches = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
            if (count($matches) === 1) {
                return $matches[0];
            }
        }

        $stmt = $this->pdo->prepare('
            SELECT *
            FROM billable_items
            WHERE department_id = :department_id
              AND is_active = 1
            ORDER BY item_name ASC, id ASC
            LIMIT 2
        ');
        $stmt->execute([':department_id' => $departmentId]);
        $departmentItems = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        return count($departmentItems) === 1 ? $departmentItems[0] : null;
    }

    private function markBillingRequestAutoChargeSkipped(int $requestId, string $note): void
    {
        $stmt = $this->pdo->prepare('
            UPDATE billing_requests
            SET notes = :notes,
                updated_at = NOW()
            WHERE id = :id
              AND status = \'Pending\'
              AND (notes IS NULL OR notes NOT LIKE \'Automatic charge pending:%\')
        ');
        $stmt->execute([
            ':notes' => $note,
            ':id' => $requestId,
        ]);
    }

    private function lockBillingRequest(int $requestId): ?array
    {
        if ($requestId <= 0) {
            return null;
        }

        $stmt = $this->pdo->prepare($this->billingRequestBaseSelect() . ' WHERE br.id = :id LIMIT 1 FOR UPDATE');
        $stmt->execute([':id' => $requestId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ? $this->decorateBillingRequest($row) : null;
    }

    private function canViewBillingRequestRow(array $row, array $user): bool
    {
        if ($this->permissionService->canViewBillingRequests($user)) {
            return true;
        }

        if (!$this->permissionService->canCreateBillingRequest($user)) {
            return false;
        }

        $userDepartmentId = (int)(
            $user['active_department_id']
            ?? $_SESSION['active_department_id']
            ?? $user['department_id']
            ?? 0
        );

        return (int)($row['requested_by'] ?? 0) === (int)($user['id'] ?? 0)
            || ($userDepartmentId > 0 && (int)($row['department_id'] ?? 0) === $userDepartmentId);
    }

    private function departmentExists(int $departmentId): bool
    {
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM departments WHERE id = :id');
        $stmt->execute([':id' => $departmentId]);
        return (int)$stmt->fetchColumn() > 0;
    }

    private function refreshPhysiotherapyPatientAccess(
        int $patientId,
        ?int $invoiceId,
        ?int $paymentId,
        int $userId
    ): void {
        if ($patientId <= 0 || !$this->tableExists('physiotherapy_patient_access')) {
            return;
        }

        $stmt = $this->pdo->prepare('
            SELECT i.id AS invoice_id
            FROM invoices i
            INNER JOIN patient_charges pc
                ON pc.visit_id = i.visit_id
               AND pc.patient_id = i.patient_id
               AND pc.status = \'Active\'
            INNER JOIN billable_items bi
                ON bi.id = pc.billable_item_id
            WHERE i.patient_id = :patient_id
              AND i.status = \'Paid\'
              AND bi.item_code IN (
                  \'PHY-SRV-TREATMENT-ADULT\',
                  \'PHY-SRV-TREATMENT-CHILD\'
              )
            ORDER BY i.updated_at DESC, i.id DESC
            LIMIT 1
        ');
        $stmt->execute([':patient_id' => $patientId]);
        $paidInvoiceId = (int)($stmt->fetchColumn() ?: 0);

        if ($paidInvoiceId <= 0) {
            $delete = $this->pdo->prepare('DELETE FROM physiotherapy_patient_access WHERE patient_id = :patient_id');
            $delete->execute([':patient_id' => $patientId]);
            return;
        }

        $sourcePaymentId = $paymentId;
        if ($sourcePaymentId === null || $sourcePaymentId <= 0) {
            $paymentStmt = $this->pdo->prepare('
                SELECT id
                FROM payments
                WHERE patient_id = :patient_id
                  AND invoice_id = :invoice_id
                  AND status = \'Active\'
                ORDER BY created_at DESC, id DESC
                LIMIT 1
            ');
            $paymentStmt->execute([
                ':patient_id' => $patientId,
                ':invoice_id' => $paidInvoiceId,
            ]);
            $sourcePaymentId = (int)($paymentStmt->fetchColumn() ?: 0) ?: null;
        }

        $upsert = $this->pdo->prepare('
            INSERT INTO physiotherapy_patient_access (
                patient_id, valid_until, source_invoice_id, source_payment_id,
                granted_by, granted_at, updated_at
            ) VALUES (
                :patient_id, DATE_ADD(CURDATE(), INTERVAL 30 YEAR), :invoice_id,
                :payment_id, :granted_by, NOW(), NOW()
            )
            ON DUPLICATE KEY UPDATE
                valid_until = GREATEST(valid_until, VALUES(valid_until)),
                source_invoice_id = VALUES(source_invoice_id),
                source_payment_id = VALUES(source_payment_id),
                granted_by = VALUES(granted_by),
                updated_at = NOW()
        ');
        $upsert->execute([
            ':patient_id' => $patientId,
            ':invoice_id' => $paidInvoiceId,
            ':payment_id' => $sourcePaymentId,
            ':granted_by' => $userId > 0 ? $userId : null,
        ]);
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

    private function audit(
        int $userId,
        int $patientId,
        int $visitId,
        string $action,
        string $description,
        ?int $departmentId = null
    ): bool {
        return $this->auditService->logPatient(
            $userId,
            $patientId,
            $visitId,
            'Billing',
            $action,
            $description,
            $departmentId,
            'INFO',
            $action
        );
    }

    private function beginTransactionIfNeeded(): bool
    {
        if ($this->pdo->inTransaction()) {
            return false;
        }

        $this->pdo->beginTransaction();
        return true;
    }

    private function rollback(): void
    {
        if ($this->pdo->inTransaction()) {
            $this->pdo->rollBack();
        }
    }

    private function failure(array $errors): array
    {
        return ['success' => false, 'errors' => $errors];
    }
}
