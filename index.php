<?php
require_once 'functions.php';
$pageTitle='Adey Beauty Ethiopia | Skincare rooted in Ethiopia';
$pageCss='home.css'; $pageJs='home.js';
$keywordRaw=$_GET['q']??'';$skinRaw=$_GET['skin']??'All';$pageRaw=$_GET['page']??'1';
$keyword=is_string($keywordRaw)?trim($keywordRaw):'';$skin=is_string($skinRaw)?trim($skinRaw):'All';
if (validate_text_input($keyword, 'Search', 0, 100) !== null) {
    $keyword = '';
}
$allowedSkins=['All'];
$skinTypesForValidation=db()->query("SELECT DISTINCT skin_type FROM products WHERE skin_type<>''")->fetchAll(PDO::FETCH_COLUMN);
$allowedSkins=array_merge($allowedSkins,$skinTypesForValidation);
if(!in_array($skin,$allowedSkins,true))$skin='All';
$page=filter_var($pageRaw,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>100000]]);if($page===false)$page=1;$perPage=12;
$where=[];$params=[];
if($keyword!==''){ $where[]='(name LIKE ? OR brand LIKE ? OR category LIKE ?)'; $like='%'.$keyword.'%'; array_push($params,$like,$like,$like); }
if($skin!=='All'){ $where[]='skin_type=?';$params[]=$skin; }
$sqlWhere=$where?' WHERE '.implode(' AND ',$where):'';
$countStmt=db()->prepare('SELECT COUNT(*) FROM products'.$sqlWhere);$countStmt->execute($params);$total=(int)$countStmt->fetchColumn();
$pages=max(1,(int)ceil($total/$perPage));$offset=($page-1)*$perPage;
$stmt=db()->prepare('SELECT * FROM products'.$sqlWhere.' ORDER BY id DESC LIMIT '.$perPage.' OFFSET '.$offset);$stmt->execute($params);$products=$stmt->fetchAll();
$top=db()->query('SELECT * FROM products ORDER BY rating DESC,num_reviews DESC LIMIT 3')->fetchAll();
$skinTypes=db()->query("SELECT DISTINCT skin_type FROM products WHERE skin_type<>'' ORDER BY skin_type")->fetchAll(PDO::FETCH_COLUMN);
require 'includes/header.php';
?>
<section class="hero-carousel" aria-label="Featured skincare">
 <div class="hero-slide active"><div class="hero-copy"><span class="eyebrow">ROOTED IN ETHIOPIAN BOTANICALS</span><h1>Radiance, rooted in Ethiopia.</h1><p>Nourishing Abyssinian oil and highland botanicals for a naturally luminous routine.</p><a class="btn" href="#products-catalog">Explore skincare</a><small>Addis & nationwide delivery · 15% VAT · ETB pricing</small></div><img src="assets/images/product-1.jpg" alt="Ethiopian-inspired skincare"></div>
 <div class="hero-slide"><div class="hero-copy"><span class="eyebrow">THOUGHTFUL EVERYDAY RITUALS</span><h1>A little luxury, every day.</h1><p>Discover gentle, considered skincare for melanin-rich and highland skin.</p><a class="btn" href="#products-catalog">Shop products</a></div><img src="assets/images/product-2.jpg" alt="Skincare product"></div>
 <div class="hero-slide"><div class="hero-copy"><span class="eyebrow">CARE THAT FEELS LIKE HOME</span><h1>Nature, made personal.</h1><p>Explore Ethiopian-inspired formulas for dry, sensitive, oily and combination skin.</p><a class="btn" href="#products-catalog">Find your routine</a></div><img src="assets/images/product-3.jpg" alt="Beauty product"></div>
 <div class="hero-controls"><button id="prevSlide" aria-label="Previous slide">‹</button><span id="slideCount">01 / 03</span><button id="nextSlide" aria-label="Next slide">›</button></div>
</section>
<section class="features">
 <article><span>✿</span><h3>Pure Ethiopian Botanicals</h3><p>Coffee seed oil, moringa, black seed, shea and raw honey.</p></article>
 <article><span>♡</span><h3>For Every Skin Type</h3><p>Considered care for dry, oily, combination and sensitive skin.</p></article>
 <article><span>✧</span><h3>Local Payments & Delivery</h3><p>Telebirr, CBE Birr and cash on delivery across Ethiopia.</p></article>
</section>
<?php if(!$keyword && $top): ?><section class="top-rated"><div class="section-heading"><div><span class="eyebrow">CUSTOMER FAVOURITES</span><h2>Top rated essentials</h2></div></div><div class="product-grid"><?php foreach($top as $p): require 'includes/product-card.php'; endforeach; ?></div></section><?php endif; ?>
<section id="products-catalog">
 <div class="section-heading"><div><span class="eyebrow">THE ADEY COLLECTION</span><h2><?= $keyword?'Search results':'Latest products' ?></h2><p class="muted"><?= $total ?> products to explore</p></div>
 <form class="search-form" method="get"><input type="search" name="q" maxlength="100" value="<?=e($keyword)?>" placeholder="Search skincare..."><button class="btn">Search</button></form></div>
 <div class="filter-row"><span>Filter by skin type</span><a class="<?= $skin==='All'?'selected':'' ?>" href="?q=<?=urlencode($keyword)?>">All</a><?php foreach($skinTypes as $st): ?><a class="<?= $skin===$st?'selected':'' ?>" href="?q=<?=urlencode($keyword)?>&skin=<?=urlencode($st)?>"><?=e($st)?></a><?php endforeach; ?></div>
 <?php if($products): ?><div class="product-grid"><?php foreach($products as $p): require 'includes/product-card.php'; endforeach; ?></div>
 <div class="pagination"><?php for($i=1;$i<=$pages;$i++): ?><a class="<?=$i===$page?'active':''?>" href="?q=<?=urlencode($keyword)?>&skin=<?=urlencode($skin)?>&page=<?=$i?>"><?=$i?></a><?php endfor; ?></div>
 <?php else: ?><div class="empty"><h3>No products found</h3><p>Try a different search or skin type.</p><a class="btn" href="index.php">Clear filters</a></div><?php endif; ?>
</section>
<?php require 'includes/footer.php'; ?>
