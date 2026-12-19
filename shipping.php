<?php
require_once 'functions.php';require_customer();
if(!cart_items())redirect('cart.php');
if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
 verify_csrf();$address=$_POST['address']??null;$phone=$_POST['phone']??null;$zone=$_POST['delivery_zone']??'addis_core';
 $error=validate_text_input($address,'Delivery address',8,255)??validate_text_input($phone,'Phone number',9,25);
 if(!$error&&!is_valid_ethiopian_mobile_number($phone))$error='Enter a valid Ethiopian mobile number (for example +251912345678).';
 $phone=is_string($phone)?preg_replace('/[\s()-]+/','',trim($phone)):'';
 if(!is_string($zone)||!in_array($zone,['addis_core','addis_outskirts','regional'],true))$error='Choose a valid delivery zone.';
 if($error){flash($error,'error');}else{
  $ship=['address'=>trim($address),'phone'=>$phone,'delivery_zone'=>$zone];
  $_SESSION['shipping']=$ship;
  $save=db()->prepare('INSERT INTO customer_delivery_profiles(user_id,address,phone,delivery_zone) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE address=VALUES(address),phone=VALUES(phone),delivery_zone=VALUES(delivery_zone),updated_at=CURRENT_TIMESTAMP');
  $save->execute([current_user()['id'],$ship['address'],$ship['phone'],$ship['delivery_zone']]);
  redirect('payment.php');
 }
}
$pageTitle='Delivery details';$pageCss='checkout.css';require 'includes/header.php';
$savedQuery=db()->prepare('SELECT address,phone,delivery_zone FROM customer_delivery_profiles WHERE user_id=? LIMIT 1');
$savedQuery->execute([current_user()['id']]);$savedShip=$savedQuery->fetch() ?: [];
$ship=$_SESSION['shipping']??$savedShip;?>
<div class="checkout-wrap"><div class="steps"><span class="done">1. Cart</span><span class="current">2. Shipping</span><span>3. Payment</span><span>4. Place order</span></div><form class="form-card" method="post"><h1>Delivery information</h1><p class="muted">Your last delivery details are remembered automatically. You can edit them before continuing.</p><input type="hidden" name="csrf" value="<?=e(csrf_token())?>"><div class="form-group"><label>Delivery address</label><input class="form-control" name="address" minlength="8" maxlength="255" value="<?=e($ship['address']??'')?>" placeholder="Bole Sub-City, Woreda 03, House No..." required></div><div class="form-group"><label>Contact phone</label><input class="form-control" type="tel" inputmode="tel" name="phone" minlength="10" maxlength="16" pattern="(?:\+251|251|0)[ -]?(?:9|7)[0-9]{2}[ -]?[0-9]{3}[ -]?[0-9]{3}" title="Enter an Ethiopian mobile number, for example +251912345678." value="<?=e($ship['phone']??'')?>" placeholder="+251912345678" required></div><div class="form-group"><label>Delivery zone</label><select name="delivery_zone"><option value="addis_core" <?=($ship['delivery_zone']??'')==='addis_core'?'selected':''?>>Addis Ababa Core — 150 ETB</option><option value="addis_outskirts" <?=($ship['delivery_zone']??'')==='addis_outskirts'?'selected':''?>>Addis Outskirts — 250 ETB</option><option value="regional" <?=($ship['delivery_zone']??'')==='regional'?'selected':''?>>Regional Cities — 400 ETB</option></select><small class="muted">Delivery is free when items total at least ETB 3,000.</small></div><button class="btn">Continue to payment</button></form></div>
<?php require 'includes/footer.php'; ?>
