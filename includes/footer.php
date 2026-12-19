<?php
$footerSocial = [
 'Instagram' => getenv('SOCIAL_INSTAGRAM_URL') ?: '',
 'Facebook' => getenv('SOCIAL_FACEBOOK_URL') ?: '',
 'TikTok' => getenv('SOCIAL_TIKTOK_URL') ?: '',
 'YouTube' => getenv('SOCIAL_YOUTUBE_URL') ?: '',
];
$footerSocial = array_filter($footerSocial, static function($url) { return is_string($url) && filter_var($url,FILTER_VALIDATE_URL) && strtolower((string)parse_url($url,PHP_URL_SCHEME))==='https'; });
?>
</main>
<footer class="site-footer">
  <div class="footer-inner"><div><h3>ADEY BEAUTY</h3><p>Beauty rooted in Ethiopia. Thoughtful skincare for every skin type.</p></div>
  <div><h4>Explore</h4><a href="<?= e($rootPrefix ?? '') ?>index.php">Shop products</a><a href="<?= e($rootPrefix ?? '') ?>about.php">Our story</a><a href="<?= e($rootPrefix ?? '') ?>blog.php">The journal</a><a href="<?= e($rootPrefix ?? '') ?>contact.php">Contact us</a><a href="<?= e($rootPrefix ?? '') ?>profile.php">My account</a></div>
  <div><h4>Customer care</h4><p>Telebirr · CBE Birr · Cash on Delivery</p><p>Addis Ababa & nationwide delivery</p><a href="<?= e($rootPrefix ?? '') ?>contact.php">Questions? Get in touch</a></div>
  <?php if($footerSocial): ?><div><h4>Follow Adey Beauty</h4><?php foreach($footerSocial as $label=>$url): ?><a href="<?=e($url)?>" target="_blank" rel="noopener noreferrer"><?=e($label)?> ↗</a><?php endforeach; ?></div><?php endif; ?></div>
  <p class="copyright">© <?= date('Y') ?> Adey Beauty Ethiopia. All rights reserved.</p>
</footer>
<script src="<?= e($assetPrefix ?? '') ?>assets/js/global.js"></script>
<?php if (!empty($pageJs)): ?><script src="<?= e($assetPrefix ?? '') ?>assets/js/<?= e($pageJs) ?>"></script><?php endif; ?>
</body></html>
