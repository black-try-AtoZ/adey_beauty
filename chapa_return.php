<?php
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/chapa.php';
require_login();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $attemptId = filter_var($_POST['attempt_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $attempt = $attemptId === false ? null : chapa_attempt_by_id((int)$attemptId);
} else {
    $merchantReference = $_GET['ref'] ?? '';
    $attempt = is_string($merchantReference) && $merchantReference !== ''
        ? chapa_attempt_by_reference($merchantReference)
        : null;
}

if (!$attempt || !user_order_access(['user_id' => $attempt['order_user_id'] ?? 0])) {
    http_response_code(404);
    exit('Payment attempt not found.');
}
if ($attempt['payment_method'] !== 'Chapa') {
    http_response_code(404);
    exit('Payment attempt not found.');
}

$publicOrderNumber = order_number_label([
    'id' => (int)$attempt['order_id'],
    'order_number' => $attempt['order_number'] ?? null,
]);

try {
    $reference = $attempt['merchant_reference'];
    $verification = chapa_verify_payment($reference);
    $result = chapa_apply_verification($attempt, $verification);
    switch ($result['status']) {
        case 'SUCCESS':
            flash('Payment confirmed for order ' . $publicOrderNumber . '.', 'success');
            break;
        case 'PENDING':
        case 'AUTH_NEEDED':
            flash('Payment for order ' . $publicOrderNumber . ' is awaiting confirmation.', 'info');
            break;
        case 'FAILED':
        case 'BLOCKED':
            flash('Chapa reports that payment for order ' . $publicOrderNumber . ' failed. You can retry from the order page.', 'error');
            break;
        case 'CANCELLED':
            flash('Payment for order ' . $publicOrderNumber . ' was cancelled. You can retry from the order page.', 'error');
            break;
        case 'INCOMPLETE':
            flash('Payment for order ' . $publicOrderNumber . ' was not completed. You can retry from the order page.', 'error');
            break;
        default:
            flash('Chapa payment details could not be matched to order ' . $publicOrderNumber . '. The order has not been marked Paid.', 'error');
            break;
    }
} catch (Throwable $e) {
    error_log('Chapa return verification failed.');
    flash('Chapa could not confirm payment for order ' . $publicOrderNumber . '. Check the order status again shortly.', 'error');
}
redirect('order.php?id=' . (int)$attempt['order_id']);
