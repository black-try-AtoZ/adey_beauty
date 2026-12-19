<?php
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/chapa.php';
require_customer();

$orderId = filter_var($_GET['order'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if ($orderId === false) {
    http_response_code(404);
    exit('Order not found.');
}
$stmt = db()->prepare('SELECT * FROM orders WHERE id=?');
$stmt->execute([(int)$orderId]);
$order = $stmt->fetch();
if (!$order || !user_order_access($order)) {
    http_response_code(404);
    exit('Order not found.');
}
if ($order['payment_method'] !== 'Chapa') {
    redirect('order.php?id=' . (int)$orderId);
}
if ($order['payment_status'] === 'Paid') {
    redirect('order.php?id=' . (int)$orderId);
}

$latestStmt = db()->prepare(
    'SELECT * FROM chapa_payment_attempts WHERE order_id=? ORDER BY id DESC LIMIT 1'
);
$latestStmt->execute([(int)$orderId]);
$latestAttempt = $latestStmt->fetch() ?: null;
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    try {
        $url = chapa_start_checkout((int)$orderId, (int)current_user()['id']);
        redirect($url);
    } catch (PaymentWorkflowException $e) {
        $error = $e->getMessage();
    } catch (Throwable $e) {
        error_log('Chapa checkout start failed.');
        $error = 'Unable to start Chapa checkout. Please try again or contact the store.';
    }
}

$pageTitle = 'Chapa payment';
$pageCss = 'checkout.css';
require __DIR__ . '/includes/header.php';
?>
<div class="checkout-wrap">
    <h1>Pay with Chapa</h1>
    <?php if ($error !== ''): ?><div class="alert alert-error"><?=e($error)?></div><?php endif; ?>
    <section class="panel">
        <p>Order <?=e(order_number_label($order))?> — <?=money($order['total_price'])?></p>
        <?php if ($latestAttempt && in_array($latestAttempt['status'], ['PENDING', 'AUTH_NEEDED', 'INITIALIZING'], true)): ?>
            <p class="alert alert-info">Payment is pending. Continue to the hosted checkout or return here after completing payment. Your order is not marked Paid until Chapa confirms it.</p>
        <?php elseif ($latestAttempt && $latestAttempt['status'] === 'VERIFICATION_MISMATCH'): ?>
            <p class="alert alert-error">We could not confirm this payment with Chapa. The order has not been marked Paid. Please contact the store before trying again.</p>
        <?php elseif ($latestAttempt && chapa_retryable_attempt_status($latestAttempt['status'])): ?>
            <p class="alert alert-error">The previous payment attempt is <?=e(strtolower($latestAttempt['status']))?>. You can safely retry below.</p>
        <?php endif; ?>
        <?php if (!chapa_checkout_available()): ?>
            <p class="alert alert-error">Chapa is not configured for <?=e(strtoupper(chapa_mode() ?? 'selected'))?> mode. Set CHAPA_MODE, its matching private key, CHAPA_WEBHOOK_SECRET, and APP_URL in the server environment.</p>
        <?php elseif (!$latestAttempt || chapa_retryable_attempt_status($latestAttempt['status'])
            || in_array($latestAttempt['status'], ['PENDING', 'AUTH_NEEDED', 'INITIALIZING'], true)): ?>
            <form method="post">
                <input type="hidden" name="csrf" value="<?=e(csrf_token())?>">
                <button class="btn full" type="submit">Continue to Chapa secure checkout</button>
            </form>
        <?php endif; ?>
        <p><a href="order.php?id=<?=(int)$orderId?>">Return to order details</a></p>
    </section>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
