<?php
require_once 'functions.php';
require_login();
$user = current_user();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    verify_csrf();
    $currentPassword = $_POST['current_password'] ?? '';
    $newPassword = $_POST['new_password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';

    if (!is_string($currentPassword) || !is_string($newPassword) || !is_string($confirmPassword)) {
        flash('Please enter valid password values.', 'error');
    } elseif (strlen($newPassword) < 12 || strlen($newPassword) > 72 || $newPassword !== $confirmPassword) {
        flash('Your new password must match the confirmation and contain 12–72 characters.', 'error');
    } else {
        $passwordQuery = db()->prepare('SELECT password FROM users WHERE id=?');
        $passwordQuery->execute([$user['id']]);
        $currentHash = $passwordQuery->fetchColumn();

        if (!is_string($currentHash) || !password_verify($currentPassword, $currentHash)) {
            flash('The temporary/current password is incorrect.', 'error');
        } elseif (password_verify($newPassword, $currentHash)) {
            flash('Choose a new password different from your temporary/current password.', 'error');
        } else {
            $update = db()->prepare(
                'UPDATE users
                 SET password=?,must_change_password=0,password_changed_at=NOW(),auth_version=auth_version+1
                 WHERE id=? AND auth_version=?'
            );
            $update->execute([password_hash($newPassword, PASSWORD_DEFAULT), $user['id'], $user['auth_version']]);
            if ($update->rowCount() !== 1) {
                unset($_SESSION['user']);
                flash('Your account changed during this request. Sign in again.', 'error');
                redirect('login.php');
            }

            $_SESSION['user']['auth_version'] = $user['auth_version'] + 1;
            $_SESSION['user']['must_change_password'] = 0;
            session_regenerate_id(true);
            flash('Your password has been changed successfully.');
            redirect(is_admin() ? 'admin/index.php' : (is_cashier() ? 'admin/payment-approvals.php' : 'profile.php'));
        }
    }
}

$pageTitle = 'Change your password';
$pageCss = 'auth.css';
require 'includes/header.php';
?>
<div class="auth-wrap"><form class="form-card" method="post"><span class="eyebrow">ACCOUNT SECURITY</span><h1>Change your password</h1><p class="muted">Your account requires a new password before you can continue.</p><input type="hidden" name="csrf" value="<?=e(csrf_token())?>"><div class="form-group"><label>Temporary/current password</label><input class="form-control" type="password" name="current_password" required autocomplete="current-password"></div><div class="form-group"><label>New password</label><input class="form-control" type="password" name="new_password" minlength="12" maxlength="72" required autocomplete="new-password"></div><div class="form-group"><label>Confirm new password</label><input class="form-control" type="password" name="confirm_password" minlength="12" maxlength="72" required autocomplete="new-password"></div><button class="btn full" type="submit">Update password</button></form></div>
<?php require 'includes/footer.php'; ?>
