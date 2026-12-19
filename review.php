<?php
require_once 'functions.php';
require_customer();
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') redirect('index.php');
verify_csrf();
$productId = filter_var($_POST['product_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if ($productId === false) { flash('Invalid product.', 'error'); redirect('index.php'); }
$ratingRaw = $_POST['rating'] ?? null;
$rating = is_string($ratingRaw) && preg_match('/^[1-5]$/', $ratingRaw) ? (int)$ratingRaw : 0;
$commentRaw = $_POST['comment'] ?? null;
$commentError = validate_text_input($commentRaw, 'Review comment', 10, 2000);
if ($rating < 1 || $rating > 5 || $commentError !== null) {
    flash($commentError ?? 'Choose a rating from 1 to 5.', 'error');
    redirect('product.php?id=' . $productId);
}
$product = db()->prepare('SELECT id FROM products WHERE id=?');
$product->execute([$productId]);
if (!$product->fetchColumn()) { flash('Product not found.', 'error'); redirect('index.php'); }
$purchase = db()->prepare("SELECT 1 FROM orders o JOIN order_items oi ON oi.order_id=o.id WHERE o.user_id=? AND oi.product_id=? AND o.payment_status='Paid' AND o.delivery_status='Delivered' LIMIT 1");
$purchase->execute([current_user()['id'], $productId]);
if (!$purchase->fetchColumn()) {
    flash('Reviews are available after you have purchased and received this product.', 'error');
    redirect('product.php?id=' . $productId);
}
try {
    db()->beginTransaction();
    $stmt = db()->prepare('INSERT INTO reviews(product_id,user_id,rating,comment,verified_purchase) VALUES(?,?,?,?,1)');
    $stmt->execute([$productId, current_user()['id'], $rating, trim($commentRaw)]);
    $update = db()->prepare('UPDATE products SET num_reviews=(SELECT COUNT(*) FROM reviews WHERE product_id=?),rating=(SELECT COALESCE(AVG(rating),0) FROM reviews WHERE product_id=?) WHERE id=?');
    $update->execute([$productId, $productId, $productId]);
    db()->commit();
    flash('Thank you for sharing your verified-purchase review.');
} catch (PDOException $e) {
    if (db()->inTransaction()) db()->rollBack();
    if (($e->errorInfo[1] ?? null) == 1062) {
        flash('You have already reviewed this product.', 'error');
    } else {
        error_log('Review submission failed: ' . $e->getMessage());
        flash('Your review could not be saved. Please try again later.', 'error');
    }
} catch (Throwable $e) {
    if (db()->inTransaction()) db()->rollBack();
    error_log('Review submission failed: ' . $e->getMessage());
    flash('Your review could not be saved. Please try again later.', 'error');
}
redirect('product.php?id=' . $productId);
