<?php
require_once __DIR__.'/../functions.php';
require_admin();
$pageTitle='Payment settings';

$error='';
if($_SERVER['REQUEST_METHOD']==='POST'){
    verify_csrf();
    $rawSettings=[];
    foreach(['telebirr_account_name','telebirr_account_number','cbe_birr_account_name','cbe_birr_account_number','telebirr_instructions','cbe_birr_instructions'] as $field){
        $raw=$_POST[$field]??'';
        if(!is_string($raw)){$error='Payment settings must contain text values.';break;}
        $rawSettings[$field]=trim($raw);
    }
    $teleName=$rawSettings['telebirr_account_name']??'';
    $teleNumber=$rawSettings['telebirr_account_number']??'';
    $cbeName=$rawSettings['cbe_birr_account_name']??'';
    $cbeNumber=$rawSettings['cbe_birr_account_number']??'';
    $teleInstructions=$rawSettings['telebirr_instructions']??'';
    $cbeInstructions=$rawSettings['cbe_birr_instructions']??'';
    $teleEnabled=isset($_POST['telebirr_enabled'])?1:0;
    $cbeEnabled=isset($_POST['cbe_birr_enabled'])?1:0;
    if($error==='') { if(strlen($teleName)>190||strlen($teleNumber)>80||strlen($cbeName)>190||strlen($cbeNumber)>80||strlen($teleInstructions)>10000||strlen($cbeInstructions)>10000){
        $error='One or more payment settings exceeds the allowed length.';
    }elseif((($teleEnabled && ($teleName===''||$teleNumber===''))||($cbeEnabled&&($cbeName===''||$cbeNumber==='')))){
        $error='Enabled payment methods require an account name and account number.';
    }}
    if($error===''){
        $stmt=db()->prepare(
            'INSERT INTO payment_settings
             (id,telebirr_account_name,telebirr_account_number,cbe_birr_account_name,cbe_birr_account_number,customer_instructions,enabled,telebirr_enabled,cbe_birr_enabled,telebirr_instructions,cbe_birr_instructions,updated_by_user_id,updated_at)
             VALUES(1,:tele_name,:tele_number,:cbe_name,:cbe_number,:customer_instructions,1,:tele_enabled,:cbe_enabled,:tele_instructions,:cbe_instructions,:updated_by,NOW())
             ON DUPLICATE KEY UPDATE
             telebirr_account_name=VALUES(telebirr_account_name),
             telebirr_account_number=VALUES(telebirr_account_number),
             cbe_birr_account_name=VALUES(cbe_birr_account_name),
             cbe_birr_account_number=VALUES(cbe_birr_account_number),
             enabled=1,
             telebirr_enabled=VALUES(telebirr_enabled),
             cbe_birr_enabled=VALUES(cbe_birr_enabled),
             telebirr_instructions=VALUES(telebirr_instructions),
             cbe_birr_instructions=VALUES(cbe_birr_instructions),
             updated_by_user_id=VALUES(updated_by_user_id),
             updated_at=NOW()'
        );
        try{
            $stmt->execute([
                ':tele_name'=>$teleName,
                ':tele_number'=>$teleNumber,
                ':cbe_name'=>$cbeName,
                ':cbe_number'=>$cbeNumber,
                ':customer_instructions'=>trim($teleInstructions."\n".$cbeInstructions),
                ':tele_enabled'=>$teleEnabled,
                ':cbe_enabled'=>$cbeEnabled,
                ':tele_instructions'=>$teleInstructions,
                ':cbe_instructions'=>$cbeInstructions,
                ':updated_by'=>current_user()['id']
            ]);
            flash('Payment settings updated.','success');
            redirect('payments.php');
        }catch(Throwable $e){
            error_log('Payment settings update failed.');
            $error='Payment settings could not be updated.';
        }
    }
}

$settings=payment_settings();
require '_header.php';
?>
<h1 class="section-title">Manual payment settings</h1>
<?php if($error): ?><div class="alert alert-error"><?=e($error)?></div><?php endif; ?>
<form class="panel" method="post">
<input type="hidden" name="csrf" value="<?=e(csrf_token())?>">
<h2>Telebirr</h2>
<label><input type="checkbox" name="telebirr_enabled" <?=($settings&& (int)$settings['telebirr_enabled']===1)?'checked':''?>> Enabled</label>
<div class="form-group"><label>Account name</label><input class="form-control" name="telebirr_account_name" maxlength="190" value="<?=e($settings['telebirr_account_name']??'')?>"></div>
<div class="form-group"><label>Account number</label><input class="form-control" name="telebirr_account_number" maxlength="80" value="<?=e($settings['telebirr_account_number']??'')?>"></div>
<div class="form-group"><label>Payment instructions</label><textarea class="form-control" name="telebirr_instructions"><?=e($settings['telebirr_instructions']??'')?></textarea></div>
<h2>CBE Birr</h2>
<label><input type="checkbox" name="cbe_birr_enabled" <?=($settings&&(int)$settings['cbe_birr_enabled']===1)?'checked':''?>> Enabled</label>
<div class="form-group"><label>Account name</label><input class="form-control" name="cbe_birr_account_name" maxlength="190" value="<?=e($settings['cbe_birr_account_name']??'')?>"></div>
<div class="form-group"><label>Account number</label><input class="form-control" name="cbe_birr_account_number" maxlength="80" value="<?=e($settings['cbe_birr_account_number']??'')?>"></div>
<div class="form-group"><label>Payment instructions</label><textarea class="form-control" name="cbe_birr_instructions"><?=e($settings['cbe_birr_instructions']??'')?></textarea></div>
<button class="btn" type="submit">Save payment settings</button>
</form>
<?php require __DIR__.'/../includes/footer.php'; ?>
