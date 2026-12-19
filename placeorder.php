<?php
require_once 'functions.php';
require_customer();
$items = cart_items();
if (!$items) redirect('cart.php');
$ship = $_SESSION['shipping'] ?? null;
if (!is_array($ship)
    || validate_text_input($ship['address'] ?? null, 'Delivery address', 8, 255) !== null
    || !is_string($ship['phone'] ?? null)
    || !preg_match('/^(?:\+251|251|0)(?:9|7)[0-9]{8}$/', preg_replace('/[\s()-]+/', '', $ship['phone'] ?? ''))
    || !in_array($ship['delivery_zone'] ?? '', ['addis_core','addis_outskirts','regional'], true)) redirect('shipping.php');
if (!is_string($_SESSION['payment_method'] ?? null)
    || !in_array($_SESSION['payment_method'], ['Telebirr','CBE Birr','Cash on Delivery','Chapa'], true)) redirect('payment.php');
$totals = order_totals($items, $ship['delivery_zone']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $checkoutToken = $_SESSION['checkout_token'] ?? '';
    if (!is_string($checkoutToken) || strlen($checkoutToken) < 32) {
        $checkoutToken = bin2hex(random_bytes(32));
        $_SESSION['checkout_token'] = $checkoutToken;
    }

    try {
        db()->beginTransaction();
        $existing = db()->prepare('SELECT order_id FROM checkout_idempotency WHERE user_id=? AND idempotency_token=?');
        $existing->execute([current_user()['id'], $checkoutToken]);
        $existingOrder = (int)$existing->fetchColumn();
        if ($existingOrder) {
            db()->commit();
            $existingMethod = db()->prepare('SELECT payment_method FROM orders WHERE id=? AND user_id=?');
            $existingMethod->execute([$existingOrder, current_user()['id']]);
            $existingPaymentMethod = $existingMethod->fetchColumn();
            $destination = 'order.php?id=' . $existingOrder;
            if (in_array($existingPaymentMethod, ['Telebirr', 'CBE Birr'], true)) {
                $destination = 'payment.php?order=' . $existingOrder;
            } elseif ($existingPaymentMethod === 'Chapa') {
                $destination = 'chapa_checkout.php?order=' . $existingOrder;
            }
            redirect($destination);
        }

        $manual = in_array($_SESSION['payment_method'], ['Telebirr', 'CBE Birr'], true);
        $chapa = $_SESSION['payment_method'] === 'Chapa';
        if ($chapa) {
            require_once __DIR__ . '/chapa.php';
            if (!chapa_checkout_available()) {
                throw new PaymentWorkflowException('Chapa Test Mode is not configured. Please choose another payment method.');
            }
        }
        if ($manual) {
            $settings = payment_settings();
            $methodEnabled = $settings && (
                $_SESSION['payment_method'] === 'Telebirr'
                    ? (int)$settings['telebirr_enabled'] === 1
                    : (int)$settings['cbe_birr_enabled'] === 1
            );
            if (!$methodEnabled) {
                throw new PaymentWorkflowException('The selected payment method is currently unavailable.');
            }
        }

        $paymentStatus = $manual ? 'Awaiting Payment' : 'Pending';
        $publicOrderNumber = allocate_order_number();
        $order = db()->prepare(
            'INSERT INTO orders
             (order_number,user_id,address,phone,delivery_zone,payment_method,payment_status,items_price,tax_price,shipping_price,total_price)
             VALUES(?,?,?,?,?,?,?,?,?,?,?)'
        );
        $order->execute([
            $publicOrderNumber,
            current_user()['id'],
            $ship['address'],
            $ship['phone'],
            $ship['delivery_zone'],
            $_SESSION['payment_method'],
            $paymentStatus,
            $totals['items'],
            $totals['tax'],
            $totals['shipping'],
            $totals['total']
        ]);
        $orderId = (int)db()->lastInsertId();

        $claim = db()->prepare('INSERT INTO checkout_idempotency(user_id,idempotency_token,order_id) VALUES(?,?,?)');
        $claim->execute([current_user()['id'], $checkoutToken, $orderId]);
        $line = db()->prepare('INSERT INTO order_items(order_id,product_id,product_name,image,price,qty) VALUES(?,?,?,?,?,?)');
        $stock = db()->prepare('UPDATE products SET stock=stock-? WHERE id=? AND stock>=?');
        foreach ($items as $item) {
            $stock->execute([$item['qty'], $item['id'], $item['qty']]);
            if (!$stock->rowCount()) throw new RuntimeException('Insufficient stock.');
            $line->execute([$orderId, $item['id'], $item['name'], $item['image'], $item['price'], $item['qty']]);
        }

        if ($manual || $chapa) {
            add_payment_audit(
                $orderId,
                'payment_initiated',
                null,
                $paymentStatus,
                'customer',
                current_user()['id'],
                null,
                null,
                ['payment_method' => $_SESSION['payment_method'], 'amount_due' => $totals['total']]
            );
        }

        $clearCart = db()->prepare('DELETE FROM customer_cart_items WHERE user_id=?');
        $clearCart->execute([current_user()['id']]);
        db()->commit();
        unset($_SESSION['cart'], $_SESSION['shipping'], $_SESSION['payment_method']);
        if ($manual) redirect('payment.php?order=' . $orderId);
        if ($chapa) redirect('chapa_checkout.php?order=' . $orderId);
        redirect('order.php?id=' . $orderId);
    } catch (PaymentWorkflowException $e) {
        if (db()->inTransaction()) db()->rollBack();
        flash($e->getMessage(), 'error');
    } catch (Throwable $e) {
        if (db()->inTransaction()) db()->rollBack();
        error_log('Checkout order creation failed: ' . $e->getMessage());
        flash('Unable to place your order right now. Please try again or contact the store.', 'error');
    }
}

$pageTitle = 'Review order';
$pageCss = 'checkout.css';
require 'includes/header.php';
?>
<div class="steps"><span class="done">1. Cart</span><span class="done">2. Shipping</span><span class="done">3. Payment</span><span class="current">4. Place order</span></div>
<h1 class="section-title">Review your order</h1>
<div class="review-order">
    <div>
        <section class="panel">
            <h2>Shipping</h2>
            <p><?=e($ship['address'])?></p>
            <p><?=e($ship['phone'])?></p>
            <p><?=e(str_replace('_', ' ', $ship['delivery_zone']))?></p>
        </section>
        <section class="panel">
            <h2>Payment method</h2>
            <p><?=e($_SESSION['payment_method'])?></p>
        </section>
        <section class="panel">
            <h2>Order items</h2>
            <?php foreach ($items as $item): ?>
                <div class="order-line">
                    <img src="<?=e(product_image($item['image']))?>" alt="">
                    <span><?=e($item['name'])?> × <?=$item['qty']?></span>
                    <strong><?=money($item['price'] * $item['qty'])?></strong>
                </div>
            <?php endforeach; ?>
        </section>
    </div>
    <aside class="panel">
        <h2>Order summary</h2>
        <p><span>Items</span><strong><?=money($totals['items'])?></strong></p>
        <p><span>Shipping</span><strong><?=money($totals['shipping'])?></strong></p>
        <p><span>VAT (15%)</span><strong><?=money($totals['tax'])?></strong></p>
        <hr>
        <h2 class="price"><?=money($totals['total'])?></h2>
        <form method="post">
            <input type="hidden" name="csrf" value="<?=e(csrf_token())?>">
            <button class="btn full">Place order</button>
        </form>
    </aside>
</div>
<?php require 'includes/footer.php'; ?>
