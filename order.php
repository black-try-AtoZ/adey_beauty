<?php
require_once 'functions.php';
require_once __DIR__ . '/chapa.php';
require_login();
$id=filter_var($_GET['id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
if($id===false){http_response_code(404);exit('Order not found.');}
$s=db()->prepare('SELECT o.*,u.name,u.email FROM orders o JOIN users u ON u.id=o.user_id WHERE o.id=?');
$s->execute([$id]);
$order=$s->fetch();
if(!$order||!user_order_access($order)){http_response_code(404);exit('Order not found.');}
$paymentReviewReturn = is_cashier() ? 'admin/payment-approvals.php' : 'order.php?id='.$id;

if($_SERVER['REQUEST_METHOD']==='POST'){
    $action=$_POST['action']??'';
    if($action==='collect_cod_payment'){
        try{
            record_cod_payment_collection($id);
            flash('COD payment collection recorded.','success');
        }catch(CodPaymentCollectionException $e){
            flash($e->getMessage(),'error');
        }catch(Throwable $e){
            error_log('COD payment collection failed: '.$e->getMessage());
            flash('COD payment collection could not be recorded.','error');
        }
        redirect('order.php?id='.$id);
    }
    verify_csrf();
    if(can_review_manual_payments() && $action==='paid'){
        try{
            db()->beginTransaction();
            $lock=db()->prepare('SELECT payment_status,payment_method FROM orders WHERE id=? FOR UPDATE');
            $lock->execute([$id]);
            $locked=$lock->fetch();
            if(!$locked || !in_array($locked['payment_method'],['Telebirr','CBE Birr'],true) || $locked['payment_status']!=='Pending'){
                throw new PaymentWorkflowException('This payment is not eligible for approval.');
            }
            $receipt=db()->prepare("SELECT id,payment_method,submitted_amount FROM payment_receipts WHERE order_id=? AND review_status='Pending' ORDER BY submitted_at DESC,id DESC LIMIT 1 FOR UPDATE");
            $receipt->execute([$id]);
            $pendingReceipt=$receipt->fetch();
            $receiptId=(int)($pendingReceipt['id']??0);
            if(!$receiptId) throw new PaymentWorkflowException('No pending receipt is available for approval.');
            if (($pendingReceipt['payment_method'] ?? '') !== $locked['payment_method']
                || abs((float)$pendingReceipt['submitted_amount'] - (float)$locked['total_price']) > 0.001) {
                throw new PaymentWorkflowException('The receipt method or amount does not match this order. Do not approve it; contact the administrator.');
            }
            $previous=$locked['payment_status'];
            $update=db()->prepare("UPDATE orders SET payment_status='Paid',paid_at=NOW() WHERE id=? AND payment_status='Pending'");
            $update->execute([$id]);
            if($update->rowCount()!==1) throw new PaymentWorkflowException('This payment is no longer eligible for approval.');
            $receiptUpdate=db()->prepare("UPDATE payment_receipts SET review_status='Approved',reviewed_at=NOW(),updated_at=NOW() WHERE id=? AND review_status='Pending'");
            $receiptUpdate->execute([$receiptId]);
            if($receiptUpdate->rowCount()!==1) throw new PaymentWorkflowException('The selected receipt is no longer pending review.');
            add_payment_audit($id,'payment_approved',$previous,'Paid',staff_actor_type(),current_user()['id'],null,null,['receipt_id'=>$receiptId]);
            db()->commit();
            flash('Payment approved.','success');
        }catch(PaymentWorkflowException $e){
            if(db()->inTransaction())db()->rollBack();
            flash($e->getMessage(),'error');
        }catch(Throwable $e){
            if(db()->inTransaction())db()->rollBack();
            error_log('Payment approval failed: '.$e->getMessage());
            flash('Payment could not be approved.','error');
        }
        redirect($paymentReviewReturn);
    }
    if(can_review_manual_payments() && $action==='approve_chapa_manual'){
        $referenceValue=$_POST['chapa_transaction_reference']??'';
        $reference=is_string($referenceValue)?trim($referenceValue):'';
        $noteValue=$_POST['chapa_approval_note']??'';
        $note=is_string($noteValue)?trim($noteValue):'';
        if($reference==='' || strlen($reference)>255 || !preg_match('/\A[A-Za-z0-9._:-]{4,255}\z/',$reference)){
            flash('Enter the Chapa transaction reference shown in the Chapa dashboard.','error');
            redirect('order.php?id='.$id);
        }
        if(validate_text_input($note, 'Confirmation note', 10, 2000) !== null){
            flash('Explain how you confirmed the successful payment (at least 10 characters).','error');
            redirect('order.php?id='.$id);
        }
        try{
            db()->beginTransaction();
            $lock=db()->prepare('SELECT payment_status,payment_method,total_price FROM orders WHERE id=? FOR UPDATE');
            $lock->execute([$id]);
            $locked=$lock->fetch();
            if(!$locked || $locked['payment_method']!=='Chapa' || $locked['payment_status']==='Paid'){
                throw new PaymentWorkflowException('This Chapa order is not eligible for manual approval.');
            }
            $attemptStmt=db()->prepare('SELECT * FROM chapa_payment_attempts WHERE order_id=? ORDER BY id DESC LIMIT 1 FOR UPDATE');
            $attemptStmt->execute([$id]);
            $manualAttempt=$attemptStmt->fetch();
            if(!$manualAttempt){
                throw new PaymentWorkflowException('No Chapa payment attempt exists for this order.');
            }
            if(in_array($manualAttempt['status'],['SUCCESS','MANUALLY_APPROVED'],true)){
                throw new PaymentWorkflowException('This Chapa payment attempt has already been approved.');
            }
            $previous=$locked['payment_status'];
            $updateOrder=db()->prepare("UPDATE orders SET payment_status='Paid',paid_at=NOW(),transaction_reference=? WHERE id=? AND payment_method='Chapa' AND payment_status<>'Paid'");
            $updateOrder->execute([$reference,$id]);
            if($updateOrder->rowCount()!==1){
                throw new PaymentWorkflowException('This Chapa order is no longer eligible for approval.');
            }
            $updateAttempt=db()->prepare("UPDATE chapa_payment_attempts SET status='MANUALLY_APPROVED',chapa_reference=?,updated_at=NOW() WHERE id=? AND status NOT IN ('SUCCESS','MANUALLY_APPROVED')");
            $updateAttempt->execute([$reference,(int)$manualAttempt['id']]);
            if($updateAttempt->rowCount()!==1){
                throw new PaymentWorkflowException('The Chapa attempt is no longer eligible for manual approval.');
            }
            add_payment_audit($id,'chapa_manually_approved',$previous,'Paid',staff_actor_type(),(int)current_user()['id'],$reference,$note,[
                'attempt_id'=>(int)$manualAttempt['id'],
                'previous_attempt_status'=>$manualAttempt['status'],
                'approval_source'=>'staff_verified_in_chapa_dashboard',
                'expected_amount'=>(string)$locked['total_price']
            ]);
            db()->commit();
            flash('Chapa payment manually approved. The staff action and transaction reference were recorded.','success');
        }catch(PaymentWorkflowException $e){
            if(db()->inTransaction())db()->rollBack();
            flash($e->getMessage(),'error');
        }catch(Throwable $e){
            if(db()->inTransaction())db()->rollBack();
            error_log('Manual Chapa approval failed: '.$e->getMessage());
            flash('Chapa payment could not be manually approved.','error');
        }
        redirect($paymentReviewReturn);
    }
    if(can_review_manual_payments() && $action==='reject'){
        $reasonValue=$_POST['rejection_reason']??'';
        $reason=is_string($reasonValue)?trim($reasonValue):'';
        if(validate_text_input($reason, 'Rejection reason', 10, 2000) !== null){
            flash('Provide a meaningful rejection reason of at least 10 characters.','error');
            redirect('order.php?id='.$id);
        }
        try{
            db()->beginTransaction();
            $lock=db()->prepare('SELECT payment_status,payment_method FROM orders WHERE id=? FOR UPDATE');
            $lock->execute([$id]);
            $locked=$lock->fetch();
            if(!$locked || !in_array($locked['payment_method'],['Telebirr','CBE Birr'],true) || $locked['payment_status']!=='Pending'){
                throw new PaymentWorkflowException('This payment is not eligible for rejection.');
            }
            $receipt=db()->prepare("SELECT id,payment_method,submitted_amount FROM payment_receipts WHERE order_id=? AND review_status='Pending' ORDER BY submitted_at DESC,id DESC LIMIT 1 FOR UPDATE");
            $receipt->execute([$id]);
            $pendingReceipt=$receipt->fetch();
            $receiptId=(int)($pendingReceipt['id']??0);
            if(!$receiptId) throw new PaymentWorkflowException('No pending receipt is available for rejection.');
            $previous=$locked['payment_status'];
            $update=db()->prepare("UPDATE orders SET payment_status='Rejected' WHERE id=? AND payment_status='Pending'");
            $update->execute([$id]);
            if($update->rowCount()!==1) throw new PaymentWorkflowException('This payment is no longer eligible for rejection.');
            $receiptUpdate=db()->prepare("UPDATE payment_receipts SET review_status='Rejected',reviewed_at=NOW(),updated_at=NOW() WHERE id=? AND review_status='Pending'");
            $receiptUpdate->execute([$receiptId]);
            if($receiptUpdate->rowCount()!==1) throw new PaymentWorkflowException('The selected receipt is no longer pending review.');
            add_payment_audit($id,'payment_rejected',$previous,'Rejected',staff_actor_type(),current_user()['id'],null,$reason,['receipt_id'=>$receiptId]);
            db()->commit();
            flash('Payment rejected. The customer may submit a new receipt.','success');
        }catch(PaymentWorkflowException $e){
            if(db()->inTransaction())db()->rollBack();
            flash($e->getMessage(),'error');
        }catch(Throwable $e){
            if(db()->inTransaction())db()->rollBack();
            error_log('Payment rejection failed: '.$e->getMessage());
            flash('Payment could not be rejected.','error');
        }
        redirect($paymentReviewReturn);
    }
    if(is_admin() && $action==='delivered'){
        $u=db()->prepare("UPDATE orders SET delivery_status='Delivered',delivered_at=NOW() WHERE id=?");
        $u->execute([$id]);
        flash('Delivery status updated.');
        redirect('order.php?id='.$id);
    }
}

$it=db()->prepare('SELECT * FROM order_items WHERE order_id=?');
$it->execute([$id]);
$items=$it->fetchAll();
$receipts=db()->prepare('SELECT * FROM payment_receipts WHERE order_id=? ORDER BY submitted_at DESC,id DESC');
$receipts->execute([$id]);
$receiptHistory=$receipts->fetchAll();
$hasPendingReceipt=false;
foreach($receiptHistory as $receipt){
    if($receipt['review_status']==='Pending'){$hasPendingReceipt=true;break;}
}
$audits=db()->prepare('SELECT * FROM payment_audit_log WHERE order_id=? ORDER BY event_at DESC,id DESC');
$audits->execute([$id]);
$auditHistory=$audits->fetchAll();
$chapaAttempts=[];
if($order['payment_method']==='Chapa'){
    $attempts=db()->prepare('SELECT * FROM chapa_payment_attempts WHERE order_id=? ORDER BY id DESC');
    $attempts->execute([$id]);
    $chapaAttempts=$attempts->fetchAll();
}

$publicOrderNumber=order_number_label($order);
$pageTitle='Order '.$publicOrderNumber;$pageCss='order.css';
require 'includes/header.php';
?>
<h1 class="section-title">Order <?=e($publicOrderNumber)?></h1>
<div class="order-layout">
<div>
<section class="panel"><h2>Shipping information</h2><p><strong>Name:</strong> <?=e($order['name'])?></p><p><strong>Email:</strong> <?=e($order['email'])?></p><p><strong>Address:</strong> <?=e($order['address'])?></p><p><strong>Phone:</strong> <?=e($order['phone'])?></p><p><strong>Delivery zone:</strong> <?=e(str_replace('_',' ',$order['delivery_zone']))?></p><p><strong>Delivery:</strong> <span class="badge"><?=e($order['delivery_status'])?></span></p></section>
<section class="panel"><h2>Payment</h2><p><strong>Method:</strong> <?=e($order['payment_method'])?></p><p><strong>Status:</strong> <span class="badge"><?=e($order['payment_status'])?></span></p>
<?php if(in_array($order['payment_method'],['Telebirr','CBE Birr'],true)): ?>
<p class="muted">A receipt submission does not confirm payment. Authorized staff verification is required.</p>
<?php if((in_array($order['payment_status'],['Awaiting Payment','Rejected'],true)||($order['payment_status']==='Pending'&&!$hasPendingReceipt))&&!can_review_manual_payments()): ?><a class="btn" href="payment.php?order=<?=$id?>"><?= $order['payment_status']==='Rejected'?'Submit a new receipt':'Submit payment receipt' ?></a><?php endif; ?>
<?php if(!can_review_manual_payments()&&$order['payment_status']==='Pending'&&$hasPendingReceipt): ?><p class="muted">Your payment is awaiting staff verification.</p><?php endif; ?>
<?php endif; ?>
<?php if($order['payment_method']==='Chapa'): ?>
    <?php if($order['payment_status']==='Pending'): ?><p class="alert alert-info">Payment verification is pending. This order will show Paid only after Chapa confirms it.</p><?php endif; ?>
    <?php if($chapaAttempts): ?>
        <div class="table-wrap"><table><thead><tr><th>Attempt</th><th>Status</th><th>Merchant reference</th><th>Verified Chapa reference</th><th>Provider amount</th><th>Device/service fee</th><th>Processor reference</th><th>Payment method</th></tr></thead><tbody>
        <?php foreach($chapaAttempts as $attempt): ?><tr><td>#<?=(int)$attempt['id']?></td><td><?=e($attempt['status'])?></td><td><?=e($attempt['merchant_reference'])?></td><td><?=e($attempt['chapa_reference']??'-')?></td><td><?=$attempt['provider_amount_minor']===null?'-':money(((int)$attempt['provider_amount_minor'])/100)?></td><td><?=money(((int)($attempt['service_fee_minor']??0))/100)?></td><td><?=e($attempt['processor_reference']??'-')?></td><td><?=e($attempt['provider_payment_method']??'-')?></td></tr><?php endforeach; ?>
        </tbody></table></div>
    <?php endif; ?>
    <?php $latestChapaAttempt=$chapaAttempts[0]??null; ?>
    <?php if(!is_admin()&&$order['payment_status']!=='Paid'&&$chapaAttempts): ?>
        <?php if(in_array($latestChapaAttempt['status'],['PENDING','AUTH_NEEDED','INITIALIZING','UNKNOWN'],true)): ?>
            <form method="post" action="chapa_return.php" class="admin-actions">
                <input type="hidden" name="csrf" value="<?=e(csrf_token())?>">
                <input type="hidden" name="attempt_id" value="<?=(int)$latestChapaAttempt['id']?>">
                <button class="btn btn-outline" type="submit">Check payment status</button>
            </form>
        <?php endif; ?>
        <?php if(chapa_retryable_attempt_status($latestChapaAttempt['status'])): ?>
            <form method="post" action="chapa_checkout.php?order=<?=$id?>" class="admin-actions">
                <input type="hidden" name="csrf" value="<?=e(csrf_token())?>">
                <button class="btn" type="submit">Retry Chapa payment</button>
            </form>
        <?php endif; ?>
        <?php if($latestChapaAttempt['status']==='VERIFICATION_MISMATCH'): ?>
            <p class="alert alert-error">Payment details could not be matched. Contact the store before attempting another payment.</p>
        <?php endif; ?>
    <?php elseif(!is_admin()&&$order['payment_status']!=='Paid'&&!$chapaAttempts): ?>
        <a class="btn" href="chapa_checkout.php?order=<?=$id?>">Continue to Chapa checkout</a>
    <?php endif; ?>
    <?php if(can_review_manual_payments()&&$latestChapaAttempt&&$order['payment_status']!=='Paid'&&!in_array($latestChapaAttempt['status'],['SUCCESS','MANUALLY_APPROVED'],true)): ?>
        <div class="form-group"><strong>Manual Chapa approval</strong><p class="muted">Use this only after independently locating this exact transaction in the Chapa merchant dashboard and confirming it is successful, for the correct amount and currency. This is a staff override; it does not call Chapa.</p></div>
        <form method="post" class="admin-actions">
            <input type="hidden" name="csrf" value="<?=e(csrf_token())?>">
            <label class="form-group"><span>Chapa transaction reference</span><input class="form-control" name="chapa_transaction_reference" minlength="4" maxlength="255" pattern="[A-Za-z0-9._:-]{4,255}" title="Use letters, digits, dots, underscores, colons or hyphens." required></label>
            <label class="form-group"><span>Confirmation note</span><textarea class="form-control" name="chapa_approval_note" minlength="10" maxlength="2000" required placeholder="Confirmed successful in Chapa dashboard; amount and currency match..."></textarea></label>
            <button class="btn" name="action" value="approve_chapa_manual" onclick="return confirm('Have you confirmed this exact successful transaction in the Chapa dashboard?');">Manually approve Chapa payment</button>
        </form>
    <?php endif; ?>
    <?php if(is_admin()&&$latestChapaAttempt&&!in_array($latestChapaAttempt['status'],['SUCCESS','MANUALLY_APPROVED'],true)): ?>
        <form method="post" action="chapa_return.php" class="admin-actions">
            <input type="hidden" name="csrf" value="<?=e(csrf_token())?>">
            <input type="hidden" name="attempt_id" value="<?=(int)$latestChapaAttempt['id']?>">
            <button class="btn btn-outline" type="submit">Verify status with Chapa</button>
        </form>
    <?php endif; ?>
<?php endif; ?>
</section>
<section class="panel"><h2>Items</h2><?php foreach($items as $item): ?><div class="order-line"><img src="<?=e(product_image($item['image']))?>" alt=""><span><?=e($item['product_name'])?> × <?=$item['qty']?></span><strong><?=money($item['price']*$item['qty'])?></strong></div><?php endforeach; ?></section>
<section class="panel"><h2>Receipt history</h2><?php if(!$receiptHistory): ?><p class="muted">No receipts have been submitted.</p><?php else: foreach($receiptHistory as $receipt): ?><div class="receipt-row"><p><strong><?=e($receipt['review_status'])?></strong> — <?=e(date('d M Y H:i',strtotime($receipt['submitted_at'])))?></p><p>Amount: <?=money($receipt['submitted_amount'])?> | Method: <?=e($receipt['payment_method'])?></p><?php if($receipt['customer_transaction_reference']): ?><p>Reference: <?=e($receipt['customer_transaction_reference'])?></p><?php endif; ?><p>File: <?=e($receipt['original_filename'])?></p><a href="receipt.php?id=<?=(int)$receipt['id']?>">View receipt</a></div><?php endforeach; endif; ?></section>
</div>
<aside class="panel"><h2>Order summary</h2><p>Items: <?=money($order['items_price'])?></p><p>Shipping: <?=money($order['shipping_price'])?></p><p>VAT: <?=money($order['tax_price'])?></p><h2 class="price"><?=money($order['total_price'])?></h2>
<?php if(can_review_manual_payments() && in_array($order['payment_method'],['Telebirr','CBE Birr'],true) && $order['payment_status']==='Pending' && $hasPendingReceipt): ?>
<div class="form-group"><strong>Manual payment review</strong><p class="muted">Review the latest pending receipt before approving or rejecting this payment.</p></div>
<form method="post" class="admin-actions"><input type="hidden" name="csrf" value="<?=e(csrf_token())?>"><button class="btn" name="action" value="paid">Approve manual receipt</button><label class="form-group"><span>Rejection reason</span><textarea class="form-control" name="rejection_reason" minlength="10" maxlength="2000" required></textarea></label><button class="btn btn-outline" name="action" value="reject">Reject manual receipt</button></form>
<?php endif; ?>
<?php if(is_admin()): ?>
<?php if($order['payment_method']==='Cash on Delivery'): ?>
<div class="form-group"><strong>Cash on Delivery collection</strong><p class="muted">Record payment only after cash has been collected. This does not change delivery status and is separate from manual receipt approval.</p></div>
<?php if($order['payment_status']==='Pending'): ?><form method="post" class="admin-actions"><input type="hidden" name="csrf" value="<?=e(csrf_token())?>"><button class="btn btn-outline" name="action" value="collect_cod_payment">Record COD collection</button></form><?php else: ?><p class="muted">Collection is available only while payment is Pending.</p><?php endif; ?>
<?php endif; ?>
<form method="post" class="admin-actions"><input type="hidden" name="csrf" value="<?=e(csrf_token())?>"><button class="btn btn-outline" name="action" value="delivered">Mark delivered</button></form>
<?php endif; ?>
</aside></div>
<section class="panel"><h2>Payment audit history</h2><?php if(!$auditHistory): ?><p class="muted">No payment events recorded.</p><?php else: ?><div class="table-wrap"><table><thead><tr><th>Date</th><th>Event</th><th>Previous</th><th>New</th><th>Actor</th><th>Reference / reason</th></tr></thead><tbody><?php foreach($auditHistory as $a): ?><tr><td><?=e(date('d M Y H:i',strtotime($a['event_at'])))?></td><td><?=e($a['event_type'])?></td><td><?=e($a['previous_payment_status']??'-')?></td><td><?=e($a['new_payment_status']??'-')?></td><td><?=e($a['actor_type'])?><?= $a['actor_id']?' #'.$a['actor_id']:'' ?></td><td><?=e($a['transaction_reference_id']?$a['transaction_reference_id']:$a['rejection_reason'])?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></section>
<?php require 'includes/footer.php'; ?>
