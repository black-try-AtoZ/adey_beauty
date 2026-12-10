<article class="product-card">
 <a class="product-image" href="product.php?id=<?= (int)$p['id'] ?>"><img src="<?=e(product_image($p['image']))?>" alt="<?=e($p['name'])?>" loading="lazy"></a>
 <div class="product-info"><span class="category"><?=e($p['category'])?></span><h3><a href="product.php?id=<?=(int)$p['id']?>"><?=e($p['name'])?></a></h3>
 <div class="stars"><?=str_repeat('★',(int)round($p['rating']))?><?=str_repeat('☆',5-(int)round($p['rating']))?> <small><?=number_format((float)$p['rating'],1)?> (<?= (int)$p['num_reviews']?>)</small></div>
 <div class="product-bottom"><strong class="price"><?=money($p['price'])?></strong><?php if((int)$p['stock']>0): ?><form class="quick-add-form" action="cart.php" method="post" data-cart-add><input type="hidden" name="action" value="add"><input type="hidden" name="id" value="<?=(int)$p['id']?>"><input type="hidden" name="qty" value="1"><input type="hidden" name="csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="return_to" value="index.php"><button class="quick-add" type="submit">Add to cart +</button></form><?php else: ?><span class="quick-add unavailable">Out of stock</span><?php endif; ?></div></div>
</article>
