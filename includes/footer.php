<?php
$footerSocial = [
    ['label' => 'Instagram', 'url' => 'https://www.instagram.com/', 'icon' => 'instagram'],
    ['label' => 'Facebook',  'url' => 'https://www.facebook.com/',  'icon' => 'facebook'],
    ['label' => 'TikTok',    'url' => 'https://www.tiktok.com/',    'icon' => 'tiktok'],
    ['label' => 'YouTube',   'url' => 'https://www.youtube.com/',   'icon' => 'youtube'],
];
?>
</main>
<footer class="site-footer">
  <div class="footer-inner">
    <div>
      <h3>ADEY BEAUTY</h3>
      <p>Beauty rooted in Ethiopia. Thoughtful skincare for every skin type.</p>
    </div>
    <div>
      <h4>Explore</h4>
      <a href="<?= e($rootPrefix ?? '') ?>index.php">Shop products</a>
      <a href="<?= e($rootPrefix ?? '') ?>about.php">Our story</a>
      <a href="<?= e($rootPrefix ?? '') ?>blog.php">The journal</a>
      <a href="<?= e($rootPrefix ?? '') ?>contact.php">Contact us</a>
      <a href="<?= e($rootPrefix ?? '') ?>profile.php">My account</a>
    </div>
    <div>
      <h4>Customer care</h4>
      <p>Telebirr · CBE Birr · Cash on Delivery</p>
      <p>Addis Ababa &amp; nationwide delivery</p>
      <a href="<?= e($rootPrefix ?? '') ?>contact.php">Questions? Get in touch</a>
    </div>
    <div>
      <h4>Follow on social media</h4>
      <div class="social-links">
        <?php foreach ($footerSocial as $social): ?>
          <a class="social-link"
             href="<?= e($social['url']) ?>"
             target="_blank"
             rel="noopener noreferrer"
             aria-label="<?= e($social['label']) ?> official website">
            <?php if ($social['icon'] === 'instagram'): ?>
              <svg viewBox="0 0 24 24" aria-hidden="true">
                <rect x="3" y="3" width="18" height="18" rx="5"></rect>
                <circle cx="12" cy="12" r="4"></circle>
                <circle cx="18" cy="6" r="1" class="icon-dot"></circle>
              </svg>
            <?php elseif ($social['icon'] === 'facebook'): ?>
              <svg viewBox="0 0 24 24" aria-hidden="true">
                <path class="icon-filled" d="M13.5 21v-7h2.35l.35-2.8H13.5V9.4c0-.81.23-1.36 1.4-1.36h1.4V5.53c-.24-.03-1.08-.1-2.05-.1-2.03 0-3.42 1.24-3.42 3.52v2.25H8.5V14h2.33v7z"></path>
              </svg>
            <?php elseif ($social['icon'] === 'tiktok'): ?>
              <svg viewBox="0 0 24 24" aria-hidden="true">
                <path class="icon-filled" d="M15 3h3c.2 1.9 1.3 3.4 3 3.8v3c-1.4 0-2.8-.5-4-1.3v6.7a6 6 0 1 1-6-6c.4 0 .8 0 1.2.1v3.1a3 3 0 1 0 1.8 2.8z"></path>
              </svg>
            <?php else: ?>
              <svg viewBox="0 0 24 24" aria-hidden="true">
                <path class="icon-filled" d="M23.5 6.2a3 3 0 0 0-2.1-2.1C19.5 3.6 12 3.6 12 3.6s-7.5 0-9.4.5A3 3 0 0 0 .5 6.2C0 8.1 0 12 0 12s0 3.9.5 5.8a3 3 0 0 0 2.1 2.1c1.9.5 9.4.5 9.4.5s7.5 0 9.4-.5a3 3 0 0 0 2.1-2.1C24 15.9 24 12 24 12s0-3.9-.5-5.8zM9.6 15.6V8.4l6.2 3.6z"></path>
              </svg>
            <?php endif; ?>
            <span><?= e($social['label']) ?></span>
          </a>
        <?php endforeach; ?>
      </div>
    </div>
  </div>
  <p class="copyright">© <?= date('Y') ?> Adey Beauty Ethiopia. All rights reserved.</p>
</footer>
<script src="<?= e($assetPrefix ?? '') ?>assets/js/global.js"></script>
<?php if (!empty($pageJs)): ?><script src="<?= e($assetPrefix ?? '') ?>assets/js/<?= e($pageJs) ?>"></script><?php endif; ?>
</body></html>
