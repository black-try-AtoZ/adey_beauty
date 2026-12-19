<?php
require_once 'functions.php';

if (current_user()) {
    $user = current_user();
    if (!empty($user['must_change_password'])) redirect('change_password.php');
    if (is_admin()) redirect('admin/index.php');
    if (is_cashier()) redirect('admin/payment-approvals.php');
    redirect('profile.php');
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    verify_csrf();
    $email = $_POST['email'] ?? '';
    $password = $_POST['password'] ?? '';
    if (!is_string($email) || !is_string($password)) {
        flash('Invalid email or password.', 'error');
    } else {
        $email = trim($email);
        if (strlen($email) > 190 || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) > 72) {
            flash('Invalid email or password.', 'error');
        } else {
            $buckets = login_rate_limit_keys($email, login_client_ip());
            $retryAfter = login_rate_limit_status($buckets);
            if ($retryAfter > 0) {
                flash('Too many sign-in attempts. Please wait ' . (int)ceil($retryAfter / 60) . ' minute(s) before trying again.', 'error');
            } else {
                $stmt = db()->prepare('SELECT id,name,email,password,role,must_change_password,auth_version FROM users WHERE email=? LIMIT 1');
                $stmt->execute([$email]);
                $user = $stmt->fetch();

                if ($user && password_verify($password, $user['password'])) {
                    login_rate_limit_clear($buckets);
                    session_regenerate_id(true);
                    $_SESSION['user'] = [
                        'id' => (int)$user['id'],
                        'name' => $user['name'],
                        'email' => $user['email'],
                        'role' => $user['role'],
                        'is_admin' => $user['role'] === 'administrator' ? 1 : 0,
                        'must_change_password' => (int)$user['must_change_password'],
                        'auth_version' => (int)$user['auth_version'],
                    ];
                    if ($user['role'] === 'customer') cart_restore_for_user((int)$user['id']);

                    if ((int)$user['must_change_password'] === 1) redirect('change_password.php');
                    if ($user['role'] === 'administrator') redirect('admin/index.php');
                    if ($user['role'] === 'cashier') redirect('admin/payment-approvals.php');

                    $destination = $_GET['redirect'] ?? 'profile.php';
                    if (!is_string($destination) || $destination === '' ||
                        ($destination[0] !== '/' && preg_match('/^[a-zA-Z][a-zA-Z0-9+.-]*:/', $destination)) ||
                        strpos($destination, '//') === 0) {
                        $destination = 'profile.php';
                    }
                    redirect($destination);
                }
                login_rate_limit_failure($buckets);
                flash('Invalid email or password.', 'error');
            }
        }
    }
}

$pageTitle = 'Sign in';
$pageCss = 'auth.css';
require 'includes/header.php';
?>
<div class="auth-wrap"><form class="form-card" method="post"><span class="eyebrow">WELCOME BACK</span><h1>Sign in</h1><p class="muted">Access your Adey Beauty account.</p><input type="hidden" name="csrf" value="<?=e(csrf_token())?>"><div class="form-group"><label>Email address</label><input class="form-control" type="email" name="email" required autocomplete="email" maxlength="190"></div><div class="form-group"><label>Password</label><input class="form-control" type="password" name="password" required autocomplete="current-password"></div><button class="btn full" type="submit">Sign in</button><p class="auth-bottom">New customer? <a href="register.php">Create an account</a></p></form></div>
<?php require 'includes/footer.php'; ?>
