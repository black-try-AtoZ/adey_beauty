<?php
require_once __DIR__.'/functions.php';
$pageTitle='Contact Adey Beauty';
$error='';
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    verify_csrf();
    $fields=[];
    foreach (['name'=>[2,120],'email'=>[5,190],'phone'=>[0,40],'subject'=>[3,180],'message'=>[10,5000]] as $key=>$limits) {
        $value=$_POST[$key]??null;
        $problem=validate_text_input($value,ucfirst($key),$limits[0],$limits[1]);
        if ($problem && !$error) $error=$problem;
        $fields[$key]=is_string($value)?trim($value):'';
    }
    if (!$error) {
        $nameProblem = validate_person_name($fields['name'], 'Name', 2, 120);
        if ($nameProblem !== null) $error = $nameProblem;
    }
    if (!$error && !filter_var($fields['email'],FILTER_VALIDATE_EMAIL)) $error='Enter a valid email address.';
    if (!$error && $fields['phone'] !== '' && !is_valid_international_phone_number($fields['phone'])) {
        $error = 'Enter a valid phone number with 7–15 digits.';
    }
    if (!$error) {
        $stmt=db()->prepare('INSERT INTO contact_messages(name,email,phone,subject,message) VALUES(?,?,?,?,?)');
        $stmt->execute([$fields['name'],$fields['email'],$fields['phone']?:null,$fields['subject'],$fields['message']]);
        // The database is the source of truth; an email delivery failure must not lose the message.
        send_contact_notification($fields);
        flash('Thank you. Your message has been received by Adey Beauty.');
        redirect('contact.php');
    }
}
require __DIR__.'/includes/header.php';
?>
<section class="editorial-hero reveal"><span class="eyebrow">WE ARE HERE TO HELP</span><h1>Let's talk skincare.</h1><p>Questions about an order, a product or your routine? Send our team a message.</p></section>
<div class="contact-layout"><section class="panel reveal"><h2>Send us a message</h2><?php if($error):?><div class="alert alert-error"><?=e($error)?></div><?php endif;?><form method="post"><input type="hidden" name="csrf" value="<?=e(csrf_token())?>"><div class="form-grid"><div class="form-group"><label for="cname">Your name</label><input class="form-control" id="cname" name="name" maxlength="120" minlength="2" pattern="[\p{L}\p{M}]+(?:[ '\u2019\u2010-][\p{L}\p{M}]+)*" title="Use letters, spaces, hyphens or apostrophes only." required value="<?=e($_POST['name']??'')?>"></div><div class="form-group"><label for="cemail">Email</label><input class="form-control" id="cemail" name="email" type="email" maxlength="190" required value="<?=e($_POST['email']??'')?>"></div></div><div class="form-group"><label for="cphone">Phone (optional)</label><input class="form-control" id="cphone" name="phone" type="tel" inputmode="tel" maxlength="25" pattern="\+?[0-9][0-9 ().-]{5,23}" title="Enter a valid phone number with 7–15 digits." value="<?=e($_POST['phone']??'')?>"></div><div class="form-group"><label for="csubject">Subject</label><input class="form-control" id="csubject" name="subject" minlength="3" maxlength="180" required value="<?=e($_POST['subject']??'')?>"></div><div class="form-group"><label for="cmessage">Message</label><textarea class="form-control" id="cmessage" name="message" rows="6" minlength="10" maxlength="5000" required><?=e($_POST['message']??'')?></textarea></div><button class="btn" type="submit">Send message</button></form></section><aside class="contact-aside reveal"><h2>Adey Beauty Ethiopia</h2><p>Customer care for orders, delivery and product questions.</p><p><strong>Payments</strong><br>Telebirr · CBE Birr · Cash on Delivery</p><p><strong>Delivery</strong><br>Addis Ababa &amp; nationwide delivery</p></aside></div>
<?php require __DIR__.'/includes/footer.php'; ?>
