<?php
require_once 'functions.php';
if (current_user()) redirect(is_staff() ? (is_admin() ? 'admin/index.php' : 'admin/payment-approvals.php') : 'profile.php');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    verify_csrf();
    $name = $_POST['name'] ?? '';
    $email = $_POST['email'] ?? '';
    $password = $_POST['password'] ?? '';
    $confirm = $_POST['confirm_password'] ?? '';

    if (!is_string($name) || !is_string($email) || !is_string($password) || !is_string($confirm)) {
        flash('Please enter valid account details.', 'error');
    } else {
        $name = trim($name);
        $email = trim($email);
        if (validate_person_name($name, 'Name', 2, 120) !== null || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190 ||
            strlen($password) < 12 || strlen($password) > 72 || $password !== $confirm) {
            flash('Enter a valid name and email. Passwords must match and contain 12–72 characters.', 'error');
        } else {
            try {
                $stmt = db()->prepare(
                    "INSERT INTO users(name,email,password,is_admin,role,must_change_password,auth_version)
                     VALUES(?,?,?,0,'customer',0,1)"
                );
                $stmt->execute([$name, $email, password_hash($password, PASSWORD_DEFAULT)]);
                $newUserId = (int)db()->lastInsertId();
                session_regenerate_id(true);
                $_SESSION['user'] = [
                    'id' => $newUserId,
                    'name' => $name,
                    'email' => $email,
                    'role' => 'customer',
                    'is_admin' => 0,
                    'must_change_password' => 0,
                    'auth_version' => 1,
                ];
                cart_restore_for_user($newUserId);
                redirect('profile.php');
            } catch (PDOException $e) {
                if ($e->getCode() === '23000') {
                    flash('An account with this email already exists.', 'error');
                } else {
                    error_log('Customer registration failed: ' . $e->getMessage());
                    flash('Your account could not be created right now. Please try again.', 'error');
                }
            }
        }
    }
}

$pageTitle = 'Create account';
$pageCss = 'auth.css';
require 'includes/header.php';
?>
<div class="auth-wrap"><form class="form-card" method="post"><span class="eyebrow">JOIN THE ADEY COMMUNITY</span><h1>Create account</h1><input type="hidden" name="csrf" value="<?=e(csrf_token())?>"><div class="form-group"><label>Full name</label><input class="form-control" name="name" maxlength="120" minlength="2" pattern="[\p{L}\p{M}]+(?:[ '\u2019\u2010-][\p{L}\p{M}]+)*" title="Use letters, spaces, hyphens or apostrophes only." required autocomplete="name"></div><div class="form-group"><label>Email address</label><input class="form-control" type="email" name="email" maxlength="190" required autocomplete="email"></div><div class="form-group"><label>Password</label><input class="form-control" type="password" name="password" minlength="12" maxlength="72" required autocomplete="new-password"></div><div class="form-group"><label>Confirm password</label><input class="form-control" type="password" name="confirm_password" minlength="12" maxlength="72" required autocomplete="new-password"></div><button class="btn full" type="submit">Create account</button><p class="auth-bottom">Already have an account? <a href="login.php">Sign in</a></p></form></div>
<?php require 'includes/footer.php'; ?>
