<?php
require_once __DIR__ . '/../functions.php';
require_payment_reviewer();
$pageTitle = 'Manual payment approvals';

$orders = db()->query(
    "SELECT o.*,u.name AS customer_name,u.email AS customer_email,
            (SELECT COUNT(*) FROM payment_receipts r WHERE r.order_id=o.id AND r.review_status='Pending') AS pending_receipts,
            (SELECT r.submitted_amount FROM payment_receipts r WHERE r.order_id=o.id AND r.review_status='Pending' ORDER BY r.submitted_at DESC,r.id DESC LIMIT 1) AS submitted_amount,
            (SELECT r.submitted_at FROM payment_receipts r WHERE r.order_id=o.id AND r.review_status='Pending' ORDER BY r.submitted_at DESC,r.id DESC LIMIT 1) AS receipt_submitted_at
     FROM orders o
     JOIN users u ON u.id=o.user_id
     WHERE o.payment_method IN ('Telebirr','CBE Birr')
       AND o.payment_status='Pending'
       AND EXISTS (SELECT 1 FROM payment_receipts r WHERE r.order_id=o.id AND r.review_status='Pending')
     ORDER BY o.created_at ASC,o.id ASC"
)->fetchAll();
$chapaOrders = db()->query(
    "SELECT o.*,u.name AS customer_name,u.email AS customer_email,a.id AS attempt_id,
            a.status AS attempt_status,a.merchant_reference,a.chapa_reference,
            a.provider_amount_minor,a.service_fee_minor,a.processor_reference
     FROM orders o
     JOIN users u ON u.id=o.user_id
     JOIN (
          SELECT order_id, MAX(id) AS latest_attempt_id
          FROM chapa_payment_attempts
          GROUP BY order_id
      ) latest ON latest.order_id=o.id
      JOIN chapa_payment_attempts a ON a.id=latest.latest_attempt_id
     WHERE o.payment_method='Chapa' AND o.payment_status<>'Paid'
       AND a.status NOT IN ('SUCCESS','MANUALLY_APPROVED')
     ORDER BY o.created_at ASC,o.id ASC"
)->fetchAll();
require '_header.php';
?>
<h1 class="section-title">Manual payment approvals</h1>
<p class="muted">Review submitted Telebirr and CBE Birr receipts. Payment is marked Paid only after an authorized staff member approves a pending receipt.</p>
<?php if (!$orders): ?>
<div class="empty"><h2>No payments awaiting review</h2><p class="muted">New receipt submissions will appear here.</p></div>
<?php else: ?>
<div class="table-wrap"><table><thead><tr><th>Order</th><th>Customer</th><th>Submitted method</th><th>Order total</th><th>Submitted amount</th><th>Receipt submitted</th><th>Pending receipts</th><th></th></tr></thead><tbody>
<?php foreach ($orders as $order): ?>
<tr>
    <td><?=e(order_number_label($order))?></td>
    <td><?=e($order['customer_name'])?><br><small><?=e($order['customer_email'])?></small></td>
    <td><?=e($order['payment_method'])?></td>
    <td><?=money($order['total_price'])?></td>
    <td><?=money($order['submitted_amount'])?></td>
    <td><?=e(date('d M Y H:i', strtotime($order['receipt_submitted_at'])))?></td>
    <td><?=(int)$order['pending_receipts']?></td>
    <td><a class="btn btn-small" href="../order.php?id=<?=(int)$order['id']?>">Review receipt</a></td>
</tr>
<?php endforeach; ?>
</tbody></table></div>
<?php endif; ?>
<section class="panel">
<h2>Chapa payments needing attention</h2>
<p class="muted">These are unpaid Chapa orders with a payment attempt. Check the status with Chapa first; use manual approval on the order only after confirming the successful transaction in the Chapa dashboard.</p>
<?php if(!$chapaOrders): ?><p class="muted">No unresolved Chapa payments.</p><?php else: ?>
<div class="table-wrap"><table><thead><tr><th>Order</th><th>Customer</th><th>Attempt status</th><th>Merchant reference</th><th>Chapa reference</th><th>Expected</th><th>Provider fee</th><th></th></tr></thead><tbody>
<?php foreach($chapaOrders as $order): ?>
<tr><td><?=e(order_number_label($order))?></td><td><?=e($order['customer_name'])?><br><small><?=e($order['customer_email'])?></small></td><td><?=e($order['attempt_status'])?></td><td><?=e($order['merchant_reference'])?></td><td><?=e($order['chapa_reference']??'-')?></td><td><?=money($order['total_price'])?></td><td><?=money(((int)($order['service_fee_minor']??0))/100)?></td><td><a class="btn btn-small" href="../order.php?id=<?=(int)$order['id']?>">Review Chapa payment</a></td></tr>
<?php endforeach; ?>
</tbody></table></div>
<?php endif; ?>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
