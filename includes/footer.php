</main>
<footer class="site-footer">
  <div class="footer-inner"><div><h3>ADEY BEAUTY</h3><p>Beauty rooted in Ethiopia. Thoughtful skincare for every skin type.</p></div>
  <div><h4>Explore</h4><a href="<?= e($rootPrefix ?? '') ?>index.php">Shop products</a><a href="<?= e($rootPrefix ?? '') ?>about.php">Our story</a><a href="<?= e($rootPrefix ?? '') ?>profile.php">My account</a></div>
  <div><h4>Customer care</h4><p>Telebirr · CBE Birr · Cash on Delivery</p><p>Addis Ababa & nationwide delivery</p></div></div>
  <p class="copyright">© <?= date('Y') ?> Adey Beauty Ethiopia. All rights reserved.</p>
</footer>
<script src="<?= e($assetPrefix ?? '') ?>assets/js/global.js"></script>
<?php if (!empty($pageJs)): ?><script src="<?= e($assetPrefix ?? '') ?>assets/js/<?= e($pageJs) ?>"></script><?php endif; ?>
</body></html>
