<?php
require_once __DIR__ . '/../functions.php';
require_admin();
header('Cache-Control: no-store, private');
$pageTitle = 'Staff and roles';
$error = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'create_staff') {
        $name = $_POST['name'] ?? '';
        $email = $_POST['email'] ?? '';
        $role = $_POST['role'] ?? '';
        if (!is_string($name) || !is_string($email) || !is_string($role)) {
            $error = 'Please enter valid staff account details.';
        } else {
            $name = trim($name);
            $email = trim($email);
            if (validate_person_name($name, 'Name', 2, 120) !== null || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190 ||
                !in_array($role, ['administrator', 'cashier'], true)) {
                $error = 'Enter a valid name, email address, and staff role.';
            } else {
                $temporaryPassword = bin2hex(random_bytes(12));
                try {
                    $create = db()->prepare(
                        'INSERT INTO users(name,email,password,is_admin,role,must_change_password,password_changed_at,auth_version)
                         VALUES(?,?,?,?,?,1,NULL,1)'
                    );
                    $create->execute([
                        $name,
                        $email,
                        password_hash($temporaryPassword, PASSWORD_DEFAULT),
                        $role === 'administrator' ? 1 : 0,
                        $role,
                    ]);
                    $_SESSION['staff_one_time_password'] = ['email' => $email, 'password' => $temporaryPassword];
                    flash('Staff account created. Copy the temporary password shown below; it will not be displayed again.');
                    redirect('staff.php');
                } catch (PDOException $e) {
                    if ($e->getCode() === '23000') {
                        $error = 'An account with that email address already exists.';
                    } else {
                        error_log('Staff account creation failed: ' . $e->getMessage());
                        $error = 'The staff account could not be created.';
                    }
                }
            }
        }
    } elseif ($action === 'update_role') {
        $targetId = filter_var($_POST['user_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $newRole = $_POST['role'] ?? '';
        if ($targetId === false || !is_string($newRole) || !in_array($newRole, ['administrator', 'cashier'], true)) {
            $error = 'The requested staff role change is invalid.';
        } elseif ((int)$targetId === (int)current_user()['id']) {
            $error = 'You cannot change your own staff role.';
        } else {
            try {
                db()->beginTransaction();
                // Lock administrator rows in a consistent order so two concurrent
                // demotions cannot remove the final administrator account.
                $lockedAdmins = db()->query("SELECT id FROM users WHERE role='administrator' ORDER BY id FOR UPDATE")->fetchAll(PDO::FETCH_COLUMN);
                $targetQuery = db()->prepare('SELECT role FROM users WHERE id=? FOR UPDATE');
                $targetQuery->execute([(int)$targetId]);
                $target = $targetQuery->fetch();
                if (!$target || !in_array($target['role'], ['administrator', 'cashier'], true)) {
                    throw new RuntimeException('The selected staff account no longer exists.');
                }
                if ($target['role'] === $newRole) {
                    db()->commit();
                    flash('No role change was needed.');
                    redirect('staff.php');
                }
                if ($target['role'] === 'administrator' && $newRole !== 'administrator') {
                    $adminCount = count($lockedAdmins);
                    if ($adminCount <= 1) throw new RuntimeException('The store must always retain at least one administrator.');
                }
                $update = db()->prepare(
                    'UPDATE users SET role=?,is_admin=?,must_change_password=1,password_changed_at=NULL,auth_version=auth_version+1 WHERE id=?'
                );
                $update->execute([$newRole, $newRole === 'administrator' ? 1 : 0, (int)$targetId]);
                db()->commit();
                flash('Staff role updated. The staff member must sign in again and change their password.');
                redirect('staff.php');
            } catch (Throwable $e) {
                if (db()->inTransaction()) db()->rollBack();
                $error = $e instanceof RuntimeException ? $e->getMessage() : 'The staff role could not be updated.';
                if (!($e instanceof RuntimeException)) error_log('Staff role update failed: ' . $e->getMessage());
            }
        }
    } elseif ($action === 'reset_password') {
        $targetId = filter_var($_POST['user_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($targetId === false || (int)$targetId === (int)current_user()['id']) {
            $error = 'Choose another staff account to reset.';
        } else {
            $temporaryPassword = bin2hex(random_bytes(12));
            $reset = db()->prepare(
                "UPDATE users
                 SET password=?,must_change_password=1,password_changed_at=NULL,auth_version=auth_version+1
                 WHERE id=? AND role IN ('administrator','cashier')"
            );
            $reset->execute([password_hash($temporaryPassword, PASSWORD_DEFAULT), (int)$targetId]);
            if ($reset->rowCount() === 1) {
                $emailQuery = db()->prepare('SELECT email FROM users WHERE id=?');
                $emailQuery->execute([(int)$targetId]);
                $_SESSION['staff_one_time_password'] = [
                    'email' => (string)$emailQuery->fetchColumn(),
                    'password' => $temporaryPassword,
                ];
                flash('Temporary password reset. Copy it below; it will not be displayed again.');
                redirect('staff.php');
            }
            $error = 'The selected staff account could not be reset.';
        }
    } else {
        $error = 'Unknown staff-management action.';
    }
}

$oneTimeCredentials = $_SESSION['staff_one_time_password'] ?? null;
unset($_SESSION['staff_one_time_password']);
$staff = db()->query(
    "SELECT id,name,email,role,must_change_password,created_at
     FROM users WHERE role IN ('administrator','cashier')
     ORDER BY CASE role WHEN 'administrator' THEN 0 ELSE 1 END,created_at ASC,id ASC"
)->fetchAll();
require '_header.php';
?>
<h1 class="section-title">Staff and role administration</h1>
<p class="muted">Create cashier or administrator accounts, change staff roles, and issue temporary passwords. Every newly created or reset account must change its password at the next sign-in.</p>
<?php if ($error !== ''): ?><div class="alert alert-error"><?=e($error)?></div><?php endif; ?>
<?php if (is_array($oneTimeCredentials)): ?>
<section class="panel" aria-live="polite">
    <h2>Temporary password — shown once</h2>
    <p><strong>Account:</strong> <?=e($oneTimeCredentials['email'] ?? '')?></p>
    <p><strong>Temporary password:</strong> <code><?=e($oneTimeCredentials['password'] ?? '')?></code></p>
    <p class="muted">Share this password securely. The account will be required to replace it immediately after signing in.</p>
</section>
<?php endif; ?>
<section class="panel">
    <h2>Create a staff account</h2>
    <form method="post" class="form-grid">
        <input type="hidden" name="csrf" value="<?=e(csrf_token())?>">
        <input type="hidden" name="action" value="create_staff">
        <div class="form-group"><label for="staff-name">Full name</label><input class="form-control" id="staff-name" name="name" maxlength="120" minlength="2" pattern="[\p{L}\p{M}]+(?:[ '\u2019\u2010-][\p{L}\p{M}]+)*" title="Use letters, spaces, hyphens or apostrophes only." required></div>
        <div class="form-group"><label for="staff-email">Email address</label><input class="form-control" id="staff-email" name="email" type="email" maxlength="190" required></div>
        <div class="form-group"><label for="staff-role">Role</label><select class="form-control" id="staff-role" name="role" required><option value="cashier">Cashier</option><option value="administrator">Administrator</option></select></div>
        <div class="form-group" style="display:flex;align-items:end"><button class="btn" type="submit">Create staff account</button></div>
    </form>
</section>
<section class="panel">
    <h2>Existing staff</h2>
    <?php if (!$staff): ?><p class="muted">No staff accounts found.</p><?php else: ?>
    <div class="table-wrap"><table><thead><tr><th>Name</th><th>Email</th><th>Role</th><th>Password state</th><th>Joined</th><th>Actions</th></tr></thead><tbody>
    <?php foreach ($staff as $member): ?>
    <tr>
        <td><?=e($member['name'])?></td>
        <td><?=e($member['email'])?></td>
        <td>
            <?php if ((int)$member['id'] === (int)current_user()['id']): ?><strong><?=e(ucfirst($member['role']))?> (you)</strong>
            <?php else: ?>
            <form method="post" class="actions"><input type="hidden" name="csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="update_role"><input type="hidden" name="user_id" value="<?=(int)$member['id']?>"><select name="role" aria-label="Role for <?=e($member['name'])?>"><option value="cashier" <?=$member['role']==='cashier'?'selected':''?>>Cashier</option><option value="administrator" <?=$member['role']==='administrator'?'selected':''?>>Administrator</option></select><button class="btn btn-small" type="submit">Save role</button></form>
            <?php endif; ?>
        </td>
        <td><?=$member['must_change_password'] ? '<span class="badge">Password change required</span>' : '<span class="badge">Active</span>'?></td>
        <td><?=e(date('d M Y', strtotime($member['created_at'])))?></td>
        <td><?php if ((int)$member['id'] !== (int)current_user()['id']): ?><form method="post" onsubmit="return confirm('Reset this staff member password and require a change at next sign-in?')"><input type="hidden" name="csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="reset_password"><input type="hidden" name="user_id" value="<?=(int)$member['id']?>"><button class="btn btn-outline btn-small" type="submit">Reset password</button></form><?php else: ?><span class="muted">—</span><?php endif; ?></td>
    </tr>
    <?php endforeach; ?>
    </tbody></table></div>
    <?php endif; ?>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
