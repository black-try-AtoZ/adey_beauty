<?php
require_once 'functions.php';
require_once __DIR__ . '/chapa.php';
require_login();

$orderId = isset($_GET['order']) ? filter_var($_GET['order'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) : 0;
if ($orderId === false) { http_response_code(400); exit('Invalid order reference.'); }

if ($orderId > 0) {
    $stmt = db()->prepare('SELECT * FROM orders WHERE id=?');
    $stmt->execute([$orderId]);
    $order = $stmt->fetch();
    if (!$order || !is_customer() || (int)$order['user_id'] !== (int)current_user()['id']) {
        http_response_code(404);
        exit('Order not found.');
    }
    if (!in_array($order['payment_method'], ['Telebirr', 'CBE Birr'], true)) {
        redirect('order.php?id=' . $orderId);
    }

    $settings = payment_settings();
    $methodEnabled = $settings
        ? ((int)($order['payment_method'] === 'Telebirr' ? $settings['telebirr_enabled'] : $settings['cbe_birr_enabled']) === 1)
        : false;
    $pendingReceipt = db()->prepare("SELECT id FROM payment_receipts WHERE order_id=? AND review_status='Pending' LIMIT 1");
    $pendingReceipt->execute([$orderId]);
    $hasPendingReceipt = (bool)$pendingReceipt->fetchColumn();

    $error = '';
    $nonceKey = 'receipt_nonce_' . $orderId;
    if (empty($_SESSION[$nonceKey])) $_SESSION[$nonceKey] = bin2hex(random_bytes(32));
    $nonce = $_SESSION[$nonceKey];

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        verify_csrf();
        $submittedNonceValue = $_POST['submission_nonce'] ?? '';
        $submittedNonce = is_string($submittedNonceValue) ? $submittedNonceValue : '';
        if (!hash_equals($nonce, $submittedNonce)) {
            $error = 'This payment submission was already processed. Refresh the page and review the current status.';
        } elseif (!$methodEnabled) {
            $error = 'This payment method is currently unavailable. Please contact the store.';
        } elseif (in_array($order['payment_status'], ['Paid', 'Cancelled'], true)) {
            $error = 'A receipt cannot be submitted for this order.';
        } elseif ($order['payment_status'] === 'Pending' && $hasPendingReceipt) {
            $error = 'This payment is already awaiting staff review.';
        } elseif (!in_array($order['payment_status'], ['Awaiting Payment', 'Rejected', 'Pending'], true)) {
            $error = 'This order is not eligible for a receipt submission.';
        } else {
            $amountRaw = $_POST['submitted_amount'] ?? null;
            $amount = is_string($amountRaw) && preg_match('/^[0-9]{1,8}(?:\.[0-9]{1,2})?$/', $amountRaw) ? (float)$amountRaw : false;
            if ($amount === false || abs((float)$amount - (float)$order['total_price']) > 0.001) {
                $error = 'The submitted amount does not match the order total (' . money($order['total_price']) . ').';
            }
        }

        if ($error === '') {
            $validation = validate_receipt_upload($_FILES['receipt'] ?? []);
            if (is_string($validation)) {
                $error = $validation;
            }
        }

        if ($error === '') {
            $referenceRaw = $_POST['transaction_reference'] ?? '';
            $referenceError = validate_payment_reference($referenceRaw, true);
            if ($referenceError !== null) {
                $error = $referenceError;
            } else {
                $reference = trim($referenceRaw);
                $reference = $reference !== '' ? $reference : null;
            }
        }

        if ($error === '') {
            $uploadedPublicId = null;
            try {
                db()->beginTransaction();
                $lock = db()->prepare('SELECT payment_status,payment_method,total_price,user_id FROM orders WHERE id=? FOR UPDATE');
                $lock->execute([$orderId]);
                $lockedOrder = $lock->fetch();
                if (!$lockedOrder || (int)$lockedOrder['user_id'] !== (int)$order['user_id']
                    || $lockedOrder['payment_status'] === 'Paid'
                    || $lockedOrder['payment_status'] === 'Cancelled'
                    || !in_array($lockedOrder['payment_status'], ['Awaiting Payment', 'Rejected', 'Pending'], true)) {
                    throw new PaymentWorkflowException('This payment can no longer accept a receipt submission.');
                }
                if ($lockedOrder['payment_method'] !== $order['payment_method']) {
                    throw new PaymentWorkflowException('The payment method does not match this order.');
                }
                if (abs((float)$lockedOrder['total_price'] - (float)$order['total_price']) > 0.001) {
                    throw new PaymentWorkflowException('The order total is no longer valid.');
                }
                $pendingCheck = db()->prepare("SELECT id FROM payment_receipts WHERE order_id=? AND review_status='Pending' LIMIT 1");
                $pendingCheck->execute([$orderId]);
                if ($pendingCheck->fetchColumn()) {
                    throw new PaymentWorkflowException('This payment is already awaiting staff review.');
                }

                $upload = cloudinary_upload_receipt(
                    $_FILES['receipt']['tmp_name'],
                    $validation['mime'],
                    $orderId
                );
                $uploadedPublicId = $upload['public_id'];

                $insert = db()->prepare(
                    'INSERT INTO payment_receipts
                     (order_id,payment_method,cloudinary_public_id,secure_receipt_url,original_filename,mime_type,file_size_bytes,customer_transaction_reference,submitted_amount,review_status,submitted_at)
                     VALUES(?,?,?,?,?,?,?,?,?,\'Pending\',NOW())'
                );
                $insert->execute([
                    $orderId,
                    $lockedOrder['payment_method'],
                    $upload['public_id'],
                    $upload['secure_url'],
                    $validation['filename'],
                    $validation['mime'],
                    (int)$_FILES['receipt']['size'],
                    $reference,
                    (string)$lockedOrder['total_price']
                ]);

                $previousStatus = $lockedOrder['payment_status'];
                $update = db()->prepare("UPDATE orders SET payment_status='Pending',transaction_reference=? WHERE id=?");
                $update->execute([$reference, $orderId]);
                add_payment_audit(
                    $orderId,
                    $previousStatus === 'Rejected' ? 'receipt_resubmitted' : 'receipt_submitted',
                    $previousStatus,
                    'Pending',
                    'customer',
                    current_user()['id'],
                    $reference,
                    null,
                    ['payment_method' => $lockedOrder['payment_method'], 'submitted_amount' => (float)$lockedOrder['total_price']]
                );
                db()->commit();
                unset($_SESSION[$nonceKey]);
                flash('Receipt submitted. Payment status is Pending until an authorized staff member verifies it.', 'success');
                redirect('order.php?id=' . $orderId);
            } catch (PaymentWorkflowException $e) {
                if (db()->inTransaction()) db()->rollBack();
                $error = $e->getMessage();
            } catch (Throwable $e) {
                if (db()->inTransaction()) db()->rollBack();
                error_log('Manual payment receipt submission failed: ' . $e->getMessage());
                if (is_string($uploadedPublicId)) cloudinary_delete_receipt($uploadedPublicId);
                $error = 'Your receipt could not be submitted. Please try again.';
            }
        }
    }

    $methodName = $order['payment_method'];
    $accountName = $methodName === 'Telebirr' ? ($settings['telebirr_account_name'] ?? '') : ($settings['cbe_birr_account_name'] ?? '');
    $accountNumber = $methodName === 'Telebirr' ? ($settings['telebirr_account_number'] ?? '') : ($settings['cbe_birr_account_number'] ?? '');
    $instructions = $methodName === 'Telebirr'
        ? ($settings['telebirr_instructions'] ?? $settings['customer_instructions'] ?? '')
        : ($settings['cbe_birr_instructions'] ?? $settings['customer_instructions'] ?? '');

    $pageTitle = 'Submit ' . $methodName . ' payment';
    $pageCss = 'checkout.css';
    require 'includes/header.php';
?>
<div class="checkout-wrap">
    <h1>Submit <?=e($methodName)?> payment</h1>
    <p class="alert alert-error">Submitting a receipt does not confirm payment. Authorized staff must verify it.</p>
    <?php if ($error): ?><div class="alert alert-error"><?=e($error)?></div><?php endif; ?>
    <?php if (!$methodEnabled): ?>
        <div class="alert alert-error">This payment method is currently unavailable.</div>
    <?php else: ?>
        <section class="panel">
            <h2>Payment instructions</h2>
            <?php if ($accountName !== '' || $accountNumber !== ''): ?>
                <?php if ($accountName !== ''): ?><p><strong>Account name:</strong> <?=e($accountName)?></p><?php endif; ?>
                <?php if ($accountNumber !== ''): ?><p><strong>Account number:</strong> <?=e($accountNumber)?></p><?php endif; ?>
            <?php else: ?>
                <p class="muted">Payment account details have not been configured yet.</p>
            <?php endif; ?>
            <?php if ($instructions !== ''): ?><p><?=nl2br(e($instructions))?></p><?php endif; ?>
            <p><strong>Amount due:</strong> <?=money($order['total_price'])?></p>
        </section>
        <?php if (!in_array($order['payment_status'], ['Paid', 'Cancelled'], true) && !($order['payment_status'] === 'Pending' && $hasPendingReceipt)): ?>
        <form class="form-card" method="post" enctype="multipart/form-data">
            <input type="hidden" name="csrf" value="<?=e(csrf_token())?>">
            <input type="hidden" name="submission_nonce" value="<?=e($nonce)?>">
            <div class="form-group">
                <label for="submitted_amount">Amount submitted (ETB)</label>
                <input id="submitted_amount" class="form-control" name="submitted_amount" type="number" inputmode="decimal" min="<?=e(number_format((float)$order['total_price'], 2, '.', ''))?>" max="<?=e(number_format((float)$order['total_price'], 2, '.', ''))?>" step="0.01" value="<?=e(number_format((float)$order['total_price'], 2, '.', ''))?>" required>
            </div>
            <div class="form-group">
                <label for="transaction_reference">Transaction reference (optional)</label>
                <input id="transaction_reference" class="form-control" name="transaction_reference" maxlength="255" pattern="[A-Za-z0-9][A-Za-z0-9._:/-]{0,254}" title="Use letters, digits, dots, underscores, colons, slashes or hyphens only." value="<?=e($order['transaction_reference'] ?? '')?>">
            </div>
            <div class="form-group">
                <label for="receipt">Receipt image (JPEG, PNG, or WebP; maximum 5 MB)</label>
                <input id="receipt" class="form-control" type="file" name="receipt" accept="image/jpeg,image/png,image/webp" required>
            </div>
            <button class="btn full" type="submit">Submit payment receipt</button>
        </form>
        <?php elseif ($order['payment_status'] === 'Pending'): ?>
            <div class="alert alert-info">Your payment is Pending and is awaiting staff verification.</div>
        <?php endif; ?>
    <?php endif; ?>
</div>
<?php require 'includes/footer.php'; ?>
<?php
    exit;
}

if(!cart_items())redirect('cart.php');
if(empty($_SESSION['shipping']['address']))redirect('shipping.php');

if($_SERVER['REQUEST_METHOD']==='POST'){
    verify_csrf();
    $m=$_POST['payment_method']??'';
    $settings=payment_settings();
    $allowed=['Cash on Delivery'];
    if($settings){
        if((int)$settings['telebirr_enabled']===1)$allowed[]='Telebirr';
        if((int)$settings['cbe_birr_enabled']===1)$allowed[]='CBE Birr';
    }
    if(chapa_checkout_available())$allowed[]='Chapa';
    if(!in_array($m,$allowed,true))flash('Choose a valid and currently available payment method.','error');
    else{$_SESSION['payment_method']=$m;$_SESSION['checkout_token']=bin2hex(random_bytes(32));redirect('placeorder.php');}
}

$settings=payment_settings();
$telebirrEnabled=$settings && (int)$settings['telebirr_enabled']===1;
$cbeEnabled=$settings && (int)$settings['cbe_birr_enabled']===1;
$chapaEnabled=chapa_checkout_available();
$pageTitle='Payment method';
$pageCss='checkout.css';
require 'includes/header.php';
?>
<div class="checkout-wrap">
<div class="steps"><span class="done">1. Cart</span><span class="done">2. Shipping</span><span class="current">3. Payment</span><span>4. Place order</span></div>
<form class="form-card" method="post">
<h1>Payment method</h1><p class="muted">Choose how you would like to pay for your order.</p>
<input type="hidden" name="csrf" value="<?=e(csrf_token())?>">
<?php if($telebirrEnabled): ?><label class="payment-option"><input type="radio" name="payment_method" value="Telebirr" checked><span><strong>Telebirr</strong><small>Manual mobile money payment</small></span></label><?php endif; ?>
<?php if($cbeEnabled): ?><label class="payment-option"><input type="radio" name="payment_method" value="CBE Birr" <?=!$telebirrEnabled?'checked':''?>><span><strong>CBE Birr</strong><small>Manual Commercial Bank of Ethiopia mobile payment</small></span></label><?php endif; ?>
<?php if($chapaEnabled): ?><label class="payment-option"><input type="radio" name="payment_method" value="Chapa"><span><strong>Chapa</strong><small>Secure hosted checkout (<?=e(ucfirst(chapa_mode()))?> Mode)</small></span></label><?php else: ?><label class="payment-option"><input type="radio" disabled><span><strong>Chapa</strong><small>Set CHAPA_MODE and its matching private key to enable checkout</small></span></label><?php endif; ?>
<label class="payment-option"><input type="radio" name="payment_method" value="Cash on Delivery" <?=(!$telebirrEnabled&&!$cbeEnabled)?'checked':''?>><span><strong>Cash on Delivery</strong><small>Available for supported delivery areas</small></span></label>
<button class="btn">Continue</button></form></div>
<?php require 'includes/footer.php'; ?>
