<?php
require_once 'functions.php';
if (is_staff()) redirect(is_admin() ? 'admin/index.php' : 'admin/payment-approvals.php');
if (!current_user() && isset($_SESSION['cart_owner_user_id'])) {
    // Do not expose a signed-in customer's saved cart to a guest using the same browser.
    unset($_SESSION['cart'], $_SESSION['cart_owner_user_id']);
}
$isAjax = strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'xmlhttprequest';
$parseInteger = static function ($value) {
	return is_string($value) || is_int($value) ? filter_var($value, FILTER_VALIDATE_INT) : false;
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
	verify_csrf($isAjax);
	$action = isset($_POST['remove_id']) ? 'remove' : ($_POST['action'] ?? '');
	$success = true;
	$message = 'Cart updated.';
	$redirectTo = 'cart.php';

	if ($action === 'add') {
		$id = $parseInteger($_POST['id'] ?? null);
		$qty = $parseInteger($_POST['qty'] ?? 1);
		$redirectTo = ($_POST['return_to'] ?? '') === 'index.php' ? 'index.php' : 'cart.php';

		if ($id === false || $id < 1 || $qty === false || $qty < 1) {
			$success = false;
			$message = 'Choose a valid product and quantity.';
		} else {
			$stmt = db()->prepare('SELECT id, stock FROM products WHERE id = ?');
			$stmt->execute([$id]);
			$product = $stmt->fetch();

			if (!$product || (int)$product['stock'] < 1) {
				$success = false;
				$message = 'This product is currently unavailable.';
			} else {
				$oldQty = (int)($_SESSION['cart'][$id]['qty'] ?? 0);
				$requestedQty = $oldQty + $qty;
				$newQty = min((int)$product['stock'], $requestedQty);
				$_SESSION['cart'][$id] = ['qty' => $newQty];
				$message = $newQty < $requestedQty
					? 'Cart updated to the available stock.'
					: 'Product added to your cart.';
			}
		}
	} elseif ($action === 'remove') {
		$id = $parseInteger($_POST['remove_id'] ?? $_POST['id'] ?? null);
		if ($id === false || $id < 1) {
			$success = false;
			$message = 'Choose a valid cart item.';
		} else {
			unset($_SESSION['cart'][$id]);
			$message = 'Item removed from cart.';
		}
	} elseif ($action === 'update') {
		$quantities = $_POST['qty'] ?? [];
		if (!is_array($quantities)) {
			$success = false;
			$message = 'Invalid cart quantities.';
		} else {
			$updates = [];
			foreach ($quantities as $rawId => $rawQty) {
				$id = $parseInteger($rawId);
				$qty = $parseInteger($rawQty);
				if ($id === false || $id < 1 || $qty === false || $qty < 1) {
					$success = false;
					$message = 'Enter a valid quantity for each item.';
					break;
				}
				$updates[$id] = $qty;
			}

			if ($success) {
				$stmt = db()->prepare('SELECT stock FROM products WHERE id = ?');
				foreach ($updates as $id => $qty) {
					$stmt->execute([$id]);
					$stock = $stmt->fetchColumn();
					if ($stock === false || (int)$stock < 1) {
						unset($_SESSION['cart'][$id]);
					} else {
						$_SESSION['cart'][$id] = ['qty' => min($qty, (int)$stock)];
					}
				}
			}
		}
	} else {
		$success = false;
		$message = 'Invalid cart action.';
	}

	if ($success) {
        try {
            cart_persist_for_current_user();
        } catch (Throwable $e) {
            error_log('Customer cart persistence failed: ' . $e->getMessage());
            $success = false;
            $message = 'Your cart could not be saved. Please try again.';
        }
    }

	if ($isAjax) {
		http_response_code($success ? 200 : 422);
		header('Content-Type: application/json; charset=utf-8');
		echo json_encode([
			'success' => $success,
			'message' => $message,
			'cart_count' => cart_count(),
		]);
		exit;
	}

	flash($message, $success ? 'success' : 'error');
	redirect($redirectTo);
}

$pageTitle='Shopping Cart';$pageCss='cart.css';require 'includes/header.php';$items=cart_items();$subtotal=0;foreach($items as $item)$subtotal+=$item['price']*$item['qty'];
?>
<h1 class="section-title">Your shopping cart</h1>
<?php if(!$items): ?><div class="empty"><h2>Your cart is empty</h2><p>Discover skincare made with Ethiopian-inspired botanicals.</p><a class="btn" href="index.php">Continue shopping</a></div>
<?php else: ?><div class="cart-layout"><section class="panel"><form method="post" action="cart.php"><input type="hidden" name="action" value="update"><input type="hidden" name="csrf" value="<?=e(csrf_token())?>"><?php foreach($items as $item): ?><article class="cart-item"><img src="<?=e(product_image($item['image']))?>" alt="<?=e($item['name'])?>"><div class="cart-description"><a href="product.php?id=<?=$item['id']?>"><strong><?=e($item['name'])?></strong></a><small><?=money($item['price'])?> each</small></div><select name="qty[<?=$item['id']?>]"><?php for($i=1;$i<=max(1,(int)$item['stock']);$i++): ?><option value="<?=$i?>" <?=$i==$item['qty']?'selected':''?>><?=$i?></option><?php endfor; ?></select><strong><?=money($item['price']*$item['qty'])?></strong><button class="remove-link" type="submit" name="remove_id" value="<?=$item['id']?>" data-confirm="Remove this item?">Remove</button></article><?php endforeach; ?><button class="btn btn-outline" type="submit">Update cart</button></form></section><aside class="panel summary"><h2>Order summary</h2><p>Items (<?=cart_count()?>)</p><h2 class="price"><?=money($subtotal)?></h2><p class="muted">Shipping and 15% VAT are calculated at checkout.</p><a class="btn full" href="shipping.php">Proceed to checkout</a></aside></div><?php endif; ?>
<?php require 'includes/footer.php'; ?>
