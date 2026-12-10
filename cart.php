<?php
require_once 'functions.php';
$action=$_GET['action']??'';
if($action==='add'){
 $id=(int)($_GET['id']??0);$qty=max(1,(int)($_GET['qty']??1));
 $s=db()->prepare('SELECT id,stock FROM products WHERE id=?');$s->execute([$id]);$p=$s->fetch();
 if($p && $p['stock']>0){$old=$_SESSION['cart'][$id]['qty']??0;$_SESSION['cart'][$id]=['qty'=>min($p['stock'],$old+$qty)];flash('Product added to your cart.');}
 else flash('This product is currently unavailable.','error');
 redirect('cart.php');
}
if($action==='remove'){unset($_SESSION['cart'][(int)($_GET['id']??0)]);flash('Item removed from cart.');redirect('cart.php');}
if($_SERVER['REQUEST_METHOD']==='POST'){verify_csrf();foreach($_POST['qty']??[] as $id=>$qty){$id=(int)$id;$qty=(int)$qty;$s=db()->prepare('SELECT stock FROM products WHERE id=?');$s->execute([$id]);$stock=$s->fetchColumn();if($stock===false||$qty<1)unset($_SESSION['cart'][$id]);else $_SESSION['cart'][$id]=['qty'=>min($qty,(int)$stock)];}flash('Cart updated.');redirect('cart.php');}
$pageTitle='Shopping Cart';$pageCss='cart.css';require 'includes/header.php';$items=cart_items();$subtotal=0;foreach($items as $item)$subtotal+=$item['price']*$item['qty'];
?>
<h1 class="section-title">Your shopping cart</h1>
<?php if(!$items): ?><div class="empty"><h2>Your cart is empty</h2><p>Discover skincare made with Ethiopian-inspired botanicals.</p><a class="btn" href="index.php">Continue shopping</a></div>
<?php else: ?><div class="cart-layout"><section class="panel"><form method="post"><?php foreach($items as $item): ?><article class="cart-item"><img src="<?=e(product_image($item['image']))?>" alt="<?=e($item['name'])?>"><div class="cart-description"><a href="product.php?id=<?=$item['id']?>"><strong><?=e($item['name'])?></strong></a><small><?=money($item['price'])?> each</small></div><select name="qty[<?=$item['id']?>]"><?php for($i=1;$i<=max(1,(int)$item['stock']);$i++): ?><option value="<?=$i?>" <?=$i==$item['qty']?'selected':''?>><?=$i?></option><?php endfor; ?></select><strong><?=money($item['price']*$item['qty'])?></strong><a class="remove-link" data-confirm="Remove this item?" href="cart.php?action=remove&id=<?=$item['id']?>">Remove</a></article><?php endforeach; ?><input type="hidden" name="csrf" value="<?=e(csrf_token())?>"><button class="btn btn-outline">Update cart</button></form></section><aside class="panel summary"><h2>Order summary</h2><p>Items (<?=cart_count()?>)</p><h2 class="price"><?=money($subtotal)?></h2><p class="muted">Shipping and 15% VAT are calculated at checkout.</p><a class="btn full" href="shipping.php">Proceed to checkout</a></aside></div><?php endif; ?>
<?php require 'includes/footer.php'; ?>
