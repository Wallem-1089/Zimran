<?php

declare(strict_types=1);

require __DIR__ . '/_bootstrap.php';

$requestId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT) ?: 0;
$request = $requestId > 0 ? $registrationBillingService->getRequestById($requestId) : null;
if (!$request || (string)($request['status'] ?? '') !== 'Paid') {
    http_response_code(404);
    exit('Paid registration payment not found.');
}
if (!$permissionService->canViewReceipts($currentUser)
    && !$permissionService->canViewBillingRequests($currentUser)
) {
    http_response_code(403);
    exit('You are not allowed to view this receipt.');
}

$patientName = trim((string)($request['patient_name'] ?? ''));
if ($patientName === '') {
    $patientName = trim((string)($request['first_name'] ?? '') . ' ' . (string)($request['last_name'] ?? ''));
}
$receiptNumber = 'PR-' . str_pad((string)$request['id'], 6, '0', STR_PAD_LEFT);
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Registration Payment Receipt <?= e($receiptNumber) ?></title>
    <style>
        body { font-family: Arial, sans-serif; color:#111; margin:2rem; }
        .receipt { max-width:760px; margin:auto; }
        h1 { margin-bottom:.25rem; }
        .muted { color:#555; }
        table { width:100%; border-collapse:collapse; margin-top:1.5rem; }
        th, td { border:1px solid #bbb; padding:.65rem; text-align:left; }
        th { width:35%; background:#f4f4f4; }
        .total { font-size:1.2rem; font-weight:700; }
        .actions { margin:1rem 0; }
        @media print { .actions { display:none; } body { margin:0; } }
    </style>
</head>
<body>
<main class="receipt">
    <div class="actions"><button type="button" onclick="window.print()">Print Receipt</button></div>
    <h1>Registration Payment Receipt</h1>
    <p class="muted">Receipt No.: <?= e($receiptNumber) ?> | Paid: <?= e((string)($request['cleared_at'] ?? '-')) ?></p>
    <table>
        <tr><th>Patient / Family</th><td><?= e($patientName !== '' ? $patientName : 'Family ' . (string)($request['card_number'] ?? '-')) ?></td></tr>
        <tr><th>Hospital Number</th><td><?= e((string)($request['hospital_number'] ?? 'Pending')) ?></td></tr>
        <tr><th>Payment Type</th><td><?= e((string)($request['billing_type'] ?? '-')) ?></td></tr>
        <tr><th>Payment Method</th><td><?= e((string)($request['payment_method'] ?? '-')) ?></td></tr>
        <tr><th>Receiving Bank</th><td><?= e((string)($request['receiving_bank'] ?? '-')) ?></td></tr>
        <tr><th>Payment Reference</th><td><?= e((string)($request['payment_reference'] ?? '-')) ?></td></tr>
        <tr><th>Amount Paid</th><td class="total">₦<?= e(number_format((float)($request['paid_amount'] ?? $request['amount'] ?? 0), 2)) ?></td></tr>
    </table>
</main>
</body>
</html>
