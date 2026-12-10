<?php
require_once 'functions.php';
if(current_user()) redirect(is_admin()?'admin/index.php':'profile.php');
if($_SERVER['REQUEST_METHOD']==='POST'){verify_csrf();$email=trim($_POST['email']??'');$password=$_POST['password']??'';$s=db()->prepare('SELECT * FROM users WHERE email=?');$s->execute([$email]);$u=$s->fetch();
 if($u && password_verify($password,$u['password'])){session_regenerate_id(true);$_SESSION['user']=['id'=>$u['id'],'name'=>$u['name'],'email'=>$u['email'],'is_admin'=>(int)$u['is_admin']];$to=$_GET['redirect']??'profile.php';if(!is_string($to)||$to===''||$to[0]!=='/'&&preg_match('/^[a-zA-Z][a-zA-Z0-9+.-]*:/',$to)||strpos($to,'//')===0)$to='profile.php';redirect($to);}flash('Invalid email or password.','error');}
$pageTitle='Sign in';$pageCss='auth.css';require 'includes/header.php';?>
<div class="auth-wrap"><form class="form-card" method="post"><span class="eyebrow">WELCOME BACK</span><h1>Sign in</h1><p class="muted">Access your Adey Beauty account.</p><input type="hidden" name="csrf" value="<?=e(csrf_token())?>"><div class="form-group"><label>Email address</label><input class="form-control" type="email" name="email" required autocomplete="email"></div><div class="form-group"><label>Password</label><input class="form-control" type="password" name="password" required autocomplete="current-password"></div><button class="btn full">Sign in</button><p class="auth-bottom">New customer? <a href="register.php">Create an account</a></p></form></div>
<?php require 'includes/footer.php'; ?>
