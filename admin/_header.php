<?php
require_once __DIR__.'/../functions.php';
require_staff();
$pageTitle=$pageTitle??'Staff | Adey Beauty';
$rootPrefix='../';
$assetPrefix='../';
$pageCss='admin.css';
require __DIR__.'/../includes/header.php';
?>
<div class="admin-nav">
<?php if(is_admin()): ?>
<a href="index.php">Dashboard</a><a href="products.php">Products</a><a href="orders.php">Orders</a><a href="payments.php">Payment settings</a><a href="users.php">Customers</a><a href="staff.php">Staff &amp; roles</a><a href="blog.php">Blog</a><a href="contact-messages.php">Contact inbox</a>
<?php endif; ?>
<?php if(can_review_manual_payments()): ?><a href="payment-approvals.php">Payment approvals</a><?php endif; ?>
<a href="../index.php">View store</a>
</div>
