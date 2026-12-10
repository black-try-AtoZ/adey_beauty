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
    $attempt = null;
    if (is_string($merchantReference) && $merchantReference !== '') {
        $stmt = db()->prepare(
            'SELECT a.*,o.user_id AS order_user_id,o.payment_method,o.payment_status AS order_payment_status,o.total_price
             FROM chapa_payment_attempts a JOIN orders o ON o.id=a.order_id
             WHERE a.merchant_reference=?'
        );
        $stmt->execute([$merchantReference]);
        $attempt = $stmt->fetch() ?: null;
    }
}

if (!$attempt || !user_order_access(['user_id' => $attempt['order_user_id'] ?? 0])) {
    http_response_code(404);
    exit('Payment attempt not found.');
}
if ($attempt['payment_method'] !== 'Chapa') {
    http_response_code(404);
    exit('Payment attempt not found.');
}

try {
    $verification = chapa_verify_payment($attempt['merchant_reference']);
    $result = chapa_apply_verification($attempt, $verification);
    if ($result['status'] === 'SUCCESS') {
        flash('Payment confirmed by Chapa.', 'success');
    } elseif ($result['status'] === 'VERIFICATION_MISMATCH') {
        flash('Chapa payment details could not be matched. The order has not been marked Paid.', 'error');
    } elseif (in_array($result['status'], ['FAILED', 'CANCELLED', 'INCOMPLETE', 'BLOCKED'], true)) {
        flash('Chapa reports that this payment did not complete. You can retry from the order page.', 'error');
    }
} catch (ChapaVerificationException $e) {
    error_log('Chapa verification response was invalid.');
    flash('Chapa could not confirm this payment. The order has not been marked Paid.', 'error');
} catch (Throwable $e) {
    error_log('Chapa return verification failed.');
    flash('Payment verification is still pending. Please check again shortly.', 'error');
}
redirect('order.php?id=' . (int)$attempt['order_id']);
