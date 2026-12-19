<?php
require_once __DIR__.'/functions.php';
$pageTitle='The Adey Journal';
$posts=db()->query("SELECT id,title,slug,excerpt,cover_image,published_at FROM blog_posts WHERE status='published' AND published_at<=NOW() ORDER BY published_at DESC,id DESC LIMIT 30")->fetchAll();
require __DIR__.'/includes/header.php';
?>
<section class="editorial-hero reveal"><span class="eyebrow">THE ADEY JOURNAL</span><h1>Knowledge is part of the routine.</h1><p>Thoughtful notes on skincare, ingredients and everyday care.</p></section>
<?php if(!$posts):?><div class="empty">Our journal is being prepared. Please check back soon.</div><?php else:?><div class="blog-grid"><?php foreach($posts as $post):?><article class="blog-card reveal"><?php if($post['cover_image']):?><a href="blog-post.php?slug=<?=e(rawurlencode($post['slug']))?>"><img src="<?=e($post['cover_image'])?>" alt="<?=e($post['title'])?>" loading="lazy"></a><?php endif;?><div class="blog-card-body"><span class="eyebrow"><?=e(date('F j, Y',strtotime($post['published_at'])))?></span><h2><a href="blog-post.php?slug=<?=e(rawurlencode($post['slug']))?>"><?=e($post['title'])?></a></h2><p><?=e($post['excerpt'])?></p><a class="text-link" href="blog-post.php?slug=<?=e(rawurlencode($post['slug']))?>">Read article →</a></div></article><?php endforeach;?></div><?php endif;?>
<?php require __DIR__.'/includes/footer.php';?>
