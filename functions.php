<?php
require_once __DIR__ . '/config.php';

function e($value) { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); }
function money($amount) { return 'ETB ' . number_format((float)$amount, 2); }
function redirect($url) { header('Location: ' . $url); exit; }
function current_user() { return $_SESSION['user'] ?? null; }
function is_admin() { return !empty($_SESSION['user']['is_admin']); }
function require_login() { if (!current_user()) redirect('login.php?redirect=' . urlencode($_SERVER['REQUEST_URI'] ?? 'profile.php')); }
function require_admin() { require_login(); if (!is_admin()) { http_response_code(403); exit('Access denied. Administrator account required.'); } }
function csrf_token() { if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32)); return $_SESSION['csrf']; }
function verify_csrf() { if ($_SERVER['REQUEST_METHOD'] === 'POST' && !hash_equals($_SESSION['csrf'] ?? '', $_POST['csrf'] ?? '')) { http_response_code(419); exit('Invalid form token. Please go back and try again.'); } }
function flash($message, $type='success') { $_SESSION['flash'] = ['message'=>$message,'type'=>$type]; }
function show_flash() {
    if (!empty($_SESSION['flash'])) {
        $f=$_SESSION['flash']; unset($_SESSION['flash']);
        echo '<div class="alert alert-'.e($f['type']).'">'.e($f['message']).'</div>';
    }
}
function cart_count() { return array_sum(array_column($_SESSION['cart'] ?? [], 'qty')); }
function cart_items() {
    $cart=$_SESSION['cart'] ?? []; if (!$cart) return [];
    $ids=array_keys($cart); $marks=implode(',',array_fill(0,count($ids),'?'));
    $stmt=db()->prepare("SELECT * FROM products WHERE id IN ($marks)");
    $stmt->execute($ids); $rows=$stmt->fetchAll(); $out=[];
    foreach($rows as $p) { $p['qty']=$cart[$p['id']]['qty']; $out[]=$p; }
    return $out;
}
function db() { global $pdo; return $pdo; }
function order_totals($items,$zone) {
    $subtotal=0; foreach($items as $item) $subtotal += $item['price']*$item['qty'];
    $fees=['addis_core'=>150,'addis_outskirts'=>250,'regional'=>400];
    $shipping=$subtotal>=3000?0:($fees[$zone]??150);
    $tax=round($subtotal*.15,2);
    return ['items'=>$subtotal,'shipping'=>$shipping,'tax'=>$tax,'total'=>$subtotal+$shipping+$tax];
}
function product_image($image) {
    $image=ltrim((string)$image,'/');
    return 'assets/'.$image;
}
function user_order_access($order) {
    return is_admin() || ((int)$order['user_id'] === (int)(current_user()['id'] ?? 0));
}
