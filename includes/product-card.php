<article class="product-card">
 <a class="product-image" href="product.php?id=<?= (int)$p['id'] ?>"><img src="<?=e(product_image($p['image']))?>" alt="<?=e($p['name'])?>" loading="lazy"></a>
 <div class="product-info"><span class="category"><?=e($p['category'])?></span><h3><a href="product.php?id=<?=(int)$p['id']?>"><?=e($p['name'])?></a></h3>
 <div class="stars"><?=str_repeat('★',(int)round($p['rating']))?><?=str_repeat('☆',5-(int)round($p['rating']))?> <small><?=number_format((float)$p['rating'],1)?> (<?= (int)$p['num_reviews']?>)</small></div>
 <div class="product-bottom"><strong class="price"><?=money($p['price'])?></strong><a class="quick-add" href="cart.php?action=add&id=<?=(int)$p['id']?>">Add to cart +</a></div></div>
</article>
