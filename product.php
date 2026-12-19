<?php
require_once 'functions.php';
$id=filter_var($_GET['id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);if($id===false){http_response_code(404);$id=0;}$stmt=db()->prepare('SELECT * FROM products WHERE id=?');$stmt->execute([$id]);$p=$stmt->fetch();
if(!$p){http_response_code(404);$pageTitle='Product not found';require 'includes/header.php';echo '<div class="empty"><h1>Product not found</h1><a class="btn" href="index.php">Back to shop</a></div>';require 'includes/footer.php';exit;}
$pageTitle=$p['name'].' | Adey Beauty';$pageCss='product.css';$pageJs='product.js';
$r=db()->prepare('SELECT r.*,u.name FROM reviews r JOIN users u ON u.id=r.user_id WHERE product_id=? ORDER BY r.created_at DESC');$r->execute([$id]);$reviews=$r->fetchAll();
require 'includes/header.php';
?>
<div class="breadcrumbs"><a href="index.php">Home</a> / <?=e($p['category'])?> / <?=e($p['name'])?></div>
<section class="product-detail">
 <div class="detail-image"><img src="<?=e(product_image($p['image']))?>" alt="<?=e($p['name'])?>"></div>
 <div class="detail-info"><span class="eyebrow"><?=e($p['brand'])?> · <?=e($p['category'])?></span><h1><?=e($p['name'])?></h1>
 <div class="stars"><?=str_repeat('★',(int)round($p['rating']))?><?=str_repeat('☆',5-(int)round($p['rating']))?> <span><?=number_format((float)$p['rating'],1)?> / 5 · <?=count($reviews)?> reviews</span></div>
 <p class="detail-price"><?=money($p['price'])?></p><p><?=nl2br(e($p['description']))?></p>
 <p><strong>Suitable for:</strong> <?=e($p['skin_type'])?></p><p><strong>Availability:</strong> <?=$p['stock']>0?'<span class="in-stock">In stock ('.(int)$p['stock'].')</span>':'<span class="out-stock">Out of stock</span>'?></p>
 <?php if($p['stock']>0 && !is_staff()): ?><form action="cart.php" method="post" class="add-form"><input type="hidden" name="action" value="add"><input type="hidden" name="id" value="<?=$id?>"><input type="hidden" name="csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="return_to" value="cart.php"><label for="qty">Quantity</label><select name="qty" id="qty"><?php for($i=1;$i<=min(10,(int)$p['stock']);$i++): ?><option value="<?=$i?>"><?=$i?></option><?php endfor; ?></select><button class="btn">Add to cart</button></form><?php endif; ?>
 </div>
</section>
<section class="review-section"><div><h2>Customer reviews</h2><?php if($reviews): foreach($reviews as $review): ?><article class="review"><strong><?=e($review['name'])?></strong> <?php if(!empty($review['verified_purchase'])): ?><span class="badge">Verified purchase</span><?php endif; ?><div class="stars"><?=str_repeat('★',(int)$review['rating'])?><?=str_repeat('☆',5-(int)$review['rating'])?></div><p><?=nl2br(e($review['comment']))?></p><small class="muted"><?=e($review['created_at'])?></small></article><?php endforeach; else: ?><p class="muted">No written reviews yet. Be the first to share your experience.</p><?php endif; ?></div>
 <div class="review-form panel"><h3>Write a review</h3><?php if(current_user()): ?><form method="post" action="review.php"><?php verify_csrf(); ?><input type="hidden" name="csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="product_id" value="<?=$id?>"><div class="form-group"><label>Rating</label><select name="rating" required><?php for($i=5;$i>=1;$i--): ?><option value="<?=$i?>"><?=$i?> star<?=$i>1?'s':''?></option><?php endfor; ?></select></div><div class="form-group"><label>Comment</label><textarea name="comment" rows="4" minlength="10" maxlength="2000" required></textarea></div><button class="btn">Submit review</button></form><?php elseif(is_staff()): ?><p class="muted">Product reviews are available to customer accounts.</p><?php else: ?><p><a href="login.php">Sign in</a> to write a review.</p><?php endif; ?></div>
</section>
<?php require 'includes/footer.php'; ?>
