<?php

declare(strict_types=1);

require __DIR__ . '/_bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: registration_requests.php');
    exit;
}

requireCsrfToken();

$requestId = (int)($_POST['request_id'] ?? 0);
$paymentData = [
    'amount' => (string)($_POST['amount'] ?? ''),
    'payment_method' => (string)($_POST['payment_method'] ?? ''),
    'receiving_bank' => (string)($_POST['receiving_bank'] ?? ''),
    'reference' => (string)($_POST['reference'] ?? ''),
    'notes' => (string)($_POST['notes'] ?? ''),
];
$returnTo = trim((string)($_POST['return_to'] ?? ''));
$isSafeReturn = $returnTo === 'registration_requests.php'
    || preg_match('/^\.\.\/patients\/view\.php\?id=\d+$/', $returnTo) === 1;
$result = $registrationBillingService->recordRegistrationPayment($requestId, $currentUser, $paymentData);

if (empty($result['success'])) {
    $_SESSION['error_message'] = implode(' ', $result['errors'] ?? ['Unable to record registration payment.']);
} else {
    $_SESSION['success_message'] = 'Registration payment recorded and cleared successfully.';
}

header('Location: ' . ($isSafeReturn ? $returnTo : 'registration_requests.php'));
exit;
