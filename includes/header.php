<?php $pageTitle = $pageTitle ?? 'Adey Beauty Ethiopia'; ?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($pageTitle) ?></title>
<link rel="icon" href="<?= e($assetPrefix ?? '') ?>assets/favicon.svg" type="image/svg+xml">
<link rel="stylesheet" href="<?= e($assetPrefix ?? '') ?>assets/css/global.css">
<?php if (!empty($pageCss)): ?><link rel="stylesheet" href="<?= e($assetPrefix ?? '') ?>assets/css/<?= e($pageCss) ?>"><?php endif; ?>
</head>
<body>
<header class="site-header">
  <div class="topbar"><a class="brand" href="<?= e($rootPrefix ?? '') ?>index.php"><img src="<?= e($assetPrefix ?? '') ?>assets/adey-logo.svg" alt=""> <span>ADEY BEAUTY</span></a>
  <button class="menu-toggle" id="menuToggle" aria-label="Open menu">☰</button>
  <nav id="mainNav">
    <a href="<?= e($rootPrefix ?? '') ?>index.php">Home</a><a href="<?= e($rootPrefix ?? '') ?>about.php">About</a><a href="<?= e($rootPrefix ?? '') ?>blog.php">Journal</a><a href="<?= e($rootPrefix ?? '') ?>contact.php">Contact</a>
    <?php if (!is_staff()): ?><a href="<?= e($rootPrefix ?? '') ?>index.php#products-catalog">Shop</a><a href="<?= e($rootPrefix ?? '') ?>cart.php">Cart <span class="cart-count"><?= cart_count() ?></span></a><?php endif; ?>
    <?php if (current_user()): ?>
      <?php $accountDestination = is_admin() ? 'admin/index.php' : (is_cashier() ? 'admin/payment-approvals.php' : 'profile.php'); ?>
      <a href="<?= e($rootPrefix ?? '') ?><?= e($accountDestination) ?>"><?= e(current_user()['name']) ?></a>
      <?php if (is_admin()): ?><a href="<?= e($rootPrefix ?? '') ?>admin/index.php">Admin</a><?php elseif (is_cashier()): ?><a href="<?= e($rootPrefix ?? '') ?>admin/payment-approvals.php">Payment approvals</a><?php endif; ?>
      <form class="nav-logout" method="post" action="<?= e($rootPrefix ?? '') ?>logout.php"><input type="hidden" name="csrf" value="<?=e(csrf_token())?>"><button type="submit">Sign out</button></form>
    <?php else: ?><a href="<?= e($rootPrefix ?? '') ?>login.php">Sign in</a><a class="nav-register" href="<?= e($rootPrefix ?? '') ?>register.php">Create account</a><?php endif; ?>
  </nav></div>
</header>
<main class="container">
<?php show_flash(); ?>
<div id="cart-notice" class="alert" role="status" aria-live="polite" hidden></div>
