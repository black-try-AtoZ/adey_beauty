<?php
require_once __DIR__.'/functions.php';
$slug=$_GET['slug']??'';
if(!is_string($slug)||!preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/',$slug)){http_response_code(404);exit('Article not found.');}
$stmt=db()->prepare("SELECT b.*,u.name AS author_name FROM blog_posts b JOIN users u ON u.id=b.author_id WHERE b.slug=? AND b.status='published' AND b.published_at<=NOW() LIMIT 1");$stmt->execute([$slug]);$post=$stmt->fetch();
if(!$post){http_response_code(404);$pageTitle='Article not found';require __DIR__.'/includes/header.php';echo '<div class="empty">This article could not be found.</div>';require __DIR__.'/includes/footer.php';exit;}
$pageTitle=$post['title'];require __DIR__.'/includes/header.php';
?>
<article class="article-wrap"><a class="text-link" href="blog.php">← Back to journal</a><header class="article-header"><span class="eyebrow"><?=e(date('F j, Y',strtotime($post['published_at'])))?> · By <?=e($post['author_name'])?></span><h1><?=e($post['title'])?></h1><p><?=e($post['excerpt'])?></p></header><?php if($post['cover_image']):?><img class="article-cover" src="<?=e($post['cover_image'])?>" alt="<?=e($post['title'])?>"><?php endif;?><div class="article-content"><?=nl2br(e($post['content']))?></div></article>
<?php require __DIR__.'/includes/footer.php';?>
