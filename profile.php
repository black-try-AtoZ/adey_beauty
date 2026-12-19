<?php
require_once 'functions.php';
require_login();
if (is_admin()) redirect('admin/index.php');
if (is_cashier()) redirect('admin/payment-approvals.php');
require_customer();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    verify_csrf();
    $name = $_POST['name'] ?? '';
    $email = $_POST['email'] ?? '';
    $password = $_POST['password'] ?? '';
    if (!is_string($name) || !is_string($email) || !is_string($password)) {
        flash('Enter valid profile details.', 'error');
    } else {
        $name = trim($name);
        $email = trim($email);
        if (validate_person_name($name, 'Name', 2, 120) !== null || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190 ||
            ($password !== '' && (strlen($password) < 12 || strlen($password) > 72))) {
            flash('Enter a valid name and email. A new password must contain 12–72 characters.', 'error');
        } else {
            try {
                if ($password !== '') {
                    $stmt = db()->prepare(
                        'UPDATE users SET name=?,email=?,password=?,password_changed_at=NOW(),auth_version=auth_version+1 WHERE id=?'
                    );
                    $stmt->execute([$name, $email, password_hash($password, PASSWORD_DEFAULT), current_user()['id']]);
                    $_SESSION['user']['auth_version'] = current_user()['auth_version'] + 1;
                    session_regenerate_id(true);
                } else {
                    $stmt = db()->prepare('UPDATE users SET name=?,email=? WHERE id=?');
                    $stmt->execute([$name, $email, current_user()['id']]);
                }
                $_SESSION['user']['name'] = $name;
                $_SESSION['user']['email'] = $email;
                flash('Profile updated successfully.');
            } catch (PDOException $e) {
                if ($e->getCode() === '23000') {
                    flash('That email address is already in use.', 'error');
                } else {
                    error_log('Profile update failed: ' . $e->getMessage());
                    flash('Your profile could not be updated.', 'error');
                }
            }
        }
    }
    redirect('profile.php');
}

$pageTitle = 'My account';
$pageCss = 'profile.css';
require 'includes/header.php';
$orders = [];
if (is_customer()) {
    $stmt = db()->prepare('SELECT * FROM orders WHERE user_id=? ORDER BY created_at DESC,id DESC');
    $stmt->execute([current_user()['id']]);
    $orders = $stmt->fetchAll();
}
?>
<h1 class="section-title">My account</h1><div class="profile-layout"><section class="panel"><h2>Profile details</h2><form method="post"><input type="hidden" name="csrf" value="<?=e(csrf_token())?>"><div class="form-group"><label>Name</label><input class="form-control" name="name" value="<?=e(current_user()['name'])?>" maxlength="120" minlength="2" pattern="[\p{L}\p{M}]+(?:[ '\u2019\u2010-][\p{L}\p{M}]+)*" title="Use letters, spaces, hyphens or apostrophes only." required></div><div class="form-group"><label>Email</label><input class="form-control" type="email" name="email" value="<?=e(current_user()['email'])?>" required></div><div class="form-group"><label>New password (optional)</label><input class="form-control" type="password" name="password" minlength="12" maxlength="72"></div><button class="btn">Update profile</button></form><?php if(is_admin()): ?><hr><a class="btn" href="admin/index.php">Open admin dashboard</a><?php elseif(is_cashier()): ?><hr><a class="btn" href="admin/payment-approvals.php">Open payment approvals</a><?php endif; ?></section><section><h2>My orders</h2><?php if(is_staff()): ?><p class="muted">Staff accounts use the staff workspace and cannot place customer orders.</p><?php elseif($orders): ?><div class="table-wrap"><table><thead><tr><th>Order</th><th>Date</th><th>Total</th><th>Paid</th><th>Delivered</th><th></th></tr></thead><tbody><?php foreach($orders as $o): ?><tr><td><?=e(order_number_label($o))?></td><td><?=e(date('d M Y',strtotime($o['created_at'])))?></td><td><?=money($o['total_price'])?></td><td><?=e($o['payment_status'])?></td><td><?=e($o['delivery_status'])?></td><td><a href="order.php?id=<?=$o['id']?>">Details</a></td></tr><?php endforeach; ?></tbody></table></div><?php else: ?><div class="empty">You have not placed an order yet. <a href="index.php">Start shopping</a>.</div><?php endif; ?></section></div>
<?php require 'includes/footer.php'; ?>
